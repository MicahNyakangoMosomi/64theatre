<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

try {
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || strlen($raw) > 1024 * 1024) {
        http_response_code(413);
        echo '{"ResultCode":1,"ResultDesc":"Invalid callback size"}';
        exit;
    }
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        http_response_code(400);
        echo '{"ResultCode":1,"ResultDesc":"Invalid callback body"}';
        exit;
    }
    $services = payment_services();
    $handled = $services['purchases']->handleCallback($payload);
    $response = '{"ResultCode":0,"ResultDesc":"Accepted"}';
    $checkoutId = (string) ($payload['Body']['stkCallback']['CheckoutRequestID'] ?? '');
    if ($handled && $checkoutId !== '' && $services['mailer']->isConfigured()) {
        ignore_user_abort(true);
        header('Connection: close');
        header('Content-Length: ' . strlen($response));
        echo $response;
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            while (ob_get_level() > 0) ob_end_flush();
            flush();
        }
        $lookup = $pdo->prepare("SELECT public_reference FROM purchases WHERE checkout_request_id = :checkout AND status = 'paid' AND email_sent_at IS NULL AND email_status = 'queued' LIMIT 1");
        $lookup->execute(['checkout' => $checkoutId]);
        $reference = $lookup->fetchColumn();
        if (is_string($reference) && $reference !== '') {
            $services['mailer']->send($reference);
        }
        exit;
    }
    echo $response;
} catch (Throwable $exception) {
    error_log('M-Pesa callback processing error: ' . $exception->getMessage());
    http_response_code(500);
    echo '{"ResultCode":1,"ResultDesc":"Callback processing is temporarily unavailable"}';
}
