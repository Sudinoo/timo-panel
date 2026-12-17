<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mysql.php';
require_once __DIR__ . '/includes/supabase.php';
require_once __DIR__ . '/includes/telegram.php';

start_secure_session();

// Lock installer permanently once config.php and at least one MySQL admin exist.
$existingConfig = load_config();
if ($existingConfig !== null) {
    try {
        $existingDb = TimoMysql::fromConfig($existingConfig);
        if ($existingDb->countAdmins() > 0) {
            redirect_to('login.php');
        }
    } catch (Throwable) {
        // Allow re-configuring if DB was not initialized yet.
    }
}

$requiredExtensions = ['pdo_mysql', 'curl', 'json', 'mbstring', 'openssl'];
$missingExtensions = [];
foreach ($requiredExtensions as $ext) {
    if (!extension_loaded($ext)) {
        $missingExtensions[] = $ext;
    }
}
$dirWritable = is_writable(__DIR__);

$errors = [];
$form = [
    'db_host' => (string)($_POST['db_host'] ?? ($existingConfig['db_host'] ?? 'localhost')),
    'db_port' => (string)($_POST['db_port'] ?? ($existingConfig['db_port'] ?? '3306')),
    'db_name' => (string)($_POST['db_name'] ?? ($existingConfig['db_name'] ?? '')),
    'db_user' => (string)($_POST['db_user'] ?? ($existingConfig['db_user'] ?? '')),
    'supabase_url' => (string)($_POST['supabase_url'] ?? ($existingConfig['supabase_url'] ?? '')),
    'video_channel' => (string)($_POST['video_channel'] ?? ($existingConfig['video_channel'] ?? '@timovid')),
    'video_message_id' => (string)($_POST['video_message_id'] ?? ($existingConfig['video_message_id'] ?? '2')),
    'results_channel_link' => (string)($_POST['results_channel_link'] ?? ($existingConfig['results_channel_link'] ?? '')),
    'admin_telegram_ids' => (string)($_POST['admin_telegram_ids'] ?? ($existingConfig['admin_telegram_ids'] ?? '')),
    'panel_title' => (string)($_POST['panel_title'] ?? ($existingConfig['panel_title'] ?? 'Timo Bot Admin')),
    'timezone' => (string)($_POST['timezone'] ?? ($existingConfig['timezone'] ?? 'Asia/Tehran')),
    'admin_username' => (string)($_POST['admin_username'] ?? 'admin'),
    'admin_display_name' => (string)($_POST['admin_display_name'] ?? 'Timo Superadmin'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        $errors[] = 'Security token expired. Please reload and submit again.';
    }
    if (!empty($missingExtensions)) {
        $errors[] = 'Missing required PHP extensions: ' . implode(', ', $missingExtensions);
    }
    if (!$dirWritable && $existingConfig === null) {
        $errors[] = 'The timo-admin directory is not writable by PHP. Temporarily grant write permissions (0755) to create config.php.';
    }

    $dbHost = trim($form['db_host']);
    $dbPort = max(1, (int)$form['db_port']);
    $dbName = trim($form['db_name']);
    $dbUser = trim($form['db_user']);
    $dbPass = (string)($_POST['db_pass'] ?? '');

    $supabaseUrl = rtrim(trim($form['supabase_url']), '/');
    $supabaseKey = trim((string)($_POST['supabase_service_key'] ?? ''));
    $botToken = trim((string)($_POST['telegram_bot_token'] ?? ''));
    $videoChannel = trim($form['video_channel']) !== '' ? trim($form['video_channel']) : '@timovid';
    $videoMessageId = max(1, (int)$form['video_message_id']);
    $resultsLink = trim($form['results_channel_link']);
    $adminTelegramIds = trim($form['admin_telegram_ids']);
    $panelTitle = trim($form['panel_title']) !== '' ? trim($form['panel_title']) : 'Timo Bot Admin';
    $timezone = trim($form['timezone']) !== '' ? trim($form['timezone']) : 'Asia/Tehran';

    $adminUser = trim($form['admin_username']);
    $adminDisplay = trim($form['admin_display_name']);
    $adminPass = (string)($_POST['admin_password'] ?? '');
    $adminPassConfirm = (string)($_POST['admin_password_confirm'] ?? '');

    if ($dbHost === '' || $dbName === '' || $dbUser === '') {
        $errors[] = 'MySQL host, database name, and username are required.';
    }
    if (!preg_match('#^https://[a-zA-Z0-9.-]+#', $supabaseUrl) || $supabaseKey === '') {
        $errors[] = 'A valid https:// Supabase URL and Service Role key are required.';
    }
    if ($botToken === '') {
        $errors[] = 'Telegram Bot Token is required.';
    }
    if ($resultsLink !== '' && safe_external_url($resultsLink) === null) {
        $errors[] = 'Results channel link must start with https:// or http://.';
    }
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $adminUser)) {
        $errors[] = 'Panel admin username must be 3–40 characters (letters, numbers, _, ., -).';
    }
    if (strlen($adminPass) < 10) {
        $errors[] = 'Panel admin password must be at least 10 characters.';
    }
    if ($adminPass !== $adminPassConfirm) {
        $errors[] = 'Password confirmation does not match.';
    }
    try {
        new DateTimeZone($timezone);
    } catch (Throwable) {
        $timezone = 'Asia/Tehran';
    }

    if (empty($errors)) {
        try {
            $mysql = new TimoMysql($dbHost, $dbPort, $dbName, $dbUser, $dbPass);
            $mysql->ensureSchema();

            if ($mysql->countAdmins() > 0) {
                $errors[] = 'An admin account already exists in this database. Setup is locked.';
            } else {
                $supabase = new TimoSupabase($supabaseUrl, $supabaseKey);
                $userCount = $supabase->testConnection();

                $telegram = new TimoTelegram($botToken);
                $botInfo = $telegram->getMe();

                $newConfig = [
                    'db_host' => $dbHost,
                    'db_port' => $dbPort,
                    'db_name' => $dbName,
                    'db_user' => $dbUser,
                    'db_pass' => $dbPass,
                    'supabase_url' => $supabaseUrl,
                    'supabase_service_key' => $supabaseKey,
                    'telegram_bot_token' => $botToken,
                    'video_channel' => $videoChannel,
                    'video_message_id' => $videoMessageId,
                    'results_channel_link' => $resultsLink,
                    'admin_telegram_ids' => $adminTelegramIds,
                    'panel_title' => $panelTitle,
                    'timezone' => $timezone,
                ];

                save_config_file($newConfig);
                $adminId = $mysql->createAdmin($adminUser, $adminDisplay, $adminPass, 'superadmin');
                $mysql->logAudit(
                    $adminId,
                    $adminUser,
                    'system_installed',
                    '@' . (string)($botInfo['username'] ?? 'bot'),
                    ['supabase_users_detected' => $userCount],
                    client_ip()
                );

                flash_set('success', 'Installation complete. Sign in with your new Superadmin credentials.');
                redirect_to('login.php');
            }
        } catch (Throwable $ex) {
            $errors[] = 'Setup check failed: ' . $ex->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Install — Timo Bot Admin Panel</title>
  <link rel="stylesheet" href="<?= e(asset_url('assets/style.css')) ?>">
</head>
<body>
  <main class="auth-shell">
    <section class="auth-card install-card">
      <div class="brand-row">
        <div class="brand-badge">T</div>
        <div>
          <h1 class="brand-title">Timo Bot Admin — First-Run Installer</h1>
          <p class="brand-sub">Connect MySQL, Supabase, and Telegram Bot API in your hosting directory (<?= e(detect_base_path() !== '' ? detect_base_path() : '/') ?>).</p>
        </div>
      </div>

      <?php if (!empty($missingExtensions)): ?>
        <div class="alert alert-error">
          Missing PHP extensions: <strong><?= e(implode(', ', $missingExtensions)) ?></strong>. Enable them in cPanel PHP Selector first.
        </div>
      <?php endif; ?>

      <?php if (!$dirWritable && $existingConfig === null): ?>
        <div class="alert alert-warn">
          Directory <code><?= e(TIMO_ADMIN_ROOT) ?></code> is not writable. Grant write permission so PHP can create <code>config.php</code>.
        </div>
      <?php endif; ?>

      <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
          <?php foreach ($errors as $err): ?>
            <div><?= e($err) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e(app_url('install.php')) ?>" autocomplete="off">
        <?= csrf_field() ?>

        <div class="section-heading">1. MySQL Database (Shared Hosting)</div>
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="db_host">MySQL Host</label>
            <input class="input" id="db_host" name="db_host" type="text" required value="<?= e($form['db_host']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="db_port">MySQL Port</label>
            <input class="input mono" id="db_port" name="db_port" type="number" required value="<?= e($form['db_port']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="db_name">Database Name</label>
            <input class="input mono" id="db_name" name="db_name" type="text" required value="<?= e($form['db_name']) ?>" placeholder="cpuser_timo_admin">
          </div>
          <div class="form-group">
            <label class="form-label" for="db_user">Database Username</label>
            <input class="input mono" id="db_user" name="db_user" type="text" required value="<?= e($form['db_user']) ?>" placeholder="cpuser_timo">
          </div>
          <div class="form-group full">
            <label class="form-label" for="db_pass">Database Password</label>
            <input class="input" id="db_pass" name="db_pass" type="password" value="">
          </div>
        </div>

        <div class="section-heading">2. Supabase &amp; Telegram Bot API</div>
        <div class="form-grid">
          <div class="form-group full">
            <label class="form-label" for="supabase_url">Supabase Project URL</label>
            <input class="input mono" id="supabase_url" name="supabase_url" type="url" required value="<?= e($form['supabase_url']) ?>" placeholder="https://xxxxx.supabase.co">
          </div>
          <div class="form-group full">
            <label class="form-label" for="supabase_service_key">Supabase Service / Secret Key</label>
            <input class="input mono" id="supabase_service_key" name="supabase_service_key" type="password" required placeholder="sb_secret_... or service_role JWT">
          </div>
          <div class="form-group full">
            <label class="form-label" for="telegram_bot_token">Telegram Bot Token</label>
            <input class="input mono" id="telegram_bot_token" name="telegram_bot_token" type="password" required placeholder="123456789:AA...">
          </div>
          <div class="form-group">
            <label class="form-label" for="video_channel">Video Channel</label>
            <input class="input mono" id="video_channel" name="video_channel" type="text" value="<?= e($form['video_channel']) ?>" placeholder="@timovid">
          </div>
          <div class="form-group">
            <label class="form-label" for="video_message_id">Video Message ID</label>
            <input class="input mono" id="video_message_id" name="video_message_id" type="number" min="1" value="<?= e($form['video_message_id']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="results_channel_link">Results Channel Invite Link</label>
            <input class="input mono" id="results_channel_link" name="results_channel_link" type="url" value="<?= e($form['results_channel_link']) ?>" placeholder="https://t.me/+...">
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_telegram_ids">Admin Telegram IDs (comma-separated)</label>
            <input class="input mono" id="admin_telegram_ids" name="admin_telegram_ids" type="text" value="<?= e($form['admin_telegram_ids']) ?>" placeholder="6249628261,8457904979">
          </div>
        </div>

        <div class="section-heading">3. First Superadmin Account &amp; Panel Settings</div>
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="panel_title">Panel Title</label>
            <input class="input" id="panel_title" name="panel_title" type="text" value="<?= e($form['panel_title']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="timezone">Display Timezone</label>
            <input class="input mono" id="timezone" name="timezone" type="text" value="<?= e($form['timezone']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_username">Superadmin Username</label>
            <input class="input mono" id="admin_username" name="admin_username" type="text" required value="<?= e($form['admin_username']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_display_name">Display Name</label>
            <input class="input" id="admin_display_name" name="admin_display_name" type="text" value="<?= e($form['admin_display_name']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_password">Password (min 10 characters)</label>
            <input class="input" id="admin_password" name="admin_password" type="password" required minlength="10">
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_password_confirm">Confirm Password</label>
            <input class="input" id="admin_password_confirm" name="admin_password_confirm" type="password" required minlength="10">
          </div>
        </div>

        <button class="btn btn-primary btn-block" type="submit">Verify Connections &amp; Complete Setup</button>
      </form>
    </section>
  </main>
</body>
</html>
