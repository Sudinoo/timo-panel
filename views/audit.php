<?php
declare(strict_types=1);
/** @var array<int, array<string, mixed>> $auditLogs */
/** @var string $timezone */
?>
<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title"><?= e(__('audit.title')) ?></h2>
      <p class="card-sub"><?= e(__('audit.sub')) ?></p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th><?= e(__('audit.col_id')) ?></th>
          <th><?= e(__('audit.col_time')) ?></th>
          <th><?= e(__('audit.col_admin')) ?></th>
          <th><?= e(__('audit.col_action')) ?></th>
          <th><?= e(__('audit.col_target')) ?></th>
          <th><?= e(__('audit.col_details')) ?></th>
          <th><?= e(__('audit.col_ip')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($auditLogs)): ?>
          <tr><td colspan="7" class="empty-cell"><?= e(__('audit.empty')) ?></td></tr>
        <?php else: ?>
          <?php foreach ($auditLogs as $log): ?>
            <tr>
              <td class="mono" dir="ltr"><?= e((string)($log['id'] ?? '')) ?></td>
              <td class="mono" dir="ltr"><?= e(format_timestamp((string)($log['created_at'] ?? ''), $timezone)) ?></td>
              <td class="mono" dir="ltr"><?= e((string)($log['admin_username'] ?? '')) ?></td>
              <td><span class="code-key"><?= e((string)($log['action'] ?? '')) ?></span></td>
              <td class="mono" dir="auto"><?= e((string)($log['target'] ?? __('common.dash'))) ?></td>
              <td class="mono" dir="ltr" style="max-width: 280px; word-break: break-word; font-size: 11.5px;">
                <?= e((string)($log['details_json'] ?? __('common.dash'))) ?>
              </td>
              <td class="mono" dir="ltr"><?= e((string)($log['ip_address'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
