<?php
declare(strict_types=1);
/** @var array<string, mixed> $currentAdmin */
/** @var array<int, array<string, mixed>> $adminsList */
/** @var array<int, array{telegram_id: string, label: string, note: string, added_at: string}> $botAdminsList */
/** @var string $timezone */

$isSuperadmin = (($currentAdmin['role'] ?? '') === 'superadmin');
$currentRoleLabel = __($isSuperadmin ? 'role.superadmin' : 'role.admin');
$copyLabel = __('common.copy');
$copiedLabel = __('common.copied');
$showPwLabel = __('common.show_pw');
$hidePwLabel = __('common.hide_pw');

$eyeIcon = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>';
$copyIcon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
?>

<section class="card" aria-label="<?= e(__('admins.bot_section_title')) ?>">
  <div class="card-header">
    <div>
      <h2 class="card-title"><?= e(__('admins.bot_section_title')) ?> (<?= e((string)count($botAdminsList)) ?>)</h2>
      <p class="card-sub"><?= e(__('admins.bot_section_sub')) ?></p>
    </div>
  </div>

  <?php if ($isSuperadmin): ?>
    <div class="toolbar">
      <form class="bot-admin-add-form" method="post" action="<?= e(app_url('index.php?tab=admins')) ?>" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_bot_admin">
        <div class="form-group">
          <label class="form-label" for="bot_tg_id"><?= e(__('admins.bot_id_label')) ?></label>
          <input class="input mono" dir="ltr" id="bot_tg_id" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" required placeholder="<?= e(__('admins.bot_id_placeholder')) ?>">
        </div>
        <div class="form-group">
          <label class="form-label" for="bot_tg_label"><?= e(__('admins.bot_label')) ?></label>
          <input class="input" id="bot_tg_label" name="label" type="text" maxlength="80" placeholder="<?= e(__('admins.bot_label_placeholder')) ?>">
        </div>
        <div class="form-group">
          <label class="form-label" for="bot_tg_note"><?= e(__('admins.bot_note')) ?></label>
          <input class="input" id="bot_tg_note" name="note" type="text" maxlength="160" placeholder="<?= e(__('admins.bot_note_placeholder')) ?>">
        </div>
        <div class="bot-admin-submit-wrap">
          <button class="btn btn-primary" type="submit"><?= e(__('admins.bot_btn_add')) ?></button>
        </div>
      </form>
    </div>
  <?php else: ?>
    <div class="card-pad" style="padding-bottom: 0;">
      <div class="alert alert-info" style="margin-bottom: 12px;"><?= e(__('admins.readonly_notice')) ?></div>
    </div>
  <?php endif; ?>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th><?= e(__('admins.bot_col_id')) ?></th>
          <th><?= e(__('admins.bot_col_label')) ?></th>
          <th><?= e(__('admins.bot_col_note')) ?></th>
          <th><?= e(__('admins.bot_col_added')) ?></th>
          <?php if ($isSuperadmin): ?>
            <th><?= e(__('admins.col_action')) ?></th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($botAdminsList)): ?>
          <tr>
            <td colspan="<?= $isSuperadmin ? '5' : '4' ?>" class="empty-cell"><?= e(__('admins.bot_empty')) ?></td>
          </tr>
        <?php else: ?>
          <?php foreach ($botAdminsList as $ba): ?>
            <?php
              $baId = $ba['telegram_id'];
              $editRowId = 'edit-bot-admin-' . $baId;
            ?>
            <tr>
              <td>
                <div class="id-copy-cell">
                  <span class="mono cell-primary" dir="ltr"><?= e($baId) ?></span>
                  <button
                    class="btn btn-xs btn-copy"
                    type="button"
                    data-copy="<?= e($baId) ?>"
                    data-label-default="<?= e($copyLabel) ?>"
                    data-label-copied="<?= e($copiedLabel) ?>"
                  >
                    <?= $copyIcon ?>
                    <span class="copy-text"><?= e($copyLabel) ?></span>
                  </button>
                </div>
              </td>
              <td dir="auto"><?= e($ba['label'] !== '' ? $ba['label'] : __('common.dash')) ?></td>
              <td class="cell-sub" style="font-size: 12.5px;" dir="auto"><?= e($ba['note'] !== '' ? $ba['note'] : __('common.dash')) ?></td>
              <td class="mono" dir="ltr"><?= e($ba['added_at'] !== '' ? format_timestamp($ba['added_at'], $timezone) : __('common.dash')) ?></td>
              <?php if ($isSuperadmin): ?>
                <td>
                  <div class="actions-row">
                    <button class="btn btn-sm" type="button" data-toggle-target="<?= e($editRowId) ?>" aria-expanded="false">
                      <?= e(__('admins.btn_edit')) ?>
                    </button>
                    <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=admins')) ?>" data-confirm="<?= e(__('admins.bot_confirm_remove', ['id' => $baId])) ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="remove_bot_admin">
                      <input type="hidden" name="telegram_id" value="<?= e($baId) ?>">
                      <button class="btn btn-danger btn-sm" type="submit"><?= e(__('admins.btn_delete')) ?></button>
                    </form>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
            <?php if ($isSuperadmin): ?>
              <tr class="inline-edit-row" id="<?= e($editRowId) ?>" hidden>
                <td colspan="5">
                  <form class="inline-edit-panel" method="post" action="<?= e(app_url('index.php?tab=admins')) ?>" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_bot_admin">
                    <input type="hidden" name="original_telegram_id" value="<?= e($baId) ?>">
                    <div class="bot-admin-add-form">
                      <div class="form-group">
                        <label class="form-label" for="edit_ba_id_<?= e($baId) ?>"><?= e(__('admins.bot_id_label')) ?></label>
                        <input class="input mono" dir="ltr" id="edit_ba_id_<?= e($baId) ?>" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" required value="<?= e($baId) ?>">
                      </div>
                      <div class="form-group">
                        <label class="form-label" for="edit_ba_label_<?= e($baId) ?>"><?= e(__('admins.bot_label')) ?></label>
                        <input class="input" id="edit_ba_label_<?= e($baId) ?>" name="label" type="text" maxlength="80" value="<?= e($ba['label']) ?>">
                      </div>
                      <div class="form-group">
                        <label class="form-label" for="edit_ba_note_<?= e($baId) ?>"><?= e(__('admins.bot_note')) ?></label>
                        <input class="input" id="edit_ba_note_<?= e($baId) ?>" name="note" type="text" maxlength="160" value="<?= e($ba['note']) ?>">
                      </div>
                      <div class="actions-row">
                        <button class="btn btn-primary btn-sm" type="submit"><?= e(__('common.save')) ?></button>
                        <button class="btn btn-sm" type="button" data-toggle-target="<?= e($editRowId) ?>"><?= e(__('common.cancel')) ?></button>
                      </div>
                    </div>
                  </form>
                </td>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<div class="two-col">
  <section class="card card-pad">
    <h2 class="card-title"><?= e(__('admins.change_pw_title')) ?></h2>
    <p class="card-sub" style="margin-bottom: 16px;">
      <?= e(__('admins.signed_in_as', ['username' => (string)($currentAdmin['username'] ?? ''), 'role' => $currentRoleLabel])) ?>
    </p>

    <form method="post" action="<?= e(app_url('index.php?tab=admins')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <div class="form-group">
        <label class="form-label" for="current_password"><?= e(__('admins.current_pw')) ?></label>
        <div class="pw-field">
          <input class="input" dir="ltr" id="current_password" name="current_password" type="password" required>
          <button class="pw-toggle-btn" type="button" data-pw-toggle="current_password" aria-label="<?= e($showPwLabel) ?>" data-label-show="<?= e($showPwLabel) ?>" data-label-hide="<?= e($hidePwLabel) ?>">
            <?= $eyeIcon ?>
          </button>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="new_password"><?= e(__('admins.new_pw')) ?></label>
        <div class="pw-field">
          <input class="input" dir="ltr" id="new_password" name="new_password" type="password" required minlength="10">
          <button class="pw-toggle-btn" type="button" data-pw-toggle="new_password" aria-label="<?= e($showPwLabel) ?>" data-label-show="<?= e($showPwLabel) ?>" data-label-hide="<?= e($hidePwLabel) ?>">
            <?= $eyeIcon ?>
          </button>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="confirm_password"><?= e(__('admins.confirm_pw')) ?></label>
        <div class="pw-field">
          <input class="input" dir="ltr" id="confirm_password" name="confirm_password" type="password" required minlength="10">
          <button class="pw-toggle-btn" type="button" data-pw-toggle="confirm_password" aria-label="<?= e($showPwLabel) ?>" data-label-show="<?= e($showPwLabel) ?>" data-label-hide="<?= e($hidePwLabel) ?>">
            <?= $eyeIcon ?>
          </button>
        </div>
      </div>
      <button class="btn btn-primary" type="submit"><?= e(__('admins.btn_update_pw')) ?></button>
    </form>

    <?php if ($isSuperadmin): ?>
      <div class="section-heading" style="margin-top: 26px;"><?= e(__('admins.create_heading')) ?></div>
      <form method="post" action="<?= e(app_url('index.php?tab=admins')) ?>" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_admin">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="new_username"><?= e(__('admins.username')) ?></label>
            <input class="input mono" dir="ltr" id="new_username" name="username" type="text" required placeholder="operator1">
          </div>
          <div class="form-group">
            <label class="form-label" for="new_display_name"><?= e(__('admins.display_name')) ?></label>
            <input class="input" id="new_display_name" name="display_name" type="text" placeholder="<?= e(__('admins.display_name_placeholder')) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="new_admin_tg_id"><?= e(__('admins.telegram_id_optional')) ?></label>
            <input class="input mono" dir="ltr" id="new_admin_tg_id" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" placeholder="<?= e(__('admins.telegram_id_placeholder')) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="new_role"><?= e(__('admins.role')) ?></label>
            <select class="select" id="new_role" name="role">
              <option value="admin"><?= e(__('role.admin')) ?></option>
              <option value="superadmin"><?= e(__('role.superadmin')) ?></option>
            </select>
          </div>
          <div class="form-group full">
            <label class="form-label" for="admin_init_pw"><?= e(__('admins.password_min')) ?></label>
            <div class="pw-field">
              <input class="input" dir="ltr" id="admin_init_pw" name="password" type="password" required minlength="10">
              <button class="pw-toggle-btn" type="button" data-pw-toggle="admin_init_pw" aria-label="<?= e($showPwLabel) ?>" data-label-show="<?= e($showPwLabel) ?>" data-label-hide="<?= e($hidePwLabel) ?>">
                <?= $eyeIcon ?>
              </button>
            </div>
          </div>
        </div>
        <div class="form-group" style="margin-bottom: 14px;">
          <label class="checkbox-label">
            <input type="checkbox" name="sync_to_bot" value="1" checked>
            <span><?= e(__('admins.sync_to_bot')) ?></span>
          </label>
        </div>
        <button class="btn btn-primary" type="submit"><?= e(__('admins.btn_add_admin')) ?></button>
      </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title"><?= e(__('admins.list_title', ['count' => (string)count($adminsList)])) ?></h2>
        <p class="card-sub"><?= e(__('admins.list_sub')) ?></p>
      </div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th><?= e(__('admins.col_username')) ?></th>
            <th><?= e(__('admins.col_tg_id')) ?></th>
            <th><?= e(__('admins.col_role')) ?></th>
            <th><?= e(__('admins.col_status')) ?></th>
            <th><?= e(__('admins.col_last_login')) ?></th>
            <?php if ($isSuperadmin): ?>
              <th><?= e(__('admins.col_action')) ?></th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($adminsList as $a): ?>
            <?php
              $aid = (int)($a['id'] ?? 0);
              $uname = (string)($a['username'] ?? '');
              $dname = (string)($a['display_name'] ?? '');
              $tgId = trim((string)($a['telegram_id'] ?? ''));
              $isSelf = $aid === (int)($currentAdmin['id'] ?? 0);
              $active = !empty($a['is_active']);
              $roleVal = (($a['role'] ?? 'admin') === 'superadmin') ? 'superadmin' : 'admin';
              $roleKey = $roleVal === 'superadmin' ? 'role.superadmin' : 'role.admin';
              $editPanelId = 'edit-panel-admin-' . $aid;
            ?>
            <tr>
              <td>
                <div class="cell-primary mono" dir="ltr"><?= e($uname) ?></div>
                <div class="cell-sub"><?= e($dname) ?></div>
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
                  <span class="cell-sub"><?= e(__('common.dash')) ?></span>
                <?php endif; ?>
              </td>
              <td><?= e(__($roleKey)) ?></td>
              <td>
                <span class="status-inline <?= $active ? 'status-inline--ok' : 'status-inline--warn' ?>">
                  <span class="status-dot <?= $active ? 'status-dot--ok' : 'status-dot--warn' ?>"></span>
                  <span><?= e($active ? __('common.active') : __('common.disabled')) ?></span>
                </span>
              </td>
              <td class="mono" dir="ltr"><?= e(format_timestamp((string)($a['last_login_at'] ?? ''), $timezone)) ?></td>
              <?php if ($isSuperadmin): ?>
                <td>
                  <div class="actions-row">
                    <button class="btn btn-sm" type="button" data-toggle-target="<?= e($editPanelId) ?>" aria-expanded="false">
                      <?= e(__('admins.btn_edit')) ?>
                    </button>
                    <?php if (!$isSelf): ?>
                      <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=admins')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_admin">
                        <input type="hidden" name="target_admin_id" value="<?= e((string)$aid) ?>">
                        <input type="hidden" name="next_active" value="<?= $active ? '0' : '1' ?>">
                        <button class="btn btn-sm" type="submit"><?= e($active ? __('admins.btn_disable') : __('admins.btn_enable')) ?></button>
                      </form>
                      <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=admins')) ?>" data-confirm="<?= e(__('admins.confirm_delete', ['username' => $uname])) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_admin">
                        <input type="hidden" name="target_admin_id" value="<?= e((string)$aid) ?>">
                        <button class="btn btn-danger btn-sm" type="submit"><?= e(__('admins.btn_delete')) ?></button>
                      </form>
                    <?php else: ?>
                      <span class="kpi-label"><?= e(__('common.current')) ?></span>
                    <?php endif; ?>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
            <?php if ($isSuperadmin): ?>
              <tr class="inline-edit-row" id="<?= e($editPanelId) ?>" hidden>
                <td colspan="6">
                  <form class="inline-edit-panel" method="post" action="<?= e(app_url('index.php?tab=admins')) ?>" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_admin">
                    <input type="hidden" name="target_admin_id" value="<?= e((string)$aid) ?>">
                    <div class="inline-edit-heading"><?= e(__('admins.edit_title', ['username' => $uname])) ?></div>
                    <div class="form-grid">
                      <div class="form-group">
                        <label class="form-label" for="edit_pa_name_<?= e((string)$aid) ?>"><?= e(__('admins.display_name')) ?></label>
                        <input class="input" id="edit_pa_name_<?= e((string)$aid) ?>" name="display_name" type="text" required value="<?= e($dname) ?>">
                      </div>
                      <div class="form-group">
                        <label class="form-label" for="edit_pa_tg_<?= e((string)$aid) ?>"><?= e(__('admins.telegram_id_optional')) ?></label>
                        <input class="input mono" dir="ltr" id="edit_pa_tg_<?= e((string)$aid) ?>" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" value="<?= e($tgId) ?>" placeholder="<?= e(__('admins.telegram_id_placeholder')) ?>">
                      </div>
                      <div class="form-group">
                        <label class="form-label" for="edit_pa_role_<?= e((string)$aid) ?>"><?= e(__('admins.role')) ?></label>
                        <select class="select" id="edit_pa_role_<?= e((string)$aid) ?>" name="role">
                          <option value="admin" <?= $roleVal === 'admin' ? 'selected' : '' ?>><?= e(__('role.admin')) ?></option>
                          <option value="superadmin" <?= $roleVal === 'superadmin' ? 'selected' : '' ?>><?= e(__('role.superadmin')) ?></option>
                        </select>
                      </div>
                      <div class="form-group">
                        <label class="form-label" for="edit_pa_pw_<?= e((string)$aid) ?>"><?= e(__('admins.edit_new_pw_optional')) ?></label>
                        <div class="pw-field">
                          <input class="input" dir="ltr" id="edit_pa_pw_<?= e((string)$aid) ?>" name="new_password" type="password" minlength="10">
                          <button class="pw-toggle-btn" type="button" data-pw-toggle="edit_pa_pw_<?= e((string)$aid) ?>" aria-label="<?= e($showPwLabel) ?>" data-label-show="<?= e($showPwLabel) ?>" data-label-hide="<?= e($hidePwLabel) ?>">
                            <?= $eyeIcon ?>
                          </button>
                        </div>
                      </div>
                    </div>
                    <div class="actions-row">
                      <button class="btn btn-primary btn-sm" type="submit"><?= e(__('admins.edit_save')) ?></button>
                      <button class="btn btn-sm" type="button" data-toggle-target="<?= e($editPanelId) ?>"><?= e(__('common.cancel')) ?></button>
                    </div>
                  </form>
                </td>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
