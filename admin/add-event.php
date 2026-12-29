<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$errors = [];
$values = [
    'title' => '', 'category' => 'theatre', 'subtitle' => '', 'description' => '',
    'starts_at' => '', 'ends_at' => '', 'venue' => '', 'address' => '',
    'ticket_sales_start_at' => (new DateTimeImmutable('now', new DateTimeZone('Africa/Nairobi')))->format('Y-m-d\TH:i'),
    'ticket_sales_end_at' => '',
    'regular_price' => '', 'student_discount' => '20', 'student_price' => '',
];
$ticketTypes = [
    'vip' => ['VIP Ticket', 'Premium seating with priority entry (1 pax)', '3'],
    'couple' => ['Couple Ticket (2 pax)', 'Admit two guests together', '1.8'],
    'group' => ['Group Ticket (4 pax)', 'A better rate when you come as a group', '3.2'],
    'early_bird' => ['Early Bird', 'Limited advance purchase ticket', '0.8'],
];
$selectedTickets = [];
$ticketQuantities = ['regular' => '100', 'student' => '100'];
foreach (array_keys($ticketTypes) as $ticketKey) $ticketQuantities[$ticketKey] = '100';
$regularSelected = true;
$studentSelected = false;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach ($values as $key => $_) {
        if (isset($_POST[$key]) && is_scalar($_POST[$key])) {
            $values[$key] = trim((string) $_POST[$key]);
        }
    }
    $selectedTickets = isset($_POST['tickets']) && is_array($_POST['tickets'])
        ? array_values(array_intersect(array_keys($ticketTypes), array_map('strval', $_POST['tickets'])))
        : [];
    $regularSelected = isset($_POST['regular_ticket']);
    $studentSelected = isset($_POST['student_ticket']);
    foreach ($ticketQuantities as $ticketKey => $_) {
        $postedQuantity = $_POST['ticket_quantity'][$ticketKey] ?? null;
        $ticketQuantities[$ticketKey] = is_scalar($postedQuantity) ? trim((string) $postedQuantity) : '';
    }

    if (!admin_csrf_valid()) {
        $errors[] = 'Your session expired. Refresh this page and try again.';
    }
    if ($values['title'] === '' || mb_strlen($values['title']) > 180) $errors[] = 'Enter an event title up to 180 characters.';
    if (!in_array($values['category'], ['theatre', 'comedy', 'workshop', 'live-show', 'other'], true)) $errors[] = 'Choose an event category.';
    if ($values['subtitle'] === '' || mb_strlen($values['subtitle']) > 220) $errors[] = 'Enter a short event subtitle up to 220 characters.';
    if ($values['description'] === '') $errors[] = 'Enter an event description.';
    if ($values['venue'] === '' || mb_strlen($values['venue']) > 180) $errors[] = 'Enter the event venue.';
    if ($values['address'] === '' || mb_strlen($values['address']) > 255) $errors[] = 'Enter the venue address or location.';

    $startsAt = DateTime::createFromFormat('Y-m-d\TH:i', $values['starts_at']);
    $endsAt = DateTime::createFromFormat('Y-m-d\TH:i', $values['ends_at']);
    if (!$startsAt || !$endsAt || $endsAt <= $startsAt) $errors[] = 'Enter a valid start and end time. The end must be after the start.';
    $ticketSalesStart = DateTime::createFromFormat('Y-m-d\TH:i', $values['ticket_sales_start_at']);
    $ticketSalesEnd = DateTime::createFromFormat('Y-m-d\TH:i', $values['ticket_sales_end_at']);
    if (!$ticketSalesStart || !$ticketSalesEnd || $ticketSalesEnd <= $ticketSalesStart || ($startsAt && $ticketSalesEnd > $startsAt)) {
        $errors[] = 'Set a valid ticket sales period. Sales must end after they start and no later than the event start.';
    }

    $regularPrice = filter_var($values['regular_price'], FILTER_VALIDATE_FLOAT);
    if ($regularSelected && ($regularPrice === false || $regularPrice <= 0 || $regularPrice > 99999999)) $errors[] = 'Enter a regular ticket amount greater than zero.';

    $ticketInputs = [];
    foreach ($selectedTickets as $key) {
        $postedPrice = filter_var($_POST['ticket_price'][$key] ?? null, FILTER_VALIDATE_FLOAT);
        if ($postedPrice === false || $postedPrice <= 0 || $postedPrice > 99999999) {
            $errors[] = 'Enter a valid amount for ' . $ticketTypes[$key][0] . '.';
        } else {
            $ticketInputs[$key] = $postedPrice;
        }
    }

    $studentDiscount = filter_var($_POST['student_discount'] ?? null, FILTER_VALIDATE_FLOAT);
    $studentPrice = filter_var($_POST['student_price'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($studentSelected && $regularSelected && ($studentDiscount === false || $studentDiscount <= 0 || $studentDiscount >= 100)) {
        $errors[] = 'Student ticket discount must be between 1% and 99%.';
    }
    if ($studentSelected && !$regularSelected && ($studentPrice === false || $studentPrice <= 0 || $studentPrice > 99999999)) {
        $errors[] = 'Enter a student ticket amount when no regular ticket is selected.';
    }
    if (!$regularSelected && !$selectedTickets && !$studentSelected) $errors[] = 'Select at least one ticket type.';
    $selectedTicketKeys = array_merge($regularSelected ? ['regular'] : [], $selectedTickets, $studentSelected ? ['student'] : []);
    $validatedQuantities = [];
    foreach ($selectedTicketKeys as $ticketKey) {
        $quantity = filter_var($ticketQuantities[$ticketKey] ?? null, FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1 || $quantity > 4294967295) $errors[] = 'Enter a whole number of available tickets for each selected type.';
        else $validatedQuantities[$ticketKey] = $quantity;
    }

    $upload = $_FILES['thumbnail'] ?? null;
    if (!$upload || $upload['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Choose an event thumbnail image.';
    } elseif ($upload['size'] > 5 * 1024 * 1024) {
        $errors[] = 'The thumbnail must be 5 MB or smaller.';
    } else {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($upload['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $errors[] = 'Upload a JPG, PNG, or WebP image.';
        }
    }

    if (!$errors) {
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $uploadDirectory = dirname(__DIR__) . '/user/assets/Thumbnail';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            $errors[] = 'The image upload folder could not be created.';
        } else {
            $filename = bin2hex(random_bytes(18)) . '.' . $extension;
            $targetPath = $uploadDirectory . '/' . $filename;
            $relativeThumbnail = 'user/assets/Thumbnail/' . $filename;
            if (!move_uploaded_file($upload['tmp_name'], $targetPath)) {
                $errors[] = 'The thumbnail could not be saved. Check upload folder permissions.';
            }
        }
    }

    if (!$errors) {
        $slugBase = trim((string) preg_replace('/[^a-z0-9]+/i', '-', strtolower($values['title'])), '-');
        $slug = substr($slugBase, 0, 150) . '-' . bin2hex(random_bytes(4));
        $mapQuery = trim($values['venue'] . ', ' . $values['address']);
        $pdo->beginTransaction();
        try {
            $eventInsert = $pdo->prepare(
                'INSERT INTO events (slug, title, category, subtitle, description, organizer, starts_at, ends_at, ticket_sales_start_at, ticket_sales_end_at, venue, address, map_query, thumbnail_path, status, created_by)
                 VALUES (:slug, :title, :category, :subtitle, :description, :organizer, :starts_at, :ends_at, :ticket_sales_start_at, :ticket_sales_end_at, :venue, :address, :map_query, :thumbnail_path, \'active\', :created_by)'
            );
            $eventInsert->execute([
                'slug' => $slug,
                'title' => $values['title'],
                'category' => $values['category'],
                'subtitle' => $values['subtitle'],
                'description' => $values['description'],
                'organizer' => 'Hark Angel Films',
                'starts_at' => $startsAt->format('Y-m-d H:i:s'),
                'ends_at' => $endsAt->format('Y-m-d H:i:s'),
                'ticket_sales_start_at' => $ticketSalesStart->format('Y-m-d H:i:s'),
                'ticket_sales_end_at' => $ticketSalesEnd->format('Y-m-d H:i:s'),
                'venue' => $values['venue'],
                'address' => $values['address'],
                'map_query' => $mapQuery,
                'thumbnail_path' => $relativeThumbnail,
                'created_by' => (int) $_SESSION['admin_id'],
            ]);
            $eventId = (int) $pdo->lastInsertId();
            $ticketRows = [];
            $sortOrder = 0;
            if ($regularSelected) {
                $ticketRows[] = [
                    'key' => 'regular', 'name' => 'Regular Ticket', 'description' => 'Standard event admission',
                    'price' => $regularPrice, 'original' => $regularPrice, 'discount' => null, 'badge' => 'Standard', 'quantity' => $validatedQuantities['regular'], 'limit' => 10, 'order' => $sortOrder++,
                ];
            }
            foreach ($selectedTickets as $key) {
                [$name, $description, $multiplier] = $ticketTypes[$key];
                $ticketRows[] = [
                    'key' => $key, 'name' => $name, 'description' => $description,
                    'price' => $ticketInputs[$key], 'original' => $ticketInputs[$key], 'discount' => null,
                    'badge' => $key === 'early_bird' ? 'Early bird' : 'Available', 'quantity' => $validatedQuantities[$key], 'limit' => 10, 'order' => $sortOrder++,
                ];
            }
            if ($studentSelected) {
                $calculatedStudentPrice = $regularSelected
                    ? round((float) $regularPrice * (100 - (float) $studentDiscount) / 100, 2)
                    : (float) $studentPrice;
                $ticketRows[] = [
                    'key' => 'student', 'name' => $regularSelected ? 'Student Discount' : 'Student Ticket', 'description' => 'Valid student ID required at entry',
                    'price' => $calculatedStudentPrice, 'original' => $regularSelected ? $regularPrice : $calculatedStudentPrice,
                    'discount' => $regularSelected ? $studentDiscount : null,
                    'badge' => $regularSelected ? 'Student offer' : 'Student ticket', 'quantity' => $validatedQuantities['student'], 'limit' => 10, 'order' => $sortOrder,
                ];
            }
            $ticketInsert = $pdo->prepare(
                'INSERT INTO event_tickets (event_id, ticket_key, name, description, price, original_price, discount_percent, badge, max_quantity, quantity_total, sort_order)
                 VALUES (:event_id, :ticket_key, :name, :description, :price, :original_price, :discount_percent, :badge, :max_quantity, :quantity_total, :sort_order)'
            );
            foreach ($ticketRows as $ticket) {
                $ticketInsert->execute([
                    'event_id' => $eventId, 'ticket_key' => $ticket['key'], 'name' => $ticket['name'],
                    'description' => $ticket['description'], 'price' => $ticket['price'], 'original_price' => $ticket['original'],
                    'discount_percent' => $ticket['discount'], 'badge' => $ticket['badge'], 'max_quantity' => $ticket['limit'],
                    'quantity_total' => $ticket['quantity'],
                    'sort_order' => $ticket['order'],
                ]);
            }
            $pdo->commit();
            $ticketSummary = implode(', ', array_map(static fn (array $t): string => $t['name'] . ' (KES ' . number_format((float) $t['price'], 0) . ' × ' . $t['quantity'] . ')', $ticketRows));
            admin_log(
                $pdo,
                'event_created',
                'event',
                $eventId,
                $values['title'],
                'Venue: ' . $values['venue'] . ' · Date: ' . $startsAt->format('d M Y, h:i A') . ' · Tickets: ' . $ticketSummary
            );
            header('Location: events.php?created=1');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (isset($targetPath) && is_file($targetPath)) unlink($targetPath);
            $errors[] = 'The event could not be saved. Please check your details and try again.';
        }
    }
}

$activeAdminPage = 'add-event';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#101310">
  <title>Add event | Hark Angel Films Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css">
  <link rel="stylesheet" href="../style/dashboard.css?v=analytics-2">
</head>
<body class="admin-app-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main">
    <header class="admin-topbar"><span>HARK ANGEL / ADD EVENT</span><div class="admin-user"><span class="avatar">HA</span><span><b>Administrator</b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div></header>
    <section class="dashboard-content admin-events-content">
      <div class="admin-page-heading"><div><p class="eyebrow">EVENT MANAGEMENT</p><h1>Add event</h1><p class="dashboard-intro">Add the details, ticket options and thumbnail for your event.</p></div><a class="secondary-action-link" href="events.php">← All events</a></div>
      <?php if ($errors): ?><div class="admin-error" role="alert"><b>Check these details:</b><ul><?php foreach ($errors as $error): ?><li><?= admin_escape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <form class="event-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= admin_escape($_SESSION['csrf_token']) ?>">
        <section class="form-panel"><div class="form-section-heading"><span>01</span><div><h2>Event details</h2><p>What guests need to know before they book.</p></div></div>
          <div class="form-grid"><label class="form-field field-wide">Event name<input name="title" maxlength="180" required value="<?= admin_escape($values['title']) ?>" placeholder="e.g. The Last Letter"></label>
            <label class="form-field">Category<select name="category" required><?php foreach (['theatre' => 'Theatre', 'comedy' => 'Comedy', 'workshop' => 'Workshop', 'live-show' => 'Live show', 'other' => 'Other'] as $value => $label): ?><option value="<?= $value ?>" <?= $values['category'] === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
            <label class="form-field">Short subtitle<input name="subtitle" maxlength="220" required value="<?= admin_escape($values['subtitle']) ?>" placeholder="A short line shown with the event"></label>
            <label class="form-field field-wide">Event description<textarea name="description" rows="4" required placeholder="Tell guests what the event is about."><?= admin_escape($values['description']) ?></textarea></label>
          </div>
        </section>
        <section class="form-panel"><div class="form-section-heading"><span>02</span><div><h2>Date &amp; venue</h2><p>Set the event schedule and where it happens.</p></div></div>
          <div class="form-grid"><label class="form-field">Event starts<input type="datetime-local" name="starts_at" required value="<?= admin_escape($values['starts_at']) ?>"></label><label class="form-field">Event ends<input type="datetime-local" name="ends_at" required value="<?= admin_escape($values['ends_at']) ?>"></label><label class="form-field">Ticket sales start<input type="datetime-local" name="ticket_sales_start_at" required value="<?= admin_escape($values['ticket_sales_start_at']) ?>"></label><label class="form-field">Ticket sales end<input type="datetime-local" name="ticket_sales_end_at" required value="<?= admin_escape($values['ticket_sales_end_at']) ?>"></label><label class="form-field">Venue name<input name="venue" maxlength="180" required value="<?= admin_escape($values['venue']) ?>" placeholder="Kenya National Theatre"></label><label class="form-field">Address / location<input name="address" maxlength="255" required value="<?= admin_escape($values['address']) ?>" placeholder="Harry Thuku Road, Nairobi"></label></div>
        </section>
        <section class="form-panel"><div class="form-section-heading"><span>03</span><div><h2>Event thumbnail</h2><p>This image appears on the public event card (302 × 316 px) and event details page (560 × 580 px).</p></div></div>
          <div class="upload-dimension-hint" role="note"><b>Recommended size: 1080 × 1120 px</b><span>Near-square portrait (~1:1) · Minimum 600 × 620 px · JPG, PNG or WebP (max 5 MB)</span></div>
          <label class="upload-drop" data-rec-w="1080" data-rec-h="1120" data-min-w="600" data-min-h="620" data-empty-label="No image selected"><input type="file" name="thumbnail" accept="image/jpeg,image/png,image/webp" required><span class="upload-icon">↥</span><b>Choose a thumbnail image</b><small>Recommended: 1080 × 1120 px (approx. 1:1) · JPG, PNG or WebP · Maximum 5 MB</small><span class="upload-file-name" data-upload-name>No image selected</span></label>
        </section>
        <section class="form-panel"><div class="form-section-heading"><span>04</span><div><h2>Ticket options</h2><p>Select at least one ticket type and set its amount.</p></div></div>
          <div class="ticket-builder"><div class="ticket-builder-row ticket-builder-regular"><label class="ticket-check"><input type="checkbox" name="regular_ticket" value="1" <?= $regularSelected ? 'checked' : '' ?>><span></span></label><div class="ticket-builder-label"><b>Regular ticket</b><small>Standard event admission</small></div><label class="ticket-amount-field">Amount (KES)<input name="regular_price" type="number" min="1" step="0.01" <?= $regularSelected ? 'required' : 'disabled' ?> value="<?= admin_escape($values['regular_price']) ?>" placeholder="1,500"></label><label class="ticket-amount-field">Available tickets<input name="ticket_quantity[regular]" type="number" min="1" step="1" <?= $regularSelected ? 'required' : 'disabled' ?> value="<?= admin_escape($ticketQuantities['regular']) ?>"></label></div>
            <?php foreach ($ticketTypes as $key => [$name, $description]): ?>
              <div class="ticket-builder-row"><label class="ticket-check"><input type="checkbox" name="tickets[]" value="<?= $key ?>" <?= in_array($key, $selectedTickets, true) ? 'checked' : '' ?>><span></span></label><div class="ticket-builder-label"><b><?= admin_escape($name) ?></b><small><?= admin_escape($description) ?></small></div><label class="ticket-amount-field">Amount (KES)<input name="ticket_price[<?= $key ?>]" type="number" min="1" step="0.01" <?= in_array($key, $selectedTickets, true) ? 'required' : 'disabled' ?> value="<?= admin_escape((string) ($_POST['ticket_price'][$key] ?? '')) ?>" placeholder="Amount"></label><label class="ticket-amount-field">Available tickets<input name="ticket_quantity[<?= $key ?>]" type="number" min="1" step="1" <?= in_array($key, $selectedTickets, true) ? 'required' : 'disabled' ?> value="<?= admin_escape($ticketQuantities[$key]) ?>" placeholder="100"></label></div>
            <?php endforeach; ?>
            <div class="ticket-builder-row"><label class="ticket-check"><input type="checkbox" name="student_ticket" value="1" <?= $studentSelected ? 'checked' : '' ?>><span></span></label><div class="ticket-builder-label"><b>Student ticket</b><small data-student-help><?= $regularSelected ? 'Set a discount from the regular ticket price.' : 'Enter a student ticket amount.' ?></small></div><label class="ticket-amount-field" data-student-discount-field <?= $regularSelected ? '' : 'hidden' ?>>Discount (%)<input name="student_discount" type="number" min="1" max="99" step="1" <?= $studentSelected && $regularSelected ? 'required' : 'disabled' ?> value="<?= admin_escape($values['student_discount']) ?>" placeholder="20"></label><label class="ticket-amount-field" data-student-price-field <?= $regularSelected ? 'hidden' : '' ?>>Amount (KES)<input name="student_price" type="number" min="1" step="0.01" <?= $studentSelected && !$regularSelected ? 'required' : 'disabled' ?> value="<?= admin_escape($values['student_price']) ?>" placeholder="Amount"></label><label class="ticket-amount-field">Available tickets<input name="ticket_quantity[student]" type="number" min="1" step="1" <?= $studentSelected ? 'required' : 'disabled' ?> value="<?= admin_escape($ticketQuantities['student']) ?>"></label></div>
          </div><p class="form-hint">When Regular ticket is selected, the student price is calculated from its amount and the discount percentage. Without a Regular ticket, enter the student ticket amount directly.</p>
        </section>
        <div class="form-submit-row"><p>Publishing makes this event visible on the public page.</p><button class="primary-button" type="submit">Publish event <span>↗</span></button></div>
      </form>
    </section>
  </main>
  <script src="../script/admin-upload-preview.js?v=1"></script>
  <script>
    const regularTicketCheckbox = document.querySelector('[name="regular_ticket"]');
    const regularPriceInput = document.querySelector('[name="regular_price"]');
    const regularQuantityInput = document.querySelector('[name="ticket_quantity[regular]"]');
    const studentTicketCheckbox = document.querySelector('[name="student_ticket"]');
    const studentDiscountInput = document.querySelector('[name="student_discount"]');
    const studentPriceInput = document.querySelector('[name="student_price"]');
    const studentQuantityInput = document.querySelector('[name="ticket_quantity[student]"]');
    const studentDiscountField = document.querySelector('[data-student-discount-field]');
    const studentPriceField = document.querySelector('[data-student-price-field]');
    function syncTicketFields() {
      regularPriceInput.disabled = !regularTicketCheckbox.checked;
      regularPriceInput.required = regularTicketCheckbox.checked;
      regularQuantityInput.disabled = !regularTicketCheckbox.checked;
      regularQuantityInput.required = regularTicketCheckbox.checked;
      studentDiscountField.hidden = !regularTicketCheckbox.checked;
      studentPriceField.hidden = regularTicketCheckbox.checked;
      studentDiscountInput.disabled = !studentTicketCheckbox.checked || !regularTicketCheckbox.checked;
      studentDiscountInput.required = studentTicketCheckbox.checked && regularTicketCheckbox.checked;
      studentPriceInput.disabled = !studentTicketCheckbox.checked || regularTicketCheckbox.checked;
      studentPriceInput.required = studentTicketCheckbox.checked && !regularTicketCheckbox.checked;
      studentQuantityInput.disabled = !studentTicketCheckbox.checked;
      studentQuantityInput.required = studentTicketCheckbox.checked;
      document.querySelector('[data-student-help]').textContent = regularTicketCheckbox.checked
        ? 'Set a discount from the regular ticket price.'
        : 'Enter a student ticket amount.';
      document.querySelectorAll('[name="tickets[]"]').forEach(checkbox => {
        checkbox.closest('.ticket-builder-row').querySelectorAll('input[type="number"]').forEach(input => {
          input.disabled = !checkbox.checked;
          input.required = checkbox.checked;
        });
      });
    }
    regularTicketCheckbox.addEventListener('change', syncTicketFields);
    studentTicketCheckbox.addEventListener('change', syncTicketFields);
    document.querySelectorAll('[name="tickets[]"]').forEach(checkbox => checkbox.addEventListener('change', syncTicketFields));
    document.querySelector('[name="starts_at"]').addEventListener('change', event => {
      const salesEndInput = document.querySelector('[name="ticket_sales_end_at"]');
      if (!salesEndInput.value) salesEndInput.value = event.target.value;
    });
    syncTicketFields();
  </script>
</body>
</html>
