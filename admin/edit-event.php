<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$eventId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $eventId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
}
if (!$eventId || $eventId < 1) {
    http_response_code(404);
    exit('Event not found.');
}

$eventStatement = $pdo->prepare('SELECT * FROM events WHERE id = :id LIMIT 1');
$eventStatement->execute(['id' => $eventId]);
$event = $eventStatement->fetch();
if (!$event) {
    http_response_code(404);
    exit('Event not found.');
}

$ticketStatement = $pdo->prepare('SELECT * FROM event_tickets WHERE event_id = :event_id ORDER BY sort_order, id');
$ticketStatement->execute(['event_id' => $eventId]);
$storedTickets = $ticketStatement->fetchAll();
$storedByKey = [];
foreach ($storedTickets as $ticket) $storedByKey[$ticket['ticket_key']] = $ticket;

$ticketTypes = [
    'vip' => ['VIP Ticket', 'Premium seating with priority entry (1 pax)'],
    'couple' => ['Couple Ticket (2 pax)', 'Admit two guests together'],
    'group' => ['Group Ticket (4 pax)', 'A better rate when you come as a group'],
    'early_bird' => ['Early Bird', 'Limited advance purchase ticket'],
];
$values = [
    'title' => (string) $event['title'],
    'category' => (string) $event['category'],
    'subtitle' => (string) $event['subtitle'],
    'description' => (string) $event['description'],
    'starts_at' => date('Y-m-d\TH:i', strtotime((string) $event['starts_at'])),
    'ends_at' => date('Y-m-d\TH:i', strtotime((string) $event['ends_at'])),
    'ticket_sales_start_at' => date('Y-m-d\TH:i', strtotime((string) $event['ticket_sales_start_at'])),
    'ticket_sales_end_at' => date('Y-m-d\TH:i', strtotime((string) $event['ticket_sales_end_at'])),
    'venue' => (string) $event['venue'],
    'address' => (string) $event['address'],
    'regular_price' => (string) ($storedByKey['regular']['price'] ?? ''),
    'student_discount' => (string) ($storedByKey['student']['discount_percent'] ?? '20'),
    'student_price' => isset($storedByKey['student']) && $storedByKey['student']['discount_percent'] === null ? (string) $storedByKey['student']['price'] : '',
];
$regularSelected = isset($storedByKey['regular']);
$ticketQuantities = ['regular' => (string) ($storedByKey['regular']['quantity_total'] ?? '100'), 'student' => (string) ($storedByKey['student']['quantity_total'] ?? '100')];
$selectedTickets = [];
$ticketAmounts = [];
foreach ($ticketTypes as $key => $_type) {
    if (isset($storedByKey[$key])) {
        $selectedTickets[] = $key;
        $ticketAmounts[$key] = (string) $storedByKey[$key]['price'];
    } else {
        $ticketAmounts[$key] = '';
    }
}
foreach ($ticketTypes as $key => $_type) $ticketQuantities[$key] = (string) ($storedByKey[$key]['quantity_total'] ?? '100');
$studentSelected = isset($storedByKey['student']);
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach (['title', 'category', 'subtitle', 'description', 'starts_at', 'ends_at', 'ticket_sales_start_at', 'ticket_sales_end_at', 'venue', 'address', 'regular_price', 'student_discount', 'student_price'] as $key) {
        if (isset($_POST[$key]) && is_scalar($_POST[$key])) $values[$key] = trim((string) $_POST[$key]);
    }
    $regularSelected = isset($_POST['regular_ticket']);
    $selectedTickets = isset($_POST['tickets']) && is_array($_POST['tickets'])
        ? array_values(array_intersect(array_keys($ticketTypes), array_map('strval', $_POST['tickets'])))
        : [];
    foreach ($ticketTypes as $key => $_type) {
        $ticketAmounts[$key] = isset($_POST['ticket_price'][$key]) && is_scalar($_POST['ticket_price'][$key])
            ? trim((string) $_POST['ticket_price'][$key])
            : '';
    }
    foreach ($ticketQuantities as $key => $_) {
        $postedQuantity = $_POST['ticket_quantity'][$key] ?? null;
        $ticketQuantities[$key] = is_scalar($postedQuantity) ? trim((string) $postedQuantity) : '';
    }
    $studentSelected = isset($_POST['student_ticket']);

    if (!admin_csrf_valid()) $errors[] = 'Your session expired. Refresh this page and try again.';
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
    if (!$regularSelected && !$selectedTickets && !$studentSelected) $errors[] = 'Select at least one ticket type.';
    $validatedTicketPrices = [];
    foreach ($selectedTickets as $key) {
        $price = filter_var($ticketAmounts[$key], FILTER_VALIDATE_FLOAT);
        if ($price === false || $price <= 0 || $price > 99999999) $errors[] = 'Enter a valid amount for ' . $ticketTypes[$key][0] . '.';
        else $validatedTicketPrices[$key] = $price;
    }
    $studentDiscount = filter_var($values['student_discount'], FILTER_VALIDATE_FLOAT);
    $studentPrice = filter_var($values['student_price'], FILTER_VALIDATE_FLOAT);
    if ($studentSelected && $regularSelected && ($studentDiscount === false || $studentDiscount <= 0 || $studentDiscount >= 100)) $errors[] = 'Student ticket discount must be between 1% and 99%.';
    if ($studentSelected && !$regularSelected && ($studentPrice === false || $studentPrice <= 0 || $studentPrice > 99999999)) $errors[] = 'Enter a student ticket amount when no regular ticket is selected.';
    $selectedTicketKeys = array_merge($regularSelected ? ['regular'] : [], $selectedTickets, $studentSelected ? ['student'] : []);
    $validatedQuantities = [];
    foreach ($selectedTicketKeys as $key) {
        $quantity = filter_var($ticketQuantities[$key] ?? null, FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1 || $quantity > 4294967295) {
            $errors[] = 'Enter a whole number of available tickets for each selected type.';
            continue;
        }
        $committed = (int) ($storedByKey[$key]['quantity_sold'] ?? 0) + (int) ($storedByKey[$key]['quantity_reserved'] ?? 0);
        if ($quantity < $committed) $errors[] = 'Available quantity cannot be lower than tickets sold or currently reserved for payment.';
        $validatedQuantities[$key] = $quantity;
    }
    foreach ($storedByKey as $key => $storedTicket) {
        if (!in_array($key, $selectedTicketKeys, true) && ((int) $storedTicket['quantity_sold'] > 0 || (int) $storedTicket['quantity_reserved'] > 0)) {
            $errors[] = 'A ticket type with sold tickets or active payment reservations cannot be removed.';
        }
    }

    $upload = $_FILES['thumbnail'] ?? null;
    $hasNewThumbnail = $upload && $upload['error'] !== UPLOAD_ERR_NO_FILE;
    $mime = null;
    if ($hasNewThumbnail) {
        if ($upload['error'] !== UPLOAD_ERR_OK) $errors[] = 'The new thumbnail could not be uploaded.';
        elseif ($upload['size'] > 5 * 1024 * 1024) $errors[] = 'The thumbnail must be 5 MB or smaller.';
        else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($upload['tmp_name']);
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) $errors[] = 'Upload a JPG, PNG, or WebP image.';
        }
    }

    $targetPath = null;
    $relativeThumbnail = (string) ($event['thumbnail_path'] ?? '');
    if (!$errors && $hasNewThumbnail) {
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $uploadDirectory = dirname(__DIR__) . '/user/assets/Thumbnail';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            $errors[] = 'The image upload folder could not be created.';
        } else {
            $filename = bin2hex(random_bytes(18)) . '.' . $extension;
            $targetPath = $uploadDirectory . '/' . $filename;
            $relativeThumbnail = 'user/assets/Thumbnail/' . $filename;
            if (!move_uploaded_file($upload['tmp_name'], $targetPath)) $errors[] = 'The thumbnail could not be saved. Check upload folder permissions.';
        }
    }

    if (!$errors) {
        $mapQuery = trim($values['venue'] . ', ' . $values['address']);
        $pdo->beginTransaction();
        try {
            $inventoryLock = $pdo->prepare('SELECT ticket_key, quantity_sold, quantity_reserved FROM event_tickets WHERE event_id = :event_id ORDER BY id FOR UPDATE');
            $inventoryLock->execute(['event_id' => $eventId]);
            $lockedInventory = [];
            foreach ($inventoryLock->fetchAll() as $inventoryRow) $lockedInventory[(string) $inventoryRow['ticket_key']] = $inventoryRow;
            foreach ($selectedTicketKeys as $ticketKey) {
                $committedQuantity = (int) ($lockedInventory[$ticketKey]['quantity_sold'] ?? 0) + (int) ($lockedInventory[$ticketKey]['quantity_reserved'] ?? 0);
                if ((int) $validatedQuantities[$ticketKey] < $committedQuantity) throw new RuntimeException('Ticket stock changed while you were editing. Refresh the event and keep the total at or above sold and reserved tickets.');
            }
            foreach ($lockedInventory as $ticketKey => $inventoryRow) {
                if (!in_array($ticketKey, $selectedTicketKeys, true) && ((int) $inventoryRow['quantity_sold'] > 0 || (int) $inventoryRow['quantity_reserved'] > 0)) {
                    throw new RuntimeException('A ticket with sales or an active payment reservation cannot be removed.');
                }
            }
            $updateEvent = $pdo->prepare(
                'UPDATE events SET title = :title, category = :category, subtitle = :subtitle, description = :description,
                    starts_at = :starts_at, ends_at = :ends_at, ticket_sales_start_at = :ticket_sales_start_at,
                    ticket_sales_end_at = :ticket_sales_end_at, venue = :venue, address = :address,
                    map_query = :map_query, thumbnail_path = :thumbnail_path, status = \'active\', updated_by = :updated_by
                 WHERE id = :id'
            );
            $updateEvent->execute([
                'title' => $values['title'], 'category' => $values['category'], 'subtitle' => $values['subtitle'],
                'description' => $values['description'], 'starts_at' => $startsAt->format('Y-m-d H:i:s'),
                'ends_at' => $endsAt->format('Y-m-d H:i:s'), 'venue' => $values['venue'], 'address' => $values['address'],
                'ticket_sales_start_at' => $ticketSalesStart->format('Y-m-d H:i:s'),
                'ticket_sales_end_at' => $ticketSalesEnd->format('Y-m-d H:i:s'),
                'map_query' => $mapQuery, 'thumbnail_path' => $relativeThumbnail ?: null,
                'updated_by' => (int) $_SESSION['admin_id'], 'id' => $eventId,
            ]);
            $selectedKeyLookup = array_fill_keys($selectedTicketKeys, true);
            $removeTicket = $pdo->prepare('DELETE FROM event_tickets WHERE id = :id AND event_id = :event_id');
            foreach ($storedByKey as $key => $storedTicket) {
                if (!isset($selectedKeyLookup[$key])) {
                    $removeTicket->execute(['id' => $storedTicket['id'], 'event_id' => $eventId]);
                }
            }
            $ticketRows = [];
            $sortOrder = 0;
            if ($regularSelected) {
                $ticketRows[] = [
                    'key' => 'regular', 'name' => 'Regular Ticket', 'description' => 'Standard event admission',
                    'price' => $regularPrice, 'original' => $regularPrice, 'discount' => null, 'badge' => 'Standard', 'quantity' => $validatedQuantities['regular'], 'limit' => 10, 'order' => $sortOrder++,
                ];
            }
            foreach ($selectedTickets as $key) {
                [$name, $description] = $ticketTypes[$key];
                $ticketRows[] = [
                    'key' => $key, 'name' => $name, 'description' => $description,
                    'price' => $validatedTicketPrices[$key], 'original' => $validatedTicketPrices[$key], 'discount' => null,
                    'badge' => $key === 'early_bird' ? 'Early bird' : 'Available', 'quantity' => $validatedQuantities[$key], 'limit' => 10, 'order' => $sortOrder++,
                ];
            }
            if ($studentSelected) {
                $calculatedStudentPrice = $regularSelected
                    ? round((float) $regularPrice * (100 - (float) $studentDiscount) / 100, 2)
                    : (float) $studentPrice;
                $ticketRows[] = [
                    'key' => 'student', 'name' => $regularSelected ? 'Student Discount' : 'Student Ticket', 'description' => 'Valid student ID required at entry',
                    'price' => $calculatedStudentPrice,
                    'original' => $regularSelected ? $regularPrice : $calculatedStudentPrice,
                    'discount' => $regularSelected ? $studentDiscount : null,
                    'badge' => $regularSelected ? 'Student offer' : 'Student ticket', 'quantity' => $validatedQuantities['student'], 'limit' => 10, 'order' => $sortOrder,
                ];
            }
            $insertTicket = $pdo->prepare(
                'INSERT INTO event_tickets (event_id, ticket_key, name, description, price, original_price, discount_percent, badge, max_quantity, quantity_total, sort_order)
                 VALUES (:event_id, :ticket_key, :name, :description, :price, :original_price, :discount_percent, :badge, :max_quantity, :quantity_total, :sort_order)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), price = VALUES(price),
                    original_price = VALUES(original_price), discount_percent = VALUES(discount_percent), badge = VALUES(badge),
                    max_quantity = VALUES(max_quantity), quantity_total = VALUES(quantity_total), sort_order = VALUES(sort_order)'
            );
            foreach ($ticketRows as $ticket) {
                $insertTicket->execute([
                    'event_id' => $eventId, 'ticket_key' => $ticket['key'], 'name' => $ticket['name'], 'description' => $ticket['description'],
                    'price' => $ticket['price'], 'original_price' => $ticket['original'], 'discount_percent' => $ticket['discount'],
                    'badge' => $ticket['badge'], 'max_quantity' => $ticket['limit'], 'quantity_total' => $ticket['quantity'],
                    'sort_order' => $ticket['order'],
                ]);
            }
            $pdo->commit();
            $changes = [];
            if ($values['title'] !== (string) $event['title']) $changes[] = 'title';
            if ($values['category'] !== (string) $event['category']) $changes[] = 'category';
            if ($values['subtitle'] !== (string) $event['subtitle']) $changes[] = 'subtitle';
            if ($values['description'] !== (string) $event['description']) $changes[] = 'description';
            if ($startsAt->format('Y-m-d H:i:s') !== (string) $event['starts_at'] || $endsAt->format('Y-m-d H:i:s') !== (string) $event['ends_at']) $changes[] = 'schedule';
            if ($ticketSalesStart->format('Y-m-d H:i:s') !== (string) $event['ticket_sales_start_at'] || $ticketSalesEnd->format('Y-m-d H:i:s') !== (string) $event['ticket_sales_end_at']) $changes[] = 'sales window';
            if ($values['venue'] !== (string) $event['venue'] || $values['address'] !== (string) $event['address']) $changes[] = 'venue/location';
            if ($hasNewThumbnail) $changes[] = 'thumbnail';
            $ticketChangeNotes = [];
            $newKeys = [];
            foreach ($ticketRows as $ticket) {
                $tk = (string) $ticket['key'];
                $newKeys[$tk] = true;
                if (!isset($storedByKey[$tk])) {
                    $ticketChangeNotes[] = 'added ' . $ticket['name'];
                } else {
                    if (abs((float) $ticket['price'] - (float) $storedByKey[$tk]['price']) > 0.001) {
                        $ticketChangeNotes[] = $ticket['name'] . ' price KES ' . number_format((float) $storedByKey[$tk]['price'], 0) . '→' . number_format((float) $ticket['price'], 0);
                    }
                    if ((int) $ticket['quantity'] !== (int) $storedByKey[$tk]['quantity_total']) {
                        $ticketChangeNotes[] = $ticket['name'] . ' stock ' . (int) $storedByKey[$tk]['quantity_total'] . '→' . (int) $ticket['quantity'];
                    }
                }
            }
            foreach ($storedByKey as $tk => $storedTicket) {
                if (!isset($newKeys[$tk])) $ticketChangeNotes[] = 'removed ' . $storedTicket['name'];
            }
            $allNotes = array_merge($changes ? ['Updated: ' . implode(', ', $changes)] : [], $ticketChangeNotes);
            admin_log($pdo, 'event_updated', 'event', $eventId, $values['title'], $allNotes ? implode(' · ', $allNotes) : 'Saved event details');
            if ($targetPath && $event['thumbnail_path']) {
                $oldRelativePath = (string) $event['thumbnail_path'];
                if (str_starts_with($oldRelativePath, 'user/assets/Thumbnail/') || str_starts_with($oldRelativePath, 'user/assets/uploads/events/')) {
                    $assetsRoot = realpath(dirname(__DIR__) . '/user/assets');
                    $oldPath = realpath(dirname(__DIR__) . '/' . $oldRelativePath);
                    if ($assetsRoot && $oldPath && str_starts_with($oldPath, $assetsRoot . DIRECTORY_SEPARATOR) && is_file($oldPath)) unlink($oldPath);
                }
            }
            header('Location: events.php?updated=1');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($targetPath && is_file($targetPath)) unlink($targetPath);
            $errors[] = 'The event could not be updated. Please check your details and try again.';
        }
    }
}

$activeAdminPage = 'events';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#101310">
  <title>Edit event | Hark Angel Films Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css">
  <link rel="stylesheet" href="../style/dashboard.css?v=analytics-2">
</head>
<body class="admin-app-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main">
    <header class="admin-topbar"><span>HARK ANGEL / EDIT EVENT</span><div class="admin-user"><span class="avatar">HA</span><span><b>Administrator</b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div></header>
    <section class="dashboard-content admin-events-content">
      <div class="admin-page-heading"><div><p class="eyebrow">EVENT MANAGEMENT</p><h1>Edit event</h1><p class="dashboard-intro">Update event details, ticket options or the public thumbnail.</p></div><a class="secondary-action-link" href="events.php">← All events</a></div>
      <?php if (isset($_GET['updated'])): ?><div class="admin-success" role="status">Event details updated.</div><?php endif; ?>
      <?php if ($errors): ?><div class="admin-error" role="alert"><b>Check these details:</b><ul><?php foreach ($errors as $error): ?><li><?= admin_escape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <form class="event-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= admin_escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="id" value="<?= (int) $eventId ?>">
        <section class="form-panel"><div class="form-section-heading"><span>01</span><div><h2>Event details</h2><p>What guests need to know before they book.</p></div></div>
          <div class="form-grid"><label class="form-field field-wide">Event name<input name="title" maxlength="180" required value="<?= admin_escape($values['title']) ?>"></label>
            <label class="form-field">Category<select name="category" required><?php foreach (['theatre' => 'Theatre', 'comedy' => 'Comedy', 'workshop' => 'Workshop', 'live-show' => 'Live show', 'other' => 'Other'] as $value => $label): ?><option value="<?= $value ?>" <?= $values['category'] === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
            <label class="form-field">Short subtitle<input name="subtitle" maxlength="220" required value="<?= admin_escape($values['subtitle']) ?>"></label>
            <label class="form-field field-wide">Event description<textarea name="description" rows="4" required><?= admin_escape($values['description']) ?></textarea></label>
          </div>
        </section>
        <section class="form-panel"><div class="form-section-heading"><span>02</span><div><h2>Date &amp; venue</h2><p>Set the event schedule and where it happens.</p></div></div>
          <div class="form-grid"><label class="form-field">Event starts<input type="datetime-local" name="starts_at" required value="<?= admin_escape($values['starts_at']) ?>"></label><label class="form-field">Event ends<input type="datetime-local" name="ends_at" required value="<?= admin_escape($values['ends_at']) ?>"></label><label class="form-field">Ticket sales start<input type="datetime-local" name="ticket_sales_start_at" required value="<?= admin_escape($values['ticket_sales_start_at']) ?>"></label><label class="form-field">Ticket sales end<input type="datetime-local" name="ticket_sales_end_at" required value="<?= admin_escape($values['ticket_sales_end_at']) ?>"></label><label class="form-field">Venue name<input name="venue" maxlength="180" required value="<?= admin_escape($values['venue']) ?>"></label><label class="form-field">Address / location<input name="address" maxlength="255" required value="<?= admin_escape($values['address']) ?>"></label></div>
        </section>
        <section class="form-panel"><div class="form-section-heading"><span>03</span><div><h2>Event thumbnail</h2><p>Choose a new image to replace the current thumbnail on the event card (302 × 316 px) and detail page (560 × 580 px).</p></div></div>
          <div class="upload-dimension-hint" role="note"><b>Recommended size: 1080 × 1120 px</b><span>Near-square portrait (~1:1) · Minimum 600 × 620 px · JPG, PNG or WebP (max 5 MB)</span></div>
          <div class="current-thumbnail"><img src="../<?= admin_escape((string) ($event['thumbnail_path'] ?: 'user/assets/images/no-item-found.jpeg')) ?>" alt="Current event thumbnail"><span><?= !empty($event['thumbnail_path']) ? 'Current thumbnail' : 'Default thumbnail' ?></span></div>
          <label class="upload-drop" data-rec-w="1080" data-rec-h="1120" data-min-w="600" data-min-h="620" data-empty-label="No new image selected"><input type="file" name="thumbnail" accept="image/jpeg,image/png,image/webp"><span class="upload-icon">↥</span><b>Choose a replacement image</b><small>Recommended: 1080 × 1120 px (approx. 1:1) · JPG, PNG or WebP · Maximum 5 MB</small><span class="upload-file-name" data-upload-name>No new image selected</span></label>
        </section>
        <section class="form-panel"><div class="form-section-heading"><span>04</span><div><h2>Ticket options</h2><p>Select at least one ticket type and set its amount.</p></div></div>
          <div class="ticket-builder"><div class="ticket-builder-row ticket-builder-regular"><label class="ticket-check"><input type="checkbox" name="regular_ticket" value="1" <?= $regularSelected ? 'checked' : '' ?>><span></span></label><div class="ticket-builder-label"><b>Regular ticket</b><small>Standard event admission</small></div><label class="ticket-amount-field">Amount (KES)<input name="regular_price" type="number" min="1" step="0.01" <?= $regularSelected ? 'required' : 'disabled' ?> value="<?= admin_escape($values['regular_price']) ?>"></label><label class="ticket-amount-field">Available tickets<input name="ticket_quantity[regular]" type="number" min="1" step="1" <?= $regularSelected ? 'required' : 'disabled' ?> value="<?= admin_escape($ticketQuantities['regular']) ?>"></label></div>
            <?php foreach ($ticketTypes as $key => [$name, $description]): ?><div class="ticket-builder-row"><label class="ticket-check"><input type="checkbox" name="tickets[]" value="<?= $key ?>" <?= in_array($key, $selectedTickets, true) ? 'checked' : '' ?>><span></span></label><div class="ticket-builder-label"><b><?= admin_escape($name) ?></b><small><?= admin_escape($description) ?></small></div><label class="ticket-amount-field">Amount (KES)<input name="ticket_price[<?= $key ?>]" type="number" min="1" step="0.01" <?= in_array($key, $selectedTickets, true) ? 'required' : 'disabled' ?> value="<?= admin_escape($ticketAmounts[$key]) ?>" placeholder="Amount"></label><label class="ticket-amount-field">Available tickets<input name="ticket_quantity[<?= $key ?>]" type="number" min="1" step="1" <?= in_array($key, $selectedTickets, true) ? 'required' : 'disabled' ?> value="<?= admin_escape($ticketQuantities[$key]) ?>"></label></div><?php endforeach; ?>
            <div class="ticket-builder-row"><label class="ticket-check"><input type="checkbox" name="student_ticket" value="1" <?= $studentSelected ? 'checked' : '' ?>><span></span></label><div class="ticket-builder-label"><b>Student ticket</b><small data-student-help><?= $regularSelected ? 'Set a discount from the regular ticket price.' : 'Enter a student ticket amount.' ?></small></div><label class="ticket-amount-field" data-student-discount-field <?= $regularSelected ? '' : 'hidden' ?>>Discount (%)<input name="student_discount" type="number" min="1" max="99" step="1" <?= $studentSelected && $regularSelected ? 'required' : 'disabled' ?> value="<?= admin_escape($values['student_discount']) ?>"></label><label class="ticket-amount-field" data-student-price-field <?= $regularSelected ? 'hidden' : '' ?>>Amount (KES)<input name="student_price" type="number" min="1" step="0.01" <?= $studentSelected && !$regularSelected ? 'required' : 'disabled' ?> value="<?= admin_escape($values['student_price']) ?>" placeholder="Amount"></label><label class="ticket-amount-field">Available tickets<input name="ticket_quantity[student]" type="number" min="1" step="1" <?= $studentSelected ? 'required' : 'disabled' ?> value="<?= admin_escape($ticketQuantities['student']) ?>"></label></div>
          </div><p class="form-hint">The available quantity includes tickets already sold. It cannot be set below the sold count.</p>
        </section>
        <div class="form-submit-row"><p>Saving keeps the event active on the public page.</p><button class="primary-button" type="submit">Save changes <span>↗</span></button></div>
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
      document.querySelector('[data-student-help]').textContent = regularTicketCheckbox.checked ? 'Set a discount from the regular ticket price.' : 'Enter a student ticket amount.';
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
    syncTicketFields();
  </script>
</body>
</html>
