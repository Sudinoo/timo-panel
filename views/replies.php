<?php
declare(strict_types=1);
/** @var array<int, array<string, mixed>> $replies */
/** @var string $timezone */
?>
<div class="two-col">
  <section class="card card-pad">
    <h2 class="card-title"><?= e(__('replies.form_title')) ?></h2>
    <p class="card-sub" style="margin-bottom: 16px;">
      <?= e(__('replies.form_sub')) ?>
    </p>

    <form method="post" action="<?= e(app_url('index.php?tab=replies')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_reply">

      <div class="form-group">
        <label class="form-label" for="keyword"><?= e(__('replies.keyword_label')) ?></label>
        <input class="input" id="keyword" name="keyword" type="text" required dir="auto" placeholder="<?= e(__('replies.keyword_placeholder')) ?>">
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label" for="match_type"><?= e(__('replies.match_type_label')) ?></label>
          <select class="select" id="match_type" name="match_type">
            <option value="exact"><?= e(__('replies.match_exact')) ?></option>
            <option value="contains"><?= e(__('replies.match_contains')) ?></option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="reply_type_select"><?= e(__('replies.reply_type_label')) ?></label>
          <select class="select" id="reply_type_select" name="reply_type">
            <option value="text"><?= e(__('replies.type_text')) ?></option>
            <option value="channel_post"><?= e(__('replies.type_channel_post')) ?></option>
          </select>
        </div>
      </div>

      <div class="form-group" id="channel_post_group" style="display: none;">
        <label class="form-label" for="channel_post_url"><?= e(__('replies.post_url_label')) ?></label>
        <input class="input mono" dir="ltr" id="channel_post_url" name="channel_post_url" type="text" placeholder="https://t.me/timovid/2">
        <span class="help-text"><?= e(__('replies.post_url_help')) ?></span>
      </div>

      <div class="form-group">
        <label class="form-label" for="reply_text"><?= e(__('replies.reply_text_label')) ?></label>
        <textarea class="textarea" id="reply_text" name="reply_text" dir="auto" placeholder="<?= e(__('replies.reply_text_placeholder')) ?>"></textarea>
      </div>

      <button class="btn btn-primary" type="submit"><?= e(__('replies.btn_save')) ?></button>
    </form>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title"><?= e(__('replies.list_title', ['count' => (string)count($replies)])) ?></h2>
        <p class="card-sub"><?= e(__('replies.list_sub')) ?></p>
      </div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th><?= e(__('replies.col_keyword')) ?></th>
            <th><?= e(__('replies.col_response')) ?></th>
            <th><?= e(__('replies.col_status')) ?></th>
            <th><?= e(__('replies.col_actions')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($replies)): ?>
            <tr><td colspan="4" class="empty-cell"><?= e(__('replies.empty')) ?></td></tr>
          <?php else: ?>
            <?php foreach ($replies as $r): ?>
              <?php
                $id = (int)($r['id'] ?? 0);
                $isActive = !empty($r['is_active']);
                $replyType = (string)($r['reply_type'] ?? 'text');
                $srcChat = (string)($r['source_chat'] ?? '');
                $srcMsg = (string)($r['source_message_id'] ?? '');
                $matchRaw = (string)($r['match_type'] ?? 'exact');
                $matchLabel = $matchRaw === 'contains' ? __('replies.match_contains') : __('replies.match_exact');
              ?>
              <tr>
                <td>
                  <div class="cell-primary" dir="auto"><?= e((string)($r['keyword'] ?? '')) ?></div>
                  <div class="cell-sub"><?= e($matchLabel) ?></div>
                </td>
                <td dir="auto">
                  <?php if ($replyType === 'channel_post' && $srcChat !== ''): ?>
                    <div class="code-key" dir="ltr"><?= e($srcChat) ?> #<?= e($srcMsg) ?></div>
                  <?php endif; ?>
                  <?php if (!empty($r['reply_text'])): ?>
                    <div style="margin-top: 2px; max-width: 260px; word-break: break-word;">
                      <?= e(mb_strimwidth((string)$r['reply_text'], 0, 120, '...', 'UTF-8')) ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="status-inline <?= $isActive ? 'status-inline--ok' : 'status-inline--warn' ?>">
                    <span class="status-dot <?= $isActive ? 'status-dot--ok' : 'status-dot--warn' ?>"></span>
                    <span><?= e($isActive ? __('common.active') : __('common.paused')) ?></span>
                  </span>
                </td>
                <td>
                  <div class="actions-row">
                    <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=replies')) ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle_reply">
                      <input type="hidden" name="rule_id" value="<?= e((string)$id) ?>">
                      <input type="hidden" name="next_active" value="<?= $isActive ? '0' : '1' ?>">
                      <button class="btn btn-sm" type="submit"><?= e($isActive ? __('replies.btn_pause') : __('replies.btn_enable')) ?></button>
                    </form>
                    <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=replies')) ?>" data-confirm="<?= e(__('replies.confirm_delete', ['keyword' => (string)($r['keyword'] ?? '')])) ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_reply">
                      <input type="hidden" name="rule_id" value="<?= e((string)$id) ?>">
                      <button class="btn btn-danger btn-sm" type="submit"><?= e(__('replies.btn_delete')) ?></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
