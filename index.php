<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mysql.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/supabase.php';
require_once __DIR__ . '/includes/telegram.php';
require_once __DIR__ . '/includes/xlsx.php';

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

$currentAdmin = require_authenticated_admin($mysql);
$supabase = TimoSupabase::fromConfig($config);
$telegram = TimoTelegram::fromConfig($config);
$timezone = (string)($config['timezone'] ?? 'Asia/Tehran');
$rawPanelTitle = trim((string)($config['panel_title'] ?? ''));
$panelTitle = ($rawPanelTitle === '' || $rawPanelTitle === 'Timo Bot Admin')
    ? __('app.default_title')
    : $rawPanelTitle;

$allowedTabs = ['overview', 'users', 'replies', 'broadcast', 'signal_members', 'signal_send', 'admins', 'settings', 'audit'];
$tab = (string)($_GET['tab'] ?? 'overview');
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'overview';
}

function is_signal_table_missing(Throwable $ex): bool
{
    $msg = strtolower($ex->getMessage());
    return str_contains($msg, 'signal_members')
        && (str_contains($msg, 'does not exist')
            || str_contains($msg, 'pgrst205')
            || str_contains($msg, '42p01')
            || str_contains($msg, 'could not find')
            || str_contains($msg, 'http 404'));
}

/**
 * Parse bulk lines formatted as `phone`, `telegram_id`, or `name | phone | telegram_id`.
 *
 * @return array<int, array{full_name: ?string, phone_number: ?string, telegram_id: ?int}>
 */
function parse_signal_bulk_lines(string $raw): array
{
    $lines = preg_split('/\R/u', $raw) ?: [];
    $items = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $parts = preg_split('/[|,;\t]+/', $trimmed) ?: [$trimmed];
        $fullName = null;
        $phone = null;
        $tgId = null;

        foreach ($parts as $part) {
            $token = trim($part);
            if ($token === '') {
                continue;
            }
            $ascii = TimoSupabase::normalizeDigits($token);
            $looksLikePhone = str_starts_with($ascii, '+')
                || str_starts_with($ascii, '00')
                || str_starts_with($ascii, '09')
                || (str_starts_with($ascii, '0') && strlen(preg_replace('/\D+/', '', $ascii) ?? '') >= 9)
                || preg_match('/^[\d\s().+-]{10,20}$/', $ascii) && str_contains($ascii, '+')
                || preg_match('/^[\d\s()-]{10,18}$/', $ascii) && preg_match('/[\s()-]/', $ascii);

            if ($looksLikePhone && $phone === null) {
                $normPhone = TimoSupabase::normalizePhone($ascii);
                if ($normPhone !== null) {
                    $phone = $normPhone;
                    continue;
                }
            }

            if ($tgId === null && preg_match('/^\d{4,20}$/', $ascii)) {
                // Distinguish 10-digit Iranian mobile starting with 9 or 11-digit 09... vs Telegram numeric ID
                if (preg_match('/^(0?9\d{9}|989\d{9})$/', $ascii) && $phone === null) {
                    $phone = TimoSupabase::normalizePhone($ascii);
                } else {
                    $tgId = (int)$ascii;
                }
                continue;
            }

            if ($phone === null) {
                $maybePhone = TimoSupabase::normalizePhone($ascii);
                if ($maybePhone !== null && preg_match('/^[\d\s+().-]+$/', $ascii)) {
                    $phone = $maybePhone;
                    continue;
                }
            }

            if ($fullName === null) {
                $fullName = $token;
            } else {
                $fullName .= ' ' . $token;
            }
        }

        if ($phone !== null || $tgId !== null) {
            $items[] = [
                'full_name' => $fullName,
                'phone_number' => $phone,
                'telegram_id' => $tgId,
            ];
        }
    }
    return $items;
}

/**
 * Parse comma/whitespace-separated numeric Telegram IDs into deduplicated strings.
 * @return array<int, string>
 */
function parse_bot_admin_ids(string $raw): array
{
    $parts = preg_split('/[\s,;]+/', trim($raw)) ?: [];
    $seen = [];
    $out = [];
    foreach ($parts as $p) {
        $clean = trim($p);
        if ($clean !== '' && preg_match('/^\d{4,20}$/', $clean) && !isset($seen[$clean])) {
            $seen[$clean] = true;
            $out[] = $clean;
        }
    }
    return $out;
}

/**
 * Load bot admin directory entries merged with config['admin_telegram_ids'].
 * @param array<string, mixed> $config
 * @return array<int, array{telegram_id: string, label: string, note: string, added_at: string}>
 */
function load_bot_admins_list(array $config, TimoMysql $mysql): array
{
    $rawJson = $mysql->getSetting('bot_admin_directory', '');
    $directory = [];
    if ($rawJson !== null && $rawJson !== '') {
        $decoded = json_decode($rawJson, true);
        if (is_array($decoded)) {
            $directory = $decoded;
        }
    }

    $ids = parse_bot_admin_ids((string)($config['admin_telegram_ids'] ?? ''));
    $result = [];
    foreach ($ids as $id) {
        $meta = is_array($directory[$id] ?? null) ? $directory[$id] : [];
        $result[] = [
            'telegram_id' => $id,
            'label' => trim((string)($meta['label'] ?? '')),
            'note' => trim((string)($meta['note'] ?? '')),
            'added_at' => trim((string)($meta['added_at'] ?? '')),
        ];
    }
    return $result;
}

/**
 * Persist bot admins list to both config.php (`admin_telegram_ids`) and MySQL `timo_settings`.
 * @param array<string, mixed> $config
 * @param array<int, array{telegram_id: string, label: string, note: string, added_at: string}> $entries
 */
function save_bot_admins_list(array &$config, TimoMysql $mysql, array $entries): void
{
    $ids = [];
    $directory = [];
    foreach ($entries as $entry) {
        $id = trim((string)($entry['telegram_id'] ?? ''));
        if ($id === '' || !preg_match('/^\d{4,20}$/', $id) || isset($directory[$id])) {
            continue;
        }
        $ids[] = $id;
        $directory[$id] = [
            'label' => mb_substr(trim((string)($entry['label'] ?? '')), 0, 80, 'UTF-8'),
            'note' => mb_substr(trim((string)($entry['note'] ?? '')), 0, 160, 'UTF-8'),
            'added_at' => trim((string)($entry['added_at'] ?? '')) ?: gmdate('c'),
        ];
    }

    $updated = $config;
    $updated['admin_telegram_ids'] = implode(',', $ids);
    save_config_file($updated);
    $config = $updated;

    $encoded = json_encode($directory, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $mysql->setSetting('bot_admin_directory', $encoded !== false ? $encoded : '{}');
}

$broadcastReport = null;
$signalReport = null;

// Handle all authenticated POST mutations with CSRF verification.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf'] ?? null)) {
        flash_set('error', __('msg.csrf_mismatch'));
        redirect_to('index.php?tab=' . rawurlencode($tab));
    }

    $action = (string)($_POST['action'] ?? '');
    $ip = client_ip();
    $adminId = (int)$currentAdmin['id'];
    $adminUser = (string)$currentAdmin['username'];
    $isSuperadmin = (($currentAdmin['role'] ?? '') === 'superadmin');

    if (!in_array($action, ['export_xlsx', 'export_csv', 'export_signal_xlsx', 'export_signal_csv'], true)) {
        unset($_SESSION['_timo_overview_cache']);
    }

    try {
        switch ($action) {
            case 'export_xlsx':
                $exportQuery = trim((string)($_POST['q'] ?? ''));
                $headers = [
                    __('xlsx.col_row'),
                    __('xlsx.col_tg_id'),
                    __('xlsx.col_username'),
                    __('xlsx.col_first_name'),
                    __('xlsx.col_last_name'),
                    __('xlsx.col_phone'),
                    __('xlsx.col_verified_at'),
                    __('xlsx.col_created_at'),
                ];
                $exportRows = [];
                $offset = 0;
                $batchSize = 500;
                $rowNum = 1;
                while ($offset < 50000) {
                    $batch = $supabase->fetchUsersBatch($offset, $batchSize, $exportQuery);
                    if (empty($batch)) {
                        break;
                    }
                    foreach ($batch as $row) {
                        $uname = trim((string)($row['username'] ?? ''));
                        $exportRows[] = [
                            $rowNum++,
                            (string)($row['telegram_id'] ?? ''),
                            $uname !== '' ? '@' . $uname : '',
                            (string)($row['first_name'] ?? ''),
                            (string)($row['last_name'] ?? ''),
                            (string)($row['phone_number'] ?? ''),
                            format_timestamp((string)($row['verified_at'] ?? ''), $timezone),
                            format_timestamp((string)($row['created_at'] ?? ''), $timezone),
                        ];
                    }
                    if (count($batch) < $batchSize) {
                        break;
                    }
                    $offset += $batchSize;
                }
                $mysql->logAudit(
                    $adminId,
                    $adminUser,
                    'export_users_xlsx',
                    'public.users',
                    ['count' => count($exportRows), 'filtered' => $exportQuery !== ''],
                    $ip
                );
                TimoXlsxWriter::outputDownload(
                    'timo-users-' . gmdate('Ymd-His') . '.xlsx',
                    __('xlsx.sheet_name'),
                    $headers,
                    $exportRows,
                    is_rtl(),
                    [8, 18, 22, 20, 20, 20, 22, 22]
                );
                exit;

            case 'export_csv':
                $exportQuery = trim((string)($_POST['q'] ?? ''));
                $mysql->logAudit(
                    $adminId,
                    $adminUser,
                    'export_users_csv',
                    'public.users',
                    ['filtered' => $exportQuery !== ''],
                    $ip
                );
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
                        $batch = $supabase->fetchUsersBatch($offset, $batchSize, $exportQuery);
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
                    throw new InvalidArgumentException(__('msg.invalid_tg_id'));
                }
                $supabase->deleteUser((int)$tgId);
                $mysql->logAudit($adminId, $adminUser, 'delete_user', (string)$tgId, [], $ip);
                flash_set('success', __('msg.user_deleted', ['id' => (string)$tgId]));
                redirect_to('index.php?tab=users');

            case 'send_test_video':
                $tgId = filter_var($_POST['telegram_id'] ?? null, FILTER_VALIDATE_INT);
                if ($tgId === false || $tgId <= 0) {
                    throw new InvalidArgumentException(__('msg.invalid_tg_id'));
                }
                $videoChannel = (string)($config['video_channel'] ?? '@timovid');
                $videoMessageId = (int)($config['video_message_id'] ?? 2);
                $telegram->copyMessage((int)$tgId, $videoChannel, $videoMessageId);
                $mysql->logAudit($adminId, $adminUser, 'send_video_dm', (string)$tgId, ['source' => $videoChannel . '#' . $videoMessageId], $ip);
                flash_set('success', __('msg.video_sent', ['id' => (string)$tgId]));
                redirect_to('index.php?tab=users');

            case 'save_reply':
                $keyword = trim((string)($_POST['keyword'] ?? ''));
                $matchType = (string)($_POST['match_type'] ?? 'exact');
                $replyType = (string)($_POST['reply_type'] ?? 'text');
                $replyText = trim((string)($_POST['reply_text'] ?? ''));
                $channelPostUrl = trim((string)($_POST['channel_post_url'] ?? ''));

                if ($keyword === '') {
                    throw new InvalidArgumentException(__('msg.keyword_required'));
                }
                if ($replyType === 'channel_post') {
                    $parsed = TimoTelegram::parseChannelPostLink($channelPostUrl);
                    if ($parsed === null) {
                        throw new InvalidArgumentException(__('msg.invalid_post_link'));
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
                        throw new InvalidArgumentException(__('msg.reply_text_required'));
                    }
                    $supabase->upsertAutoReply($keyword, $matchType, 'text', $replyText);
                }
                $mysql->logAudit($adminId, $adminUser, 'save_auto_reply', $keyword, ['reply_type' => $replyType, 'match_type' => $matchType], $ip);
                flash_set('success', __('msg.reply_saved'));
                redirect_to('index.php?tab=replies');

            case 'toggle_reply':
                $ruleId = filter_var($_POST['rule_id'] ?? null, FILTER_VALIDATE_INT);
                $nextActive = ((string)($_POST['next_active'] ?? '0')) === '1';
                if ($ruleId === false || $ruleId <= 0) {
                    throw new InvalidArgumentException(__('msg.invalid_rule_id'));
                }
                $supabase->setAutoReplyActive((int)$ruleId, $nextActive);
                $mysql->logAudit($adminId, $adminUser, 'toggle_auto_reply', (string)$ruleId, ['is_active' => $nextActive], $ip);
                flash_set('success', __('msg.reply_toggled'));
                redirect_to('index.php?tab=replies');

            case 'delete_reply':
                $ruleId = filter_var($_POST['rule_id'] ?? null, FILTER_VALIDATE_INT);
                if ($ruleId === false || $ruleId <= 0) {
                    throw new InvalidArgumentException(__('msg.invalid_rule_id'));
                }
                $supabase->deleteAutoReply((int)$ruleId);
                $mysql->logAudit($adminId, $adminUser, 'delete_auto_reply', (string)$ruleId, [], $ip);
                flash_set('success', __('msg.reply_deleted'));
                redirect_to('index.php?tab=replies');

            case 'broadcast_send':
                if (empty($_POST['confirm_send'])) {
                    throw new InvalidArgumentException(__('msg.confirm_send_required'));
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
                        throw new InvalidArgumentException(__('msg.invalid_post_link'));
                    }
                } elseif ($messageText === '') {
                    throw new InvalidArgumentException(__('msg.message_empty'));
                }

                $recipients = [];
                if (str_starts_with($mode, 'single')) {
                    if (!preg_match('/^\d{3,20}$/', $targetIdRaw)) {
                        throw new InvalidArgumentException(__('msg.invalid_test_tg_id'));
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

            case 'export_signal_xlsx':
                $headers = [
                    __('xlsx.col_row'),
                    __('signal_members.col_name'),
                    __('signal_members.col_phone'),
                    __('signal_members.col_tg_id'),
                    __('signal_members.col_status'),
                    __('signal_members.col_created'),
                ];
                $exportRows = [];
                $offset = 0;
                $batchSize = 500;
                $rowNum = 1;
                while ($offset < 50000) {
                    $batch = $supabase->fetchAllSignalMembers(false, $offset, $batchSize);
                    if (empty($batch)) {
                        break;
                    }
                    foreach ($batch as $row) {
                        $exportRows[] = [
                            $rowNum++,
                            (string)($row['full_name'] ?? ''),
                            (string)($row['phone_number'] ?? ''),
                            !empty($row['telegram_id']) ? (string)$row['telegram_id'] : '',
                            !empty($row['is_active']) ? __('common.active') : __('common.paused'),
                            format_timestamp((string)($row['created_at'] ?? ''), $timezone),
                        ];
                    }
                    if (count($batch) < $batchSize) {
                        break;
                    }
                    $offset += $batchSize;
                }
                $mysql->logAudit($adminId, $adminUser, 'export_signal_xlsx', 'public.signal_members', ['count' => count($exportRows)], $ip);
                TimoXlsxWriter::outputDownload(
                    'timo-signal-members-' . gmdate('Ymd-His') . '.xlsx',
                    __('signal_members.xlsx_sheet'),
                    $headers,
                    $exportRows,
                    is_rtl(),
                    [8, 24, 20, 18, 14, 22]
                );
                exit;

            case 'export_signal_csv':
                $mysql->logAudit($adminId, $adminUser, 'export_signal_csv', 'public.signal_members', [], $ip);
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="timo-signal-members-' . gmdate('Ymd-His') . '.csv"');
                $out = fopen('php://output', 'wb');
                if ($out !== false) {
                    fwrite($out, "\xEF\xBB\xBF");
                    fputcsv($out, ['id', 'full_name', 'phone_number', 'telegram_id', 'is_active', 'created_at']);
                    $offset = 0;
                    $batchSize = 500;
                    while ($offset < 50000) {
                        $batch = $supabase->fetchAllSignalMembers(false, $offset, $batchSize);
                        if (empty($batch)) {
                            break;
                        }
                        foreach ($batch as $row) {
                            fputcsv($out, [
                                csv_safe_cell($row['id'] ?? ''),
                                csv_safe_cell($row['full_name'] ?? ''),
                                csv_safe_cell($row['phone_number'] ?? ''),
                                csv_safe_cell($row['telegram_id'] ?? ''),
                                !empty($row['is_active']) ? 'true' : 'false',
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

            case 'add_signal_member':
                $fullName = trim((string)($_POST['full_name'] ?? ''));
                $phoneRaw = trim((string)($_POST['phone_number'] ?? ''));
                $tgIdRaw = TimoSupabase::normalizeDigits(trim((string)($_POST['telegram_id'] ?? '')));

                $normalizedPhone = null;
                if ($phoneRaw !== '') {
                    $normalizedPhone = TimoSupabase::normalizePhone($phoneRaw);
                    if ($normalizedPhone === null) {
                        throw new InvalidArgumentException(__('msg.signal_invalid_phone'));
                    }
                }

                $tgId = null;
                if ($tgIdRaw !== '') {
                    if (!preg_match('/^\d{4,20}$/', $tgIdRaw)) {
                        throw new InvalidArgumentException(__('msg.invalid_tg_id'));
                    }
                    $tgId = (int)$tgIdRaw;
                }

                if ($normalizedPhone === null && $tgId === null) {
                    throw new InvalidArgumentException(__('msg.signal_identifier_required'));
                }

                $supabase->createSignalMember($fullName !== '' ? $fullName : null, $normalizedPhone, $tgId, true);
                $mysql->logAudit($adminId, $adminUser, 'add_signal_member', $normalizedPhone ?? (string)$tgId, ['full_name' => $fullName], $ip);
                flash_set('success', __('msg.signal_member_added'));
                redirect_to('index.php?tab=signal_members');

            case 'import_signal_members':
                $bulkRaw = trim((string)($_POST['bulk_lines'] ?? ''));
                if ($bulkRaw === '') {
                    throw new InvalidArgumentException(__('msg.signal_import_empty'));
                }
                $parsedItems = parse_signal_bulk_lines($bulkRaw);
                if (empty($parsedItems)) {
                    throw new InvalidArgumentException(__('msg.signal_import_empty'));
                }
                $summary = $supabase->bulkCreateSignalMembers($parsedItems);
                $mysql->logAudit($adminId, $adminUser, 'import_signal_members', 'public.signal_members', $summary, $ip);
                flash_set('success', __('msg.signal_import_done', [
                    'inserted' => (string)$summary['inserted'],
                    'skipped' => (string)$summary['skipped'],
                ]));
                redirect_to('index.php?tab=signal_members');

            case 'update_signal_member':
                $memberId = filter_var($_POST['member_id'] ?? null, FILTER_VALIDATE_INT);
                if ($memberId === false || (int)$memberId <= 0) {
                    throw new InvalidArgumentException(__('msg.invalid_rule_id'));
                }
                $fullName = trim((string)($_POST['full_name'] ?? ''));
                $phoneRaw = trim((string)($_POST['phone_number'] ?? ''));
                $tgIdRaw = TimoSupabase::normalizeDigits(trim((string)($_POST['telegram_id'] ?? '')));
                $isActive = ((string)($_POST['is_active'] ?? '1')) === '1';

                $normalizedPhone = null;
                if ($phoneRaw !== '') {
                    $normalizedPhone = TimoSupabase::normalizePhone($phoneRaw);
                    if ($normalizedPhone === null) {
                        throw new InvalidArgumentException(__('msg.signal_invalid_phone'));
                    }
                }

                $tgId = null;
                if ($tgIdRaw !== '') {
                    if (!preg_match('/^\d{4,20}$/', $tgIdRaw)) {
                        throw new InvalidArgumentException(__('msg.invalid_tg_id'));
                    }
                    $tgId = (int)$tgIdRaw;
                }

                if ($normalizedPhone === null && $tgId === null) {
                    throw new InvalidArgumentException(__('msg.signal_identifier_required'));
                }

                $supabase->updateSignalMember((int)$memberId, $fullName !== '' ? $fullName : null, $normalizedPhone, $tgId, $isActive);
                $mysql->logAudit($adminId, $adminUser, 'update_signal_member', (string)$memberId, ['is_active' => $isActive], $ip);
                flash_set('success', __('msg.signal_member_updated'));
                redirect_to('index.php?tab=signal_members');

            case 'toggle_signal_member':
                $memberId = filter_var($_POST['member_id'] ?? null, FILTER_VALIDATE_INT);
                $nextActive = ((string)($_POST['next_active'] ?? '0')) === '1';
                if ($memberId === false || (int)$memberId <= 0) {
                    throw new InvalidArgumentException(__('msg.invalid_rule_id'));
                }
                $supabase->setSignalMemberActive((int)$memberId, $nextActive);
                $mysql->logAudit($adminId, $adminUser, 'toggle_signal_member', (string)$memberId, ['is_active' => $nextActive], $ip);
                flash_set('success', __('msg.signal_member_toggled'));
                redirect_to('index.php?tab=signal_members');

            case 'delete_signal_member':
                $memberId = filter_var($_POST['member_id'] ?? null, FILTER_VALIDATE_INT);
                if ($memberId === false || (int)$memberId <= 0) {
                    throw new InvalidArgumentException(__('msg.invalid_rule_id'));
                }
                $supabase->deleteSignalMember((int)$memberId);
                $mysql->logAudit($adminId, $adminUser, 'delete_signal_member', (string)$memberId, [], $ip);
                flash_set('success', __('msg.signal_member_deleted'));
                redirect_to('index.php?tab=signal_members');

            case 'sync_signal_member_ids':
                @set_time_limit(120);
                $syncRes = $supabase->resolveMissingSignalTelegramIds();
                $mysql->logAudit($adminId, $adminUser, 'sync_signal_member_ids', 'public.signal_members', $syncRes, $ip);
                flash_set('success', __('msg.signal_sync_done', [
                    'checked' => (string)$syncRes['checked'],
                    'resolved' => (string)$syncRes['resolved'],
                ]));
                redirect_to('index.php?tab=signal_members');

            case 'send_signal':
                if (empty($_POST['confirm_send'])) {
                    throw new InvalidArgumentException(__('msg.confirm_send_required'));
                }
                $mode = (string)($_POST['mode'] ?? 'text');
                if (!in_array($mode, ['text', 'photo', 'copy'], true)) {
                    $mode = 'text';
                }
                $target = (string)($_POST['target'] ?? 'all_active');
                $testTgIdRaw = TimoSupabase::normalizeDigits(trim((string)($_POST['test_telegram_id'] ?? '')));
                $photoUrlRaw = trim((string)($_POST['photo_url'] ?? ''));
                $postLink = trim((string)($_POST['post_link'] ?? ''));
                $messageText = trim((string)($_POST['message_text'] ?? ''));

                $parsedPost = null;
                $safePhotoUrl = null;
                if ($mode === 'copy') {
                    $parsedPost = TimoTelegram::parseChannelPostLink($postLink);
                    if ($parsedPost === null) {
                        throw new InvalidArgumentException(__('msg.invalid_post_link'));
                    }
                } elseif ($mode === 'photo') {
                    $safePhotoUrl = safe_external_url($photoUrlRaw);
                    if ($safePhotoUrl === null) {
                        throw new InvalidArgumentException(__('msg.signal_photo_url_invalid'));
                    }
                } else {
                    if ($messageText === '') {
                        throw new InvalidArgumentException(__('msg.message_empty'));
                    }
                }

                $recipients = [];
                $activeCount = 0;
                $unresolvedCount = 0;

                if ($target === 'test') {
                    if (!preg_match('/^\d{4,20}$/', $testTgIdRaw)) {
                        throw new InvalidArgumentException(__('msg.invalid_test_tg_id'));
                    }
                    $recipients[] = (int)$testTgIdRaw;
                    $activeCount = 1;
                } else {
                    @set_time_limit(180);
                    $offset = 0;
                    $activeMembers = [];
                    while ($offset < 20000) {
                        $batch = $supabase->fetchAllSignalMembers(true, $offset, 500);
                        if (empty($batch)) {
                            break;
                        }
                        foreach ($batch as $m) {
                            $activeMembers[] = $m;
                        }
                        if (count($batch) < 500) {
                            break;
                        }
                        $offset += 500;
                    }
                    $activeCount = count($activeMembers);

                    $phonesToResolve = [];
                    foreach ($activeMembers as $m) {
                        if (empty($m['telegram_id']) && !empty($m['phone_number'])) {
                            $phonesToResolve[] = (string)$m['phone_number'];
                        }
                    }
                    $resolvedMap = !empty($phonesToResolve)
                        ? $supabase->resolveTelegramIdsForPhones($phonesToResolve)
                        : [];

                    $seenRecipients = [];
                    foreach ($activeMembers as $m) {
                        $tgId = !empty($m['telegram_id']) ? (int)$m['telegram_id'] : 0;
                        if ($tgId <= 0 && !empty($m['phone_number'])) {
                            $norm = TimoSupabase::normalizePhone((string)$m['phone_number']);
                            if ($norm !== null && isset($resolvedMap[$norm])) {
                                $tgId = (int)$resolvedMap[$norm];
                            }
                        }
                        if ($tgId > 0) {
                            if (!isset($seenRecipients[$tgId])) {
                                $seenRecipients[$tgId] = true;
                                $recipients[] = $tgId;
                            }
                        } else {
                            $unresolvedCount++;
                        }
                    }

                    if (empty($recipients)) {
                        throw new RuntimeException(__('msg.signal_no_active_members'));
                    }
                }

                $sent = 0;
                $failed = 0;
                $sampleError = null;
                foreach ($recipients as $chatId) {
                    try {
                        if ($mode === 'copy' && $parsedPost !== null) {
                            $telegram->copyMessage(
                                $chatId,
                                $parsedPost['source_chat'],
                                $parsedPost['source_message_id'],
                                $messageText !== '' ? $messageText : null
                            );
                        } elseif ($mode === 'photo' && $safePhotoUrl !== null) {
                            try {
                                $telegram->sendPhoto($chatId, $safePhotoUrl, $messageText !== '' ? $messageText : null, 'HTML');
                            } catch (Throwable $htmlEx) {
                                if (str_contains(strtolower($htmlEx->getMessage()), 'parse entities')) {
                                    $telegram->sendPhoto($chatId, $safePhotoUrl, $messageText !== '' ? $messageText : null, null);
                                } else {
                                    throw $htmlEx;
                                }
                            }
                        } else {
                            try {
                                $telegram->sendMessage($chatId, $messageText, 'HTML');
                            } catch (Throwable $htmlEx) {
                                if (str_contains(strtolower($htmlEx->getMessage()), 'parse entities')) {
                                    $telegram->sendMessage($chatId, $messageText, null);
                                } else {
                                    throw $htmlEx;
                                }
                            }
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

                $signalReport = [
                    'active' => $activeCount,
                    'targeted' => count($recipients),
                    'sent' => $sent,
                    'failed' => $failed,
                    'unresolved' => $unresolvedCount,
                    'sample_error' => $sampleError,
                ];
                $mysql->logAudit(
                    $adminId,
                    $adminUser,
                    'send_signal',
                    $target . ':' . $mode,
                    [
                        'active' => $activeCount,
                        'targeted' => count($recipients),
                        'sent' => $sent,
                        'failed' => $failed,
                        'unresolved' => $unresolvedCount,
                    ],
                    $ip
                );
                break;

            case 'change_password':
                $curPw = (string)($_POST['current_password'] ?? '');
                $newPw = (string)($_POST['new_password'] ?? '');
                $confirmPw = (string)($_POST['confirm_password'] ?? '');

                $fullAdmin = $mysql->findAdminByUsername($adminUser);
                if ($fullAdmin === null || !password_verify($curPw, (string)$fullAdmin['password_hash'])) {
                    throw new InvalidArgumentException(__('msg.current_pw_wrong'));
                }
                if (strlen($newPw) < 10) {
                    throw new InvalidArgumentException(__('msg.pw_min_length'));
                }
                if ($newPw !== $confirmPw) {
                    throw new InvalidArgumentException(__('msg.pw_mismatch'));
                }
                $mysql->updateAdminPassword($adminId, $newPw);
                $mysql->logAudit($adminId, $adminUser, 'change_password', $adminUser, [], $ip);
                flash_set('success', __('msg.pw_updated'));
                redirect_to('index.php?tab=admins');

            case 'add_bot_admin':
                if (!$isSuperadmin) {
                    throw new RuntimeException(__('msg.superadmin_only_bot_admins'));
                }
                $botTgId = trim((string)($_POST['telegram_id'] ?? ''));
                if (!preg_match('/^\d{4,20}$/', $botTgId)) {
                    throw new InvalidArgumentException(__('msg.invalid_tg_id'));
                }
                $botLabel = trim((string)($_POST['label'] ?? ''));
                $botNote = trim((string)($_POST['note'] ?? ''));

                $botEntries = load_bot_admins_list($config, $mysql);
                foreach ($botEntries as $existingEntry) {
                    if ($existingEntry['telegram_id'] === $botTgId) {
                        throw new InvalidArgumentException(__('msg.bot_admin_exists'));
                    }
                }
                $botEntries[] = [
                    'telegram_id' => $botTgId,
                    'label' => $botLabel,
                    'note' => $botNote,
                    'added_at' => gmdate('c'),
                ];
                save_bot_admins_list($config, $mysql, $botEntries);
                $mysql->logAudit($adminId, $adminUser, 'add_bot_admin', $botTgId, ['label' => $botLabel], $ip);
                flash_set('success', __('msg.bot_admin_added', ['id' => $botTgId]));
                redirect_to('index.php?tab=admins');

            case 'update_bot_admin':
                if (!$isSuperadmin) {
                    throw new RuntimeException(__('msg.superadmin_only_bot_admins'));
                }
                $origTgId = trim((string)($_POST['original_telegram_id'] ?? ''));
                $nextTgId = trim((string)($_POST['telegram_id'] ?? ''));
                if (!preg_match('/^\d{4,20}$/', $origTgId) || !preg_match('/^\d{4,20}$/', $nextTgId)) {
                    throw new InvalidArgumentException(__('msg.invalid_tg_id'));
                }
                $botLabel = trim((string)($_POST['label'] ?? ''));
                $botNote = trim((string)($_POST['note'] ?? ''));

                $botEntries = load_bot_admins_list($config, $mysql);
                if ($nextTgId !== $origTgId) {
                    foreach ($botEntries as $existingEntry) {
                        if ($existingEntry['telegram_id'] === $nextTgId) {
                            throw new InvalidArgumentException(__('msg.bot_admin_exists'));
                        }
                    }
                }
                $updatedFlag = false;
                foreach ($botEntries as &$entry) {
                    if ($entry['telegram_id'] === $origTgId) {
                        $entry['telegram_id'] = $nextTgId;
                        $entry['label'] = $botLabel;
                        $entry['note'] = $botNote;
                        $updatedFlag = true;
                        break;
                    }
                }
                unset($entry);
                if (!$updatedFlag) {
                    throw new InvalidArgumentException(__('msg.invalid_tg_id'));
                }
                save_bot_admins_list($config, $mysql, $botEntries);
                $mysql->logAudit($adminId, $adminUser, 'update_bot_admin', $nextTgId, ['from' => $origTgId, 'label' => $botLabel], $ip);
                flash_set('success', __('msg.bot_admin_updated', ['id' => $nextTgId]));
                redirect_to('index.php?tab=admins');

            case 'remove_bot_admin':
                if (!$isSuperadmin) {
                    throw new RuntimeException(__('msg.superadmin_only_bot_admins'));
                }
                $botTgId = trim((string)($_POST['telegram_id'] ?? ''));
                if (!preg_match('/^\d{4,20}$/', $botTgId)) {
                    throw new InvalidArgumentException(__('msg.invalid_tg_id'));
                }
                $botEntries = load_bot_admins_list($config, $mysql);
                $filtered = array_values(array_filter(
                    $botEntries,
                    static fn (array $entry): bool => $entry['telegram_id'] !== $botTgId
                ));
                save_bot_admins_list($config, $mysql, $filtered);
                $mysql->logAudit($adminId, $adminUser, 'remove_bot_admin', $botTgId, [], $ip);
                flash_set('success', __('msg.bot_admin_removed', ['id' => $botTgId]));
                redirect_to('index.php?tab=admins');

            case 'create_admin':
                if (!$isSuperadmin) {
                    throw new RuntimeException(__('msg.superadmin_only_add'));
                }
                $newUsername = trim((string)($_POST['username'] ?? ''));
                $newDisplay = trim((string)($_POST['display_name'] ?? ''));
                $newRole = ((string)($_POST['role'] ?? 'admin')) === 'superadmin' ? 'superadmin' : 'admin';
                $newPassword = (string)($_POST['password'] ?? '');
                $newTgId = trim((string)($_POST['telegram_id'] ?? ''));
                $syncToBot = ((string)($_POST['sync_to_bot'] ?? '')) === '1';

                if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $newUsername)) {
                    throw new InvalidArgumentException(__('msg.username_invalid'));
                }
                if ($newTgId !== '' && !preg_match('/^\d{4,20}$/', $newTgId)) {
                    throw new InvalidArgumentException(__('msg.invalid_tg_id'));
                }
                if (strlen($newPassword) < 10) {
                    throw new InvalidArgumentException(__('msg.pw_min_length'));
                }
                if ($mysql->findAdminByUsername($newUsername) !== null) {
                    throw new InvalidArgumentException(__('msg.username_exists'));
                }
                $createdId = $mysql->createAdmin($newUsername, $newDisplay, $newPassword, $newRole, $newTgId !== '' ? $newTgId : null);

                if ($syncToBot && $newTgId !== '') {
                    $botEntries = load_bot_admins_list($config, $mysql);
                    $alreadyInBot = false;
                    foreach ($botEntries as $entry) {
                        if ($entry['telegram_id'] === $newTgId) {
                            $alreadyInBot = true;
                            break;
                        }
                    }
                    if (!$alreadyInBot) {
                        $botEntries[] = [
                            'telegram_id' => $newTgId,
                            'label' => $newDisplay !== '' ? $newDisplay : $newUsername,
                            'note' => __($newRole === 'superadmin' ? 'role.superadmin' : 'role.admin'),
                            'added_at' => gmdate('c'),
                        ];
                        save_bot_admins_list($config, $mysql, $botEntries);
                    }
                }

                $mysql->logAudit(
                    $adminId,
                    $adminUser,
                    'create_admin',
                    $newUsername,
                    ['role' => $newRole, 'created_id' => $createdId, 'tg_id' => $newTgId !== '' ? $newTgId : null, 'sync_to_bot' => $syncToBot],
                    $ip
                );
                flash_set('success', __('msg.admin_created', ['username' => $newUsername]));
                redirect_to('index.php?tab=admins');

            case 'update_admin':
                if (!$isSuperadmin) {
                    throw new RuntimeException(__('msg.superadmin_only_toggle'));
                }
                $targetAdminId = filter_var($_POST['target_admin_id'] ?? null, FILTER_VALIDATE_INT);
                if ($targetAdminId === false || (int)$targetAdminId <= 0) {
                    throw new InvalidArgumentException(__('msg.invalid_target_admin'));
                }
                $targetAdmin = $mysql->findAdminById((int)$targetAdminId);
                if ($targetAdmin === null) {
                    throw new InvalidArgumentException(__('msg.invalid_target_admin'));
                }
                $editDisplay = trim((string)($_POST['display_name'] ?? ''));
                $editRole = ((string)($_POST['role'] ?? 'admin')) === 'superadmin' ? 'superadmin' : 'admin';
                $editTgId = trim((string)($_POST['telegram_id'] ?? ''));
                $editNewPw = (string)($_POST['new_password'] ?? '');

                if ($editTgId !== '' && !preg_match('/^\d{4,20}$/', $editTgId)) {
                    throw new InvalidArgumentException(__('msg.invalid_tg_id'));
                }
                if ($editNewPw !== '' && strlen($editNewPw) < 10) {
                    throw new InvalidArgumentException(__('msg.pw_min_length'));
                }
                if (
                    ($targetAdmin['role'] ?? '') === 'superadmin'
                    && !empty($targetAdmin['is_active'])
                    && $editRole !== 'superadmin'
                    && $mysql->countActiveSuperadmins() <= 1
                ) {
                    throw new InvalidArgumentException(__('msg.cannot_demote_last_superadmin'));
                }

                $finalDisplay = $editDisplay !== '' ? $editDisplay : (string)$targetAdmin['username'];
                $mysql->updateAdminDetails(
                    (int)$targetAdminId,
                    $finalDisplay,
                    $editRole,
                    $editTgId !== '' ? $editTgId : null,
                    $editNewPw !== '' ? $editNewPw : null
                );
                $mysql->logAudit(
                    $adminId,
                    $adminUser,
                    'update_admin',
                    (string)$targetAdmin['username'],
                    ['role' => $editRole, 'tg_id' => $editTgId !== '' ? $editTgId : null, 'pw_changed' => $editNewPw !== ''],
                    $ip
                );
                flash_set('success', __('msg.admin_updated', ['username' => (string)$targetAdmin['username']]));
                redirect_to('index.php?tab=admins');

            case 'toggle_admin':
                if (!$isSuperadmin) {
                    throw new RuntimeException(__('msg.superadmin_only_toggle'));
                }
                $targetAdminId = filter_var($_POST['target_admin_id'] ?? null, FILTER_VALIDATE_INT);
                $nextActive = ((string)($_POST['next_active'] ?? '0')) === '1';
                if ($targetAdminId === false || (int)$targetAdminId <= 0 || (int)$targetAdminId === $adminId) {
                    throw new InvalidArgumentException(__('msg.invalid_target_admin'));
                }
                $targetAdmin = $mysql->findAdminById((int)$targetAdminId);
                if ($targetAdmin === null) {
                    throw new InvalidArgumentException(__('msg.invalid_target_admin'));
                }
                if (
                    ($targetAdmin['role'] ?? '') === 'superadmin'
                    && !empty($targetAdmin['is_active'])
                    && !$nextActive
                    && $mysql->countActiveSuperadmins() <= 1
                ) {
                    throw new InvalidArgumentException(__('msg.cannot_demote_last_superadmin'));
                }
                $mysql->setAdminActive((int)$targetAdminId, $nextActive);
                $mysql->logAudit($adminId, $adminUser, 'toggle_admin', (string)$targetAdmin['username'], ['is_active' => $nextActive], $ip);
                flash_set('success', __('msg.admin_status_updated'));
                redirect_to('index.php?tab=admins');

            case 'delete_admin':
                if (!$isSuperadmin) {
                    throw new RuntimeException(__('msg.superadmin_only_toggle'));
                }
                $targetAdminId = filter_var($_POST['target_admin_id'] ?? null, FILTER_VALIDATE_INT);
                if ($targetAdminId === false || (int)$targetAdminId <= 0) {
                    throw new InvalidArgumentException(__('msg.invalid_target_admin'));
                }
                if ((int)$targetAdminId === $adminId) {
                    throw new InvalidArgumentException(__('msg.cannot_delete_self'));
                }
                $targetAdmin = $mysql->findAdminById((int)$targetAdminId);
                if ($targetAdmin === null) {
                    throw new InvalidArgumentException(__('msg.invalid_target_admin'));
                }
                if (
                    ($targetAdmin['role'] ?? '') === 'superadmin'
                    && !empty($targetAdmin['is_active'])
                    && $mysql->countActiveSuperadmins() <= 1
                ) {
                    throw new InvalidArgumentException(__('msg.cannot_demote_last_superadmin'));
                }
                $mysql->deleteAdmin((int)$targetAdminId);
                $mysql->logAudit($adminId, $adminUser, 'delete_admin', (string)$targetAdmin['username'], ['deleted_id' => (int)$targetAdminId], $ip);
                flash_set('success', __('msg.admin_deleted', ['username' => (string)$targetAdmin['username']]));
                redirect_to('index.php?tab=admins');

            case 'save_settings':
                if (!$isSuperadmin) {
                    throw new RuntimeException(__('msg.superadmin_only_settings'));
                }
                $updated = $config;
                $updated['panel_title'] = trim((string)($_POST['panel_title'] ?? '')) ?: __('app.default_title');
                $tz = trim((string)($_POST['timezone'] ?? 'Asia/Tehran')) ?: 'Asia/Tehran';
                try {
                    new DateTimeZone($tz);
                    $updated['timezone'] = $tz;
                } catch (Throwable) {
                    throw new InvalidArgumentException(__('msg.invalid_timezone'));
                }
                $updated['video_channel'] = trim((string)($_POST['video_channel'] ?? '@timovid')) ?: '@timovid';
                $updated['video_message_id'] = max(1, (int)($_POST['video_message_id'] ?? 2));
                $resultsLink = trim((string)($_POST['results_channel_link'] ?? ''));
                if ($resultsLink !== '' && safe_external_url($resultsLink) === null) {
                    throw new InvalidArgumentException(__('msg.invalid_results_link'));
                }
                $updated['results_channel_link'] = $resultsLink;
                $updated['admin_telegram_ids'] = trim((string)($_POST['admin_telegram_ids'] ?? ''));

                $newSupaUrl = rtrim(trim((string)($_POST['supabase_url'] ?? '')), '/');
                if (!preg_match('#^https://[a-zA-Z0-9.-]+#', $newSupaUrl)) {
                    throw new InvalidArgumentException(__('msg.invalid_supabase_url'));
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
                flash_set('success', __('msg.settings_saved'));
                redirect_to('index.php?tab=settings');
        }
    } catch (Throwable $ex) {
        flash_set('error', $ex->getMessage());
        if ($action !== 'broadcast_send' && $action !== 'send_signal') {
            redirect_to('index.php?tab=' . rawurlencode($tab));
        }
    }
}

$flash = flash_consume();
$dataError = null;
$stats = ['total_users' => 0, 'last_24h' => 0, 'last_7d' => 0, 'total_replies' => 0, 'active_replies' => 0, 'daily_7d' => []];
$recentUsers = [];
$recentAudit = [];
$botInfo = null;
$botError = null;
$botLatencyMs = null;
$webhookInfo = null;
$webhookError = null;
$supabaseOk = true;
$supabaseLatencyMs = null;
$usersPage = ['rows' => [], 'total' => 0, 'page' => 1, 'per_page' => 25];
$search = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'verified_at.desc');
$page = max(1, (int)($_GET['page'] ?? 1));
$replies = [];
$signalStats = ['total' => 0, 'active' => 0, 'with_tg_id' => 0];
$signalMembersPage = ['rows' => [], 'total' => 0, 'page' => 1, 'per_page' => 25];
$signalStatusFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($signalStatusFilter, ['all', 'active', 'paused'], true)) {
    $signalStatusFilter = 'all';
}
$signalSort = (string)($_GET['sort'] ?? 'created_at.desc');
$signalHistory = [];
$signalSetupMissing = false;
$adminsList = [];
$botAdminsList = [];
$auditLogs = [];

try {
    if ($tab === 'overview') {
        $recentAudit = $mysql->listAuditLogs(8);
        $botAdminsList = load_bot_admins_list($config, $mysql);

        $forceRefresh = ((string)($_GET['refresh'] ?? '') === '1');
        $cached = $_SESSION['_timo_overview_cache'] ?? null;
        $cacheValid = !$forceRefresh
            && is_array($cached)
            && ((string)($cached['timezone'] ?? '') === $timezone)
            && ((time() - (int)($cached['ts'] ?? 0)) < 45);

        if ($cacheValid) {
            $stats = is_array($cached['stats'] ?? null) ? $cached['stats'] : $stats;
            $recentUsers = is_array($cached['recentUsers'] ?? null) ? $cached['recentUsers'] : [];
            $supabaseLatencyMs = isset($cached['supabaseLatencyMs']) ? (int)$cached['supabaseLatencyMs'] : null;
            $botInfo = is_array($cached['botInfo'] ?? null) ? $cached['botInfo'] : null;
            $botError = isset($cached['botError']) ? (string)$cached['botError'] : null;
            $webhookInfo = is_array($cached['webhookInfo'] ?? null) ? $cached['webhookInfo'] : null;
            $webhookError = isset($cached['webhookError']) ? (string)$cached['webhookError'] : null;
            $botLatencyMs = isset($cached['botLatencyMs']) ? (int)$cached['botLatencyMs'] : null;
        } else {
            $supaStart = hrtime(true);
            $stats = $supabase->getStats($timezone);
            $recentUsers = $supabase->fetchUsersBatch(0, 8);
            $supabaseLatencyMs = (int)round((hrtime(true) - $supaStart) / 1_000_000);

            $diag = $telegram->getDiagnostics();
            $botInfo = $diag['botInfo'];
            $botError = $diag['botError'];
            $webhookInfo = $diag['webhookInfo'];
            $webhookError = $diag['webhookError'];
            $botLatencyMs = $diag['latencyMs'];

            $_SESSION['_timo_overview_cache'] = [
                'ts' => time(),
                'timezone' => $timezone,
                'stats' => $stats,
                'recentUsers' => $recentUsers,
                'supabaseLatencyMs' => $supabaseLatencyMs,
                'botInfo' => $botInfo,
                'botError' => $botError,
                'webhookInfo' => $webhookInfo,
                'webhookError' => $webhookError,
                'botLatencyMs' => $botLatencyMs,
            ];
        }
    } elseif ($tab === 'users') {
        $usersPage = $supabase->listUsers($search, $page, 25, $sort);
    } elseif ($tab === 'replies') {
        $replies = $supabase->listAutoReplies();
    } elseif ($tab === 'broadcast') {
        $stats = $supabase->getStats($timezone);
    } elseif ($tab === 'signal_members') {
        try {
            $signalStats = $supabase->getSignalMemberStats();
            $signalMembersPage = $supabase->listSignalMembers($search, $signalStatusFilter, $page, 25, $signalSort);
        } catch (Throwable $sigEx) {
            if (is_signal_table_missing($sigEx)) {
                $signalSetupMissing = true;
            } else {
                throw $sigEx;
            }
        }
    } elseif ($tab === 'signal_send') {
        $allLogs = $mysql->listAuditLogs(40);
        foreach ($allLogs as $logRow) {
            if (($logRow['action'] ?? '') === 'send_signal') {
                $signalHistory[] = $logRow;
            }
            if (count($signalHistory) >= 8) {
                break;
            }
        }
        try {
            $signalStats = $supabase->getSignalMemberStats();
        } catch (Throwable $sigEx) {
            if (is_signal_table_missing($sigEx)) {
                $signalSetupMissing = true;
            } else {
                throw $sigEx;
            }
        }
    } elseif ($tab === 'admins') {
        $adminsList = $mysql->listAdmins();
        $botAdminsList = load_bot_admins_list($config, $mysql);
    } elseif ($tab === 'audit') {
        $auditLogs = $mysql->listAuditLogs(80);
    }
} catch (Throwable $loadEx) {
    $dataError = $loadEx->getMessage();
    if ($tab === 'overview') {
        $supabaseOk = false;
    }
}

$navIcons = [
    'overview' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>',
    'users' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
    'replies' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
    'broadcast' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>',
    'signals' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4.9 19.1C1 15.2 1 8.8 4.9 4.9"/><path d="M7.8 16.2c-2.3-2.3-2.3-6.1 0-8.5"/><circle cx="12" cy="12" r="2"/><path d="M16.2 7.8c2.3 2.3 2.3 6.1 0 8.5"/><path d="M19.1 4.9C23 8.8 23 15.2 19.1 19.1"/></svg>',
    'admins' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>',
    'settings' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
    'audit' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><line x1="10" y1="9" x2="8" y2="9"/></svg>',
];

$workspaceNav = [
    'overview' => __('nav.overview'),
    'users' => __('nav.users'),
    'replies' => __('nav.replies'),
    'broadcast' => __('nav.broadcast'),
];
$signalSubNav = [
    'signal_members' => __('nav.signal_members'),
    'signal_send' => __('nav.signal_send'),
];
$isSignalTab = ($tab === 'signal_members' || $tab === 'signal_send');
$systemNav = [
    'admins' => __('nav.admins'),
    'settings' => __('nav.settings'),
    'audit' => __('nav.audit'),
];
$navItems = $workspaceNav + [
    'signal_members' => __('nav.signals') . ' / ' . __('nav.signal_members'),
    'signal_send' => __('nav.signals') . ' / ' . __('nav.signal_send'),
] + $systemNav;
$currentPageLabel = $navItems[$tab] ?? __('nav.overview');
$adminRoleKey = (($currentAdmin['role'] ?? '') === 'superadmin') ? 'role.superadmin' : 'role.admin';
$adminDisplayName = (string)($currentAdmin['display_name'] ?? $currentAdmin['username']);
$adminInitial = mb_strtoupper(mb_substr(trim($adminDisplayName !== '' ? $adminDisplayName : (string)$currentAdmin['username']), 0, 1, 'UTF-8'), 'UTF-8');
?>
<!doctype html>
<html lang="<?= e($lang) ?>" dir="<?= e(html_dir()) ?>" data-theme="<?= e(current_theme()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($currentPageLabel) ?> — <?= e($panelTitle) ?></title>
  <?= theme_head_script() ?>
  <?php if ($lang === 'fa'): ?>
    <link rel="preload" href="<?= e(app_url('font/Webfonts/fonts/woff2/YekanBakh-Regular.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?= e(app_url('font/Webfonts/fonts/woff2/YekanBakh-Bold.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <?php endif; ?>
  <link rel="stylesheet" href="<?= e(asset_url('assets/style.css')) ?>">
</head>
<body data-confirm-default="<?= e(__('common.confirm_default')) ?>">
  <div class="sidebar-backdrop" id="timo-sidebar-backdrop"></div>
  <div class="app-layout">
    <aside class="sidebar" id="timo-sidebar">
      <div>
        <div class="sidebar-brand">
          <div class="brand-row">
            <div class="brand-badge">T</div>
            <div>
              <div class="brand-title" style="font-size: 15px;"><?= e($panelTitle) ?></div>
              <div class="brand-sub mono" dir="ltr"><?= e(detect_base_path() !== '' ? detect_base_path() : '/') ?></div>
            </div>
          </div>
        </div>
        <div class="nav-section-label"><?= e(__('nav.section_workspace')) ?></div>
        <nav class="nav-list" aria-label="<?= e(__('nav.aria_label')) ?>">
          <?php foreach ($workspaceNav as $slug => $label): ?>
            <a class="nav-link <?= $tab === $slug ? 'active' : '' ?>" href="<?= e(app_url('index.php?tab=' . $slug)) ?>">
              <span class="nav-icon" aria-hidden="true"><?= $navIcons[$slug] ?? '' ?></span>
              <span><?= e($label) ?></span>
            </a>
          <?php endforeach; ?>

          <div class="nav-group <?= $isSignalTab ? 'is-open is-current' : 'is-open' ?>" data-nav-group="signals" <?= $isSignalTab ? 'data-force-open="1"' : '' ?>>
            <button
              type="button"
              class="nav-link nav-parent-btn <?= $isSignalTab ? 'active' : '' ?>"
              data-submenu-toggle="timo-signal-submenu"
              aria-expanded="true"
              aria-controls="timo-signal-submenu"
            >
              <span class="nav-icon" aria-hidden="true"><?= $navIcons['signals'] ?></span>
              <span class="nav-parent-label"><?= e(__('nav.signals')) ?></span>
              <svg class="nav-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="nav-submenu" id="timo-signal-submenu">
              <?php foreach ($signalSubNav as $subSlug => $subLabel): ?>
                <a class="nav-sublink <?= $tab === $subSlug ? 'active' : '' ?>" href="<?= e(app_url('index.php?tab=' . $subSlug)) ?>">
                  <span class="nav-subdot" aria-hidden="true"></span>
                  <span><?= e($subLabel) ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        </nav>

        <div class="nav-section-label" style="margin-top: 10px;"><?= e(__('nav.section_system')) ?></div>
        <nav class="nav-list" aria-label="<?= e(__('nav.section_system')) ?>">
          <?php foreach ($systemNav as $slug => $label): ?>
            <a class="nav-link <?= $tab === $slug ? 'active' : '' ?>" href="<?= e(app_url('index.php?tab=' . $slug)) ?>">
              <span class="nav-icon" aria-hidden="true"><?= $navIcons[$slug] ?? '' ?></span>
              <span><?= e($label) ?></span>
            </a>
          <?php endforeach; ?>
        </nav>
      </div>

      <div class="sidebar-footer">
        <div class="admin-profile-row">
          <div class="admin-avatar" aria-hidden="true"><?= e($adminInitial) ?></div>
          <div class="admin-chip">
            <strong><?= e($adminDisplayName) ?></strong>
            <span class="mono" dir="ltr">@<?= e((string)$currentAdmin['username']) ?></span>
            <span> · <?= e(__($adminRoleKey)) ?></span>
          </div>
        </div>
        <form method="post" action="<?= e(app_url('logout.php')) ?>">
          <?= csrf_field() ?>
          <button class="btn btn-sm btn-block" type="submit"><?= e(__('nav.sign_out')) ?></button>
        </form>
      </div>
    </aside>

    <div class="main-wrap">
      <header class="topbar">
        <div class="topbar-left">
          <button class="menu-toggle" id="timo-menu-toggle" type="button" aria-label="<?= e(__('header.menu')) ?>" aria-expanded="false">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            <span><?= e(__('header.menu')) ?></span>
          </button>
          <div class="topbar-breadcrumb">
            <span class="hidden-xs"><?= e($panelTitle) ?></span>
            <span class="topbar-sep">/</span>
            <h1 class="page-title"><?= e($currentPageLabel) ?></h1>
          </div>
        </div>
        <div class="topbar-actions">
          <?= render_lang_switcher() ?>
          <?= render_theme_toggle() ?>
          <div class="mono topbar-meta" dir="ltr">
            <?= e(__('header.stack_info', ['version' => PHP_VERSION])) ?>
          </div>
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
            <?= e(__('msg.unable_load', ['error' => $dataError])) ?>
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
