<?php
declare(strict_types=1);
/** @var array<string, mixed> $config */
/** @var array<string, mixed> $currentAdmin */

$isSuperadmin = (($currentAdmin['role'] ?? '') === 'superadmin');
?>
<section class="card card-pad" style="max-width: 820px;">
  <h2 class="card-title">Bot &amp; Connection Settings</h2>
  <p class="card-sub" style="margin-bottom: 18px;">
    Stored safely in <code>config.php</code> outside web access. Existing API keys are masked and preserved unless you enter replacements.
  </p>

  <form method="post" action="<?= e(app_url('index.php?tab=settings')) ?>" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_settings">

    <div class="form-grid">
      <div class="form-group">
        <label class="form-label" for="panel_title">Panel Title</label>
        <input class="input" id="panel_title" name="panel_title" type="text" required value="<?= e((string)($config['panel_title'] ?? 'Timo Bot Admin')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
      <div class="form-group">
        <label class="form-label" for="timezone">Display Timezone</label>
        <input class="input mono" id="timezone" name="timezone" type="text" required value="<?= e((string)($config['timezone'] ?? 'Asia/Tehran')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
      <div class="form-group">
        <label class="form-label" for="video_channel">Video Channel</label>
        <input class="input mono" id="video_channel" name="video_channel" type="text" required value="<?= e((string)($config['video_channel'] ?? '@timovid')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
      <div class="form-group">
        <label class="form-label" for="video_message_id">Video Message ID</label>
        <input class="input mono" id="video_message_id" name="video_message_id" type="number" min="1" required value="<?= e((string)($config['video_message_id'] ?? '2')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
      <div class="form-group">
        <label class="form-label" for="results_channel_link">Results Channel Link</label>
        <input class="input mono" id="results_channel_link" name="results_channel_link" type="url" value="<?= e((string)($config['results_channel_link'] ?? '')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
      <div class="form-group">
        <label class="form-label" for="admin_telegram_ids">Admin Telegram IDs</label>
        <input class="input mono" id="admin_telegram_ids" name="admin_telegram_ids" type="text" value="<?= e((string)($config['admin_telegram_ids'] ?? '')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
    </div>

    <?php if ($isSuperadmin): ?>
      <div class="section-heading">Optional Secret Rotation (Leave Blank to Keep Current)</div>
      <div class="form-grid">
        <div class="form-group full">
          <label class="form-label" for="supabase_url">Supabase URL</label>
          <input class="input mono" id="supabase_url" name="supabase_url" type="url" required value="<?= e((string)($config['supabase_url'] ?? '')) ?>">
        </div>
        <div class="form-group">
          <label class="form-label" for="new_supabase_key">
            New Supabase Service Key <span class="help-text mono">(Current: <?= e(mask_secret((string)($config['supabase_service_key'] ?? ''))) ?>)</span>
          </label>
          <input class="input mono" id="new_supabase_key" name="new_supabase_key" type="password" placeholder="Leave blank to keep current">
        </div>
        <div class="form-group">
          <label class="form-label" for="new_bot_token">
            New Telegram Bot Token <span class="help-text mono">(Current: <?= e(mask_secret((string)($config['telegram_bot_token'] ?? ''))) ?>)</span>
          </label>
          <input class="input mono" id="new_bot_token" name="new_bot_token" type="password" placeholder="Leave blank to keep current">
        </div>
      </div>
      <button class="btn btn-primary" type="submit">Save Configuration</button>
    <?php else: ?>
      <div class="alert alert-info" style="margin-top: 12px;">
        Only Superadmin accounts can modify bot and connection configuration.
      </div>
    <?php endif; ?>
  </form>
</section>
