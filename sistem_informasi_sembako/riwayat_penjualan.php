<?php
require_once __DIR__ . '/config/app.php';
require_login();

$pageTitle  = 'Riwayat Transaksi Penjualan';
$activeMenu = 'riwayat';
$pdo        = db();

// Proses Edit & Hapus Transaksi (Khusus Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!is_admin()) {
        set_flash('warning', 'Hanya Admin yang dapat mengubah atau menghapus riwayat transaksi penjualan.');
        redirect('riwayat_penjualan.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();

            $stmtSale = $pdo->prepare("SELECT id, no_transaksi, nama_pembeli, total_bayar FROM penjualan WHERE id = ? FOR UPDATE");
            $stmtSale->execute([$id]);
            $sale = $stmtSale->fetch();
            if (!$sale) {
                throw new RuntimeException('Transaksi tidak ditemukan.');
            }

            // Ambil semua item lama dan kembalikan stok ke tabel barang
            $stmtItems = $pdo->prepare("SELECT barang_id, jumlah FROM detail_penjualan WHERE penjualan_id = ?");
            $stmtItems->execute([$id]);
            $oldItems = $stmtItems->fetchAll();

            $stmtRestore = $pdo->prepare("UPDATE barang SET stok = stok + ? WHERE id = ?");
            foreach ($oldItems as $it) {
                $stmtRestore->execute([(int) $it['jumlah'], (int) $it['barang_id']]);
            }

            // Hapus mutasi stok_keluar terkait, detail_penjualan ikut terhapus via CASCADE
            $pdo->prepare("DELETE FROM stok_keluar WHERE penjualan_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM penjualan WHERE id = ?")->execute([$id]);

            $pdo->commit();
            log_activity('DELETE', 'Penjualan', "Menghapus transaksi {$sale['no_transaksi']} ({$sale['nama_pembeli']}, " . rupiah($sale['total_bayar']) . ") dan mengembalikan stok barang");
            set_flash('success', "Transaksi {$sale['no_transaksi']} berhasil dihapus dan stok barang telah dikembalikan.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal menghapus transaksi: ' . $e->getMessage());
        }
        redirect('riwayat_penjualan.php');
    }

    if ($action === 'update') {
        $id               = (int) ($_POST['id'] ?? 0);
        $tanggalPenjualan = trim((string) ($_POST['tanggal_penjualan'] ?? ''));
        $pelangganId      = (int) ($_POST['pelanggan_id'] ?? 0);
        $namaPembeli      = trim((string) ($_POST['nama_pembeli'] ?? 'Pembeli Umum'));
        $metode           = $_POST['metode_pembayaran'] ?? 'Tunai';
        $jumlahBayar      = (float) ($_POST['jumlah_bayar'] ?? 0);
        $catatan          = trim((string) ($_POST['catatan'] ?? ''));

        $barangIds = $_POST['barang_id'] ?? [];
        $jumlahArr = $_POST['jumlah'] ?? [];
        $modalArr  = $_POST['harga_modal'] ?? [];
        $hargaArr  = $_POST['harga_jual'] ?? [];

        if ($namaPembeli === '') {
            $namaPembeli = 'Pembeli Umum';
        }
        if (!in_array($metode, ['Tunai', 'Transfer', 'QRIS'], true)) {
            $metode = 'Tunai';
        }

        // Kumpulkan item yang valid
        $rawItems = [];
        for ($i = 0; $i < count($barangIds); $i++) {
            $bid = (int) ($barangIds[$i] ?? 0);
            $qty = (int) ($jumlahArr[$i] ?? 0);
            $mdl = (float) ($modalArr[$i] ?? 0);
            $hrg = (float) ($hargaArr[$i] ?? 0);
            if ($bid > 0 && $qty > 0) {
                if ($mdl < 0 || $hrg < 0) {
                    set_flash('danger', 'Harga modal dan harga jual tidak boleh bernilai negatif.');
                    redirect('riwayat_penjualan.php');
                }
                $rawItems[] = ['barang_id' => $bid, 'jumlah' => $qty, 'harga_modal' => $mdl, 'harga_jual' => $hrg];
            }
        }

        if (empty($rawItems)) {
            set_flash('danger', 'Transaksi harus memiliki minimal 1 barang dengan jumlah lebih dari 0.');
            redirect('riwayat_penjualan.php');
        }

        $tglTs       = strtotime($tanggalPenjualan) ?: time();
        $tglSql      = date('Y-m-d H:i:s', $tglTs);
        $tglDateOnly = date('Y-m-d', $tglTs);

        try {
            $pdo->beginTransaction();

            // 1. Lock transaksi lama
            $stmtSale = $pdo->prepare("SELECT * FROM penjualan WHERE id = ? FOR UPDATE");
            $stmtSale->execute([$id]);
            $oldSale = $stmtSale->fetch();
            if (!$oldSale) {
                throw new RuntimeException('Data transaksi tidak ditemukan.');
            }

            // 2. Ambil item lama (simpan harga_modal historis per barang) & kembalikan stok sementara
            $stmtOldDet = $pdo->prepare("SELECT barang_id, jumlah, harga_modal FROM detail_penjualan WHERE penjualan_id = ?");
            $stmtOldDet->execute([$id]);
            $oldDetails = $stmtOldDet->fetchAll();

            $oldModalMap = [];
            $stmtRestore = $pdo->prepare("UPDATE barang SET stok = stok + ? WHERE id = ?");
            foreach ($oldDetails as $od) {
                $bidOld = (int) $od['barang_id'];
                $oldModalMap[$bidOld] = (float) $od['harga_modal'];
                $stmtRestore->execute([(int) $od['jumlah'], $bidOld]);
            }

            // 3. Validasi stok & kurangi stok sesuai item baru
            $stmtLockBrg = $pdo->prepare("SELECT id, nama_barang, satuan, harga_beli, stok FROM barang WHERE id = ? FOR UPDATE");
            $stmtSubStok = $pdo->prepare("UPDATE barang SET stok = stok - ? WHERE id = ?");

            $validatedItems = [];
            $totalItem  = 0;
            $totalBayar = 0.0;
            $totalModal = 0.0;

            foreach ($rawItems as $ri) {
                $stmtLockBrg->execute([$ri['barang_id']]);
                $brg = $stmtLockBrg->fetch();
                if (!$brg) {
                    throw new RuntimeException("Barang ID #{$ri['barang_id']} tidak ditemukan.");
                }
                if ((int) $brg['stok'] < $ri['jumlah']) {
                    throw new RuntimeException("Stok '{$brg['nama_barang']}' tidak mencukupi (tersedia setelah pengembalian: {$brg['stok']} {$brg['satuan']}, diminta: {$ri['jumlah']}).");
                }

                $stmtSubStok->execute([$ri['jumlah'], (int) $brg['id']]);

                $hargaModal = $ri['harga_modal'];
                $sub        = $ri['jumlah'] * $ri['harga_jual'];
                $subModal   = $ri['jumlah'] * $hargaModal;

                $totalItem  += $ri['jumlah'];
                $totalBayar += $sub;
                $totalModal += $subModal;

                $validatedItems[] = [
                    'barang_id'      => (int) $brg['id'],
                    'nama_barang'    => $brg['nama_barang'],
                    'satuan'         => $brg['satuan'],
                    'jumlah'         => $ri['jumlah'],
                    'harga_jual'     => $ri['harga_jual'],
                    'harga_modal'    => $hargaModal,
                    'subtotal'       => $sub,
                    'subtotal_modal' => $subModal,
                ];
            }

            if ($metode !== 'Tunai') {
                $jumlahBayar = $totalBayar;
            }
            if ($jumlahBayar < $totalBayar) {
                throw new RuntimeException('Jumlah pembayaran (' . rupiah($jumlahBayar) . ') kurang dari total baru (' . rupiah($totalBayar) . ').');
            }
            $kembalian = $jumlahBayar - $totalBayar;

            // 4. Perbarui header penjualan
            $pdo->prepare("
                UPDATE penjualan
                SET tanggal_penjualan = ?, pelanggan_id = ?, nama_pembeli = ?, total_item = ?,
                    total_bayar = ?, total_modal = ?, metode_pembayaran = ?, jumlah_bayar = ?,
                    kembalian = ?, catatan = ?
                WHERE id = ?
            ")->execute([
                $tglSql,
                $pelangganId > 0 ? $pelangganId : null,
                $namaPembeli,
                $totalItem,
                $totalBayar,
                $totalModal,
                $metode,
                $jumlahBayar,
                $kembalian,
                $catatan !== '' ? $catatan : null,
                $id,
            ]);

            // 5. Ganti detail_penjualan dan stok_keluar
            $pdo->prepare("DELETE FROM detail_penjualan WHERE penjualan_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM stok_keluar WHERE penjualan_id = ?")->execute([$id]);

            $stmtInsDet = $pdo->prepare("
                INSERT INTO detail_penjualan
                  (penjualan_id, barang_id, nama_barang, satuan, jumlah, harga_jual, harga_modal, subtotal, subtotal_modal)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtInsSK = $pdo->prepare("
                INSERT INTO stok_keluar (tanggal, barang_id, jumlah, keterangan, jenis, penjualan_id, user_id)
                VALUES (?, ?, ?, ?, 'penjualan', ?, ?)
            ");

            foreach ($validatedItems as $it) {
                $stmtInsDet->execute([
                    $id, $it['barang_id'], $it['nama_barang'], $it['satuan'],
                    $it['jumlah'], $it['harga_jual'], $it['harga_modal'], $it['subtotal'], $it['subtotal_modal']
                ]);
                $stmtInsSK->execute([
                    $tglDateOnly, $it['barang_id'], $it['jumlah'],
                    "Penjualan {$oldSale['no_transaksi']} (diedit)", $id, current_user()['id']
                ]);
            }

            $pdo->commit();
            log_activity('UPDATE', 'Penjualan', "Mengubah transaksi {$oldSale['no_transaksi']} ({$namaPembeli}, total baru " . rupiah($totalBayar) . ")");
            set_flash('success', "Transaksi {$oldSale['no_transaksi']} berhasil diperbarui dan stok barang telah disesuaikan.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal memperbarui transaksi: ' . $e->getMessage());
        }
        redirect('riwayat_penjualan.php');
    }
}

$q      = trim((string) ($_GET['q'] ?? ''));
$metode = $_GET['metode'] ?? '';
$dari   = $_GET['dari'] ?? date('Y-m-01');
$sampai = $_GET['sampai'] ?? date('Y-m-d');
$all    = isset($_GET['all']);

$where = [];
$params = [];
if (!$all && $dari && $sampai) {
    $where[] = "DATE(p.tanggal_penjualan) BETWEEN ? AND ?";
    $params[] = $dari;
    $params[] = $sampai;
}
if ($q !== '') {
    $where[] = "(p.no_transaksi LIKE ? OR p.nama_pembeli LIKE ?)";
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
}
if (in_array($metode, ['Tunai', 'Transfer', 'QRIS'], true)) {
    $where[] = "p.metode_pembayaran = ?";
    $params[] = $metode;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmt = $pdo->prepare("
    SELECT p.*, u.nama_lengkap AS nama_kasir,
           krm.id AS pengiriman_id, krm.no_pengiriman, krm.status_pengiriman
    FROM penjualan p
    LEFT JOIN users u ON u.id = p.user_id
    LEFT JOIN pengiriman krm ON krm.penjualan_id = p.id
    {$whereSql}
    ORDER BY p.tanggal_penjualan DESC, p.id DESC
    LIMIT 200
");
$stmt->execute($params);
$sales = $stmt->fetchAll();

// Ambil detail item untuk setiap penjualan yang ditampilkan
$detailsBySale = [];
if (!empty($sales)) {
    $ids = array_column($sales, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmtDet = $pdo->prepare("SELECT * FROM detail_penjualan WHERE penjualan_id IN ({$in}) ORDER BY id ASC");
    $stmtDet->execute($ids);
    foreach ($stmtDet->fetchAll() as $d) {
        $detailsBySale[$d['penjualan_id']][] = $d;
    }
}

// Data referensi untuk modal Edit Transaksi (Admin)
$barangList    = is_admin() ? $pdo->query("SELECT id, kode_barang, nama_barang, satuan, harga_jual, stok FROM barang ORDER BY nama_barang ASC")->fetchAll() : [];
$pelangganList = is_admin() ? $pdo->query("SELECT id, nama_pelanggan FROM pelanggan ORDER BY nama_pelanggan ASC")->fetchAll() : [];

$sumOmzet = array_sum(array_column($sales, 'total_bayar'));
$sumModal = array_sum(array_column($sales, 'total_modal'));

include __DIR__ . '/includes/header.php';
?>

<!-- Filter -->
<div class="card card-clean mb-3">
  <div class="card-body py-3">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label small fw-medium mb-1">Cari No. Transaksi / Pembeli</label>
        <input type="text" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="TRX-... atau nama pembeli">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small fw-medium mb-1">Dari Tanggal</label>
        <input type="date" name="dari" class="form-control form-control-sm" value="<?= e($dari) ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small fw-medium mb-1">Sampai</label>
        <input type="date" name="sampai" class="form-control form-control-sm" value="<?= e($sampai) ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small fw-medium mb-1">Pembayaran</label>
        <select name="metode" class="form-select form-select-sm">
          <option value="">Semua Metode</option>
          <option value="Tunai" <?= $metode === 'Tunai' ? 'selected' : '' ?>>Tunai</option>
          <option value="Transfer" <?= $metode === 'Transfer' ? 'selected' : '' ?>>Transfer</option>
          <option value="QRIS" <?= $metode === 'QRIS' ? 'selected' : '' ?>>QRIS</option>
        </select>
      </div>
      <div class="col-6 col-md-3 d-flex gap-1 justify-content-end">
        <button type="submit" class="btn btn-sm btn-navy"><i class="bi bi-search me-1"></i>Filter</button>
        <a href="riwayat_penjualan.php?all=1" class="btn btn-sm btn-outline-secondary">Semua</a>
        <a href="kasir.php" class="btn btn-sm btn-emerald"><i class="bi bi-plus-lg"></i></a>
      </div>
    </form>
  </div>
</div>

<!-- Ringkasan -->
<div class="row g-3 mb-3">
  <div class="col-md-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Jumlah Transaksi</div>
        <div class="stat-value"><?= angka(count($sales)) ?></div>
      </div>
      <div class="stat-icon navy"><i class="bi bi-receipt"></i></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Total Omzet (Filter)</div>
        <div class="stat-value text-success"><?= rupiah($sumOmzet) ?></div>
      </div>
      <div class="stat-icon green"><i class="bi bi-cash-coin"></i></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Laba Kotor (Filter)</div>
        <div class="stat-value"><?= rupiah($sumOmzet - $sumModal) ?></div>
      </div>
      <div class="stat-icon navy"><i class="bi bi-graph-up"></i></div>
    </div>
  </div>
</div>

<!-- Tabel Riwayat -->
<div class="card card-clean">
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>No. Transaksi</th>
          <th>Tanggal</th>
          <th>Pembeli</th>
          <th class="text-center">Item</th>
          <th class="text-end">Total Bayar</th>
          <th>Metode</th>
          <th>Pengiriman</th>
          <th class="text-center">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($sales)): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Belum ada transaksi pada periode ini.</td></tr>
        <?php else: ?>
          <?php foreach ($sales as $s):
            $items = $detailsBySale[$s['id']] ?? [];
          ?>
            <tr>
              <td class="fw-semibold" style="color:var(--navy-800);"><?= e($s['no_transaksi']) ?></td>
              <td class="small"><?= e(tanggal_indo($s['tanggal_penjualan'], true)) ?></td>
              <td>
                <div class="fw-medium"><?= e($s['nama_pembeli']) ?></div>
                <small class="text-muted">Kasir: <?= e($s['nama_kasir'] ?? '-') ?></small>
              </td>
              <td class="text-center"><?= angka($s['total_item']) ?></td>
              <td class="text-end fw-semibold text-success"><?= rupiah($s['total_bayar']) ?></td>
              <td><span class="badge badge-soft-navy"><?= e($s['metode_pembayaran']) ?></span></td>
              <td>
                <?php if (!empty($s['pengiriman_id'])): ?>
                  <span class="badge badge-soft-success"><?= e($s['status_pengiriman']) ?></span>
                <?php else: ?>
                  <a href="pengiriman.php?penjualan_id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.74rem;">
                    <i class="bi bi-truck me-1"></i>Kirim
                  </a>
                <?php endif; ?>
              </td>
              <td class="text-center text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-navy py-0 px-2"
                        onclick='showDetailSale(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($items, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                        data-bs-toggle="modal" data-bs-target="#modalDetailSale" title="Lihat Detail">
                  <i class="bi bi-eye"></i>
                </button>
                <a href="nota.php?id=<?= (int)$s['id'] ?>" target="_blank" class="btn btn-sm btn-outline-success py-0 px-2" title="Cetak Nota">
                  <i class="bi bi-printer"></i>
                </a>
                <?php if (is_admin()): ?>
                  <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2"
                          onclick='openEditSale(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($items, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                          data-bs-toggle="modal" data-bs-target="#modalEditSale" title="Edit Transaksi">
                    <i class="bi bi-pencil-square"></i>
                  </button>
                  <form method="post" class="d-inline" onsubmit="return confirm('Hapus transaksi <?= e($s['no_transaksi']) ?>? Stok barang akan dikembalikan otomatis.')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus Transaksi">
                      <i class="bi bi-trash"></i>
                    </button>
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

<!-- Modal Detail Transaksi -->
<div class="modal fade" id="modalDetailSale" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="detModalTitle" style="color:var(--navy-800);">Detail Transaksi</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="detModalBody"></div>
      <div class="modal-footer">
        <a href="#" id="detModalPrintBtn" target="_blank" class="btn btn-emerald btn-sm"><i class="bi bi-printer me-1"></i>Cetak Nota</a>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<?php if (is_admin()): ?>
<!-- Modal Edit Transaksi -->
<div class="modal fade" id="modalEditSale" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <form method="post" class="modal-content" id="formEditSale">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" id="editSaleId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="editSaleTitle" style="color:var(--navy-800);">Edit Transaksi Penjualan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-light border small py-2 mb-3">
          <i class="bi bi-info-circle text-primary me-1"></i>
          Perubahan item atau jumlah barang akan otomatis menyesuaikan stok barang dan riwayat stok keluar secara konsisten.
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">No. Transaksi</label>
            <input type="text" id="editNoTrx" class="form-control form-control-sm bg-light" readonly>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">Tanggal &amp; Jam <span class="text-danger">*</span></label>
            <input type="datetime-local" name="tanggal_penjualan" id="editTgl" class="form-control form-control-sm" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">Pelanggan Tersimpan</label>
            <select name="pelanggan_id" id="editPelanggan" class="form-select form-select-sm" onchange="onEditPelangganChange()">
              <option value="0">-- Pembeli Umum --</option>
              <?php foreach ($pelangganList as $pl): ?>
                <option value="<?= (int)$pl['id'] ?>" data-nama="<?= e($pl['nama_pelanggan']) ?>"><?= e($pl['nama_pelanggan']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">Nama Pembeli <span class="text-danger">*</span></label>
            <input type="text" name="nama_pembeli" id="editNamaPembeli" class="form-control form-control-sm" required>
          </div>
        </div>

        <div class="table-responsive mb-2">
          <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light small">
              <tr>
                <th style="width:34%;">Barang</th>
                <th style="width:12%;" class="text-center">Jumlah</th>
                <th style="width:17%;">Harga Modal (Rp)</th>
                <th style="width:17%;">Harga Jual (Rp)</th>
                <th style="width:15%;" class="text-end">Subtotal</th>
                <th style="width:5%;"></th>
              </tr>
            </thead>
            <tbody id="editSaleItemsBody"></tbody>
          </table>
        </div>

        <div class="mb-3">
          <button type="button" class="btn btn-sm btn-outline-navy" onclick="addEditSaleRow()">
            <i class="bi bi-plus-lg me-1"></i>Tambah Barang
          </button>
        </div>

        <div class="row g-3 align-items-end">
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">Metode Pembayaran</label>
            <select name="metode_pembayaran" id="editMetode" class="form-select form-select-sm" onchange="onEditMetodeChange()">
              <option value="Tunai">Tunai</option>
              <option value="Transfer">Transfer</option>
              <option value="QRIS">QRIS</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">Jumlah Bayar (Rp)</label>
            <input type="number" name="jumlah_bayar" id="editJumlahBayar" class="form-control form-control-sm fw-bold" min="0" step="10" oninput="recalcEditSale()" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">Catatan</label>
            <input type="text" name="catatan" id="editCatatan" class="form-control form-control-sm" placeholder="Catatan opsional">
          </div>
          <div class="col-md-3">
            <div class="p-2 px-3 rounded-3" style="background:var(--navy-100);">
              <div class="d-flex justify-content-between small">
                <span>Total Bayar</span>
                <strong class="text-success" id="editTotalDisplay">Rp 0</strong>
              </div>
              <div class="d-flex justify-content-between small">
                <span>Kembalian</span>
                <strong id="editKembaliDisplay">Rp 0</strong>
              </div>
            </div>
          </div>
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

<?php
$barangJson = json_encode($barangList, JSON_UNESCAPED_UNICODE);
$extraScripts = <<<HTML
<script>
const masterBarang = {$barangJson};

function escHtml(str) {
  return String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

function showDetailSale(sale, items) {
  document.getElementById('detModalTitle').textContent = 'Detail Transaksi ' + sale.no_transaksi;
  document.getElementById('detModalPrintBtn').href = 'nota.php?id=' + sale.id;

  let rows = '';
  items.forEach(it => {
    rows += `<tr>
      <td>\${escHtml(it.nama_barang)}</td>
      <td class="text-center">\${it.jumlah} \${escHtml(it.satuan)}</td>
      <td class="text-end">\${formatRupiah(it.harga_jual)}</td>
      <td class="text-end fw-semibold">\${formatRupiah(it.subtotal)}</td>
    </tr>`;
  });

  document.getElementById('detModalBody').innerHTML = `
    <div class="row g-2 small mb-3">
      <div class="col-sm-6"><strong>Pembeli:</strong> \${escHtml(sale.nama_pembeli)}</div>
      <div class="col-sm-6"><strong>Tanggal:</strong> \${escHtml(sale.tanggal_penjualan)}</div>
      <div class="col-sm-6"><strong>Metode Bayar:</strong> \${escHtml(sale.metode_pembayaran)}</div>
      <div class="col-sm-6"><strong>Kasir:</strong> \${escHtml(sale.nama_kasir || '-')}</div>
    </div>
    <div class="table-responsive">
      <table class="table table-sm table-bordered mb-0">
        <thead class="table-light">
          <tr><th>Barang</th><th class="text-center">Jumlah</th><th class="text-end">Harga</th><th class="text-end">Subtotal</th></tr>
        </thead>
        <tbody>\${rows}</tbody>
        <tfoot>
          <tr><th colspan="3" class="text-end">Total Pembayaran</th><th class="text-end text-success">\${formatRupiah(sale.total_bayar)}</th></tr>
          <tr><td colspan="3" class="text-end small text-muted">Jumlah Dibayar / Kembalian</td><td class="text-end small">\${formatRupiah(sale.jumlah_bayar)} / \${formatRupiah(sale.kembalian)}</td></tr>
        </tfoot>
      </table>
    </div>
  `;
}

function buildBarangOptions(selectedId) {
  let html = '<option value="">-- Pilih Barang --</option>';
  masterBarang.forEach(b => {
    const sel = String(b.id) === String(selectedId) ? 'selected' : '';
    html += `<option value="\${b.id}" data-harga="\${Math.round(b.harga_jual)}" \${sel}>\${escHtml(b.kode_barang)} - \${escHtml(b.nama_barang)} (Stok: \${b.stok} \${escHtml(b.satuan)})</option>`;
  });
  return html;
}

function addEditSaleRow(item = null) {
  const tbody = document.getElementById('editSaleItemsBody');
  if (!tbody) return;
  const bid = item ? item.barang_id : '';
  const qty = item ? item.jumlah : 1;
  const mdl = item ? Math.round(item.harga_modal) : 0;
  const hrg = item ? Math.round(item.harga_jual) : 0;

  const tr = document.createElement('tr');
  tr.className = 'edit-sale-row';
  tr.innerHTML = `
    <td>
      <select name="barang_id[]" class="form-select form-select-sm edit-sel-brg" required>
        \${buildBarangOptions(bid)}
      </select>
    </td>
    <td>
      <input type="number" name="jumlah[]" class="form-control form-control-sm text-center edit-inp-qty" min="1" value="\${qty}" required oninput="recalcEditSale()">
    </td>
    <td>
      <input type="number" name="harga_modal[]" class="form-control form-control-sm edit-inp-mdl" min="0" step="10" value="\${mdl}" required oninput="recalcEditSale()">
    </td>
    <td>
      <input type="number" name="harga_jual[]" class="form-control form-control-sm edit-inp-hrg" min="0" step="10" value="\${hrg}" required oninput="recalcEditSale()">
    </td>
    <td class="text-end fw-semibold small edit-td-sub">Rp 0</td>
    <td class="text-center">
      <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeEditSaleRow(this)" title="Hapus baris"><i class="bi bi-x"></i></button>
    </td>
  `;
  tbody.appendChild(tr);
  recalcEditSale();
}

function onEditBrgChange(sel) {
  const opt = sel.options[sel.selectedIndex];
  const row = sel.closest('tr');
  if (opt && row && opt.dataset.harga !== undefined) {
    row.querySelector('.edit-inp-hrg').value = opt.dataset.harga;
  }
  recalcEditSale();
}

function removeEditSaleRow(btn) {
  const tbody = document.getElementById('editSaleItemsBody');
  if (tbody.querySelectorAll('tr.edit-sale-row').length <= 1) return;
  btn.closest('tr').remove();
  recalcEditSale();
}

function onEditPelangganChange() {
  const sel = document.getElementById('editPelanggan');
  const opt = sel.options[sel.selectedIndex];
  const inp = document.getElementById('editNamaPembeli');
  if (sel.value === '0') {
    inp.value = 'Pembeli Umum';
  } else if (opt && opt.dataset.nama) {
    inp.value = opt.dataset.nama;
  }
}

function onEditMetodeChange() {
  const metode = document.getElementById('editMetode').value;
  const inp = document.getElementById('editJumlahBayar');
  if (metode !== 'Tunai') {
    inp.readOnly = true;
  } else {
    inp.readOnly = false;
  }
  recalcEditSale();
}

function recalcEditSale() {
  let total = 0;
  document.querySelectorAll('#editSaleItemsBody tr.edit-sale-row').forEach(row => {
    const qty = Number(row.querySelector('.edit-inp-qty')?.value || 0);
    const hrg = Number(row.querySelector('.edit-inp-hrg')?.value || 0);
    const sub = qty * hrg;
    total += sub;
    const td = row.querySelector('.edit-td-sub');
    if (td) td.textContent = formatRupiah(sub);
  });

  const metode = document.getElementById('editMetode')?.value || 'Tunai';
  const inpBayar = document.getElementById('editJumlahBayar');
  if (inpBayar && metode !== 'Tunai') {
    inpBayar.value = Math.round(total);
  }
  const bayar = Number(inpBayar?.value || 0);
  const kembali = bayar - total;

  const totDisp = document.getElementById('editTotalDisplay');
  const kemDisp = document.getElementById('editKembaliDisplay');
  if (totDisp) totDisp.textContent = formatRupiah(total);
  if (kemDisp) {
    if (kembali < 0) {
      kemDisp.textContent = 'Kurang ' + formatRupiah(Math.abs(kembali));
      kemDisp.style.color = '#DC2626';
    } else {
      kemDisp.textContent = formatRupiah(kembali);
      kemDisp.style.color = '#198754';
    }
  }
}

function openEditSale(sale, items) {
  document.getElementById('editSaleTitle').textContent = 'Edit Transaksi ' + sale.no_transaksi;
  document.getElementById('editSaleId').value = sale.id;
  document.getElementById('editNoTrx').value = sale.no_transaksi;

  // Format 'YYYY-MM-DD HH:MM:SS' -> 'YYYY-MM-DDTHH:MM'
  const dt = String(sale.tanggal_penjualan || '').replace(' ', 'T').slice(0, 16);
  document.getElementById('editTgl').value = dt;
  document.getElementById('editPelanggan').value = sale.pelanggan_id || '0';
  document.getElementById('editNamaPembeli').value = sale.nama_pembeli || 'Pembeli Umum';
  document.getElementById('editMetode').value = sale.metode_pembayaran || 'Tunai';
  document.getElementById('editJumlahBayar').value = Math.round(sale.jumlah_bayar || sale.total_bayar || 0);
  document.getElementById('editCatatan').value = sale.catatan || '';

  const tbody = document.getElementById('editSaleItemsBody');
  tbody.innerHTML = '';
  if (items && items.length > 0) {
    items.forEach(it => addEditSaleRow(it));
  } else {
    addEditSaleRow();
  }
  onEditMetodeChange();
}
</script>
HTML;

include __DIR__ . '/includes/footer.php';
