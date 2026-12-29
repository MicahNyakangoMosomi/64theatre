<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$eventId = filter_var($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['id'] ?? null) : ($_GET['id'] ?? null), FILTER_VALIDATE_INT);
if (!$eventId || $eventId < 1) {
    http_response_code(404);
    exit('Event not found.');
}

$eventStatement = $pdo->prepare('SELECT id, title, starts_at, venue, thumbnail_path FROM events WHERE id = :id LIMIT 1');
$eventStatement->execute(['id' => $eventId]);
$event = $eventStatement->fetch();
if (!$event) {
    http_response_code(404);
    exit('Event not found.');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_csrf_valid()) {
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        try {
            $delete = $pdo->prepare('DELETE FROM events WHERE id = :id');
            $delete->execute(['id' => $eventId]);
            admin_log(
                $pdo,
                'event_deleted',
                'event',
                $eventId,
                (string) $event['title'],
                'Venue: ' . (string) $event['venue'] . ' · Date: ' . date('d M Y, h:i A', strtotime((string) $event['starts_at']))
            );
            $thumbnailPath = (string) ($event['thumbnail_path'] ?? '');
            if (str_starts_with($thumbnailPath, 'user/assets/Thumbnail/') || str_starts_with($thumbnailPath, 'user/assets/uploads/events/')) {
                $uploadRoot = realpath(dirname(__DIR__) . '/user/assets');
                $imagePath = realpath(dirname(__DIR__) . '/' . $thumbnailPath);
                if ($uploadRoot && $imagePath && str_starts_with($imagePath, $uploadRoot . DIRECTORY_SEPARATOR) && is_file($imagePath)) {
                    unlink($imagePath);
                }
            }
            header('Location: events.php?deleted=1');
            exit;
        } catch (Throwable $exception) {
            $error = 'The event could not be deleted. Please try again.';
        }
    }
}

$activeAdminPage = 'events';
$eventDate = new DateTimeImmutable((string) $event['starts_at'], new DateTimeZone('Africa/Nairobi'));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#a91f29">
  <title>Confirm event deletion | Hark Angel Films Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css">
  <link rel="stylesheet" href="../style/dashboard.css">
</head>
<body class="admin-app-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main">
    <header class="admin-topbar"><span>HARK ANGEL / DELETE EVENT</span><div class="admin-user"><span class="avatar">HA</span><span><b>Administrator</b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div></header>
    <section class="dashboard-content admin-events-content">
      <p class="eyebrow">EVENT MANAGEMENT</p>
      <h1>Confirm deletion</h1>
      <section class="delete-confirm-card">
        <span class="delete-confirm-icon" aria-hidden="true">!</span>
        <div class="delete-confirm-copy"><h2>Delete “<?= admin_escape((string) $event['title']) ?>”?</h2><p>This permanently removes the event and its ticket options from the public site.</p>
          <div class="delete-event-summary"><b><?= admin_escape($eventDate->format('D, d M Y · h:i A')) ?></b><span><?= admin_escape((string) $event['venue']) ?></span></div>
          <?php if ($error !== ''): ?><p class="admin-error" role="alert"><?= admin_escape($error) ?></p><?php endif; ?>
          <form method="post" class="delete-confirm-actions"><input type="hidden" name="csrf_token" value="<?= admin_escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="id" value="<?= (int) $eventId ?>"><a class="cancel-delete-link" href="events.php">Cancel</a><button class="confirm-delete-button" type="submit">Delete event</button></form>
        </div>
      </section>
    </section>
  </main>
</body>
</html>
