<?php
declare(strict_types=1);
/** @var array<string, mixed> $stats */
/** @var array<string, mixed> $config */
/** @var array<string, mixed>|null $broadcastReport */

$defaultPost = trim((string)($config['video_channel'] ?? '@timovid')) . '/' . trim((string)($config['video_message_id'] ?? '2'));
?>
<?php if ($broadcastReport !== null): ?>
  <div class="alert <?= ((int)($broadcastReport['failed'] ?? 0)) > 0 ? 'alert-warn' : 'alert-success' ?>">
    <strong><?= e(__('broadcast.finished')) ?></strong>
    <?= e(__('broadcast.attempted', ['count' => (string)($broadcastReport['attempted'] ?? 0)])) ?> —
    <?= e(__('broadcast.delivered')) ?> <strong><?= e((string)($broadcastReport['sent'] ?? 0)) ?></strong>،
    <?= e(__('broadcast.failed')) ?> <strong><?= e((string)($broadcastReport['failed'] ?? 0)) ?></strong>.
    <?php if (!empty($broadcastReport['sample_error'])): ?>
      <div class="mono" dir="ltr" style="margin-top: 6px; font-size: 12px;"><?= e(__('broadcast.last_error', ['error' => (string)$broadcastReport['sample_error']])) ?></div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<section class="card card-pad" style="max-width: 780px;">
  <h2 class="card-title"><?= e(__('broadcast.title')) ?></h2>
  <p class="card-sub" style="margin-bottom: 18px;">
    <?= e(__('broadcast.sub', ['count' => number_format((int)($stats['total_users'] ?? 0))])) ?>
  </p>

  <form method="post" action="<?= e(app_url('index.php?tab=broadcast')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="broadcast_send">

    <div class="form-group">
      <label class="form-label" for="broadcast_mode_select"><?= e(__('broadcast.mode_label')) ?></label>
      <select class="select" id="broadcast_mode_select" name="mode">
        <option value="single_text"><?= e(__('broadcast.mode_single_text')) ?></option>
        <option value="single_copy"><?= e(__('broadcast.mode_single_copy')) ?></option>
        <option value="batch_text"><?= e(__('broadcast.mode_batch_text')) ?></option>
        <option value="batch_copy"><?= e(__('broadcast.mode_batch_copy')) ?></option>
      </select>
    </div>

    <div class="form-group" id="broadcast_target_group">
      <label class="form-label" for="target_telegram_id"><?= e(__('broadcast.target_id_label')) ?></label>
      <input class="input mono" dir="ltr" id="target_telegram_id" name="target_telegram_id" type="text" placeholder="6249628261">
    </div>

    <div class="form-group" id="broadcast_post_group" style="display: none;">
      <label class="form-label" for="post_link"><?= e(__('broadcast.post_link_label')) ?></label>
      <input class="input mono" dir="ltr" id="post_link" name="post_link" type="text" value="<?= e($defaultPost) ?>" placeholder="https://t.me/timovid/2 or @timovid/2">
    </div>

    <div class="form-group" id="broadcast_text_group">
      <label class="form-label" for="message_text"><?= e(__('broadcast.message_label')) ?></label>
      <textarea class="textarea" id="message_text" name="message_text" dir="auto" placeholder="<?= e(__('broadcast.message_placeholder')) ?>"></textarea>
    </div>

    <div class="form-grid">
      <div class="form-group">
        <label class="form-label" for="batch_offset"><?= e(__('broadcast.batch_offset')) ?></label>
        <input class="input mono" dir="ltr" id="batch_offset" name="batch_offset" type="number" min="0" value="0">
      </div>
      <div class="form-group">
        <label class="form-label" for="batch_limit"><?= e(__('broadcast.batch_limit')) ?></label>
        <input class="input mono" dir="ltr" id="batch_limit" name="batch_limit" type="number" min="1" max="100" value="50">
      </div>
    </div>

    <div class="form-group">
      <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer;">
        <input type="checkbox" name="confirm_send" value="1" required>
        <span><?= e(__('broadcast.confirm_check')) ?></span>
      </label>
    </div>

    <button class="btn btn-primary" type="submit"><?= e(__('broadcast.btn_send')) ?></button>
  </form>
</section>
