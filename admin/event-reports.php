<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$nairobi = new DateTimeZone('Africa/Nairobi');
$selectedId = filter_var($_GET['event'] ?? null, FILTER_VALIDATE_INT);
$search = trim((string) ($_GET['q'] ?? ''));
$filterStatus = (string) ($_GET['status'] ?? 'all');
if (!in_array($filterStatus, ['all', 'active', 'past', 'archived'], true)) {
    $filterStatus = 'all';
}

$eventDetail = null;
$ticketBreakdown = [];
$revenueSeries = ['labels' => [], 'primary' => [], 'tickets' => [], 'totalRevenue' => 0.0, 'totalTickets' => 0];
$eventBuyers = [];
$eventAudit = [];

if ($selectedId && $selectedId > 0) {
    $detailStmt = $pdo->prepare(
        "SELECT e.*,
                creator.name AS creator_name, creator.email AS creator_email,
                editor.name AS editor_name, editor.email AS editor_email
         FROM events e
         LEFT JOIN admins creator ON creator.id = e.created_by
         LEFT JOIN admins editor ON editor.id = e.updated_by
         WHERE e.id = :id LIMIT 1"
    );
    $detailStmt->execute(['id' => $selectedId]);
    $eventDetail = $detailStmt->fetch() ?: null;

    if (!$eventDetail) {
        http_response_code(404);
        exit('Event not found.');
    }

    // Per-ticket-type capacity, sold, reserved, and revenue generated
    $tierStmt = $pdo->prepare(
        "SELECT t.id, t.ticket_key, t.name, t.price, t.quantity_total, t.quantity_sold, t.quantity_reserved,
                COALESCE(rev.revenue, 0) AS revenue,
                COALESCE(rev.units_sold, 0) AS ledger_sold
         FROM event_tickets t
         LEFT JOIN (
           SELECT event_ticket_id, SUM(revenue_amount) AS revenue, SUM(quantity) AS units_sold
           FROM event_revenue_ledger WHERE event_id = :event_id_rev GROUP BY event_ticket_id
         ) AS rev ON rev.event_ticket_id = t.id
         WHERE t.event_id = :event_id
         ORDER BY t.sort_order ASC, t.id ASC"
    );
    $tierStmt->execute(['event_id_rev' => $selectedId, 'event_id' => $selectedId]);
    $ticketBreakdown = $tierStmt->fetchAll();

    // Attendees summary
    $attStmt = $pdo->prepare(
        "SELECT COUNT(*) AS issued,
                SUM(CASE WHEN status = 'redeemed' THEN 1 ELSE 0 END) AS redeemed
         FROM issued_tickets WHERE event_id = :event_id AND status IN ('valid', 'redeemed')"
    );
    $attStmt->execute(['event_id' => $selectedId]);
    $attRow = $attStmt->fetch() ?: ['issued' => 0, 'redeemed' => 0];

    $buyerStmt = $pdo->prepare(
        "SELECT COUNT(*) AS paid_orders, COUNT(DISTINCT LOWER(customer_email)) AS unique_buyers
         FROM purchases WHERE event_id = :event_id AND status = 'paid'"
    );
    $buyerStmt->execute(['event_id' => $selectedId]);
    $buyerRow = $buyerStmt->fetch() ?: ['paid_orders' => 0, 'unique_buyers' => 0];

    // Historical revenue curve for this event (daily if span <= 62 days, monthly otherwise)
    $spanStmt = $pdo->prepare(
        "SELECT MIN(recorded_at) AS min_dt, MAX(recorded_at) AS max_dt
         FROM event_revenue_ledger WHERE event_id = :event_id"
    );
    $spanStmt->execute(['event_id' => $selectedId]);
    $span = $spanStmt->fetch() ?: ['min_dt' => null, 'max_dt' => null];

    if (!empty($span['min_dt']) && !empty($span['max_dt'])) {
        $minDt = new DateTimeImmutable((string) $span['min_dt'], $nairobi);
        $maxDt = new DateTimeImmutable((string) $span['max_dt'], $nairobi);
        $diffDays = max(0, (int) $minDt->diff($maxDt)->days);

        if ($diffDays <= 62) {
            // Daily buckets (always show at least 7 days for a readable curve)
            $startDay = $diffDays < 6 ? $maxDt->modify('-6 days')->setTime(0, 0) : $minDt->setTime(0, 0);
            $endDay = $maxDt->setTime(0, 0);
            $dailyStmt = $pdo->prepare(
                "SELECT DATE(recorded_at) AS bucket, SUM(revenue_amount) AS revenue, SUM(quantity) AS tickets
                 FROM event_revenue_ledger WHERE event_id = :event_id GROUP BY bucket ORDER BY bucket ASC"
            );
            $dailyStmt->execute(['event_id' => $selectedId]);
            $map = [];
            foreach ($dailyStmt->fetchAll() as $r) {
                $map[(string) $r['bucket']] = ['revenue' => (float) $r['revenue'], 'tickets' => (int) $r['tickets']];
            }
            for ($d = $startDay; $d <= $endDay; $d = $d->modify('+1 day')) {
                $k = $d->format('Y-m-d');
                $rev = (float) ($map[$k]['revenue'] ?? 0);
                $qty = (int) ($map[$k]['tickets'] ?? 0);
                $revenueSeries['labels'][] = $d->format('d M');
                $revenueSeries['primary'][] = round($rev, 2);
                $revenueSeries['tickets'][] = $qty;
                $revenueSeries['totalRevenue'] += $rev;
                $revenueSeries['totalTickets'] += $qty;
            }
        } else {
            $startMonth = new DateTimeImmutable($minDt->format('Y-m-01 00:00:00'), $nairobi);
            $endMonth = new DateTimeImmutable($maxDt->format('Y-m-01 00:00:00'), $nairobi);
            $monthStmt = $pdo->prepare(
                "SELECT DATE_FORMAT(recorded_at, '%Y-%m') AS bucket, SUM(revenue_amount) AS revenue, SUM(quantity) AS tickets
                 FROM event_revenue_ledger WHERE event_id = :event_id GROUP BY bucket ORDER BY bucket ASC"
            );
            $monthStmt->execute(['event_id' => $selectedId]);
            $map = [];
            foreach ($monthStmt->fetchAll() as $r) {
                $map[(string) $r['bucket']] = ['revenue' => (float) $r['revenue'], 'tickets' => (int) $r['tickets']];
            }
            for ($m = $startMonth; $m <= $endMonth; $m = $m->modify('+1 month')) {
                $k = $m->format('Y-m');
                $rev = (float) ($map[$k]['revenue'] ?? 0);
                $qty = (int) ($map[$k]['tickets'] ?? 0);
                $revenueSeries['labels'][] = $m->format('M Y');
                $revenueSeries['primary'][] = round($rev, 2);
                $revenueSeries['tickets'][] = $qty;
                $revenueSeries['totalRevenue'] += $rev;
                $revenueSeries['totalTickets'] += $qty;
            }
        }
    }

    // Recent paid purchases for this event
    $buyersListStmt = $pdo->prepare(
        "SELECT p.public_reference, p.customer_name, p.customer_email, p.customer_phone,
                p.amount, p.mpesa_receipt, p.email_status, p.paid_at, p.created_at,
                COALESCE(SUM(pi.quantity), 0) AS ticket_count,
                GROUP_CONCAT(CONCAT(pi.quantity, '× ', pi.ticket_name) SEPARATOR ', ') AS ticket_summary
         FROM purchases p
         LEFT JOIN purchase_items pi ON pi.purchase_id = p.id
         WHERE p.event_id = :event_id AND p.status = 'paid'
         GROUP BY p.id ORDER BY COALESCE(p.paid_at, p.created_at) DESC LIMIT 50"
    );
    $buyersListStmt->execute(['event_id' => $selectedId]);
    $eventBuyers = $buyersListStmt->fetchAll();

    // Audit entries for this event
    $auditStmt = $pdo->prepare(
        "SELECT admin_name, admin_email, action, details, created_at
         FROM admin_audit_logs
         WHERE entity_type = 'event' AND entity_id = :event_id
         ORDER BY created_at DESC, id DESC LIMIT 15"
    );
    $auditStmt->execute(['event_id' => $selectedId]);
    $eventAudit = $auditStmt->fetchAll();
} else {
    // List all events with revenue & attendance metrics
    $listSql =
        "SELECT e.id, e.title, e.category, e.starts_at, e.ends_at, e.venue, e.thumbnail_path, e.status,
                creator.name AS creator_name, creator.email AS creator_email,
                editor.name AS editor_name, editor.email AS editor_email,
                COALESCE(cap.ticket_types, 0) AS ticket_types,
                COALESCE(cap.total_capacity, 0) AS total_capacity,
                COALESCE(cap.quantity_sold, 0) AS quantity_sold,
                COALESCE(cap.quantity_reserved, 0) AS quantity_reserved,
                COALESCE(rev.revenue, 0) AS revenue,
                COALESCE(rev.ledger_tickets, 0) AS ledger_tickets,
                COALESCE(att.attendees, 0) AS attendees,
                COALESCE(att.checked_in, 0) AS checked_in
         FROM events e
         LEFT JOIN admins creator ON creator.id = e.created_by
         LEFT JOIN admins editor ON editor.id = e.updated_by
         LEFT JOIN (
           SELECT event_id, COUNT(*) AS ticket_types, SUM(quantity_total) AS total_capacity,
                  SUM(quantity_sold) AS quantity_sold, SUM(quantity_reserved) AS quantity_reserved
           FROM event_tickets GROUP BY event_id
         ) AS cap ON cap.event_id = e.id
         LEFT JOIN (
           SELECT event_id, SUM(revenue_amount) AS revenue, SUM(quantity) AS ledger_tickets
           FROM event_revenue_ledger GROUP BY event_id
         ) AS rev ON rev.event_id = e.id
         LEFT JOIN (
           SELECT event_id, COUNT(*) AS attendees,
                  SUM(CASE WHEN status = 'redeemed' THEN 1 ELSE 0 END) AS checked_in
           FROM issued_tickets WHERE status IN ('valid', 'redeemed') GROUP BY event_id
         ) AS att ON att.event_id = e.id
         WHERE 1=1";
    $params = [];
    if ($search !== '') {
        $listSql .= ' AND (e.title LIKE :q1 OR e.venue LIKE :q2 OR e.category LIKE :q3)';
        $term = '%' . $search . '%';
        $params = ['q1' => $term, 'q2' => $term, 'q3' => $term];
    }
    if ($filterStatus === 'active') {
        $listSql .= " AND e.status = 'active' AND e.ends_at >= CURRENT_TIMESTAMP";
    } elseif ($filterStatus === 'past') {
        $listSql .= " AND e.status = 'active' AND e.ends_at < CURRENT_TIMESTAMP";
    } elseif ($filterStatus === 'archived') {
        $listSql .= " AND e.status = 'archived'";
    }
    $listSql .= ' ORDER BY e.starts_at DESC, e.id DESC';
    $listStmt = $pdo->prepare($listSql);
    $listStmt->execute($params);
    $allEvents = $listStmt->fetchAll();
}

$activeAdminPage = 'event-reports';
$adminName = admin_current_name();
$adminInitials = admin_initials((string) ($_SESSION['admin_name'] ?? ''), (string) ($_SESSION['admin_email'] ?? ''));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#a91f29">
  <title><?= $eventDetail ? admin_escape((string) $eventDetail['title']) . ' Report' : 'Event Reports' ?> | Hark Angel Films Admin</title>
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
      <span>HARK ANGEL / EVENT REPORTS<?= $eventDetail ? ' / ' . admin_escape(strtoupper((string) $eventDetail['title'])) : '' ?></span>
      <div class="admin-user"><span class="avatar"><?= admin_escape($adminInitials) ?></span><span><b><?= admin_escape($adminName) ?></b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div>
    </header>
    <section class="dashboard-content dashboard-overview">
      <?php if ($eventDetail):
        $evRevenue = array_sum(array_map(static fn (array $r): float => (float) $r['revenue'], $ticketBreakdown));
        $evSold = array_sum(array_map(static fn (array $r): int => (int) $r['quantity_sold'], $ticketBreakdown));
        $evReserved = array_sum(array_map(static fn (array $r): int => (int) $r['quantity_reserved'], $ticketBreakdown));
        $evCapacity = array_sum(array_map(static fn (array $r): int => (int) $r['quantity_total'], $ticketBreakdown));
        $evRemaining = max(0, $evCapacity - $evSold - $evReserved);
        $evSellThrough = $evCapacity > 0 ? round(($evSold / $evCapacity) * 100, 1) : 0.0;
        $evAvgTicket = $evSold > 0 ? $evRevenue / $evSold : 0.0;
        $evStarts = new DateTimeImmutable((string) $eventDetail['starts_at'], $nairobi);
        $evEnds = new DateTimeImmutable((string) $eventDetail['ends_at'], $nairobi);
        $evIsPast = $evEnds < new DateTimeImmutable('now', $nairobi);
        $evStatusLabel = $eventDetail['status'] === 'archived' ? 'Archived' : ($evIsPast ? 'Past event' : 'Active');

        $tierChartLabels = array_map(static fn (array $r): string => (string) $r['name'], $ticketBreakdown);
        $tierChartSold = array_map(static fn (array $r): int => (int) $r['quantity_sold'], $ticketBreakdown);
        $tierChartCap = array_map(static fn (array $r): int => (int) $r['quantity_total'], $ticketBreakdown);
        $tierChartRev = array_map(static fn (array $r): float => (float) $r['revenue'], $ticketBreakdown);
      ?>
        <a class="report-back-link" href="event-reports.php">← Back to all event reports</a>
        <div class="dashboard-title-row report-detail-header">
          <div class="report-event-hero">
            <img class="report-hero-thumb" src="../<?= admin_escape((string) ($eventDetail['thumbnail_path'] ?: 'user/assets/images/no-item-found.jpeg')) ?>" alt="">
            <div>
              <p class="eyebrow"><?= admin_escape(strtoupper((string) $eventDetail['category'])) ?> · <?= admin_escape(strtoupper($evStatusLabel)) ?></p>
              <h1><?= admin_escape((string) $eventDetail['title']) ?></h1>
              <p class="dashboard-intro">
                <?= admin_escape($evStarts->format('D, d M Y · h:i A')) ?> · <?= admin_escape((string) $eventDetail['venue']) ?>
                <?php if (!empty($eventDetail['creator_email'])): ?> · Created by <b><?= admin_escape(admin_display_name((string) ($eventDetail['creator_name'] ?? ''), (string) $eventDetail['creator_email'])) ?></b><?php endif; ?>
                <?php if (!empty($eventDetail['editor_email'])): ?> · Last edited by <b><?= admin_escape(admin_display_name((string) ($eventDetail['editor_name'] ?? ''), (string) $eventDetail['editor_email'])) ?></b><?php endif; ?>
              </p>
            </div>
          </div>
          <div class="dashboard-header-actions">
            <a class="dashboard-secondary-button" href="edit-event.php?id=<?= (int) $eventDetail['id'] ?>">Edit event ↗</a>
          </div>
        </div>

        <section class="dashboard-stat-grid dashboard-stat-grid-4" aria-label="Event KPIs">
          <article class="dashboard-stat stat-crimson">
            <span>Event Revenue</span>
            <strong><?= admin_escape(admin_format_kes($evRevenue, $evRevenue >= 100000)) ?></strong>
            <small>Avg <?= admin_escape(admin_format_kes($evAvgTicket)) ?> per ticket</small>
            <i aria-hidden="true">K</i>
          </article>
          <article class="dashboard-stat stat-blue">
            <span>Tickets Sold</span>
            <strong><?= number_format($evSold) ?> <small style="font-size:12px;opacity:.75">/ <?= number_format($evCapacity) ?></small></strong>
            <small><?= number_format($evRemaining) ?> remaining<?= $evReserved > 0 ? ' · ' . $evReserved . ' reserved' : '' ?></small>
            <i aria-hidden="true">▦</i>
          </article>
          <article class="dashboard-stat stat-green">
            <span>Attendees</span>
            <strong><?= number_format((int) $attRow['issued']) ?></strong>
            <small><?= number_format((int) $buyerRow['unique_buyers']) ?> unique buyers · <?= number_format((int) $attRow['redeemed']) ?> checked in</small>
            <i aria-hidden="true">◉</i>
          </article>
          <article class="dashboard-stat stat-gold">
            <span>Sell-Through Rate</span>
            <strong><?= $evSellThrough ?>%</strong>
            <small><?= number_format((int) $buyerRow['paid_orders']) ?> paid <?= (int) $buyerRow['paid_orders'] === 1 ? 'order' : 'orders' ?></small>
            <i aria-hidden="true">↗</i>
          </article>
        </section>

        <section class="dashboard-widget-grid dashboard-analytics-row">
          <article class="dashboard-widget">
            <header class="widget-heading">
              <div>
                <h2>Revenue Over Time</h2>
                <p>Cumulative ticket sales revenue for this event</p>
              </div>
              <span class="widget-period"><?= admin_escape(admin_format_kes($evRevenue, true)) ?></span>
            </header>
            <?php if ($revenueSeries['labels']): ?>
              <div id="eventRevenueChart" class="ha-area-container"></div>
              <div class="widget-footnote">
                <span class="legend-dot red-dot"></span> Event revenue
                <b><?= number_format($revenueSeries['totalTickets']) ?> tickets sold</b>
              </div>
            <?php else: ?>
              <div class="widget-empty upcoming-empty">No paid revenue recorded for this event yet. The curve will appear after the first completed purchase.</div>
            <?php endif; ?>
          </article>

          <article class="dashboard-widget">
            <header class="widget-heading">
              <div>
                <h2>Tickets Sold by Type</h2>
                <p>Units sold compared to capacity for each tier</p>
              </div>
              <span class="widget-period"><?= count($ticketBreakdown) ?> TIERS</span>
            </header>
            <?php if ($ticketBreakdown): ?>
              <div id="eventTierBarChart" class="ha-bar-container"></div>
              <div class="widget-footnote">
                <span class="legend-dot red-dot"></span> Sold vs gray capacity track
                <b><?= number_format($evSold) ?> / <?= number_format($evCapacity) ?></b>
              </div>
            <?php else: ?>
              <div class="widget-empty upcoming-empty">No ticket tiers configured for this event.</div>
            <?php endif; ?>
          </article>
        </section>

        <!-- Ticket Type Breakdown Table -->
        <article class="dashboard-widget" style="margin-top:14px">
          <header class="widget-heading">
            <div>
              <h2>Ticket Type Revenue Breakdown</h2>
              <p>Exact performance of every ticket option offered by this event</p>
            </div>
          </header>
          <div class="events-table-wrap report-table-wrap">
            <table class="events-table">
              <thead>
                <tr>
                  <th>TICKET TYPE</th>
                  <th>PRICE</th>
                  <th>SOLD / TOTAL</th>
                  <th>REMAINING</th>
                  <th>SELL-THROUGH</th>
                  <th>REVENUE GENERATED</th>
                  <th>REVENUE SHARE</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($ticketBreakdown as $tier):
                  $tSold = (int) $tier['quantity_sold'];
                  $tCap = (int) $tier['quantity_total'];
                  $tRes = (int) $tier['quantity_reserved'];
                  $tRem = max(0, $tCap - $tSold - $tRes);
                  $tPct = $tCap > 0 ? round(($tSold / $tCap) * 100, 1) : 0.0;
                  $tRev = (float) $tier['revenue'];
                  $tShare = $evRevenue > 0 ? round(($tRev / $evRevenue) * 100, 1) : 0.0;
                ?>
                  <tr>
                    <td><b><?= admin_escape((string) $tier['name']) ?></b></td>
                    <td><?= admin_escape(admin_format_kes((float) $tier['price'])) ?></td>
                    <td><?= $tSold ?> / <?= $tCap ?><?= $tRes > 0 ? ' <small class="muted-meta">(' . $tRes . ' res.)</small>' : '' ?></td>
                    <td><?= $tRem ?></td>
                    <td>
                      <div class="inline-progress"><span style="width:<?= min(100, $tPct) ?>%"></span></div>
                      <small class="muted-meta"><?= $tPct ?>%</small>
                    </td>
                    <td><b><?= admin_escape(admin_format_kes($tRev)) ?></b></td>
                    <td><?= $tShare ?>%</td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </article>

        <!-- Attendees / Buyers + Event Audit -->
        <section class="dashboard-widget-grid dashboard-bottom-grid" style="margin-top:14px">
          <article class="dashboard-widget">
            <header class="widget-heading">
              <div>
                <h2>Paid Buyers &amp; Attendees</h2>
                <p>Latest confirmed orders for this event</p>
              </div>
              <a href="purchases.php" class="widget-link">Purchases ↗</a>
            </header>
            <?php if ($eventBuyers): ?>
              <div class="events-table-wrap report-table-wrap">
                <table class="events-table compact-table">
                  <thead>
                    <tr>
                      <th>BUYER</th>
                      <th>TICKETS</th>
                      <th>AMOUNT</th>
                      <th>RECEIPT</th>
                      <th>DATE</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($eventBuyers as $buyer): ?>
                      <tr>
                        <td><b><?= admin_escape((string) ($buyer['customer_name'] ?: 'Guest')) ?></b><small class="purchase-event-title"><?= admin_escape((string) $buyer['customer_email']) ?></small></td>
                        <td><?= (int) $buyer['ticket_count'] ?><small class="purchase-event-title"><?= admin_escape((string) $buyer['ticket_summary']) ?></small></td>
                        <td><?= admin_escape(admin_format_kes((float) $buyer['amount'])) ?></td>
                        <td><?= admin_escape((string) ($buyer['mpesa_receipt'] ?? '—')) ?></td>
                        <td><?= admin_escape(date('d M, H:i', strtotime((string) ($buyer['paid_at'] ?: $buyer['created_at'])))) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php else: ?>
              <div class="widget-empty upcoming-empty">No paid purchases for this event yet.</div>
            <?php endif; ?>
          </article>

          <article class="dashboard-widget">
            <header class="widget-heading">
              <div>
                <h2>Admin Changes</h2>
                <p>History of edits made to this event</p>
              </div>
              <a href="admins.php#audit-log" class="widget-link">All activity ↗</a>
            </header>
            <?php if ($eventAudit): ?>
              <div class="audit-list">
                <?php foreach ($eventAudit as $entry):
                  $meta = admin_action_meta((string) $entry['action']);
                ?>
                  <div class="audit-row audit-row-compact">
                    <span class="audit-avatar"><?= admin_escape(admin_initials((string) $entry['admin_name'], (string) $entry['admin_email'])) ?></span>
                    <div class="audit-copy">
                      <p><b><?= admin_escape(admin_display_name((string) $entry['admin_name'], (string) $entry['admin_email'])) ?></b> <span class="audit-badge audit-<?= admin_escape($meta['tone']) ?>"><?= admin_escape($meta['label']) ?></span></p>
                      <?php if (!empty($entry['details'])): ?><small><?= admin_escape((string) $entry['details']) ?></small><?php endif; ?>
                    </div>
                    <time><?= admin_escape(date('d M, H:i', strtotime((string) $entry['created_at']))) ?></time>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="widget-empty upcoming-empty">No edits logged for this event yet.</div>
            <?php endif; ?>
          </article>
        </section>

        <script src="../script/admin-charts.js?v=analytics-1"></script>
        <script>
          const EV_SERIES = <?= json_encode($revenueSeries, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
          const TIER_DATA = <?= json_encode([
              'labels' => $tierChartLabels,
              'values' => $tierChartSold,
              'capacities' => $tierChartCap,
              'revenues' => $tierChartRev,
          ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

          function renderEventCharts() {
            const areaEl = document.querySelector('#eventRevenueChart');
            if (areaEl && EV_SERIES.labels.length) {
              window.HarkCharts.renderAreaChart(areaEl, {
                labels: EV_SERIES.labels,
                primary: EV_SERIES.primary,
                tickets: EV_SERIES.tickets,
                tooltipTitle: 'Event Revenue',
                height: 220,
              });
            }
            const barEl = document.querySelector('#eventTierBarChart');
            if (barEl && TIER_DATA.labels.length) {
              window.HarkCharts.renderBarChart(barEl, {
                labels: TIER_DATA.labels,
                values: TIER_DATA.values,
                capacities: TIER_DATA.capacities,
                revenues: TIER_DATA.revenues,
                unitLabel: 'tickets',
                height: 220,
              });
            }
          }
          window.addEventListener('resize', renderEventCharts);
          renderEventCharts();
        </script>
      <?php else: ?>
        <div class="dashboard-title-row">
          <div>
            <p class="eyebrow">EVENT ANALYTICS</p>
            <h1>Event Reports</h1>
            <p class="dashboard-intro">Click any event below to view its revenue curve, attendees, and ticket-type breakdown.</p>
          </div>
          <form method="get" class="report-filter-bar">
            <input type="search" name="q" value="<?= admin_escape($search) ?>" placeholder="Search events…" aria-label="Search events">
            <select name="status" onchange="this.form.submit()" aria-label="Filter by status">
              <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>All events</option>
              <option value="active" <?= $filterStatus === 'active' ? 'selected' : '' ?>>Active</option>
              <option value="past" <?= $filterStatus === 'past' ? 'selected' : '' ?>>Past</option>
              <option value="archived" <?= $filterStatus === 'archived' ? 'selected' : '' ?>>Archived</option>
            </select>
            <button type="submit" class="dashboard-secondary-button">Filter</button>
          </form>
        </div>

        <?php if ($allEvents): ?>
          <div class="events-table-wrap">
            <table class="events-table report-events-table">
              <thead>
                <tr>
                  <th>EVENT</th>
                  <th>DATE &amp; VENUE</th>
                  <th>REVENUE</th>
                  <th>TICKETS SOLD</th>
                  <th>ATTENDEES</th>
                  <th>SELL-THROUGH</th>
                  <th>STATUS</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($allEvents as $ev):
                  $evDate = new DateTimeImmutable((string) $ev['starts_at'], $nairobi);
                  $evEnds = new DateTimeImmutable((string) $ev['ends_at'], $nairobi);
                  $isPast = $evEnds < new DateTimeImmutable('now', $nairobi);
                  $statusText = $ev['status'] === 'archived' ? 'Archived' : ($isPast ? 'Past' : 'Active');
                  $statusClass = $ev['status'] === 'archived' ? 'status-muted' : ($isPast ? 'purchase-pending' : 'purchase-paid');
                  $evCap = (int) $ev['total_capacity'];
                  $evSold = (int) $ev['quantity_sold'];
                  $evPct = $evCap > 0 ? round(($evSold / $evCap) * 100, 1) : 0.0;
                ?>
                  <tr class="clickable-report-row" onclick="window.location.href='event-reports.php?event=<?= (int) $ev['id'] ?>'">
                    <td>
                      <div class="admin-event-name">
                        <img src="../<?= admin_escape((string) ($ev['thumbnail_path'] ?: 'user/assets/images/no-item-found.jpeg')) ?>" alt="">
                        <span>
                          <b><?= admin_escape((string) $ev['title']) ?></b>
                          <small><?= admin_escape(ucfirst((string) $ev['category'])) ?><?php if (!empty($ev['creator_email'])): ?> · By <?= admin_escape(admin_display_name((string) ($ev['creator_name'] ?? ''), (string) $ev['creator_email'])) ?><?php endif; ?></small>
                        </span>
                      </div>
                    </td>
                    <td><?= admin_escape($evDate->format('d M Y · h:i A')) ?><small class="purchase-event-title"><?= admin_escape((string) $ev['venue']) ?></small></td>
                    <td><b class="revenue-text"><?= admin_escape(admin_format_kes((float) $ev['revenue'])) ?></b></td>
                    <td><?= $evSold ?> / <?= $evCap ?><small class="purchase-event-title"><?= (int) $ev['ticket_types'] ?> ticket <?= (int) $ev['ticket_types'] === 1 ? 'type' : 'types' ?></small></td>
                    <td><?= (int) $ev['attendees'] ?><small class="purchase-event-title"><?= (int) $ev['checked_in'] ?> checked in</small></td>
                    <td>
                      <div class="inline-progress"><span style="width:<?= min(100, $evPct) ?>%"></span></div>
                      <small class="muted-meta"><?= $evPct ?>%</small>
                    </td>
                    <td><span class="status-pill <?= $statusClass ?>"><?= $statusText ?></span></td>
                    <td><a class="table-report-link" href="event-reports.php?event=<?= (int) $ev['id'] ?>" onclick="event.stopPropagation()">View report ↗</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <section class="admin-empty-state"><span class="empty-event-mark">01 / REPORTS</span><h2>No events match your filter.</h2><p>Create an event or adjust your search filter to inspect event reports.</p><a class="primary-button admin-action-link" href="add-event.php">Add event <span>↗</span></a></section>
        <?php endif; ?>
      <?php endif; ?>

      <footer class="dashboard-footer"><span>HARK ANGEL FILMS · ADMIN STUDIO</span><span>EVENT PERFORMANCE ANALYTICS</span></footer>
    </section>
  </main>
</body>
</html>
