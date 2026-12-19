<?php
require_once __DIR__ . '/config/app.php';
require_login();

$pageTitle  = 'Dashboard Utama';
$activeMenu = 'dashboard';
$pdo        = db();

// Filter periode dashboard
$periode = $_GET['periode'] ?? 'semua';
if (!in_array($periode, ['semua', 'bulan', 'hari'], true)) {
    $periode = 'semua';
}
$startDate = null;
$endDate   = null;
$periodeLabel = 'Semua Waktu';
if ($periode === 'bulan') {
    $startDate = date('Y-m-01');
    $endDate   = date('Y-m-t');
    $periodeLabel = 'Bulan Ini (' . date('M Y') . ')';
} elseif ($periode === 'hari') {
    $startDate = date('Y-m-d');
    $endDate   = date('Y-m-d');
    $periodeLabel = 'Hari Ini (' . tanggal_indo(date('Y-m-d')) . ')';
}

// Statistik Inventaris
$inv = $pdo->query("
    SELECT COUNT(*) AS total_jenis, COALESCE(SUM(stok), 0) AS total_stok
    FROM barang
")->fetch();

// Statistik Keuangan & Transaksi
$laba = hitung_ringkasan_laba($startDate, $endDate);

// Barang stok hampir habis (stok <= stok_minimum)
$lowStocks = $pdo->query("
    SELECT b.id, b.kode_barang, b.nama_barang, b.satuan, b.stok, b.stok_minimum, k.nama_kategori
    FROM barang b
    LEFT JOIN kategori_barang k ON k.id = b.kategori_id
    WHERE b.stok <= b.stok_minimum
    ORDER BY (b.stok - b.stok_minimum) ASC, b.stok ASC
    LIMIT 10
")->fetchAll();

// Transaksi terbaru
$recentSales = $pdo->query("
    SELECT p.id, p.no_transaksi, p.tanggal_penjualan, p.nama_pembeli, p.total_item, p.total_bayar, p.metode_pembayaran
    FROM penjualan p
    ORDER BY p.tanggal_penjualan DESC, p.id DESC
    LIMIT 6
")->fetchAll();

// Data Grafik 1: Penjualan Harian (14 hari terakhir)
$dailyLabels = [];
$dailyOmzet  = [];
$dailyLaba   = [];
$dailyMap    = [];
$stmtDaily = $pdo->query("
    SELECT DATE(tanggal_penjualan) AS tgl,
           COALESCE(SUM(total_bayar), 0) AS omzet,
           COALESCE(SUM(total_bayar - total_modal), 0) AS laba_kotor
    FROM penjualan
    WHERE DATE(tanggal_penjualan) >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
    GROUP BY DATE(tanggal_penjualan)
");
foreach ($stmtDaily->fetchAll() as $r) {
    $dailyMap[$r['tgl']] = $r;
}
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $dailyLabels[] = date('d M', strtotime($d));
    $dailyOmzet[]  = isset($dailyMap[$d]) ? (float) $dailyMap[$d]['omzet'] : 0;
    $dailyLaba[]   = isset($dailyMap[$d]) ? (float) $dailyMap[$d]['laba_kotor'] : 0;
}

// Data Grafik 2: Penjualan Mingguan (8 minggu terakhir)
$weeklyLabels = [];
$weeklyOmzet  = [];
$weeklyLaba   = [];
for ($w = 7; $w >= 0; $w--) {
    $weekStart = date('Y-m-d', strtotime("monday -{$w} week"));
    $weekEnd   = date('Y-m-d', strtotime($weekStart . ' +6 days'));
    $stmtW = $pdo->prepare("
        SELECT COALESCE(SUM(total_bayar), 0) AS omzet,
               COALESCE(SUM(total_bayar - total_modal), 0) AS laba_kotor
        FROM penjualan
        WHERE DATE(tanggal_penjualan) BETWEEN ? AND ?
    ");
    $stmtW->execute([$weekStart, $weekEnd]);
    $rowW = $stmtW->fetch();
    $weeklyLabels[] = date('d/m', strtotime($weekStart)) . '-' . date('d/m', strtotime($weekEnd));
    $weeklyOmzet[]  = (float) ($rowW['omzet'] ?? 0);
    $weeklyLaba[]   = (float) ($rowW['laba_kotor'] ?? 0);
}

// Data Grafik 3: Penjualan Bulanan (12 bulan terakhir)
$monthlyLabels = [];
$monthlyOmzet  = [];
$monthlyLaba   = [];
$monthlyMap    = [];
$stmtMonthly = $pdo->query("
    SELECT DATE_FORMAT(tanggal_penjualan, '%Y-%m') AS bln,
           COALESCE(SUM(total_bayar), 0) AS omzet,
           COALESCE(SUM(total_bayar - total_modal), 0) AS laba_kotor
    FROM penjualan
    WHERE tanggal_penjualan >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 11 MONTH)
    GROUP BY DATE_FORMAT(tanggal_penjualan, '%Y-%m')
");
foreach ($stmtMonthly->fetchAll() as $r) {
    $monthlyMap[$r['bln']] = $r;
}
$blnShort = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',7=>'Jul',8=>'Agu',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Des'];
for ($m = 11; $m >= 0; $m--) {
    $ts  = strtotime(date('Y-m-01') . " -{$m} months");
    $key = date('Y-m', $ts);
    $monthlyLabels[] = $blnShort[(int) date('n', $ts)] . ' ' . date('y', $ts);
    $monthlyOmzet[]  = isset($monthlyMap[$key]) ? (float) $monthlyMap[$key]['omzet'] : 0;
    $monthlyLaba[]   = isset($monthlyMap[$key]) ? (float) $monthlyMap[$key]['laba_kotor'] : 0;
}

$chartPayload = json_encode([
    'harian'   => ['labels' => $dailyLabels, 'omzet' => $dailyOmzet, 'laba' => $dailyLaba],
    'mingguan' => ['labels' => $weeklyLabels, 'omzet' => $weeklyOmzet, 'laba' => $weeklyLaba],
    'bulanan'  => ['labels' => $monthlyLabels, 'omzet' => $monthlyOmzet, 'laba' => $monthlyLaba],
], JSON_UNESCAPED_UNICODE);

include __DIR__ . '/includes/header.php';
?>

<!-- Hero Banner Dashboard dengan Gambar Sembako & MinyaKita -->
<div class="dashboard-hero mb-4">
  <div>
    <h2 class="dashboard-hero-title"><?= e(STORE_NAME) ?></h2>
    <p class="dashboard-hero-sub">
      Sistem Informasi Penjualan Sembako Modern dan Terintegrasi &bull; Periode: <strong><?= e($periodeLabel) ?></strong>
    </p>
  </div>
  <div class="hero-period-pills d-flex flex-wrap gap-2" role="group" aria-label="Periode">
    <a href="?periode=hari" class="btn <?= $periode === 'hari' ? 'active' : '' ?>">Hari Ini</a>
    <a href="?periode=bulan" class="btn <?= $periode === 'bulan' ? 'active' : '' ?>">Bulan Ini</a>
    <a href="?periode=semua" class="btn <?= $periode === 'semua' ? 'active' : '' ?>">Semua Waktu</a>
  </div>
</div>

<!-- Kartu Statistik Utama Berwarna -->
<div class="row g-3 mb-4">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card-color bg-grad-blue">
      <div>
        <div class="stat-label">Total Jenis Barang</div>
        <div class="stat-value"><?= angka($inv['total_jenis']) ?></div>
        <div class="stat-sub">Produk sembako terdaftar</div>
      </div>
      <div class="stat-watermark"><i class="bi bi-box-seam"></i></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card-color bg-grad-green">
      <div>
        <div class="stat-label">Total Stok Barang</div>
        <div class="stat-value"><?= angka($inv['total_stok']) ?></div>
        <div class="stat-sub"><?= count($lowStocks) > 0 ? count($lowStocks) . ' barang stok menipis' : 'Semua stok aman' ?></div>
      </div>
      <div class="stat-watermark"><i class="bi bi-layers"></i></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card-color bg-grad-amber">
      <div>
        <div class="stat-label">Total Transaksi Penjualan</div>
        <div class="stat-value"><?= angka($laba['total_transaksi']) ?></div>
        <div class="stat-sub"><?= angka($laba['total_pengiriman']) ?> pengiriman tercatat</div>
      </div>
      <div class="stat-watermark"><i class="bi bi-cart-check"></i></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card-color bg-grad-red">
      <div>
        <div class="stat-label">Total Omzet Penjualan</div>
        <div class="stat-value"><?= rupiah($laba['total_omzet']) ?></div>
        <div class="stat-sub">Pendapatan kotor penjualan</div>
      </div>
      <div class="stat-watermark"><i class="bi bi-cash-stack"></i></div>
    </div>
  </div>

  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card-color bg-grad-navy">
      <div>
        <div class="stat-label">Modal Barang Terjual</div>
        <div class="stat-value"><?= rupiah($laba['total_modal']) ?></div>
        <div class="stat-sub">Laba kotor: <?= rupiah($laba['laba_kotor']) ?></div>
      </div>
      <div class="stat-watermark"><i class="bi bi-tag"></i></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card-color bg-grad-cyan">
      <div>
        <div class="stat-label">Total Biaya Transportasi</div>
        <div class="stat-value"><?= rupiah($laba['biaya_transportasi']) ?></div>
        <div class="stat-sub">Bensin, parkir, bongkar muat</div>
      </div>
      <div class="stat-watermark"><i class="bi bi-truck"></i></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card-color bg-grad-purple">
      <div>
        <div class="stat-label">Biaya Operasional Lainnya</div>
        <div class="stat-value"><?= rupiah($laba['biaya_operasional_lain']) ?></div>
        <div class="stat-sub">Total biaya ops: <?= rupiah($laba['total_biaya_operasional']) ?></div>
      </div>
      <div class="stat-watermark"><i class="bi bi-wallet2"></i></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card-color <?= $laba['laba_bersih'] >= 0 ? 'bg-grad-emerald' : 'bg-grad-red' ?>">
      <div>
        <div class="stat-label">Total Keuntungan Bersih</div>
        <div class="stat-value"><?= rupiah($laba['laba_bersih']) ?></div>
        <div class="stat-sub">Laba kotor &minus; biaya operasional</div>
      </div>
      <div class="stat-watermark"><i class="bi bi-graph-up-arrow"></i></div>
    </div>
  </div>
</div>

<!-- Grafik Penjualan + Peringatan Stok Menipis -->
<div class="row g-3 mb-4">
  <div class="col-12 col-lg-8">
    <div class="card card-clean h-100">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-bar-chart-line me-2"></i>Grafik Penjualan</span>
        <div class="btn-group btn-group-sm" id="chartModeGroup">
          <button type="button" class="btn btn-navy active" data-mode="harian">Harian</button>
          <button type="button" class="btn btn-outline-secondary" data-mode="mingguan">Mingguan</button>
          <button type="button" class="btn btn-outline-secondary" data-mode="bulanan">Bulanan</button>
        </div>
      </div>
      <div class="card-body">
        <div style="position:relative; height:310px;">
          <canvas id="salesChart"></canvas>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-4">
    <div class="card card-clean h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-exclamation-triangle text-warning me-2"></i>Stok Hampir Habis</span>
        <a href="stok.php" class="btn btn-sm btn-outline-navy py-0 px-2">Restok</a>
      </div>
      <div class="card-body p-0">
        <?php if (empty($lowStocks)): ?>
          <div class="p-4 text-center text-muted">
            <i class="bi bi-check-circle text-success fs-2 d-block mb-2"></i>
            <div class="fw-medium text-dark">Semua stok barang aman</div>
            <small>Tidak ada barang yang berada di bawah stok minimum.</small>
          </div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($lowStocks as $ls): ?>
              <div class="list-group-item d-flex justify-content-between align-items-center px-3 py-2">
                <div class="text-truncate me-2">
                  <div class="fw-semibold small text-truncate"><?= e($ls['nama_barang']) ?></div>
                  <div class="text-muted" style="font-size:0.75rem;">
                    <?= e($ls['kode_barang']) ?> &bull; Min: <?= angka($ls['stok_minimum']) ?> <?= e($ls['satuan']) ?>
                  </div>
                </div>
                <span class="badge <?= $ls['stok'] == 0 ? 'badge-soft-danger' : 'badge-soft-warning' ?> rounded-pill">
                  <?= angka($ls['stok']) ?> <?= e($ls['satuan']) ?>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Transaksi Terbaru -->
<div class="card card-clean">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-clock-history me-2"></i>Transaksi Penjualan Terbaru</span>
    <a href="riwayat_penjualan.php" class="btn btn-sm btn-outline-navy">Lihat Semua</a>
  </div>
  <div class="table-responsive">
    <table class="table table-clean mb-0">
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tanggal</th>
          <th>Pembeli</th>
          <th class="text-center">Jumlah Item</th>
          <th>Metode</th>
          <th class="text-end">Total Bayar</th>
          <th class="text-center">Nota</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recentSales)): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">Belum ada transaksi penjualan.</td></tr>
        <?php else: ?>
          <?php foreach ($recentSales as $s): ?>
            <tr>
              <td class="fw-semibold" style="color:var(--navy-800);"><?= e($s['no_transaksi']) ?></td>
              <td><?= e(tanggal_indo($s['tanggal_penjualan'], true)) ?></td>
              <td><?= e($s['nama_pembeli']) ?></td>
              <td class="text-center"><?= angka($s['total_item']) ?></td>
              <td><span class="badge badge-soft-navy"><?= e($s['metode_pembayaran']) ?></span></td>
              <td class="text-end fw-semibold text-success"><?= rupiah($s['total_bayar']) ?></td>
              <td class="text-center">
                <a href="nota.php?id=<?= (int)$s['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Cetak Nota">
                  <i class="bi bi-printer"></i>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php
$extraScripts = <<<HTML
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const chartData = {$chartPayload};
const ctx = document.getElementById('salesChart').getContext('2d');

const salesChart = new Chart(ctx, {
  type: 'bar',
  data: {
    labels: chartData.harian.labels,
    datasets: [
      {
        label: 'Omzet Penjualan',
        data: chartData.harian.omzet,
        backgroundColor: 'rgba(27, 54, 93, 0.85)',
        borderRadius: 6,
        maxBarThickness: 34
      },
      {
        label: 'Laba Kotor',
        data: chartData.harian.laba,
        backgroundColor: 'rgba(25, 135, 84, 0.85)',
        borderRadius: 6,
        maxBarThickness: 34
      }
    ]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: {
      legend: { position: 'top', labels: { usePointStyle: true, boxWidth: 8 } },
      tooltip: {
        callbacks: {
          label: (ctx) => ctx.dataset.label + ': ' + formatRupiah(ctx.parsed.y)
        }
      }
    },
    scales: {
      y: {
        beginAtZero: true,
        ticks: {
          callback: (val) => 'Rp ' + Number(val).toLocaleString('id-ID')
        },
        grid: { color: '#F1F5F9' }
      },
      x: { grid: { display: false } }
    }
  }
});

document.querySelectorAll('#chartModeGroup button').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('#chartModeGroup button').forEach(b => {
      b.classList.remove('btn-navy', 'active');
      b.classList.add('btn-outline-secondary');
    });
    btn.classList.remove('btn-outline-secondary');
    btn.classList.add('btn-navy', 'active');

    const mode = btn.dataset.mode;
    salesChart.data.labels = chartData[mode].labels;
    salesChart.data.datasets[0].data = chartData[mode].omzet;
    salesChart.data.datasets[1].data = chartData[mode].laba;
    salesChart.update();
  });
});
</script>
HTML;

include __DIR__ . '/includes/footer.php';
