<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require __DIR__ . '/bootstrap.php';

try {
    $reference = trim((string) ($_GET['reference'] ?? $_SESSION['last_purchase_reference'] ?? ''));
    if ($reference === '') payment_json(['message' => 'There is no recent checkout to validate.'], 404);
    $services = payment_services();
    $purchase = $services['purchases']->statusForBrowser($reference, session_id());
    if ($purchase['status'] === 'paid' && in_array($purchase['emailStatus'], ['queued', 'failed'], true) && $services['mailer']->isConfigured()) {
        $services['mailer']->send($purchase['reference']);
        $purchase = $services['purchases']->statusForBrowser($purchase['reference'], session_id());
    }
    if (($purchase['status'] === 'failed' || ($purchase['status'] === 'paid' && $purchase['emailStatus'] === 'sent'))
        && hash_equals((string) ($_SESSION['last_purchase_reference'] ?? ''), $reference)) {
        unset($_SESSION['last_purchase_reference']);
    }
    payment_json($purchase);
} catch (Throwable $exception) {
    error_log('Checkout status error: ' . $exception->getMessage());
    payment_json(['message' => 'We could not read the latest payment status. Please retry shortly.'], 503);
}
