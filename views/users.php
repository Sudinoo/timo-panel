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
      <h2 class="card-title"><?= e(__('users.title', ['count' => number_format($total)])) ?></h2>
      <p class="card-sub"><?= e(__('users.subtitle')) ?></p>
    </div>
    <div class="actions-row">
      <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=users')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="export_xlsx">
        <input type="hidden" name="q" value="<?= e($search) ?>">
        <button class="btn btn-primary btn-sm" type="submit"><?= e(__('btn.export_excel')) ?></button>
      </form>
      <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=users')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="export_csv">
        <input type="hidden" name="q" value="<?= e($search) ?>">
        <button class="btn btn-sm" type="submit"><?= e(__('btn.export_csv')) ?></button>
      </form>
    </div>
  </div>

  <div class="toolbar">
    <form class="search-form" method="get" action="<?= e(app_url('index.php')) ?>">
      <input type="hidden" name="tab" value="users">
      <input class="input" id="timo-users-search" style="max-width: 300px;" type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e(__('users.search_placeholder')) ?>" dir="auto">
      <select class="select" style="max-width: 200px;" name="sort">
        <option value="verified_at.desc" <?= $sort === 'verified_at.desc' ? 'selected' : '' ?>><?= e(__('users.sort_verified_desc')) ?></option>
        <option value="verified_at.asc" <?= $sort === 'verified_at.asc' ? 'selected' : '' ?>><?= e(__('users.sort_verified_asc')) ?></option>
        <option value="created_at.desc" <?= $sort === 'created_at.desc' ? 'selected' : '' ?>><?= e(__('users.sort_created_desc')) ?></option>
        <option value="telegram_id.desc" <?= $sort === 'telegram_id.desc' ? 'selected' : '' ?>><?= e(__('users.sort_tg_id_desc')) ?></option>
      </select>
      <button class="btn btn-primary btn-sm" type="submit"><?= e(__('users.btn_search')) ?></button>
      <?php if ($search !== ''): ?>
        <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=users')) ?>"><?= e(__('users.btn_reset')) ?></a>
      <?php endif; ?>
    </form>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th><?= e(__('users.col_tg_id')) ?></th>
          <th><?= e(__('users.col_name')) ?></th>
          <th><?= e(__('users.col_username')) ?></th>
          <th><?= e(__('users.col_phone')) ?></th>
          <th><?= e(__('users.col_verified_at')) ?></th>
          <th><?= e(__('users.col_actions')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="6" class="empty-cell"><?= e(__('users.empty')) ?></td></tr>
        <?php else: ?>
          <?php foreach ($rows as $u): ?>
            <?php
              $tgId = (string)($u['telegram_id'] ?? '');
              $fullName = trim((string)($u['first_name'] ?? '') . ' ' . (string)($u['last_name'] ?? ''));
              $uname = trim((string)($u['username'] ?? ''));
            ?>
            <tr>
              <td class="mono" dir="ltr"><?= e($tgId) ?></td>
              <td dir="auto"><?= e($fullName !== '' ? $fullName : __('common.dash')) ?></td>
              <td class="mono" dir="ltr"><?= $uname !== '' ? '@' . e($uname) : e(__('common.dash')) ?></td>
              <td class="mono" dir="ltr"><?= e((string)($u['phone_number'] ?? '')) ?></td>
              <td class="mono" dir="ltr"><?= e(format_timestamp((string)($u['verified_at'] ?? ''), $timezone)) ?></td>
              <td>
                <div class="actions-row">
                  <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=users')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="send_test_video">
                    <input type="hidden" name="telegram_id" value="<?= e($tgId) ?>">
                    <button class="btn btn-sm" type="submit"><?= e(__('users.btn_send_video')) ?></button>
                  </form>
                  <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=users')) ?>" data-confirm="<?= e(__('msg.confirm_delete', ['id' => $tgId])) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="telegram_id" value="<?= e($tgId) ?>">
                    <button class="btn btn-danger btn-sm" type="submit"><?= e(__('users.btn_delete')) ?></button>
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
    <span><?= e(__('users.pagination_summary', ['page' => (string)$page, 'total_pages' => (string)$totalPages, 'total' => number_format($total)])) ?></span>
    <div class="actions-row">
      <?php if ($page > 1): ?>
        <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=users&q=' . rawurlencode($search) . '&sort=' . rawurlencode($sort) . '&page=' . ($page - 1))) ?>"><?= e(__('users.btn_prev')) ?></a>
      <?php endif; ?>
      <?php if ($page < $totalPages): ?>
        <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=users&q=' . rawurlencode($search) . '&sort=' . rawurlencode($sort) . '&page=' . ($page + 1))) ?>"><?= e(__('users.btn_next')) ?></a>
      <?php endif; ?>
    </div>
  </div>
</section>
