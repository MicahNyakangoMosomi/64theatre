<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();

if (!empty($_SESSION['admin_id'])) {
    header('Location: admin-dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/config/database.php';

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter a valid email and password.';
    } else {
        $statement = $pdo->prepare('SELECT id, name, email, password_hash FROM admins WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $admin = $statement->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $admin['id'];
            $_SESSION['admin_name'] = (string) ($admin['name'] ?? '');
            $_SESSION['admin_email'] = $admin['email'];
            header('Location: admin-dashboard.php');
            exit;
        }

        $error = 'Email or password is incorrect.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#101310">
  <title>Admin sign in | Hark Angel Films</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../style/admin.css">
  <link rel="stylesheet" href="../style/dashboard.css">
</head>
<body class="admin-auth-page">
  <main class="auth-shell">
    <a class="auth-brand" href="../index.php"><img src="../user/assets/images/logo-2.png" alt="Hark Angel Films"></a>
    <section class="auth-card" aria-labelledby="login-title">
      <span class="eyebrow">HARK ANGEL FILMS · ADMIN</span>
      <h1 id="login-title">Welcome back</h1>
      <p class="auth-intro">Sign in to manage your events.</p>
      <?php if ($error !== ''): ?>
        <p class="form-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
      <form method="post" action="login.php" class="login-form">
        <label for="email">Admin email</label>
        <input id="email" name="email" type="email" autocomplete="username" required value="<?= htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="primary-button" type="submit">Sign in <span aria-hidden="true">↗</span></button>
      </form>
      <a class="back-link" href="../index.php">← Back to Hark Angel Films</a>
    </section>
    <p class="auth-footnote">Private access for Hark Angel Films administrators</p>
  </main>
</body>
</html>
