<?php
declare(strict_types=1);
/** @var array<string, mixed> $config */
/** @var array<string, mixed> $currentAdmin */

$isSuperadmin = (($currentAdmin['role'] ?? '') === 'superadmin');
?>
<section class="card card-pad" style="max-width: 820px;">
  <h2 class="card-title"><?= e(__('settings.title')) ?></h2>
  <p class="card-sub" style="margin-bottom: 18px;">
    <?= e(__('settings.sub')) ?>
  </p>

  <form method="post" action="<?= e(app_url('index.php?tab=settings')) ?>" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_settings">

    <div class="form-grid">
      <div class="form-group">
        <label class="form-label" for="panel_title"><?= e(__('settings.panel_title')) ?></label>
        <input class="input" id="panel_title" name="panel_title" type="text" required value="<?= e((string)($config['panel_title'] ?? __('app.default_title'))) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
      <div class="form-group">
        <label class="form-label" for="timezone"><?= e(__('settings.timezone')) ?></label>
        <input class="input mono" dir="ltr" id="timezone" name="timezone" type="text" required value="<?= e((string)($config['timezone'] ?? 'Asia/Tehran')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
      <div class="form-group">
        <label class="form-label" for="video_channel"><?= e(__('settings.video_channel')) ?></label>
        <input class="input mono" dir="ltr" id="video_channel" name="video_channel" type="text" required value="<?= e((string)($config['video_channel'] ?? '@timovid')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
      <div class="form-group">
        <label class="form-label" for="video_message_id"><?= e(__('settings.video_message_id')) ?></label>
        <input class="input mono" dir="ltr" id="video_message_id" name="video_message_id" type="number" min="1" required value="<?= e((string)($config['video_message_id'] ?? '2')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
      <div class="form-group">
        <label class="form-label" for="results_channel_link"><?= e(__('settings.results_link')) ?></label>
        <input class="input mono" dir="ltr" id="results_channel_link" name="results_channel_link" type="url" value="<?= e((string)($config['results_channel_link'] ?? '')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
      <div class="form-group">
        <label class="form-label" for="admin_telegram_ids"><?= e(__('settings.admin_tg_ids')) ?></label>
        <input class="input mono" dir="ltr" id="admin_telegram_ids" name="admin_telegram_ids" type="text" value="<?= e((string)($config['admin_telegram_ids'] ?? '')) ?>" <?= !$isSuperadmin ? 'readonly' : '' ?>>
      </div>
    </div>

    <?php if ($isSuperadmin): ?>
      <div class="section-heading"><?= e(__('settings.secret_heading')) ?></div>
      <div class="form-grid">
        <div class="form-group full">
          <label class="form-label" for="supabase_url"><?= e(__('settings.supabase_url')) ?></label>
          <input class="input mono" dir="ltr" id="supabase_url" name="supabase_url" type="url" required value="<?= e((string)($config['supabase_url'] ?? '')) ?>">
        </div>
        <div class="form-group">
          <label class="form-label" for="new_supabase_key">
            <?= e(__('settings.new_supabase_key')) ?> <span class="help-text mono" dir="ltr">(<?= e(__('settings.current_masked', ['masked' => mask_secret((string)($config['supabase_service_key'] ?? ''))])) ?>)</span>
          </label>
          <div class="pw-field">
            <input class="input mono" dir="ltr" id="new_supabase_key" name="new_supabase_key" type="password" placeholder="<?= e(__('settings.leave_blank')) ?>">
            <button class="pw-toggle-btn" type="button" data-pw-toggle="new_supabase_key" aria-label="<?= e(__('common.show_pw')) ?>" data-label-show="<?= e(__('common.show_pw')) ?>" data-label-hide="<?= e(__('common.hide_pw')) ?>">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label" for="new_bot_token">
            <?= e(__('settings.new_bot_token')) ?> <span class="help-text mono" dir="ltr">(<?= e(__('settings.current_masked', ['masked' => mask_secret((string)($config['telegram_bot_token'] ?? ''))])) ?>)</span>
          </label>
          <div class="pw-field">
            <input class="input mono" dir="ltr" id="new_bot_token" name="new_bot_token" type="password" placeholder="<?= e(__('settings.leave_blank')) ?>">
            <button class="pw-toggle-btn" type="button" data-pw-toggle="new_bot_token" aria-label="<?= e(__('common.show_pw')) ?>" data-label-show="<?= e(__('common.show_pw')) ?>" data-label-hide="<?= e(__('common.hide_pw')) ?>">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
      </div>
      <button class="btn btn-primary" type="submit"><?= e(__('settings.btn_save')) ?></button>
    <?php else: ?>
      <div class="alert alert-info" style="margin-top: 12px;">
        <?= e(__('settings.readonly_notice')) ?>
      </div>
    <?php endif; ?>
  </form>
</section>
