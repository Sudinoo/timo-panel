<?php
declare(strict_types=1);
/** @var array<string, mixed> $stats */
/** @var array<int, array<string, mixed>> $recentUsers */
/** @var array<int, array<string, mixed>> $recentAudit */
/** @var array<string, mixed>|null $botInfo */
/** @var string|null $botError */
/** @var int|null $botLatencyMs */
/** @var array<string, mixed>|null $webhookInfo */
/** @var string|null $webhookError */
/** @var bool $supabaseOk */
/** @var int|null $supabaseLatencyMs */
/** @var array<string, mixed> $config */
/** @var array<int, array{telegram_id: string, label: string, note: string, added_at: string}> $botAdminsList */
/** @var string $timezone */

$botOnline = ($botInfo !== null && $botError === null);
$botUsername = $botInfo !== null && !empty($botInfo['username']) ? (string)$botInfo['username'] : '';
$botName = $botInfo !== null && !empty($botInfo['first_name']) ? (string)$botInfo['first_name'] : __('common.unavailable');
$botId = $botInfo !== null && !empty($botInfo['id']) ? (string)$botInfo['id'] : __('common.dash');

$webhookUrl = $webhookInfo !== null ? trim((string)($webhookInfo['url'] ?? '')) : '';
$pendingUpdates = $webhookInfo !== null ? (int)($webhookInfo['pending_update_count'] ?? 0) : null;
$lastErrorMsg = $webhookInfo !== null ? trim((string)($webhookInfo['last_error_message'] ?? '')) : '';
$lastErrorDate = $webhookInfo !== null && !empty($webhookInfo['last_error_date'])
    ? format_timestamp(gmdate('c', (int)$webhookInfo['last_error_date']), $timezone)
    : '';
$isWebhook = ($webhookUrl !== '');

$resultsHref = safe_external_url((string)($config['results_channel_link'] ?? ''));
$adminTgIds = trim((string)($config['admin_telegram_ids'] ?? ''));
$mountPath = detect_base_path() !== '' ? detect_base_path() : '/';
?>

<section class="bot-status-card" aria-label="<?= e(__('overview.bot_status_title')) ?>">
  <div class="bot-status-header">
    <div class="bot-status-lead">
      <div class="bot-status-icon <?= $botOnline ? 'is-ok' : 'is-error' ?>" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <rect x="3" y="11" width="18" height="10" rx="2"/>
          <circle cx="12" cy="5" r="2"/>
          <path d="M12 7v4"/>
          <line x1="8" y1="16" x2="8" y2="16"/>
          <line x1="16" y1="16" x2="16" y2="16"/>
        </svg>
      </div>
      <div>
        <div class="bot-status-headline">
          <h2 class="card-title"><?= e(__('overview.bot_status_title')) ?></h2>
          <span class="status-inline <?= $botOnline ? 'status-inline--ok' : 'status-inline--error' ?>">
            <span class="status-dot <?= $botOnline ? 'status-dot--ok' : 'status-dot--error' ?>"></span>
            <span><?= e($botOnline ? __('overview.bot_status_online') : __('overview.bot_status_error')) ?></span>
          </span>
        </div>
        <p class="card-sub"><?= e(__('overview.bot_config_sub')) ?></p>
      </div>
    </div>

    <div class="actions-row">
      <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=overview&refresh=1')) ?>">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
        <span><?= e(__('overview.bot_refresh')) ?></span>
      </a>
      <?php if ($botUsername !== ''): ?>
        <?php $botUrl = safe_external_url('https://t.me/' . $botUsername); ?>
        <?php if ($botUrl !== null): ?>
          <a class="btn btn-primary btn-sm" href="<?= e($botUrl) ?>" target="_blank" rel="noopener noreferrer">
            <?= e(__('overview.open_bot', ['username' => $botUsername])) ?>
          </a>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($resultsHref !== null): ?>
        <a class="btn btn-sm" href="<?= e($resultsHref) ?>" target="_blank" rel="noopener noreferrer"><?= e(__('overview.results_channel')) ?></a>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($botError !== null): ?>
    <div class="alert alert-error bot-error-banner">
      <?= e(__('overview.bot_api_failed', ['error' => $botError])) ?>
    </div>
  <?php endif; ?>

  <?php if ($lastErrorMsg !== ''): ?>
    <div class="alert alert-warn bot-error-banner">
      <strong><?= e(__('overview.bot_last_error')) ?>:</strong>
      <span class="mono" dir="ltr"><?= e($lastErrorMsg) ?></span>
      <?php if ($lastErrorDate !== ''): ?>
        <span class="help-text"> · <?= e(__('overview.bot_last_error_at', ['time' => $lastErrorDate])) ?></span>
      <?php endif; ?>
    </div>
  <?php elseif ($webhookError !== null && $botError === null): ?>
    <div class="alert alert-warn bot-error-banner">
      <?= e($webhookError) ?>
    </div>
  <?php endif; ?>

  <div class="bot-diag-grid" style="margin-top: <?= ($botError !== null || $lastErrorMsg !== '' || ($webhookError !== null && $botError === null)) ? '14px' : '0' ?>;">
    <div class="bot-diag-cell">
      <div class="bot-diag-label"><?= e(__('overview.bot_identity')) ?></div>
      <div class="bot-diag-value" dir="auto"><?= e($botName) ?></div>
      <div class="bot-diag-sub mono" dir="ltr">
        <?= $botUsername !== '' ? '@' . e($botUsername) . ' · ID ' . e($botId) : e(__('common.unavailable')) ?>
      </div>
    </div>

    <div class="bot-diag-cell">
      <div class="bot-diag-label"><?= e(__('overview.bot_delivery_mode')) ?></div>
      <div class="bot-diag-value">
        <?= e($webhookInfo !== null ? ($isWebhook ? __('overview.mode_webhook') : __('overview.mode_polling')) : __('common.unavailable')) ?>
      </div>
      <div class="bot-diag-sub mono" dir="ltr">
        <?= e($isWebhook ? $webhookUrl : 'getUpdates()') ?>
      </div>
    </div>

    <div class="bot-diag-cell">
      <div class="bot-diag-label"><?= e(__('overview.bot_pending_updates')) ?></div>
      <div class="bot-diag-value mono <?= ($pendingUpdates !== null && $pendingUpdates > 0) ? 'status-inline--warn' : '' ?>" dir="ltr">
        <?= $pendingUpdates !== null ? e(number_format($pendingUpdates)) : e(__('common.dash')) ?>
      </div>
      <div class="bot-diag-sub">
        <?= e(($pendingUpdates !== null && $pendingUpdates > 0) ? __('overview.bot_pending_hint_warn') : __('overview.bot_pending_hint_ok')) ?>
      </div>
    </div>

    <div class="bot-diag-cell">
      <div class="bot-diag-label"><?= e(__('overview.bot_latency')) ?></div>
      <div class="bot-diag-value mono" dir="ltr">
        <?= $botLatencyMs !== null ? e($botLatencyMs . ' ms') : e(__('common.dash')) ?>
      </div>
      <div class="bot-diag-sub">
        <?= e(__('overview.bot_database_status')) ?>:
        <strong class="<?= $supabaseOk ? 'status-inline--ok' : 'status-inline--error' ?>">
          <?= e($supabaseOk ? __('overview.db_connected') : __('overview.db_error')) ?>
        </strong>
        <?php if ($supabaseLatencyMs !== null): ?>
          <span class="mono" dir="ltr">(<?= e((string)$supabaseLatencyMs) ?> ms)</span>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="bot-status-meta-row">
    <div class="bot-meta-group">
      <div class="bot-meta-item">
        <span class="bot-meta-label"><?= e(__('overview.video_channel_msg')) ?>:</span>
        <span class="mono" dir="ltr"><?= e((string)($config['video_channel'] ?? '@timovid')) ?> #<?= e((string)($config['video_message_id'] ?? '2')) ?></span>
      </div>
      <div class="bot-meta-item">
        <span class="bot-meta-label"><?= e(__('overview.admin_tg_ids')) ?>:</span>
        <span class="mono" dir="ltr"><?= e($adminTgIds !== '' ? $adminTgIds : __('common.not_set')) ?></span>
      </div>
      <div class="bot-meta-item">
        <span class="bot-meta-label"><?= e(__('overview.mount_path')) ?>:</span>
        <span class="mono" dir="ltr"><?= e($mountPath) ?></span>
      </div>
    </div>

    <div class="actions-row">
      <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=admins')) ?>"><?= e(__('overview.bot_admins_manage', ['count' => (string)count($botAdminsList)])) ?></a>
      <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=users')) ?>"><?= e(__('overview.quick_users')) ?></a>
      <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=replies')) ?>"><?= e(__('overview.quick_replies')) ?></a>
      <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=broadcast')) ?>"><?= e(__('overview.quick_broadcast')) ?></a>
    </div>
  </div>
</section>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-top">
      <div class="kpi-label"><?= e(__('overview.total_users')) ?></div>
      <span class="kpi-icon" aria-hidden="true">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      </span>
    </div>
    <div class="kpi-value mono"><?= e(number_format((int)($stats['total_users'] ?? 0))) ?></div>
    <div class="kpi-hint"><?= e(__('overview.total_users_hint')) ?></div>
  </div>

  <div class="kpi-card">
    <div class="kpi-top">
      <div class="kpi-label"><?= e(__('overview.last_24h')) ?></div>
      <span class="kpi-icon" aria-hidden="true">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      </span>
    </div>
    <div class="kpi-value mono"><?= e(number_format((int)($stats['last_24h'] ?? 0))) ?></div>
    <div class="kpi-hint"><?= e(__('overview.last_24h_hint')) ?></div>
  </div>

  <div class="kpi-card">
    <div class="kpi-top">
      <div class="kpi-label"><?= e(__('overview.last_7d')) ?></div>
      <span class="kpi-icon" aria-hidden="true">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
      </span>
    </div>
    <div class="kpi-value mono"><?= e(number_format((int)($stats['last_7d'] ?? 0))) ?></div>
    <div class="kpi-hint"><?= e(__('overview.last_7d_hint')) ?></div>
  </div>

  <div class="kpi-card">
    <div class="kpi-top">
      <div class="kpi-label"><?= e(__('overview.active_replies')) ?></div>
      <span class="kpi-icon" aria-hidden="true">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
      </span>
    </div>
    <div class="kpi-value mono" dir="ltr">
      <?= e((string)($stats['active_replies'] ?? 0)) ?> / <?= e((string)($stats['total_replies'] ?? 0)) ?>
    </div>
    <div class="kpi-hint"><?= e(__('overview.active_replies_hint')) ?></div>
  </div>
</div>

<?php
$daily7d = is_array($stats['daily_7d'] ?? null) ? $stats['daily_7d'] : [];
if (!empty($daily7d)):
    $maxDayCount = max(1, (int)max($daily7d));
?>
<section class="card card-pad" aria-label="<?= e(__('overview.trend_7d_title')) ?>">
  <div class="trend-header">
    <div>
      <h2 class="card-title"><?= e(__('overview.trend_7d_title')) ?></h2>
      <p class="card-sub"><?= e(__('overview.trend_7d_sub')) ?></p>
    </div>
    <div class="trend-total mono" dir="ltr">
      <?= e(number_format((int)($stats['last_7d'] ?? 0))) ?>
    </div>
  </div>
  <div class="trend-chart">
    <?php foreach ($daily7d as $dayKey => $dayCount): ?>
      <?php
        $cnt = (int)$dayCount;
        $pct = $cnt > 0 ? max(10, (int)round(($cnt / $maxDayCount) * 100)) : 4;
        $shortDate = strlen((string)$dayKey) >= 10 ? substr((string)$dayKey, 5) : (string)$dayKey;
      ?>
      <div class="trend-bar-col">
        <div class="trend-bar-value mono"><?= e(number_format($cnt)) ?></div>
        <div class="trend-bar-track">
          <div class="trend-bar-fill <?= $cnt === 0 ? 'is-zero' : '' ?>" style="height: <?= e((string)$pct) ?>%;"></div>
        </div>
        <div class="trend-bar-label mono" dir="ltr"><?= e($shortDate) ?></div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<div class="two-col">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title"><?= e(__('overview.recent_users')) ?></h2>
        <p class="card-sub"><?= e(__('overview.recent_users_sub')) ?></p>
      </div>
      <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=users')) ?>"><?= e(__('overview.view_all')) ?></a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th><?= e(__('overview.col_tg_id')) ?></th>
            <th><?= e(__('overview.col_name')) ?></th>
            <th><?= e(__('overview.col_phone')) ?></th>
            <th><?= e(__('overview.col_verified')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentUsers)): ?>
            <tr><td colspan="4" class="empty-cell"><?= e(__('overview.no_recent_users')) ?></td></tr>
          <?php else: ?>
            <?php foreach ($recentUsers as $u): ?>
              <?php
                $fullName = trim((string)($u['first_name'] ?? '') . ' ' . (string)($u['last_name'] ?? ''));
                $uname = trim((string)($u['username'] ?? ''));
              ?>
              <tr>
                <td class="mono" dir="ltr"><?= e((string)($u['telegram_id'] ?? '')) ?></td>
                <td dir="auto">
                  <div class="cell-primary"><?= e($fullName !== '' ? $fullName : __('common.dash')) ?></div>
                  <?php if ($uname !== ''): ?>
                    <div class="cell-sub mono" dir="ltr">@<?= e($uname) ?></div>
                  <?php endif; ?>
                </td>
                <td class="mono" dir="ltr"><?= e((string)($u['phone_number'] ?? '')) ?></td>
                <td class="mono" dir="ltr"><?= e(format_timestamp((string)($u['verified_at'] ?? ''), $timezone)) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title"><?= e(__('overview.recent_audit')) ?></h2>
        <p class="card-sub"><?= e(__('overview.recent_audit_sub')) ?></p>
      </div>
      <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=audit')) ?>"><?= e(__('overview.full_log')) ?></a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th><?= e(__('overview.col_admin')) ?></th>
            <th><?= e(__('overview.col_action')) ?></th>
            <th><?= e(__('overview.col_target')) ?></th>
            <th><?= e(__('overview.col_time')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentAudit)): ?>
            <tr><td colspan="4" class="empty-cell"><?= e(__('overview.no_recent_audit')) ?></td></tr>
          <?php else: ?>
            <?php foreach ($recentAudit as $log): ?>
              <tr>
                <td class="mono" dir="ltr"><?= e((string)($log['admin_username'] ?? '')) ?></td>
                <td><span class="code-key"><?= e((string)($log['action'] ?? '')) ?></span></td>
                <td class="mono" dir="auto"><?= e((string)($log['target'] ?? __('common.dash'))) ?></td>
                <td class="mono" dir="ltr"><?= e(format_timestamp((string)($log['created_at'] ?? ''), $timezone)) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
