<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mysql.php';
require_once __DIR__ . '/includes/auth.php';

start_secure_session();
init_i18n();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('index.php');
}

if (!verify_csrf($_POST['_csrf'] ?? null)) {
    flash_set('error', __('auth.invalid_logout'));
    redirect_to('index.php');
}

$config = load_config();
if ($config !== null) {
    try {
        $mysql = TimoMysql::fromConfig($config);
        $admin = resolve_authenticated_admin($mysql);
        if ($admin !== null) {
            $mysql->logAudit((int)$admin['id'], (string)$admin['username'], 'logout', '', [], client_ip());
        }
    } catch (Throwable) {
        // Proceed with session destruction even if logging fails
    }
}

destroy_secure_session();
flash_set('info', __('auth.signed_out'));
redirect_to('login.php');
