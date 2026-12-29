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
    payment_services()['purchases']->handleCallback($payload);
    echo '{"ResultCode":0,"ResultDesc":"Accepted"}';
} catch (Throwable $exception) {
    error_log('M-Pesa callback processing error: ' . $exception->getMessage());
    http_response_code(500);
    echo '{"ResultCode":1,"ResultDesc":"Callback processing is temporarily unavailable"}';
}
