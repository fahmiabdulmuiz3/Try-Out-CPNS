<?php
/**
 * Konfigurasi Aplikasi CPNS SMART
 */

if (defined('APP_LOADED')) {
    return;
}
define('APP_LOADED', true);

date_default_timezone_set('Asia/Jakarta');

// Deteksi Base URL secara otomatis (mendukung subfolder XAMPP seperti /try_out maupun virtual host root)
if (!defined('BASE_URL')) {
    if (PHP_SAPI === 'cli') {
        define('BASE_URL', 'http://localhost/try_out');
    } else {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
        $scheme = $isHttps ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $appRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: '');
        $subPath = '';
        if ($docRoot !== '' && $appRoot !== '' && stripos($appRoot, $docRoot) === 0) {
            $subPath = rtrim(substr($appRoot, strlen($docRoot)), '/');
        }
        define('BASE_URL', $scheme . '://' . $host . $subPath);
    }
}

define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'CPNS SMART');
define('APP_TAGLINE', 'Persiapkan Dirimu, Raih Kesempatan Menjadi ASN.');
define('UPLOAD_PATH', APP_ROOT . '/public/uploads');

// Konfigurasi Session Aman
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('CPNSSMARTSESSID');
    session_start();
}

// Helper URL
function base_url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return $path === '' ? BASE_URL : BASE_URL . '/' . $path;
}

function asset_url(string $path = ''): string
{
    return base_url('public/' . ltrim($path, '/'));
}
