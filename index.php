<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mysql.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/supabase.php';
require_once __DIR__ . '/includes/telegram.php';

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
    echo 'Database connection unavailable. Verify MySQL settings in config.php.';
    exit;
}

$currentAdmin = require_authenticated_admin($mysql);
$supabase = TimoSupabase::fromConfig($config);
$telegram = TimoTelegram::fromConfig($config);
$timezone = (string)($config['timezone'] ?? 'Asia/Tehran');
$panelTitle = (string)($config['panel_title'] ?? 'Timo Bot Admin');

$allowedTabs = ['overview', 'users', 'replies', 'broadcast', 'admins', 'settings', 'audit'];
$tab = (string)($_GET['tab'] ?? 'overview');
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'overview';
}

$broadcastReport = null;

// Handle all authenticated POST mutations with CSRF verification.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security token mismatch. Please retry.');
        redirect_to('index.php?tab=' . rawurlencode($tab));
    }

    $action = (string)($_POST['action'] ?? '');
    $ip = client_ip();
    $adminId = (int)$currentAdmin['id'];
    $adminUser = (string)$currentAdmin['username'];
    $isSuperadmin = (($currentAdmin['role'] ?? '') === 'superadmin');

    try {
        switch ($action) {
            case 'export_csv':
                $mysql->logAudit($adminId, $adminUser, 'export_users_csv', 'public.users', [], $ip);
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="timo-users-' . gmdate('Ymd-His') . '.csv"');
                $out = fopen('php://output', 'wb');
                if ($out !== false) {
                    // UTF-8 BOM for clean Persian display in Excel
                    fwrite($out, "\xEF\xBB\xBF");
                    fputcsv($out, ['telegram_id', 'username', 'first_name', 'last_name', 'phone_number', 'verified_at', 'created_at']);
                    $offset = 0;
                    $batchSize = 500;
                    while ($offset < 50000) {
                        $batch = $supabase->fetchUsersBatch($offset, $batchSize);
                        if (empty($batch)) {
                            break;
                        }
                        foreach ($batch as $row) {
                            fputcsv($out, [
                                csv_safe_cell($row['telegram_id'] ?? ''),
                                csv_safe_cell($row['username'] ?? ''),
                                csv_safe_cell($row['first_name'] ?? ''),
                                csv_safe_cell($row['last_name'] ?? ''),
                                csv_safe_cell($row['phone_number'] ?? ''),
                                csv_safe_cell($row['verified_at'] ?? ''),
                                csv_safe_cell($row['created_at'] ?? ''),
                            ]);
                        }
                        if (count($batch) < $batchSize) {
                            break;
                        }
                        $offset += $batchSize;
                    }
                    fclose($out);
                }
                exit;

            case 'delete_user':
                $tgId = filter_var($_POST['telegram_id'] ?? null, FILTER_VALIDATE_INT);
                if ($tgId === false || $tgId <= 0) {
                    throw new InvalidArgumentException('Invalid Telegram user ID.');
                }
                $supabase->deleteUser((int)$tgId);
                $mysql->logAudit($adminId, $adminUser, 'delete_user', (string)$tgId, [], $ip);
                flash_set('success', 'User ' . $tgId . ' deleted from Supabase.');
                redirect_to('index.php?tab=users');

            case 'send_test_video':
                $tgId = filter_var($_POST['telegram_id'] ?? null, FILTER_VALIDATE_INT);
                if ($tgId === false || $tgId <= 0) {
                    throw new InvalidArgumentException('Invalid Telegram user ID.');
                }
                $videoChannel = (string)($config['video_channel'] ?? '@timovid');
                $videoMessageId = (int)($config['video_message_id'] ?? 2);
                $telegram->copyMessage((int)$tgId, $videoChannel, $videoMessageId);
                $mysql->logAudit($adminId, $adminUser, 'send_video_dm', (string)$tgId, ['source' => $videoChannel . '#' . $videoMessageId], $ip);
                flash_set('success', 'Video post delivered to user ' . $tgId . '.');
                redirect_to('index.php?tab=users');

            case 'save_reply':
                $keyword = trim((string)($_POST['keyword'] ?? ''));
                $matchType = (string)($_POST['match_type'] ?? 'exact');
                $replyType = (string)($_POST['reply_type'] ?? 'text');
                $replyText = trim((string)($_POST['reply_text'] ?? ''));
                $channelPostUrl = trim((string)($_POST['channel_post_url'] ?? ''));

                if ($keyword === '') {
                    throw new InvalidArgumentException('Keyword is required.');
                }
                if ($replyType === 'channel_post') {
                    $parsed = TimoTelegram::parseChannelPostLink($channelPostUrl);
                    if ($parsed === null) {
                        throw new InvalidArgumentException('Enter a valid Telegram post link (e.g. https://t.me/timovid/2).');
                    }
                    $supabase->upsertAutoReply(
                        $keyword,
                        $matchType,
                        'channel_post',
                        $replyText !== '' ? $replyText : null,
                        $parsed['source_chat'],
                        $parsed['source_message_id']
                    );
                } else {
                    if ($replyText === '') {
                        throw new InvalidArgumentException('Reply text is required.');
                    }
                    $supabase->upsertAutoReply($keyword, $matchType, 'text', $replyText);
                }
                $mysql->logAudit($adminId, $adminUser, 'save_auto_reply', $keyword, ['reply_type' => $replyType, 'match_type' => $matchType], $ip);
                flash_set('success', 'Auto-reply rule saved.');
                redirect_to('index.php?tab=replies');

            case 'toggle_reply':
                $ruleId = filter_var($_POST['rule_id'] ?? null, FILTER_VALIDATE_INT);
                $nextActive = ((string)($_POST['next_active'] ?? '0')) === '1';
                if ($ruleId === false || $ruleId <= 0) {
                    throw new InvalidArgumentException('Invalid rule ID.');
                }
                $supabase->setAutoReplyActive((int)$ruleId, $nextActive);
                $mysql->logAudit($adminId, $adminUser, 'toggle_auto_reply', (string)$ruleId, ['is_active' => $nextActive], $ip);
                flash_set('success', 'Auto-reply status updated.');
                redirect_to('index.php?tab=replies');

            case 'delete_reply':
                $ruleId = filter_var($_POST['rule_id'] ?? null, FILTER_VALIDATE_INT);
                if ($ruleId === false || $ruleId <= 0) {
                    throw new InvalidArgumentException('Invalid rule ID.');
                }
                $supabase->deleteAutoReply((int)$ruleId);
                $mysql->logAudit($adminId, $adminUser, 'delete_auto_reply', (string)$ruleId, [], $ip);
                flash_set('success', 'Auto-reply rule deleted.');
                redirect_to('index.php?tab=replies');

            case 'broadcast_send':
                if (empty($_POST['confirm_send'])) {
                    throw new InvalidArgumentException('Please confirm delivery before sending.');
                }
                $mode = (string)($_POST['mode'] ?? 'single_text');
                $targetIdRaw = trim((string)($_POST['target_telegram_id'] ?? ''));
                $messageText = trim((string)($_POST['message_text'] ?? ''));
                $postLink = trim((string)($_POST['post_link'] ?? ''));
                $batchOffset = max(0, (int)($_POST['batch_offset'] ?? 0));
                $batchLimit = max(1, min(100, (int)($_POST['batch_limit'] ?? 50)));

                $isCopy = str_contains($mode, 'copy');
                $parsedPost = null;
                if ($isCopy) {
                    $parsedPost = TimoTelegram::parseChannelPostLink($postLink);
                    if ($parsedPost === null) {
                        throw new InvalidArgumentException('Enter a valid Telegram post link (e.g. https://t.me/timovid/2).');
                    }
                } elseif ($messageText === '') {
                    throw new InvalidArgumentException('Message text cannot be empty.');
                }

                $recipients = [];
                if (str_starts_with($mode, 'single')) {
                    if (!preg_match('/^\d{3,20}$/', $targetIdRaw)) {
                        throw new InvalidArgumentException('Enter a valid numeric Telegram ID for test delivery.');
                    }
                    $recipients[] = (int)$targetIdRaw;
                } else {
                    @set_time_limit(120);
                    $rows = $supabase->fetchUsersBatch($batchOffset, $batchLimit);
                    foreach ($rows as $r) {
                        if (!empty($r['telegram_id'])) {
                            $recipients[] = (int)$r['telegram_id'];
                        }
                    }
                }

                $sent = 0;
                $failed = 0;
                $sampleError = null;
                foreach ($recipients as $chatId) {
                    try {
                        if ($isCopy && $parsedPost !== null) {
                            $telegram->copyMessage($chatId, $parsedPost['source_chat'], $parsedPost['source_message_id']);
                        } else {
                            $telegram->sendMessage($chatId, $messageText);
                        }
                        $sent++;
                    } catch (Throwable $sendEx) {
                        $failed++;
                        $sampleError = $sendEx->getMessage();
                    }
                    if (count($recipients) > 1) {
                        usleep(45000);
                    }
                }

                $broadcastReport = [
                    'attempted' => count($recipients),
                    'sent' => $sent,
                    'failed' => $failed,
                    'sample_error' => $sampleError,
                ];
                $mysql->logAudit(
                    $adminId,
                    $adminUser,
                    'telegram_broadcast',
                    $mode,
                    ['attempted' => count($recipients), 'sent' => $sent, 'failed' => $failed],
                    $ip
                );
                break;

            case 'change_password':
                $curPw = (string)($_POST['current_password'] ?? '');
                $newPw = (string)($_POST['new_password'] ?? '');
                $confirmPw = (string)($_POST['confirm_password'] ?? '');

                $fullAdmin = $mysql->findAdminByUsername($adminUser);
                if ($fullAdmin === null || !password_verify($curPw, (string)$fullAdmin['password_hash'])) {
                    throw new InvalidArgumentException('Current password is incorrect.');
                }
                if (strlen($newPw) < 10) {
                    throw new InvalidArgumentException('New password must be at least 10 characters.');
                }
                if ($newPw !== $confirmPw) {
                    throw new InvalidArgumentException('New password confirmation does not match.');
                }
                $mysql->updateAdminPassword($adminId, $newPw);
                $mysql->logAudit($adminId, $adminUser, 'change_password', $adminUser, [], $ip);
                flash_set('success', 'Your password has been updated.');
                redirect_to('index.php?tab=admins');

            case 'create_admin':
                if (!$isSuperadmin) {
                    throw new RuntimeException('Only Superadmins can add admin accounts.');
                }
                $newUsername = trim((string)($_POST['username'] ?? ''));
                $newDisplay = trim((string)($_POST['display_name'] ?? ''));
                $newRole = ((string)($_POST['role'] ?? 'admin')) === 'superadmin' ? 'superadmin' : 'admin';
                $newPassword = (string)($_POST['password'] ?? '');

                if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $newUsername)) {
                    throw new InvalidArgumentException('Username must be 3–40 characters (letters, numbers, _, ., -).');
                }
                if (strlen($newPassword) < 10) {
                    throw new InvalidArgumentException('Password must be at least 10 characters.');
                }
                if ($mysql->findAdminByUsername($newUsername) !== null) {
                    throw new InvalidArgumentException('That username already exists.');
                }
                $createdId = $mysql->createAdmin($newUsername, $newDisplay, $newPassword, $newRole);
                $mysql->logAudit($adminId, $adminUser, 'create_admin', $newUsername, ['role' => $newRole, 'created_id' => $createdId], $ip);
                flash_set('success', 'Admin account "' . $newUsername . '" created.');
                redirect_to('index.php?tab=admins');

            case 'toggle_admin':
                if (!$isSuperadmin) {
                    throw new RuntimeException('Only Superadmins can modify admin status.');
                }
                $targetAdminId = filter_var($_POST['target_admin_id'] ?? null, FILTER_VALIDATE_INT);
                $nextActive = ((string)($_POST['next_active'] ?? '0')) === '1';
                if ($targetAdminId === false || (int)$targetAdminId <= 0 || (int)$targetAdminId === $adminId) {
                    throw new InvalidArgumentException('Invalid target admin account.');
                }
                $mysql->setAdminActive((int)$targetAdminId, $nextActive);
                $mysql->logAudit($adminId, $adminUser, 'toggle_admin', (string)$targetAdminId, ['is_active' => $nextActive], $ip);
                flash_set('success', 'Admin status updated.');
                redirect_to('index.php?tab=admins');

            case 'save_settings':
                if (!$isSuperadmin) {
                    throw new RuntimeException('Only Superadmins can update configuration.');
                }
                $updated = $config;
                $updated['panel_title'] = trim((string)($_POST['panel_title'] ?? 'Timo Bot Admin')) ?: 'Timo Bot Admin';
                $tz = trim((string)($_POST['timezone'] ?? 'Asia/Tehran')) ?: 'Asia/Tehran';
                try {
                    new DateTimeZone($tz);
                    $updated['timezone'] = $tz;
                } catch (Throwable) {
                    throw new InvalidArgumentException('Invalid timezone identifier.');
                }
                $updated['video_channel'] = trim((string)($_POST['video_channel'] ?? '@timovid')) ?: '@timovid';
                $updated['video_message_id'] = max(1, (int)($_POST['video_message_id'] ?? 2));
                $resultsLink = trim((string)($_POST['results_channel_link'] ?? ''));
                if ($resultsLink !== '' && safe_external_url($resultsLink) === null) {
                    throw new InvalidArgumentException('Results link must be a valid https:// URL.');
                }
                $updated['results_channel_link'] = $resultsLink;
                $updated['admin_telegram_ids'] = trim((string)($_POST['admin_telegram_ids'] ?? ''));

                $newSupaUrl = rtrim(trim((string)($_POST['supabase_url'] ?? '')), '/');
                if (!preg_match('#^https://[a-zA-Z0-9.-]+#', $newSupaUrl)) {
                    throw new InvalidArgumentException('Supabase URL must start with https://');
                }
                $updated['supabase_url'] = $newSupaUrl;

                $newSupaKey = trim((string)($_POST['new_supabase_key'] ?? ''));
                if ($newSupaKey !== '') {
                    $updated['supabase_service_key'] = $newSupaKey;
                }
                $newBotToken = trim((string)($_POST['new_bot_token'] ?? ''));
                if ($newBotToken !== '') {
                    new TimoTelegram($newBotToken);
                    $updated['telegram_bot_token'] = $newBotToken;
                }

                // Verify Supabase connectivity before saving changes
                TimoSupabase::fromConfig($updated)->testConnection();
                save_config_file($updated);
                $mysql->logAudit($adminId, $adminUser, 'save_settings', 'config.php', ['keys_rotated' => ($newSupaKey !== '' || $newBotToken !== '')], $ip);
                flash_set('success', 'Settings saved cleanly.');
                redirect_to('index.php?tab=settings');
        }
    } catch (Throwable $ex) {
        flash_set('error', $ex->getMessage());
        if ($action !== 'broadcast_send') {
            redirect_to('index.php?tab=' . rawurlencode($tab));
        }
    }
}

$flash = flash_consume();
$dataError = null;
$stats = ['total_users' => 0, 'last_24h' => 0, 'last_7d' => 0, 'total_replies' => 0, 'active_replies' => 0];
$recentUsers = [];
$recentAudit = [];
$botInfo = null;
$botError = null;
$usersPage = ['rows' => [], 'total' => 0, 'page' => 1, 'per_page' => 25];
$search = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'verified_at.desc');
$page = max(1, (int)($_GET['page'] ?? 1));
$replies = [];
$adminsList = [];
$auditLogs = [];

try {
    if ($tab === 'overview') {
        $stats = $supabase->getStats();
        $recentUsers = $supabase->fetchUsersBatch(0, 8);
        $recentAudit = $mysql->listAuditLogs(8);
        try {
            $botInfo = $telegram->getMe();
        } catch (Throwable $tgEx) {
            $botError = $tgEx->getMessage();
        }
    } elseif ($tab === 'users') {
        $usersPage = $supabase->listUsers($search, $page, 25, $sort);
    } elseif ($tab === 'replies') {
        $replies = $supabase->listAutoReplies();
    } elseif ($tab === 'broadcast') {
        $stats = $supabase->getStats();
    } elseif ($tab === 'admins') {
        $adminsList = $mysql->listAdmins();
    } elseif ($tab === 'audit') {
        $auditLogs = $mysql->listAuditLogs(80);
    }
} catch (Throwable $loadEx) {
    $dataError = $loadEx->getMessage();
}

$navItems = [
    'overview' => 'Overview',
    'users' => 'Verified Users',
    'replies' => 'Auto-Replies',
    'broadcast' => 'Broadcast',
    'admins' => 'Panel Admins',
    'settings' => 'Bot Settings',
    'audit' => 'Audit Logs',
];
$currentPageLabel = $navItems[$tab] ?? 'Overview';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($currentPageLabel) ?> — <?= e($panelTitle) ?></title>
  <link rel="stylesheet" href="<?= e(asset_url('assets/style.css')) ?>">
</head>
<body>
  <div class="app-layout">
    <aside class="sidebar" id="timo-sidebar">
      <div>
        <div class="brand-row" style="margin-bottom: 6px;">
          <div class="brand-badge">T</div>
          <div>
            <div class="brand-title" style="font-size: 15px;"><?= e($panelTitle) ?></div>
            <div class="brand-sub mono"><?= e(detect_base_path() !== '' ? detect_base_path() : '/') ?></div>
          </div>
        </div>
        <nav class="nav-list" aria-label="Primary Navigation">
          <?php foreach ($navItems as $slug => $label): ?>
            <a class="nav-link <?= $tab === $slug ? 'active' : '' ?>" href="<?= e(app_url('index.php?tab=' . $slug)) ?>">
              <span><?= e($label) ?></span>
            </a>
          <?php endforeach; ?>
        </nav>
      </div>

      <div class="sidebar-footer">
        <div class="admin-chip">
          <strong><?= e((string)($currentAdmin['display_name'] ?? $currentAdmin['username'])) ?></strong>
          <span class="mono">@<?= e((string)$currentAdmin['username']) ?> · <?= e((string)$currentAdmin['role']) ?></span>
        </div>
        <form method="post" action="<?= e(app_url('logout.php')) ?>">
          <?= csrf_field() ?>
          <button class="btn btn-sm btn-block" type="submit">Sign Out</button>
        </form>
      </div>
    </aside>

    <div class="main-wrap">
      <header class="topbar">
        <div class="topbar-left">
          <button class="menu-toggle" id="timo-menu-toggle" type="button" aria-label="Toggle Menu">Menu</button>
          <h1 class="page-title"><?= e($currentPageLabel) ?></h1>
        </div>
        <div class="mono" style="font-size: 12px; color: var(--text-muted);">
          Supabase + MySQL · PHP <?= e(PHP_VERSION) ?>
        </div>
      </header>

      <main class="content">
        <?php if ($flash !== null): ?>
          <div class="alert alert-<?= e($flash['type'] === 'error' ? 'error' : ($flash['type'] === 'success' ? 'success' : 'info')) ?>">
            <?= e($flash['message']) ?>
          </div>
        <?php endif; ?>

        <?php if ($dataError !== null): ?>
          <div class="alert alert-error">
            Unable to load data: <?= e($dataError) ?>
          </div>
        <?php endif; ?>

        <?php
        $viewFile = __DIR__ . '/views/' . $tab . '.php';
        if (is_file($viewFile)) {
            require $viewFile;
        }
        ?>
      </main>
    </div>
  </div>
  <script src="<?= e(asset_url('assets/app.js')) ?>"></script>
</body>
</html>
