<?php
declare(strict_types=1);
/** @var array{rows: array<int, array<string, mixed>>, total: int, page: int, per_page: int} $usersPage */
/** @var string $search */
/** @var string $sort */
/** @var string $timezone */

$rows = $usersPage['rows'];
$total = (int)$usersPage['total'];
$page = (int)$usersPage['page'];
$perPage = (int)$usersPage['per_page'];
$totalPages = max(1, (int)ceil($total / max(1, $perPage)));
?>
<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Verified Bot Users (<?= e(number_format($total)) ?>)</h2>
      <p class="card-sub">Search by Telegram ID, phone number, username, or Persian/English name.</p>
    </div>
    <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=users')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="export_csv">
      <button class="btn btn-sm" type="submit">Export CSV</button>
    </form>
  </div>

  <div class="toolbar">
    <form class="search-form" method="get" action="<?= e(app_url('index.php')) ?>">
      <input type="hidden" name="tab" value="users">
      <input class="input" style="max-width: 300px;" type="search" name="q" value="<?= e($search) ?>" placeholder="Search phone, @username, name, ID..." dir="auto">
      <select class="select" style="max-width: 190px;" name="sort">
        <option value="verified_at.desc" <?= $sort === 'verified_at.desc' ? 'selected' : '' ?>>Newest Verified</option>
        <option value="verified_at.asc" <?= $sort === 'verified_at.asc' ? 'selected' : '' ?>>Oldest Verified</option>
        <option value="created_at.desc" <?= $sort === 'created_at.desc' ? 'selected' : '' ?>>Newest Created</option>
        <option value="telegram_id.desc" <?= $sort === 'telegram_id.desc' ? 'selected' : '' ?>>Highest Telegram ID</option>
      </select>
      <button class="btn btn-primary btn-sm" type="submit">Search</button>
      <?php if ($search !== ''): ?>
        <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=users')) ?>">Reset</a>
      <?php endif; ?>
    </form>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Telegram ID</th>
          <th>User</th>
          <th>Username</th>
          <th>Phone (E.164)</th>
          <th>Verified At</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="6" class="kpi-label">No matching users found.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $u): ?>
            <?php
              $tgId = (string)($u['telegram_id'] ?? '');
              $fullName = trim((string)($u['first_name'] ?? '') . ' ' . (string)($u['last_name'] ?? ''));
              $uname = trim((string)($u['username'] ?? ''));
            ?>
            <tr>
              <td class="mono"><?= e($tgId) ?></td>
              <td dir="auto"><?= e($fullName !== '' ? $fullName : '—') ?></td>
              <td class="mono"><?= $uname !== '' ? '@' . e($uname) : '—' ?></td>
              <td class="mono"><?= e((string)($u['phone_number'] ?? '')) ?></td>
              <td class="mono"><?= e(format_timestamp((string)($u['verified_at'] ?? ''), $timezone)) ?></td>
              <td>
                <div class="actions-row">
                  <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=users')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="send_test_video">
                    <input type="hidden" name="telegram_id" value="<?= e($tgId) ?>">
                    <button class="btn btn-sm" type="submit">Send Video</button>
                  </form>
                  <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=users')) ?>" data-confirm="Remove user <?= e($tgId) ?> from Supabase? They will be asked to re-verify on next /start.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="telegram_id" value="<?= e($tgId) ?>">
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

  <div class="pagination">
    <span>Page <?= e((string)$page) ?> of <?= e((string)$totalPages) ?> (<?= e(number_format($total)) ?> total)</span>
    <div class="actions-row">
      <?php if ($page > 1): ?>
        <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=users&q=' . rawurlencode($search) . '&sort=' . rawurlencode($sort) . '&page=' . ($page - 1))) ?>">Previous</a>
      <?php endif; ?>
      <?php if ($page < $totalPages): ?>
        <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=users&q=' . rawurlencode($search) . '&sort=' . rawurlencode($sort) . '&page=' . ($page + 1))) ?>">Next</a>
      <?php endif; ?>
    </div>
  </div>
</section>
