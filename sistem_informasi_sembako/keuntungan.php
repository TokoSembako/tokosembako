<?php
require_once __DIR__ . '/config/app.php';
require_admin();

$pageTitle  = 'Perhitungan Laba & Biaya Operasional';
$activeMenu = 'keuntungan';
$pdo        = db();

// Proses CRUD Biaya Operasional Lainnya (non-transportasi)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_ops') {
        $id       = (int) ($_POST['id'] ?? 0);
        $tanggal  = trim((string) ($_POST['tanggal'] ?? date('Y-m-d')));
        $kategori = trim((string) ($_POST['kategori_biaya'] ?? ''));
        $desk     = trim((string) ($_POST['deskripsi'] ?? ''));
        $nominal  = max(0, (float) ($_POST['nominal'] ?? 0));

        if ($kategori === '' || $desk === '' || $nominal <= 0) {
            set_flash('danger', 'Kategori biaya, deskripsi, dan nominal (> 0) wajib diisi.');
            redirect('keuntungan.php');
        }

        // Pengingat agar biaya transportasi tetap dicatat di menu Pengiriman (mencegah penghitungan ganda)
        if ($id > 0) {
            $pdo->prepare("UPDATE biaya_operasional SET tanggal = ?, kategori_biaya = ?, deskripsi = ?, nominal = ? WHERE id = ? AND pengiriman_id IS NULL")
                ->execute([$tanggal, $kategori, $desk, $nominal, $id]);
            log_activity('UPDATE', 'Biaya Operasional', "Memperbarui biaya operasional #{$id}: {$kategori} (" . rupiah($nominal) . ")");
            set_flash('success', 'Biaya operasional berhasil diperbarui.');
        } else {
            $pdo->prepare("INSERT INTO biaya_operasional (tanggal, kategori_biaya, deskripsi, nominal, pengiriman_id, user_id) VALUES (?, ?, ?, ?, NULL, ?)")
                ->execute([$tanggal, $kategori, $desk, $nominal, current_user()['id']]);
            log_activity('CREATE', 'Biaya Operasional', "Menambahkan biaya operasional {$kategori}: {$desk} (" . rupiah($nominal) . ")");
            set_flash('success', 'Biaya operasional berhasil ditambahkan.');
        }
        redirect('keuntungan.php');
    }

    if ($action === 'delete_ops') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM biaya_operasional WHERE id = ?")->execute([$id]);
        log_activity('DELETE', 'Biaya Operasional', "Menghapus biaya operasional ID #{$id}");
        set_flash('success', 'Biaya operasional berhasil dihapus.');
        redirect('keuntungan.php');
    }
}

$period = resolve_period_filter($_GET);
$laba   = hitung_ringkasan_laba($period['start'], $period['end']);

// Daftar biaya operasional lainnya pada periode terpilih
$stmtOps = $pdo->prepare("
    SELECT bo.*, u.nama_lengkap AS nama_user
    FROM biaya_operasional bo
    LEFT JOIN users u ON u.id = bo.user_id
    WHERE bo.pengiriman_id IS NULL AND bo.tanggal BETWEEN ? AND ?
    ORDER BY bo.tanggal DESC, bo.id DESC
");
$stmtOps->execute([$period['start'], $period['end']]);
$opsList = $stmtOps->fetchAll();

$marginKotor  = $laba['total_omzet'] > 0 ? ($laba['laba_kotor'] / $laba['total_omzet']) * 100 : 0;
$marginBersih = $laba['total_omzet'] > 0 ? ($laba['laba_bersih'] / $laba['total_omzet']) * 100 : 0;

$kategoriOps = ['Listrik & Air', 'Gaji Karyawan', 'Sewa Tempat', 'Kemasan & Plastik', 'Kebersihan & Keamanan', 'Perawatan Toko', 'Lainnya'];

include __DIR__ . '/includes/header.php';
?>

<!-- Filter Periode -->
<div class="card card-clean mb-3">
  <div class="card-body py-3">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label small fw-medium mb-1">Filter Berdasarkan</label>
        <select name="mode" id="filterMode" class="form-select form-select-sm" onchange="toggleFilterInputs()">
          <option value="tanggal" <?= $period['mode'] === 'tanggal' ? 'selected' : '' ?>>Per Tanggal</option>
          <option value="bulan" <?= $period['mode'] === 'bulan' ? 'selected' : '' ?>>Per Bulan</option>
          <option value="tahun" <?= $period['mode'] === 'tahun' ? 'selected' : '' ?>>Per Tahun</option>
          <option value="rentang" <?= $period['mode'] === 'rentang' ? 'selected' : '' ?>>Rentang Tanggal</option>
        </select>
      </div>
      <div class="col-md-3 filter-grp" data-for="tanggal">
        <label class="form-label small fw-medium mb-1">Tanggal</label>
        <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= e($period['tanggal']) ?>">
      </div>
      <div class="col-md-3 filter-grp" data-for="bulan">
        <label class="form-label small fw-medium mb-1">Bulan</label>
        <input type="month" name="bulan" class="form-control form-control-sm" value="<?= e($period['bulan']) ?>">
      </div>
      <div class="col-md-3 filter-grp" data-for="tahun">
        <label class="form-label small fw-medium mb-1">Tahun</label>
        <input type="number" name="tahun" class="form-control form-control-sm" min="2020" max="2035" value="<?= e($period['tahun']) ?>">
      </div>
      <div class="col-md-2 filter-grp" data-for="rentang">
        <label class="form-label small fw-medium mb-1">Dari</label>
        <input type="date" name="dari" class="form-control form-control-sm" value="<?= e($period['dari']) ?>">
      </div>
      <div class="col-md-2 filter-grp" data-for="rentang">
        <label class="form-label small fw-medium mb-1">Sampai</label>
        <input type="date" name="sampai" class="form-control form-control-sm" value="<?= e($period['sampai']) ?>">
      </div>
      <div class="col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-sm btn-navy"><i class="bi bi-funnel me-1"></i>Terapkan</button>
        <a href="laporan.php?jenis=keuntungan&mode=<?= e($period['mode']) ?>&tanggal=<?= e($period['tanggal']) ?>&bulan=<?= e($period['bulan']) ?>&tahun=<?= e($period['tahun']) ?>&dari=<?= e($period['dari']) ?>&sampai=<?= e($period['sampai']) ?>" class="btn btn-sm btn-outline-success">
          <i class="bi bi-printer me-1"></i>Laporan
        </a>
      </div>
    </form>
  </div>
</div>

<!-- 6 Kartu Metrik Laba + Keuntungan Bersih -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Total Omzet Penjualan</div>
        <div class="stat-value text-success"><?= rupiah($laba['total_omzet']) ?></div>
        <div class="stat-sub"><?= angka($laba['total_transaksi']) ?> transaksi &bull; <?= e($period['label']) ?></div>
      </div>
      <div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Total Modal Barang Terjual</div>
        <div class="stat-value"><?= rupiah($laba['total_modal']) ?></div>
        <div class="stat-sub">Jumlah terjual &times; harga modal</div>
      </div>
      <div class="stat-icon navy"><i class="bi bi-box2"></i></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Laba Kotor (Omzet &minus; Modal)</div>
        <div class="stat-value" style="color:var(--navy-800);"><?= rupiah($laba['laba_kotor']) ?></div>
        <div class="stat-sub">Margin kotor: <?= number_format($marginKotor, 1, ',', '.') ?>%</div>
      </div>
      <div class="stat-icon navy"><i class="bi bi-bar-chart"></i></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Biaya Transportasi</div>
        <div class="stat-value text-warning-emphasis"><?= rupiah($laba['biaya_transportasi']) ?></div>
        <div class="stat-sub">Dari <?= angka($laba['total_pengiriman']) ?> pengiriman tercatat</div>
      </div>
      <div class="stat-icon amber"><i class="bi bi-truck"></i></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Biaya Operasional Lainnya</div>
        <div class="stat-value"><?= rupiah($laba['biaya_operasional_lain']) ?></div>
        <div class="stat-sub">Total biaya operasional: <?= rupiah($laba['total_biaya_operasional']) ?></div>
      </div>
      <div class="stat-icon navy"><i class="bi bi-receipt"></i></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-4">
    <div class="stat-card" style="border-left: 5px solid <?= $laba['laba_bersih'] >= 0 ? 'var(--green-600)' : '#DC2626' ?>;">
      <div>
        <div class="stat-label">Laba Bersih</div>
        <div class="stat-value <?= $laba['laba_bersih'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= rupiah($laba['laba_bersih']) ?></div>
        <div class="stat-sub">Margin bersih: <?= number_format($marginBersih, 1, ',', '.') ?>%</div>
      </div>
      <div class="stat-icon <?= $laba['laba_bersih'] >= 0 ? 'green' : 'red' ?>"><i class="bi bi-graph-up-arrow"></i></div>
    </div>
  </div>
</div>

<div class="row g-3">
  <!-- Ringkasan Rumus Laba Rugi -->
  <div class="col-lg-5">
    <div class="card card-clean mb-3">
      <div class="card-header"><i class="bi bi-calculator me-2"></i>Rincian Perhitungan Laba (<?= e($period['label']) ?>)</div>
      <div class="card-body">
        <table class="table table-sm mb-3">
          <tr>
            <td>Total Omzet Penjualan</td>
            <td class="text-end fw-semibold"><?= rupiah($laba['total_omzet']) ?></td>
          </tr>
          <tr>
            <td>Modal Barang Terjual (HPP)</td>
            <td class="text-end text-danger">(&minus; <?= rupiah($laba['total_modal']) ?>)</td>
          </tr>
          <tr class="table-light fw-bold">
            <td>Laba Kotor</td>
            <td class="text-end" style="color:var(--navy-800);"><?= rupiah($laba['laba_kotor']) ?></td>
          </tr>
          <tr>
            <td>Biaya Transportasi &amp; Pengiriman</td>
            <td class="text-end text-danger">(&minus; <?= rupiah($laba['biaya_transportasi']) ?>)</td>
          </tr>
          <tr>
            <td>Biaya Operasional Lainnya</td>
            <td class="text-end text-danger">(&minus; <?= rupiah($laba['biaya_operasional_lain']) ?>)</td>
          </tr>
          <tr class="table-light">
            <td class="fw-semibold">Total Biaya Operasional</td>
            <td class="text-end fw-semibold text-danger">(&minus; <?= rupiah($laba['total_biaya_operasional']) ?>)</td>
          </tr>
          <tr class="<?= $laba['laba_bersih'] >= 0 ? 'table-success' : 'table-danger' ?> fw-bold fs-6">
            <td>LABA BERSIH</td>
            <td class="text-end"><?= rupiah($laba['laba_bersih']) ?></td>
          </tr>
        </table>
        <div class="alert alert-light border small mb-0">
          <i class="bi bi-shield-check text-success me-1"></i>
          <strong>Perlindungan Anti-Hitung Ganda:</strong> Biaya pengiriman dihitung tepat satu kali dari modul <em>Pengiriman &amp; Transportasi</em> dan terpisah dari daftar <em>Biaya Operasional Lainnya</em> di sebelah kanan.
        </div>
      </div>
    </div>
  </div>

  <!-- Form + Tabel Biaya Operasional Lainnya -->
  <div class="col-lg-7">
    <div class="card card-clean mb-3">
      <div class="card-header" id="opsFormTitle"><i class="bi bi-plus-circle text-success me-2"></i>Catat Biaya Operasional Lainnya (Non-Transportasi)</div>
      <div class="card-body">
        <form method="post" class="row g-2 align-items-end">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_ops">
          <input type="hidden" name="id" id="opsId" value="0">
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">Tanggal</label>
            <input type="date" name="tanggal" id="opsTanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium mb-1">Kategori Biaya</label>
            <select name="kategori_biaya" id="opsKategori" class="form-select form-select-sm" required>
              <?php foreach ($kategoriOps as $ko): ?>
                <option value="<?= e($ko) ?>"><?= e($ko) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-medium mb-1">Nominal (Rp)</label>
            <input type="number" name="nominal" id="opsNominal" class="form-control form-control-sm" min="10" step="10" required placeholder="Contoh: 250000">
          </div>
          <div class="col-md-9">
            <label class="form-label small fw-medium mb-1">Deskripsi Pengeluaran</label>
            <input type="text" name="deskripsi" id="opsDesk" class="form-control form-control-sm" required placeholder="Contoh: Tagihan listrik toko, beli kantong plastik, dll.">
          </div>
          <div class="col-md-3 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-emerald flex-grow-1"><i class="bi bi-save me-1"></i>Simpan</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="resetOps()" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></button>
          </div>
        </form>
      </div>
    </div>

    <div class="card card-clean">
      <div class="card-header">Daftar Biaya Operasional Lainnya (<?= e($period['label']) ?>)</div>
      <div class="table-responsive">
        <table class="table table-clean table-hover mb-0">
          <thead>
            <tr>
              <th>Tanggal</th>
              <th>Kategori</th>
              <th>Deskripsi</th>
              <th class="text-end">Nominal</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($opsList)): ?>
              <tr><td colspan="5" class="text-center text-muted py-4">Belum ada biaya operasional lainnya pada periode ini.</td></tr>
            <?php else: ?>
              <?php foreach ($opsList as $op): ?>
                <tr>
                  <td class="small"><?= e(tanggal_indo($op['tanggal'])) ?></td>
                  <td><span class="badge badge-soft-navy"><?= e($op['kategori_biaya']) ?></span></td>
                  <td class="small"><?= e($op['deskripsi']) ?></td>
                  <td class="text-end fw-semibold"><?= rupiah($op['nominal']) ?></td>
                  <td class="text-center text-nowrap">
                    <button type="button" class="btn btn-sm btn-outline-navy py-0 px-2" onclick='editOps(<?= json_encode($op, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                    <form method="post" class="d-inline" onsubmit="return confirm('Hapus biaya operasional ini?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_ops">
                      <input type="hidden" name="id" value="<?= (int)$op['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2"><i class="bi bi-trash"></i></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php
$todayJs = json_encode(date('Y-m-d'));
$extraScripts = <<<HTML
<script>
function toggleFilterInputs() {
  const mode = document.getElementById('filterMode').value;
  document.querySelectorAll('.filter-grp').forEach(el => {
    el.style.display = el.dataset.for === mode ? '' : 'none';
  });
}
toggleFilterInputs();

function editOps(op) {
  document.getElementById('opsFormTitle').innerHTML = '<i class="bi bi-pencil-square me-2"></i>Edit Biaya Operasional';
  document.getElementById('opsId').value = op.id;
  document.getElementById('opsTanggal').value = op.tanggal;
  document.getElementById('opsKategori').value = op.kategori_biaya;
  document.getElementById('opsDesk').value = op.deskripsi;
  document.getElementById('opsNominal').value = Math.round(op.nominal);
}
function resetOps() {
  document.getElementById('opsFormTitle').innerHTML = '<i class="bi bi-plus-circle text-success me-2"></i>Catat Biaya Operasional Lainnya (Non-Transportasi)';
  document.getElementById('opsId').value = '0';
  document.getElementById('opsTanggal').value = {$todayJs};
  document.getElementById('opsDesk').value = '';
  document.getElementById('opsNominal').value = '';
}
</script>
HTML;

include __DIR__ . '/includes/footer.php';
