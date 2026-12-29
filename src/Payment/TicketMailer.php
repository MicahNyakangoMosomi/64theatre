<?php
declare(strict_types=1);

namespace HarkAngel\Payment;

use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use PHPMailer\PHPMailer\PHPMailer;
use PDO;
use Throwable;

final class TicketMailer
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function isConfigured(): bool
    {
        foreach (['SMTP_HOST', 'SMTP_USERNAME', 'SMTP_PASSWORD', 'SMTP_FROM_EMAIL'] as $setting) {
            if (hark_setting($setting) === '') return false;
        }
        return true;
    }

    public function queue(string $reference): bool
    {
        $queue = $this->pdo->prepare(
            "UPDATE purchases SET email_status = 'queued', email_error = NULL
             WHERE public_reference = :reference AND status = 'paid' AND email_sent_at IS NULL
               AND email_status = 'failed'"
        );
        $queue->execute(['reference' => $reference]);
        if ($queue->rowCount() === 1) return true;
        $check = $this->pdo->prepare('SELECT email_status FROM purchases WHERE public_reference = :reference AND status = \'paid\' LIMIT 1');
        $check->execute(['reference' => $reference]);
        return in_array($check->fetchColumn(), ['queued', 'sending', 'sent'], true);
    }

    public function send(string $reference): bool
    {
        $claim = $this->pdo->prepare(
            "UPDATE purchases SET email_status = 'sending', email_attempted_at = CURRENT_TIMESTAMP
             WHERE public_reference = :reference AND status = 'paid' AND email_sent_at IS NULL
               AND (email_status = 'queued' OR (email_status = 'failed' AND (email_attempted_at IS NULL OR email_attempted_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 60 SECOND))) OR (email_status = 'sending' AND (email_attempted_at IS NULL OR email_attempted_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 10 MINUTE))))"
        );
        $claim->execute(['reference' => $reference]);
        if ($claim->rowCount() !== 1) {
            $check = $this->pdo->prepare('SELECT email_sent_at FROM purchases WHERE public_reference = :reference');
            $check->execute(['reference' => $reference]);
            $sentAt = $check->fetchColumn();
            return $sentAt !== false && $sentAt !== null;
        }

        try {
            $query = $this->pdo->prepare(
                'SELECT p.customer_email, p.public_reference, p.amount, p.mpesa_receipt, p.paid_at,
                        it.ticket_code, it.event_title, it.ticket_name, it.unit_price, it.ticket_holder_name, it.event_starts_at, it.purchased_at, it.qr_payload
                 FROM purchases p JOIN purchase_items pi ON pi.purchase_id = p.id
                 JOIN issued_tickets it ON it.purchase_item_id = pi.id
                 WHERE p.public_reference = :reference ORDER BY it.id'
            );
            $query->execute(['reference' => $reference]);
            $rows = $query->fetchAll();
            if (!$rows) throw new \RuntimeException('No issued tickets were found for this payment.');
            $pdf = $this->renderPdf($rows);
            $this->sendMail((string) $rows[0]['customer_email'], $reference, $pdf);
            $sent = $this->pdo->prepare("UPDATE purchases SET email_status = 'sent', email_sent_at = CURRENT_TIMESTAMP, email_error = NULL WHERE public_reference = :reference");
            $sent->execute(['reference' => $reference]);
            return true;
        } catch (Throwable $exception) {
            error_log('Ticket email failed for purchase ' . $reference . ': ' . $exception->getMessage());
            $failed = $this->pdo->prepare("UPDATE purchases SET email_status = 'failed', email_error = :error WHERE public_reference = :reference");
            $failed->execute(['error' => mb_substr($exception->getMessage(), 0, 490), 'reference' => $reference]);
            return false;
        }
    }

    private function renderPdf(array $tickets): string
    {
        $pages = [];
        foreach ($tickets as $ticket) {
            $qr = new QrCode(
                data: (string) $ticket['qr_payload'],
                encoding: new Encoding('UTF-8'),
                errorCorrectionLevel: ErrorCorrectionLevel::Medium,
                size: 400,
                margin: 10,
            );
            $qrSvg = (new SvgWriter())->write($qr)->getString();
            $qrImage = 'data:image/svg+xml;base64,' . base64_encode($qrSvg);
            $eventDate = (new \DateTimeImmutable((string) $ticket['event_starts_at'], new \DateTimeZone('Africa/Nairobi')))->format('l, d F Y - H:i');
            $ticketCode = $this->escape((string) $ticket['ticket_code']);
            $pages[] = '<section class="ticket-page"><article class="ticket-card"><header class="ticket-banner"><strong>THIS IS YOUR TICKET</strong><span>Show this on your phone or bring a printed copy to the venue</span></header><div class="ticket-body"><div class="brand-row"><div class="brand-mark">HA</div><strong>HARK ANGEL FILMS</strong><div class="checkin-code"><small>CHECK IN CODE / TICKET ID</small><b>' . $ticketCode . '</b></div></div><figure class="ticket-qr"><img src="' . $qrImage . '" alt="Unique ticket QR code"><figcaption>Present this code at the venue</figcaption></figure><section class="event-details"><div><small>SHOW NAME</small><h1>' . $this->escape((string) $ticket['event_title']) . '</h1></div><div><small>DATE AND TIME</small><b>' . $this->escape($eventDate) . '</b></div></section><section class="ticket-details"><div class="ticket-detail-row"><div><small>CUSTOMER NAME</small><b>' . $this->escape((string) $ticket['ticket_holder_name']) . '</b></div><div><small>TICKET TYPE</small><b>' . $this->escape((string) $ticket['ticket_name']) . '</b></div></div><div class="ticket-detail-row"><div><small>TICKET PRICE</small><b>KES ' . number_format((float) $ticket['unit_price'], 2) . '</b></div></div></section><footer>One admission - Keep this ticket and QR code private</footer></div></article></section>';
        }
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>@page{size:A4 portrait;margin:12mm}*{box-sizing:border-box}body{font-family:DejaVu Sans,sans-serif;color:#111;margin:0;background:#fff}.ticket-page{height:270mm;page-break-after:always;display:flex;align-items:center;justify-content:center}.ticket-page:last-child{page-break-after:auto}.ticket-card{width:154mm;border:2px solid #080808;border-radius:13mm;overflow:hidden;background:#fff}.ticket-banner{background:#050505;color:#fff;text-align:center;padding:8mm 5mm 6mm}.ticket-banner strong{display:block;font-size:21px;letter-spacing:.7px}.ticket-banner span{display:block;font-size:9px;margin-top:2mm}.ticket-body{padding:7mm 9mm 6mm}.brand-row{display:flex;align-items:center;gap:3mm;font-size:11px}.brand-mark{width:12mm;height:12mm;border:1.5px solid #111;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:9px;font-weight:bold}.checkin-code{margin-left:auto;text-align:right}.checkin-code small,.ticket-details small,.event-details small{display:block;font-size:7px;letter-spacing:.6px;color:#555;margin-bottom:1mm}.checkin-code b{font-size:8px;letter-spacing:.3px}.ticket-qr{margin:5mm auto 4mm;text-align:center}.ticket-qr img{width:74mm;height:74mm}.ticket-qr figcaption{font-size:7px;color:#555;margin-top:1mm}.event-details{border-top:1px solid #ddd;padding-top:3mm}.event-details h1{font-size:15px;line-height:1.15;margin:0 0 3mm}.event-details b{font-size:10px}.ticket-details{border-top:1px dashed #999;margin-top:4mm;padding-top:4mm}.ticket-detail-row{display:table;width:100%;table-layout:fixed;margin-bottom:4mm}.ticket-detail-row>div{display:table-cell;width:50%;vertical-align:top;padding-right:3mm}.ticket-details b{display:block;font-size:10px;line-height:1.25;overflow-wrap:anywhere}.ticket-card footer{border-top:1px dashed #aaa;margin-top:4mm;padding-top:3mm;text-align:center;font-size:7px;color:#555}</style></head><body>' . implode('', $pages) . '</body></html>';
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();
        return $pdf->output();
    }

    private function sendMail(string $email, string $reference, string $pdf): void
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Timeout = 15;
        $mail->Host = hark_setting('SMTP_HOST');
        $mail->Port = (int) hark_setting('SMTP_PORT', '587');
        $mail->SMTPAuth = true;
        $mail->Username = hark_setting('SMTP_USERNAME');
        $mail->Password = hark_setting('SMTP_PASSWORD');
        $encryption = strtolower(hark_setting('SMTP_ENCRYPTION', 'tls'));
        if ($encryption === 'ssl') $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        elseif ($encryption === 'tls') $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(hark_setting('SMTP_FROM_EMAIL'), hark_setting('SMTP_FROM_NAME', 'Hark Angel Films'));
        $mail->addAddress($email);
        $mail->Subject = 'Your Hark Angel event tickets · ' . $reference;
        $mail->MessageID = '<tickets-' . $reference . '@harkangel.co.ke>';
        $mail->isHTML(true);
        $mail->Body = '<p>Your M-Pesa payment is confirmed. Your individual tickets are attached, with one ticket on each page. You can show a ticket on your phone when you arrive or bring a printed copy.</p><p>Purchase reference: <strong>' . $this->escape($reference) . '</strong></p><p>Each ticket has its own QR code and admits one person. Please keep the tickets private.</p>';
        $mail->AltBody = 'Your M-Pesa payment is confirmed. Your individual tickets are attached, with one ticket on each page. Show a ticket on your phone when you arrive or bring a printed copy. Each ticket has its own QR code and admits one person. Purchase reference: ' . $reference;
        $mail->addStringAttachment($pdf, 'Hark-Angel-Tickets-' . $reference . '.pdf', 'base64', 'application/pdf');
        $mail->send();
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
