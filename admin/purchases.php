<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/payments/bootstrap.php';

$error = '';
$success = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $reference = trim((string) ($_POST['reference'] ?? ''));
    $receipt = trim((string) ($_POST['receipt'] ?? ''));
    if (!admin_csrf_valid()) {
        $error = 'Your session expired. Refresh and try again.';
    } else {
        try {
            $services = payment_services();
            if (($_POST['action'] ?? 'confirm') === 'retry_email') {
                if (!$services['mailer']->queue($reference)) throw new RuntimeException('This ticket email cannot be queued right now.');
                $success = 'Ticket email queued for background delivery.';
            } elseif (($_POST['action'] ?? 'confirm') === 'release_unknown') {
                $services['purchases']->releaseUnknownFromAdmin($reference);
                $success = 'Unmatched request released after the no-payment check.';
            } else {
                $services['purchases']->confirmFromAdmin($reference, $receipt);
                $success = 'Payment reconciled. Individual tickets are queued for email delivery.';
            }
        } catch (Throwable $exception) {
            $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Payment reconciliation failed. Please review the server log.';
            if (!$exception instanceof RuntimeException) error_log('Admin payment reconciliation error: ' . $exception->getMessage());
        }
    }
}

$pdo->exec("UPDATE purchases SET status = 'unknown', result_description = 'STK response was interrupted; reconcile against the Safaricom transaction record.' WHERE status = 'initiating' AND created_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 60 SECOND)");
$purchases = $pdo->query(
    "SELECT p.public_reference, p.customer_email, p.customer_phone, p.amount, p.status, p.mpesa_receipt,
            p.checkout_request_id, p.result_description, p.email_status, p.created_at, e.title AS event_title,
            COALESCE(SUM(pi.quantity), 0) AS ticket_count
     FROM purchases p JOIN events e ON e.id = p.event_id
     LEFT JOIN purchase_items pi ON pi.purchase_id = p.id
     WHERE p.status <> 'failed'
     GROUP BY p.id ORDER BY p.created_at DESC LIMIT 150"
)->fetchAll();
$activeAdminPage = 'purchases';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Purchases | Hark Angel Films Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css"><link rel="stylesheet" href="../style/dashboard.css">
</head>
<body class="admin-app-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main">
    <header class="admin-topbar"><span>HARK ANGEL / PURCHASES</span><div class="admin-user"><span class="avatar">HA</span><span><b>Administrator</b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div></header>
    <section class="dashboard-content admin-events-content">
      <div class="admin-page-heading"><div><p class="eyebrow">PAYMENT MONITOR</p><h1>Purchases</h1><p class="dashboard-intro">M-Pesa requests, confirmations and issued ticket counts.</p></div></div>
      <?php if ($success !== ''): ?><div class="admin-success" role="status"><?= admin_escape($success) ?></div><?php endif; ?>
      <?php if ($error !== ''): ?><div class="admin-error" role="alert"><?= admin_escape($error) ?></div><?php endif; ?>
      <p class="purchase-reconcile-note">For a payment that is confirmed in the Safaricom M-Pesa business transaction record but is still waiting for its receipt callback, enter the exact receipt below. Verify the amount, phone number and purchase reference in the Safaricom record before confirming.</p>
      <div class="events-table-wrap"><table class="events-table purchases-table"><thead><tr><th>REFERENCE / EVENT</th><th>CUSTOMER</th><th>TOTAL</th><th>TICKETS</th><th>STATUS</th><th>M-PESA RECEIPT</th><th>CREATED</th></tr></thead><tbody>
        <?php foreach ($purchases as $purchase): ?>
          <tr><td><b><?= admin_escape((string) $purchase['public_reference']) ?></b><small class="purchase-event-title"><?= admin_escape((string) $purchase['event_title']) ?></small></td><td><?= admin_escape((string) $purchase['customer_email']) ?><small class="purchase-event-title"><?= admin_escape((string) $purchase['customer_phone']) ?></small></td><td>KES <?= number_format((float) $purchase['amount'], 2) ?></td><td><?= (int) $purchase['ticket_count'] ?></td><td><span class="status-pill <?= $purchase['status'] === 'paid' ? 'purchase-paid' : 'purchase-pending' ?>"><?= admin_escape(ucwords(str_replace('_', ' ', (string) $purchase['status']))) ?></span><?php if ($purchase['result_description']): ?><small class="purchase-event-title"><?= admin_escape((string) $purchase['result_description']) ?></small><?php endif; ?></td><td>
            <?php if (in_array($purchase['status'], ['unknown', 'pending', 'paid_waiting_receipt'], true)): ?>
              <form method="post" class="purchase-reconcile-form"><input type="hidden" name="csrf_token" value="<?= admin_escape((string) $_SESSION['csrf_token']) ?>"><input type="hidden" name="reference" value="<?= admin_escape((string) $purchase['public_reference']) ?>"><input name="receipt" maxlength="20" pattern="[A-Za-z0-9]{6,20}" placeholder="Receipt" required aria-label="M-Pesa receipt for <?= admin_escape((string) $purchase['public_reference']) ?>"><button type="submit">Verify & issue</button></form>
            <?php else: ?><?= admin_escape((string) ($purchase['mpesa_receipt'] ?? '—')) ?><?php endif; ?>
            <?php if ($purchase['status'] === 'paid' && $purchase['email_status'] !== 'sent'): ?><form method="post" class="purchase-release-form"><input type="hidden" name="csrf_token" value="<?= admin_escape((string) $_SESSION['csrf_token']) ?>"><input type="hidden" name="reference" value="<?= admin_escape((string) $purchase['public_reference']) ?>"><input type="hidden" name="action" value="retry_email"><button type="submit">Retry ticket email</button></form><?php endif; ?>
            <?php if ($purchase['status'] === 'unknown' && $purchase['checkout_request_id'] === null): ?><form method="post" class="purchase-release-form" onsubmit="return confirm('Confirm you verified there is no payment in the Safaricom business transaction record. Release this stock reservation?');"><input type="hidden" name="csrf_token" value="<?= admin_escape((string) $_SESSION['csrf_token']) ?>"><input type="hidden" name="reference" value="<?= admin_escape((string) $purchase['public_reference']) ?>"><input type="hidden" name="action" value="release_unknown"><button type="submit">Verified no payment</button></form><?php endif; ?>
          </td><td><?= admin_escape(date('d M Y H:i', strtotime((string) $purchase['created_at']))) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$purchases): ?><tr><td colspan="7">No purchases recorded yet.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
  </main>
</body>
</html>
