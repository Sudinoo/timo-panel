<?php
declare(strict_types=1);
/** @var array<string, mixed> $stats */
/** @var array<string, mixed> $config */
/** @var array<string, mixed>|null $broadcastReport */

$defaultPost = trim((string)($config['video_channel'] ?? '@timovid')) . '/' . trim((string)($config['video_message_id'] ?? '2'));
?>
<?php if ($broadcastReport !== null): ?>
  <div class="alert <?= ((int)($broadcastReport['failed'] ?? 0)) > 0 ? 'alert-warn' : 'alert-success' ?>">
    <strong>Broadcast finished:</strong>
    Attempted <?= e((string)($broadcastReport['attempted'] ?? 0)) ?> —
    Delivered: <strong><?= e((string)($broadcastReport['sent'] ?? 0)) ?></strong>,
    Failed: <strong><?= e((string)($broadcastReport['failed'] ?? 0)) ?></strong>.
    <?php if (!empty($broadcastReport['sample_error'])): ?>
      <div class="mono" style="margin-top: 6px; font-size: 12px;">Last error: <?= e((string)$broadcastReport['sample_error']) ?></div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<section class="card card-pad" style="max-width: 780px;">
  <h2 class="card-title">Send Message or Channel Video via Telegram</h2>
  <p class="card-sub" style="margin-bottom: 18px;">
    Send a test message to a single Telegram ID or deliver a throttled batch (up to 100 users per request) to your <?= e(number_format((int)($stats['total_users'] ?? 0))) ?> verified users.
  </p>

  <form method="post" action="<?= e(app_url('index.php?tab=broadcast')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="broadcast_send">

    <div class="form-group">
      <label class="form-label" for="broadcast_mode_select">Delivery Mode</label>
      <select class="select" id="broadcast_mode_select" name="mode">
        <option value="single_text">Single User — Text Message (Test)</option>
        <option value="single_copy">Single User — Copy Channel Post / Video (Test)</option>
        <option value="batch_text">Batch Verified Users — Text Message</option>
        <option value="batch_copy">Batch Verified Users — Copy Channel Post / Video</option>
      </select>
    </div>

    <div class="form-group" id="broadcast_target_group">
      <label class="form-label" for="target_telegram_id">Target Telegram User ID</label>
      <input class="input mono" id="target_telegram_id" name="target_telegram_id" type="text" placeholder="e.g. 6249628261">
    </div>

    <div class="form-group" id="broadcast_post_group" style="display: none;">
      <label class="form-label" for="post_link">Telegram Channel Post / Video Link</label>
      <input class="input mono" id="post_link" name="post_link" type="text" value="<?= e($defaultPost) ?>" placeholder="https://t.me/timovid/2 or @timovid/2">
    </div>

    <div class="form-group" id="broadcast_text_group">
      <label class="form-label" for="message_text">Message Text (Persian / UTF-8)</label>
      <textarea class="textarea" id="message_text" name="message_text" dir="auto" placeholder="سلام، پیام جدید از تیمو..."></textarea>
    </div>

    <div class="form-grid">
      <div class="form-group">
        <label class="form-label" for="batch_offset">Batch Offset (for multi-batch sends)</label>
        <input class="input mono" id="batch_offset" name="batch_offset" type="number" min="0" value="0">
      </div>
      <div class="form-group">
        <label class="form-label" for="batch_limit">Batch Size (max 100 per request)</label>
        <input class="input mono" id="batch_limit" name="batch_limit" type="number" min="1" max="100" value="50">
      </div>
    </div>

    <div class="form-group">
      <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer;">
        <input type="checkbox" name="confirm_send" value="1" required>
        <span>Confirm delivery via Telegram Bot API right now</span>
      </label>
    </div>

    <button class="btn btn-primary" type="submit">Send Telegram Message</button>
  </form>
</section>
