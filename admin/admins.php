<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$error = '';
$success = '';
$formName = '';
$formEmail = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!admin_csrf_valid()) {
        $error = 'Your session expired. Refresh this page and try again.';
    } else {
        $formName = trim((string) ($_POST['name'] ?? ''));
        $formEmail = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if ($formName === '' || mb_strlen($formName) > 120) {
            $error = 'Enter the new admin’s full name (up to 120 characters).';
        } elseif (!filter_var($formEmail, FILTER_VALIDATE_EMAIL) || strlen($formEmail) > 254) {
            $error = 'Enter a valid email address for the new admin.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters long.';
        } elseif (!hash_equals($password, $confirm)) {
            $error = 'Passwords do not match.';
        } else {
            try {
                $check = $pdo->prepare('SELECT id FROM admins WHERE email = :email LIMIT 1');
                $check->execute(['email' => $formEmail]);
                if ($check->fetchColumn()) {
                    $error = 'An admin account with that email already exists.';
                } else {
                    $insert = $pdo->prepare(
                        'INSERT INTO admins (name, email, password_hash, created_by)
                         VALUES (:name, :email, :password_hash, :created_by)'
                    );
                    $insert->execute([
                        'name' => $formName,
                        'email' => $formEmail,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'created_by' => (int) $_SESSION['admin_id'],
                    ]);
                    $newAdminId = (int) $pdo->lastInsertId();
                    admin_log(
                        $pdo,
                        'admin_created',
                        'admin',
                        $newAdminId,
                        $formName . ' (' . $formEmail . ')',
                        'Created new administrator account'
                    );
                    $success = 'Admin account created for ' . $formName . ' (' . $formEmail . ').';
                    $formName = '';
                    $formEmail = '';
                }
            } catch (Throwable $exception) {
                error_log('Create admin failed: ' . $exception->getMessage());
                $error = 'Could not create the admin account. Please try again.';
            }
        }
    }
}

$admins = $pdo->query(
    "SELECT a.id, a.name, a.email, a.created_at,
            creator.name AS creator_name, creator.email AS creator_email,
            (SELECT COUNT(*) FROM admin_audit_logs l WHERE l.admin_id = a.id) AS action_count
     FROM admins a
     LEFT JOIN admins creator ON creator.id = a.created_by
     ORDER BY a.created_at ASC, a.id ASC"
)->fetchAll();

// Audit log filters
$filterAdmin = filter_var($_GET['admin'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$filterAction = trim((string) ($_GET['action'] ?? ''));

$auditSql = "SELECT admin_id, admin_name, admin_email, action, entity_type, entity_id, entity_label, details, created_at
             FROM admin_audit_logs WHERE 1=1";
$auditParams = [];
if ($filterAdmin > 0) {
    $auditSql .= ' AND admin_id = :admin_id';
    $auditParams['admin_id'] = $filterAdmin;
}
if ($filterAction !== '') {
    $auditSql .= ' AND action = :action';
    $auditParams['action'] = $filterAction;
}
$auditSql .= ' ORDER BY created_at DESC, id DESC LIMIT 120';
$auditStmt = $pdo->prepare($auditSql);
$auditStmt->execute($auditParams);
$auditLogs = $auditStmt->fetchAll();

$actionOptions = [
    'event_created' => 'Created event',
    'event_updated' => 'Edited event',
    'event_deleted' => 'Deleted event',
    'admin_created' => 'Added admin',
    'purchase_confirmed' => 'Confirmed payment',
    'purchase_released' => 'Released payment',
    'ticket_email_retried' => 'Retried ticket email',
    'production_created' => 'Added film',
    'production_updated' => 'Edited film',
    'production_deleted' => 'Deleted film',
];

$activeAdminPage = 'admins';
$adminName = admin_current_name();
$adminInitials = admin_initials((string) ($_SESSION['admin_name'] ?? ''), (string) ($_SESSION['admin_email'] ?? ''));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#a91f29">
  <title>Admins &amp; Activity Log | Hark Angel Films Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css">
  <link rel="stylesheet" href="../style/dashboard.css?v=analytics-1">
</head>
<body class="admin-app-page admin-dashboard-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main dashboard-main">
    <header class="admin-topbar dashboard-topbar">
      <span>HARK ANGEL / TEAM &amp; ACCOUNTABILITY</span>
      <div class="admin-user"><span class="avatar"><?= admin_escape($adminInitials) ?></span><span><b><?= admin_escape($adminName) ?></b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div>
    </header>
    <section class="dashboard-content dashboard-overview">
      <div class="dashboard-title-row">
        <div>
          <p class="eyebrow">ACCESS &amp; ACCOUNTABILITY</p>
          <h1>Admins &amp; Activity Log</h1>
          <p class="dashboard-intro">Add administrator accounts and track who created or edited events, confirmed payments, and changed site records.</p>
        </div>
      </div>

      <?php if ($success !== ''): ?><div class="admin-success" role="status"><?= admin_escape($success) ?></div><?php endif; ?>
      <?php if ($error !== ''): ?><div class="admin-error" role="alert"><?= admin_escape($error) ?></div><?php endif; ?>

      <section class="dashboard-widget-grid admin-team-grid">
        <!-- Add New Admin Form -->
        <article class="dashboard-widget">
          <header class="widget-heading">
            <div>
              <h2>Add New Admin</h2>
              <p>Grant dashboard access to another team member</p>
            </div>
          </header>
          <form method="post" class="add-admin-form">
            <input type="hidden" name="csrf_token" value="<?= admin_escape((string) $_SESSION['csrf_token']) ?>">
            <label>Full name<input type="text" name="name" maxlength="120" required placeholder="e.g. Jane Wanjiku" value="<?= admin_escape($formName) ?>"></label>
            <label>Email address<input type="email" name="email" maxlength="254" required placeholder="jane@harkangel.co.ke" value="<?= admin_escape($formEmail) ?>"></label>
            <label>Password<input type="password" name="password" minlength="8" autocomplete="new-password" required placeholder="At least 8 characters"></label>
            <label>Confirm password<input type="password" name="password_confirm" minlength="8" autocomplete="new-password" required placeholder="Re-enter password"></label>
            <button type="submit" class="primary-button add-admin-submit">Create admin account <span>＋</span></button>
          </form>
        </article>

        <!-- Existing Admins List -->
        <article class="dashboard-widget">
          <header class="widget-heading">
            <div>
              <h2>Current Administrators</h2>
              <p><?= count($admins) ?> active <?= count($admins) === 1 ? 'account' : 'accounts' ?></p>
            </div>
          </header>
          <div class="events-table-wrap report-table-wrap">
            <table class="events-table compact-table">
              <thead>
                <tr>
                  <th>ADMIN</th>
                  <th>ADDED BY</th>
                  <th>ACTIONS</th>
                  <th>JOINED</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($admins as $row):
                  $displayName = admin_display_name((string) ($row['name'] ?? ''), (string) $row['email']);
                  $isSelf = (int) $row['id'] === (int) $_SESSION['admin_id'];
                ?>
                  <tr>
                    <td>
                      <div class="admin-row-identity">
                        <span class="audit-avatar"><?= admin_escape(admin_initials((string) ($row['name'] ?? ''), (string) $row['email'])) ?></span>
                        <span><b><?= admin_escape($displayName) ?><?php if ($isSelf): ?> <span class="self-pill">You</span><?php endif; ?></b><small class="purchase-event-title"><?= admin_escape((string) $row['email']) ?></small></span>
                      </div>
                    </td>
                    <td><?= !empty($row['creator_email']) ? admin_escape(admin_display_name((string) ($row['creator_name'] ?? ''), (string) $row['creator_email'])) : 'Initial setup' ?></td>
                    <td><a href="admins.php?admin=<?= (int) $row['id'] ?>#audit-log" class="widget-link"><?= (int) $row['action_count'] ?> logged</a></td>
                    <td><?= admin_escape(date('d M Y', strtotime((string) $row['created_at']))) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </article>
      </section>

      <!-- Full Audit / Activity Log -->
      <article class="dashboard-widget" id="audit-log" style="margin-top:16px">
        <header class="widget-heading audit-heading">
          <div>
            <h2>Activity &amp; Change Log</h2>
            <p>Permanent record of admin changes across events, payments, and team accounts</p>
          </div>
          <form method="get" action="admins.php#audit-log" class="report-filter-bar">
            <select name="admin" onchange="this.form.submit()" aria-label="Filter by admin">
              <option value="0">All admins</option>
              <?php foreach ($admins as $a): ?>
                <option value="<?= (int) $a['id'] ?>" <?= $filterAdmin === (int) $a['id'] ? 'selected' : '' ?>><?= admin_escape(admin_display_name((string) ($a['name'] ?? ''), (string) $a['email'])) ?></option>
              <?php endforeach; ?>
            </select>
            <select name="action" onchange="this.form.submit()" aria-label="Filter by action">
              <option value="">All actions</option>
              <?php foreach ($actionOptions as $key => $label): ?>
                <option value="<?= admin_escape($key) ?>" <?= $filterAction === $key ? 'selected' : '' ?>><?= admin_escape($label) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if ($filterAdmin > 0 || $filterAction !== ''): ?>
              <a href="admins.php#audit-log" class="dashboard-secondary-button">Reset</a>
            <?php endif; ?>
          </form>
        </header>

        <?php if ($auditLogs): ?>
          <div class="events-table-wrap report-table-wrap">
            <table class="events-table">
              <thead>
                <tr>
                  <th>ADMIN</th>
                  <th>ACTION</th>
                  <th>TARGET</th>
                  <th>DETAILS</th>
                  <th>TIMESTAMP</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($auditLogs as $log):
                  $meta = admin_action_meta((string) $log['action']);
                ?>
                  <tr>
                    <td>
                      <b><?= admin_escape(admin_display_name((string) $log['admin_name'], (string) $log['admin_email'])) ?></b>
                      <small class="purchase-event-title"><?= admin_escape((string) $log['admin_email']) ?></small>
                    </td>
                    <td><span class="audit-badge audit-<?= admin_escape($meta['tone']) ?>"><?= admin_escape($meta['label']) ?></span></td>
                    <td>
                      <?php if ($log['entity_type'] === 'event' && !empty($log['entity_id']) && $log['action'] !== 'event_deleted'): ?>
                        <a class="widget-link" href="event-reports.php?event=<?= (int) $log['entity_id'] ?>"><?= admin_escape((string) $log['entity_label']) ?> ↗</a>
                      <?php else: ?>
                        <b><?= admin_escape((string) $log['entity_label']) ?></b>
                      <?php endif; ?>
                    </td>
                    <td><span class="audit-detail-text"><?= admin_escape((string) ($log['details'] ?: '—')) ?></span></td>
                    <td style="white-space:nowrap"><?= admin_escape(date('d M Y · H:i', strtotime((string) $log['created_at']))) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <div class="widget-empty upcoming-empty">No matching admin activity recorded yet. Every event creation, edit, deletion, payment reconciliation, and new admin addition is logged here automatically.</div>
        <?php endif; ?>
      </article>

      <footer class="dashboard-footer"><span>HARK ANGEL FILMS · ADMIN STUDIO</span><span>ADMIN ACCOUNTABILITY &amp; AUDIT TRAIL</span></footer>
    </section>
  </main>
</body>
</html>
