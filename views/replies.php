<?php
declare(strict_types=1);
/** @var array<int, array<string, mixed>> $replies */
/** @var string $timezone */
?>
<div class="two-col">
  <section class="card card-pad">
    <h2 class="card-title">Add or Update Auto-Reply Rule</h2>
    <p class="card-sub" style="margin-bottom: 16px;">
      Matches incoming user chat text (after phone verification) and replies with Persian text or a Telegram channel video/post.
    </p>

    <form method="post" action="<?= e(app_url('index.php?tab=replies')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_reply">

      <div class="form-group">
        <label class="form-label" for="keyword">Trigger Keyword (Persian or English)</label>
        <input class="input" id="keyword" name="keyword" type="text" required dir="auto" placeholder="e.g. قیمت or آموزش">
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label" for="match_type">Match Type</label>
          <select class="select" id="match_type" name="match_type">
            <option value="exact">Exact Match</option>
            <option value="contains">Contains Keyword</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="reply_type_select">Reply Type</label>
          <select class="select" id="reply_type_select" name="reply_type">
            <option value="text">Text Message</option>
            <option value="channel_post">Channel Post / Video (t.me/...)</option>
          </select>
        </div>
      </div>

      <div class="form-group" id="channel_post_group" style="display: none;">
        <label class="form-label" for="channel_post_url">Telegram Channel Post Link</label>
        <input class="input mono" id="channel_post_url" name="channel_post_url" type="text" placeholder="https://t.me/timovid/2">
        <span class="help-text">Supports https://t.me/channel/123 or @channel/123</span>
      </div>

      <div class="form-group">
        <label class="form-label" for="reply_text">Reply Text or Optional Video Caption</label>
        <textarea class="textarea" id="reply_text" name="reply_text" dir="auto" placeholder="متن پاسخ خودکار برای کاربر..."></textarea>
      </div>

      <button class="btn btn-primary" type="submit">Save Auto-Reply Rule</button>
    </form>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Configured Rules (<?= e((string)count($replies)) ?>)</h2>
        <p class="card-sub">Synced live with Supabase public.auto_replies</p>
      </div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Keyword</th>
            <th>Response</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($replies)): ?>
            <tr><td colspan="4" class="kpi-label">No auto-reply rules configured yet.</td></tr>
          <?php else: ?>
            <?php foreach ($replies as $r): ?>
              <?php
                $id = (int)($r['id'] ?? 0);
                $isActive = !empty($r['is_active']);
                $replyType = (string)($r['reply_type'] ?? 'text');
                $srcChat = (string)($r['source_chat'] ?? '');
                $srcMsg = (string)($r['source_message_id'] ?? '');
              ?>
              <tr>
                <td>
                  <div dir="auto" style="font-weight: 600;"><?= e((string)($r['keyword'] ?? '')) ?></div>
                  <div class="kpi-label mono"><?= e((string)($r['match_type'] ?? 'exact')) ?></div>
                </td>
                <td dir="auto">
                  <?php if ($replyType === 'channel_post' && $srcChat !== ''): ?>
                    <span class="tag mono"><?= e($srcChat) ?> #<?= e($srcMsg) ?></span>
                  <?php endif; ?>
                  <?php if (!empty($r['reply_text'])): ?>
                    <div style="margin-top: 4px; max-width: 260px; word-break: break-word;">
                      <?= e(mb_strimwidth((string)$r['reply_text'], 0, 120, '...', 'UTF-8')) ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="tag <?= $isActive ? 'tag-ok' : 'tag-warn' ?>">
                    <?= $isActive ? 'Active' : 'Paused' ?>
                  </span>
                </td>
                <td>
                  <div class="actions-row">
                    <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=replies')) ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle_reply">
                      <input type="hidden" name="rule_id" value="<?= e((string)$id) ?>">
                      <input type="hidden" name="next_active" value="<?= $isActive ? '0' : '1' ?>">
                      <button class="btn btn-sm" type="submit"><?= $isActive ? 'Pause' : 'Enable' ?></button>
                    </form>
                    <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=replies')) ?>" data-confirm="Delete auto-reply rule '<?= e((string)($r['keyword'] ?? '')) ?>'?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_reply">
                      <input type="hidden" name="rule_id" value="<?= e((string)$id) ?>">
                      <button class="btn btn-danger btn-sm" type="submit">Delete</button>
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
