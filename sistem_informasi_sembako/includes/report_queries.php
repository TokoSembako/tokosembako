<?php
/**
 * Kumpulan query laporan bersama untuk laporan.php dan laporan_export.php
 * Menjamin angka tampilan layar, cetak/PDF, dan ekspor Excel selalu 100% konsisten.
 */

require_once __DIR__ . '/../config/app.php';

function get_laporan_penjualan(string $start, string $end): array
{
    $stmt = db()->prepare("
        SELECT p.no_transaksi, p.tanggal_penjualan, p.nama_pembeli, p.total_item, p.total_bayar, p.total_modal, p.metode_pembayaran, u.nama_lengkap AS kasir
        FROM penjualan p
        LEFT JOIN users u ON u.id = p.user_id
        WHERE DATE(p.tanggal_penjualan) BETWEEN ? AND ?
        ORDER BY p.tanggal_penjualan DESC, p.id DESC
    ");
    $stmt->execute([$start, $end]);
    return $stmt->fetchAll();
}

function get_laporan_stok(string $start, string $end): array
{
    $pdo = db();
    // Ambil semua barang + mutasi selama periode & setelah periode agar stok awal/akhir akurat secara matematis
    $sql = "
        SELECT
            b.id, b.kode_barang, b.nama_barang, b.satuan, b.stok AS stok_sekarang, b.stok_minimum,
            k.nama_kategori,
            COALESCE(m_in.qty, 0)    AS masuk_periode,
            COALESCE(m_after.qty, 0) AS masuk_setelah,
            COALESCE(k_in.qty, 0)    AS keluar_periode,
            COALESCE(k_after.qty, 0) AS keluar_setelah
        FROM barang b
        LEFT JOIN kategori_barang k ON k.id = b.kategori_id
        LEFT JOIN (
            SELECT dsm.barang_id, SUM(dsm.jumlah) AS qty
            FROM detail_stok_masuk dsm
            INNER JOIN stok_masuk sm ON sm.id = dsm.stok_masuk_id
            WHERE sm.tanggal_pembelian BETWEEN ? AND ?
            GROUP BY dsm.barang_id
        ) m_in ON m_in.barang_id = b.id
        LEFT JOIN (
            SELECT dsm.barang_id, SUM(dsm.jumlah) AS qty
            FROM detail_stok_masuk dsm
            INNER JOIN stok_masuk sm ON sm.id = dsm.stok_masuk_id
            WHERE sm.tanggal_pembelian > ?
            GROUP BY dsm.barang_id
        ) m_after ON m_after.barang_id = b.id
        LEFT JOIN (
            SELECT sk.barang_id, SUM(sk.jumlah) AS qty
            FROM stok_keluar sk
            WHERE sk.tanggal BETWEEN ? AND ?
            GROUP BY sk.barang_id
        ) k_in ON k_in.barang_id = b.id
        LEFT JOIN (
            SELECT sk.barang_id, SUM(sk.jumlah) AS qty
            FROM stok_keluar sk
            WHERE sk.tanggal > ?
            GROUP BY sk.barang_id
        ) k_after ON k_after.barang_id = b.id
        ORDER BY b.kode_barang ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$start, $end, $end, $start, $end, $end]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $stokNow      = (int) $r['stok_sekarang'];
        $masukIn      = (int) $r['masuk_periode'];
        $masukAfter   = (int) $r['masuk_setelah'];
        $keluarIn     = (int) $r['keluar_periode'];
        $keluarAfter  = (int) $r['keluar_setelah'];

        $stokAkhir = max(0, $stokNow - $masukAfter + $keluarAfter);
        $stokAwal  = max(0, $stokAkhir - $masukIn + $keluarIn);

        $r['stok_awal']     = $stokAwal;
        $r['barang_masuk']  = $masukIn;
        $r['barang_keluar'] = $keluarIn;
        $r['stok_akhir']    = $stokAkhir;
    }
    unset($r);
    return $rows;
}

function get_laporan_keuntungan(string $start, string $end): array
{
    $ringkasan = hitung_ringkasan_laba($start, $end);

    // Rincian harian penjualan untuk tabel pendukung
    $stmt = db()->prepare("
        SELECT DATE(tanggal_penjualan) AS tanggal,
               COUNT(*) AS jumlah_transaksi,
               COALESCE(SUM(total_bayar), 0) AS omzet,
               COALESCE(SUM(total_modal), 0) AS modal,
               COALESCE(SUM(total_bayar - total_modal), 0) AS laba_kotor
        FROM penjualan
        WHERE DATE(tanggal_penjualan) BETWEEN ? AND ?
        GROUP BY DATE(tanggal_penjualan)
        ORDER BY tanggal DESC
    ");
    $stmt->execute([$start, $end]);
    $harian = $stmt->fetchAll();

    return ['ringkasan' => $ringkasan, 'harian' => $harian];
}

function get_laporan_pengiriman(string $start, string $end): array
{
    $stmt = db()->prepare("
        SELECT p.no_pengiriman, p.tanggal_pengiriman, p.nama_pembeli, p.alamat_pengiriman,
               p.kendaraan_pengemudi, p.status_pengiriman,
               bp.biaya_bensin, bp.biaya_parkir, bp.biaya_bongkar_muat, bp.biaya_lainnya, bp.total_biaya,
               pj.no_transaksi
        FROM pengiriman p
        INNER JOIN biaya_pengiriman bp ON bp.pengiriman_id = p.id
        LEFT JOIN penjualan pj ON pj.id = p.penjualan_id
        WHERE p.tanggal_pengiriman BETWEEN ? AND ?
        ORDER BY p.tanggal_pengiriman DESC, p.id DESC
    ");
    $stmt->execute([$start, $end]);
    return $stmt->fetchAll();
}

function get_laporan_terlaris(string $start, string $end): array
{
    $stmt = db()->prepare("
        SELECT b.kode_barang, dp.nama_barang, dp.satuan,
               SUM(dp.jumlah) AS jumlah_terjual,
               SUM(dp.subtotal) AS total_omzet,
               SUM(dp.subtotal - dp.subtotal_modal) AS total_laba_kotor
        FROM detail_penjualan dp
        INNER JOIN penjualan p ON p.id = dp.penjualan_id
        LEFT JOIN barang b ON b.id = dp.barang_id
        WHERE DATE(p.tanggal_penjualan) BETWEEN ? AND ?
        GROUP BY dp.barang_id, dp.nama_barang, dp.satuan, b.kode_barang
        ORDER BY jumlah_terjual DESC, total_omzet DESC
    ");
    $stmt->execute([$start, $end]);
    return $stmt->fetchAll();
}
