<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mysql.php';
require_once __DIR__ . '/includes/auth.php';

start_secure_session();
$lang = init_i18n();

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
    echo e(__('app.db_unavailable'));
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
        $error = __('login.err_csrf');
    } elseif ($usernameValue === '' || $password === '') {
        $error = __('login.err_empty');
    } elseif ($mysql->isRateLimited($ip, $usernameValue, 5, 15)) {
        $error = __('login.err_rate_limit');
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
            $_SESSION['timo_lang'] = $lang;
            unset($_SESSION['_csrf_token']);
            csrf_token();

            redirect_to('index.php');
        } else {
            $mysql->recordLoginAttempt($ip, $usernameValue, false);
            $mysql->logAudit(null, $usernameValue, 'login_failed', $ip, [], $ip);
            $error = __('login.err_invalid');
        }
    }
}

$rawPanelTitle = trim((string)($config['panel_title'] ?? ''));
$panelTitle = ($rawPanelTitle === '' || $rawPanelTitle === 'Timo Bot Admin')
    ? __('app.default_title')
    : $rawPanelTitle;
?>
<!doctype html>
<html lang="<?= e($lang) ?>" dir="<?= e(html_dir()) ?>" data-theme="<?= e(current_theme()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(__('login.page_title')) ?> — <?= e($panelTitle) ?></title>
  <?= theme_head_script() ?>
  <?php if ($lang === 'fa'): ?>
    <link rel="preload" href="<?= e(app_url('font/Webfonts/fonts/woff2/YekanBakh-Regular.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?= e(app_url('font/Webfonts/fonts/woff2/YekanBakh-Bold.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <?php endif; ?>
  <link rel="stylesheet" href="<?= e(asset_url('assets/style.css')) ?>">
</head>
<body>
  <main class="auth-shell">
    <section class="auth-card">
      <div class="auth-toolbar">
        <?= render_lang_switcher() ?>
        <?= render_theme_toggle() ?>
      </div>

      <div class="brand-row">
        <div class="brand-badge">T</div>
        <div>
          <h1 class="brand-title"><?= e($panelTitle) ?></h1>
          <p class="brand-sub"><?= e(__('login.subtitle')) ?></p>
        </div>
      </div>

      <?php if ($flash !== null): ?>
        <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : ($flash['type'] === 'error' ? 'error' : 'info')) ?>">
          <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>

      <?php if ($error !== null): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(app_url('login.php')) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
          <label class="form-label" for="username"><?= e(__('login.username')) ?></label>
          <input class="input mono" dir="ltr" id="username" name="username" type="text" required autocomplete="username" value="<?= e($usernameValue) ?>">
        </div>
        <div class="form-group">
          <label class="form-label" for="password"><?= e(__('login.password')) ?></label>
          <div class="pw-field">
            <input class="input" dir="ltr" id="password" name="password" type="password" required autocomplete="current-password">
            <button class="pw-toggle-btn" type="button" data-pw-toggle="password" aria-label="<?= e(__('common.show_pw')) ?>" data-label-show="<?= e(__('common.show_pw')) ?>" data-label-hide="<?= e(__('common.hide_pw')) ?>">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
        <button class="btn btn-primary btn-block" type="submit"><?= e(__('login.submit')) ?></button>
      </form>
    </section>
  </main>
  <script src="<?= e(asset_url('assets/app.js')) ?>"></script>
</body>
</html>
