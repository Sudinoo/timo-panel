<?php
declare(strict_types=1);
/** @var array{total: int, active: int, with_tg_id: int} $signalStats */
/** @var array<string, mixed>|null $signalReport */
/** @var array<int, array<string, mixed>> $signalHistory */
/** @var array<string, mixed> $config */
/** @var string $timezone */
/** @var bool $signalSetupMissing */

$activeCount = (int)($signalStats['active'] ?? 0);
$reachableCount = (int)($signalStats['with_tg_id'] ?? 0);
$totalCount = (int)($signalStats['total'] ?? 0);
$defaultPost = trim((string)($config['video_channel'] ?? '@timovid')) . '/' . trim((string)($config['video_message_id'] ?? '2'));

$submittedMode = (string)($_POST['mode'] ?? 'text');
if (!in_array($submittedMode, ['text', 'photo', 'copy'], true)) {
    $submittedMode = 'text';
}
$submittedTarget = (string)($_POST['target'] ?? 'all_active');
if (!in_array($submittedTarget, ['all_active', 'test'], true)) {
    $submittedTarget = 'all_active';
}
$submittedTestId = (string)($_POST['test_telegram_id'] ?? '');
$submittedPhotoUrl = (string)($_POST['photo_url'] ?? '');
$submittedPostLink = (string)($_POST['post_link'] ?? $defaultPost);
$submittedMessage = (string)($_POST['message_text'] ?? '');
$templateSample = __('signal_send.message_placeholder');
?>

<?php if ($signalSetupMissing): ?>
  <div class="alert alert-warn">
    <?= e(__('signal_members.setup_missing')) ?>
  </div>
<?php endif; ?>

<?php if ($signalReport !== null): ?>
  <div class="alert <?= ((int)($signalReport['failed'] ?? 0)) > 0 ? 'alert-warn' : 'alert-success' ?>">
    <strong><?= e(__('signal_send.report_title')) ?></strong>
    <?= e(__('signal_send.report_summary', [
        'active' => (string)($signalReport['active'] ?? 0),
        'targeted' => (string)($signalReport['targeted'] ?? 0),
        'sent' => (string)($signalReport['sent'] ?? 0),
        'failed' => (string)($signalReport['failed'] ?? 0),
        'unresolved' => (string)($signalReport['unresolved'] ?? 0),
    ])) ?>
    <?php if (!empty($signalReport['sample_error'])): ?>
      <div class="mono" dir="ltr" style="margin-top: 6px; font-size: 12px;"><?= e(__('broadcast.last_error', ['error' => (string)$signalReport['sample_error']])) ?></div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="two-col">
  <section class="card card-pad">
    <h2 class="card-title"><?= e(__('signal_send.title')) ?></h2>
    <p class="card-sub" style="margin-bottom: 18px;">
      <?= e(__('signal_send.sub', [
          'active' => number_format($activeCount),
          'reachable' => number_format($reachableCount),
      ])) ?>
    </p>

    <form method="post" action="<?= e(app_url('index.php?tab=signal_send')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="send_signal">

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label" for="signal_mode_select"><?= e(__('signal_send.mode_label')) ?></label>
          <select class="select" id="signal_mode_select" name="mode">
            <option value="text" <?= $submittedMode === 'text' ? 'selected' : '' ?>><?= e(__('signal_send.mode_text')) ?></option>
            <option value="photo" <?= $submittedMode === 'photo' ? 'selected' : '' ?>><?= e(__('signal_send.mode_photo')) ?></option>
            <option value="copy" <?= $submittedMode === 'copy' ? 'selected' : '' ?>><?= e(__('signal_send.mode_copy')) ?></option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="signal_target_select"><?= e(__('signal_send.target_label')) ?></label>
          <select class="select" id="signal_target_select" name="target">
            <option value="all_active" <?= $submittedTarget === 'all_active' ? 'selected' : '' ?>><?= e(__('signal_send.target_all_active', ['count' => number_format($activeCount)])) ?></option>
            <option value="test" <?= $submittedTarget === 'test' ? 'selected' : '' ?>><?= e(__('signal_send.target_test')) ?></option>
          </select>
        </div>
      </div>

      <div class="form-group" id="signal_test_target_group" style="<?= $submittedTarget === 'test' ? '' : 'display: none;' ?>">
        <label class="form-label" for="signal_test_tg_id"><?= e(__('signal_send.test_id_label')) ?></label>
        <input class="input mono" dir="ltr" id="signal_test_tg_id" name="test_telegram_id" type="text" inputmode="numeric" value="<?= e($submittedTestId) ?>" placeholder="6249628261">
      </div>

      <div class="form-group" id="signal_photo_url_group" style="<?= $submittedMode === 'photo' ? '' : 'display: none;' ?>">
        <label class="form-label" for="signal_photo_url"><?= e(__('signal_send.photo_url_label')) ?></label>
        <input class="input mono" dir="ltr" id="signal_photo_url" name="photo_url" type="url" value="<?= e($submittedPhotoUrl) ?>" placeholder="https://example.com/chart.png">
        <div class="help-text"><?= e(__('signal_send.photo_url_help')) ?></div>
      </div>

      <div class="form-group" id="signal_post_link_group" style="<?= $submittedMode === 'copy' ? '' : 'display: none;' ?>">
        <label class="form-label" for="signal_post_link"><?= e(__('signal_send.post_link_label')) ?></label>
        <input class="input mono" dir="ltr" id="signal_post_link" name="post_link" type="text" value="<?= e($submittedPostLink) ?>" placeholder="https://t.me/timovid/2 or @timovid/2">
        <div class="help-text"><?= e(__('replies.post_url_help')) ?></div>
      </div>

      <div class="form-group" id="signal_message_group">
        <div class="signal-composer-helpers" style="margin-bottom: 5px;">
          <label class="form-label" for="signal_message_text"><?= e(__('signal_send.message_label')) ?></label>
          <button
            class="btn btn-xs"
            type="button"
            data-insert-signal-template="<?= e($templateSample) ?>"
          ><?= e(__('signal_send.btn_insert_template')) ?></button>
        </div>
        <textarea class="textarea" id="signal_message_text" name="message_text" rows="6" dir="auto" placeholder="<?= e($templateSample) ?>"><?= e($submittedMessage) ?></textarea>
      </div>

      <div class="form-group">
        <label class="checkbox-label">
          <input type="checkbox" name="confirm_send" value="1" required>
          <span><?= e(__('signal_send.confirm_check')) ?></span>
        </label>
      </div>

      <button class="btn btn-primary" type="submit"><?= e(__('signal_send.btn_submit')) ?></button>
    </form>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title"><?= e(__('signal_send.summary_title')) ?></h2>
        <p class="card-sub"><?= e(__('signal_send.summary_sub')) ?></p>
      </div>
      <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=signal_members')) ?>"><?= e(__('signal_send.manage_members')) ?></a>
    </div>

    <div class="card-pad" style="padding-bottom: 10px;">
      <div class="signal-summary-list">
        <div class="signal-summary-row">
          <span class="signal-summary-label"><?= e(__('signal_members.stat_total')) ?></span>
          <span class="signal-summary-value"><?= e(number_format($totalCount)) ?></span>
        </div>
        <div class="signal-summary-row">
          <span class="signal-summary-label"><?= e(__('signal_members.stat_active')) ?></span>
          <span class="signal-summary-value"><?= e(number_format($activeCount)) ?></span>
        </div>
        <div class="signal-summary-row">
          <span class="signal-summary-label"><?= e(__('signal_members.stat_reachable')) ?></span>
          <span class="signal-summary-value"><?= e(number_format($reachableCount)) ?></span>
        </div>
      </div>
      <p class="help-text" style="margin: 0 0 14px;"><?= e(__('signal_send.sync_hint')) ?></p>
      <div class="section-heading" style="margin-top: 6px;"><?= e(__('signal_send.history_title')) ?></div>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th><?= e(__('signal_send.col_admin')) ?></th>
            <th><?= e(__('signal_send.col_mode')) ?></th>
            <th><?= e(__('signal_send.col_result')) ?></th>
            <th><?= e(__('signal_send.col_time')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($signalHistory)): ?>
            <tr><td colspan="4" class="empty-cell"><?= e(__('signal_send.history_empty')) ?></td></tr>
          <?php else: ?>
            <?php foreach ($signalHistory as $h): ?>
              <?php
                $details = json_decode((string)($h['details_json'] ?? '{}'), true);
                if (!is_array($details)) {
                    $details = [];
                }
                $sentVal = (int)($details['sent'] ?? 0);
                $targetedVal = (int)($details['targeted'] ?? 0);
                $failedVal = (int)($details['failed'] ?? 0);
              ?>
              <tr>
                <td class="mono" dir="ltr"><?= e((string)($h['admin_username'] ?? '')) ?></td>
                <td class="code-key" dir="ltr"><?= e((string)($h['target_ref'] ?? '')) ?></td>
                <td class="mono" dir="ltr">
                  <span class="status-inline <?= $failedVal > 0 ? 'status-inline--warn' : 'status-inline--ok' ?>">
                    <span class="status-dot <?= $failedVal > 0 ? 'status-dot--warn' : 'status-dot--ok' ?>"></span>
                    <span><?= e($sentVal . '/' . $targetedVal) ?></span>
                  </span>
                </td>
                <td class="mono" dir="ltr"><?= e(format_timestamp((string)($h['created_at'] ?? ''), $timezone)) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
