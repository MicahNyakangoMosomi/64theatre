<?php
declare(strict_types=1);

namespace HarkAngel\Payment;

use PDO;
use RuntimeException;
use Throwable;

final class PurchaseService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly PaymentConfig $config,
        private readonly MpesaClient $mpesa,
    ) {
    }

    public function begin(string $eventSlug, array $selection, string $name, string $email, string $phone, string $sessionId, string $clientRequestId): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) throw new RuntimeException('Enter the ticket holder name (up to 120 characters).');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) throw new RuntimeException('Enter a valid email address.');
        $phone = $this->normalizePhone($phone);
        if (!preg_match('/^[a-f0-9-]{36}$/i', $clientRequestId)) throw new RuntimeException('Refresh the checkout and try again.');
        $selection = array_filter($selection, static fn ($count): bool => is_scalar($count) && (int) $count > 0);
        if (!$selection || count($selection) > 12) throw new RuntimeException('Select at least one ticket.');

        $sessionHash = hash('sha256', $sessionId);
        $existing = $this->pdo->prepare('SELECT * FROM purchases WHERE client_request_id = :request_id LIMIT 1');
        $existing->execute(['request_id' => $clientRequestId]);
        $purchase = $existing->fetch();
        if ($purchase) {
            if (!hash_equals((string) $purchase['browser_session_hash'], $sessionHash)) throw new RuntimeException('This checkout cannot be accessed from this browser session.');
            return $this->publicPurchase($purchase);
        }
        $activePurchase = $this->pdo->prepare(
            "SELECT * FROM purchases WHERE status IN ('initiating','pending','unknown','paid_waiting_receipt')
             AND (browser_session_hash = :session_hash OR customer_phone = :phone)
             ORDER BY created_at DESC LIMIT 1"
        );
        $activePurchase->execute(['session_hash' => $sessionHash, 'phone' => $phone]);
        $pendingPurchase = $activePurchase->fetch();
        if ($pendingPurchase) {
            if (!hash_equals((string) $pendingPurchase['browser_session_hash'], $sessionHash)) {
                throw new RuntimeException('There is already an M-Pesa payment awaiting validation for this phone. Check that payment before starting another one.');
            }
            return $this->publicPurchase($pendingPurchase);
        }

        $this->pdo->beginTransaction();
        try {
        $ticketsQuery = $this->pdo->prepare(
            "SELECT t.id, t.ticket_key, t.name, t.price, t.max_quantity, e.id AS event_id, e.title AS event_title,
                    e.starts_at, e.ticket_sales_start_at, e.ticket_sales_end_at
             FROM event_tickets t JOIN events e ON e.id = t.event_id
             WHERE e.slug = :slug AND e.status = 'active' AND e.ends_at >= CURRENT_TIMESTAMP
             ORDER BY t.id FOR UPDATE"
        );
        $ticketsQuery->execute(['slug' => $eventSlug]);
        $availableTickets = [];
        foreach ($ticketsQuery->fetchAll() as $ticket) $availableTickets[(string) $ticket['ticket_key']] = $ticket;
        if (!$availableTickets) throw new RuntimeException('This event is no longer available.');

        $items = [];
        $amount = 0.0;
        foreach ($selection as $key => $count) {
            $key = (string) $key;
            $quantity = filter_var($count, FILTER_VALIDATE_INT);
            if (!isset($availableTickets[$key]) || $quantity === false || $quantity < 1) throw new RuntimeException('One of the selected ticket options is no longer available.');
            $ticket = $availableTickets[$key];
            if ($quantity > (int) $ticket['max_quantity']) throw new RuntimeException('The selected quantity exceeds the per-order limit for ' . $ticket['name'] . '.');
            $items[] = ['ticket' => $ticket, 'quantity' => $quantity];
            $amount += (float) $ticket['price'] * $quantity;
        }
        if ($amount < 1 || $amount > 999999) throw new RuntimeException('The selected total is outside the supported M-Pesa amount.');
        $wholeAmount = (int) round($amount);
        if (abs($amount - $wholeAmount) > 0.00001) throw new RuntimeException('M-Pesa STK Push requires a whole KES total. Please choose ticket quantities whose total is a whole shilling.');
        usort($items, static fn (array $a, array $b): int => (int) $a['ticket']['id'] <=> (int) $b['ticket']['id']);

            $reserve = $this->pdo->prepare(
                "UPDATE event_tickets t JOIN events e ON e.id = t.event_id
                 SET t.quantity_reserved = t.quantity_reserved + :reserve_quantity
                 WHERE t.id = :ticket_id
                   AND t.quantity_sold + t.quantity_reserved + :check_quantity <= t.quantity_total
                   AND e.slug = :event_slug AND e.status = 'active'
                   AND CURRENT_TIMESTAMP BETWEEN e.ticket_sales_start_at AND e.ticket_sales_end_at"
            );
            foreach ($items as $item) {
                $quantity = (int) $item['quantity'];
                $reserve->execute([
                    'reserve_quantity' => $quantity,
                    'ticket_id' => (int) $item['ticket']['id'],
                    'check_quantity' => $quantity,
                    'event_slug' => $eventSlug,
                ]);
                if ($reserve->rowCount() !== 1) throw new RuntimeException('A selected ticket has sold out or its sales window has closed. Please review your selection.');
            }

            $publicReference = strtoupper(bin2hex(random_bytes(12)));
            $insert = $this->pdo->prepare(
                "INSERT INTO purchases (public_reference, client_request_id, browser_session_hash, event_id, customer_name, customer_email, customer_phone, amount, status)
                 VALUES (:reference, :request_id, :session_hash, :event_id, :name, :email, :phone, :amount, 'initiating')"
            );
            $insert->execute([
                'reference' => $publicReference,
                'request_id' => $clientRequestId,
                'session_hash' => $sessionHash,
                'event_id' => (int) $items[0]['ticket']['event_id'],
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'amount' => number_format($amount, 2, '.', ''),
            ]);
            $purchaseId = (int) $this->pdo->lastInsertId();
            $itemInsert = $this->pdo->prepare(
                'INSERT INTO purchase_items (purchase_id, event_ticket_id, ticket_name, quantity, unit_price)
                 VALUES (:purchase_id, :ticket_id, :ticket_name, :quantity, :unit_price)'
            );
            foreach ($items as $item) {
                $itemInsert->execute([
                    'purchase_id' => $purchaseId,
                    'ticket_id' => (int) $item['ticket']['id'],
                    'ticket_name' => (string) $item['ticket']['name'],
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => number_format((float) $item['ticket']['price'], 2, '.', ''),
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            if ($exception instanceof RuntimeException) throw $exception;
            if ((string) $exception->getCode() === '23000') {
                $existing->execute(['request_id' => $clientRequestId]);
                $purchase = $existing->fetch();
                if ($purchase && hash_equals((string) $purchase['browser_session_hash'], $sessionHash)) return $this->publicPurchase($purchase);
            }
            throw new RuntimeException('Checkout could not be started. Please try again.');
        }

        return $this->sendStk($purchaseId);
    }

    private function sendStk(int $purchaseId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM purchases WHERE id = :id');
        $statement->execute(['id' => $purchaseId]);
        $purchase = $statement->fetch();
        if (!$purchase || $purchase['status'] !== 'initiating') return $purchase ? $this->publicPurchase($purchase) : ['status' => 'unknown'];
        try {
            $result = $this->mpesa->initiate((string) $purchase['customer_phone'], (int) round((float) $purchase['amount']), (string) $purchase['public_reference']);
            if ((string) ($result['ResponseCode'] ?? '') !== '0' || empty($result['CheckoutRequestID']) || empty($result['MerchantRequestID'])) {
                $this->fail((int) $purchase['id'], (string) ($result['ResponseCode'] ?? 'STK_REJECTED'), (string) ($result['ResponseDescription'] ?? 'M-Pesa did not accept the request.'));
                return $this->getById((int) $purchase['id']);
            }
            $update = $this->pdo->prepare("UPDATE purchases SET status = 'pending', merchant_request_id = :merchant, checkout_request_id = :checkout WHERE id = :id AND status IN ('initiating','unknown')");
            $update->execute(['merchant' => $result['MerchantRequestID'], 'checkout' => $result['CheckoutRequestID'], 'id' => (int) $purchase['id']]);
            $this->processQueuedCallback((string) $result['CheckoutRequestID']);
        } catch (ProviderTransportException $exception) {
            error_log('M-Pesa STK request failed for purchase ' . $purchaseId . ': ' . $exception->getMessage());
            if ($exception->outcomeUnknown) {
                $this->pdo->prepare("UPDATE purchases SET status = 'unknown', result_description = 'STK request outcome is being reconciled' WHERE id = :id AND status = 'initiating'")->execute(['id' => (int) $purchase['id']]);
            } else {
                $this->fail((int) $purchase['id'], 'PROVIDER_UNAVAILABLE', mb_substr($exception->getMessage(), 0, 250));
            }
        } catch (Throwable $exception) {
            error_log('Unexpected M-Pesa STK initiation error for purchase ' . $purchaseId . ': ' . $exception->getMessage());
            $this->pdo->prepare("UPDATE purchases SET status = 'unknown', result_description = 'STK request outcome is being reconciled' WHERE id = :id AND status = 'initiating'")->execute(['id' => (int) $purchase['id']]);
        }
        return $this->getById((int) $purchase['id']);
    }

    public function handleCallback(array $payload): bool
    {
        $callback = $payload['Body']['stkCallback'] ?? null;
        if (!is_array($callback) || empty($callback['CheckoutRequestID'])) return false;
        $checkoutId = (string) $callback['CheckoutRequestID'];
        $statement = $this->pdo->prepare('SELECT * FROM purchases WHERE checkout_request_id = :checkout LIMIT 1');
        $statement->execute(['checkout' => $checkoutId]);
        $purchase = $statement->fetch();
        if (!$purchase) {
            $json = json_encode($payload, JSON_THROW_ON_ERROR);
            $inbox = $this->pdo->prepare('INSERT IGNORE INTO mpesa_callback_inbox (checkout_request_id, payload, payload_sha256) VALUES (:checkout, :payload, :sha)');
            $inbox->execute(['checkout' => $checkoutId, 'payload' => $json, 'sha' => hash('sha256', $json)]);
            return false;
        }
        if (!empty($purchase['merchant_request_id']) && !hash_equals((string) $purchase['merchant_request_id'], (string) ($callback['MerchantRequestID'] ?? ''))) return false;
        $resultCode = (string) ($callback['ResultCode'] ?? 'UNKNOWN');
        $resultDescription = (string) ($callback['ResultDesc'] ?? 'M-Pesa payment result received.');
        $this->pdo->prepare('UPDATE purchases SET callback_received_at = CURRENT_TIMESTAMP WHERE id = :id')->execute(['id' => (int) $purchase['id']]);
        if ($resultCode !== '0') {
            $this->fail((int) $purchase['id'], $resultCode, mb_substr($resultDescription, 0, 250));
            return true;
        }

        $metadata = [];
        foreach (($callback['CallbackMetadata']['Item'] ?? []) as $item) {
            if (isset($item['Name'])) $metadata[(string) $item['Name']] = $item['Value'] ?? null;
        }
        $receipt = trim((string) ($metadata['MpesaReceiptNumber'] ?? ''));
        $callbackAmount = $metadata['Amount'] ?? null;
        $callbackPhone = isset($metadata['PhoneNumber']) ? $this->normalizePhone((string) $metadata['PhoneNumber']) : '';
        if ($receipt === '' || $callbackAmount === null || (int) $callbackAmount !== (int) round((float) $purchase['amount']) || $callbackPhone !== (string) $purchase['customer_phone']) return false;
        $purchasedAt = null;
        if (isset($metadata['TransactionDate'])) {
            $transactionDate = (string) $metadata['TransactionDate'];
            $parsedDate = \DateTimeImmutable::createFromFormat('!YmdHis', $transactionDate, new \DateTimeZone('Africa/Nairobi'));
            if ($parsedDate && $parsedDate->format('YmdHis') === $transactionDate) $purchasedAt = $parsedDate->format('Y-m-d H:i:s');
        }
        return $this->completePaid((int) $purchase['id'], $receipt, $purchasedAt);
    }

    public function statusForBrowser(string $reference, string $sessionId): array
    {
        $query = $this->pdo->prepare('SELECT * FROM purchases WHERE public_reference = :reference AND browser_session_hash = :session_hash LIMIT 1');
        $query->execute(['reference' => $reference, 'session_hash' => hash('sha256', $sessionId)]);
        $purchase = $query->fetch();
        if (!$purchase) throw new RuntimeException('This checkout was not found in your browser session.');
        if ($purchase['status'] === 'initiating') {
            $stale = $this->pdo->prepare(
                "UPDATE purchases SET status = 'unknown', result_description = 'STK response was interrupted; reconcile against the Safaricom transaction record.'
                 WHERE id = :id AND status = 'initiating' AND created_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 60 SECOND)"
            );
            $stale->execute(['id' => (int) $purchase['id']]);
            if ($stale->rowCount() === 1) {
                $refresh = $this->pdo->prepare('SELECT * FROM purchases WHERE id = :id');
                $refresh->execute(['id' => (int) $purchase['id']]);
                $purchase = $refresh->fetch();
            }
        }
        if (in_array($purchase['status'], ['pending', 'unknown', 'paid_waiting_receipt'], true) && !empty($purchase['checkout_request_id'])) {
            $this->reconcile($purchase);
            $purchase = $this->getById((int) $purchase['id']);
        }
        return $this->publicPurchase($purchase);
    }

    public function reconcileOutstanding(): void
    {
        $rows = $this->pdo->query(
            "SELECT * FROM purchases
             WHERE status IN ('pending', 'unknown', 'paid_waiting_receipt') AND checkout_request_id IS NOT NULL
               AND (last_status_check_at IS NULL OR last_status_check_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 15 SECOND))
             ORDER BY created_at ASC LIMIT 20"
        )->fetchAll();
        foreach ($rows as $purchase) $this->reconcile($purchase);
    }

    public function confirmFromAdmin(string $reference, string $receipt): bool
    {
        $receipt = strtoupper(trim($receipt));
        if (!preg_match('/^[A-Z0-9]{6,20}$/', $receipt)) throw new RuntimeException('Enter the M-Pesa receipt exactly as shown in the Safaricom transaction record.');
        $query = $this->pdo->prepare('SELECT id, status FROM purchases WHERE public_reference = :reference LIMIT 1');
        $query->execute(['reference' => $reference]);
        $purchase = $query->fetch();
        if (!$purchase || !in_array($purchase['status'], ['pending', 'unknown', 'paid_waiting_receipt'], true)) {
            throw new RuntimeException('This payment is no longer waiting for reconciliation.');
        }
        if (!$this->completePaid((int) $purchase['id'], $receipt)) throw new RuntimeException('The tickets could not be issued. Check inventory reservations and try again.');
        return true;
    }

    public function releaseUnknownFromAdmin(string $reference): void
    {
        $query = $this->pdo->prepare('SELECT id, status, checkout_request_id FROM purchases WHERE public_reference = :reference LIMIT 1');
        $query->execute(['reference' => $reference]);
        $purchase = $query->fetch();
        if (!$purchase || $purchase['status'] !== 'unknown' || $purchase['checkout_request_id'] !== null) {
            throw new RuntimeException('Only a request with no Daraja checkout ID can be released here.');
        }
        $this->fail((int) $purchase['id'], 'ADMIN_VERIFIED_NO_PAYMENT', 'Admin verified no payment in the Safaricom business transaction record.');
    }

    private function reconcile(array $purchase): void
    {
        $claim = $this->pdo->prepare(
            "UPDATE purchases SET last_status_check_at = CURRENT_TIMESTAMP
             WHERE id = :id AND status IN ('pending','unknown','paid_waiting_receipt')
               AND (last_status_check_at IS NULL OR last_status_check_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 15 SECOND))"
        );
        $claim->execute(['id' => (int) $purchase['id']]);
        if ($claim->rowCount() !== 1) return;
        try {
            $result = $this->mpesa->query((string) $purchase['checkout_request_id']);
        } catch (Throwable) {
            return;
        }
        if (!empty($result['CheckoutRequestID']) && !hash_equals((string) $purchase['checkout_request_id'], (string) $result['CheckoutRequestID'])) return;
        if (!empty($purchase['merchant_request_id']) && !empty($result['MerchantRequestID'])
            && !hash_equals((string) $purchase['merchant_request_id'], (string) $result['MerchantRequestID'])) return;
        $resultCode = (string) ($result['ResultCode'] ?? '');
        if ($resultCode === '0') {
            $receipt = trim((string) ($result['MpesaReceiptNumber'] ?? ''));
            if ($receipt !== '') $this->completePaid((int) $purchase['id'], $receipt);
            else $this->waitForReceipt((int) $purchase['id'], $resultCode, (string) ($result['ResultDesc'] ?? 'Payment confirmed; waiting for transaction receipt.'));
        } elseif (in_array($resultCode, ['1', '2', '3', '4', '5', '6', '7', '8', '11', '17', '26', '1019', '1025', '1032', '1037', '2001'], true)) {
            $this->fail((int) $purchase['id'], $resultCode, (string) ($result['ResultDesc'] ?? 'M-Pesa payment was not completed.'));
        } elseif ($resultCode !== '') {
            $update = $this->pdo->prepare("UPDATE purchases SET result_description = :description WHERE id = :id AND status IN ('pending','unknown')");
            $update->execute(['description' => mb_substr((string) ($result['ResultDesc'] ?? 'Payment is still being validated.'), 0, 250), 'id' => (int) $purchase['id']]);
        }
    }

    private function completePaid(int $purchaseId, string $receipt, ?string $transactionTime = null): bool
    {
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare('SELECT * FROM purchases WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $purchaseId]);
            $purchase = $lock->fetch();
            if (!$purchase || $purchase['status'] === 'paid') {
                $this->pdo->commit();
                return $purchase !== false;
            }
            if (!in_array($purchase['status'], ['pending', 'unknown', 'paid_waiting_receipt'], true)) {
                $this->pdo->commit();
                return false;
            }
            $itemsQuery = $this->pdo->prepare(
                'SELECT pi.id AS item_id, pi.event_ticket_id, pi.ticket_name, pi.quantity, pi.unit_price, et.ticket_key, e.title AS event_title, e.starts_at, e.id AS event_id, et.quantity_reserved, p.customer_name
                 FROM purchase_items pi JOIN event_tickets et ON et.id = pi.event_ticket_id
                 JOIN events e ON e.id = et.event_id JOIN purchases p ON p.id = pi.purchase_id
                 WHERE pi.purchase_id = :purchase_id ORDER BY et.id FOR UPDATE'
            );
            $itemsQuery->execute(['purchase_id' => $purchaseId]);
            $items = $itemsQuery->fetchAll();
            if (!$items) throw new RuntimeException('Purchase has no ticket items.');
            $moveStock = $this->pdo->prepare(
                'UPDATE event_tickets SET quantity_reserved = quantity_reserved - :release_qty,
                 quantity_sold = quantity_sold + :sold_qty WHERE id = :ticket_id AND quantity_reserved >= :reserved_check'
            );
            foreach ($items as $item) {
                $quantity = (int) $item['quantity'];
                $moveStock->execute(['release_qty' => $quantity, 'sold_qty' => $quantity, 'ticket_id' => (int) $item['event_ticket_id'], 'reserved_check' => $quantity]);
                if ($moveStock->rowCount() !== 1) throw new RuntimeException('Ticket reservation is inconsistent; purchase remains for reconciliation.');
            }
            $paidAt = $transactionTime ?? (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Nairobi')))->format('Y-m-d H:i:s');
            $issue = $this->pdo->prepare(
                'INSERT INTO issued_tickets (purchase_item_id, event_id, event_ticket_id, ticket_code, event_title, ticket_name, unit_price, ticket_holder_name, event_starts_at, mpesa_receipt, purchased_at, qr_payload)
                 VALUES (:item_id, :event_id, :ticket_id, :code, :event_title, :ticket_name, :unit_price, :holder_name, :event_starts_at, :receipt, :purchased_at, :qr_payload)'
            );
            foreach ($items as $item) {
                for ($index = 0; $index < (int) $item['quantity']; $index++) {
                    $ticketCode = 'HA' . strtoupper(bin2hex(random_bytes(12)));
                    $signatureBase = implode('|', [$ticketCode, $purchase['public_reference'], $receipt, $paidAt]);
                    $qrPayload = json_encode([
                        'ticket_id' => $ticketCode,
                        'purchase_id' => (string) $purchase['public_reference'],
                        'mpesa_transaction_id' => $receipt,
                        'purchased_at' => $paidAt,
                        'signature' => hash_hmac('sha256', $signatureBase, $this->config->appKey),
                    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                    $issue->execute([
                        'item_id' => (int) $item['item_id'],
                        'event_id' => (int) $item['event_id'],
                        'ticket_id' => (int) $item['event_ticket_id'],
                        'code' => $ticketCode,
                        'event_title' => $item['event_title'],
                        'ticket_name' => $item['ticket_name'],
                        'unit_price' => $item['unit_price'],
                        'holder_name' => $item['customer_name'],
                        'event_starts_at' => $item['starts_at'],
                        'receipt' => $receipt,
                        'purchased_at' => $paidAt,
                        'qr_payload' => $qrPayload,
                    ]);
                }
            }
            $ledgerInsert = $this->pdo->prepare(
                'INSERT IGNORE INTO event_revenue_ledger
                    (purchase_id, event_id, event_title, event_ticket_id, ticket_key, ticket_name, quantity, unit_price, revenue_amount, mpesa_receipt, recorded_at)
                 VALUES (:purchase_id, :event_id, :event_title, :event_ticket_id, :ticket_key, :ticket_name, :quantity, :unit_price, :revenue_amount, :mpesa_receipt, :recorded_at)'
            );
            foreach ($items as $item) {
                $qty = (int) $item['quantity'];
                $unitPrice = (float) $item['unit_price'];
                try {
                    $ledgerInsert->execute([
                        'purchase_id' => $purchaseId,
                        'event_id' => (int) $item['event_id'],
                        'event_title' => (string) $item['event_title'],
                        'event_ticket_id' => (int) $item['event_ticket_id'],
                        'ticket_key' => (string) ($item['ticket_key'] ?? ''),
                        'ticket_name' => (string) $item['ticket_name'],
                        'quantity' => $qty,
                        'unit_price' => number_format($unitPrice, 2, '.', ''),
                        'revenue_amount' => number_format(round($qty * $unitPrice, 2), 2, '.', ''),
                        'mpesa_receipt' => $receipt,
                        'recorded_at' => $paidAt,
                    ]);
                } catch (\PDOException $ledgerException) {
                    if ($ledgerException->getCode() !== '42S02') throw $ledgerException;
                }
            }
            $update = $this->pdo->prepare("UPDATE purchases SET status = 'paid', mpesa_receipt = :receipt, paid_at = :paid_at, result_code = '0', result_description = 'Payment completed', email_status = 'queued' WHERE id = :id");
            $update->execute(['receipt' => $receipt, 'paid_at' => $paidAt, 'id' => $purchaseId]);
            $this->pdo->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Ticket issue transaction failed for purchase ' . $purchaseId . ': ' . $exception->getMessage());
            return false;
        }
    }

    private function waitForReceipt(int $purchaseId, string $code, string $description): void
    {
        $update = $this->pdo->prepare("UPDATE purchases SET status = 'paid_waiting_receipt', result_code = :code, result_description = :description WHERE id = :id AND status IN ('pending','unknown','paid_waiting_receipt')");
        $update->execute(['code' => $code, 'description' => mb_substr($description, 0, 250), 'id' => $purchaseId]);
    }

    private function fail(int $purchaseId, string $code, string $description): void
    {
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare('SELECT status FROM purchases WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $purchaseId]);
            $status = $lock->fetchColumn();
            if (!in_array($status, ['initiating', 'pending', 'unknown'], true)) {
                $this->pdo->commit();
                return;
            }
            $items = $this->pdo->prepare('SELECT event_ticket_id, quantity FROM purchase_items WHERE purchase_id = :id ORDER BY event_ticket_id FOR UPDATE');
            $items->execute(['id' => $purchaseId]);
            $release = $this->pdo->prepare('UPDATE event_tickets SET quantity_reserved = GREATEST(0, quantity_reserved - :quantity) WHERE id = :ticket_id');
            foreach ($items->fetchAll() as $item) $release->execute(['quantity' => (int) $item['quantity'], 'ticket_id' => (int) $item['event_ticket_id']]);
            $update = $this->pdo->prepare("UPDATE purchases SET status = 'failed', result_code = :code, result_description = :description WHERE id = :id");
            $update->execute(['code' => mb_substr($code, 0, 20), 'description' => mb_substr($description, 0, 250), 'id' => $purchaseId]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Payment failure reconciliation failed: ' . $exception->getMessage());
        }
    }

    private function processQueuedCallback(string $checkoutId): void
    {
        $statement = $this->pdo->prepare('SELECT id, payload FROM mpesa_callback_inbox WHERE checkout_request_id = :checkout AND handled_at IS NULL ORDER BY id');
        $statement->execute(['checkout' => $checkoutId]);
        foreach ($statement->fetchAll() as $callback) {
            $payload = json_decode((string) $callback['payload'], true);
            if (is_array($payload) && $this->handleCallback($payload)) {
                $this->pdo->prepare('UPDATE mpesa_callback_inbox SET handled_at = CURRENT_TIMESTAMP WHERE id = :id')->execute(['id' => (int) $callback['id']]);
            }
        }
    }

    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[\s+()-]/', '', trim($phone)) ?? '';
        if (str_starts_with($phone, '0')) $phone = '254' . substr($phone, 1);
        if (str_starts_with($phone, '7') || str_starts_with($phone, '1')) $phone = '254' . $phone;
        if (!preg_match('/^254[17]\d{8}$/', $phone)) throw new RuntimeException('Enter the last 9 digits of your Kenyan M-Pesa number, such as 712345678.');
        return $phone;
    }

    private function getById(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM purchases WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $this->publicPurchase($statement->fetch() ?: []);
    }

    private function publicPurchase(array $purchase): array
    {
        $status = (string) ($purchase['status'] ?? 'unknown');
        $emailStatus = (string) ($purchase['email_status'] ?? 'queued');
        $message = match ($status) {
            'paid' => match ($emailStatus) {
                'sent' => 'Payment confirmed. Your tickets have been sent to your email.',
                'failed' => 'Payment confirmed. Ticket email delivery needs a retry; your purchase and tickets are saved securely.',
                'sending' => 'Payment confirmed. Your individual QR tickets are being emailed now.',
                default => 'Payment confirmed. Your individual QR tickets are queued for email delivery.',
            },
            'failed' => 'The payment was not completed. ' . ((string) ($purchase['result_description'] ?? 'You can try again.')),
            'paid_waiting_receipt' => 'M-Pesa reports payment success. We are validating the transaction receipt before issuing tickets. Keep this page open or return shortly.',
            'unknown' => empty($purchase['checkout_request_id'])
                ? 'We could not confirm whether M-Pesa received the request. Do not start a second payment; the team will reconcile it against the M-Pesa transaction record.'
                : 'We are checking whether M-Pesa received your request. Do not start another payment yet.',
            default => 'Validating your M-Pesa payment. Please approve the prompt on your phone and keep this page open.',
        };
        return [
            'reference' => (string) ($purchase['public_reference'] ?? ''),
            'status' => $status,
            'message' => $message,
            'amount' => (float) ($purchase['amount'] ?? 0),
            'receipt' => $status === 'paid' ? (string) ($purchase['mpesa_receipt'] ?? '') : null,
            'emailStatus' => $emailStatus,
            'terminal' => in_array($status, ['paid', 'failed'], true),
        ];
    }
}
