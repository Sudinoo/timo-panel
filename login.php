<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mysql.php';
require_once __DIR__ . '/includes/auth.php';

start_secure_session();

$config = load_config();
if ($config === null) {
    redirect_to('install.php');
}

try {
    $mysql = TimoMysql::fromConfig($config);
    if ($mysql->countAdmins() === 0) {
        redirect_to('install.php');
    }
} catch (Throwable) {
    http_response_code(500);
    echo 'Database connection failed. Check config.php settings.';
    exit;
}

if (resolve_authenticated_admin($mysql) !== null) {
    redirect_to('index.php');
}

$error = null;
$usernameValue = '';
$flash = flash_consume();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameValue = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $ip = client_ip();

    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        $error = 'Security token expired. Refresh the page and try again.';
    } elseif ($usernameValue === '' || $password === '') {
        $error = 'Enter both username and password.';
    } elseif ($mysql->isRateLimited($ip, $usernameValue, 5, 15)) {
        $error = 'Too many failed login attempts. Please wait 15 minutes before trying again.';
        $mysql->logAudit(null, $usernameValue, 'login_rate_limited', $ip, [], $ip);
    } else {
        $admin = $mysql->findAdminByUsername($usernameValue);
        $validPassword = $admin !== null
            && !empty($admin['is_active'])
            && password_verify($password, (string)$admin['password_hash']);

        if ($validPassword) {
            $mysql->recordLoginAttempt($ip, $usernameValue, true);
            $mysql->updateLastLogin((int)$admin['id']);
            $mysql->logAudit((int)$admin['id'], (string)$admin['username'], 'login_success', '', [], $ip);

            session_regenerate_id(true);
            $_SESSION['timo_admin_id'] = (int)$admin['id'];
            $_SESSION['timo_last_activity'] = time();
            unset($_SESSION['_csrf_token']);
            csrf_token();

            redirect_to('index.php');
        } else {
            $mysql->recordLoginAttempt($ip, $usernameValue, false);
            $mysql->logAudit(null, $usernameValue, 'login_failed', $ip, [], $ip);
            $error = 'Invalid username or password.';
        }
    }
}

$panelTitle = (string)($config['panel_title'] ?? 'Timo Bot Admin');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In — <?= e($panelTitle) ?></title>
  <link rel="stylesheet" href="<?= e(asset_url('assets/style.css')) ?>">
</head>
<body>
  <main class="auth-shell">
    <section class="auth-card">
      <div class="brand-row">
        <div class="brand-badge">T</div>
        <div>
          <h1 class="brand-title"><?= e($panelTitle) ?></h1>
          <p class="brand-sub">Sign in to manage verified users, auto-replies, and broadcasts.</p>
        </div>
      </div>

      <?php if ($flash !== null): ?>
        <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : 'info') ?>">
          <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>

      <?php if ($error !== null): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(app_url('login.php')) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
          <label class="form-label" for="username">Username</label>
          <input class="input mono" id="username" name="username" type="text" required autocomplete="username" value="<?= e($usernameValue) ?>">
        </div>
        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <input class="input" id="password" name="password" type="password" required autocomplete="current-password">
        </div>
        <button class="btn btn-primary btn-block" type="submit">Sign In</button>
      </form>
    </section>
  </main>
</body>
</html>
