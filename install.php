<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mysql.php';
require_once __DIR__ . '/includes/supabase.php';
require_once __DIR__ . '/includes/telegram.php';

start_secure_session();
$lang = init_i18n();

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
    'panel_title' => (string)($_POST['panel_title'] ?? ($existingConfig['panel_title'] ?? __('app.default_title'))),
    'timezone' => (string)($_POST['timezone'] ?? ($existingConfig['timezone'] ?? 'Asia/Tehran')),
    'admin_username' => (string)($_POST['admin_username'] ?? 'admin'),
    'admin_display_name' => (string)($_POST['admin_display_name'] ?? __('install.admin_display_default')),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        $errors[] = __('install.err_csrf');
    }
    if (!empty($missingExtensions)) {
        $errors[] = __('install.err_missing_ext', ['extensions' => implode(', ', $missingExtensions)]);
    }
    if (!$dirWritable && $existingConfig === null) {
        $errors[] = __('install.err_dir_writable');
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
    $panelTitle = trim($form['panel_title']) !== '' ? trim($form['panel_title']) : __('app.default_title');
    $timezone = trim($form['timezone']) !== '' ? trim($form['timezone']) : 'Asia/Tehran';

    $adminUser = trim($form['admin_username']);
    $adminDisplay = trim($form['admin_display_name']);
    $adminPass = (string)($_POST['admin_password'] ?? '');
    $adminPassConfirm = (string)($_POST['admin_password_confirm'] ?? '');

    if ($dbHost === '' || $dbName === '' || $dbUser === '') {
        $errors[] = __('install.err_mysql_required');
    }
    if (!preg_match('#^https://[a-zA-Z0-9.-]+#', $supabaseUrl) || $supabaseKey === '') {
        $errors[] = __('install.err_supa_required');
    }
    if ($botToken === '') {
        $errors[] = __('install.err_token_required');
    }
    if ($resultsLink !== '' && safe_external_url($resultsLink) === null) {
        $errors[] = __('install.err_results_url');
    }
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $adminUser)) {
        $errors[] = __('install.err_admin_user');
    }
    if ($adminPass === '') {
        $errors[] = __('login.err_empty');
    }
    if ($adminPass !== $adminPassConfirm) {
        $errors[] = __('install.err_pw_mismatch');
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

            $existingAdminCount = $mysql->countAdmins();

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

            if ($existingAdminCount > 0) {
                $existingAdmin = $mysql->findAdminByUsername($adminUser);
                $validExisting = $existingAdmin !== null
                    && !empty($existingAdmin['is_active'])
                    && password_verify($adminPass, (string)$existingAdmin['password_hash']);
                $resetExisting = !empty($_POST['reset_existing_admin']);

                if (!$validExisting && !$resetExisting) {
                    $errors[] = __('install.err_reconnect_auth');
                } elseif ($resetExisting && strlen($adminPass) < 10) {
                    $errors[] = __('install.err_admin_pw');
                } else {
                    $supabase = new TimoSupabase($supabaseUrl, $supabaseKey);
                    $supabase->testConnection();
                    new TimoTelegram($botToken);

                    if ($resetExisting) {
                        if ($existingAdmin !== null) {
                            $mysql->updateAdminPassword((int)$existingAdmin['id'], $adminPass);
                            $mysql->setAdminActive((int)$existingAdmin['id'], true);
                            $targetAdminId = (int)$existingAdmin['id'];
                            $targetAdminUser = (string)$existingAdmin['username'];
                        } else {
                            $targetAdminId = $mysql->createAdmin($adminUser, $adminDisplay, $adminPass, 'superadmin');
                            $targetAdminUser = $adminUser;
                        }
                    } else {
                        $targetAdminId = (int)$existingAdmin['id'];
                        $targetAdminUser = (string)$existingAdmin['username'];
                    }

                    save_config_file($newConfig);
                    $mysql->logAudit(
                        $targetAdminId,
                        $targetAdminUser,
                        'config_restored',
                        'config.php',
                        ['admin_reset' => $resetExisting],
                        client_ip()
                    );

                    flash_set('success', __('install.reconnected_success'));
                    redirect_to('login.php');
                }
            } else {
                if (strlen($adminPass) < 10) {
                    $errors[] = __('install.err_admin_pw');
                } else {
                    $supabase = new TimoSupabase($supabaseUrl, $supabaseKey);
                    $userCount = $supabase->testConnection();

                    $telegram = new TimoTelegram($botToken);
                    $botInfo = $telegram->getMe();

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

                    flash_set('success', __('install.success'));
                    redirect_to('login.php');
                }
            }
        } catch (Throwable $ex) {
            $errors[] = __('install.err_setup_failed', ['error' => $ex->getMessage()]);
        }
    }
}
?>
<!doctype html>
<html lang="<?= e($lang) ?>" dir="<?= e(html_dir()) ?>" data-theme="<?= e(current_theme()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(__('install.page_title')) ?></title>
  <?= theme_head_script() ?>
  <link rel="stylesheet" href="<?= e(asset_url('assets/style.css')) ?>">
</head>
<body>
  <main class="auth-shell">
    <section class="auth-card install-card">
      <div class="auth-toolbar">
        <?= render_lang_switcher() ?>
        <?= render_theme_toggle() ?>
      </div>

      <div class="brand-row">
        <div class="brand-badge">T</div>
        <div>
          <h1 class="brand-title"><?= e(__('install.heading')) ?></h1>
          <p class="brand-sub"><?= e(__('install.subheading', ['path' => detect_base_path() !== '' ? detect_base_path() : '/'])) ?></p>
        </div>
      </div>

      <div class="alert alert-info">
        <?= e(__('install.reconnect_hint')) ?>
      </div>

      <?php if (!empty($missingExtensions)): ?>
        <div class="alert alert-error">
          <?= e(__('install.missing_ext', ['extensions' => implode(', ', $missingExtensions)])) ?>
        </div>
      <?php endif; ?>

      <?php if (!$dirWritable && $existingConfig === null): ?>
        <div class="alert alert-warn">
          <?= e(__('install.not_writable', ['dir' => TIMO_ADMIN_ROOT])) ?>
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

        <div class="section-heading"><?= e(__('install.sec_mysql')) ?></div>
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="db_host"><?= e(__('install.db_host')) ?></label>
            <input class="input" dir="ltr" id="db_host" name="db_host" type="text" required value="<?= e($form['db_host']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="db_port"><?= e(__('install.db_port')) ?></label>
            <input class="input mono" dir="ltr" id="db_port" name="db_port" type="number" required value="<?= e($form['db_port']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="db_name"><?= e(__('install.db_name')) ?></label>
            <input class="input mono" dir="ltr" id="db_name" name="db_name" type="text" required value="<?= e($form['db_name']) ?>" placeholder="cpuser_timo_admin">
          </div>
          <div class="form-group">
            <label class="form-label" for="db_user"><?= e(__('install.db_user')) ?></label>
            <input class="input mono" dir="ltr" id="db_user" name="db_user" type="text" required value="<?= e($form['db_user']) ?>" placeholder="cpuser_timo">
          </div>
          <div class="form-group full">
            <label class="form-label" for="db_pass"><?= e(__('install.db_pass')) ?></label>
            <input class="input" dir="ltr" id="db_pass" name="db_pass" type="password" value="">
          </div>
        </div>

        <div class="section-heading"><?= e(__('install.sec_supa_tg')) ?></div>
        <div class="form-grid">
          <div class="form-group full">
            <label class="form-label" for="supabase_url"><?= e(__('install.supabase_url')) ?></label>
            <input class="input mono" dir="ltr" id="supabase_url" name="supabase_url" type="url" required value="<?= e($form['supabase_url']) ?>" placeholder="https://xxxxx.supabase.co">
          </div>
          <div class="form-group full">
            <label class="form-label" for="supabase_service_key"><?= e(__('install.supabase_key')) ?></label>
            <input class="input mono" dir="ltr" id="supabase_service_key" name="supabase_service_key" type="password" required placeholder="sb_secret_... or service_role JWT">
          </div>
          <div class="form-group full">
            <label class="form-label" for="telegram_bot_token"><?= e(__('install.bot_token')) ?></label>
            <input class="input mono" dir="ltr" id="telegram_bot_token" name="telegram_bot_token" type="password" required placeholder="123456789:AA...">
          </div>
          <div class="form-group">
            <label class="form-label" for="video_channel"><?= e(__('install.video_channel')) ?></label>
            <input class="input mono" dir="ltr" id="video_channel" name="video_channel" type="text" value="<?= e($form['video_channel']) ?>" placeholder="@timovid">
          </div>
          <div class="form-group">
            <label class="form-label" for="video_message_id"><?= e(__('install.video_message_id')) ?></label>
            <input class="input mono" dir="ltr" id="video_message_id" name="video_message_id" type="number" min="1" value="<?= e($form['video_message_id']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="results_channel_link"><?= e(__('install.results_link')) ?></label>
            <input class="input mono" dir="ltr" id="results_channel_link" name="results_channel_link" type="url" value="<?= e($form['results_channel_link']) ?>" placeholder="https://t.me/+...">
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_telegram_ids"><?= e(__('install.admin_tg_ids')) ?></label>
            <input class="input mono" dir="ltr" id="admin_telegram_ids" name="admin_telegram_ids" type="text" value="<?= e($form['admin_telegram_ids']) ?>" placeholder="6249628261,8457904979">
          </div>
        </div>

        <div class="section-heading"><?= e(__('install.sec_admin')) ?></div>
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="panel_title"><?= e(__('install.panel_title')) ?></label>
            <input class="input" id="panel_title" name="panel_title" type="text" value="<?= e($form['panel_title']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="timezone"><?= e(__('install.timezone')) ?></label>
            <input class="input mono" dir="ltr" id="timezone" name="timezone" type="text" value="<?= e($form['timezone']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_username"><?= e(__('install.admin_username')) ?></label>
            <input class="input mono" dir="ltr" id="admin_username" name="admin_username" type="text" required value="<?= e($form['admin_username']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_display_name"><?= e(__('install.admin_display_name')) ?></label>
            <input class="input" id="admin_display_name" name="admin_display_name" type="text" value="<?= e($form['admin_display_name']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_password"><?= e(__('install.admin_password')) ?></label>
            <input class="input" dir="ltr" id="admin_password" name="admin_password" type="password" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_password_confirm"><?= e(__('install.admin_password_confirm')) ?></label>
            <input class="input" dir="ltr" id="admin_password_confirm" name="admin_password_confirm" type="password" required>
          </div>
          <div class="form-group full">
            <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer;">
              <input type="checkbox" name="reset_existing_admin" value="1" <?= !empty($_POST['reset_existing_admin']) ? 'checked' : '' ?>>
              <span><?= e(__('install.reset_existing_admin')) ?></span>
            </label>
          </div>
        </div>

        <button class="btn btn-primary btn-block" type="submit"><?= e(__('install.submit')) ?></button>
      </form>
    </section>
  </main>
  <script src="<?= e(asset_url('assets/app.js')) ?>"></script>
</body>
</html>
