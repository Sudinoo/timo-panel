<?php
declare(strict_types=1);

/**
 * Lightweight zero-dependency i18n & theme preference helper.
 * Default language: Persian ('fa') with RTL layout.
 */

const TIMO_SUPPORTED_LANGS = ['fa', 'en'];
const TIMO_DEFAULT_LANG = 'fa';

/**
 * Resolve and persist the active UI language.
 * Priority: ?lang= query param -> $_SESSION['timo_lang'] -> $_COOKIE['timo_lang'] -> 'fa'.
 */
function init_i18n(): string
{
    static $resolved = null;
    if ($resolved !== null) {
        return $resolved;
    }

    start_secure_session();

    $lang = null;
    $fromQuery = isset($_GET['lang']) ? strtolower(trim((string)$_GET['lang'])) : '';
    if (in_array($fromQuery, TIMO_SUPPORTED_LANGS, true)) {
        $lang = $fromQuery;
        $_SESSION['timo_lang'] = $lang;
        $basePath = detect_base_path();
        $cookiePath = $basePath === '' ? '/' : $basePath . '/';
        if (!headers_sent()) {
            setcookie('timo_lang', $lang, [
                'expires' => time() + 31536000,
                'path' => $cookiePath,
                'domain' => '',
                'secure' => is_https_request(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    } elseif (
        isset($_SESSION['timo_lang'])
        && is_string($_SESSION['timo_lang'])
        && in_array($_SESSION['timo_lang'], TIMO_SUPPORTED_LANGS, true)
    ) {
        $lang = $_SESSION['timo_lang'];
    } elseif (
        isset($_COOKIE['timo_lang'])
        && is_string($_COOKIE['timo_lang'])
        && in_array($_COOKIE['timo_lang'], TIMO_SUPPORTED_LANGS, true)
    ) {
        $lang = $_COOKIE['timo_lang'];
        $_SESSION['timo_lang'] = $lang;
    } else {
        $lang = TIMO_DEFAULT_LANG;
    }

    $resolved = $lang;
    return $resolved;
}

function current_lang(): string
{
    return init_i18n();
}

function is_rtl(): bool
{
    return current_lang() === 'fa';
}

function html_dir(): string
{
    return is_rtl() ? 'rtl' : 'ltr';
}

function current_theme(): string
{
    $cookie = isset($_COOKIE['timo_theme']) ? strtolower(trim((string)$_COOKIE['timo_theme'])) : '';
    return $cookie === 'dark' ? 'dark' : 'light';
}

/**
 * @return array<string, string>
 */
function load_lang_messages(string $lang): array
{
    static $cache = [];
    if (isset($cache[$lang])) {
        return $cache[$lang];
    }

    $safeLang = in_array($lang, TIMO_SUPPORTED_LANGS, true) ? $lang : TIMO_DEFAULT_LANG;
    $path = TIMO_ADMIN_ROOT . '/lang/' . $safeLang . '.php';
    if (is_file($path)) {
        $loaded = require $path;
        if (is_array($loaded)) {
            $cache[$lang] = $loaded;
            return $loaded;
        }
    }

    $cache[$lang] = [];
    return [];
}

/**
 * Translate a key with optional {placeholder} substitutions.
 *
 * @param array<string, string|int|float> $params
 */
function __(string $key, array $params = []): string
{
    $lang = current_lang();
    $messages = load_lang_messages($lang);
    $text = $messages[$key] ?? null;

    if ($text === null && $lang !== 'en') {
        $fallback = load_lang_messages('en');
        $text = $fallback[$key] ?? null;
    }

    if ($text === null) {
        $text = $key;
    }

    if (!empty($params)) {
        $replace = [];
        foreach ($params as $k => $v) {
            $replace['{' . $k . '}'] = (string)$v;
        }
        $text = strtr($text, $replace);
    }

    return $text;
}

/**
 * Build a URL to switch language while preserving current query parameters.
 */
function lang_switch_url(string $targetLang): string
{
    $safeLang = in_array($targetLang, TIMO_SUPPORTED_LANGS, true) ? $targetLang : TIMO_DEFAULT_LANG;
    $scriptName = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    $query = $_GET;
    $query['lang'] = $safeLang;
    $qs = http_build_query($query);
    return app_url($scriptName . ($qs !== '' ? '?' . $qs : ''));
}

/**
 * Render the inline theme anti-flash script and metadata for <head>.
 */
function theme_head_script(): string
{
    $basePath = detect_base_path();
    $cookiePath = $basePath === '' ? '/' : $basePath . '/';
    $jsonPath = json_encode($cookiePath, JSON_UNESCAPED_SLASHES);
    return "<script>(function(){try{var t=localStorage.getItem('timo_theme');if(t!=='dark'&&t!=='light'){var m=document.cookie.match(/(?:^|; )timo_theme=(dark|light)/);t=m?m[1]:(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');}document.documentElement.setAttribute('data-theme',t);window.__TIMO_COOKIE_PATH__=" . $jsonPath . ";}catch(e){}})();</script>";
}

/**
 * Render compact language switcher dropdown HTML.
 */
function render_lang_switcher(): string
{
    $lang = current_lang();
    $faUrl = e(lang_switch_url('fa'));
    $enUrl = e(lang_switch_url('en'));
    $label = e(__('header.language'));

    return '<div class="header-control">'
        . '<label class="sr-only" for="timo-lang-select">' . $label . '</label>'
        . '<select id="timo-lang-select" class="select select-compact" aria-label="' . $label . '" data-lang-switcher="1">'
        . '<option value="' . $faUrl . '"' . ($lang === 'fa' ? ' selected' : '') . '>فارسی</option>'
        . '<option value="' . $enUrl . '"' . ($lang === 'en' ? ' selected' : '') . '>English</option>'
        . '</select>'
        . '</div>';
}

/**
 * Render dark/light mode toggle button HTML.
 */
function render_theme_toggle(): string
{
    $darkLabel = e(__('theme.dark'));
    $lightLabel = e(__('theme.light'));
    $ariaLabel = e(__('theme.toggle'));

    return '<button type="button" class="btn btn-sm theme-toggle-btn" id="timo-theme-toggle" '
        . 'aria-label="' . $ariaLabel . '" '
        . 'data-label-dark="' . $darkLabel . '" '
        . 'data-label-light="' . $lightLabel . '">'
        . '<span class="theme-icon theme-icon-sun" aria-hidden="true">'
        . '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
        . '<circle cx="12" cy="12" r="4"></circle>'
        . '<path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"></path>'
        . '</svg></span>'
        . '<span class="theme-icon theme-icon-moon" aria-hidden="true">'
        . '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
        . '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>'
        . '</svg></span>'
        . '<span class="theme-toggle-text">' . $darkLabel . '</span>'
        . '</button>';
}
