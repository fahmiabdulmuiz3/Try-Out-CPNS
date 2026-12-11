<?php
/**
 * Koneksi Database PDO (Singleton) - CPNS SMART
 */

define('DB_HOST', getenv('CPNS_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('CPNS_DB_PORT') ?: '3306');
define('DB_NAME', getenv('CPNS_DB_NAME') ?: 'cpns_smart_db');
define('DB_USER', getenv('CPNS_DB_USER') ?: 'root');
define('DB_PASS', getenv('CPNS_DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+07:00'",
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        if (PHP_SAPI === 'cli') {
            throw $e;
        }
        http_response_code(500);
        exit('<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Koneksi Database Bermasalah</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head><body class="bg-light d-flex align-items-center justify-content-center vh-100"><div class="card shadow-sm p-4" style="max-width:520px"><h4 class="text-danger mb-2">Koneksi Database Belum Siap</h4><p class="text-muted mb-3">Pastikan layanan MySQL di XAMPP aktif dan database <code>cpns_smart_db</code> telah di-import dari folder <code>database/cpns_smart_db.sql</code>.</p><a href="" class="btn btn-primary btn-sm">Coba Muat Ulang</a></div></body></html>');
    }

    return $pdo;
}
