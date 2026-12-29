<?php
declare(strict_types=1);
require __DIR__ . '/admin/config/database.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['payment_csrf'])) $_SESSION['payment_csrf'] = bin2hex(random_bytes(32));

function public_event_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$eventQuery = $pdo->query(
    "SELECT id, slug, title, category, subtitle, description, organizer, starts_at, ends_at,
            ticket_sales_start_at, ticket_sales_end_at, venue, address, map_query, thumbnail_path
     FROM events
     WHERE status = 'active' AND ends_at >= CURRENT_TIMESTAMP
     ORDER BY starts_at ASC, id DESC"
);
$publicEvents = $eventQuery->fetchAll();
$ticketQuery = $pdo->prepare(
    'SELECT ticket_key AS id, name, description, price, original_price AS originalPrice,
            badge, max_quantity AS maxQuantity, quantity_total AS quantityTotal, quantity_sold AS quantitySold,
            quantity_reserved AS quantityReserved
     FROM event_tickets WHERE event_id = :event_id ORDER BY sort_order ASC, id ASC'
);
$publicEventData = [];
$nairobiTime = new DateTimeZone('Africa/Nairobi');
$nowNairobi = new DateTimeImmutable('now', $nairobiTime);
foreach ($publicEvents as &$publicEvent) {
    $ticketQuery->execute(['event_id' => $publicEvent['id']]);
    $tickets = $ticketQuery->fetchAll();
    $publicEvent['tickets'] = $tickets;
    $starts = new DateTimeImmutable((string) $publicEvent['starts_at'], $nairobiTime);
    $ends = new DateTimeImmutable((string) $publicEvent['ends_at'], $nairobiTime);
    $salesStart = new DateTimeImmutable((string) $publicEvent['ticket_sales_start_at'], $nairobiTime);
    $salesEnd = new DateTimeImmutable((string) $publicEvent['ticket_sales_end_at'], $nairobiTime);
    $ticketsForDisplay = array_map(static function (array $ticket) use ($salesStart, $salesEnd, $nowNairobi): array {
        $quantityTotal = (int) $ticket['quantityTotal'];
        $quantitySold = (int) $ticket['quantitySold'];
        $quantityReserved = (int) $ticket['quantityReserved'];
        $remaining = max(0, $quantityTotal - $quantitySold - $quantityReserved);
        if ($remaining === 0) {
            $availabilityStatus = 'sold-out';
            $availabilityLabel = 'Sold out';
        } elseif ($nowNairobi < $salesStart) {
            $availabilityStatus = 'coming-soon';
            $availabilityLabel = 'Sales start ' . $salesStart->format('M j, h:i A');
        } elseif ($nowNairobi > $salesEnd) {
            $availabilityStatus = 'sales-closed';
            $availabilityLabel = 'Sales closed';
        } else {
            $availabilityStatus = 'available';
            $availabilityLabel = 'On sale';
        }
        return [
            'id' => (string) $ticket['id'],
            'name' => (string) $ticket['name'],
            'description' => (string) $ticket['description'],
            'price' => (float) $ticket['price'],
            'originalPrice' => (float) $ticket['originalPrice'],
            'badge' => (string) $ticket['badge'],
            'maxQuantity' => (int) $ticket['maxQuantity'],
            'quantityTotal' => $quantityTotal,
            'quantitySold' => $quantitySold,
            'quantityReserved' => $quantityReserved,
            'remaining' => $remaining,
            'availabilityStatus' => $availabilityStatus,
            'availabilityLabel' => $availabilityLabel,
        ];
    }, $tickets);
    $publicEventData[] = [
        'id' => (string) $publicEvent['slug'],
        'title' => (string) $publicEvent['title'],
        'category' => (string) $publicEvent['category'],
        'subtitle' => (string) $publicEvent['subtitle'],
        'description' => (string) $publicEvent['description'],
        'organizer' => (string) $publicEvent['organizer'],
        'date' => $starts->format('D, M d · g:i A'),
        'endDate' => 'End: ' . $ends->format('D, M d · g:i A'),
        'dateMonth' => strtoupper($starts->format('M')),
        'dateDay' => $starts->format('d'),
        'location' => (string) $publicEvent['venue'] . ' · ' . (string) $publicEvent['address'],
        'startsAt' => $starts->format('Y-m-d'),
        'venue' => (string) $publicEvent['venue'],
        'address' => (string) $publicEvent['address'],
        'mapQuery' => (string) $publicEvent['map_query'],
        'thumbnail' => $publicEvent['thumbnail_path'] ?: null,
        'tickets' => $ticketsForDisplay,
    ];
}
unset($publicEvent);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#e7ecf0">
  <meta name="description" content="Hark Angel Films — films and creative work from Eldoret, Kenya.">
  <title>Hark Angel Films | Film and creative work</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style/main.css?v=payment-checkout-5">
</head>
<body>
  <header class="topbar">
    <div class="top-inner">
      <a class="mini-logo" href="#top" aria-label="Hark Angel Films home"><img src="user/assets/images/logo-2.png" alt="Hark Angel Films"></a>
      <form class="search" id="searchForm" role="search">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path></svg>
        <input id="searchInput" type="search" placeholder="Search for events or products" aria-label="Search for events or products">
      </form>
      <div class="top-actions"><a class="about-link" href="about.php">About Us</a><button class="bag" aria-label="Shopping bag, 0 items"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8h12l1 12H5L6 8Z"></path><path d="M9 8V6a3 3 0 0 1 6 0v2"></path></svg><b>0</b></button></div>
    </div>
  </header>

  <main id="top">
    <section class="store-banner" aria-label="Hark Angel Films banner"><div class="banner-overlay"></div><div class="banner-title"><img src="user/assets/images/logo-2.png" alt="Hark Angel Films"></div></section>
    <section class="store wrap">
      <div class="identity-row"><div class="store-logo"><img src="user/assets/images/logo-2.png" alt="Hark Angel Films"></div><div class="socials"><a href="#contact" aria-label="Instagram">◎</a><a href="#contact" aria-label="X">𝕏</a></div></div>
      <div class="store-about">
        <h1>Hark Angel Films</h1>
        <p class="notice">FILM. STORY. CREATIVE VISION.</p>
        <p class="description" id="description">Hark Angel Films is a film business based in Eldoret, Kenya. We create and share stories through film and visual media.</p>
        <button class="see-more" id="aboutToggle" aria-expanded="false">See More</button>
        <p class="extra-copy" id="extraCopy" hidden>Get in touch by post at P.O. Box 1125-30100, Eldoret, Kenya.</p>
      </div>

      <section class="products" id="products" aria-label="Store products">
        <div class="product-toolbar"><div class="product-count"><span class="cube">◆</span> Events <b id="eventCount"><?= count($publicEvents) ?></b></div><label class="sort-label">Sort by : <select id="sortEvents" aria-label="Sort events"><option value="featured">Featured</option><option value="date">Date</option><option value="price-asc">Price: low to high</option><option value="price-desc">Price: high to low</option></select><span class="chevron"></span></label></div>
        <div class="tabs" role="group" aria-label="Event category"><button class="tab active" data-tab="all">All</button><button class="tab" data-tab="theatre">Theatre</button><button class="tab" data-tab="comedy">Comedy</button><button class="tab" data-tab="workshop">Workshops</button></div>
        <section class="event-showcase" aria-label="Featured events">
          <div class="showcase-heading"><h2>What's Poppin'</h2><span class="heading-arrow">→</span><div class="carousel-controls"><button class="carousel-arrow prev" aria-label="Scroll events left" disabled>‹</button><button class="carousel-arrow next" aria-label="Scroll events right">›</button></div></div>
          <div class="event-rail" id="eventRail">
            <?php foreach ($publicEvents as $publicEvent):
              $ticketPrices = array_map(static fn (array $ticket): float => (float) $ticket['price'], $publicEvent['tickets']);
              $lowestTicketPrice = $ticketPrices ? min($ticketPrices) : 0.0;
              $allTicketTypesSoldOut = $publicEvent['tickets'] !== [] && count(array_filter($publicEvent['tickets'], static fn (array $ticket): bool => (int) $ticket['quantitySold'] < (int) $ticket['quantityTotal'])) === 0;
              $cardDate = new DateTimeImmutable((string) $publicEvent['starts_at'], $nairobiTime);
              $cardCategory = (string) $publicEvent['category'];
            ?>
              <article class="ticket-card" data-event-id="<?= public_event_escape((string) $publicEvent['slug']) ?>" data-category="<?= public_event_escape($cardCategory) ?>" data-title="<?= public_event_escape((string) $publicEvent['title']) ?>" data-price="<?= number_format($lowestTicketPrice, 2, '.', '') ?>" data-date="<?= $cardDate->format('Y-m-d') ?>">
                <div class="poster event-poster">
                  <?php if (!empty($publicEvent['thumbnail_path'])): ?><img class="event-poster-image" src="<?= public_event_escape((string) $publicEvent['thumbnail_path']) ?>" alt=""><?php endif; ?>
                  <span class="poster-kicker">HARK ANGEL FILMS PRESENTS</span>
                  <strong><?= public_event_escape((string) $publicEvent['title']) ?></strong>
                  <small><?= public_event_escape((string) $publicEvent['subtitle']) ?></small>
                </div>
                <div class="ticket-info">
                  <h3><?= public_event_escape((string) $publicEvent['title']) ?></h3>
                  <p class="organizer"><?= public_event_escape((string) $publicEvent['organizer']) ?></p>
                  <p class="price">From KES <?= number_format($lowestTicketPrice, 2) ?></p>
                  <p class="detail">◷ &nbsp;<?= public_event_escape($cardDate->format('D, M d · h:i A')) ?></p>
                  <p class="detail">● &nbsp;<?= public_event_escape((string) $publicEvent['venue']) ?>, <?= public_event_escape((string) $publicEvent['address']) ?></p>
                  <button class="buy-ticket<?= $allTicketTypesSoldOut ? ' sold-out' : '' ?>" data-event-id="<?= public_event_escape((string) $publicEvent['slug']) ?>"><?= $allTicketTypesSoldOut ? 'Sold out' : ($cardCategory === 'workshop' ? 'Book a place' : 'Buy ticket') ?></button>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
          <p class="no-events" id="noEvents" <?= $publicEvents ? 'hidden' : '' ?>><img src="user/assets/images/no-item-found.jpeg" alt=""><span>No events are currently available.</span></p>
        </section>
      </section>

    </section>
    <section class="detail-page" id="eventDetail" hidden aria-live="polite">
      <div class="detail-wrap">
        <nav class="breadcrumbs"><button id="backToStore">Home</button><span>/</span><span id="detailBreadcrumb">Event</span></nav>
        <div class="detail-layout">
          <div class="detail-poster poster" id="detailPoster"></div>
          <div class="event-detail-content">
            <button class="share-button" id="shareEvent" aria-label="Share event">↥</button>
            <h1 id="detailTitle"></h1><p class="detail-subtitle" id="detailSubtitle"></p><p class="detail-description" id="detailDescription"></p>
            <div class="event-facts"><div class="event-date-tile"><span id="detailMonth"></span><b id="detailDay"></b></div><p><strong id="detailDate"></strong><span id="detailEndDate"></span></p></div>
            <div class="event-facts"><div class="fact-icon pin-icon">●</div><p><strong id="detailLocation"></strong><a id="detailVenueLink" href="#" target="_blank" rel="noreferrer">Click to view location</a></p></div>
            <div class="ticket-section-heading"><h2>Tickets</h2><span></span></div>
            <div class="ticket-options" id="ticketOptions"></div>
            <aside class="selection-summary" id="selectionSummary"><div><strong id="selectionCount">0 tickets selected</strong><span id="selectionBreakdown"></span></div><b id="selectionTotal">KES 0.00</b><button type="button" class="checkout-open-button" id="buySelectedTickets" disabled>Buy tickets</button></aside>
          </div>
        </div>
        <section class="related-events"><h2>Similar Events You Might Like</h2><button id="relatedBack">←</button><button id="relatedNext">→</button></section>
      </div>
    </section>
  </main>
  <dialog class="checkout-dialog" id="checkoutDialog" aria-labelledby="checkoutTitle">
    <button type="button" class="checkout-close" aria-label="Close checkout" data-close-checkout>×</button>
    <p class="eyebrow">SECURE CHECKOUT</p><h2 id="checkoutTitle">Complete your purchase</h2>
    <p class="checkout-total-label">Total to pay <strong id="checkoutTotal">KES 0.00</strong></p>
    <form id="checkoutForm">
      <label>Ticket holder name<input type="text" name="name" autocomplete="name" maxlength="120" required></label>
      <label>Email for your tickets<input type="email" name="email" autocomplete="email" maxlength="254" required></label>
      <label>M-Pesa phone number<span class="phone-input-group"><span class="phone-prefix" aria-hidden="true"><svg class="phone-flag" viewBox="0 0 24 16" width="20" height="14" aria-hidden="true"><rect width="24" height="16" rx="2" fill="#fff"/><rect width="24" height="4.8" fill="#111"/><rect y="5.6" width="24" height="4.8" fill="#bb1b22"/><rect y="11.2" width="24" height="4.8" fill="#0d6e32"/><ellipse cx="12" cy="8" rx="2.6" ry="4.5" fill="#bb1b22" stroke="#111" stroke-width=".6"/><path d="M12 3.2v9.6M10.4 4.4l3.2 7.2M13.6 4.4l-3.2 7.2" stroke="#fff" stroke-width=".65" stroke-linecap="round"/></svg><span>+254</span></span><input type="tel" name="phone" inputmode="numeric" autocomplete="off" placeholder="7xxxxxxxx" pattern="[17][0-9]{8}" minlength="9" maxlength="9" title="Enter the last 9 digits starting with 7 or 1 (e.g. 712345678)" required></span></label>
      <p class="checkout-form-error" id="checkoutError" role="alert" hidden></p>
      <button type="submit" class="checkout-submit" id="checkoutSubmit">Send M-Pesa prompt</button>
    </form>
    <div class="checkout-status" id="checkoutStatus" role="status" aria-live="polite" hidden>
      <div class="checkout-stepper" id="checkoutStepper" aria-label="Purchase progress">
        <div class="checkout-step" id="paymentStep"><span class="checkout-step-circle">1</span><span class="checkout-step-copy"><b>M-Pesa payment</b><small>Waiting for confirmation</small></span></div>
        <span class="checkout-step-line" id="checkoutStepLine" aria-hidden="true"></span>
        <div class="checkout-step" id="emailStep"><span class="checkout-step-circle">2</span><span class="checkout-step-copy"><b>Ticket email</b><small>Waiting to send</small></span></div>
      </div>
      <div class="checkout-status-message"><span class="checkout-spinner" aria-hidden="true"></span><p id="checkoutStatusMessage"></p></div>
    </div>
    <small class="checkout-footnote">Your tickets are issued after M-Pesa confirms the transaction.</small>
  </dialog>
  <div class="payment-toast" id="paymentToast" role="status" aria-live="polite" hidden><span class="payment-toast-icon" id="paymentToastIcon" aria-hidden="true"></span><span id="paymentToastText"></span></div>
  <footer class="platform-footer" id="contact">
    <div class="footer-container">
      <div class="footer-main-row">
        <section class="footer-contact" aria-label="Hark Angel Films contact information">
          <a class="footer-logo" href="#top"><img src="user/assets/images/logo-2.png" alt="Hark Angel Films"></a>
          <span class="contact-line"><span class="contact-icon">✉</span>P.O. Box 1125–30100</span>
          <span class="contact-line"><span class="contact-icon">●</span>Eldoret, Kenya</span>
          <div class="footer-socials" aria-label="Social media"><a class="social-instagram" href="#contact" aria-label="Instagram">◎</a><a class="social-x" href="#contact" aria-label="X">𝕏</a><a class="social-facebook" href="#contact" aria-label="Facebook">f</a><a class="social-tiktok" href="#contact" aria-label="TikTok">♪</a><a class="social-youtube" href="#contact" aria-label="YouTube">▶</a></div>
        </section>
        <nav class="footer-column"><h2>Information</h2><a href="about.php">About Us</a></nav>
        <nav class="footer-column"><h2>Categories</h2><a href="#products">Theatre</a><a href="#products">Nightlife &amp; Parties</a><a href="#products">Comedy</a><a href="#products">Workshops</a><a href="#products">Education</a></nav>
        <nav class="footer-column"><h2>Categories</h2><a href="#products">Community</a><a href="#products">Family</a><a href="#products">Live Shows</a><a href="#products">Film, Theatre &amp; Performing Arts</a><a href="#products">Culture</a></nav>
      </div>
      <div class="footer-legal"><span>© 2026 Hark Angel Films. All rights reserved.</span><nav><a href="#contact">Privacy Policy</a><a href="#contact">Terms of Service</a><a href="#contact">Cookie Settings</a></nav></div>
      <div class="footer-watermark" aria-hidden="true">HARK ANGEL FILMS</div>
    </div>
  </footer>
  <script>window.EVENT_DATA = <?= json_encode($publicEventData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>; window.PAYMENT_CSRF = <?= json_encode($_SESSION['payment_csrf']) ?>;</script>
  <script src="script/main.js?v=payment-checkout-5"></script>
</body>
</html>
