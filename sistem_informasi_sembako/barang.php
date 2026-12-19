<?php
require_once __DIR__ . '/config/app.php';
require_login();

$pageTitle  = 'Data Barang Sembako';
$activeMenu = 'barang';
$pdo        = db();

// Proses Tambah / Edit / Hapus (Khusus Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!is_admin()) {
        set_flash('warning', 'Hanya Admin yang dapat mengubah data barang.');
        redirect('barang.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $id           = (int) ($_POST['id'] ?? 0);
        $nama         = trim((string) ($_POST['nama_barang'] ?? ''));
        $kategoriId   = (int) ($_POST['kategori_id'] ?? 0);
        $supplierId   = (int) ($_POST['supplier_id'] ?? 0);
        $satuan       = trim((string) ($_POST['satuan'] ?? 'pcs'));
        $modalAwal    = (float) ($_POST['harga_beli'] ?? 0);
        $stok         = (int) ($_POST['stok'] ?? 0);
        $stokMin      = (int) ($_POST['stok_minimum'] ?? 5);
        $tanggalInput = trim((string) ($_POST['tanggal_input'] ?? date('Y-m-d')));

        if ($nama === '' || $kategoriId <= 0 || $satuan === '') {
            set_flash('danger', 'Nama barang, kategori, dan satuan wajib diisi.');
            redirect('barang.php');
        }
        if ($modalAwal < 0 || $stok < 0 || $stokMin < 0) {
            set_flash('danger', 'Modal awal dan jumlah stok tidak boleh bernilai negatif.');
            redirect('barang.php');
        }

        try {
            if ($action === 'create') {
                $kode = generate_kode_barang();
                $stmt = $pdo->prepare("
                    INSERT INTO barang (kode_barang, nama_barang, kategori_id, supplier_id, satuan, harga_beli, harga_jual, stok, stok_minimum, tanggal_input)
                    VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?)
                ");
                $stmt->execute([
                    $kode, $nama, $kategoriId, $supplierId > 0 ? $supplierId : null,
                    $satuan, $modalAwal, $stok, $stokMin, $tanggalInput
                ]);
                log_activity('CREATE', 'Barang', "Menambahkan barang {$kode} - {$nama} (stok awal: {$stok} {$satuan})");
                set_flash('success', "Barang {$kode} - {$nama} berhasil ditambahkan.");
            } else {
                $stmt = $pdo->prepare("
                    UPDATE barang
                    SET nama_barang = ?, kategori_id = ?, supplier_id = ?, satuan = ?,
                        harga_beli = ?, stok = ?, stok_minimum = ?, tanggal_input = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $nama, $kategoriId, $supplierId > 0 ? $supplierId : null,
                    $satuan, $modalAwal, $stok, $stokMin, $tanggalInput, $id
                ]);
                log_activity('UPDATE', 'Barang', "Memperbarui data barang ID #{$id} - {$nama}");
                set_flash('success', "Data barang {$nama} berhasil diperbarui.");
            }
        } catch (PDOException $e) {
            set_flash('danger', 'Gagal menyimpan data barang: ' . $e->getMessage());
        }
        redirect('barang.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $old = $pdo->prepare("SELECT kode_barang, nama_barang FROM barang WHERE id = ?");
            $old->execute([$id]);
            $row = $old->fetch();
            if ($row) {
                $pdo->prepare("DELETE FROM barang WHERE id = ?")->execute([$id]);
                log_activity('DELETE', 'Barang', "Menghapus barang {$row['kode_barang']} - {$row['nama_barang']}");
                set_flash('success', "Barang {$row['nama_barang']} berhasil dihapus.");
            }
        } catch (PDOException $e) {
            set_flash('danger', 'Barang tidak dapat dihapus karena sudah tercatat pada riwayat transaksi atau stok.');
        }
        redirect('barang.php');
    }
}

// Filter & Pencarian
$q          = trim((string) ($_GET['q'] ?? ''));
$filterKat  = (int) ($_GET['kategori'] ?? 0);
$filterStok = $_GET['stok_status'] ?? '';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = "(b.kode_barang LIKE ? OR b.nama_barang LIKE ? OR s.nama_supplier LIKE ?)";
    $like = "%{$q}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($filterKat > 0) {
    $where[] = "b.kategori_id = ?";
    $params[] = $filterKat;
}
if ($filterStok === 'menipis') {
    $where[] = "b.stok <= b.stok_minimum AND b.stok > 0";
} elseif ($filterStok === 'habis') {
    $where[] = "b.stok = 0";
} elseif ($filterStok === 'aman') {
    $where[] = "b.stok > b.stok_minimum";
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$stmt = $pdo->prepare("
    SELECT b.*, k.nama_kategori, s.nama_supplier
    FROM barang b
    LEFT JOIN kategori_barang k ON k.id = b.kategori_id
    LEFT JOIN supplier s ON s.id = b.supplier_id
    {$whereSql}
    ORDER BY b.kode_barang ASC
");
$stmt->execute($params);
$barangList = $stmt->fetchAll();

$kategoriList = $pdo->query("SELECT id, nama_kategori FROM kategori_barang ORDER BY nama_kategori ASC")->fetchAll();
$supplierList = $pdo->query("SELECT id, nama_supplier FROM supplier ORDER BY nama_supplier ASC")->fetchAll();
$nextKode     = generate_kode_barang();

// Ringkasan cepat
$sumInfo = $pdo->query("
    SELECT COUNT(*) AS total_item,
           COALESCE(SUM(stok), 0) AS total_stok,
           SUM(CASE WHEN stok <= stok_minimum THEN 1 ELSE 0 END) AS menipis_count
    FROM barang
")->fetch();

$satuanOptions = ['kg', 'liter', 'dus', 'sak', 'pcs', 'pack', 'renceng', 'karung', 'botol', 'kaleng'];

include __DIR__ . '/includes/header.php';
?>

<!-- Ringkasan Stok -->
<div class="row g-3 mb-3">
  <div class="col-12 col-md-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Total Jenis Barang</div>
        <div class="stat-value"><?= angka($sumInfo['total_item']) ?></div>
      </div>
      <div class="stat-icon navy"><i class="bi bi-box-seam"></i></div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Total Stok Tersedia</div>
        <div class="stat-value text-success"><?= angka($sumInfo['total_stok']) ?></div>
      </div>
      <div class="stat-icon green"><i class="bi bi-check2-square"></i></div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Peringatan Stok Menipis / Habis</div>
        <div class="stat-value <?= (int)$sumInfo['menipis_count'] > 0 ? 'text-warning-emphasis' : 'text-success' ?>"><?= angka($sumInfo['menipis_count']) ?></div>
      </div>
      <div class="stat-icon <?= (int)$sumInfo['menipis_count'] > 0 ? 'amber' : 'green' ?>"><i class="bi bi-exclamation-triangle"></i></div>
    </div>
  </div>
</div>

<!-- Filter & Tombol Tambah -->
<div class="card card-clean mb-3">
  <div class="card-body py-3">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small fw-medium mb-1">Cari Barang</label>
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Kode, nama barang, atau supplier..." value="<?= e($q) ?>">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small fw-medium mb-1">Kategori</label>
        <select name="kategori" class="form-select form-select-sm">
          <option value="0">Semua Kategori</option>
          <?php foreach ($kategoriList as $kat): ?>
            <option value="<?= (int)$kat['id'] ?>" <?= $filterKat === (int)$kat['id'] ? 'selected' : '' ?>><?= e($kat['nama_kategori']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small fw-medium mb-1">Status Stok</label>
        <select name="stok_status" class="form-select form-select-sm">
          <option value="">Semua Status</option>
          <option value="aman" <?= $filterStok === 'aman' ? 'selected' : '' ?>>Stok Aman</option>
          <option value="menipis" <?= $filterStok === 'menipis' ? 'selected' : '' ?>>Stok Menipis</option>
          <option value="habis" <?= $filterStok === 'habis' ? 'selected' : '' ?>>Stok Habis</option>
        </select>
      </div>
      <div class="col-12 col-md-3 d-flex gap-2 justify-content-md-end">
        <button type="submit" class="btn btn-sm btn-navy"><i class="bi bi-search me-1"></i>Cari</button>
        <a href="barang.php" class="btn btn-sm btn-outline-secondary">Reset</a>
        <?php if (is_admin()): ?>
          <button type="button" class="btn btn-sm btn-emerald" data-bs-toggle="modal" data-bs-target="#modalBarang" onclick="openAddBarang()">
            <i class="bi bi-plus-lg me-1"></i>Tambah
          </button>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Tabel Data Barang -->
<div class="card card-clean">
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>Kode</th>
          <th>Nama Barang</th>
          <th>Kategori</th>
          <th>Supplier</th>
          <th class="text-end">Modal Awal</th>
          <th class="text-center">Stok</th>
          <th class="text-center">Status</th>
          <th>Tgl Input</th>
          <?php if (is_admin()): ?>
            <th class="text-center">Aksi</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($barangList)): ?>
          <tr><td colspan="<?= is_admin() ? 9 : 8 ?>" class="text-center text-muted py-4">Tidak ada data barang yang sesuai.</td></tr>
        <?php else: ?>
          <?php foreach ($barangList as $b):
            $isHabis   = (int)$b['stok'] === 0;
            $isMenipis = !$isHabis && (int)$b['stok'] <= (int)$b['stok_minimum'];
          ?>
            <tr>
              <td class="fw-semibold" style="color:var(--navy-800);"><?= e($b['kode_barang']) ?></td>
              <td>
                <div class="fw-semibold"><?= e($b['nama_barang']) ?></div>
                <small class="text-muted">Satuan: <?= e($b['satuan']) ?> &bull; Min: <?= angka($b['stok_minimum']) ?></small>
              </td>
              <td><?= e($b['nama_kategori'] ?? '-') ?></td>
              <td class="small"><?= e($b['nama_supplier'] ?? '-') ?></td>
              <td class="text-end small text-muted"><?= (float)$b['harga_beli'] > 0 ? rupiah($b['harga_beli']) : '-' ?></td>
              <td class="text-center fw-bold">
                <?= angka($b['stok']) ?> <span class="fw-normal text-muted small"><?= e($b['satuan']) ?></span>
              </td>
              <td class="text-center">
                <?php if ($isHabis): ?>
                  <span class="badge badge-soft-danger"><i class="bi bi-x-circle me-1"></i>Habis</span>
                <?php elseif ($isMenipis): ?>
                  <span class="badge badge-soft-warning"><i class="bi bi-exclamation-triangle me-1"></i>Menipis</span>
                <?php else: ?>
                  <span class="badge badge-soft-success"><i class="bi bi-check-circle me-1"></i>Tersedia</span>
                <?php endif; ?>
              </td>
              <td class="small text-muted"><?= e(tanggal_indo($b['tanggal_input'])) ?></td>
              <?php if (is_admin()): ?>
                <td class="text-center text-nowrap">
                  <button type="button" class="btn btn-sm btn-outline-navy py-0 px-2"
                          onclick='openEditBarang(<?= json_encode($b, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                          data-bs-toggle="modal" data-bs-target="#modalBarang" title="Edit">
                    <i class="bi bi-pencil-square"></i>
                  </button>
                  <form method="post" class="d-inline" onsubmit="return confirm('Hapus barang <?= e($b['nama_barang']) ?>?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus">
                      <i class="bi bi-trash"></i>
                    </button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (is_admin()): ?>
<!-- Modal Tambah / Edit Barang -->
<div class="modal fade" id="modalBarang" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" id="barangAction" value="create">
      <input type="hidden" name="id" id="barangId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="modalBarangTitle" style="color:var(--navy-800);">Tambah Barang Sembako</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label small fw-medium">Kode Barang (Otomatis)</label>
            <input type="text" id="barangKode" class="form-control bg-light" value="<?= e($nextKode) ?>" readonly>
          </div>
          <div class="col-md-8">
            <label class="form-label small fw-medium">Nama Barang <span class="text-danger">*</span></label>
            <input type="text" name="nama_barang" id="barangNama" class="form-control" required placeholder="Contoh: Beras Pandan Wangi 5kg">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium">Kategori <span class="text-danger">*</span></label>
            <select name="kategori_id" id="barangKategori" class="form-select" required>
              <option value="">-- Pilih Kategori --</option>
              <?php foreach ($kategoriList as $kat): ?>
                <option value="<?= (int)$kat['id'] ?>"><?= e($kat['nama_kategori']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium">Satuan <span class="text-danger">*</span></label>
            <input type="text" name="satuan" id="barangSatuan" list="listSatuan" class="form-control" required placeholder="kg / liter / dus / sak / pcs">
            <datalist id="listSatuan">
              <?php foreach ($satuanOptions as $so): ?>
                <option value="<?= e($so) ?>">
              <?php endforeach; ?>
            </datalist>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium d-flex justify-content-between align-items-center">
              <span>Supplier</span>
              <a href="master_data.php?tab=supplier&amp;tambah=1" class="small text-decoration-none">+ Supplier Baru</a>
            </label>
            <select name="supplier_id" id="barangSupplier" class="form-select">
              <option value="0">-- Pilih Supplier --</option>
              <?php foreach ($supplierList as $sup): ?>
                <option value="<?= (int)$sup['id'] ?>"><?= e($sup['nama_supplier']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-medium">Modal Awal / Pengingat (Rp) <span class="text-muted fw-normal">(Opsional)</span></label>
            <input type="number" name="harga_beli" id="barangModalAwal" class="form-control" min="0" step="10" value="0" placeholder="Kelipatan 10 (misal: 360)">
            <small class="text-muted">Hanya sebagai catatan pengingat modal awal.</small>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-medium">Tanggal Input</label>
            <input type="date" name="tanggal_input" id="barangTanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-medium">Jumlah Stok</label>
            <input type="number" name="stok" id="barangStok" class="form-control" min="0" value="0" required>
            <small class="text-muted">Penambahan rutin dapat lewat Manajemen Stok.</small>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-medium">Stok Minimum (Batas Peringatan)</label>
            <input type="number" name="stok_minimum" id="barangStokMin" class="form-control" min="0" value="10" required>
          </div>
          <div class="col-12">
            <div class="alert alert-light border small py-2 mb-0">
              <i class="bi bi-info-circle text-primary me-1"></i>Modal awal di sini hanya untuk pengingat. Harga modal &amp; harga jual transaksi tetap diinput langsung pada menu <strong>Transaksi Kasir</strong>.
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-emerald"><i class="bi bi-save me-1"></i>Simpan Barang</button>
      </div>
    </form>
  </div>
</div>

<?php
$nextKodeJs = json_encode($nextKode);
$todayJs    = json_encode(date('Y-m-d'));
$extraScripts = <<<HTML
<script>
function openAddBarang() {
  document.getElementById('modalBarangTitle').textContent = 'Tambah Barang Sembako';
  document.getElementById('barangAction').value = 'create';
  document.getElementById('barangId').value = '0';
  document.getElementById('barangKode').value = {$nextKodeJs};
  document.getElementById('barangNama').value = '';
  document.getElementById('barangKategori').value = '';
  document.getElementById('barangSatuan').value = 'pcs';
  document.getElementById('barangSupplier').value = '0';
  document.getElementById('barangModalAwal').value = '0';
  document.getElementById('barangStok').value = '0';
  document.getElementById('barangStokMin').value = '10';
  document.getElementById('barangTanggal').value = {$todayJs};
}

function openEditBarang(b) {
  document.getElementById('modalBarangTitle').textContent = 'Edit Barang: ' + b.kode_barang;
  document.getElementById('barangAction').value = 'update';
  document.getElementById('barangId').value = b.id;
  document.getElementById('barangKode').value = b.kode_barang;
  document.getElementById('barangNama').value = b.nama_barang;
  document.getElementById('barangKategori').value = b.kategori_id || '';
  document.getElementById('barangSatuan').value = b.satuan || 'pcs';
  document.getElementById('barangSupplier').value = b.supplier_id || '0';
  document.getElementById('barangModalAwal').value = Math.round(b.harga_beli || 0);
  document.getElementById('barangStok').value = b.stok;
  document.getElementById('barangStokMin').value = b.stok_minimum;
  document.getElementById('barangTanggal').value = b.tanggal_input;
}
</script>
HTML;
endif;

include __DIR__ . '/includes/footer.php';
