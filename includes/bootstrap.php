<?php
declare(strict_types=1);

define('TIMO_ADMIN_ROOT', dirname(__DIR__));
define('TIMO_ADMIN_VERSION', '1.5.0');

// Prevent leaking stack traces or DB secrets to the browser on shared hosting.
@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
$storageDir = TIMO_ADMIN_ROOT . '/storage';
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0750, true);
}
if (is_dir($storageDir) && is_writable($storageDir)) {
    @ini_set('error_log', $storageDir . '/php-error.log');
}

// Security headers for every response.
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
}

/**
 * Detect the subdirectory path where /timo-admin/ is mounted.
 * Works identically at root ('') or any subdirectory ('/timo-admin', '/site/timo-admin').
 */
function detect_base_path(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $dir = str_replace('\\', '/', dirname($scriptName));
    if ($dir === '/' || $dir === '.') {
        $cached = '';
    } else {
        $cached = rtrim($dir, '/');
    }
    return $cached;
}

function app_url(string $relative = ''): string
{
    $base = detect_base_path();
    $clean = ltrim($relative, '/');
    if ($clean === '') {
        return $base === '' ? '/' : $base . '/';
    }
    return ($base === '' ? '' : $base) . '/' . $clean;
}

function asset_url(string $relative): string
{
    return app_url($relative) . '?v=' . TIMO_ADMIN_VERSION;
}

function redirect_to(string $relative): never
{
    header('Location: ' . app_url($relative));
    exit;
}

function is_https_request(): bool
{
    $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
    if ($https === 'on' || $https === '1') {
        return true;
    }
    if ((string)($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    $proto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    return $proto === 'https';
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $basePath = detect_base_path();
    $cookiePath = $basePath === '' ? '/' : $basePath . '/';
    $isHttps = is_https_request();

    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    session_name('TIMO_ADMIN_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookiePath,
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function destroy_secure_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'] ?? '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool)($params['secure'] ?? false),
                'httponly' => (bool)($params['httponly'] ?? true),
                'samesite' => (string)($params['samesite'] ?? 'Lax'),
            ]
        );
    }
    session_destroy();
}

function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $submittedToken): bool
{
    start_secure_session();
    $sessionToken = $_SESSION['_csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '' || !is_string($submittedToken) || $submittedToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $submittedToken);
}

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function safe_external_url(?string $url): ?string
{
    $trimmed = trim((string)($url ?? ''));
    if ($trimmed === '') {
        return null;
    }
    if (!preg_match('#^https?://#i', $trimmed)) {
        return null;
    }
    $parsed = parse_url($trimmed);
    if ($parsed === false || empty($parsed['host'])) {
        return null;
    }
    return $trimmed;
}

function csv_safe_cell(mixed $value): string
{
    $str = (string)($value ?? '');
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
        return "'" . $str;
    }
    return $str;
}

function client_ip(): string
{
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    if (filter_var($remote, FILTER_VALIDATE_IP)) {
        return $remote;
    }
    return '0.0.0.0';
}

function config_file_path(): string
{
    return TIMO_ADMIN_ROOT . '/config.php';
}

/**
 * @return array<string, mixed>|null
 */
function load_config(): ?array
{
    $path = config_file_path();
    if (!is_file($path) || !is_readable($path)) {
        return null;
    }
    $loaded = require $path;
    if (!is_array($loaded)) {
        return null;
    }
    return $loaded;
}

/**
 * @param array<string, mixed> $config
 */
function save_config_file(array $config): void
{
    $path = config_file_path();
    $dir = dirname($path);
    $tmp = $dir . '/.config.' . bin2hex(random_bytes(8)) . '.tmp.php';
    $content = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n";
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
        throw new RuntimeException('Unable to write config.php. Check directory write permissions.');
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        throw new RuntimeException('Unable to finalize config.php.');
    }
    @chmod($path, 0600);
}

function mask_secret(string $value): string
{
    $trimmed = trim($value);
    $len = strlen($trimmed);
    if ($len === 0) {
        return function_exists('__') ? __('common.not_set') : 'Not set';
    }
    if ($len <= 10) {
        return str_repeat('*', $len);
    }
    return substr($trimmed, 0, 5) . str_repeat('*', 8) . substr($trimmed, -4);
}

function flash_set(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['_flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * @return array{type: string, message: string}|null
 */
function flash_consume(): ?array
{
    start_secure_session();
    $flash = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    if (!is_array($flash) || empty($flash['message'])) {
        return null;
    }
    return [
        'type' => (string)($flash['type'] ?? 'info'),
        'message' => (string)$flash['message'],
    ];
}

function format_timestamp(?string $iso, string $timezone = 'Asia/Tehran'): string
{
    if ($iso === null || trim($iso) === '') {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($iso);
        $tz = new DateTimeZone($timezone !== '' ? $timezone : 'UTC');
        return $dt->setTimezone($tz)->format('Y-m-d H:i');
    } catch (Throwable) {
        return $iso;
    }
}

require_once __DIR__ . '/i18n.php';
