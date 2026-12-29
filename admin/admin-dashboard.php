<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$activeEvents = (int) $pdo->query("SELECT COUNT(*) FROM events WHERE status = 'active' AND ends_at >= CURRENT_TIMESTAMP")->fetchColumn();
$ticketOptions = (int) $pdo->query(
    "SELECT COUNT(*) FROM event_tickets t JOIN events e ON e.id = t.event_id
     WHERE e.status = 'active' AND e.ends_at >= CURRENT_TIMESTAMP"
)->fetchColumn();
$ticketsSold = (int) $pdo->query(
    "SELECT COALESCE(SUM(t.quantity_sold), 0) FROM event_tickets t JOIN events e ON e.id = t.event_id
     WHERE e.status = 'active' AND e.ends_at >= CURRENT_TIMESTAMP"
)->fetchColumn();
$categoryRows = $pdo->query(
    "SELECT category, COUNT(*) AS event_count FROM events
     WHERE status = 'active' AND ends_at >= CURRENT_TIMESTAMP
     GROUP BY category ORDER BY event_count DESC, category ASC"
)->fetchAll();
$categoryCount = count($categoryRows);
$categoryTotal = array_sum(array_map(static fn (array $row): int => (int) $row['event_count'], $categoryRows));
$categoryColors = ['theatre' => '#b21f2d', 'comedy' => '#e9ae36', 'workshop' => '#1a8b72', 'live-show' => '#315fa1', 'other' => '#775296'];
$categorySegments = [];
$categoryLegend = [];
$categoryAngle = 0.0;
foreach ($categoryRows as $row) {
    $category = (string) $row['category'];
    $count = (int) $row['event_count'];
    $nextAngle = $categoryTotal > 0 ? $categoryAngle + ($count / $categoryTotal * 360) : 360;
    $color = $categoryColors[$category] ?? '#788278';
    $categorySegments[] = $color . ' ' . $categoryAngle . 'deg ' . $nextAngle . 'deg';
    $categoryLegend[] = ['name' => ucwords(str_replace('-', ' ', $category)), 'count' => $count, 'color' => $color];
    $categoryAngle = $nextAngle;
}
$categoryRing = $categorySegments ? 'conic-gradient(' . implode(', ', $categorySegments) . ')' : 'conic-gradient(#e8eae5 0deg 360deg)';

$nextEventStatement = $pdo->query(
    "SELECT id, title, starts_at, venue, thumbnail_path FROM events
     WHERE status = 'active' AND ends_at >= CURRENT_TIMESTAMP ORDER BY starts_at ASC LIMIT 1"
);
$nextEvent = $nextEventStatement->fetch();
$nextEventDate = $nextEvent ? (new DateTimeImmutable((string) $nextEvent['starts_at'], new DateTimeZone('Africa/Nairobi')))->format('M d') : '—';

$monthStart = new DateTimeImmutable('first day of this month 00:00:00', new DateTimeZone('Africa/Nairobi'));
$monthQuery = $pdo->prepare(
    "SELECT COUNT(*) FROM events WHERE status = 'active' AND starts_at >= :month_start AND starts_at < :next_month"
);
$monthlyActivity = [];
for ($monthIndex = 0; $monthIndex < 6; $monthIndex++) {
    $start = $monthStart->modify('+' . $monthIndex . ' months');
    $next = $start->modify('+1 month');
    $monthQuery->execute(['month_start' => $start->format('Y-m-d H:i:s'), 'next_month' => $next->format('Y-m-d H:i:s')]);
    $monthlyActivity[] = ['label' => $start->format('M'), 'count' => (int) $monthQuery->fetchColumn()];
}
$monthMax = max(1, ...array_column($monthlyActivity, 'count'));

$upcomingEvents = $pdo->query(
    "SELECT id, title, category, starts_at, venue, thumbnail_path FROM events
     WHERE status = 'active' AND ends_at >= CURRENT_TIMESTAMP ORDER BY starts_at ASC LIMIT 5"
)->fetchAll();
$ticketTypeRows = $pdo->query(
    "SELECT t.ticket_key, t.name, COUNT(*) AS event_count
     FROM event_tickets t JOIN events e ON e.id = t.event_id
     WHERE e.status = 'active' AND e.ends_at >= CURRENT_TIMESTAMP
     GROUP BY t.ticket_key, t.name ORDER BY event_count DESC, t.name ASC LIMIT 6"
)->fetchAll();
$ticketTypeMax = max(1, ...array_map(static fn (array $row): int => (int) $row['event_count'], $ticketTypeRows));
$activeAdminPage = 'overview';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#a91f29">
  <title>Dashboard | Hark Angel Films Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css">
  <link rel="stylesheet" href="../style/dashboard.css">
</head>
<body class="admin-app-page admin-dashboard-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main dashboard-main">
    <header class="admin-topbar dashboard-topbar">
      <div class="dashboard-search"><span>⌕</span><input type="search" id="dashboardSearch" placeholder="Search events" aria-label="Search events"><kbd>⌘ K</kbd></div>
      <div class="admin-user"><span class="avatar">HA</span><span><b>Hark Angel Admin</b><small><?= htmlspecialchars((string) $_SESSION['admin_email'], ENT_QUOTES, 'UTF-8') ?></small></span><span class="user-chevron">⌄</span></div>
    </header>
    <section class="dashboard-content dashboard-overview">
      <div class="dashboard-title-row"><div><p class="eyebrow">YOUR CREATIVE SPACE</p><h1>Dashboard</h1><p class="dashboard-intro">A clear view of your upcoming events and ticket setup.</p></div><a class="dashboard-add-button" href="add-event.php"><span>＋</span> Add event</a></div>
      <section class="dashboard-stat-grid" aria-label="Event overview">
        <article class="dashboard-stat stat-gold"><span>Upcoming Events</span><strong><?= $activeEvents ?></strong><small>Active and not yet ended</small><i aria-hidden="true">◷</i></article>
        <article class="dashboard-stat stat-green"><span>Ticket Options</span><strong><?= $ticketOptions ?></strong><small>Across active events</small><i aria-hidden="true">◈</i></article>
        <article class="dashboard-stat stat-blue"><span>Tickets Sold</span><strong><?= $ticketsSold ?></strong><small>Recorded across active events</small><i aria-hidden="true">▦</i></article>
        <article class="dashboard-stat stat-purple"><span>Next Event</span><strong><?= htmlspecialchars($nextEventDate, ENT_QUOTES, 'UTF-8') ?></strong><small><?= $nextEvent ? htmlspecialchars((string) $nextEvent['title'], ENT_QUOTES, 'UTF-8') : 'No event scheduled' ?></small><i aria-hidden="true">↗</i></article>
      </section>
      <section class="dashboard-widget-grid">
        <article class="dashboard-widget trend-widget">
          <header class="widget-heading"><div><h2>Event trend</h2><p>Upcoming event dates by month</p></div><span class="widget-period">NEXT 6 MONTHS⌄</span></header>
          <div class="trend-chart" role="img" aria-label="Upcoming event count by month">
            <div class="chart-y-labels"><span><?= $monthMax ?></span><span><?= max(1, (int) ceil($monthMax / 2)) ?></span><span>0</span></div>
            <div class="trend-bars">
              <?php foreach ($monthlyActivity as $month): $barHeight = $monthMax > 0 ? max(5, (int) round((int) $month['count'] / $monthMax * 100)) : 5; ?>
                <div class="trend-month"><div class="trend-bar-track"><span class="trend-bar" style="height:<?= $barHeight ?>%" title="<?= (int) $month['count'] ?> events"></span></div><small><?= htmlspecialchars((string) $month['label'], ENT_QUOTES, 'UTF-8') ?></small></div>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="widget-footnote"><span class="legend-dot red-dot"></span> Events scheduled <b><?= array_sum(array_column($monthlyActivity, 'count')) ?> total</b></div>
        </article>
        <article class="dashboard-widget category-widget">
          <header class="widget-heading"><div><h2>Event categories</h2><p>Active event mix</p></div><a href="events.php" class="widget-link">View events ↗</a></header>
          <div class="category-content"><div class="category-ring" style="background:<?= htmlspecialchars($categoryRing, ENT_QUOTES, 'UTF-8') ?>"><div><strong><?= $categoryTotal ?></strong><small>events</small></div></div><div class="category-legend">
            <?php if ($categoryLegend): foreach ($categoryLegend as $item): ?><div><span class="category-legend-name"><i style="background:<?= htmlspecialchars($item['color'], ENT_QUOTES, 'UTF-8') ?>"></i><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></span><b><?= (int) $item['count'] ?></b></div><?php endforeach; else: ?><p class="widget-empty">Add an event to see its category here.</p><?php endif; ?>
          </div></div>
        </article>
        <article class="dashboard-widget upcoming-widget">
          <header class="widget-heading"><div><h2>Upcoming events</h2><p>Your next dates on the calendar</p></div><a href="events.php" class="widget-link">All events ↗</a></header>
          <?php if ($upcomingEvents): ?><div class="upcoming-list">
            <?php foreach ($upcomingEvents as $event): $eventStart = new DateTimeImmutable((string) $event['starts_at'], new DateTimeZone('Africa/Nairobi')); ?>
              <a class="upcoming-event-row" href="edit-event.php?id=<?= (int) $event['id'] ?>">
                <span class="event-date-tile"><b><?= $eventStart->format('d') ?></b><small><?= strtoupper($eventStart->format('M')) ?></small></span>
                <img class="upcoming-thumb" src="../<?= htmlspecialchars((string) ($event['thumbnail_path'] ?: 'user/assets/images/no-item-found.jpeg'), ENT_QUOTES, 'UTF-8') ?>" alt="">
                <span class="upcoming-event-copy"><b><?= htmlspecialchars((string) $event['title'], ENT_QUOTES, 'UTF-8') ?></b><small><?= htmlspecialchars((string) $event['venue'], ENT_QUOTES, 'UTF-8') ?> · <?= $eventStart->format('h:i A') ?></small></span>
                <span class="event-category-tag"><?= htmlspecialchars(ucfirst((string) $event['category']), ENT_QUOTES, 'UTF-8') ?></span>
              </a>
            <?php endforeach; ?>
          </div><?php else: ?><div class="widget-empty upcoming-empty">No upcoming events. Add an event to get started.</div><?php endif; ?>
        </article>
        <article class="dashboard-widget ticket-types-widget">
          <header class="widget-heading"><div><h2>Ticket types</h2><p>Options currently offered</p></div><a href="events.php" class="widget-link">Manage ↗</a></header>
          <?php if ($ticketTypeRows): ?><div class="ticket-type-list">
            <?php foreach ($ticketTypeRows as $ticketType): $ticketWidth = max(10, (int) round((int) $ticketType['event_count'] / $ticketTypeMax * 100)); ?>
              <div class="ticket-type-row"><div><span><?= htmlspecialchars((string) $ticketType['name'], ENT_QUOTES, 'UTF-8') ?></span><b><?= (int) $ticketType['event_count'] ?></b></div><span class="ticket-type-track"><i style="width:<?= $ticketWidth ?>%"></i></span></div>
            <?php endforeach; ?>
          </div><?php else: ?><div class="widget-empty upcoming-empty">Ticket options will appear here when events are added.</div><?php endif; ?>
          <a class="widget-bottom-link" href="add-event.php">＋ Add a new event</a>
        </article>
      </section>
      <footer class="dashboard-footer"><span>HARK ANGEL FILMS · ADMIN STUDIO</span><span>EVENTS THAT BRING PEOPLE TOGETHER</span></footer>
    </section>
  </main>
  <script>
    const dashboardSearch = document.querySelector('#dashboardSearch');
    dashboardSearch.addEventListener('keydown', event => {
      if (event.key === 'Enter' && dashboardSearch.value.trim()) window.location.href = `events.php?q=${encodeURIComponent(dashboardSearch.value.trim())}`;
    });
  </script>
</body>
</html>
