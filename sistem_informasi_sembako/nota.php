<?php
require_once __DIR__ . '/config/app.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$pdo = db();

$stmt = $pdo->prepare("
    SELECT p.*, u.nama_lengkap AS nama_kasir
    FROM penjualan p
    LEFT JOIN users u ON u.id = p.user_id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$sale = $stmt->fetch();

if (!$sale) {
    http_response_code(404);
    exit('Nota transaksi tidak ditemukan.');
}

$stmtDet = $pdo->prepare("SELECT * FROM detail_penjualan WHERE penjualan_id = ? ORDER BY id ASC");
$stmtDet->execute([$id]);
$items = $stmtDet->fetchAll();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Nota <?= e($sale['no_transaksi']) ?> &mdash; <?= e(STORE_NAME) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    body { background: #F1F5F9; font-family: 'Segoe UI', Tahoma, sans-serif; color: #1E293B; }
    .nota-paper {
      max-width: 520px;
      margin: 24px auto;
      background: #fff;
      border-radius: 12px;
      padding: 28px;
      box-shadow: 0 6px 24px rgba(16, 36, 62, 0.08);
    }
    .nota-divider { border-top: 1px dashed #CBD5E1; margin: 14px 0; }
    @media print {
      body { background: #fff; }
      .nota-paper { box-shadow: none; margin: 0; max-width: 100%; padding: 10px; border-radius: 0; }
      .no-print { display: none !important; }
    }
  </style>
</head>
<body>
<div class="nota-paper">
  <div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="riwayat_penjualan.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    <button type="button" class="btn btn-sm btn-success" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak Nota</button>
  </div>

  <div class="text-center mb-3">
    <h5 class="fw-bold mb-1" style="color:#1B365D;"><?= e(STORE_NAME) ?></h5>
    <div class="small text-muted"><?= e(STORE_ADDRESS) ?></div>
    <div class="small text-muted">Telp: <?= e(STORE_PHONE) ?></div>
  </div>

  <div class="nota-divider"></div>

  <div class="row g-1 small mb-2">
    <div class="col-6"><strong>No. Transaksi:</strong><br><?= e($sale['no_transaksi']) ?></div>
    <div class="col-6 text-end"><strong>Tanggal:</strong><br><?= e(tanggal_indo($sale['tanggal_penjualan'], true)) ?></div>
    <div class="col-6 mt-1"><strong>Pembeli:</strong> <?= e($sale['nama_pembeli']) ?></div>
    <div class="col-6 mt-1 text-end"><strong>Kasir:</strong> <?= e($sale['nama_kasir'] ?? '-') ?></div>
  </div>

  <div class="nota-divider"></div>

  <table class="table table-sm table-borderless mb-0 small">
    <thead>
      <tr class="border-bottom text-muted">
        <th>Barang</th>
        <th class="text-center">Qty</th>
        <th class="text-end">Harga</th>
        <th class="text-end">Subtotal</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['nama_barang']) ?></td>
          <td class="text-center"><?= angka($it['jumlah']) ?> <?= e($it['satuan']) ?></td>
          <td class="text-end"><?= rupiah($it['harga_jual']) ?></td>
          <td class="text-end fw-semibold"><?= rupiah($it['subtotal']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="nota-divider"></div>

  <table class="table table-sm table-borderless mb-0 small">
    <tr>
      <td class="fw-bold fs-6" style="color:#1B365D;">TOTAL PEMBAYARAN</td>
      <td class="text-end fw-bold fs-6 text-success"><?= rupiah($sale['total_bayar']) ?></td>
    </tr>
    <tr>
      <td class="text-muted">Metode Pembayaran</td>
      <td class="text-end fw-medium"><?= e($sale['metode_pembayaran']) ?></td>
    </tr>
    <tr>
      <td class="text-muted">Jumlah Dibayar</td>
      <td class="text-end"><?= rupiah($sale['jumlah_bayar']) ?></td>
    </tr>
    <tr>
      <td class="text-muted">Kembalian</td>
      <td class="text-end fw-semibold"><?= rupiah($sale['kembalian']) ?></td>
    </tr>
  </table>

  <?php if (!empty($sale['catatan'])): ?>
    <div class="nota-divider"></div>
    <div class="small text-muted"><strong>Catatan:</strong> <?= e($sale['catatan']) ?></div>
  <?php endif; ?>

  <div class="nota-divider"></div>
  <div class="text-center small text-muted">
    Terima kasih telah berbelanja di <strong><?= e(STORE_NAME) ?></strong>.<br>
    Barang yang sudah dibeli mohon diperiksa kembali.
  </div>
</div>
</body>
</html>
