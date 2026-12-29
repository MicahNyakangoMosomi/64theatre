<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$search = trim((string) ($_GET['q'] ?? ''));
$sql =
    "SELECT e.id, e.title, e.category, e.starts_at, e.ends_at, e.ticket_sales_start_at, e.ticket_sales_end_at,
            e.venue, e.thumbnail_path, e.status,
            creator.name AS creator_name, creator.email AS creator_email,
            editor.name AS editor_name, editor.email AS editor_email,
            ticket_summary.from_price, COALESCE(ticket_summary.ticket_types, 0) AS ticket_types,
            COALESCE(ticket_summary.quantity_total, 0) AS quantity_total,
            COALESCE(ticket_summary.quantity_sold, 0) AS quantity_sold,
            COALESCE(ticket_summary.quantity_reserved, 0) AS quantity_reserved
     FROM events e
     LEFT JOIN admins creator ON creator.id = e.created_by
     LEFT JOIN admins editor ON editor.id = e.updated_by
     LEFT JOIN (
       SELECT event_id, MIN(price) AS from_price, COUNT(*) AS ticket_types,
              SUM(quantity_total) AS quantity_total, SUM(quantity_sold) AS quantity_sold,
              SUM(quantity_reserved) AS quantity_reserved
       FROM event_tickets GROUP BY event_id
     ) AS ticket_summary ON ticket_summary.event_id = e.id
     WHERE e.status = 'active' AND e.ends_at >= CURRENT_TIMESTAMP";
$parameters = [];
if ($search !== '') {
    $sql .= ' AND (e.title LIKE :title_search OR e.venue LIKE :venue_search OR e.category LIKE :category_search)';
    $searchTerm = '%' . $search . '%';
    $parameters = ['title_search' => $searchTerm, 'venue_search' => $searchTerm, 'category_search' => $searchTerm];
}
$sql .= ' ORDER BY e.starts_at ASC, e.id DESC';
$statement = $pdo->prepare($sql);
$statement->execute($parameters);
$events = $statement->fetchAll();
$activeAdminPage = 'events';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#101310">
  <title>Events | Hark Angel Films Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css">
  <link rel="stylesheet" href="../style/dashboard.css?v=analytics-1">
</head>
<body class="admin-app-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main">
    <header class="admin-topbar"><span>HARK ANGEL / EVENTS</span><div class="admin-user"><span class="avatar">HA</span><span><b>Administrator</b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div></header>
    <section class="dashboard-content admin-events-content">
      <div class="admin-page-heading"><div><p class="eyebrow">EVENT MANAGEMENT</p><h1>Events</h1><p class="dashboard-intro"><?= $search !== '' ? 'Search results for “' . admin_escape($search) . '”.' : 'Active events shown on your public events page.' ?></p></div><a class="primary-button admin-action-link" href="add-event.php">Add event <span>＋</span></a></div>
      <?php if (isset($_GET['created'])): ?><div class="admin-success" role="status">Your event is live on the public page.</div><?php endif; ?>
      <?php if (isset($_GET['updated'])): ?><div class="admin-success" role="status">Event details updated.</div><?php endif; ?>
      <?php if (isset($_GET['deleted'])): ?><div class="admin-success" role="status">Event and its ticket options were deleted.</div><?php endif; ?>
      <?php if ($events): ?>
        <div class="events-table-wrap"><table class="events-table"><thead><tr><th>EVENT</th><th>EVENT DATE</th><th>TICKET SALES WINDOW</th><th>VENUE</th><th>TYPES</th><th>FROM</th><th>SOLD / LEFT</th><th>STATUS</th><th></th></tr></thead><tbody>
          <?php foreach ($events as $event): ?>
            <tr>
              <td><div class="admin-event-name"><img src="../<?= admin_escape((string) ($event['thumbnail_path'] ?: 'user/assets/images/no-item-found.jpeg')) ?>" alt=""><span><b><?= admin_escape((string) $event['title']) ?></b><small><?= admin_escape(ucfirst((string) $event['category'])) ?><?php if (!empty($event['creator_email'])): ?> · By <?= admin_escape(admin_display_name((string) ($event['creator_name'] ?? ''), (string) $event['creator_email'])) ?><?php endif; ?><?php if (!empty($event['editor_email'])): ?> · Edited by <?= admin_escape(admin_display_name((string) ($event['editor_name'] ?? ''), (string) $event['editor_email'])) ?><?php endif; ?></small></span></div></td>
              <td><?= admin_escape(date('D, d M Y · h:i A', strtotime((string) $event['starts_at']))) ?></td>
              <td><?= admin_escape(date('d M · h:i A', strtotime((string) $event['ticket_sales_start_at']))) ?> – <?= admin_escape(date('d M · h:i A', strtotime((string) $event['ticket_sales_end_at']))) ?></td>
              <td><?= admin_escape((string) $event['venue']) ?></td>
              <td><?= (int) $event['ticket_types'] ?> types</td>
              <td><?= $event['from_price'] !== null ? 'KES ' . number_format((float) $event['from_price'], 2) : '—' ?></td>
              <td><?= (int) $event['quantity_sold'] ?> sold / <?= max(0, (int) $event['quantity_total'] - (int) $event['quantity_sold'] - (int) $event['quantity_reserved']) ?> left</td>
              <td><span class="status-pill">Active</span></td>
              <td><div class="event-row-actions"><a class="table-report-link" href="event-reports.php?event=<?= (int) $event['id'] ?>">Report</a><a class="table-edit-link" href="edit-event.php?id=<?= (int) $event['id'] ?>">Edit <span aria-hidden="true">↗</span></a><a class="table-delete-link" data-delete-event="<?= (int) $event['id'] ?>" data-event-title="<?= admin_escape((string) $event['title']) ?>" href="delete-event.php?id=<?= (int) $event['id'] ?>">Delete</a></div></td>
            </tr>
          <?php endforeach; ?>
        </tbody></table></div>
      <?php else: ?>
        <section class="admin-empty-state"><span class="empty-event-mark">01 / EVENTS</span><h2>No active events yet.</h2><p>Add an event with its details, ticket options and thumbnail to publish it on your public page.</p><a class="primary-button admin-action-link" href="add-event.php">Add your first event <span>↗</span></a></section>
      <?php endif; ?>
    </section>
  </main>
  <dialog class="delete-event-dialog" id="deleteEventDialog" aria-labelledby="deleteDialogTitle">
    <span class="delete-confirm-icon" aria-hidden="true">!</span>
    <div class="delete-dialog-copy"><p class="eyebrow">CONFIRM DELETION</p><h2 id="deleteDialogTitle">Delete event?</h2><p>This permanently removes the event and its ticket options from the public site.</p>
      <form method="post" action="delete-event.php" class="delete-confirm-actions"><input type="hidden" name="csrf_token" value="<?= admin_escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="id" id="deleteEventId"><button class="cancel-delete-link" type="button" data-close-delete>Cancel</button><button class="confirm-delete-button" type="submit">Delete event</button></form>
    </div>
  </dialog>
  <script>
    const deleteEventDialog = document.querySelector('#deleteEventDialog');
    document.querySelectorAll('[data-delete-event]').forEach(link => link.addEventListener('click', event => {
      event.preventDefault();
      document.querySelector('#deleteEventId').value = link.dataset.deleteEvent;
      document.querySelector('#deleteDialogTitle').textContent = `Delete “${link.dataset.eventTitle}”?`;
      deleteEventDialog.showModal();
    }));
    document.querySelector('[data-close-delete]').addEventListener('click', () => deleteEventDialog.close());
    deleteEventDialog.addEventListener('click', event => { if (event.target === deleteEventDialog) deleteEventDialog.close(); });
  </script>
</body>
</html>
