<?php
declare(strict_types=1);
/** @var array<int, array<string, mixed>> $auditLogs */
/** @var string $timezone */
?>
<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Security &amp; Operations Audit Log</h2>
      <p class="card-sub">Latest 80 administrative events recorded in MySQL timo_audit_logs</p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Time</th>
          <th>Admin</th>
          <th>Action</th>
          <th>Target</th>
          <th>Details</th>
          <th>IP</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($auditLogs)): ?>
          <tr><td colspan="7" class="kpi-label">No audit log records yet.</td></tr>
        <?php else: ?>
          <?php foreach ($auditLogs as $log): ?>
            <tr>
              <td class="mono"><?= e((string)($log['id'] ?? '')) ?></td>
              <td class="mono"><?= e(format_timestamp((string)($log['created_at'] ?? ''), $timezone)) ?></td>
              <td class="mono"><?= e((string)($log['admin_username'] ?? '')) ?></td>
              <td><span class="tag"><?= e((string)($log['action'] ?? '')) ?></span></td>
              <td class="mono" dir="auto"><?= e((string)($log['target'] ?? '—')) ?></td>
              <td class="mono" style="max-width: 280px; word-break: break-word; font-size: 11.5px;">
                <?= e((string)($log['details_json'] ?? '—')) ?>
              </td>
              <td class="mono"><?= e((string)($log['ip_address'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
