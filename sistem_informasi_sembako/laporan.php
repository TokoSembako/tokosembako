<?php
require_once __DIR__ . '/includes/report_queries.php';
require_login();

$pageTitle  = 'Laporan';
$activeMenu = 'laporan';

$allowedJenis = ['penjualan', 'stok', 'pengiriman', 'terlaris'];
if (is_admin()) {
    $allowedJenis = ['penjualan', 'stok', 'keuntungan', 'pengiriman', 'terlaris'];
}

$jenis = $_GET['jenis'] ?? 'penjualan';
if (!in_array($jenis, $allowedJenis, true)) {
    $jenis = 'penjualan';
}

$period = resolve_period_filter($_GET);
$qsBase = http_build_query([
    'jenis'   => $jenis,
    'mode'    => $period['mode'],
    'tanggal' => $period['tanggal'],
    'bulan'   => $period['bulan'],
    'tahun'   => $period['tahun'],
    'dari'    => $period['dari'],
    'sampai'  => $period['sampai'],
]);

$data = [];
if ($jenis === 'penjualan') {
    $data = get_laporan_penjualan($period['start'], $period['end']);
} elseif ($jenis === 'stok') {
    $data = get_laporan_stok($period['start'], $period['end']);
} elseif ($jenis === 'keuntungan') {
    $data = get_laporan_keuntungan($period['start'], $period['end']);
} elseif ($jenis === 'pengiriman') {
    $data = get_laporan_pengiriman($period['start'], $period['end']);
} elseif ($jenis === 'terlaris') {
    $data = get_laporan_terlaris($period['start'], $period['end']);
}

$tabMeta = [
    'penjualan'  => ['label' => 'Laporan Penjualan', 'icon' => 'bi-receipt'],
    'stok'       => ['label' => 'Laporan Stok Barang', 'icon' => 'bi-box-seam'],
    'keuntungan' => ['label' => 'Laporan Keuntungan', 'icon' => 'bi-graph-up-arrow'],
    'pengiriman' => ['label' => 'Laporan Pengiriman', 'icon' => 'bi-truck'],
    'terlaris'   => ['label' => 'Barang Terlaris', 'icon' => 'bi-trophy'],
];

include __DIR__ . '/includes/header.php';
?>

<!-- Tab Jenis Laporan -->
<ul class="nav nav-pills mb-3 gap-2 flex-wrap">
  <?php foreach ($allowedJenis as $jKey):
    $m = $tabMeta[$jKey];
    $linkQs = http_build_query([
        'jenis'   => $jKey,
        'mode'    => $period['mode'],
        'tanggal' => $period['tanggal'],
        'bulan'   => $period['bulan'],
        'tahun'   => $period['tahun'],
        'dari'    => $period['dari'],
        'sampai'  => $period['sampai'],
    ]);
  ?>
    <li class="nav-item">
      <a class="nav-link <?= $jenis === $jKey ? 'active' : 'bg-white border text-dark' ?>"
         style="<?= $jenis === $jKey ? 'background:var(--navy-800);' : '' ?>"
         href="laporan.php?<?= e($linkQs) ?>">
        <i class="bi <?= e($m['icon']) ?> me-1"></i><?= e($m['label']) ?>
      </a>
    </li>
  <?php endforeach; ?>
</ul>

<!-- Filter Periode & Tombol Cetak / Ekspor -->
<div class="card card-clean mb-3">
  <div class="card-body py-3">
    <form method="get" class="row g-2 align-items-end">
      <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
      <div class="col-md-2">
        <label class="form-label small fw-medium mb-1">Mode Filter</label>
        <select name="mode" id="lapMode" class="form-select form-select-sm" onchange="toggleLapInputs()">
          <option value="tanggal" <?= $period['mode'] === 'tanggal' ? 'selected' : '' ?>>Per Tanggal</option>
          <option value="bulan" <?= $period['mode'] === 'bulan' ? 'selected' : '' ?>>Per Bulan</option>
          <option value="tahun" <?= $period['mode'] === 'tahun' ? 'selected' : '' ?>>Per Tahun</option>
          <option value="rentang" <?= $period['mode'] === 'rentang' ? 'selected' : '' ?>>Rentang Tanggal</option>
        </select>
      </div>
      <div class="col-md-3 lap-grp" data-for="tanggal">
        <label class="form-label small fw-medium mb-1">Tanggal</label>
        <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= e($period['tanggal']) ?>">
      </div>
      <div class="col-md-3 lap-grp" data-for="bulan">
        <label class="form-label small fw-medium mb-1">Bulan</label>
        <input type="month" name="bulan" class="form-control form-control-sm" value="<?= e($period['bulan']) ?>">
      </div>
      <div class="col-md-3 lap-grp" data-for="tahun">
        <label class="form-label small fw-medium mb-1">Tahun</label>
        <input type="number" name="tahun" class="form-control form-control-sm" min="2020" max="2035" value="<?= e($period['tahun']) ?>">
      </div>
      <div class="col-md-2 lap-grp" data-for="rentang">
        <label class="form-label small fw-medium mb-1">Dari</label>
        <input type="date" name="dari" class="form-control form-control-sm" value="<?= e($period['dari']) ?>">
      </div>
      <div class="col-md-2 lap-grp" data-for="rentang">
        <label class="form-label small fw-medium mb-1">Sampai</label>
        <input type="date" name="sampai" class="form-control form-control-sm" value="<?= e($period['sampai']) ?>">
      </div>
      <div class="col-md-5 ms-auto d-flex flex-wrap gap-2 justify-content-md-end">
        <button type="submit" class="btn btn-sm btn-navy"><i class="bi bi-funnel me-1"></i>Tampilkan</button>
        <a href="laporan_export.php?format=pdf&amp;<?= e($qsBase) ?>" target="_blank" class="btn btn-sm btn-outline-danger">
          <i class="bi bi-file-earmark-pdf me-1"></i>Cetak / PDF
        </a>
        <a href="laporan_export.php?format=excel&amp;<?= e($qsBase) ?>" class="btn btn-sm btn-emerald">
          <i class="bi bi-file-earmark-excel me-1"></i>Ekspor Excel
        </a>
      </div>
    </form>
  </div>
</div>

<!-- Konten Laporan -->
<div class="card card-clean">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi <?= e($tabMeta[$jenis]['icon']) ?> me-2"></i><?= e($tabMeta[$jenis]['label']) ?></span>
    <span class="small text-muted">Periode: <strong><?= e($period['label']) ?></strong></span>
  </div>

  <?php if ($jenis === 'penjualan'):
    $totBarang = array_sum(array_column($data, 'total_item'));
    $totOmzet  = array_sum(array_column($data, 'total_bayar'));
  ?>
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tanggal</th>
          <th>Nama Pembeli</th>
          <th class="text-center">Total Barang</th>
          <th class="text-end">Total Penjualan</th>
          <th>Metode Pembayaran</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($data)): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada transaksi penjualan pada periode ini.</td></tr>
        <?php else: ?>
          <?php foreach ($data as $r): ?>
            <tr>
              <td class="fw-semibold" style="color:var(--navy-800);"><?= e($r['no_transaksi']) ?></td>
              <td class="small"><?= e(tanggal_indo($r['tanggal_penjualan'], true)) ?></td>
              <td><?= e($r['nama_pembeli']) ?></td>
              <td class="text-center"><?= angka($r['total_item']) ?></td>
              <td class="text-end fw-semibold text-success"><?= rupiah($r['total_bayar']) ?></td>
              <td><span class="badge badge-soft-navy"><?= e($r['metode_pembayaran']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($data)): ?>
      <tfoot class="table-light fw-bold">
        <tr>
          <td colspan="3" class="text-end">TOTAL (<?= count($data) ?> transaksi)</td>
          <td class="text-center"><?= angka($totBarang) ?></td>
          <td class="text-end text-success"><?= rupiah($totOmzet) ?></td>
          <td></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>

  <?php elseif ($jenis === 'stok'): ?>
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>Kode Barang</th>
          <th>Nama Barang</th>
          <th class="text-center">Stok Awal</th>
          <th class="text-center">Barang Masuk</th>
          <th class="text-center">Barang Keluar</th>
          <th class="text-center">Stok Akhir</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($data)): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data barang.</td></tr>
        <?php else: ?>
          <?php foreach ($data as $r): ?>
            <tr>
              <td class="fw-semibold" style="color:var(--navy-800);"><?= e($r['kode_barang']) ?></td>
              <td><?= e($r['nama_barang']) ?> <small class="text-muted">(<?= e($r['satuan']) ?>)</small></td>
              <td class="text-center"><?= angka($r['stok_awal']) ?></td>
              <td class="text-center text-success fw-semibold">+<?= angka($r['barang_masuk']) ?></td>
              <td class="text-center text-danger fw-semibold">-<?= angka($r['barang_keluar']) ?></td>
              <td class="text-center fw-bold"><?= angka($r['stok_akhir']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($data)): ?>
      <tfoot class="table-light fw-bold">
        <tr>
          <td colspan="2" class="text-end">TOTAL</td>
          <td class="text-center"><?= angka(array_sum(array_column($data, 'stok_awal'))) ?></td>
          <td class="text-center text-success">+<?= angka(array_sum(array_column($data, 'barang_masuk'))) ?></td>
          <td class="text-center text-danger">-<?= angka(array_sum(array_column($data, 'barang_keluar'))) ?></td>
          <td class="text-center"><?= angka(array_sum(array_column($data, 'stok_akhir'))) ?></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>

  <?php elseif ($jenis === 'keuntungan'):
    $ring = $data['ringkasan'];
    $harian = $data['harian'];
  ?>
  <div class="card-body">
    <div class="row g-3 mb-4">
      <div class="col-md-4"><div class="p-3 border rounded-3"><div class="small text-muted">Total Omzet</div><div class="h5 fw-bold text-success mb-0"><?= rupiah($ring['total_omzet']) ?></div></div></div>
      <div class="col-md-4"><div class="p-3 border rounded-3"><div class="small text-muted">Total Modal Barang Terjual</div><div class="h5 fw-bold mb-0"><?= rupiah($ring['total_modal']) ?></div></div></div>
      <div class="col-md-4"><div class="p-3 border rounded-3"><div class="small text-muted">Laba Kotor</div><div class="h5 fw-bold mb-0" style="color:var(--navy-800);"><?= rupiah($ring['laba_kotor']) ?></div></div></div>
      <div class="col-md-4"><div class="p-3 border rounded-3"><div class="small text-muted">Biaya Transportasi</div><div class="h5 fw-bold text-warning-emphasis mb-0"><?= rupiah($ring['biaya_transportasi']) ?></div></div></div>
      <div class="col-md-4"><div class="p-3 border rounded-3"><div class="small text-muted">Biaya Operasional Lainnya</div><div class="h5 fw-bold mb-0"><?= rupiah($ring['biaya_operasional_lain']) ?></div></div></div>
      <div class="col-md-4"><div class="p-3 border rounded-3 <?= $ring['laba_bersih'] >= 0 ? 'bg-success-subtle border-success' : 'bg-danger-subtle border-danger' ?>"><div class="small text-muted">Laba Bersih</div><div class="h5 fw-bold <?= $ring['laba_bersih'] >= 0 ? 'text-success' : 'text-danger' ?> mb-0"><?= rupiah($ring['laba_bersih']) ?></div></div></div>
    </div>

    <h6 class="fw-bold mb-2" style="color:var(--navy-800);">Rincian Penjualan Harian pada Periode</h6>
    <div class="table-responsive">
      <table class="table table-clean table-bordered mb-0">
        <thead>
          <tr>
            <th>Tanggal</th>
            <th class="text-center">Jumlah Transaksi</th>
            <th class="text-end">Total Omzet</th>
            <th class="text-end">Total Modal</th>
            <th class="text-end">Laba Kotor</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($harian)): ?>
            <tr><td colspan="5" class="text-center text-muted py-3">Belum ada transaksi pada periode ini.</td></tr>
          <?php else: ?>
            <?php foreach ($harian as $h): ?>
              <tr>
                <td><?= e(tanggal_indo($h['tanggal'])) ?></td>
                <td class="text-center"><?= angka($h['jumlah_transaksi']) ?></td>
                <td class="text-end"><?= rupiah($h['omzet']) ?></td>
                <td class="text-end"><?= rupiah($h['modal']) ?></td>
                <td class="text-end fw-semibold text-success"><?= rupiah($h['laba_kotor']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php elseif ($jenis === 'pengiriman'):
    $totBiaya = array_sum(array_column($data, 'total_biaya'));
  ?>
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>Tanggal Pengiriman</th>
          <th>No. Pengiriman</th>
          <th>Nama Pembeli</th>
          <th>Alamat</th>
          <th class="text-end">Biaya Pengiriman</th>
          <th>Status Pengiriman</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($data)): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data pengiriman pada periode ini.</td></tr>
        <?php else: ?>
          <?php foreach ($data as $r): ?>
            <tr>
              <td class="small"><?= e(tanggal_indo($r['tanggal_pengiriman'])) ?></td>
              <td class="fw-semibold" style="color:var(--navy-800);"><?= e($r['no_pengiriman']) ?></td>
              <td><?= e($r['nama_pembeli']) ?></td>
              <td class="small text-muted"><?= e($r['alamat_pengiriman']) ?></td>
              <td class="text-end fw-semibold"><?= rupiah($r['total_biaya']) ?></td>
              <td>
                <span class="badge <?= $r['status_pengiriman'] === 'Selesai' ? 'badge-soft-success' : ($r['status_pengiriman'] === 'Dalam Pengiriman' ? 'badge-soft-navy' : 'badge-soft-warning') ?>">
                  <?= e($r['status_pengiriman']) ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($data)): ?>
      <tfoot class="table-light fw-bold">
        <tr>
          <td colspan="4" class="text-end">TOTAL BIAYA PENGIRIMAN (<?= count($data) ?> pengiriman)</td>
          <td class="text-end"><?= rupiah($totBiaya) ?></td>
          <td></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>

  <?php elseif ($jenis === 'terlaris'):
    $totQty   = array_sum(array_column($data, 'jumlah_terjual'));
    $totOmzet = array_sum(array_column($data, 'total_omzet'));
  ?>
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th style="width:60px;" class="text-center">#</th>
          <th>Kode</th>
          <th>Nama Barang</th>
          <th class="text-center">Jumlah Terjual</th>
          <th class="text-end">Total Omzet per Barang</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($data)): ?>
          <tr><td colspan="5" class="text-center text-muted py-4">Belum ada penjualan barang pada periode ini.</td></tr>
        <?php else: ?>
          <?php $rank = 1; foreach ($data as $r): ?>
            <tr>
              <td class="text-center fw-bold"><?= $rank++ ?></td>
              <td class="fw-semibold" style="color:var(--navy-800);"><?= e($r['kode_barang'] ?? '-') ?></td>
              <td><?= e($r['nama_barang']) ?></td>
              <td class="text-center fw-semibold"><?= angka($r['jumlah_terjual']) ?> <small class="text-muted"><?= e($r['satuan']) ?></small></td>
              <td class="text-end fw-bold text-success"><?= rupiah($r['total_omzet']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($data)): ?>
      <tfoot class="table-light fw-bold">
        <tr>
          <td colspan="3" class="text-end">TOTAL</td>
          <td class="text-center"><?= angka($totQty) ?></td>
          <td class="text-end text-success"><?= rupiah($totOmzet) ?></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
  <?php endif; ?>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
function toggleLapInputs() {
  const mode = document.getElementById('lapMode').value;
  document.querySelectorAll('.lap-grp').forEach(el => {
    el.style.display = el.dataset.for === mode ? '' : 'none';
  });
}
toggleLapInputs();
</script>
HTML;

include __DIR__ . '/includes/footer.php';
