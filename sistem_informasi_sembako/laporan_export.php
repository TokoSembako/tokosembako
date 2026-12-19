<?php
require_once __DIR__ . '/includes/report_queries.php';
require_login();

$format = ($_GET['format'] ?? 'pdf') === 'excel' ? 'excel' : 'pdf';
$jenis  = $_GET['jenis'] ?? 'penjualan';

$allowedJenis = is_admin()
    ? ['penjualan', 'stok', 'keuntungan', 'pengiriman', 'terlaris']
    : ['penjualan', 'stok', 'pengiriman', 'terlaris'];

if (!in_array($jenis, $allowedJenis, true)) {
    http_response_code(403);
    exit('Anda tidak memiliki izin mengakses laporan ini.');
}

$period = resolve_period_filter($_GET);
$titles = [
    'penjualan'  => 'Laporan Penjualan',
    'stok'       => 'Laporan Stok Barang',
    'keuntungan' => 'Laporan Keuntungan & Laba Bersih',
    'pengiriman' => 'Laporan Pengiriman & Biaya Transportasi',
    'terlaris'   => 'Laporan Barang Terlaris',
];
$judul = $titles[$jenis];

if ($jenis === 'penjualan') {
    $data = get_laporan_penjualan($period['start'], $period['end']);
} elseif ($jenis === 'stok') {
    $data = get_laporan_stok($period['start'], $period['end']);
} elseif ($jenis === 'keuntungan') {
    $data = get_laporan_keuntungan($period['start'], $period['end']);
} elseif ($jenis === 'pengiriman') {
    $data = get_laporan_pengiriman($period['start'], $period['end']);
} else {
    $data = get_laporan_terlaris($period['start'], $period['end']);
}

log_activity('EXPORT', 'Laporan', "Mengekspor {$judul} ({$period['label']}) format " . strtoupper($format));

if ($format === 'excel') {
    $filename = 'laporan_' . $jenis . '_' . date('Ymd_His') . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM agar karakter rapi di Excel
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title><?= e($judul) ?> &mdash; <?= e(STORE_NAME) ?></title>
  <?php if ($format === 'pdf'): ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
      body { font-family: 'Segoe UI', Tahoma, sans-serif; color: #1E293B; padding: 24px; background: #F8FAFC; }
      .report-sheet { max-width: 980px; margin: 0 auto; background: #fff; padding: 28px; border-radius: 10px; box-shadow: 0 4px 20px rgba(0,0,0,0.06); }
      .report-header { border-bottom: 2px solid #1B365D; padding-bottom: 12px; margin-bottom: 18px; }
      table th { background: #1B365D !important; color: #fff !important; font-size: 0.82rem; }
      @media print {
        body { background: #fff; padding: 0; }
        .report-sheet { box-shadow: none; padding: 0; max-width: 100%; }
        .no-print { display: none !important; }
      }
    </style>
  <?php else: ?>
    <style>
      table { border-collapse: collapse; width: 100%; }
      th, td { border: 1px solid #999; padding: 6px; font-family: Arial, sans-serif; font-size: 12px; }
      th { background-color: #1B365D; color: #ffffff; }
      .num { text-align: right; }
      .ctr { text-align: center; }
    </style>
  <?php endif; ?>
</head>
<body>
<div class="report-sheet">
  <?php if ($format === 'pdf'): ?>
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
      <a href="laporan.php?jenis=<?= e($jenis) ?>" class="btn btn-sm btn-outline-secondary">&larr; Kembali</a>
      <button type="button" class="btn btn-sm btn-success" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
  <?php endif; ?>

  <div class="report-header">
    <h4 style="margin:0;color:#1B365D;font-weight:700;"><?= e(APP_NAME) ?></h4>
    <div style="font-size:13px;color:#475569;"><?= e(STORE_NAME) ?> &mdash; <?= e(STORE_ADDRESS) ?></div>
    <h5 style="margin:10px 0 2px;font-weight:700;"><?= e($judul) ?></h5>
    <div style="font-size:12px;color:#64748B;">Periode: <strong><?= e($period['label']) ?></strong> | Dicetak: <?= e(tanggal_indo(date('Y-m-d H:i'), true)) ?></div>
  </div>

  <?php if ($jenis === 'penjualan'): ?>
    <table class="table table-bordered table-sm">
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tanggal</th>
          <th>Nama Pembeli</th>
          <th class="ctr text-center">Total Barang</th>
          <th class="num text-end">Total Penjualan</th>
          <th>Metode Pembayaran</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data as $r): ?>
          <tr>
            <td><?= e($r['no_transaksi']) ?></td>
            <td><?= e(tanggal_indo($r['tanggal_penjualan'], true)) ?></td>
            <td><?= e($r['nama_pembeli']) ?></td>
            <td class="ctr text-center"><?= (int)$r['total_item'] ?></td>
            <td class="num text-end"><?= $format === 'excel' ? (float)$r['total_bayar'] : rupiah($r['total_bayar']) ?></td>
            <td><?= e($r['metode_pembayaran']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr style="font-weight:bold;background:#F1F5F9;">
          <td colspan="3">TOTAL (<?= count($data) ?> transaksi)</td>
          <td class="ctr text-center"><?= array_sum(array_column($data, 'total_item')) ?></td>
          <td class="num text-end"><?= $format === 'excel' ? array_sum(array_column($data, 'total_bayar')) : rupiah(array_sum(array_column($data, 'total_bayar'))) ?></td>
          <td></td>
        </tr>
      </tfoot>
    </table>

  <?php elseif ($jenis === 'stok'): ?>
    <table class="table table-bordered table-sm">
      <thead>
        <tr>
          <th>Kode Barang</th>
          <th>Nama Barang</th>
          <th>Satuan</th>
          <th class="ctr text-center">Stok Awal</th>
          <th class="ctr text-center">Barang Masuk</th>
          <th class="ctr text-center">Barang Keluar</th>
          <th class="ctr text-center">Stok Akhir</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data as $r): ?>
          <tr>
            <td><?= e($r['kode_barang']) ?></td>
            <td><?= e($r['nama_barang']) ?></td>
            <td><?= e($r['satuan']) ?></td>
            <td class="ctr text-center"><?= (int)$r['stok_awal'] ?></td>
            <td class="ctr text-center"><?= (int)$r['barang_masuk'] ?></td>
            <td class="ctr text-center"><?= (int)$r['barang_keluar'] ?></td>
            <td class="ctr text-center"><strong><?= (int)$r['stok_akhir'] ?></strong></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

  <?php elseif ($jenis === 'keuntungan'):
    $ring = $data['ringkasan'];
  ?>
    <table class="table table-bordered table-sm mb-4">
      <thead>
        <tr>
          <th>Komponen Perhitungan Keuntungan</th>
          <th class="num text-end">Nominal</th>
        </tr>
      </thead>
      <tbody>
        <tr><td>Total Omzet Penjualan</td><td class="num text-end"><?= $format === 'excel' ? $ring['total_omzet'] : rupiah($ring['total_omzet']) ?></td></tr>
        <tr><td>Total Modal Barang Terjual (HPP)</td><td class="num text-end"><?= $format === 'excel' ? $ring['total_modal'] : rupiah($ring['total_modal']) ?></td></tr>
        <tr style="font-weight:bold;background:#F1F5F9;"><td>Laba Kotor (Omzet - Modal)</td><td class="num text-end"><?= $format === 'excel' ? $ring['laba_kotor'] : rupiah($ring['laba_kotor']) ?></td></tr>
        <tr><td>Biaya Transportasi &amp; Pengiriman</td><td class="num text-end"><?= $format === 'excel' ? $ring['biaya_transportasi'] : rupiah($ring['biaya_transportasi']) ?></td></tr>
        <tr><td>Biaya Operasional Lainnya</td><td class="num text-end"><?= $format === 'excel' ? $ring['biaya_operasional_lain'] : rupiah($ring['biaya_operasional_lain']) ?></td></tr>
        <tr><td>Total Biaya Operasional</td><td class="num text-end"><?= $format === 'excel' ? $ring['total_biaya_operasional'] : rupiah($ring['total_biaya_operasional']) ?></td></tr>
        <tr style="font-weight:bold;background:#E7F5EE;"><td>LABA BERSIH</td><td class="num text-end"><?= $format === 'excel' ? $ring['laba_bersih'] : rupiah($ring['laba_bersih']) ?></td></tr>
      </tbody>
    </table>

  <?php elseif ($jenis === 'pengiriman'): ?>
    <table class="table table-bordered table-sm">
      <thead>
        <tr>
          <th>Tanggal Pengiriman</th>
          <th>No. Pengiriman</th>
          <th>Nama Pembeli</th>
          <th>Alamat</th>
          <th class="num text-end">Biaya Pengiriman</th>
          <th>Status Pengiriman</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data as $r): ?>
          <tr>
            <td><?= e(tanggal_indo($r['tanggal_pengiriman'])) ?></td>
            <td><?= e($r['no_pengiriman']) ?></td>
            <td><?= e($r['nama_pembeli']) ?></td>
            <td><?= e($r['alamat_pengiriman']) ?></td>
            <td class="num text-end"><?= $format === 'excel' ? (float)$r['total_biaya'] : rupiah($r['total_biaya']) ?></td>
            <td><?= e($r['status_pengiriman']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr style="font-weight:bold;background:#F1F5F9;">
          <td colspan="4">TOTAL BIAYA PENGIRIMAN (<?= count($data) ?> pengiriman)</td>
          <td class="num text-end"><?= $format === 'excel' ? array_sum(array_column($data, 'total_biaya')) : rupiah(array_sum(array_column($data, 'total_biaya'))) ?></td>
          <td></td>
        </tr>
      </tfoot>
    </table>

  <?php elseif ($jenis === 'terlaris'): ?>
    <table class="table table-bordered table-sm">
      <thead>
        <tr>
          <th class="ctr text-center">No</th>
          <th>Kode Barang</th>
          <th>Nama Barang</th>
          <th class="ctr text-center">Jumlah Terjual</th>
          <th class="num text-end">Total Omzet per Barang</th>
        </tr>
      </thead>
      <tbody>
        <?php $i = 1; foreach ($data as $r): ?>
          <tr>
            <td class="ctr text-center"><?= $i++ ?></td>
            <td><?= e($r['kode_barang'] ?? '-') ?></td>
            <td><?= e($r['nama_barang']) ?></td>
            <td class="ctr text-center"><?= (int)$r['jumlah_terjual'] ?> <?= e($r['satuan']) ?></td>
            <td class="num text-end"><?= $format === 'excel' ? (float)$r['total_omzet'] : rupiah($r['total_omzet']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
</body>
</html>
