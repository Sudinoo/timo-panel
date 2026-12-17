<?php
declare(strict_types=1);
/** @var array<string, mixed> $stats */
/** @var array<int, array<string, mixed>> $recentUsers */
/** @var array<int, array<string, mixed>> $recentAudit */
/** @var array<string, mixed>|null $botInfo */
/** @var string|null $botError */
/** @var array<string, mixed> $config */
/** @var string $timezone */
?>
<div class="kpi-grid">
  <div class="card card-pad">
    <div class="kpi-label">Total Verified Users</div>
    <div class="kpi-value mono"><?= e(number_format((int)($stats['total_users'] ?? 0))) ?></div>
    <div class="kpi-hint">Stored in Supabase public.users</div>
  </div>
  <div class="card card-pad">
    <div class="kpi-label">Verified Last 24h</div>
    <div class="kpi-value mono"><?= e(number_format((int)($stats['last_24h'] ?? 0))) ?></div>
    <div class="kpi-hint">Rolling 24-hour registrations</div>
  </div>
  <div class="card card-pad">
    <div class="kpi-label">Verified Last 7 Days</div>
    <div class="kpi-value mono"><?= e(number_format((int)($stats['last_7d'] ?? 0))) ?></div>
    <div class="kpi-hint">Weekly onboarding volume</div>
  </div>
  <div class="card card-pad">
    <div class="kpi-label">Active Auto-Replies</div>
    <div class="kpi-value mono">
      <?= e((string)($stats['active_replies'] ?? 0)) ?> / <?= e((string)($stats['total_replies'] ?? 0)) ?>
    </div>
    <div class="kpi-hint">Keyword rules in public.auto_replies</div>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Telegram Bot &amp; Channel Configuration</h2>
      <p class="card-sub">Live check via Telegram Bot API getMe()</p>
    </div>
    <div class="actions-row">
      <?php if ($botInfo !== null && !empty($botInfo['username'])): ?>
        <?php $botUrl = safe_external_url('https://t.me/' . (string)$botInfo['username']); ?>
        <?php if ($botUrl !== null): ?>
          <a class="btn btn-sm" href="<?= e($botUrl) ?>" target="_blank" rel="noopener noreferrer">Open @<?= e((string)$botInfo['username']) ?></a>
        <?php endif; ?>
      <?php endif; ?>
      <?php $resultsHref = safe_external_url((string)($config['results_channel_link'] ?? '')); ?>
      <?php if ($resultsHref !== null): ?>
        <a class="btn btn-sm" href="<?= e($resultsHref) ?>" target="_blank" rel="noopener noreferrer">Results Channel</a>
      <?php endif; ?>
    </div>
  </div>
  <div class="card-pad">
    <?php if ($botError !== null): ?>
      <div class="alert alert-warn" style="margin-bottom: 12px;">
        Telegram API check failed: <?= e($botError) ?>
      </div>
    <?php endif; ?>
    <div class="form-grid">
      <div>
        <div class="kpi-label">Bot Username</div>
        <div class="mono" style="margin-top: 4px; font-weight: 600;">
          <?= $botInfo !== null && !empty($botInfo['username']) ? '@' . e((string)$botInfo['username']) : 'Unavailable' ?>
        </div>
      </div>
      <div>
        <div class="kpi-label">Video Channel &amp; Message</div>
        <div class="mono" style="margin-top: 4px; font-weight: 600;">
          <?= e((string)($config['video_channel'] ?? '@timovid')) ?> #<?= e((string)($config['video_message_id'] ?? '2')) ?>
        </div>
      </div>
      <div>
        <div class="kpi-label">Configured Admin Telegram IDs</div>
        <div class="mono" style="margin-top: 4px;">
          <?= e((string)($config['admin_telegram_ids'] ?? 'Not set')) ?>
        </div>
      </div>
      <div>
        <div class="kpi-label">Panel Mount Subdirectory</div>
        <div class="mono" style="margin-top: 4px;">
          <?= e(detect_base_path() !== '' ? detect_base_path() : '/') ?>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="two-col">
  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Recent Verified Users</h2>
        <p class="card-sub">Latest phone verifications</p>
      </div>
      <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=users')) ?>">View All</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Telegram ID</th>
            <th>Name</th>
            <th>Phone</th>
            <th>Verified</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentUsers)): ?>
            <tr><td colspan="4" class="kpi-label">No verified users found yet.</td></tr>
          <?php else: ?>
            <?php foreach ($recentUsers as $u): ?>
              <?php
                $fullName = trim((string)($u['first_name'] ?? '') . ' ' . (string)($u['last_name'] ?? ''));
                $uname = trim((string)($u['username'] ?? ''));
              ?>
              <tr>
                <td class="mono"><?= e((string)($u['telegram_id'] ?? '')) ?></td>
                <td dir="auto">
                  <?= e($fullName !== '' ? $fullName : '—') ?>
                  <?php if ($uname !== ''): ?>
                    <div class="kpi-label mono">@<?= e($uname) ?></div>
                  <?php endif; ?>
                </td>
                <td class="mono"><?= e((string)($u['phone_number'] ?? '')) ?></td>
                <td class="mono"><?= e(format_timestamp((string)($u['verified_at'] ?? ''), $timezone)) ?></td>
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
        <h2 class="card-title">Recent Admin Activity</h2>
        <p class="card-sub">Stored in MySQL timo_audit_logs</p>
      </div>
      <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=audit')) ?>">Full Log</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Admin</th>
            <th>Action</th>
            <th>Target</th>
            <th>UTC Time</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentAudit)): ?>
            <tr><td colspan="4" class="kpi-label">No activity recorded yet.</td></tr>
          <?php else: ?>
            <?php foreach ($recentAudit as $log): ?>
              <tr>
                <td class="mono"><?= e((string)($log['admin_username'] ?? '')) ?></td>
                <td><span class="tag"><?= e((string)($log['action'] ?? '')) ?></span></td>
                <td class="mono" dir="auto"><?= e((string)($log['target'] ?? '—')) ?></td>
                <td class="mono"><?= e(format_timestamp((string)($log['created_at'] ?? ''), $timezone)) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
