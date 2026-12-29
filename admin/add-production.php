<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$errors = [];
$values = [
    'title' => '',
    'category' => 'Short film',
    'mark' => '',
    'description' => '',
    'note' => '',
    'video_url' => '',
    'sort_order' => (string) ((int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM productions')->fetchColumn()),
    'status' => 'active',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach ($values as $key => $_) {
        if (isset($_POST[$key]) && is_scalar($_POST[$key])) {
            $values[$key] = trim((string) $_POST[$key]);
        }
    }

    if (!admin_csrf_valid()) $errors[] = 'Your session expired. Refresh this page and try again.';
    if ($values['title'] === '' || mb_strlen($values['title']) > 180) $errors[] = 'Enter a film title up to 180 characters.';
    if ($values['category'] === '' || mb_strlen($values['category']) > 80) $errors[] = 'Enter a category (e.g. Short film, Psychological drama).';
    if (mb_strlen($values['mark']) > 6) $errors[] = 'The monogram mark can be up to 6 characters.';
    if ($values['description'] === '') $errors[] = 'Enter a short description of the film.';
    if (mb_strlen($values['note']) > 180) $errors[] = 'Credit / note must be 180 characters or fewer.';
    if ($values['video_url'] !== '') {
        $scheme = strtolower((string) parse_url($values['video_url'], PHP_URL_SCHEME));
        if (!filter_var($values['video_url'], FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true) || strlen($values['video_url']) > 500) {
            $errors[] = 'Enter a valid http:// or https:// video link, or leave it blank.';
        }
    }
    $sortOrder = filter_var($values['sort_order'], FILTER_VALIDATE_INT);
    if ($sortOrder === false || $sortOrder < 0 || $sortOrder > 65535) $errors[] = 'Display order must be a whole number (0 or higher).';
    if (!in_array($values['status'], ['active', 'hidden'], true)) $values['status'] = 'active';

    $relativeThumbnail = null;
    $targetPath = null;
    $upload = $_FILES['thumbnail'] ?? null;
    $hasFile = $upload && $upload['error'] !== UPLOAD_ERR_NO_FILE;
    if ($hasFile) {
        if ($upload['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The thumbnail image could not be uploaded.';
        } elseif ($upload['size'] > 5 * 1024 * 1024) {
            $errors[] = 'The thumbnail must be 5 MB or smaller.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($upload['tmp_name']);
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $errors[] = 'Upload a JPG, PNG, or WebP thumbnail image.';
            } elseif (!$errors) {
                $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
                $dir = dirname(__DIR__) . '/user/assets/uploads/productions';
                if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                    $errors[] = 'The production image folder could not be created.';
                } else {
                    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
                    $targetPath = $dir . '/' . $filename;
                    $relativeThumbnail = 'user/assets/uploads/productions/' . $filename;
                    if (!move_uploaded_file($upload['tmp_name'], $targetPath)) {
                        $errors[] = 'The thumbnail could not be saved. Check folder permissions.';
                        $targetPath = null;
                        $relativeThumbnail = null;
                    }
                }
            }
        }
    }

    if (!$errors) {
        $mark = $values['mark'];
        if ($mark === '') {
            $words = preg_split('/\s+/', trim($values['title'])) ?: [];
            $mark = count($words) >= 2
                ? strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1))
                : strtoupper(mb_substr($values['title'], 0, 1));
        }
        try {
            $insert = $pdo->prepare(
                'INSERT INTO productions (title, category, mark, description, note, video_url, thumbnail_path, sort_order, status, created_by)
                 VALUES (:title, :category, :mark, :description, :note, :video_url, :thumbnail_path, :sort_order, :status, :created_by)'
            );
            $insert->execute([
                'title' => $values['title'],
                'category' => $values['category'],
                'mark' => $mark,
                'description' => $values['description'],
                'note' => $values['note'],
                'video_url' => $values['video_url'] !== '' ? $values['video_url'] : null,
                'thumbnail_path' => $relativeThumbnail,
                'sort_order' => (int) $sortOrder,
                'status' => $values['status'],
                'created_by' => (int) $_SESSION['admin_id'],
            ]);
            $newId = (int) $pdo->lastInsertId();
            admin_log(
                $pdo,
                'production_created',
                'production',
                $newId,
                $values['title'],
                'Category: ' . $values['category'] . ($values['video_url'] !== '' ? ' · Video link added' : ' · No video link') . ($relativeThumbnail ? ' · Thumbnail uploaded' : '')
            );
            header('Location: productions.php?created=1');
            exit;
        } catch (Throwable $exception) {
            if ($targetPath && is_file($targetPath)) unlink($targetPath);
            error_log('Add production failed: ' . $exception->getMessage());
            $errors[] = 'Could not save the film. Please try again.';
        }
    }
}

$activeAdminPage = 'add-production';
$adminName = admin_current_name();
$adminInitials = admin_initials((string) ($_SESSION['admin_name'] ?? ''), (string) ($_SESSION['admin_email'] ?? ''));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#a91f29">
  <title>Add film | Hark Angel Films Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css">
  <link rel="stylesheet" href="../style/dashboard.css?v=analytics-2">
</head>
<body class="admin-app-page">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="admin-main">
    <header class="admin-topbar">
      <span>HARK ANGEL / ADD FILM</span>
      <div class="admin-user"><span class="avatar"><?= admin_escape($adminInitials) ?></span><span><b><?= admin_escape($adminName) ?></b><small><?= admin_escape((string) $_SESSION['admin_email']) ?></small></span></div>
    </header>
    <section class="dashboard-content admin-events-content">
      <div class="admin-page-heading">
        <div>
          <p class="eyebrow">STORIES IN MOTION</p>
          <h1>Add film</h1>
          <p class="dashboard-intro">Add a previous production to display on the About Us page.</p>
        </div>
        <a class="secondary-action-link" href="productions.php">← All productions</a>
      </div>

      <?php if ($errors): ?><div class="admin-error" role="alert"><b>Check these details:</b><ul><?php foreach ($errors as $error): ?><li><?= admin_escape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

      <form class="event-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= admin_escape((string) $_SESSION['csrf_token']) ?>">
        <section class="form-panel">
          <div class="form-section-heading"><span>01</span><div><h2>Film details</h2><p>Displayed when a visitor hovers or focuses the film card in Stories in Motion.</p></div></div>
          <div class="form-grid">
            <label class="form-field field-wide">Film title<input name="title" maxlength="180" required value="<?= admin_escape($values['title']) ?>" placeholder="e.g. ALTERS"></label>
            <label class="form-field">Category / genre<input name="category" list="productionCategories" maxlength="80" required value="<?= admin_escape($values['category']) ?>" placeholder="e.g. Short film">
              <datalist id="productionCategories">
                <option value="Short film">
                <option value="Psychological drama">
                <option value="Documentary">
                <option value="Drama">
                <option value="Creative media">
                <option value="Feature film">
              </datalist>
            </label>
            <label class="form-field">Credit / note (optional)<input name="note" maxlength="180" value="<?= admin_escape($values['note']) ?>" placeholder="e.g. Written by Hempstone John"></label>
            <label class="form-field field-wide">Description<textarea name="description" rows="4" required placeholder="Briefly describe the story and theme of this film."><?= admin_escape($values['description']) ?></textarea></label>
            <label class="form-field field-wide">Video link (optional)<input name="video_url" type="url" maxlength="500" value="<?= admin_escape($values['video_url']) ?>" placeholder="https://www.youtube.com/watch?v=..."></label>
            <label class="form-field">Monogram fallback (optional)<input name="mark" maxlength="6" value="<?= admin_escape($values['mark']) ?>" placeholder="Auto from title (e.g. A)"></label>
            <label class="form-field">Display order<input name="sort_order" type="number" min="0" max="65535" step="1" required value="<?= admin_escape($values['sort_order']) ?>"></label>
            <label class="form-field">Visibility<select name="status"><option value="active" <?= $values['status'] === 'active' ? 'selected' : '' ?>>Visible on About Us</option><option value="hidden" <?= $values['status'] === 'hidden' ? 'selected' : '' ?>>Hidden (draft)</option></select></label>
          </div>
        </section>

        <section class="form-panel">
          <div class="form-section-heading"><span>02</span><div><h2>Film thumbnail</h2><p>Displayed in the Stories in Motion scrolling portrait reel (max frame 390 × 480 px).</p></div></div>
          <div class="upload-dimension-hint" role="note"><b>Recommended size: 800 × 1000 px</b><span>4:5 portrait ratio · Minimum 400 × 500 px · JPG, PNG or WebP (max 5 MB)</span></div>
          <label class="upload-drop" data-rec-w="800" data-rec-h="1000" data-min-w="400" data-min-h="500" data-empty-label="No image selected (monogram fallback will be used)">
            <input type="file" name="thumbnail" accept="image/jpeg,image/png,image/webp">
            <span class="upload-icon">↥</span>
            <b>Choose a film poster / thumbnail</b>
            <small>Recommended: 800 × 1000 px (4:5 portrait) · Optional · JPG, PNG or WebP · Max 5 MB</small>
            <span class="upload-file-name" data-upload-name>No image selected (monogram fallback will be used)</span>
          </label>
        </section>

        <div class="form-submit-row">
          <p>Visible films appear immediately on the About Us page.</p>
          <button class="primary-button" type="submit">Add film <span>↗</span></button>
        </div>
      </form>
    </section>
  </main>
  <script src="../script/admin-upload-preview.js?v=1"></script>
</body>
</html>
