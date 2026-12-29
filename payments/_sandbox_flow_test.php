<?php
require __DIR__ . '/bootstrap.php';

if (strtolower(hark_setting('APP_ENV', 'development')) !== 'development' || strtolower(hark_setting('MPESA_ENV', 'sandbox')) !== 'sandbox') {
    throw new RuntimeException('Refusing the smoke test unless both APP_ENV=development and MPESA_ENV=sandbox.');
}

$oldTestPurchases = $pdo->prepare("SELECT id FROM purchases WHERE customer_name='Sandbox Integration Check' AND customer_email='felixmaati@harkangel.co.ke' AND status='failed'");
$oldTestPurchases->execute();
foreach ($oldTestPurchases->fetchAll(PDO::FETCH_COLUMN) as $oldId) {
    $pdo->prepare('DELETE FROM purchase_items WHERE purchase_id=:id')->execute(['id' => (int) $oldId]);
    $pdo->prepare('DELETE FROM purchases WHERE id=:id')->execute(['id' => (int) $oldId]);
}

$event = $pdo->query("SELECT e.slug,t.ticket_key FROM events e JOIN event_tickets t ON t.event_id=e.id WHERE e.status='active' AND e.ends_at>=CURRENT_TIMESTAMP AND CURRENT_TIMESTAMP BETWEEN e.ticket_sales_start_at AND e.ticket_sales_end_at AND t.quantity_sold+t.quantity_reserved<t.quantity_total ORDER BY e.starts_at,t.id LIMIT 1")->fetch();
if (!$event) throw new RuntimeException('No active event has a ticket on sale for the smoke test.');

$hex = bin2hex(random_bytes(16));
$requestId = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
$sessionId = bin2hex(random_bytes(24));
$purchases = payment_services()['purchases'];
$purchase = $purchases->begin((string) $event['slug'], [(string) $event['ticket_key'] => 1], 'Sandbox Integration Check', 'felixmaati@harkangel.co.ke', '254708374149', $sessionId, $requestId);
if (empty($purchase['reference']) || !in_array($purchase['status'], ['pending', 'unknown', 'paid'], true)) {
    throw new RuntimeException('The sandbox checkout did not create an accepted STK request. Status: ' . (string) ($purchase['status'] ?? 'missing'));
}

$lookup = $pdo->prepare('SELECT id,checkout_request_id,merchant_request_id,amount,customer_phone,status FROM purchases WHERE public_reference=:reference');
$lookup->execute(['reference' => $purchase['reference']]);
$row = $lookup->fetch();
if (!$row || empty($row['checkout_request_id']) || empty($row['merchant_request_id'])) throw new RuntimeException('Daraja did not provide checkout identifiers for the sandbox purchase.');

if ($row['status'] !== 'paid') {
    $receipt = 'SMOKE' . strtoupper(bin2hex(random_bytes(4)));
    $phone = (string) $row['customer_phone'];
    $purchases->handleCallback(['Body' => ['stkCallback' => [
        'MerchantRequestID' => (string) $row['merchant_request_id'],
        'CheckoutRequestID' => (string) $row['checkout_request_id'],
        'ResultCode' => 0,
        'ResultDesc' => 'Sandbox test callback accepted.',
        'CallbackMetadata' => ['Item' => [
            ['Name' => 'Amount', 'Value' => (int) round((float) $row['amount'])],
            ['Name' => 'MpesaReceiptNumber', 'Value' => $receipt],
            ['Name' => 'PhoneNumber', 'Value' => $phone],
            ['Name' => 'TransactionDate', 'Value' => (new DateTimeImmutable('now', new DateTimeZone('Africa/Nairobi')))->format('YmdHis')],
        ]],
    ]]]);
}

$mailer = payment_services()['mailer'];
$sent = $mailer->send((string) $purchase['reference']);
$verify = $pdo->prepare('SELECT p.status,p.email_status,COUNT(it.id) AS tickets,COUNT(DISTINCT it.ticket_code) AS unique_codes FROM purchases p LEFT JOIN purchase_items pi ON pi.purchase_id=p.id LEFT JOIN issued_tickets it ON it.purchase_item_id=pi.id WHERE p.public_reference=:reference GROUP BY p.id');
$verify->execute(['reference' => $purchase['reference']]);
$result = $verify->fetch();
echo 'MODE=sandbox' . PHP_EOL;
echo 'STK_REQUEST=' . (in_array($purchase['status'], ['pending', 'unknown', 'paid'], true) ? 'accepted' : 'not-accepted') . PHP_EOL;
echo 'PAYMENT_CALLBACK=' . (($result['status'] ?? '') === 'paid' ? 'reconciled' : 'not-reconciled') . PHP_EOL;
echo 'TICKETS=' . (int) ($result['tickets'] ?? 0) . PHP_EOL;
echo 'UNIQUE_TICKET_CODES=' . (int) ($result['unique_codes'] ?? 0) . PHP_EOL;
echo 'TICKET_EMAIL=' . ($sent && ($result['email_status'] ?? '') === 'sent' ? 'sent' : 'failed') . PHP_EOL;

$pdo->beginTransaction();
try {
    $items = $pdo->prepare('SELECT id,event_ticket_id,quantity FROM purchase_items WHERE purchase_id=:id');
    $items->execute(['id' => (int) $row['id']]);
    $ticketItems = $items->fetchAll();
    foreach ($ticketItems as $item) {
        $pdo->prepare('DELETE FROM issued_tickets WHERE purchase_item_id=:id')->execute(['id' => (int) $item['id']]);
        if (($result['status'] ?? '') === 'paid') {
            $pdo->prepare('UPDATE event_tickets SET quantity_sold=GREATEST(0,quantity_sold-:qty) WHERE id=:ticket')->execute(['qty' => (int) $item['quantity'], 'ticket' => (int) $item['event_ticket_id']]);
        } else {
            $pdo->prepare('UPDATE event_tickets SET quantity_reserved=GREATEST(0,quantity_reserved-:qty) WHERE id=:ticket')->execute(['qty' => (int) $item['quantity'], 'ticket' => (int) $item['event_ticket_id']]);
        }
    }
    $pdo->prepare('DELETE FROM purchase_items WHERE purchase_id=:id')->execute(['id' => (int) $row['id']]);
    $pdo->prepare('DELETE FROM purchases WHERE id=:id')->execute(['id' => (int) $row['id']]);
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Sandbox smoke test cleanup failed for purchase ' . (string) $purchase['reference'] . ': ' . $exception->getMessage());
    throw $exception;
}
