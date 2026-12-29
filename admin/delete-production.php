<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$productionId = filter_var(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? ($_POST['id'] ?? null) : ($_GET['id'] ?? null), FILTER_VALIDATE_INT);
if (!$productionId || $productionId < 1) {
    http_response_code(404);
    exit('Film not found.');
}

$stmt = $pdo->prepare('SELECT id, title, category, thumbnail_path FROM productions WHERE id = :id LIMIT 1');
$stmt->execute(['id' => $productionId]);
$production = $stmt->fetch();
if (!$production) {
    http_response_code(404);
    exit('Film not found.');
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!admin_csrf_valid()) {
        $error = 'Your session expired. Refresh this page and try again.';
    } else {
        try {
            $del = $pdo->prepare('DELETE FROM productions WHERE id = :id');
            $del->execute(['id' => $productionId]);
            $thumb = (string) ($production['thumbnail_path'] ?? '');
            if (str_starts_with($thumb, 'user/assets/uploads/productions/')) {
                $assetsRoot = realpath(dirname(__DIR__) . '/user/assets');
                $path = realpath(dirname(__DIR__) . '/' . $thumb);
                if ($assetsRoot && $path && str_starts_with($path, $assetsRoot . DIRECTORY_SEPARATOR) && is_file($path)) {
                    unlink($path);
                }
            }
            admin_log($pdo, 'production_deleted', 'production', $productionId, (string) $production['title'], 'Category: ' . (string) $production['category']);
            header('Location: productions.php?deleted=1');
            exit;
        } catch (Throwable $exception) {
            $error = 'The film could not be deleted. Please try again.';
        }
    }
}

$activeAdminPage = 'productions';
$adminName = admin_current_name();
$adminInitials = admin_initials((string) ($_SESSION['admin_name'] ?? ''), (string) ($_SESSION['admin_email'] ?? ''));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#a91f29">
  <title>Confirm film deletion | Hark Angel Films Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css">
  <link rel="stylesheet" href="../style/dashboard.css?v=analytics-2">
</head>
<body class="admin-app-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main">
    <header class="admin-topbar">
      <span>HARK ANGEL / DELETE FILM</span>
      <div class="admin-user"><span class="avatar"><?= admin_escape($adminInitials) ?></span><span><b><?= admin_escape($adminName) ?></b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div>
    </header>
    <section class="dashboard-content admin-events-content">
      <p class="eyebrow">STORIES IN MOTION</p>
      <h1>Confirm deletion</h1>
      <section class="delete-confirm-card">
        <span class="delete-confirm-icon" aria-hidden="true">!</span>
        <div class="delete-confirm-copy">
          <h2>Delete “<?= admin_escape((string) $production['title']) ?>”?</h2>
          <p>This permanently removes the film and its uploaded thumbnail from the About Us Stories in Motion reel.</p>
          <div class="delete-event-summary"><b><?= admin_escape((string) $production['category']) ?></b></div>
          <?php if ($error !== ''): ?><p class="admin-error" role="alert"><?= admin_escape($error) ?></p><?php endif; ?>
          <form method="post" class="delete-confirm-actions">
            <input type="hidden" name="csrf_token" value="<?= admin_escape((string) $_SESSION['csrf_token']) ?>">
            <input type="hidden" name="id" value="<?= (int) $productionId ?>">
            <a class="cancel-delete-link" href="productions.php">Cancel</a>
            <button class="confirm-delete-button" type="submit">Delete film</button>
          </form>
        </div>
      </section>
    </section>
  </main>
</body>
</html>
