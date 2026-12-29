<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$nairobi = new DateTimeZone('Africa/Nairobi');
$now = new DateTimeImmutable('now', $nairobi);
$thisMonthStart = new DateTimeImmutable('first day of this month 00:00:00', $nairobi);

// Core business KPIs (all-time from paid purchases & revenue ledger)
$totalRevenue = (float) $pdo->query("SELECT COALESCE(SUM(revenue_amount), 0) FROM event_revenue_ledger")->fetchColumn();
$totalTicketsSold = (int) $pdo->query("SELECT COALESCE(SUM(quantity), 0) FROM event_revenue_ledger")->fetchColumn();
$paidOrders = (int) $pdo->query("SELECT COUNT(*) FROM purchases WHERE status = 'paid'")->fetchColumn();
$avgOrderValue = $paidOrders > 0 ? $totalRevenue / $paidOrders : 0.0;

$totalAttendees = (int) $pdo->query("SELECT COUNT(*) FROM issued_tickets WHERE status IN ('valid', 'redeemed')")->fetchColumn();
$checkedInAttendees = (int) $pdo->query("SELECT COUNT(*) FROM issued_tickets WHERE status = 'redeemed'")->fetchColumn();
$uniqueBuyers = (int) $pdo->query("SELECT COUNT(DISTINCT LOWER(customer_email)) FROM purchases WHERE status = 'paid'")->fetchColumn();

$activeEvents = (int) $pdo->query("SELECT COUNT(*) FROM events WHERE status = 'active' AND ends_at >= CURRENT_TIMESTAMP")->fetchColumn();
$totalEventsHosted = (int) $pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();

$capacityRow = $pdo->query(
    "SELECT COALESCE(SUM(quantity_total), 0) AS total_cap,
            COALESCE(SUM(quantity_sold), 0) AS sold_cap,
            COALESCE(SUM(quantity_reserved), 0) AS reserved_cap
     FROM event_tickets"
)->fetch() ?: ['total_cap' => 0, 'sold_cap' => 0, 'reserved_cap' => 0];
$totalCapacity = (int) $capacityRow['total_cap'];
$sellThroughRate = $totalCapacity > 0 ? round(((int) $capacityRow['sold_cap'] / $totalCapacity) * 100, 1) : 0.0;

$pendingAttention = (int) $pdo->query(
    "SELECT COUNT(*) FROM purchases WHERE status IN ('unknown', 'paid_waiting_receipt') OR (status = 'paid' AND email_status = 'failed')"
)->fetchColumn();

$nextEvent = $pdo->query(
    "SELECT id, title, starts_at, venue FROM events
     WHERE status = 'active' AND ends_at >= CURRENT_TIMESTAMP ORDER BY starts_at ASC LIMIT 1"
)->fetch();

// Monthly revenue & tickets for the last 24 months (current 12 vs previous 12 comparison)
$rangeStart = $thisMonthStart->modify('-23 months')->format('Y-m-d H:i:s');
$monthlyStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(recorded_at, '%Y-%m') AS ym,
            COALESCE(SUM(revenue_amount), 0) AS revenue,
            COALESCE(SUM(quantity), 0) AS tickets
     FROM event_revenue_ledger
     WHERE recorded_at >= :start_date
     GROUP BY ym"
);
$monthlyStmt->execute(['start_date' => $rangeStart]);
$monthlyMap = [];
foreach ($monthlyStmt->fetchAll() as $row) {
    $monthlyMap[(string) $row['ym']] = [
        'revenue' => (float) $row['revenue'],
        'tickets' => (int) $row['tickets'],
    ];
}

// Top event per month for tooltip context
$topByMonthStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(recorded_at, '%Y-%m') AS ym, event_title, SUM(revenue_amount) AS rev
     FROM event_revenue_ledger
     WHERE recorded_at >= :start_date
     GROUP BY ym, event_title
     ORDER BY ym ASC, rev DESC"
);
$topByMonthStmt->execute(['start_date' => $rangeStart]);
$topEventByMonth = [];
foreach ($topByMonthStmt->fetchAll() as $row) {
    $ym = (string) $row['ym'];
    if (!isset($topEventByMonth[$ym])) {
        $topEventByMonth[$ym] = (string) $row['event_title'] . ' (' . admin_format_kes((float) $row['rev'], true) . ')';
    }
}

$buildSeries = static function (int $monthsBack, bool $calendarYear = false) use ($thisMonthStart, $now, $monthlyMap, $topEventByMonth): array {
    $labels = [];
    $primary = [];
    $secondary = [];
    $tickets = [];
    $notes = [];
    $totalRev = 0.0;
    $totalQty = 0;

    if ($calendarYear) {
        $year = (int) $now->format('Y');
        $start = new DateTimeImmutable($year . '-01-01 00:00:00', $thisMonthStart->getTimezone());
        $count = 12;
    } else {
        $start = $thisMonthStart->modify('-' . ($monthsBack - 1) . ' months');
        $count = $monthsBack;
    }

    for ($i = 0; $i < $count; $i++) {
        $dt = $start->modify('+' . $i . ' months');
        $prevDt = $dt->modify('-1 year');
        $ym = $dt->format('Y-m');
        $prevYm = $prevDt->format('Y-m');
        $rev = (float) ($monthlyMap[$ym]['revenue'] ?? 0.0);
        $qty = (int) ($monthlyMap[$ym]['tickets'] ?? 0);
        $prevRev = (float) ($monthlyMap[$prevYm]['revenue'] ?? 0.0);
        $labels[] = $dt->format('M Y');
        $primary[] = round($rev, 2);
        $secondary[] = round($prevRev, 2);
        $tickets[] = $qty;
        $notes[] = isset($topEventByMonth[$ym]) ? 'Top: ' . $topEventByMonth[$ym] : '';
        $totalRev += $rev;
        $totalQty += $qty;
    }
    return [
        'labels' => $labels,
        'primary' => $primary,
        'secondary' => $secondary,
        'tickets' => $tickets,
        'notes' => $notes,
        'totalRevenue' => round($totalRev, 2),
        'totalTickets' => $totalQty,
    ];
};

$chartDatasets = [
    'last12' => $buildSeries(12, false),
    'thisYear' => $buildSeries(12, true),
    'last6' => $buildSeries(6, false),
];

// Current month vs previous month delta
$currYm = $thisMonthStart->format('Y-m');
$prevYm = $thisMonthStart->modify('-1 month')->format('Y-m');
$currMonthRev = (float) ($monthlyMap[$currYm]['revenue'] ?? 0.0);
$prevMonthRev = (float) ($monthlyMap[$prevYm]['revenue'] ?? 0.0);

// Revenue & units by ticket type
$ticketTypeRevenue = $pdo->query(
    "SELECT COALESCE(NULLIF(ticket_key, ''), LOWER(ticket_name)) AS group_key,
            ticket_name,
            COALESCE(SUM(quantity), 0) AS units_sold,
            COALESCE(SUM(revenue_amount), 0) AS revenue,
            COUNT(DISTINCT event_id) AS event_count
     FROM event_revenue_ledger
     GROUP BY group_key, ticket_name
     ORDER BY revenue DESC, units_sold DESC
     LIMIT 8"
)->fetchAll();
$ticketRevMax = max(1.0, ...array_map(static fn (array $r): float => (float) $r['revenue'], $ticketTypeRevenue ?: [['revenue' => 0]]));
$bestTicketType = $ticketTypeRevenue[0] ?? null;

// Top events by revenue
$topEvents = $pdo->query(
    "SELECT e.id, e.title, e.category, e.starts_at, e.venue, e.thumbnail_path, e.status,
            COALESCE(rev.revenue, 0) AS revenue,
            COALESCE(rev.tickets_sold, 0) AS tickets_sold,
            COALESCE(cap.total_capacity, 0) AS total_capacity
     FROM events e
     LEFT JOIN (
       SELECT event_id, SUM(revenue_amount) AS revenue, SUM(quantity) AS tickets_sold
       FROM event_revenue_ledger GROUP BY event_id
     ) AS rev ON rev.event_id = e.id
     LEFT JOIN (
       SELECT event_id, SUM(quantity_total) AS total_capacity
       FROM event_tickets GROUP BY event_id
     ) AS cap ON cap.event_id = e.id
     ORDER BY revenue DESC, e.starts_at DESC
     LIMIT 5"
)->fetchAll();
$topEvent = $topEvents[0] ?? null;

// Low-stock alerts (<= 15% left on active events)
$lowStockRows = $pdo->query(
    "SELECT e.id AS event_id, e.title AS event_title, t.name AS ticket_name,
            t.quantity_total, t.quantity_sold, t.quantity_reserved,
            (t.quantity_total - t.quantity_sold - t.quantity_reserved) AS remaining
     FROM event_tickets t JOIN events e ON e.id = t.event_id
     WHERE e.status = 'active' AND e.ends_at >= CURRENT_TIMESTAMP
       AND t.quantity_total > 0
       AND (t.quantity_total - t.quantity_sold - t.quantity_reserved) <= GREATEST(3, FLOOR(t.quantity_total * 0.15))
     ORDER BY remaining ASC LIMIT 4"
)->fetchAll();

// Category mix donut
$categoryRows = $pdo->query(
    "SELECT e.category, COALESCE(SUM(l.revenue_amount), 0) AS revenue, COUNT(DISTINCT e.id) AS event_count
     FROM events e
     LEFT JOIN event_revenue_ledger l ON l.event_id = e.id
     GROUP BY e.category ORDER BY revenue DESC, event_count DESC"
)->fetchAll();
$categoryColors = ['theatre' => '#b21f2d', 'comedy' => '#e9ae36', 'workshop' => '#1a8b72', 'live-show' => '#315fa1', 'other' => '#775296'];
$categoryMetricTotal = array_sum(array_map(static fn (array $r): float => (float) $r['revenue'], $categoryRows));
$useCountForRing = $categoryMetricTotal <= 0;
if ($useCountForRing) {
    $categoryMetricTotal = (float) array_sum(array_map(static fn (array $r): int => (int) $r['event_count'], $categoryRows));
}
$categorySegments = [];
$categoryLegend = [];
$angle = 0.0;
foreach ($categoryRows as $row) {
    $cat = (string) $row['category'];
    $val = $useCountForRing ? (float) $row['event_count'] : (float) $row['revenue'];
    $nextAngle = $categoryMetricTotal > 0 ? $angle + ($val / $categoryMetricTotal * 360) : 360;
    $color = $categoryColors[$cat] ?? '#788278';
    if ($val > 0) $categorySegments[] = $color . ' ' . $angle . 'deg ' . $nextAngle . 'deg';
    $categoryLegend[] = [
        'name' => ucwords(str_replace('-', ' ', $cat)),
        'value' => $useCountForRing ? ((int) $row['event_count'] . ' events') : admin_format_kes((float) $row['revenue'], true),
        'color' => $color,
    ];
    $angle = $nextAngle;
}
$categoryRing = $categorySegments ? 'conic-gradient(' . implode(', ', $categorySegments) . ')' : 'conic-gradient(#e8eae5 0deg 360deg)';

// Recent admin audit activity
$recentActivity = $pdo->query(
    "SELECT admin_name, admin_email, action, entity_type, entity_id, entity_label, details, created_at
     FROM admin_audit_logs ORDER BY created_at DESC, id DESC LIMIT 6"
)->fetchAll();

$activeAdminPage = 'overview';
$adminName = admin_current_name();
$adminInitials = admin_initials((string) ($_SESSION['admin_name'] ?? ''), (string) ($_SESSION['admin_email'] ?? ''));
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
  <link rel="stylesheet" href="../style/dashboard.css?v=analytics-1">
</head>
<body class="admin-app-page admin-dashboard-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main dashboard-main">
    <header class="admin-topbar dashboard-topbar">
      <div class="dashboard-search"><span>⌕</span><input type="search" id="dashboardSearch" placeholder="Search events" aria-label="Search events"><kbd>⌘ K</kbd></div>
      <div class="admin-user"><span class="avatar"><?= admin_escape($adminInitials) ?></span><span><b><?= admin_escape($adminName) ?></b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div>
    </header>
    <section class="dashboard-content dashboard-overview">
      <div class="dashboard-title-row">
        <div>
          <p class="eyebrow">BUSINESS &amp; REVENUE OVERVIEW</p>
          <h1>Dashboard</h1>
          <p class="dashboard-intro">Track total revenue, ticket sales, attendees, and event performance over time.</p>
        </div>
        <div class="dashboard-header-actions">
          <a class="dashboard-secondary-button" href="event-reports.php">Event reports ↗</a>
          <a class="dashboard-add-button" href="add-event.php"><span>＋</span> Add event</a>
        </div>
      </div>

      <section class="dashboard-stat-grid dashboard-stat-grid-5" aria-label="Revenue and ticket overview">
        <article class="dashboard-stat stat-crimson">
          <span>Total Revenue</span>
          <strong><?= admin_escape(admin_format_kes($totalRevenue, $totalRevenue >= 100000)) ?></strong>
          <small><?= $currMonthRev > 0 ? admin_escape(admin_format_kes($currMonthRev, true)) . ' this month' : 'From ' . $paidOrders . ' paid orders' ?></small>
          <i aria-hidden="true">K</i>
        </article>
        <article class="dashboard-stat stat-blue">
          <span>Tickets Sold</span>
          <strong><?= number_format($totalTicketsSold) ?></strong>
          <small><?= $sellThroughRate ?>% sell-through · <?= number_format(max(0, $totalCapacity - (int) $capacityRow['sold_cap'])) ?> left</small>
          <i aria-hidden="true">▦</i>
        </article>
        <article class="dashboard-stat stat-green">
          <span>Total Attendees</span>
          <strong><?= number_format($totalAttendees) ?></strong>
          <small><?= number_format($uniqueBuyers) ?> buyers · <?= number_format($checkedInAttendees) ?> checked in</small>
          <i aria-hidden="true">◉</i>
        </article>
        <article class="dashboard-stat stat-gold">
          <span>Avg Order Value</span>
          <strong><?= admin_escape(admin_format_kes($avgOrderValue, $avgOrderValue >= 100000)) ?></strong>
          <small><?= number_format($paidOrders) ?> paid <?= $paidOrders === 1 ? 'order' : 'orders' ?></small>
          <i aria-hidden="true">◈</i>
        </article>
        <article class="dashboard-stat stat-purple">
          <span>Active Events</span>
          <strong><?= $activeEvents ?></strong>
          <small><?= $nextEvent ? 'Next: ' . admin_escape((new DateTimeImmutable((string) $nextEvent['starts_at'], $nairobi))->format('M d')) . ' · ' . $totalEventsHosted . ' total' : $totalEventsHosted . ' hosted total' ?></small>
          <i aria-hidden="true">◷</i>
        </article>
      </section>

      <!-- Main Historical Revenue Area Chart (matches screenshot style) -->
      <article class="dashboard-widget revenue-hero-widget">
        <header class="widget-heading">
          <div>
            <h2>Revenue Activity</h2>
            <p id="revenueSubtitle">Historical revenue generated across all events in the last 12 months</p>
          </div>
          <div class="widget-controls">
            <select id="periodSelect" class="widget-select" aria-label="Select chart period">
              <option value="last12">Last 12 Months</option>
              <option value="thisYear">This Year</option>
              <option value="last6">Last 6 Months</option>
            </select>
          </div>
        </header>
        <div id="revenueAreaChart" class="ha-area-container"></div>
        <div class="widget-footnote">
          <span class="legend-dot red-dot"></span> Selected period revenue
          <span class="legend-dot gray-dot" style="margin-left:14px"></span> Same month last year
          <b id="revenuePeriodSummary"><?= admin_escape(admin_format_kes($chartDatasets['last12']['totalRevenue'])) ?> · <?= number_format($chartDatasets['last12']['totalTickets']) ?> tickets</b>
        </div>
      </article>

      <section class="dashboard-widget-grid dashboard-analytics-row">
        <!-- Monthly Tickets Bought Bar Graph -->
        <article class="dashboard-widget">
          <header class="widget-heading">
            <div>
              <h2>Tickets Bought</h2>
              <p>Number of tickets purchased per month</p>
            </div>
            <span class="widget-period" id="ticketsBarPeriod">LAST 12 MONTHS</span>
          </header>
          <div id="ticketsBarChart" class="ha-bar-container"></div>
          <div class="widget-footnote">
            <span class="legend-dot red-dot"></span> Paid tickets issued
            <b id="ticketsPeriodTotal"><?= number_format($chartDatasets['last12']['totalTickets']) ?> total</b>
          </div>
        </article>

        <!-- Revenue by Ticket Type -->
        <article class="dashboard-widget">
          <header class="widget-heading">
            <div>
              <h2>Revenue by Ticket Type</h2>
              <p>Income generated by each tier offered</p>
            </div>
            <a href="event-reports.php" class="widget-link">Reports ↗</a>
          </header>
          <?php if ($ticketTypeRevenue): ?>
            <div class="ticket-type-list revenue-tier-list">
              <?php foreach ($ticketTypeRevenue as $tier):
                $tierRev = (float) $tier['revenue'];
                $share = $totalRevenue > 0 ? round(($tierRev / $totalRevenue) * 100, 1) : 0.0;
                $barWidth = max(4, (int) round(($tierRev / $ticketRevMax) * 100));
              ?>
                <div class="ticket-type-row">
                  <div>
                    <span><b><?= admin_escape((string) $tier['ticket_name']) ?></b> <small class="muted-meta"><?= (int) $tier['units_sold'] ?> sold · <?= (int) $tier['event_count'] ?> <?= (int) $tier['event_count'] === 1 ? 'event' : 'events' ?></small></span>
                    <b><?= admin_escape(admin_format_kes($tierRev)) ?> <small class="muted-meta">(<?= $share ?>%)</small></b>
                  </div>
                  <span class="ticket-type-track"><i style="width:<?= $barWidth ?>%"></i></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="widget-empty upcoming-empty">No paid ticket revenue recorded yet. Revenue by ticket type will appear here after the first completed purchase.</div>
          <?php endif; ?>
        </article>
      </section>

      <section class="dashboard-widget-grid dashboard-bottom-grid">
        <!-- Top Events by Revenue -->
        <article class="dashboard-widget">
          <header class="widget-heading">
            <div>
              <h2>Top Events by Revenue</h2>
              <p>Click any event to open its detailed report</p>
            </div>
            <a href="event-reports.php" class="widget-link">All reports ↗</a>
          </header>
          <?php if ($topEvents): ?>
            <div class="upcoming-list">
              <?php foreach ($topEvents as $ev):
                $evDate = new DateTimeImmutable((string) $ev['starts_at'], $nairobi);
                $evCap = (int) $ev['total_capacity'];
                $evSold = (int) $ev['tickets_sold'];
                $evPct = $evCap > 0 ? round(($evSold / $evCap) * 100, 0) : 0;
              ?>
                <a class="upcoming-event-row" href="event-reports.php?event=<?= (int) $ev['id'] ?>">
                  <span class="event-date-tile"><b><?= $evDate->format('d') ?></b><small><?= strtoupper($evDate->format('M')) ?></small></span>
                  <img class="upcoming-thumb" src="../<?= admin_escape((string) ($ev['thumbnail_path'] ?: 'user/assets/images/no-item-found.jpeg')) ?>" alt="">
                  <span class="upcoming-event-copy">
                    <b><?= admin_escape((string) $ev['title']) ?></b>
                    <small><?= $evSold ?> / <?= $evCap ?> sold (<?= $evPct ?>%) · <?= admin_escape((string) $ev['venue']) ?></small>
                  </span>
                  <span class="event-revenue-badge"><?= admin_escape(admin_format_kes((float) $ev['revenue'], (float) $ev['revenue'] >= 100000)) ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="widget-empty upcoming-empty">No events yet. Add an event to track its performance.</div>
          <?php endif; ?>
        </article>

        <!-- Decision Insights + Category Mix -->
        <article class="dashboard-widget">
          <header class="widget-heading">
            <div>
              <h2>Decision Insights</h2>
              <p>Quick takeaways to guide pricing &amp; promotion</p>
            </div>
            <span class="widget-period">LIVE</span>
          </header>
          <div class="insight-list">
            <div class="insight-item">
              <span class="insight-label">Top performing event</span>
              <strong><?= $topEvent ? admin_escape((string) $topEvent['title']) : '—' ?></strong>
              <small><?= $topEvent ? admin_escape(admin_format_kes((float) $topEvent['revenue'])) . ' from ' . (int) $topEvent['tickets_sold'] . ' tickets' : 'No sales recorded yet' ?></small>
            </div>
            <div class="insight-item">
              <span class="insight-label">Best-earning ticket type</span>
              <strong><?= $bestTicketType ? admin_escape((string) $bestTicketType['ticket_name']) : '—' ?></strong>
              <small><?= $bestTicketType ? admin_escape(admin_format_kes((float) $bestTicketType['revenue'])) . ' (' . (int) $bestTicketType['units_sold'] . ' tickets)' : 'Waiting for first sale' ?></small>
            </div>
            <div class="insight-item">
              <span class="insight-label">Month-over-month revenue</span>
              <strong><?= admin_escape(admin_format_kes($currMonthRev)) ?></strong>
              <small><?php
                if ($prevMonthRev > 0) {
                    $delta = round((($currMonthRev - $prevMonthRev) / $prevMonthRev) * 100, 1);
                    echo ($delta >= 0 ? '+' : '') . $delta . '% vs ' . admin_escape($thisMonthStart->modify('-1 month')->format('M Y'));
                } else {
                    echo 'Baseline month (no revenue in ' . admin_escape($thisMonthStart->modify('-1 month')->format('M Y')) . ')';
                }
              ?></small>
            </div>
            <div class="insight-item">
              <span class="insight-label">Action needed</span>
              <strong><?= $pendingAttention ?> payment <?= $pendingAttention === 1 ? 'item' : 'items' ?> · <?= count($lowStockRows) ?> low-stock <?= count($lowStockRows) === 1 ? 'tier' : 'tiers' ?></strong>
              <small><?php if ($pendingAttention > 0): ?><a href="purchases.php" class="widget-link">Review purchases ↗</a><?php else: ?>All payments and emails look healthy.<?php endif; ?></small>
            </div>
          </div>
          <?php if ($categoryLegend): ?>
            <div class="category-mini-wrap">
              <div class="category-ring category-ring-sm" style="background:<?= admin_escape($categoryRing) ?>"><div><strong><?= count($categoryLegend) ?></strong><small>cats</small></div></div>
              <div class="category-legend">
                <?php foreach ($categoryLegend as $item): ?>
                  <div><span class="category-legend-name"><i style="background:<?= admin_escape($item['color']) ?>"></i><?= admin_escape($item['name']) ?></span><b><?= admin_escape($item['value']) ?></b></div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
        </article>
      </section>

      <!-- Recent Admin Activity -->
      <article class="dashboard-widget recent-activity-widget">
        <header class="widget-heading">
          <div>
            <h2>Recent Admin Activity</h2>
            <p>Accountability log showing which admin created or updated site data</p>
          </div>
          <a href="admins.php#audit-log" class="widget-link">Full activity log ↗</a>
        </header>
        <?php if ($recentActivity): ?>
          <div class="audit-list">
            <?php foreach ($recentActivity as $entry):
              $meta = admin_action_meta((string) $entry['action']);
              $actor = admin_display_name((string) $entry['admin_name'], (string) $entry['admin_email']);
            ?>
              <div class="audit-row">
                <span class="audit-avatar"><?= admin_escape(admin_initials((string) $entry['admin_name'], (string) $entry['admin_email'])) ?></span>
                <div class="audit-copy">
                  <p><b><?= admin_escape($actor) ?></b> <span class="audit-badge audit-<?= admin_escape($meta['tone']) ?>"><?= admin_escape($meta['label']) ?></span> <strong><?= admin_escape((string) $entry['entity_label']) ?></strong></p>
                  <?php if (!empty($entry['details'])): ?><small><?= admin_escape((string) $entry['details']) ?></small><?php endif; ?>
                </div>
                <time datetime="<?= admin_escape((string) $entry['created_at']) ?>"><?= admin_escape(date('d M, H:i', strtotime((string) $entry['created_at']))) ?></time>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="widget-empty upcoming-empty">No admin changes logged yet. Creating, editing, or deleting events and adding admins will appear here automatically.</div>
        <?php endif; ?>
      </article>

      <footer class="dashboard-footer"><span>HARK ANGEL FILMS · ADMIN STUDIO</span><span>DATA-DRIVEN EVENT MANAGEMENT</span></footer>
    </section>
  </main>
  <script src="../script/admin-charts.js?v=analytics-1"></script>
  <script>
    const dashboardSearch = document.querySelector('#dashboardSearch');
    dashboardSearch.addEventListener('keydown', event => {
      if (event.key === 'Enter' && dashboardSearch.value.trim()) {
        window.location.href = `events.php?q=${encodeURIComponent(dashboardSearch.value.trim())}`;
      }
    });

    const DATASETS = <?= json_encode($chartDatasets, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const SUBTITLES = {
      last12: 'Historical revenue generated across all events in the last 12 months',
      thisYear: 'Historical revenue generated across all events in <?= (int) $now->format('Y') ?>',
      last6: 'Historical revenue generated across all events in the last 6 months',
    };
    const BADGES = {
      last12: 'LAST 12 MONTHS',
      thisYear: 'THIS YEAR',
      last6: 'LAST 6 MONTHS',
    };

    const periodSelect = document.querySelector('#periodSelect');
    const areaHost = document.querySelector('#revenueAreaChart');
    const barHost = document.querySelector('#ticketsBarChart');

    function formatKes(value) {
      return `KES ${Number(value || 0).toLocaleString('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

    function renderSelectedPeriod() {
      const key = periodSelect.value;
      const ds = DATASETS[key] || DATASETS.last12;
      document.querySelector('#revenueSubtitle').textContent = SUBTITLES[key] || SUBTITLES.last12;
      document.querySelector('#ticketsBarPeriod').textContent = BADGES[key] || BADGES.last12;
      document.querySelector('#revenuePeriodSummary').textContent = `${formatKes(ds.totalRevenue)} · ${ds.totalTickets.toLocaleString('en-KE')} tickets`;
      document.querySelector('#ticketsPeriodTotal').textContent = `${ds.totalTickets.toLocaleString('en-KE')} total`;

      window.HarkCharts.renderAreaChart(areaHost, {
        labels: ds.labels,
        primary: ds.primary,
        secondary: ds.secondary,
        tickets: ds.tickets,
        notes: ds.notes,
        secondaryLabel: 'Same month prev. yr',
        tooltipTitle: 'Total Revenue',
        height: 260,
        ariaLabel: 'Historical revenue generated over the selected period',
      });

      window.HarkCharts.renderBarChart(barHost, {
        labels: ds.labels.map(label => label.split(' ')[0]),
        values: ds.tickets,
        revenues: ds.primary,
        unitLabel: 'tickets',
        height: 230,
        ariaLabel: 'Monthly tickets bought',
      });
    }

    periodSelect.addEventListener('change', renderSelectedPeriod);
    window.addEventListener('resize', renderSelectedPeriod);
    renderSelectedPeriod();
  </script>
</body>
</html>
