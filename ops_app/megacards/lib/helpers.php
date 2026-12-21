<?php
declare(strict_types=1);

// The shop runs on the main website's PHP 7.4; these two arrived in PHP 8.
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

if (!function_exists('e')) {
    // Ops defines the same escape helper; this one is only used when running without Ops.
    function e($s): string
    {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

function mc_cfg(string $key)
{
    global $MC_CONFIG;
    return $MC_CONFIG[$key] ?? null;
}

function mc_money(int $pence): string
{
    return '£' . number_format($pence / 100, 2);
}

function mc_session_start(string $name): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name($name);
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'path' => '/',
    ]);
    session_start();
}

function mc_csrf_token(): string
{
    if (empty($_SESSION['mc_csrf'])) {
        $_SESSION['mc_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['mc_csrf'];
}

function mc_csrf_field(): string
{
    return '<input type="hidden" name="_mc" value="' . e(mc_csrf_token()) . '">';
}

function mc_csrf_ok(): bool
{
    $t = $_POST['_mc'] ?? '';
    return is_string($t) && !empty($_SESSION['mc_csrf']) && hash_equals($_SESSION['mc_csrf'], $t);
}

function mc_flash(?string $msg = null, string $type = 'ok'): array
{
    if ($msg !== null) {
        $_SESSION['mc_flash'][] = [$type, $msg];
        return [];
    }
    $f = $_SESSION['mc_flash'] ?? [];
    unset($_SESSION['mc_flash']);
    return $f;
}

function mc_redirect(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

function mc_view(string $name, array $vars = []): string
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require MC_VIEWS . '/' . $name . '.php';
    return (string)ob_get_clean();
}

function mc_post(string $k, string $default = ''): string
{
    $v = $_POST[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function mc_get(string $k, string $default = ''): string
{
    $v = $_GET[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function mc_now(): string
{
    return date('Y-m-d H:i:s');
}

function mc_date(?string $dt, string $fmt = 'D j M, H:i'): string
{
    if (!$dt) {
        return '';
    }
    $t = strtotime($dt);
    return $t ? date($fmt, $t) : '';
}

/** Lower case without accents, so "mbappe" finds "Mbappé" and "odegaard" finds "Ødegaard". */
function mc_fold(string $s): string
{
    $s = mb_strtolower($s, 'UTF-8');
    if (class_exists('Normalizer')) {
        $n = Normalizer::normalize($s, Normalizer::FORM_D);
        if (is_string($n)) {
            $s = (string)preg_replace('/\p{Mn}+/u', '', $n);
        }
    }
    return strtr($s, ['ø' => 'o', 'ı' => 'i', 'ł' => 'l', 'ß' => 'ss', 'đ' => 'd', 'æ' => 'ae', 'œ' => 'oe',
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c', 'š' => 's', 'ž' => 'z', 'č' => 'c', 'ć' => 'c', 'ğ' => 'g', 'ş' => 's', 'ý' => 'y']);
}

function mc_clip(string $s, int $max): string
{
    $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    return mb_substr($s, 0, $max);
}
