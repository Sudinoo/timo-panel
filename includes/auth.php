<?php
declare(strict_types=1);

/**
 * Resolve the currently signed-in admin row from MySQL or return null.
 *
 * @return array<string, mixed>|null
 */
function resolve_authenticated_admin(TimoMysql $mysql): ?array
{
    start_secure_session();
    $adminId = $_SESSION['timo_admin_id'] ?? null;
    if (!is_int($adminId) && !ctype_digit((string)$adminId)) {
        return null;
    }

    $lastActivity = (int)($_SESSION['timo_last_activity'] ?? 0);
    // 2-hour idle session timeout
    if ($lastActivity > 0 && (time() - $lastActivity) > 7200) {
        destroy_secure_session();
        return null;
    }

    $admin = $mysql->findAdminById((int)$adminId);
    if ($admin === null || empty($admin['is_active'])) {
        destroy_secure_session();
        return null;
    }

    $_SESSION['timo_last_activity'] = time();
    return $admin;
}

/**
 * Enforce authentication on protected admin pages.
 *
 * @return array<string, mixed>
 */
function require_authenticated_admin(TimoMysql $mysql): array
{
    $admin = resolve_authenticated_admin($mysql);
    if ($admin === null) {
        flash_set('info', 'Please sign in to access the Timo Admin Panel.');
        redirect_to('login.php');
    }
    return $admin;
}
