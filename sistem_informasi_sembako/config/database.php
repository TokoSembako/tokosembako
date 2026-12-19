<?php
/**
 * Konfigurasi koneksi database MySQL menggunakan PDO
 */

date_default_timezone_set('Asia/Jakarta');

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'db_sembako');
define('DB_USER', 'root');
define('DB_PASS', '');

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Koneksi Database Gagal</title>'
                . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
                . '<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">'
                . '<div class="card shadow-sm border-0 p-4" style="max-width:520px">'
                . '<h5 class="text-danger mb-2">Koneksi Database Gagal</h5>'
                . '<p class="text-muted mb-2">Pastikan layanan MySQL aktif dan database <code>' . htmlspecialchars(DB_NAME) . '</code> telah dibuat dengan mengimpor <code>database/sembako.sql</code> atau menjalankan <code>database/seed.php</code>.</p>'
                . '<small class="text-secondary">' . htmlspecialchars($e->getMessage()) . '</small>'
                . '</div></body></html>';
            exit;
        }
    }
    return $pdo;
}
