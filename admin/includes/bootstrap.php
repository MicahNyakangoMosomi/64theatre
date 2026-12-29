<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function admin_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_csrf_valid(): bool
{
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

function admin_display_name(string $name, string $email): string
{
    $name = trim($name);
    if ($name !== '') return $name;
    $local = strtok($email, '@') ?: 'Admin';
    return ucwords(str_replace(['.', '_', '-'], ' ', $local));
}

function admin_current_name(): string
{
    return admin_display_name((string) ($_SESSION['admin_name'] ?? ''), (string) ($_SESSION['admin_email'] ?? ''));
}

function admin_initials(string $name, string $email): string
{
    $display = admin_display_name($name, $email);
    $parts = preg_split('/\s+/', trim($display)) ?: [];
    if (count($parts) >= 2) {
        return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return strtoupper(mb_substr($display, 0, 2));
}

function admin_log(PDO $pdo, string $action, string $entityType, ?int $entityId, string $entityLabel, ?string $details = null): void
{
    try {
        $adminId = isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null;
        $adminEmail = (string) ($_SESSION['admin_email'] ?? '');
        $adminName = admin_current_name();
        $stmt = $pdo->prepare(
            'INSERT INTO admin_audit_logs (admin_id, admin_name, admin_email, action, entity_type, entity_id, entity_label, details)
             VALUES (:admin_id, :admin_name, :admin_email, :action, :entity_type, :entity_id, :entity_label, :details)'
        );
        $stmt->execute([
            'admin_id' => $adminId,
            'admin_name' => mb_substr($adminName, 0, 120),
            'admin_email' => mb_substr($adminEmail, 0, 254),
            'action' => mb_substr($action, 0, 60),
            'entity_type' => mb_substr($entityType, 0, 40),
            'entity_id' => $entityId,
            'entity_label' => mb_substr($entityLabel, 0, 200),
            'details' => $details !== null ? mb_substr($details, 0, 2000) : null,
        ]);
    } catch (Throwable $exception) {
        error_log('Admin audit log write failed: ' . $exception->getMessage());
    }
}

function admin_action_meta(string $action): array
{
    return match ($action) {
        'event_created' => ['label' => 'Created event', 'tone' => 'green'],
        'event_updated' => ['label' => 'Edited event', 'tone' => 'blue'],
        'event_deleted' => ['label' => 'Deleted event', 'tone' => 'red'],
        'admin_created' => ['label' => 'Added admin', 'tone' => 'purple'],
        'purchase_confirmed' => ['label' => 'Confirmed payment', 'tone' => 'green'],
        'purchase_released' => ['label' => 'Released payment', 'tone' => 'amber'],
        'ticket_email_retried' => ['label' => 'Retried ticket email', 'tone' => 'blue'],
        'production_created' => ['label' => 'Added film', 'tone' => 'green'],
        'production_updated' => ['label' => 'Edited film', 'tone' => 'blue'],
        'production_deleted' => ['label' => 'Deleted film', 'tone' => 'red'],
        default => ['label' => ucwords(str_replace('_', ' ', $action)), 'tone' => 'neutral'],
    };
}

function admin_format_kes(float $amount, bool $compact = false): string
{
    if ($compact) {
        if ($amount >= 1000000) return 'KES ' . rtrim(rtrim(number_format($amount / 1000000, 1), '0'), '.') . 'M';
        if ($amount >= 1000) return 'KES ' . rtrim(rtrim(number_format($amount / 1000, 1), '0'), '.') . 'K';
        return 'KES ' . number_format($amount, 0);
    }
    return 'KES ' . number_format($amount, 2);
}
