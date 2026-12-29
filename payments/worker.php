<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/bootstrap.php';

$lock = $pdo->query("SELECT GET_LOCK('hark_angel_ticket_email_worker', 0)")->fetchColumn();
if ((int) $lock !== 1) exit(0);

$once = in_array('--once', $argv, true);
$mailer = new HarkAngel\Payment\TicketMailer($pdo);
$mailSettings = ['SMTP_HOST', 'SMTP_USERNAME', 'SMTP_PASSWORD', 'SMTP_FROM_EMAIL'];
$warnedMissingConfig = false;
$exitCode = 0;

try {
    do {
        try {
            payment_services()['purchases']->reconcileOutstanding();
        } catch (Throwable $exception) {
            error_log('Hark Angel payment reconciliation worker check failed: ' . $exception->getMessage());
        }
        $mailReady = true;
        foreach ($mailSettings as $setting) {
            if (hark_setting($setting) === '') $mailReady = false;
        }
        if (!$mailReady) {
            if (!$warnedMissingConfig) {
                error_log('Hark Angel ticket worker is waiting for SMTP settings in .env.');
                $warnedMissingConfig = true;
            }
        } else {
            $jobs = $pdo->query(
                "SELECT public_reference FROM purchases
                 WHERE status = 'paid' AND email_sent_at IS NULL
                   AND (email_status = 'queued'
                     OR (email_status = 'failed' AND (email_attempted_at IS NULL OR email_attempted_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 60 SECOND)))
                     OR (email_status = 'sending' AND (email_attempted_at IS NULL OR email_attempted_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 10 MINUTE))))
                 ORDER BY created_at ASC LIMIT 20"
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($jobs as $reference) $mailer->send((string) $reference);
        }
        if (!$once) sleep(5);
    } while (!$once);
} catch (Throwable $exception) {
    error_log('Hark Angel ticket email worker stopped after error: ' . $exception->getMessage());
    $exitCode = 1;
} finally {
    $pdo->query("SELECT RELEASE_LOCK('hark_angel_ticket_email_worker')");
}
exit($exitCode);
