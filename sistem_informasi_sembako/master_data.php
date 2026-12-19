<?php
require_once __DIR__ . '/config/app.php';
require_login();

$pdo = db();
$tab = $_GET['tab'] ?? 'kategori';
if (!in_array($tab, ['kategori', 'supplier', 'pelanggan'], true)) {
    $tab = 'kategori';
}

$titles = [
    'kategori'  => 'Kategori Barang',
    'supplier'  => 'Data Supplier',
    'pelanggan' => 'Data Pelanggan',
];
$pageTitle  = $titles[$tab];
$activeMenu = $tab;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $entity = $_POST['entity'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!in_array($entity, ['kategori', 'supplier', 'pelanggan'], true)) {
        redirect('master_data.php');
    }

    // Kategori hanya untuk Admin; tambah/edit Supplier & Pelanggan boleh Admin, tambah/edit Pelanggan boleh juga Kasir; Hapus khusus Admin
    if ($entity === 'kategori' && !is_admin()) {
        set_flash('warning', 'Hanya Admin yang dapat mengelola kategori barang.');
        redirect("master_data.php?tab={$entity}");
    }
    if ($action === 'delete' && !is_admin()) {
        set_flash('warning', 'Hanya Admin yang dapat menghapus data.');
        redirect("master_data.php?tab={$entity}");
    }

    try {
        if ($entity === 'kategori') {
            if ($action === 'save') {
                $id   = (int) ($_POST['id'] ?? 0);
                $nama = trim((string) ($_POST['nama_kategori'] ?? ''));
                $ket  = trim((string) ($_POST['keterangan'] ?? ''));
                if ($nama === '') throw new RuntimeException('Nama kategori wajib diisi.');
                if ($id > 0) {
                    $pdo->prepare("UPDATE kategori_barang SET nama_kategori = ?, keterangan = ? WHERE id = ?")->execute([$nama, $ket, $id]);
                    log_activity('UPDATE', 'Kategori', "Memperbarui kategori {$nama}");
                    set_flash('success', 'Kategori barang berhasil diperbarui.');
                } else {
                    $pdo->prepare("INSERT INTO kategori_barang (nama_kategori, keterangan) VALUES (?, ?)")->execute([$nama, $ket]);
                    log_activity('CREATE', 'Kategori', "Menambahkan kategori {$nama}");
                    set_flash('success', 'Kategori barang berhasil ditambahkan.');
                }
            } elseif ($action === 'delete') {
                $id = (int) ($_POST['id'] ?? 0);
                $pdo->prepare("DELETE FROM kategori_barang WHERE id = ?")->execute([$id]);
                log_activity('DELETE', 'Kategori', "Menghapus kategori ID #{$id}");
                set_flash('success', 'Kategori berhasil dihapus.');
            }
        } elseif ($entity === 'supplier') {
            if ($action === 'save') {
                $id     = (int) ($_POST['id'] ?? 0);
                $nama   = trim((string) ($_POST['nama_supplier'] ?? ''));
                $telp   = trim((string) ($_POST['telepon'] ?? ''));
                $alamat = trim((string) ($_POST['alamat'] ?? ''));
                if ($nama === '') throw new RuntimeException('Nama supplier wajib diisi.');
                if ($id > 0) {
                    $pdo->prepare("UPDATE supplier SET nama_supplier = ?, telepon = ?, alamat = ? WHERE id = ?")->execute([$nama, $telp, $alamat, $id]);
                    log_activity('UPDATE', 'Supplier', "Memperbarui supplier {$nama}");
                    set_flash('success', "Supplier {$nama} berhasil diperbarui.");
                } else {
                    $pdo->prepare("INSERT INTO supplier (nama_supplier, telepon, alamat) VALUES (?, ?, ?)")->execute([$nama, $telp, $alamat]);
                    log_activity('CREATE', 'Supplier', "Menambahkan supplier {$nama}");
                    set_flash('success', "Supplier {$nama} berhasil ditambahkan.");
                }
            } elseif ($action === 'delete') {
                $id = (int) ($_POST['id'] ?? 0);
                $pdo->prepare("DELETE FROM supplier WHERE id = ?")->execute([$id]);
                log_activity('DELETE', 'Supplier', "Menghapus supplier ID #{$id}");
                set_flash('success', 'Supplier berhasil dihapus.');
            }
        } elseif ($entity === 'pelanggan') {
            if ($action === 'save') {
                $id     = (int) ($_POST['id'] ?? 0);
                $nama   = trim((string) ($_POST['nama_pelanggan'] ?? ''));
                $telp   = trim((string) ($_POST['telepon'] ?? ''));
                $alamat = trim((string) ($_POST['alamat'] ?? ''));
                if ($nama === '') throw new RuntimeException('Nama pelanggan wajib diisi.');
                if ($id > 0) {
                    $pdo->prepare("UPDATE pelanggan SET nama_pelanggan = ?, telepon = ?, alamat = ? WHERE id = ?")->execute([$nama, $telp, $alamat, $id]);
                    log_activity('UPDATE', 'Pelanggan', "Memperbarui pelanggan {$nama}");
                    set_flash('success', "Pelanggan {$nama} berhasil diperbarui.");
                } else {
                    $pdo->prepare("INSERT INTO pelanggan (nama_pelanggan, telepon, alamat) VALUES (?, ?, ?)")->execute([$nama, $telp, $alamat]);
                    log_activity('CREATE', 'Pelanggan', "Menambahkan pelanggan {$nama}");
                    set_flash('success', "Pelanggan {$nama} berhasil ditambahkan.");
                }
            } elseif ($action === 'delete') {
                $id = (int) ($_POST['id'] ?? 0);
                $pdo->prepare("DELETE FROM pelanggan WHERE id = ?")->execute([$id]);
                log_activity('DELETE', 'Pelanggan', "Menghapus pelanggan ID #{$id}");
                set_flash('success', 'Pelanggan berhasil dihapus.');
            }
        }
    } catch (Throwable $e) {
        set_flash('danger', 'Operasi gagal: ' . $e->getMessage());
    }
    redirect("master_data.php?tab={$entity}");
}

$q = trim((string) ($_GET['q'] ?? ''));
$autoOpenAdd = isset($_GET['tambah']);

// Query dengan pencarian opsional
$whereKat = $q !== '' && $tab === 'kategori' ? "WHERE k.nama_kategori LIKE ? OR k.keterangan LIKE ?" : "";
$stmtKat = $pdo->prepare("
    SELECT k.*, COUNT(b.id) AS jumlah_barang
    FROM kategori_barang k
    LEFT JOIN barang b ON b.kategori_id = k.id
    {$whereKat}
    GROUP BY k.id
    ORDER BY k.nama_kategori ASC
");
$stmtKat->execute($whereKat ? ["%{$q}%", "%{$q}%"] : []);
$kategoriList = $stmtKat->fetchAll();

$whereSup = $q !== '' && $tab === 'supplier' ? "WHERE s.nama_supplier LIKE ? OR s.telepon LIKE ? OR s.alamat LIKE ?" : "";
$stmtSup = $pdo->prepare("
    SELECT s.*, COUNT(b.id) AS jumlah_barang
    FROM supplier s
    LEFT JOIN barang b ON b.supplier_id = s.id
    {$whereSup}
    GROUP BY s.id
    ORDER BY s.nama_supplier ASC
");
$stmtSup->execute($whereSup ? ["%{$q}%", "%{$q}%", "%{$q}%"] : []);
$supplierList = $stmtSup->fetchAll();

$wherePel = $q !== '' && $tab === 'pelanggan' ? "WHERE p.nama_pelanggan LIKE ? OR p.telepon LIKE ? OR p.alamat LIKE ?" : "";
$stmtPel = $pdo->prepare("
    SELECT p.*, COUNT(pj.id) AS jumlah_transaksi
    FROM pelanggan p
    LEFT JOIN penjualan pj ON pj.pelanggan_id = p.id
    {$wherePel}
    GROUP BY p.id
    ORDER BY p.nama_pelanggan ASC
");
$stmtPel->execute($wherePel ? ["%{$q}%", "%{$q}%", "%{$q}%"] : []);
$pelangganList = $stmtPel->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<!-- Tab Cepat Antar Master Data -->
<ul class="nav nav-pills mb-3 gap-2">
  <li class="nav-item">
    <a class="nav-link <?= $tab === 'kategori' ? 'active' : 'bg-white border text-dark' ?>" style="<?= $tab === 'kategori' ? 'background:var(--navy-800);' : '' ?>" href="master_data.php?tab=kategori">
      <i class="bi bi-tags me-1"></i>Kategori Barang
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $tab === 'supplier' ? 'active' : 'bg-white border text-dark' ?>" style="<?= $tab === 'supplier' ? 'background:var(--navy-800);' : '' ?>" href="master_data.php?tab=supplier">
      <i class="bi bi-building me-1"></i>Data Supplier
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $tab === 'pelanggan' ? 'active' : 'bg-white border text-dark' ?>" style="<?= $tab === 'pelanggan' ? 'background:var(--navy-800);' : '' ?>" href="master_data.php?tab=pelanggan">
      <i class="bi bi-person-lines-fill me-1"></i>Data Pelanggan
    </a>
  </li>
</ul>

<?php if ($tab === 'kategori'): ?>
<!-- Bar Pencarian & Tambah Kategori -->
<div class="card card-clean mb-3">
  <div class="card-body py-3">
    <form method="get" class="row g-2 align-items-center">
      <input type="hidden" name="tab" value="kategori">
      <div class="col-md-6">
        <div class="input-group input-group-sm">
          <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
          <input type="text" name="q" class="form-control" placeholder="Cari kategori barang..." value="<?= e($q) ?>">
          <button type="submit" class="btn btn-navy">Cari</button>
          <?php if ($q !== ''): ?><a href="master_data.php?tab=kategori" class="btn btn-outline-secondary">Reset</a><?php endif; ?>
        </div>
      </div>
      <div class="col-md-6 text-md-end">
        <?php if (is_admin()): ?>
          <button type="button" class="btn btn-sm btn-emerald" data-bs-toggle="modal" data-bs-target="#modalKategori" onclick="openAddKat()">
            <i class="bi bi-plus-lg me-1"></i>Tambah Kategori Baru
          </button>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="card card-clean">
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>Nama Kategori</th>
          <th>Keterangan</th>
          <th class="text-center">Jumlah Barang</th>
          <?php if (is_admin()): ?><th class="text-center">Aksi</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($kategoriList)): ?>
          <tr><td colspan="<?= is_admin() ? 4 : 3 ?>" class="text-center text-muted py-4">Belum ada data kategori barang.</td></tr>
        <?php else: ?>
          <?php foreach ($kategoriList as $k): ?>
            <tr>
              <td class="fw-semibold"><?= e($k['nama_kategori']) ?></td>
              <td class="small text-muted"><?= e($k['keterangan'] ?: '-') ?></td>
              <td class="text-center"><span class="badge badge-soft-navy"><?= angka($k['jumlah_barang']) ?></span></td>
              <?php if (is_admin()): ?>
              <td class="text-center text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-navy py-0 px-2"
                        onclick='openEditKat(<?= json_encode($k, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                        data-bs-toggle="modal" data-bs-target="#modalKategori" title="Edit">
                  <i class="bi bi-pencil-square"></i>
                </button>
                <form method="post" class="d-inline" onsubmit="return confirm('Hapus kategori <?= e($k['nama_kategori']) ?>?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="entity" value="kategori">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus"><i class="bi bi-trash"></i></button>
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
<div class="modal fade" id="modalKategori" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="entity" value="kategori">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="katId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="katModalTitle" style="color:var(--navy-800);">Tambah Kategori Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-medium">Nama Kategori <span class="text-danger">*</span></label>
          <input type="text" name="nama_kategori" id="katNama" class="form-control" required placeholder="Contoh: Beras & Biji-bijian">
        </div>
        <div class="mb-1">
          <label class="form-label small fw-medium">Keterangan</label>
          <textarea name="keterangan" id="katKet" class="form-control" rows="2" placeholder="Keterangan kategori (opsional)"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-emerald btn-sm"><i class="bi bi-save me-1"></i>Simpan Kategori</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php elseif ($tab === 'supplier'): ?>
<!-- Bar Pencarian & Tambah Supplier -->
<div class="card card-clean mb-3">
  <div class="card-body py-3">
    <form method="get" class="row g-2 align-items-center">
      <input type="hidden" name="tab" value="supplier">
      <div class="col-md-6">
        <div class="input-group input-group-sm">
          <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
          <input type="text" name="q" class="form-control" placeholder="Cari nama supplier, telepon, atau alamat..." value="<?= e($q) ?>">
          <button type="submit" class="btn btn-navy">Cari</button>
          <?php if ($q !== ''): ?><a href="master_data.php?tab=supplier" class="btn btn-outline-secondary">Reset</a><?php endif; ?>
        </div>
      </div>
      <div class="col-md-6 text-md-end">
        <button type="button" class="btn btn-sm btn-emerald" data-bs-toggle="modal" data-bs-target="#modalSupplier" onclick="openAddSup()">
          <i class="bi bi-plus-lg me-1"></i>Tambah Supplier Baru
        </button>
      </div>
    </form>
  </div>
</div>

<div class="card card-clean">
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>Nama Supplier</th>
          <th>Telepon</th>
          <th>Alamat</th>
          <th class="text-center">Jumlah Barang</th>
          <th class="text-center">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($supplierList)): ?>
          <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data supplier.</td></tr>
        <?php else: ?>
          <?php foreach ($supplierList as $s): ?>
            <tr>
              <td class="fw-semibold" style="color:var(--navy-800);"><?= e($s['nama_supplier']) ?></td>
              <td class="small"><?= e($s['telepon'] ?: '-') ?></td>
              <td class="small text-muted"><?= e($s['alamat'] ?: '-') ?></td>
              <td class="text-center"><span class="badge badge-soft-navy"><?= angka($s['jumlah_barang']) ?></span></td>
              <td class="text-center text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-navy py-0 px-2"
                        onclick='openEditSup(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                        data-bs-toggle="modal" data-bs-target="#modalSupplier" title="Edit">
                  <i class="bi bi-pencil-square"></i>
                </button>
                <?php if (is_admin()): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Hapus supplier <?= e($s['nama_supplier']) ?>?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="entity" value="supplier">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus"><i class="bi bi-trash"></i></button>
                </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="modalSupplier" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="entity" value="supplier">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="supId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="supModalTitle" style="color:var(--navy-800);">Tambah Supplier Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-medium">Nama Supplier <span class="text-danger">*</span></label>
          <input type="text" name="nama_supplier" id="supNama" class="form-control" required placeholder="Contoh: CV Sumber Rejeki">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-medium">No. Telepon / WhatsApp</label>
          <input type="text" name="telepon" id="supTelp" class="form-control" placeholder="Contoh: 0812-3456-7890">
        </div>
        <div class="mb-1">
          <label class="form-label small fw-medium">Alamat</label>
          <textarea name="alamat" id="supAlamat" class="form-control" rows="2" placeholder="Alamat lengkap supplier"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-emerald btn-sm"><i class="bi bi-save me-1"></i>Simpan Supplier</button>
      </div>
    </form>
  </div>
</div>

<?php else: ?>
<!-- Bar Pencarian & Tambah Pelanggan -->
<div class="card card-clean mb-3">
  <div class="card-body py-3">
    <form method="get" class="row g-2 align-items-center">
      <input type="hidden" name="tab" value="pelanggan">
      <div class="col-md-6">
        <div class="input-group input-group-sm">
          <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
          <input type="text" name="q" class="form-control" placeholder="Cari nama pelanggan, telepon, atau alamat..." value="<?= e($q) ?>">
          <button type="submit" class="btn btn-navy">Cari</button>
          <?php if ($q !== ''): ?><a href="master_data.php?tab=pelanggan" class="btn btn-outline-secondary">Reset</a><?php endif; ?>
        </div>
      </div>
      <div class="col-md-6 text-md-end">
        <button type="button" class="btn btn-sm btn-emerald" data-bs-toggle="modal" data-bs-target="#modalPelanggan" onclick="openAddPel()">
          <i class="bi bi-plus-lg me-1"></i>Tambah Pelanggan Baru
        </button>
      </div>
    </form>
  </div>
</div>

<div class="card card-clean">
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>Nama Pelanggan</th>
          <th>Telepon</th>
          <th>Alamat Pengiriman</th>
          <th class="text-center">Transaksi</th>
          <th class="text-center">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pelangganList)): ?>
          <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data pelanggan.</td></tr>
        <?php else: ?>
          <?php foreach ($pelangganList as $p): ?>
            <tr>
              <td class="fw-semibold" style="color:var(--navy-800);"><?= e($p['nama_pelanggan']) ?></td>
              <td class="small"><?= e($p['telepon'] ?: '-') ?></td>
              <td class="small text-muted"><?= e($p['alamat'] ?: '-') ?></td>
              <td class="text-center"><span class="badge badge-soft-success"><?= angka($p['jumlah_transaksi']) ?></span></td>
              <td class="text-center text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-navy py-0 px-2"
                        onclick='openEditPel(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                        data-bs-toggle="modal" data-bs-target="#modalPelanggan" title="Edit">
                  <i class="bi bi-pencil-square"></i>
                </button>
                <?php if (is_admin()): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Hapus pelanggan <?= e($p['nama_pelanggan']) ?>?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="entity" value="pelanggan">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus"><i class="bi bi-trash"></i></button>
                </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="modalPelanggan" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="entity" value="pelanggan">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="pelId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="pelModalTitle" style="color:var(--navy-800);">Tambah Pelanggan Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-medium">Nama Pelanggan / Pembeli <span class="text-danger">*</span></label>
          <input type="text" name="nama_pelanggan" id="pelNama" class="form-control" required placeholder="Contoh: Warung Bu Sari">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-medium">No. Telepon / WhatsApp</label>
          <input type="text" name="telepon" id="pelTelp" class="form-control" placeholder="Contoh: 0813-2222-3344">
        </div>
        <div class="mb-1">
          <label class="form-label small fw-medium">Alamat Pengiriman</label>
          <textarea name="alamat" id="pelAlamat" class="form-control" rows="2" placeholder="Alamat lengkap pelanggan"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-emerald btn-sm"><i class="bi bi-save me-1"></i>Simpan Pelanggan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
$autoAddJs = $autoOpenAdd ? json_encode($tab) : 'null';
$extraScripts = <<<HTML
<script>
function openAddKat() {
  document.getElementById('katModalTitle').textContent = 'Tambah Kategori Baru';
  document.getElementById('katId').value = '0';
  document.getElementById('katNama').value = '';
  document.getElementById('katKet').value = '';
}
function openEditKat(k) {
  document.getElementById('katModalTitle').textContent = 'Edit Kategori';
  document.getElementById('katId').value = k.id;
  document.getElementById('katNama').value = k.nama_kategori;
  document.getElementById('katKet').value = k.keterangan || '';
}

function openAddSup() {
  document.getElementById('supModalTitle').textContent = 'Tambah Supplier Baru';
  document.getElementById('supId').value = '0';
  document.getElementById('supNama').value = '';
  document.getElementById('supTelp').value = '';
  document.getElementById('supAlamat').value = '';
}
function openEditSup(s) {
  document.getElementById('supModalTitle').textContent = 'Edit Supplier';
  document.getElementById('supId').value = s.id;
  document.getElementById('supNama').value = s.nama_supplier;
  document.getElementById('supTelp').value = s.telepon || '';
  document.getElementById('supAlamat').value = s.alamat || '';
}

function openAddPel() {
  document.getElementById('pelModalTitle').textContent = 'Tambah Pelanggan Baru';
  document.getElementById('pelId').value = '0';
  document.getElementById('pelNama').value = '';
  document.getElementById('pelTelp').value = '';
  document.getElementById('pelAlamat').value = '';
}
function openEditPel(p) {
  document.getElementById('pelModalTitle').textContent = 'Edit Pelanggan';
  document.getElementById('pelId').value = p.id;
  document.getElementById('pelNama').value = p.nama_pelanggan;
  document.getElementById('pelTelp').value = p.telepon || '';
  document.getElementById('pelAlamat').value = p.alamat || '';
}

const autoOpenTab = {$autoAddJs};
if (autoOpenTab) {
  document.addEventListener('DOMContentLoaded', () => {
    const map = { kategori: ['modalKategori', openAddKat], supplier: ['modalSupplier', openAddSup], pelanggan: ['modalPelanggan', openAddPel] };
    const cfg = map[autoOpenTab];
    if (cfg && document.getElementById(cfg[0])) {
      cfg[1]();
      new bootstrap.Modal(document.getElementById(cfg[0])).show();
    }
  });
}
</script>
HTML;

include __DIR__ . '/includes/footer.php';
