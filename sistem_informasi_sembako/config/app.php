<?php
/**
 * Helper inti aplikasi: sesi, keamanan CSRF, autentikasi, format, kode otomatis, dan log aktivitas
 */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/database.php';

define('APP_NAME', 'SISTEM INFORMASI PENJUALAN SEMBAKO');
define('APP_SHORT', 'SI Sembako');
define('STORE_NAME', 'Toko Sembako Amanah Sejahtera');
define('STORE_ADDRESS', 'Jl. Raya Gadingrejo No. 22, Pringsewu Indonesia');
define('STORE_PHONE', '0853-7976-3891');

/**
 * Escape HTML untuk mencegah XSS
 */
function e(?string $str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format angka ke Rupiah
 */
function rupiah(float|int|string|null $angka): string
{
    $val = (float) ($angka ?? 0);
    $prefix = $val < 0 ? '-Rp ' : 'Rp ';
    return $prefix . number_format(abs($val), 0, ',', '.');
}

/**
 * Format angka biasa
 */
function angka(float|int|string|null $val): string
{
    return number_format((float) ($val ?? 0), 0, ',', '.');
}

/**
 * Format tanggal ke Bahasa Indonesia
 */
function tanggal_indo(?string $dateStr, bool $withTime = false): string
{
    if (empty($dateStr)) {
        return '-';
    }
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
    ];
    $ts = strtotime($dateStr);
    if (!$ts) {
        return $dateStr;
    }
    $d = date('d', $ts);
    $m = $bulan[(int) date('n', $ts)] ?? date('m', $ts);
    $y = date('Y', $ts);
    $res = "{$d} {$m} {$y}";
    if ($withTime) {
        $res .= ' ' . date('H:i', $ts);
    }
    return $res;
}

/**
 * CSRF Token
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $token)) {
        http_response_code(403);
        set_flash('danger', 'Permintaan tidak valid (token keamanan kedaluwarsa). Silakan ulangi.');
        $back = $_SERVER['HTTP_REFERER'] ?? 'index.php';
        header('Location: ' . $back);
        exit;
    }
}

/**
 * Flash Messages
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

/**
 * Autentikasi & Otorisasi
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user']['id']);
}

function is_admin(): bool
{
    return is_logged_in() && ($_SESSION['user']['role'] ?? '') === 'admin';
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        set_flash('warning', 'Akses ditolak. Menu ini hanya dapat diakses oleh Admin.');
        header('Location: index.php');
        exit;
    }
}

/**
 * Redirect helper
 */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/**
 * Mencatat riwayat aktivitas penting
 */
function log_activity(string $aksi, string $modul, string $deskripsi, ?int $userId = null): void
{
    try {
        $uid = $userId ?? ($_SESSION['user']['id'] ?? null);
        $ip  = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt = db()->prepare("
            INSERT INTO riwayat_aktivitas (user_id, aksi, modul, deskripsi, ip_address)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$uid, $aksi, $modul, $deskripsi, $ip]);
    } catch (Throwable $e) {
        // Jangan menggagalkan aksi utama jika log gagal
    }
}

/**
 * Generator kode otomatis
 */
function generate_kode_barang(): string
{
    $stmt = db()->query("SELECT kode_barang FROM barang WHERE kode_barang LIKE 'BRG-%' ORDER BY id DESC LIMIT 1");
    $last = $stmt->fetchColumn();
    $num = 1;
    if ($last && preg_match('/BRG-(\d+)/', $last, $m)) {
        $num = ((int) $m[1]) + 1;
    }
    // Pastikan unik
    $check = db()->prepare("SELECT COUNT(*) FROM barang WHERE kode_barang = ?");
    do {
        $code = 'BRG-' . str_pad((string) $num, 4, '0', STR_PAD_LEFT);
        $check->execute([$code]);
        $exists = (int) $check->fetchColumn() > 0;
        if ($exists) {
            $num++;
        }
    } while ($exists);
    return $code;
}

function generate_no_dokumen(string $prefix, string $table, string $column, ?string $tanggal = null): string
{
    $datePart = $tanggal ? date('Ymd', strtotime($tanggal)) : date('Ymd');
    $like = "{$prefix}-{$datePart}-%";
    $stmt = db()->prepare("SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$like]);
    $last = $stmt->fetchColumn();
    $seq = 1;
    if ($last && preg_match('/-(\d+)$/', $last, $m)) {
        $seq = ((int) $m[1]) + 1;
    }
    return "{$prefix}-{$datePart}-" . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

/**
 * Hitung ringkasan laba & keuntungan secara konsisten (tanpa penghitungan ganda biaya pengiriman)
 *
 * Rumus:
 * - Total Omzet              = SUM(penjualan.total_bayar)
 * - Modal Barang Terjual     = SUM(penjualan.total_modal) [= SUM(jumlah * harga_modal)]
 * - Laba Kotor               = Total Omzet - Modal Barang Terjual
 * - Biaya Transportasi       = SUM(biaya_pengiriman.total_biaya)
 * - Biaya Operasional Lain   = SUM(biaya_operasional.nominal WHERE pengiriman_id IS NULL)
 * - Total Biaya Operasional  = Biaya Transportasi + Biaya Operasional Lain
 * - Laba Bersih              = Laba Kotor - Total Biaya Operasional
 */
function hitung_ringkasan_laba(?string $startDate = null, ?string $endDate = null): array
{
    $pdo = db();

    $whereSale = '';
    $whereShip = '';
    $whereOps  = 'WHERE pengiriman_id IS NULL';
    $paramsSale = [];
    $paramsShip = [];
    $paramsOps  = [];

    if ($startDate && $endDate) {
        $whereSale = 'WHERE DATE(tanggal_penjualan) BETWEEN ? AND ?';
        $paramsSale = [$startDate, $endDate];

        $whereShip = 'WHERE p.tanggal_pengiriman BETWEEN ? AND ?';
        $paramsShip = [$startDate, $endDate];

        $whereOps = 'WHERE pengiriman_id IS NULL AND tanggal BETWEEN ? AND ?';
        $paramsOps = [$startDate, $endDate];
    }

    $stmtSale = $pdo->prepare("
        SELECT
            COUNT(*) AS total_transaksi,
            COALESCE(SUM(total_bayar), 0) AS total_omzet,
            COALESCE(SUM(total_modal), 0) AS total_modal
        FROM penjualan
        {$whereSale}
    ");
    $stmtSale->execute($paramsSale);
    $sale = $stmtSale->fetch();

    $stmtShip = $pdo->prepare("
        SELECT
            COUNT(p.id) AS total_pengiriman,
            COALESCE(SUM(bp.total_biaya), 0) AS biaya_transportasi
        FROM pengiriman p
        INNER JOIN biaya_pengiriman bp ON bp.pengiriman_id = p.id
        {$whereShip}
    ");
    $stmtShip->execute($paramsShip);
    $ship = $stmtShip->fetch();

    $stmtOps = $pdo->prepare("
        SELECT COALESCE(SUM(nominal), 0) AS biaya_operasional_lain
        FROM biaya_operasional
        {$whereOps}
    ");
    $stmtOps->execute($paramsOps);
    $biayaOpsLain = (float) $stmtOps->fetchColumn();

    $omzet          = (float) ($sale['total_omzet'] ?? 0);
    $modal          = (float) ($sale['total_modal'] ?? 0);
    $labaKotor      = $omzet - $modal;
    $biayaTransport = (float) ($ship['biaya_transportasi'] ?? 0);
    $totalBiayaOps  = $biayaTransport + $biayaOpsLain;
    $labaBersih     = $labaKotor - $totalBiayaOps;

    return [
        'total_transaksi'        => (int) ($sale['total_transaksi'] ?? 0),
        'total_pengiriman'       => (int) ($ship['total_pengiriman'] ?? 0),
        'total_omzet'            => $omzet,
        'total_modal'            => $modal,
        'laba_kotor'             => $labaKotor,
        'biaya_transportasi'     => $biayaTransport,
        'biaya_operasional_lain' => $biayaOpsLain,
        'total_biaya_operasional'=> $totalBiayaOps,
        'laba_bersih'            => $labaBersih,
    ];
}

/**
 * Helper filter periode laporan (tanggal / bulan / tahun / rentang)
 */
function resolve_period_filter(array $get): array
{
    $mode = $get['mode'] ?? 'bulan';
    if (!in_array($mode, ['tanggal', 'bulan', 'tahun', 'rentang'], true)) {
        $mode = 'bulan';
    }

    $tanggal = $get['tanggal'] ?? date('Y-m-d');
    $bulan   = $get['bulan'] ?? date('Y-m');
    $tahun   = $get['tahun'] ?? date('Y');
    $dari    = $get['dari'] ?? date('Y-m-01');
    $sampai  = $get['sampai'] ?? date('Y-m-d');

    switch ($mode) {
        case 'tanggal':
            $start = $tanggal;
            $end   = $tanggal;
            $label = 'Tanggal ' . tanggal_indo($tanggal);
            break;
        case 'tahun':
            $yr = preg_replace('/\D/', '', $tahun) ?: date('Y');
            $start = "{$yr}-01-01";
            $end   = "{$yr}-12-31";
            $label = "Tahun {$yr}";
            break;
        case 'rentang':
            $start = $dari;
            $end   = $sampai;
            $label = tanggal_indo($dari) . ' s/d ' . tanggal_indo($sampai);
            break;
        case 'bulan':
        default:
            $ts = strtotime($bulan . '-01') ?: time();
            $start = date('Y-m-01', $ts);
            $end   = date('Y-m-t', $ts);
            $namaBulan = [
                1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',
                7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'
            ];
            $label = ($namaBulan[(int)date('n', $ts)] ?? date('F', $ts)) . ' ' . date('Y', $ts);
            break;
    }

    return [
        'mode'    => $mode,
        'tanggal' => $tanggal,
        'bulan'   => $bulan,
        'tahun'   => $tahun,
        'dari'    => $dari,
        'sampai'  => $sampai,
        'start'   => $start,
        'end'     => $end,
        'label'   => $label,
    ];
}
