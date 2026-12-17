<?php
declare(strict_types=1);
/** @var array<string, mixed> $currentAdmin */
/** @var array<int, array<string, mixed>> $adminsList */
/** @var string $timezone */

$isSuperadmin = (($currentAdmin['role'] ?? '') === 'superadmin');
?>
<div class="two-col">
  <section class="card card-pad">
    <h2 class="card-title">Change Your Password</h2>
    <p class="card-sub" style="margin-bottom: 16px;">Signed in as <strong class="mono"><?= e((string)($currentAdmin['username'] ?? '')) ?></strong> (<?= e((string)($currentAdmin['role'] ?? 'admin')) ?>)</p>

    <form method="post" action="<?= e(app_url('index.php?tab=admins')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <div class="form-group">
        <label class="form-label" for="current_password">Current Password</label>
        <input class="input" id="current_password" name="current_password" type="password" required>
      </div>
      <div class="form-group">
        <label class="form-label" for="new_password">New Password (min 10 chars)</label>
        <input class="input" id="new_password" name="new_password" type="password" required minlength="10">
      </div>
      <div class="form-group">
        <label class="form-label" for="confirm_password">Confirm New Password</label>
        <input class="input" id="confirm_password" name="confirm_password" type="password" required minlength="10">
      </div>
      <button class="btn btn-primary" type="submit">Update Password</button>
    </form>

    <?php if ($isSuperadmin): ?>
      <div class="section-heading" style="margin-top: 26px;">Create New Panel Admin</div>
      <form method="post" action="<?= e(app_url('index.php?tab=admins')) ?>" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_admin">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="new_username">Username</label>
            <input class="input mono" id="new_username" name="username" type="text" required placeholder="operator1">
          </div>
          <div class="form-group">
            <label class="form-label" for="new_display_name">Display Name</label>
            <input class="input" id="new_display_name" name="display_name" type="text" placeholder="Support Team">
          </div>
          <div class="form-group">
            <label class="form-label" for="new_role">Role</label>
            <select class="select" id="new_role" name="role">
              <option value="admin">Admin</option>
              <option value="superadmin">Superadmin</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_init_pw">Password (min 10 chars)</label>
            <input class="input" id="admin_init_pw" name="password" type="password" required minlength="10">
          </div>
        </div>
        <button class="btn" type="submit">Add Admin Account</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Panel Admin Accounts (<?= e((string)count($adminsList)) ?>)</h2>
        <p class="card-sub">Stored securely in MySQL timo_admins</p>
      </div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Username</th>
            <th>Role</th>
            <th>Status</th>
            <th>Last Login</th>
            <?php if ($isSuperadmin): ?>
              <th>Action</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($adminsList as $a): ?>
            <?php
              $aid = (int)($a['id'] ?? 0);
              $isSelf = $aid === (int)($currentAdmin['id'] ?? 0);
              $active = !empty($a['is_active']);
            ?>
            <tr>
              <td>
                <div class="mono" style="font-weight: 600;"><?= e((string)($a['username'] ?? '')) ?></div>
                <div class="kpi-label"><?= e((string)($a['display_name'] ?? '')) ?></div>
              </td>
              <td><span class="tag"><?= e((string)($a['role'] ?? 'admin')) ?></span></td>
              <td>
                <span class="tag <?= $active ? 'tag-ok' : 'tag-warn' ?>">
                  <?= $active ? 'Active' : 'Disabled' ?>
                </span>
              </td>
              <td class="mono"><?= e(format_timestamp((string)($a['last_login_at'] ?? ''), $timezone)) ?></td>
              <?php if ($isSuperadmin): ?>
                <td>
                  <?php if (!$isSelf): ?>
                    <form class="inline-form" method="post" action="<?= e(app_url('index.php?tab=admins')) ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle_admin">
                      <input type="hidden" name="target_admin_id" value="<?= e((string)$aid) ?>">
                      <input type="hidden" name="next_active" value="<?= $active ? '0' : '1' ?>">
                      <button class="btn btn-sm" type="submit"><?= $active ? 'Disable' : 'Enable' ?></button>
                    </form>
                  <?php else: ?>
                    <span class="kpi-label">Current</span>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
