<?php
declare(strict_types=1);
/** @var array{total: int, active: int, with_tg_id: int} $signalStats */
/** @var array{rows: array<int, array<string, mixed>>, total: int, page: int, per_page: int} $signalMembersPage */
/** @var string $search */
/** @var string $signalStatusFilter */
/** @var string $signalSort */
/** @var string $timezone */
/** @var bool $signalSetupMissing */

$rows = $signalMembersPage['rows'];
$totalFiltered = (int)$signalMembersPage['total'];
$page = (int)$signalMembersPage['page'];
$perPage = (int)$signalMembersPage['per_page'];
$totalPages = max(1, (int)ceil($totalFiltered / max(1, $perPage)));
$copyLabel = __('common.copy');
$copiedLabel = __('common.copied');
$copyIcon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
?>

<?php if ($signalSetupMissing): ?>
  <div class="alert alert-warn">
    <?= e(__('signal_members.setup_missing')) ?>
  </div>
<?php endif; ?>

<section class="kpi-grid kpi-grid-3" aria-label="<?= e(__('signal_members.page_title')) ?>">
  <div class="kpi-card">
    <div class="kpi-top">
      <div class="kpi-label"><?= e(__('signal_members.stat_total')) ?></div>
      <span class="kpi-icon" aria-hidden="true">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      </span>
    </div>
    <div class="kpi-value"><?= e(number_format((int)($signalStats['total'] ?? 0))) ?></div>
    <div class="kpi-hint"><?= e(__('signal_members.list_sub')) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-top">
      <div class="kpi-label"><?= e(__('signal_members.stat_active')) ?></div>
      <span class="kpi-icon" aria-hidden="true">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
      </span>
    </div>
    <div class="kpi-value"><?= e(number_format((int)($signalStats['active'] ?? 0))) ?></div>
    <div class="kpi-hint"><?= e(__('signal_members.filter_active')) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-top">
      <div class="kpi-label"><?= e(__('signal_members.stat_reachable')) ?></div>
      <span class="kpi-icon" aria-hidden="true">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
      </span>
    </div>
    <div class="kpi-value"><?= e(number_format((int)($signalStats['with_tg_id'] ?? 0))) ?></div>
    <div class="kpi-hint"><?= e(__('signal_members.btn_sync_ids')) ?></div>
  </div>
</section>

<div class="two-col">
  <section class="card card-pad">
    <h2 class="card-title"><?= e(__('signal_members.add_title')) ?></h2>
    <p class="card-sub" style="margin-bottom: 16px;"><?= e(__('signal_members.add_sub')) ?></p>

    <form method="post" action="<?= e(app_url('index.php?tab=signal_members')) ?>" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_signal_member">
      <div class="form-group">
        <label class="form-label" for="sig_full_name"><?= e(__('signal_members.full_name')) ?></label>
        <input class="input" id="sig_full_name" name="full_name" type="text" maxlength="120" placeholder="<?= e(__('signal_members.full_name_placeholder')) ?>" dir="auto">
      </div>
      <div class="form-grid">
        <div class="form-group">
          <label class="form-label" for="sig_phone"><?= e(__('signal_members.phone')) ?></label>
          <input class="input mono" dir="ltr" id="sig_phone" name="phone_number" type="text" placeholder="<?= e(__('signal_members.phone_placeholder')) ?>">
        </div>
        <div class="form-group">
          <label class="form-label" for="sig_tg_id"><?= e(__('signal_members.tg_id')) ?></label>
          <input class="input mono" dir="ltr" id="sig_tg_id" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" placeholder="<?= e(__('signal_members.tg_id_placeholder')) ?>">
        </div>
      </div>
      <button class="btn btn-primary" type="submit"><?= e(__('signal_members.btn_add')) ?></button>
    </form>
  </section>

  <section class="card card-pad">
    <h2 class="card-title"><?= e(__('signal_members.bulk_title')) ?></h2>
    <p class="card-sub" style="margin-bottom: 16px;"><?= e(__('signal_members.bulk_sub')) ?></p>

    <form method="post" action="<?= e(app_url('index.php?tab=signal_members')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="import_signal_members">
      <div class="form-group">
        <textarea class="textarea mono" dir="auto" id="sig_bulk_lines" name="bulk_lines" rows="5" required placeholder="<?= e(__('signal_members.bulk_placeholder')) ?>"></textarea>
      </div>
      <button class="btn btn-primary" type="submit"><?= e(__('signal_members.btn_import')) ?></button>
    </form>
  </section>
</div>

<section class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title"><?= e(__('signal_members.list_title', ['count' => number_format($totalFiltered)])) ?></h2>
      <p class="card-sub"><?= e(__('signal_members.list_sub')) ?></p>
    </div>
    <div class="actions-row">
      <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=signal_members')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="sync_signal_member_ids">
        <button class="btn btn-sm" type="submit"><?= e(__('signal_members.btn_sync_ids')) ?></button>
      </form>
      <a class="btn btn-primary btn-sm" href="<?= e(app_url('index.php?tab=signal_send')) ?>"><?= e(__('signal_members.btn_go_send')) ?></a>
      <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=signal_members')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="export_signal_xlsx">
        <button class="btn btn-sm" type="submit"><?= e(__('btn.export_excel')) ?></button>
      </form>
      <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=signal_members')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="export_signal_csv">
        <button class="btn btn-sm" type="submit"><?= e(__('btn.export_csv')) ?></button>
      </form>
    </div>
  </div>

  <div class="toolbar">
    <form class="search-form" method="get" action="<?= e(app_url('index.php')) ?>">
      <input type="hidden" name="tab" value="signal_members">
      <input class="input" id="timo-signal-search" style="max-width: 280px;" type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e(__('signal_members.search_placeholder')) ?>" dir="auto">
      <select class="select" style="max-width: 170px;" name="status">
        <option value="all" <?= $signalStatusFilter === 'all' ? 'selected' : '' ?>><?= e(__('signal_members.filter_all')) ?></option>
        <option value="active" <?= $signalStatusFilter === 'active' ? 'selected' : '' ?>><?= e(__('signal_members.filter_active')) ?></option>
        <option value="paused" <?= $signalStatusFilter === 'paused' ? 'selected' : '' ?>><?= e(__('signal_members.filter_paused')) ?></option>
      </select>
      <select class="select" style="max-width: 185px;" name="sort">
        <option value="created_at.desc" <?= $signalSort === 'created_at.desc' ? 'selected' : '' ?>><?= e(__('signal_members.sort_newest')) ?></option>
        <option value="created_at.asc" <?= $signalSort === 'created_at.asc' ? 'selected' : '' ?>><?= e(__('signal_members.sort_oldest')) ?></option>
        <option value="full_name.asc" <?= $signalSort === 'full_name.asc' ? 'selected' : '' ?>><?= e(__('signal_members.sort_name')) ?></option>
        <option value="telegram_id.desc" <?= $signalSort === 'telegram_id.desc' ? 'selected' : '' ?>><?= e(__('signal_members.sort_tg_id')) ?></option>
      </select>
      <button class="btn btn-primary btn-sm" type="submit"><?= e(__('users.btn_search')) ?></button>
      <?php if ($search !== '' || $signalStatusFilter !== 'all'): ?>
        <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=signal_members')) ?>"><?= e(__('users.btn_reset')) ?></a>
      <?php endif; ?>
    </form>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th><?= e(__('signal_members.col_name')) ?></th>
          <th><?= e(__('signal_members.col_phone')) ?></th>
          <th><?= e(__('signal_members.col_tg_id')) ?></th>
          <th><?= e(__('signal_members.col_status')) ?></th>
          <th><?= e(__('signal_members.col_created')) ?></th>
          <th><?= e(__('signal_members.col_actions')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="6" class="empty-cell"><?= e(__('signal_members.empty')) ?></td></tr>
        <?php else: ?>
          <?php foreach ($rows as $m): ?>
            <?php
              $mid = (int)($m['id'] ?? 0);
              $fullName = trim((string)($m['full_name'] ?? ''));
              $phone = trim((string)($m['phone_number'] ?? ''));
              $tgId = !empty($m['telegram_id']) ? (string)$m['telegram_id'] : '';
              $active = !empty($m['is_active']);
              $editRowId = 'edit-signal-member-' . $mid;
            ?>
            <tr>
              <td dir="auto">
                <div class="cell-primary"><?= e($fullName !== '' ? $fullName : __('common.dash')) ?></div>
              </td>
              <td>
                <?php if ($phone !== ''): ?>
                  <div class="id-copy-cell">
                    <span class="mono" dir="ltr"><?= e($phone) ?></span>
                    <button
                      class="btn btn-xs btn-copy"
                      type="button"
                      data-copy="<?= e($phone) ?>"
                      data-label-default="<?= e($copyLabel) ?>"
                      data-label-copied="<?= e($copiedLabel) ?>"
                    >
                      <?= $copyIcon ?>
                      <span class="copy-text"><?= e($copyLabel) ?></span>
                    </button>
                  </div>
                <?php else: ?>
                  <span class="cell-sub"><?= e(__('common.dash')) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($tgId !== ''): ?>
                  <div class="id-copy-cell">
                    <span class="mono" dir="ltr"><?= e($tgId) ?></span>
                    <button
                      class="btn btn-xs btn-copy"
                      type="button"
                      data-copy="<?= e($tgId) ?>"
                      data-label-default="<?= e($copyLabel) ?>"
                      data-label-copied="<?= e($copiedLabel) ?>"
                    >
                      <?= $copyIcon ?>
                      <span class="copy-text"><?= e($copyLabel) ?></span>
                    </button>
                  </div>
                <?php else: ?>
                  <span class="cell-sub"><?= e(__('signal_members.tg_pending')) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <span class="status-inline <?= $active ? 'status-inline--ok' : 'status-inline--warn' ?>">
                  <span class="status-dot <?= $active ? 'status-dot--ok' : 'status-dot--warn' ?>"></span>
                  <span><?= e($active ? __('common.active') : __('common.paused')) ?></span>
                </span>
              </td>
              <td class="mono" dir="ltr"><?= e(format_timestamp((string)($m['created_at'] ?? ''), $timezone)) ?></td>
              <td>
                <div class="actions-row">
                  <button class="btn btn-sm" type="button" data-toggle-target="<?= e($editRowId) ?>" aria-expanded="false">
                    <?= e(__('common.edit')) ?>
                  </button>
                  <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=signal_members')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_signal_member">
                    <input type="hidden" name="member_id" value="<?= e((string)$mid) ?>">
                    <input type="hidden" name="next_active" value="<?= $active ? '0' : '1' ?>">
                    <button class="btn btn-sm" type="submit"><?= e($active ? __('signal_members.btn_pause') : __('signal_members.btn_enable')) ?></button>
                  </form>
                  <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=signal_members')) ?>" data-confirm="<?= e(__('signal_members.confirm_delete')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_signal_member">
                    <input type="hidden" name="member_id" value="<?= e((string)$mid) ?>">
                    <button class="btn btn-danger btn-sm" type="submit"><?= e(__('common.delete')) ?></button>
                  </form>
                </div>
              </td>
            </tr>
            <tr class="inline-edit-row" id="<?= e($editRowId) ?>" hidden>
              <td colspan="6">
                <form class="inline-edit-panel" method="post" action="<?= e(app_url('index.php?tab=signal_members')) ?>" autocomplete="off">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_signal_member">
                  <input type="hidden" name="member_id" value="<?= e((string)$mid) ?>">
                  <div class="inline-edit-heading"><?= e(__('signal_members.edit_heading')) ?></div>
                  <div class="form-grid">
                    <div class="form-group">
                      <label class="form-label" for="edit_sig_name_<?= e((string)$mid) ?>"><?= e(__('signal_members.full_name')) ?></label>
                      <input class="input" id="edit_sig_name_<?= e((string)$mid) ?>" name="full_name" type="text" maxlength="120" value="<?= e($fullName) ?>" dir="auto">
                    </div>
                    <div class="form-group">
                      <label class="form-label" for="edit_sig_phone_<?= e((string)$mid) ?>"><?= e(__('signal_members.phone')) ?></label>
                      <input class="input mono" dir="ltr" id="edit_sig_phone_<?= e((string)$mid) ?>" name="phone_number" type="text" value="<?= e($phone) ?>" placeholder="<?= e(__('signal_members.phone_placeholder')) ?>">
                    </div>
                    <div class="form-group">
                      <label class="form-label" for="edit_sig_tg_<?= e((string)$mid) ?>"><?= e(__('signal_members.tg_id')) ?></label>
                      <input class="input mono" dir="ltr" id="edit_sig_tg_<?= e((string)$mid) ?>" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" value="<?= e($tgId) ?>" placeholder="<?= e(__('signal_members.tg_id_placeholder')) ?>">
                    </div>
                    <div class="form-group">
                      <label class="form-label" for="edit_sig_status_<?= e((string)$mid) ?>"><?= e(__('signal_members.col_status')) ?></label>
                      <select class="select" id="edit_sig_status_<?= e((string)$mid) ?>" name="is_active">
                        <option value="1" <?= $active ? 'selected' : '' ?>><?= e(__('common.active')) ?></option>
                        <option value="0" <?= !$active ? 'selected' : '' ?>><?= e(__('common.paused')) ?></option>
                      </select>
                    </div>
                  </div>
                  <div class="actions-row">
                    <button class="btn btn-primary btn-sm" type="submit"><?= e(__('common.save')) ?></button>
                    <button class="btn btn-sm" type="button" data-toggle-target="<?= e($editRowId) ?>"><?= e(__('common.cancel')) ?></button>
                  </div>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="pagination">
    <span><?= e(__('signal_members.pagination_summary', ['page' => (string)$page, 'total_pages' => (string)$totalPages, 'total' => number_format($totalFiltered)])) ?></span>
    <div class="actions-row">
      <?php if ($page > 1): ?>
        <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=signal_members&q=' . rawurlencode($search) . '&status=' . rawurlencode($signalStatusFilter) . '&sort=' . rawurlencode($signalSort) . '&page=' . ($page - 1))) ?>"><?= e(__('users.btn_prev')) ?></a>
      <?php endif; ?>
      <?php if ($page < $totalPages): ?>
        <a class="btn btn-sm" href="<?= e(app_url('index.php?tab=signal_members&q=' . rawurlencode($search) . '&status=' . rawurlencode($signalStatusFilter) . '&sort=' . rawurlencode($signalSort) . '&page=' . ($page + 1))) ?>"><?= e(__('users.btn_next')) ?></a>
      <?php endif; ?>
    </div>
  </div>
</section>
