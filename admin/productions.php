<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$productions = $pdo->query(
    "SELECT p.*,
            creator.name AS creator_name, creator.email AS creator_email,
            editor.name AS editor_name, editor.email AS editor_email
     FROM productions p
     LEFT JOIN admins creator ON creator.id = p.created_by
     LEFT JOIN admins editor ON editor.id = p.updated_by
     ORDER BY p.sort_order ASC, p.id DESC"
)->fetchAll();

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
  <title>Productions | Hark Angel Films Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css">
  <link rel="stylesheet" href="../style/dashboard.css?v=analytics-2">
</head>
<body class="admin-app-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main">
    <header class="admin-topbar">
      <span>HARK ANGEL / STORIES IN MOTION</span>
      <div class="admin-user"><span class="avatar"><?= admin_escape($adminInitials) ?></span><span><b><?= admin_escape($adminName) ?></b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div>
    </header>
    <section class="dashboard-content admin-events-content">
      <div class="admin-page-heading">
        <div>
          <p class="eyebrow">ABOUT US · STORIES IN MOTION</p>
          <h1>Productions</h1>
          <p class="dashboard-intro">Previous films displayed in the scrolling reel on your About Us page. Recommended thumbnail: <b>800 × 1000 px</b> (4:5 portrait).</p>
        </div>
        <div class="dashboard-header-actions">
          <a class="dashboard-secondary-button" href="../about.php#productions" target="_blank" rel="noreferrer">View reel ↗</a>
          <a class="primary-button admin-action-link" href="add-production.php">Add film <span>＋</span></a>
        </div>
      </div>

      <?php if (isset($_GET['created'])): ?><div class="admin-success" role="status">Film added to Stories in Motion.</div><?php endif; ?>
      <?php if (isset($_GET['updated'])): ?><div class="admin-success" role="status">Film details updated.</div><?php endif; ?>
      <?php if (isset($_GET['deleted'])): ?><div class="admin-success" role="status">Film removed from Stories in Motion.</div><?php endif; ?>

      <?php if ($productions): ?>
        <div class="events-table-wrap">
          <table class="events-table">
            <thead>
              <tr>
                <th>FILM</th>
                <th>CATEGORY</th>
                <th>CREDIT / NOTE</th>
                <th>VIDEO LINK</th>
                <th>ORDER</th>
                <th>STATUS</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($productions as $item):
                $mark = trim((string) $item['mark']) !== '' ? (string) $item['mark'] : strtoupper(mb_substr((string) $item['title'], 0, 2));
              ?>
                <tr>
                  <td>
                    <div class="admin-event-name">
                      <?php if (!empty($item['thumbnail_path'])): ?>
                        <img class="prod-list-thumb" src="../<?= admin_escape((string) $item['thumbnail_path']) ?>" alt="">
                      <?php else: ?>
                        <span class="prod-list-mark"><?= admin_escape($mark) ?></span>
                      <?php endif; ?>
                      <span>
                        <b><?= admin_escape((string) $item['title']) ?></b>
                        <small>
                          <?= admin_escape(mb_strimwidth((string) $item['description'], 0, 62, '…')) ?>
                          <?php if (!empty($item['creator_email'])): ?> · By <?= admin_escape(admin_display_name((string) ($item['creator_name'] ?? ''), (string) $item['creator_email'])) ?><?php endif; ?>
                          <?php if (!empty($item['editor_email'])): ?> · Edited by <?= admin_escape(admin_display_name((string) ($item['editor_name'] ?? ''), (string) $item['editor_email'])) ?><?php endif; ?>
                        </small>
                      </span>
                    </div>
                  </td>
                  <td><?= admin_escape((string) $item['category']) ?></td>
                  <td><?= admin_escape((string) ($item['note'] ?: '—')) ?></td>
                  <td>
                    <?php if (!empty($item['video_url'])): ?>
                      <a class="widget-link" href="<?= admin_escape((string) $item['video_url']) ?>" target="_blank" rel="noopener noreferrer">Open video ↗</a>
                    <?php else: ?>
                      <span class="muted-meta">None</span>
                    <?php endif; ?>
                  </td>
                  <td><?= (int) $item['sort_order'] ?></td>
                  <td><span class="status-pill <?= $item['status'] === 'active' ? 'purchase-paid' : 'status-muted' ?>"><?= $item['status'] === 'active' ? 'Visible' : 'Hidden' ?></span></td>
                  <td>
                    <div class="event-row-actions">
                      <a class="table-edit-link" href="edit-production.php?id=<?= (int) $item['id'] ?>">Edit <span aria-hidden="true">↗</span></a>
                      <a class="table-delete-link" data-delete-production="<?= (int) $item['id'] ?>" data-production-title="<?= admin_escape((string) $item['title']) ?>" href="delete-production.php?id=<?= (int) $item['id'] ?>">Delete</a>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <section class="admin-empty-state">
          <span class="empty-event-mark">01 / FILMS</span>
          <h2>No films added yet.</h2>
          <p>Add your previous films with descriptions, optional video links, and 800 × 1000 px portrait thumbnails to showcase them in Stories in Motion.</p>
          <a class="primary-button admin-action-link" href="add-production.php">Add your first film <span>↗</span></a>
        </section>
      <?php endif; ?>
    </section>
  </main>

  <dialog class="delete-event-dialog" id="deleteProductionDialog" aria-labelledby="deleteProdTitle">
    <span class="delete-confirm-icon" aria-hidden="true">!</span>
    <div class="delete-dialog-copy">
      <p class="eyebrow">CONFIRM DELETION</p>
      <h2 id="deleteProdTitle">Delete film?</h2>
      <p>This permanently removes the film and its uploaded thumbnail from the Stories in Motion reel.</p>
      <form method="post" action="delete-production.php" class="delete-confirm-actions">
        <input type="hidden" name="csrf_token" value="<?= admin_escape((string) $_SESSION['csrf_token']) ?>">
        <input type="hidden" name="id" id="deleteProductionId">
        <button class="cancel-delete-link" type="button" data-close-delete-prod>Cancel</button>
        <button class="confirm-delete-button" type="submit">Delete film</button>
      </form>
    </div>
  </dialog>
  <script>
    const deleteDialog = document.querySelector('#deleteProductionDialog');
    document.querySelectorAll('[data-delete-production]').forEach(link => link.addEventListener('click', event => {
      event.preventDefault();
      document.querySelector('#deleteProductionId').value = link.dataset.deleteProduction;
      document.querySelector('#deleteProdTitle').textContent = `Delete “${link.dataset.productionTitle}”?`;
      deleteDialog.showModal();
    }));
    document.querySelector('[data-close-delete-prod]').addEventListener('click', () => deleteDialog.close());
    deleteDialog.addEventListener('click', event => { if (event.target === deleteDialog) deleteDialog.close(); });
  </script>
</body>
</html>
