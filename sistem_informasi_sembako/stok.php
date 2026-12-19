<?php
require_once __DIR__ . '/config/app.php';
require_login();

$pageTitle  = 'Manajemen Stok Barang';
$activeMenu = 'stok';
$pdo        = db();
$tab        = ($_GET['tab'] ?? 'masuk') === 'keluar' ? 'keluar' : 'masuk';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Tambah Stok Masuk
    if ($action === 'stok_masuk') {
        $tanggal     = trim((string) ($_POST['tanggal_pembelian'] ?? date('Y-m-d')));
        $supplierId  = (int) ($_POST['supplier_id'] ?? 0);
        $keterangan  = trim((string) ($_POST['keterangan'] ?? ''));
        $barangIds   = $_POST['barang_id'] ?? [];
        $jumlahArr   = $_POST['jumlah'] ?? [];

        $items = [];
        for ($i = 0; $i < count($barangIds); $i++) {
            $bid = (int) ($barangIds[$i] ?? 0);
            $qty = (int) ($jumlahArr[$i] ?? 0);
            if ($bid > 0 && $qty > 0) {
                $items[] = ['barang_id' => $bid, 'jumlah' => $qty];
            }
        }

        if (empty($items)) {
            set_flash('danger', 'Minimal satu barang dengan jumlah lebih dari 0 wajib dimasukkan.');
            redirect('stok.php?tab=masuk');
        }

        try {
            $pdo->beginTransaction();
            $noFaktur = generate_no_dokumen('SM', 'stok_masuk', 'no_faktur', $tanggal);
            $totalQty = array_sum(array_column($items, 'jumlah'));

            $stmtSM = $pdo->prepare("
                INSERT INTO stok_masuk (no_faktur, tanggal_pembelian, supplier_id, total_pembelian, keterangan, user_id)
                VALUES (?, ?, ?, 0, ?, ?)
            ");
            $stmtSM->execute([
                $noFaktur, $tanggal, $supplierId > 0 ? $supplierId : null,
                $keterangan ?: 'Penambahan stok barang', current_user()['id']
            ]);
            $smId = (int) $pdo->lastInsertId();

            $stmtDet = $pdo->prepare("INSERT INTO detail_stok_masuk (stok_masuk_id, barang_id, jumlah, harga_modal, subtotal) VALUES (?, ?, ?, 0, 0)");
            $stmtUpd = $pdo->prepare("UPDATE barang SET stok = stok + ? WHERE id = ?");

            foreach ($items as $it) {
                $stmtDet->execute([$smId, $it['barang_id'], $it['jumlah']]);
                $stmtUpd->execute([$it['jumlah'], $it['barang_id']]);
            }

            $pdo->commit();
            log_activity('STOK_MASUK', 'Stok', "Mencatat stok masuk {$noFaktur} (" . count($items) . " barang, total {$totalQty} qty)");
            set_flash('success', "Stok masuk {$noFaktur} berhasil disimpan (Total masuk: " . angka($totalQty) . " qty).");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal menyimpan stok masuk: ' . $e->getMessage());
        }
        redirect('stok.php?tab=masuk');
    }

    // 2. Edit Stok Masuk (Khusus Admin)
    if ($action === 'update_stok_masuk') {
        if (!is_admin()) {
            set_flash('warning', 'Hanya Admin yang dapat mengubah riwayat stok masuk.');
            redirect('stok.php?tab=masuk');
        }
        $id          = (int) ($_POST['id'] ?? 0);
        $tanggal     = trim((string) ($_POST['tanggal_pembelian'] ?? date('Y-m-d')));
        $supplierId  = (int) ($_POST['supplier_id'] ?? 0);
        $keterangan  = trim((string) ($_POST['keterangan'] ?? ''));
        $barangIds   = $_POST['barang_id'] ?? [];
        $jumlahArr   = $_POST['jumlah'] ?? [];

        $newItems = [];
        for ($i = 0; $i < count($barangIds); $i++) {
            $bid = (int) ($barangIds[$i] ?? 0);
            $qty = (int) ($jumlahArr[$i] ?? 0);
            if ($bid > 0 && $qty > 0) {
                $newItems[] = ['barang_id' => $bid, 'jumlah' => $qty];
            }
        }
        if (empty($newItems)) {
            set_flash('danger', 'Minimal satu barang dengan jumlah lebih dari 0 wajib dimasukkan.');
            redirect('stok.php?tab=masuk');
        }

        try {
            $pdo->beginTransaction();

            $stmtSM = $pdo->prepare("SELECT * FROM stok_masuk WHERE id = ? FOR UPDATE");
            $stmtSM->execute([$id]);
            $oldSM = $stmtSM->fetch();
            if (!$oldSM) {
                throw new RuntimeException('Data stok masuk tidak ditemukan.');
            }

            $stmtOldDet = $pdo->prepare("SELECT barang_id, jumlah FROM detail_stok_masuk WHERE stok_masuk_id = ?");
            $stmtOldDet->execute([$id]);
            $oldDetails = $stmtOldDet->fetchAll();

            // Hitung selisih bersih stok per barang_id (delta = baru - lama)
            $deltaMap = [];
            foreach ($oldDetails as $od) {
                $bid = (int) $od['barang_id'];
                $deltaMap[$bid] = ($deltaMap[$bid] ?? 0) - (int) $od['jumlah'];
            }
            foreach ($newItems as $ni) {
                $bid = $ni['barang_id'];
                $deltaMap[$bid] = ($deltaMap[$bid] ?? 0) + $ni['jumlah'];
            }

            // Lock dan validasi stok tidak boleh negatif
            $stmtLock = $pdo->prepare("SELECT id, nama_barang, satuan, stok FROM barang WHERE id = ? FOR UPDATE");
            $stmtAdj  = $pdo->prepare("UPDATE barang SET stok = stok + ? WHERE id = ?");
            foreach ($deltaMap as $bid => $delta) {
                $stmtLock->execute([$bid]);
                $brg = $stmtLock->fetch();
                if (!$brg) {
                    throw new RuntimeException("Barang ID #{$bid} tidak ditemukan.");
                }
                if (((int) $brg['stok'] + $delta) < 0) {
                    throw new RuntimeException("Perubahan gagal: stok '{$brg['nama_barang']}' saat ini ({$brg['stok']} {$brg['satuan']}) tidak mencukupi untuk dikurangi " . abs($delta) . ".");
                }
                if ($delta !== 0) {
                    $stmtAdj->execute([$delta, $bid]);
                }
            }

            // Perbarui header & detail stok masuk
            $pdo->prepare("UPDATE stok_masuk SET tanggal_pembelian = ?, supplier_id = ?, keterangan = ? WHERE id = ?")
                ->execute([$tanggal, $supplierId > 0 ? $supplierId : null, $keterangan ?: 'Penambahan stok barang', $id]);
            $pdo->prepare("DELETE FROM detail_stok_masuk WHERE stok_masuk_id = ?")->execute([$id]);

            $stmtInsDet = $pdo->prepare("INSERT INTO detail_stok_masuk (stok_masuk_id, barang_id, jumlah, harga_modal, subtotal) VALUES (?, ?, ?, 0, 0)");
            foreach ($newItems as $ni) {
                $stmtInsDet->execute([$id, $ni['barang_id'], $ni['jumlah']]);
            }

            $pdo->commit();
            $totalQty = array_sum(array_column($newItems, 'jumlah'));
            log_activity('UPDATE', 'Stok Masuk', "Mengubah faktur stok masuk {$oldSM['no_faktur']} (total baru: {$totalQty} qty)");
            set_flash('success', "Stok masuk {$oldSM['no_faktur']} berhasil diperbarui dan stok barang telah disesuaikan.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', $e->getMessage());
        }
        redirect('stok.php?tab=masuk');
    }

    // 3. Hapus Stok Masuk (Khusus Admin)
    if ($action === 'delete_stok_masuk') {
        if (!is_admin()) {
            set_flash('warning', 'Hanya Admin yang dapat menghapus riwayat stok masuk.');
            redirect('stok.php?tab=masuk');
        }
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();

            $stmtSM = $pdo->prepare("SELECT * FROM stok_masuk WHERE id = ? FOR UPDATE");
            $stmtSM->execute([$id]);
            $oldSM = $stmtSM->fetch();
            if (!$oldSM) {
                throw new RuntimeException('Data stok masuk tidak ditemukan.');
            }

            $stmtDet = $pdo->prepare("SELECT barang_id, SUM(jumlah) AS qty FROM detail_stok_masuk WHERE stok_masuk_id = ? GROUP BY barang_id");
            $stmtDet->execute([$id]);
            $oldItems = $stmtDet->fetchAll();

            $stmtLock = $pdo->prepare("SELECT id, nama_barang, satuan, stok FROM barang WHERE id = ? FOR UPDATE");
            $stmtSub  = $pdo->prepare("UPDATE barang SET stok = stok - ? WHERE id = ?");
            foreach ($oldItems as $it) {
                $bid = (int) $it['barang_id'];
                $qty = (int) $it['qty'];
                $stmtLock->execute([$bid]);
                $brg = $stmtLock->fetch();
                if ($brg && (int) $brg['stok'] < $qty) {
                    throw new RuntimeException("Tidak dapat menghapus {$oldSM['no_faktur']}: stok '{$brg['nama_barang']}' saat ini ({$brg['stok']} {$brg['satuan']}) lebih kecil dari jumlah masuk ({$qty}).");
                }
                if ($brg) {
                    $stmtSub->execute([$qty, $bid]);
                }
            }

            $pdo->prepare("DELETE FROM stok_masuk WHERE id = ?")->execute([$id]);
            $pdo->commit();
            log_activity('DELETE', 'Stok Masuk', "Menghapus faktur stok masuk {$oldSM['no_faktur']} dan mengurangi stok barang");
            set_flash('success', "Stok masuk {$oldSM['no_faktur']} berhasil dihapus dan stok barang telah disesuaikan.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', $e->getMessage());
        }
        redirect('stok.php?tab=masuk');
    }

    // 4. Tambah Stok Keluar Manual
    if ($action === 'stok_keluar') {
        $tanggal    = trim((string) ($_POST['tanggal'] ?? date('Y-m-d')));
        $barangId   = (int) ($_POST['barang_id'] ?? 0);
        $jumlah     = (int) ($_POST['jumlah'] ?? 0);
        $keterangan = trim((string) ($_POST['keterangan'] ?? ''));

        if ($barangId <= 0 || $jumlah <= 0 || $keterangan === '') {
            set_flash('danger', 'Barang, jumlah keluar (> 0), dan keterangan wajib diisi.');
            redirect('stok.php?tab=keluar');
        }

        try {
            $pdo->beginTransaction();
            $stmtCheck = $pdo->prepare("SELECT id, kode_barang, nama_barang, satuan, stok FROM barang WHERE id = ? FOR UPDATE");
            $stmtCheck->execute([$barangId]);
            $brg = $stmtCheck->fetch();

            if (!$brg) {
                throw new RuntimeException('Data barang tidak ditemukan.');
            }
            if ((int)$brg['stok'] < $jumlah) {
                throw new RuntimeException("Stok {$brg['nama_barang']} tidak mencukupi (tersedia: {$brg['stok']} {$brg['satuan']}).");
            }

            $pdo->prepare("UPDATE barang SET stok = stok - ? WHERE id = ?")->execute([$jumlah, $barangId]);
            $pdo->prepare("
                INSERT INTO stok_keluar (tanggal, barang_id, jumlah, keterangan, jenis, penjualan_id, user_id)
                VALUES (?, ?, ?, ?, 'manual', NULL, ?)
            ")->execute([$tanggal, $barangId, $jumlah, $keterangan, current_user()['id']]);

            $pdo->commit();
            log_activity('STOK_KELUAR', 'Stok', "Stok keluar manual {$brg['kode_barang']} - {$brg['nama_barang']} sebanyak {$jumlah} {$brg['satuan']} ({$keterangan})");
            set_flash('success', "Stok keluar {$brg['nama_barang']} ({$jumlah} {$brg['satuan']}) berhasil dicatat.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', $e->getMessage());
        }
        redirect('stok.php?tab=keluar');
    }

    // 5. Edit Stok Keluar Manual (Khusus Admin)
    if ($action === 'update_stok_keluar') {
        if (!is_admin()) {
            set_flash('warning', 'Hanya Admin yang dapat mengubah riwayat stok keluar.');
            redirect('stok.php?tab=keluar');
        }
        $id         = (int) ($_POST['id'] ?? 0);
        $tanggal    = trim((string) ($_POST['tanggal'] ?? date('Y-m-d')));
        $barangId   = (int) ($_POST['barang_id'] ?? 0);
        $jumlah     = (int) ($_POST['jumlah'] ?? 0);
        $keterangan = trim((string) ($_POST['keterangan'] ?? ''));

        if ($barangId <= 0 || $jumlah <= 0 || $keterangan === '') {
            set_flash('danger', 'Barang, jumlah keluar (> 0), dan keterangan wajib diisi.');
            redirect('stok.php?tab=keluar');
        }

        try {
            $pdo->beginTransaction();

            $stmtOld = $pdo->prepare("SELECT * FROM stok_keluar WHERE id = ? AND jenis = 'manual' FOR UPDATE");
            $stmtOld->execute([$id]);
            $oldSK = $stmtOld->fetch();
            if (!$oldSK) {
                throw new RuntimeException('Data stok keluar manual tidak ditemukan (stok keluar dari penjualan diedit lewat Riwayat Penjualan).');
            }

            // Net delta stok: kembalikan jumlah lama (+old), kurangi jumlah baru (-new)
            $deltaMap = [];
            $oldBid = (int) $oldSK['barang_id'];
            $deltaMap[$oldBid]   = ($deltaMap[$oldBid] ?? 0) + (int) $oldSK['jumlah'];
            $deltaMap[$barangId] = ($deltaMap[$barangId] ?? 0) - $jumlah;

            $stmtLock = $pdo->prepare("SELECT id, nama_barang, satuan, stok FROM barang WHERE id = ? FOR UPDATE");
            $stmtAdj  = $pdo->prepare("UPDATE barang SET stok = stok + ? WHERE id = ?");
            foreach ($deltaMap as $bid => $delta) {
                $stmtLock->execute([$bid]);
                $brg = $stmtLock->fetch();
                if (!$brg) {
                    throw new RuntimeException("Barang ID #{$bid} tidak ditemukan.");
                }
                if (((int) $brg['stok'] + $delta) < 0) {
                    throw new RuntimeException("Stok '{$brg['nama_barang']}' tidak mencukupi (tersedia setelah penyesuaian: " . ((int) $brg['stok'] + ($bid === $oldBid ? (int) $oldSK['jumlah'] : 0)) . " {$brg['satuan']}).");
                }
                if ($delta !== 0) {
                    $stmtAdj->execute([$delta, $bid]);
                }
            }

            $pdo->prepare("UPDATE stok_keluar SET tanggal = ?, barang_id = ?, jumlah = ?, keterangan = ? WHERE id = ? AND jenis = 'manual'")
                ->execute([$tanggal, $barangId, $jumlah, $keterangan, $id]);

            $pdo->commit();
            log_activity('UPDATE', 'Stok Keluar', "Mengubah stok keluar manual ID #{$id} (qty baru: {$jumlah}, ket: {$keterangan})");
            set_flash('success', 'Data stok keluar berhasil diperbarui dan stok barang telah disesuaikan.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', $e->getMessage());
        }
        redirect('stok.php?tab=keluar');
    }

    // 6. Hapus Stok Keluar Manual (Khusus Admin)
    if ($action === 'delete_stok_keluar') {
        if (!is_admin()) {
            set_flash('warning', 'Hanya Admin yang dapat menghapus riwayat stok keluar.');
            redirect('stok.php?tab=keluar');
        }
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();

            $stmtOld = $pdo->prepare("SELECT * FROM stok_keluar WHERE id = ? AND jenis = 'manual' FOR UPDATE");
            $stmtOld->execute([$id]);
            $oldSK = $stmtOld->fetch();
            if (!$oldSK) {
                throw new RuntimeException('Data stok keluar manual tidak ditemukan (stok keluar dari penjualan dihapus lewat Riwayat Penjualan).');
            }

            $pdo->prepare("UPDATE barang SET stok = stok + ? WHERE id = ?")->execute([(int) $oldSK['jumlah'], (int) $oldSK['barang_id']]);
            $pdo->prepare("DELETE FROM stok_keluar WHERE id = ?")->execute([$id]);

            $pdo->commit();
            log_activity('DELETE', 'Stok Keluar', "Menghapus stok keluar manual ID #{$id} dan mengembalikan stok sebanyak {$oldSK['jumlah']}");
            set_flash('success', 'Data stok keluar berhasil dihapus dan stok barang telah dikembalikan.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', $e->getMessage());
        }
        redirect('stok.php?tab=keluar');
    }
}

$barangList   = $pdo->query("SELECT id, kode_barang, nama_barang, satuan, stok FROM barang ORDER BY nama_barang ASC")->fetchAll();
$supplierList = $pdo->query("SELECT id, nama_supplier FROM supplier ORDER BY nama_supplier ASC")->fetchAll();

// Riwayat Stok Masuk (dengan detail item)
$stokMasukList = $pdo->query("
    SELECT sm.*, s.nama_supplier, u.nama_lengkap AS nama_user,
           GROUP_CONCAT(CONCAT(b.nama_barang, ' (', dsm.jumlah, ' ', b.satuan, ')') SEPARATOR '; ') AS ringkasan_item,
           SUM(dsm.jumlah) AS total_qty
    FROM stok_masuk sm
    LEFT JOIN supplier s ON s.id = sm.supplier_id
    LEFT JOIN users u ON u.id = sm.user_id
    LEFT JOIN detail_stok_masuk dsm ON dsm.stok_masuk_id = sm.id
    LEFT JOIN barang b ON b.id = dsm.barang_id
    GROUP BY sm.id
    ORDER BY sm.tanggal_pembelian DESC, sm.id DESC
    LIMIT 60
")->fetchAll();

$detailsBySM = [];
if (!empty($stokMasukList)) {
    $smIds = array_column($stokMasukList, 'id');
    $in    = implode(',', array_fill(0, count($smIds), '?'));
    $stmtD = $pdo->prepare("SELECT stok_masuk_id, barang_id, jumlah FROM detail_stok_masuk WHERE stok_masuk_id IN ({$in}) ORDER BY id ASC");
    $stmtD->execute($smIds);
    foreach ($stmtD->fetchAll() as $d) {
        $detailsBySM[$d['stok_masuk_id']][] = $d;
    }
}

// Filter Riwayat Stok Keluar
$filterJenis = $_GET['jenis'] ?? '';
$whereSK = '';
$paramsSK = [];
if (in_array($filterJenis, ['manual', 'penjualan'], true)) {
    $whereSK = 'WHERE sk.jenis = ?';
    $paramsSK[] = $filterJenis;
}
$stmtSK = $pdo->prepare("
    SELECT sk.*, b.kode_barang, b.nama_barang, b.satuan, u.nama_lengkap AS nama_user
    FROM stok_keluar sk
    INNER JOIN barang b ON b.id = sk.barang_id
    LEFT JOIN users u ON u.id = sk.user_id
    {$whereSK}
    ORDER BY sk.tanggal DESC, sk.id DESC
    LIMIT 100
");
$stmtSK->execute($paramsSK);
$stokKeluarList = $stmtSK->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<!-- Tab Navigasi -->
<ul class="nav nav-pills mb-3 gap-2">
  <li class="nav-item">
    <a class="nav-link <?= $tab === 'masuk' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="stok.php?tab=masuk">
      <i class="bi bi-box-arrow-in-down me-1"></i>Stok Masuk
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $tab === 'keluar' ? 'active' : 'bg-white border text-dark' ?>" style="<?= $tab === 'keluar' ? 'background:var(--navy-800);' : '' ?>" href="stok.php?tab=keluar">
      <i class="bi bi-box-arrow-up me-1"></i>Stok Keluar
    </a>
  </li>
</ul>

<?php if ($tab === 'masuk'): ?>
<!-- Form Stok Masuk -->
<div class="card card-clean mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-plus-circle text-success me-2"></i>Catat Stok Masuk Baru</span>
    <span class="small text-muted">Stok barang bertambah otomatis setelah disimpan</span>
  </div>
  <div class="card-body">
    <form method="post" id="formStokMasuk">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="stok_masuk">
      <div class="row g-3 mb-3">
        <div class="col-md-3">
          <label class="form-label small fw-medium">Tanggal Masuk <span class="text-danger">*</span></label>
          <input type="date" name="tanggal_pembelian" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-medium">Supplier</label>
          <select name="supplier_id" class="form-select">
            <option value="0">-- Pilih Supplier (Opsional) --</option>
            <?php foreach ($supplierList as $sup): ?>
              <option value="<?= (int)$sup['id'] ?>"><?= e($sup['nama_supplier']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-5">
          <label class="form-label small fw-medium">Keterangan</label>
          <input type="text" name="keterangan" class="form-control" placeholder="Contoh: Restok mingguan dari supplier">
        </div>
      </div>

      <div class="table-responsive mb-2">
        <table class="table table-bordered align-middle mb-0" id="tableMasukItems">
          <thead class="table-light">
            <tr class="small">
              <th style="width:68%">Nama Barang</th>
              <th style="width:24%">Jumlah Masuk</th>
              <th style="width:8%"></th>
            </tr>
          </thead>
          <tbody id="masukRows">
            <tr class="masuk-row">
              <td>
                <select name="barang_id[]" class="form-select form-select-sm sel-barang" required>
                  <option value="">-- Pilih Barang --</option>
                  <?php foreach ($barangList as $b): ?>
                    <option value="<?= (int)$b['id'] ?>">
                      <?= e($b['kode_barang'] . ' - ' . $b['nama_barang'] . ' (Stok: ' . $b['stok'] . ' ' . $b['satuan'] . ')') ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input type="number" name="jumlah[]" class="form-control form-control-sm inp-qty" min="1" value="1" required oninput="recalcMasuk()"></td>
              <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeRowMasuk(this)" title="Hapus baris"><i class="bi bi-x"></i></button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3">
        <button type="button" class="btn btn-sm btn-outline-navy" onclick="addRowMasuk()">
          <i class="bi bi-plus-lg me-1"></i>Tambah Baris Barang
        </button>
        <div class="d-flex align-items-center gap-3">
          <div class="text-end">
            <div class="small text-muted">Total Qty Masuk</div>
            <div class="h5 mb-0 fw-bold text-success" id="totalQtyDisplay">1</div>
          </div>
          <button type="submit" class="btn btn-emerald">
            <i class="bi bi-save me-1"></i>Simpan Stok Masuk
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Riwayat Stok Masuk -->
<div class="card card-clean">
  <div class="card-header">
    <i class="bi bi-clock-history me-2"></i>Riwayat Stok Masuk
  </div>
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>No. Faktur</th>
          <th>Tanggal</th>
          <th>Supplier</th>
          <th>Rincian Barang Masuk</th>
          <th class="text-center">Total Qty</th>
          <th>Petugas</th>
          <?php if (is_admin()): ?>
            <th class="text-center">Aksi</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($stokMasukList)): ?>
          <tr><td colspan="<?= is_admin() ? 7 : 6 ?>" class="text-center text-muted py-4">Belum ada data stok masuk.</td></tr>
        <?php else: ?>
          <?php foreach ($stokMasukList as $sm):
            $smItems = $detailsBySM[$sm['id']] ?? [];
          ?>
            <tr>
              <td class="fw-semibold" style="color:var(--navy-800);"><?= e($sm['no_faktur']) ?></td>
              <td><?= e(tanggal_indo($sm['tanggal_pembelian'])) ?></td>
              <td><?= e($sm['nama_supplier'] ?? '-') ?></td>
              <td class="small">
                <div><?= e($sm['ringkasan_item']) ?></div>
                <?php if (!empty($sm['keterangan'])): ?>
                  <small class="text-muted">Ket: <?= e($sm['keterangan']) ?></small>
                <?php endif; ?>
              </td>
              <td class="text-center fw-semibold text-success">+<?= angka($sm['total_qty']) ?></td>
              <td class="small"><?= e($sm['nama_user'] ?? '-') ?></td>
              <?php if (is_admin()): ?>
                <td class="text-center text-nowrap">
                  <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2"
                          onclick='openEditMasuk(<?= json_encode($sm, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($smItems, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                          data-bs-toggle="modal" data-bs-target="#modalEditMasuk" title="Edit Stok Masuk">
                    <i class="bi bi-pencil-square"></i>
                  </button>
                  <form method="post" class="d-inline" onsubmit="return confirm('Hapus faktur stok masuk <?= e($sm['no_faktur']) ?>? Stok barang akan dikurangi sesuai jumlah faktur ini.')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_stok_masuk">
                    <input type="hidden" name="id" value="<?= (int)$sm['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus Stok Masuk">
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
<!-- Modal Edit Stok Masuk -->
<div class="modal fade" id="modalEditMasuk" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_stok_masuk">
      <input type="hidden" name="id" id="editSmId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="editSmTitle" style="color:var(--navy-800);">Edit Stok Masuk</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-light border small py-2 mb-3">
          <i class="bi bi-info-circle text-primary me-1"></i>Perubahan jumlah atau barang akan otomatis menyesuaikan stok barang secara aman (stok tidak boleh negatif).
        </div>
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label small fw-medium mb-1">No. Faktur</label>
            <input type="text" id="editSmFaktur" class="form-control form-control-sm bg-light" readonly>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium mb-1">Tanggal Masuk <span class="text-danger">*</span></label>
            <input type="date" name="tanggal_pembelian" id="editSmTanggal" class="form-control form-control-sm" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium mb-1">Supplier</label>
            <select name="supplier_id" id="editSmSupplier" class="form-select form-select-sm">
              <option value="0">-- Pilih Supplier --</option>
              <?php foreach ($supplierList as $sup): ?>
                <option value="<?= (int)$sup['id'] ?>"><?= e($sup['nama_supplier']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-medium mb-1">Keterangan</label>
            <input type="text" name="keterangan" id="editSmKet" class="form-control form-control-sm">
          </div>
        </div>

        <div class="table-responsive mb-2">
          <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light small">
              <tr>
                <th style="width:68%;">Nama Barang</th>
                <th style="width:24%;">Jumlah Masuk</th>
                <th style="width:8%;"></th>
              </tr>
            </thead>
            <tbody id="editSmRows"></tbody>
          </table>
        </div>
        <button type="button" class="btn btn-sm btn-outline-navy" onclick="addEditSmRow()">
          <i class="bi bi-plus-lg me-1"></i>Tambah Baris Barang
        </button>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-emerald btn-sm"><i class="bi bi-save me-1"></i>Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php else: ?>
<!-- Form Stok Keluar Manual -->
<div class="card card-clean mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-dash-circle text-danger me-2"></i>Catat Stok Keluar Manual</span>
    <span class="small text-muted">Stok dari penjualan berkurang otomatis melalui menu Kasir</span>
  </div>
  <div class="card-body">
    <form method="post" class="row g-3 align-items-end">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="stok_keluar">
      <div class="col-md-2">
        <label class="form-label small fw-medium">Tanggal <span class="text-danger">*</span></label>
        <input type="date" name="tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label small fw-medium">Nama Barang <span class="text-danger">*</span></label>
        <select name="barang_id" class="form-select" required>
          <option value="">-- Pilih Barang --</option>
          <?php foreach ($barangList as $b): ?>
            <option value="<?= (int)$b['id'] ?>" <?= (int)$b['stok'] <= 0 ? 'disabled' : '' ?>>
              <?= e($b['kode_barang'] . ' - ' . $b['nama_barang'] . ' (Tersedia: ' . $b['stok'] . ' ' . $b['satuan'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small fw-medium">Jumlah Keluar <span class="text-danger">*</span></label>
        <input type="number" name="jumlah" class="form-control" min="1" value="1" required>
      </div>
      <div class="col-md-4">
        <label class="form-label small fw-medium">Keterangan Stok Keluar <span class="text-danger">*</span></label>
        <input type="text" name="keterangan" class="form-control" placeholder="Contoh: Barang rusak / kadaluarsa / retur" required>
      </div>
      <div class="col-12 text-end">
        <button type="submit" class="btn btn-navy"><i class="bi bi-check-lg me-1"></i>Simpan Stok Keluar</button>
      </div>
    </form>
  </div>
</div>

<!-- Riwayat Stok Keluar -->
<div class="card card-clean">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="bi bi-clock-history me-2"></i>Riwayat Stok Keluar</span>
    <div class="btn-group btn-group-sm">
      <a href="stok.php?tab=keluar" class="btn <?= $filterJenis === '' ? 'btn-navy' : 'btn-outline-secondary' ?>">Semua</a>
      <a href="stok.php?tab=keluar&jenis=manual" class="btn <?= $filterJenis === 'manual' ? 'btn-navy' : 'btn-outline-secondary' ?>">Manual</a>
      <a href="stok.php?tab=keluar&jenis=penjualan" class="btn <?= $filterJenis === 'penjualan' ? 'btn-navy' : 'btn-outline-secondary' ?>">Penjualan</a>
    </div>
  </div>
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>Tanggal</th>
          <th>Kode &amp; Nama Barang</th>
          <th class="text-center">Jumlah Keluar</th>
          <th>Sumber</th>
          <th>Keterangan</th>
          <th>Petugas</th>
          <?php if (is_admin()): ?>
            <th class="text-center">Aksi</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($stokKeluarList)): ?>
          <tr><td colspan="<?= is_admin() ? 7 : 6 ?>" class="text-center text-muted py-4">Belum ada riwayat stok keluar.</td></tr>
        <?php else: ?>
          <?php foreach ($stokKeluarList as $sk): ?>
            <tr>
              <td><?= e(tanggal_indo($sk['tanggal'])) ?></td>
              <td>
                <span class="fw-semibold" style="color:var(--navy-800);"><?= e($sk['kode_barang']) ?></span> &mdash; <?= e($sk['nama_barang']) ?>
              </td>
              <td class="text-center fw-bold text-danger">-<?= angka($sk['jumlah']) ?> <span class="fw-normal text-muted small"><?= e($sk['satuan']) ?></span></td>
              <td>
                <?php if ($sk['jenis'] === 'penjualan'): ?>
                  <span class="badge badge-soft-success">Penjualan</span>
                <?php else: ?>
                  <span class="badge badge-soft-warning">Manual</span>
                <?php endif; ?>
              </td>
              <td class="small"><?= e($sk['keterangan']) ?></td>
              <td class="small"><?= e($sk['nama_user'] ?? '-') ?></td>
              <?php if (is_admin()): ?>
                <td class="text-center text-nowrap">
                  <?php if ($sk['jenis'] === 'manual'): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2"
                            onclick='openEditKeluar(<?= json_encode($sk, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                            data-bs-toggle="modal" data-bs-target="#modalEditKeluar" title="Edit Stok Keluar">
                      <i class="bi bi-pencil-square"></i>
                    </button>
                    <form method="post" class="d-inline" onsubmit="return confirm('Hapus catatan stok keluar ini? Stok barang akan dikembalikan otomatis.')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_stok_keluar">
                      <input type="hidden" name="id" value="<?= (int)$sk['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus Stok Keluar">
                        <i class="bi bi-trash"></i>
                      </button>
                    </form>
                  <?php else: ?>
                    <a href="riwayat_penjualan.php" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.74rem;" title="Edit/Hapus lewat Riwayat Penjualan">
                      <i class="bi bi-receipt me-1"></i>Transaksi
                    </a>
                  <?php endif; ?>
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
<!-- Modal Edit Stok Keluar Manual -->
<div class="modal fade" id="modalEditKeluar" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_stok_keluar">
      <input type="hidden" name="id" id="editSkId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" style="color:var(--navy-800);">Edit Stok Keluar Manual</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-medium">Tanggal <span class="text-danger">*</span></label>
          <input type="date" name="tanggal" id="editSkTanggal" class="form-control form-control-sm" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-medium">Nama Barang <span class="text-danger">*</span></label>
          <select name="barang_id" id="editSkBarang" class="form-select form-select-sm" required>
            <?php foreach ($barangList as $b): ?>
              <option value="<?= (int)$b['id'] ?>">
                <?= e($b['kode_barang'] . ' - ' . $b['nama_barang'] . ' (Stok: ' . $b['stok'] . ' ' . $b['satuan'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-medium">Jumlah Keluar <span class="text-danger">*</span></label>
          <input type="number" name="jumlah" id="editSkJumlah" class="form-control form-control-sm" min="1" required>
        </div>
        <div class="mb-1">
          <label class="form-label small fw-medium">Keterangan <span class="text-danger">*</span></label>
          <input type="text" name="keterangan" id="editSkKet" class="form-control form-control-sm" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-emerald btn-sm"><i class="bi bi-save me-1"></i>Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php
$barangJson = json_encode($barangList, JSON_UNESCAPED_UNICODE);
$extraScripts = <<<HTML
<script>
const stokBarangMaster = {$barangJson};

function escStokHtml(str) {
  return String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

function recalcMasuk() {
  let totalQty = 0;
  document.querySelectorAll('#masukRows tr.masuk-row').forEach(row => {
    totalQty += Number(row.querySelector('.inp-qty')?.value || 0);
  });
  const disp = document.getElementById('totalQtyDisplay');
  if (disp) disp.textContent = totalQty.toLocaleString('id-ID');
}

function addRowMasuk() {
  const tbody = document.getElementById('masukRows');
  const first = tbody.querySelector('tr.masuk-row');
  const clone = first.cloneNode(true);
  clone.querySelector('.sel-barang').value = '';
  clone.querySelector('.inp-qty').value = '1';
  tbody.appendChild(clone);
  recalcMasuk();
}

function removeRowMasuk(btn) {
  const tbody = document.getElementById('masukRows');
  if (tbody.querySelectorAll('tr.masuk-row').length <= 1) return;
  btn.closest('tr').remove();
  recalcMasuk();
}

function buildStokBarangOpts(selectedId) {
  let html = '<option value="">-- Pilih Barang --</option>';
  stokBarangMaster.forEach(b => {
    const sel = String(b.id) === String(selectedId) ? 'selected' : '';
    html += `<option value="\${b.id}" \${sel}>\${escStokHtml(b.kode_barang)} - \${escStokHtml(b.nama_barang)} (Stok: \${b.stok} \${escStokHtml(b.satuan)})</option>`;
  });
  return html;
}

function addEditSmRow(item = null) {
  const tbody = document.getElementById('editSmRows');
  if (!tbody) return;
  const bid = item ? item.barang_id : '';
  const qty = item ? item.jumlah : 1;
  const tr = document.createElement('tr');
  tr.className = 'edit-sm-row';
  tr.innerHTML = `
    <td><select name="barang_id[]" class="form-select form-select-sm" required>\${buildStokBarangOpts(bid)}</select></td>
    <td><input type="number" name="jumlah[]" class="form-control form-control-sm" min="1" value="\${qty}" required></td>
    <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeEditSmRow(this)" title="Hapus baris"><i class="bi bi-x"></i></button></td>
  `;
  tbody.appendChild(tr);
}

function removeEditSmRow(btn) {
  const tbody = document.getElementById('editSmRows');
  if (tbody.querySelectorAll('tr.edit-sm-row').length <= 1) return;
  btn.closest('tr').remove();
}

function openEditMasuk(sm, items) {
  document.getElementById('editSmTitle').textContent = 'Edit Stok Masuk ' + sm.no_faktur;
  document.getElementById('editSmId').value = sm.id;
  document.getElementById('editSmFaktur').value = sm.no_faktur;
  document.getElementById('editSmTanggal').value = sm.tanggal_pembelian;
  document.getElementById('editSmSupplier').value = sm.supplier_id || '0';
  document.getElementById('editSmKet').value = sm.keterangan || '';

  const tbody = document.getElementById('editSmRows');
  tbody.innerHTML = '';
  if (items && items.length > 0) {
    items.forEach(it => addEditSmRow(it));
  } else {
    addEditSmRow();
  }
}

function openEditKeluar(sk) {
  document.getElementById('editSkId').value = sk.id;
  document.getElementById('editSkTanggal').value = sk.tanggal;
  document.getElementById('editSkBarang').value = sk.barang_id;
  document.getElementById('editSkJumlah').value = sk.jumlah;
  document.getElementById('editSkKet').value = sk.keterangan || '';
}
</script>
HTML;

include __DIR__ . '/includes/footer.php';
