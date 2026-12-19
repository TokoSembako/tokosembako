<?php
require_once __DIR__ . '/config/app.php';
require_login();

$pageTitle  = 'Biaya Transportasi & Pengiriman';
$activeMenu = 'pengiriman';
$pdo        = db();

// Proses POST (Tambah / Edit / Ubah Status / Hapus)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id          = (int) ($_POST['id'] ?? 0);
        $penjualanId = (int) ($_POST['penjualan_id'] ?? 0);
        $pelangganId = (int) ($_POST['pelanggan_id'] ?? 0);
        $tanggal     = trim((string) ($_POST['tanggal_pengiriman'] ?? date('Y-m-d')));
        $namaPembeli = trim((string) ($_POST['nama_pembeli'] ?? ''));
        $alamat      = trim((string) ($_POST['alamat_pengiriman'] ?? ''));
        $kendaraan   = trim((string) ($_POST['kendaraan_pengemudi'] ?? ''));
        $status      = $_POST['status_pengiriman'] ?? 'Diproses';
        $catatan     = trim((string) ($_POST['catatan'] ?? ''));

        $bensin      = max(0, (float) ($_POST['biaya_bensin'] ?? 0));
        $parkir      = max(0, (float) ($_POST['biaya_parkir'] ?? 0));
        $bongkar     = max(0, (float) ($_POST['biaya_bongkar_muat'] ?? 0));
        $lainnya     = max(0, (float) ($_POST['biaya_lainnya'] ?? 0));
        $totalBiaya  = $bensin + $parkir + $bongkar + $lainnya;

        if (!in_array($status, ['Diproses', 'Dalam Pengiriman', 'Selesai'], true)) {
            $status = 'Diproses';
        }
        if ($namaPembeli === '' || $alamat === '') {
            set_flash('danger', 'Nama pembeli dan alamat pengiriman wajib diisi.');
            redirect('pengiriman.php');
        }

        try {
            $pdo->beginTransaction();

            // Pastikan transaksi penjualan tidak tercatat dua kali pada pengiriman (cegah double counting!)
            if ($penjualanId > 0) {
                $stmtDup = $pdo->prepare("SELECT id, no_pengiriman FROM pengiriman WHERE penjualan_id = ? AND id <> ? LIMIT 1");
                $stmtDup->execute([$penjualanId, $id]);
                $dup = $stmtDup->fetch();
                if ($dup) {
                    throw new RuntimeException("Transaksi ini sudah memiliki data pengiriman ({$dup['no_pengiriman']}). Biaya pengiriman tidak boleh dicatat ganda untuk transaksi yang sama.");
                }
            }

            if ($id > 0) {
                $stmtUpd = $pdo->prepare("
                    UPDATE pengiriman
                    SET penjualan_id = ?, tanggal_pengiriman = ?, pelanggan_id = ?, nama_pembeli = ?,
                        alamat_pengiriman = ?, kendaraan_pengemudi = ?, status_pengiriman = ?, catatan = ?
                    WHERE id = ?
                ");
                $stmtUpd->execute([
                    $penjualanId > 0 ? $penjualanId : null,
                    $tanggal,
                    $pelangganId > 0 ? $pelangganId : null,
                    $namaPembeli, $alamat, $kendaraan !== '' ? $kendaraan : null,
                    $status, $catatan !== '' ? $catatan : null, $id
                ]);

                $stmtBiaya = $pdo->prepare("
                    UPDATE biaya_pengiriman
                    SET biaya_bensin = ?, biaya_parkir = ?, biaya_bongkar_muat = ?, biaya_lainnya = ?, total_biaya = ?
                    WHERE pengiriman_id = ?
                ");
                $stmtBiaya->execute([$bensin, $parkir, $bongkar, $lainnya, $totalBiaya, $id]);

                log_activity('UPDATE', 'Pengiriman', "Memperbarui pengiriman ID #{$id} ({$namaPembeli}, biaya " . rupiah($totalBiaya) . ", status: {$status})");
                set_flash('success', 'Data pengiriman & biaya transportasi berhasil diperbarui.');
            } else {
                $noKrm = generate_no_dokumen('KRM', 'pengiriman', 'no_pengiriman', $tanggal);
                $stmtIns = $pdo->prepare("
                    INSERT INTO pengiriman
                      (no_pengiriman, penjualan_id, tanggal_pengiriman, pelanggan_id, nama_pembeli, alamat_pengiriman, kendaraan_pengemudi, status_pengiriman, catatan, user_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmtIns->execute([
                    $noKrm,
                    $penjualanId > 0 ? $penjualanId : null,
                    $tanggal,
                    $pelangganId > 0 ? $pelangganId : null,
                    $namaPembeli, $alamat, $kendaraan !== '' ? $kendaraan : null,
                    $status, $catatan !== '' ? $catatan : null, current_user()['id']
                ]);
                $krmId = (int) $pdo->lastInsertId();

                $pdo->prepare("
                    INSERT INTO biaya_pengiriman (pengiriman_id, biaya_bensin, biaya_parkir, biaya_bongkar_muat, biaya_lainnya, total_biaya)
                    VALUES (?, ?, ?, ?, ?, ?)
                ")->execute([$krmId, $bensin, $parkir, $bongkar, $lainnya, $totalBiaya]);

                log_activity('CREATE', 'Pengiriman', "Mencatat pengiriman {$noKrm} untuk {$namaPembeli} (total biaya transportasi: " . rupiah($totalBiaya) . ")");
                set_flash('success', "Pengiriman {$noKrm} berhasil dicatat. Total biaya transportasi: " . rupiah($totalBiaya));
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', $e->getMessage());
        }
        redirect('pengiriman.php');
    }

    if ($action === 'status') {
        $id     = (int) ($_POST['id'] ?? 0);
        $status = $_POST['status_pengiriman'] ?? 'Diproses';
        if (in_array($status, ['Diproses', 'Dalam Pengiriman', 'Selesai'], true)) {
            $pdo->prepare("UPDATE pengiriman SET status_pengiriman = ? WHERE id = ?")->execute([$status, $id]);
            log_activity('STATUS', 'Pengiriman', "Mengubah status pengiriman ID #{$id} menjadi {$status}");
            set_flash('success', "Status pengiriman berhasil diubah menjadi {$status}.");
        }
        redirect('pengiriman.php');
    }

    if ($action === 'delete') {
        if (!is_admin()) {
            set_flash('warning', 'Hanya Admin yang dapat menghapus data pengiriman.');
            redirect('pengiriman.php');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM pengiriman WHERE id = ?")->execute([$id]);
        log_activity('DELETE', 'Pengiriman', "Menghapus data pengiriman ID #{$id}");
        set_flash('success', 'Data pengiriman berhasil dihapus.');
        redirect('pengiriman.php');
    }
}

// Prefill jika datang dari tombol "Catat Pengiriman" pada transaksi penjualan
$prefillSale = null;
if (!empty($_GET['penjualan_id'])) {
    $st = $pdo->prepare("
        SELECT p.id, p.no_transaksi, p.pelanggan_id, p.nama_pembeli, pl.alamat
        FROM penjualan p
        LEFT JOIN pelanggan pl ON pl.id = p.pelanggan_id
        WHERE p.id = ?
    ");
    $st->execute([(int) $_GET['penjualan_id']]);
    $prefillSale = $st->fetch();
}

// Filter daftar pengiriman
$filterStatus = $_GET['status'] ?? '';
$q            = trim((string) ($_GET['q'] ?? ''));

$where = [];
$params = [];
if (in_array($filterStatus, ['Diproses', 'Dalam Pengiriman', 'Selesai'], true)) {
    $where[] = "p.status_pengiriman = ?";
    $params[] = $filterStatus;
}
if ($q !== '') {
    $where[] = "(p.no_pengiriman LIKE ? OR p.nama_pembeli LIKE ? OR p.alamat_pengiriman LIKE ?)";
    $like = "%{$q}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmt = $pdo->prepare("
    SELECT p.*, bp.biaya_bensin, bp.biaya_parkir, bp.biaya_bongkar_muat, bp.biaya_lainnya, bp.total_biaya,
           pj.no_transaksi
    FROM pengiriman p
    INNER JOIN biaya_pengiriman bp ON bp.pengiriman_id = p.id
    LEFT JOIN penjualan pj ON pj.id = p.penjualan_id
    {$whereSql}
    ORDER BY p.tanggal_pengiriman DESC, p.id DESC
    LIMIT 150
");
$stmt->execute($params);
$shipments = $stmt->fetchAll();

// Transaksi penjualan yang belum memiliki pengiriman (untuk pilihan dropdown)
$availableSales = $pdo->query("
    SELECT pj.id, pj.no_transaksi, pj.tanggal_penjualan, pj.pelanggan_id, pj.nama_pembeli, pj.total_bayar, pl.alamat
    FROM penjualan pj
    LEFT JOIN pengiriman k ON k.penjualan_id = pj.id
    LEFT JOIN pelanggan pl ON pl.id = pj.pelanggan_id
    WHERE k.id IS NULL
    ORDER BY pj.tanggal_penjualan DESC
    LIMIT 50
")->fetchAll();

$pelangganList = $pdo->query("SELECT id, nama_pelanggan, alamat FROM pelanggan ORDER BY nama_pelanggan ASC")->fetchAll();
$nextNoKrm     = generate_no_dokumen('KRM', 'pengiriman', 'no_pengiriman');

$sumTransport = array_sum(array_column($shipments, 'total_biaya'));
$countProses  = count(array_filter($shipments, fn($x) => $x['status_pengiriman'] !== 'Selesai'));

include __DIR__ . '/includes/header.php';
?>

<!-- Ringkasan -->
<div class="row g-3 mb-3">
  <div class="col-md-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Total Pengiriman</div>
        <div class="stat-value"><?= angka(count($shipments)) ?></div>
      </div>
      <div class="stat-icon navy"><i class="bi bi-truck"></i></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Sedang Diproses / Dikirim</div>
        <div class="stat-value text-warning-emphasis"><?= angka($countProses) ?></div>
      </div>
      <div class="stat-icon amber"><i class="bi bi-clock-history"></i></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="stat-card">
      <div>
        <div class="stat-label">Total Biaya Transportasi</div>
        <div class="stat-value text-success"><?= rupiah($sumTransport) ?></div>
      </div>
      <div class="stat-icon green"><i class="bi bi-fuel-pump"></i></div>
    </div>
  </div>
</div>

<!-- Filter & Tombol Tambah -->
<div class="card card-clean mb-3">
  <div class="card-body py-3">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-5">
        <label class="form-label small fw-medium mb-1">Cari Pengiriman</label>
        <input type="text" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="No. pengiriman, nama pembeli, atau alamat...">
      </div>
      <div class="col-md-3">
        <label class="form-label small fw-medium mb-1">Status Pengiriman</label>
        <select name="status" class="form-select form-select-sm">
          <option value="">Semua Status</option>
          <option value="Diproses" <?= $filterStatus === 'Diproses' ? 'selected' : '' ?>>Diproses</option>
          <option value="Dalam Pengiriman" <?= $filterStatus === 'Dalam Pengiriman' ? 'selected' : '' ?>>Dalam Pengiriman</option>
          <option value="Selesai" <?= $filterStatus === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
        </select>
      </div>
      <div class="col-md-4 d-flex gap-2 justify-content-md-end">
        <button type="submit" class="btn btn-sm btn-navy"><i class="bi bi-search me-1"></i>Filter</button>
        <a href="pengiriman.php" class="btn btn-sm btn-outline-secondary">Reset</a>
        <button type="button" class="btn btn-sm btn-emerald" data-bs-toggle="modal" data-bs-target="#modalPengiriman" onclick="openAddPengiriman()">
          <i class="bi bi-plus-lg me-1"></i>Catat Pengiriman
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Tabel Pengiriman -->
<div class="card card-clean">
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>No. Pengiriman</th>
          <th>Tanggal</th>
          <th>Pembeli &amp; Alamat</th>
          <th>Kendaraan / Pengemudi</th>
          <th class="text-end">Rincian Biaya</th>
          <th class="text-end">Total Transport</th>
          <th>Status</th>
          <th class="text-center">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($shipments)): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Belum ada data pengiriman.</td></tr>
        <?php else: ?>
          <?php foreach ($shipments as $s): ?>
            <tr>
              <td>
                <div class="fw-semibold" style="color:var(--navy-800);"><?= e($s['no_pengiriman']) ?></div>
                <?php if (!empty($s['no_transaksi'])): ?>
                  <span class="badge badge-soft-navy" style="font-size:0.68rem;"><?= e($s['no_transaksi']) ?></span>
                <?php endif; ?>
              </td>
              <td class="small"><?= e(tanggal_indo($s['tanggal_pengiriman'])) ?></td>
              <td>
                <div class="fw-semibold"><?= e($s['nama_pembeli']) ?></div>
                <div class="small text-muted"><?= e($s['alamat_pengiriman']) ?></div>
              </td>
              <td class="small"><?= e($s['kendaraan_pengemudi'] ?: '-') ?></td>
              <td class="text-end small text-muted">
                Bensin: <?= rupiah($s['biaya_bensin']) ?><br>
                Parkir: <?= rupiah($s['biaya_parkir']) ?> &bull; Bongkar: <?= rupiah($s['biaya_bongkar_muat']) ?>
                <?php if ((float)$s['biaya_lainnya'] > 0): ?>
                  <br>Lain: <?= rupiah($s['biaya_lainnya']) ?>
                <?php endif; ?>
              </td>
              <td class="text-end fw-bold" style="color:var(--navy-800);"><?= rupiah($s['total_biaya']) ?></td>
              <td>
                <form method="post" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                  <select name="status_pengiriman" class="form-select form-select-sm" style="min-width:140px;" onchange="this.form.submit()">
                    <?php foreach (['Diproses', 'Dalam Pengiriman', 'Selesai'] as $stOpt): ?>
                      <option value="<?= $stOpt ?>" <?= $s['status_pengiriman'] === $stOpt ? 'selected' : '' ?>><?= $stOpt ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td class="text-center text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-navy py-0 px-2"
                        onclick='openEditPengiriman(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                        data-bs-toggle="modal" data-bs-target="#modalPengiriman" title="Edit">
                  <i class="bi bi-pencil-square"></i>
                </button>
                <?php if (is_admin()): ?>
                  <form method="post" class="d-inline" onsubmit="return confirm('Hapus pengiriman <?= e($s['no_pengiriman']) ?>?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus">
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

<!-- Modal Tambah / Edit Pengiriman -->
<div class="modal fade" id="modalPengiriman" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="krmId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="krmModalTitle" style="color:var(--navy-800);">Catat Pengiriman &amp; Biaya Transportasi</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-light border small py-2 mb-3">
          <i class="bi bi-info-circle text-primary me-1"></i>
          Biaya transportasi di sini otomatis masuk ke perhitungan <strong>Laba Bersih</strong>. Setiap transaksi hanya dapat ditautkan ke satu catatan pengiriman agar tidak terjadi penghitungan ganda.
        </div>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label small fw-medium">No. Pengiriman (Otomatis)</label>
            <input type="text" id="krmNo" class="form-control bg-light" value="<?= e($nextNoKrm) ?>" readonly>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium">Tanggal Pengiriman <span class="text-danger">*</span></label>
            <input type="date" name="tanggal_pengiriman" id="krmTanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium">Status Pengiriman</label>
            <select name="status_pengiriman" id="krmStatus" class="form-select">
              <option value="Diproses">Diproses</option>
              <option value="Dalam Pengiriman">Dalam Pengiriman</option>
              <option value="Selesai">Selesai</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-medium">Tautkan Transaksi Penjualan (Opsional)</label>
            <select name="penjualan_id" id="krmPenjualan" class="form-select" onchange="onSelectSaleKrm()">
              <option value="0">-- Pengiriman Mandiri / Tanpa Tautan --</option>
              <?php foreach ($availableSales as $as): ?>
                <option value="<?= (int)$as['id'] ?>"
                        data-pel="<?= (int)($as['pelanggan_id'] ?? 0) ?>"
                        data-nama="<?= e($as['nama_pembeli']) ?>"
                        data-alamat="<?= e($as['alamat'] ?? '') ?>">
                  <?= e($as['no_transaksi'] . ' - ' . $as['nama_pembeli'] . ' (' . rupiah($as['total_bayar']) . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-medium">Pelanggan (Opsional)</label>
            <select name="pelanggan_id" id="krmPelanggan" class="form-select" onchange="onSelectPelKrm()">
              <option value="0">-- Pilih Pelanggan --</option>
              <?php foreach ($pelangganList as $pl): ?>
                <option value="<?= (int)$pl['id'] ?>" data-nama="<?= e($pl['nama_pelanggan']) ?>" data-alamat="<?= e($pl['alamat'] ?? '') ?>">
                  <?= e($pl['nama_pelanggan']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-medium">Nama Pembeli <span class="text-danger">*</span></label>
            <input type="text" name="nama_pembeli" id="krmNama" class="form-control" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-medium">No. Kendaraan / Nama Pengemudi (Opsional)</label>
            <input type="text" name="kendaraan_pengemudi" id="krmKendaraan" class="form-control" placeholder="Contoh: B 9123 KDA - Pak Joko">
          </div>
          <div class="col-12">
            <label class="form-label small fw-medium">Alamat Pengiriman <span class="text-danger">*</span></label>
            <textarea name="alamat_pengiriman" id="krmAlamat" class="form-control" rows="2" required></textarea>
          </div>

          <div class="col-12"><hr class="my-1"><strong class="small text-muted">RINCIAN BIAYA TRANSPORTASI</strong></div>

          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium">Biaya Bensin (Rp)</label>
            <input type="number" name="biaya_bensin" id="krmBensin" class="form-control" min="0" step="10" value="0" oninput="recalcKrm()">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium">Biaya Parkir (Rp)</label>
            <input type="number" name="biaya_parkir" id="krmParkir" class="form-control" min="0" step="10" value="0" oninput="recalcKrm()">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium">Bongkar Muat (Rp)</label>
            <input type="number" name="biaya_bongkar_muat" id="krmBongkar" class="form-control" min="0" step="10" value="0" oninput="recalcKrm()">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-medium">Biaya Lainnya (Rp)</label>
            <input type="number" name="biaya_lainnya" id="krmLain" class="form-control" min="0" step="10" value="0" oninput="recalcKrm()">
          </div>
          <div class="col-12">
            <div class="d-flex justify-content-between align-items-center p-2 px-3 rounded-3" style="background:var(--navy-100);">
              <span class="fw-semibold small" style="color:var(--navy-800);">Total Biaya Transportasi</span>
              <span class="h5 mb-0 fw-bold text-success" id="krmTotalDisplay">Rp 0</span>
            </div>
          </div>
          <div class="col-12">
            <label class="form-label small fw-medium">Catatan</label>
            <input type="text" name="catatan" id="krmCatatan" class="form-control" placeholder="Catatan tambahan pengiriman...">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-emerald"><i class="bi bi-save me-1"></i>Simpan Pengiriman</button>
      </div>
    </form>
  </div>
</div>

<?php
$nextNoJs     = json_encode($nextNoKrm);
$todayJs      = json_encode(date('Y-m-d'));
$prefillJs    = json_encode($prefillSale ?: null, JSON_UNESCAPED_UNICODE);
$extraScripts = <<<HTML
<script>
function recalcKrm() {
  const tot = Number(document.getElementById('krmBensin').value || 0)
            + Number(document.getElementById('krmParkir').value || 0)
            + Number(document.getElementById('krmBongkar').value || 0)
            + Number(document.getElementById('krmLain').value || 0);
  document.getElementById('krmTotalDisplay').textContent = formatRupiah(tot);
}

function onSelectSaleKrm() {
  const sel = document.getElementById('krmPenjualan');
  const opt = sel.options[sel.selectedIndex];
  if (sel.value !== '0' && opt) {
    document.getElementById('krmNama').value = opt.dataset.nama || '';
    if (opt.dataset.pel) document.getElementById('krmPelanggan').value = opt.dataset.pel;
    if (opt.dataset.alamat) document.getElementById('krmAlamat').value = opt.dataset.alamat;
  }
}

function onSelectPelKrm() {
  const sel = document.getElementById('krmPelanggan');
  const opt = sel.options[sel.selectedIndex];
  if (sel.value !== '0' && opt) {
    document.getElementById('krmNama').value = opt.dataset.nama || '';
    if (opt.dataset.alamat) document.getElementById('krmAlamat').value = opt.dataset.alamat;
  }
}

function openAddPengiriman() {
  document.getElementById('krmModalTitle').textContent = 'Catat Pengiriman & Biaya Transportasi';
  document.getElementById('krmId').value = '0';
  document.getElementById('krmNo').value = {$nextNoJs};
  document.getElementById('krmTanggal').value = {$todayJs};
  document.getElementById('krmStatus').value = 'Diproses';
  document.getElementById('krmPenjualan').value = '0';
  document.getElementById('krmPelanggan').value = '0';
  document.getElementById('krmNama').value = '';
  document.getElementById('krmAlamat').value = '';
  document.getElementById('krmKendaraan').value = '';
  document.getElementById('krmBensin').value = '0';
  document.getElementById('krmParkir').value = '0';
  document.getElementById('krmBongkar').value = '0';
  document.getElementById('krmLain').value = '0';
  document.getElementById('krmCatatan').value = '';
  recalcKrm();
}

function openEditPengiriman(s) {
  document.getElementById('krmModalTitle').textContent = 'Edit Pengiriman ' + s.no_pengiriman;
  document.getElementById('krmId').value = s.id;
  document.getElementById('krmNo').value = s.no_pengiriman;
  document.getElementById('krmTanggal').value = s.tanggal_pengiriman;
  document.getElementById('krmStatus').value = s.status_pengiriman;
  const selSale = document.getElementById('krmPenjualan');
  if (s.penjualan_id && !Array.from(selSale.options).some(o => o.value == s.penjualan_id)) {
    const opt = new Option((s.no_transaksi || ('TRX #' + s.penjualan_id)) + ' (Tertaut)', s.penjualan_id, true, true);
    selSale.add(opt);
  }
  selSale.value = s.penjualan_id || '0';
  document.getElementById('krmPelanggan').value = s.pelanggan_id || '0';
  document.getElementById('krmNama').value = s.nama_pembeli;
  document.getElementById('krmAlamat').value = s.alamat_pengiriman;
  document.getElementById('krmKendaraan').value = s.kendaraan_pengemudi || '';
  document.getElementById('krmBensin').value = Math.round(s.biaya_bensin);
  document.getElementById('krmParkir').value = Math.round(s.biaya_parkir);
  document.getElementById('krmBongkar').value = Math.round(s.biaya_bongkar_muat);
  document.getElementById('krmLain').value = Math.round(s.biaya_lainnya);
  document.getElementById('krmCatatan').value = s.catatan || '';
  recalcKrm();
}

// Auto-buka modal jika dipanggil dari tombol "Catat Pengiriman" pada transaksi
const prefillSale = {$prefillJs};
if (prefillSale) {
  document.addEventListener('DOMContentLoaded', () => {
    openAddPengiriman();
    const sel = document.getElementById('krmPenjualan');
    sel.value = prefillSale.id;
    document.getElementById('krmNama').value = prefillSale.nama_pembeli || '';
    document.getElementById('krmPelanggan').value = prefillSale.pelanggan_id || '0';
    document.getElementById('krmAlamat').value = prefillSale.alamat || '';
    const modal = new bootstrap.Modal(document.getElementById('modalPengiriman'));
    modal.show();
  });
}
</script>
HTML;

include __DIR__ . '/includes/footer.php';
