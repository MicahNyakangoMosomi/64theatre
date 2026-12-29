<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') payment_json(['message' => 'Method not allowed.'], 405);
$csrf = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (empty($_SESSION['payment_csrf']) || !hash_equals((string) $_SESSION['payment_csrf'], $csrf)) {
    payment_json(['message' => 'Your checkout session expired. Refresh the page and try again.'], 419);
}
$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) payment_json(['message' => 'Invalid checkout details.'], 400);

try {
    $services = payment_services();
    $purchase = $services['purchases']->begin(
        (string) ($input['event'] ?? ''),
        is_array($input['tickets'] ?? null) ? $input['tickets'] : [],
        trim((string) ($input['name'] ?? '')),
        trim((string) ($input['email'] ?? '')),
        trim((string) ($input['phone'] ?? '')),
        session_id(),
        (string) ($input['requestId'] ?? ''),
    );
    $_SESSION['last_purchase_reference'] = $purchase['reference'];
    payment_json($purchase);
} catch (RuntimeException $exception) {
    payment_json(['message' => $exception->getMessage()], 422);
} catch (Throwable $exception) {
    error_log('Checkout initiation error: ' . $exception->getMessage());
    payment_json(['message' => 'Checkout is temporarily unavailable. Your selections were not confirmed. Please check your payment status before trying again.'], 500);
}
