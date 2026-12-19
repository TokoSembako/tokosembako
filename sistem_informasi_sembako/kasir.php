<?php
require_once __DIR__ . '/config/app.php';
require_login();

$pageTitle  = 'Transaksi Penjualan (Kasir)';
$activeMenu = 'kasir';
$pdo        = db();

// Proses Simpan Transaksi Penjualan (Harga Modal & Harga Jual diinput di Kasir)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'checkout') {
    verify_csrf();

    $tanggalPenjualan = trim((string) ($_POST['tanggal_penjualan'] ?? date('Y-m-d\TH:i')));
    $pelangganId      = (int) ($_POST['pelanggan_id'] ?? 0);
    $namaPembeli      = trim((string) ($_POST['nama_pembeli'] ?? 'Pembeli Umum'));
    $metode           = $_POST['metode_pembayaran'] ?? 'Tunai';
    $jumlahBayar      = (float) ($_POST['jumlah_bayar'] ?? 0);
    $catatan          = trim((string) ($_POST['catatan'] ?? ''));
    $cartJson         = (string) ($_POST['cart_json'] ?? '[]');

    if ($namaPembeli === '') {
        $namaPembeli = 'Pembeli Umum';
    }
    if (!in_array($metode, ['Tunai', 'Transfer', 'QRIS'], true)) {
        $metode = 'Tunai';
    }

    $cart = json_decode($cartJson, true);
    if (!is_array($cart) || empty($cart)) {
        set_flash('danger', 'Keranjang belanja masih kosong. Pilih minimal 1 barang.');
        redirect('kasir.php');
    }

    $cartItems = [];
    foreach ($cart as $row) {
        $bid        = (int) ($row['id'] ?? 0);
        $qty        = (int) ($row['qty'] ?? 0);
        $hargaModal = (float) ($row['harga_modal'] ?? 0);
        $hargaJual  = (float) ($row['harga_jual'] ?? 0);
        if ($bid > 0 && $qty > 0) {
            if ($hargaModal < 0 || $hargaJual < 0) {
                set_flash('danger', 'Harga modal dan harga jual tidak boleh bernilai negatif.');
                redirect('kasir.php');
            }
            $cartItems[] = [
                'id'          => $bid,
                'qty'         => $qty,
                'harga_modal' => $hargaModal,
                'harga_jual'  => $hargaJual,
            ];
        }
    }
    if (empty($cartItems)) {
        set_flash('danger', 'Jumlah barang pada transaksi harus lebih dari 0.');
        redirect('kasir.php');
    }

    $tglTs       = strtotime($tanggalPenjualan) ?: time();
    $tglSql      = date('Y-m-d H:i:s', $tglTs);
    $tglDateOnly = date('Y-m-d', $tglTs);

    try {
        $pdo->beginTransaction();

        $stmtLock    = $pdo->prepare("SELECT id, kode_barang, nama_barang, satuan, stok FROM barang WHERE id = ? FOR UPDATE");
        $stmtUpdStok = $pdo->prepare("UPDATE barang SET stok = stok - ? WHERE id = ?");

        $validatedItems = [];
        $totalItem  = 0;
        $totalBayar = 0.0;
        $totalModal = 0.0;

        foreach ($cartItems as $ci) {
            $stmtLock->execute([$ci['id']]);
            $brg = $stmtLock->fetch();
            if (!$brg) {
                throw new RuntimeException("Barang ID #{$ci['id']} tidak ditemukan.");
            }
            if ((int) $brg['stok'] < $ci['qty']) {
                throw new RuntimeException("Stok '{$brg['nama_barang']}' tidak mencukupi (tersedia: {$brg['stok']} {$brg['satuan']}, diminta: {$ci['qty']}).");
            }

            // Kurangi stok secara langsung di dalam transaksi agar pemeriksaan multi-baris tetap akurat
            $stmtUpdStok->execute([$ci['qty'], (int) $brg['id']]);

            $hargaJual  = $ci['harga_jual'];
            $hargaModal = $ci['harga_modal'];
            $sub        = $ci['qty'] * $hargaJual;
            $subModal   = $ci['qty'] * $hargaModal;

            $totalItem  += $ci['qty'];
            $totalBayar += $sub;
            $totalModal += $subModal;

            $validatedItems[] = [
                'barang_id'      => (int) $brg['id'],
                'nama_barang'    => $brg['nama_barang'],
                'satuan'         => $brg['satuan'],
                'jumlah'         => $ci['qty'],
                'harga_jual'     => $hargaJual,
                'harga_modal'    => $hargaModal,
                'subtotal'       => $sub,
                'subtotal_modal' => $subModal,
            ];
        }

        if ($metode !== 'Tunai') {
            $jumlahBayar = $totalBayar;
        }
        if ($jumlahBayar < $totalBayar) {
            throw new RuntimeException('Jumlah pembayaran (' . rupiah($jumlahBayar) . ') kurang dari total tagihan (' . rupiah($totalBayar) . ').');
        }
        $kembalian = $jumlahBayar - $totalBayar;

        $noTransaksi = generate_no_dokumen('TRX', 'penjualan', 'no_transaksi', $tglDateOnly);

        $stmtTrx = $pdo->prepare("
            INSERT INTO penjualan
              (no_transaksi, tanggal_penjualan, pelanggan_id, nama_pembeli, total_item, total_bayar, total_modal, metode_pembayaran, jumlah_bayar, kembalian, catatan, user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtTrx->execute([
            $noTransaksi,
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
            current_user()['id'],
        ]);
        $penjualanId = (int) $pdo->lastInsertId();

        $stmtDet = $pdo->prepare("
            INSERT INTO detail_penjualan
              (penjualan_id, barang_id, nama_barang, satuan, jumlah, harga_jual, harga_modal, subtotal, subtotal_modal)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtStokKel = $pdo->prepare("
            INSERT INTO stok_keluar (tanggal, barang_id, jumlah, keterangan, jenis, penjualan_id, user_id)
            VALUES (?, ?, ?, ?, 'penjualan', ?, ?)
        ");

        foreach ($validatedItems as $it) {
            $stmtDet->execute([
                $penjualanId, $it['barang_id'], $it['nama_barang'], $it['satuan'],
                $it['jumlah'], $it['harga_jual'], $it['harga_modal'], $it['subtotal'], $it['subtotal_modal']
            ]);
            $stmtStokKel->execute([
                $tglDateOnly, $it['barang_id'], $it['jumlah'],
                "Penjualan {$noTransaksi}", $penjualanId, current_user()['id']
            ]);
        }

        $pdo->commit();
        log_activity('PENJUALAN', 'Kasir', "Transaksi {$noTransaksi} oleh {$namaPembeli} ({$totalItem} item, omzet " . rupiah($totalBayar) . ", modal " . rupiah($totalModal) . ", {$metode})");
        set_flash('success', "Transaksi {$noTransaksi} berhasil disimpan! Total: " . rupiah($totalBayar) . ($kembalian > 0 ? ' | Kembalian: ' . rupiah($kembalian) : ''));
        redirect("kasir.php?sukses_id={$penjualanId}");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Transaksi gagal: ' . $e->getMessage());
        redirect('kasir.php');
    }
}

// Ambil info transaksi sukses terakhir
$suksesTrx = null;
if (!empty($_GET['sukses_id'])) {
    $st = $pdo->prepare("SELECT id, no_transaksi, nama_pembeli, total_bayar, kembalian, metode_pembayaran FROM penjualan WHERE id = ?");
    $st->execute([(int) $_GET['sukses_id']]);
    $suksesTrx = $st->fetch();
}

$barangList = $pdo->query("
    SELECT b.id, b.kode_barang, b.nama_barang, b.satuan, b.harga_beli, b.stok, b.stok_minimum, b.kategori_id, k.nama_kategori
    FROM barang b
    LEFT JOIN kategori_barang k ON k.id = b.kategori_id
    ORDER BY b.nama_barang ASC
")->fetchAll();

$kategoriList  = $pdo->query("SELECT id, nama_kategori FROM kategori_barang ORDER BY nama_kategori ASC")->fetchAll();
$pelangganList = $pdo->query("SELECT id, nama_pelanggan, alamat FROM pelanggan ORDER BY nama_pelanggan ASC")->fetchAll();
$previewNoTrx  = generate_no_dokumen('TRX', 'penjualan', 'no_transaksi');

include __DIR__ . '/includes/header.php';
?>

<?php if ($suksesTrx): ?>
<div class="card card-clean border-success mb-3" style="border-left: 5px solid var(--green-600) !important;">
  <div class="card-body py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <div class="fw-bold text-success"><i class="bi bi-check-circle-fill me-1"></i>Transaksi <?= e($suksesTrx['no_transaksi']) ?> Selesai</div>
      <div class="small text-muted">
        Pembeli: <strong><?= e($suksesTrx['nama_pembeli']) ?></strong> &bull;
        Total: <strong><?= rupiah($suksesTrx['total_bayar']) ?></strong> (<?= e($suksesTrx['metode_pembayaran']) ?>)
        <?php if ((float)$suksesTrx['kembalian'] > 0): ?>
          &bull; Kembalian: <strong class="text-success"><?= rupiah($suksesTrx['kembalian']) ?></strong>
        <?php endif; ?>
      </div>
    </div>
    <div class="d-flex gap-2">
      <a href="nota.php?id=<?= (int)$suksesTrx['id'] ?>" target="_blank" class="btn btn-sm btn-navy">
        <i class="bi bi-printer me-1"></i>Cetak Nota
      </a>
      <a href="pengiriman.php?penjualan_id=<?= (int)$suksesTrx['id'] ?>" class="btn btn-sm btn-outline-success">
        <i class="bi bi-truck me-1"></i>Catat Pengiriman
      </a>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="row g-3">
  <!-- Katalog Barang Kiri -->
  <div class="col-12 col-lg-5">
    <div class="card card-clean">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-grid me-2"></i>Pilih Barang</span>
        <span class="small text-muted">Klik untuk masuk keranjang</span>
      </div>
      <div class="card-body">
        <div class="row g-2 mb-3">
          <div class="col-md-7">
            <div class="input-group input-group-sm">
              <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
              <input type="text" id="posSearch" class="form-control" placeholder="Cari kode / nama barang..." autocomplete="off">
            </div>
          </div>
          <div class="col-md-5">
            <select id="posCategory" class="form-select form-select-sm">
              <option value="0">Semua Kategori</option>
              <?php foreach ($kategoriList as $kat): ?>
                <option value="<?= (int)$kat['id'] ?>"><?= e($kat['nama_kategori']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="row g-2" id="posProductGrid" style="max-height: 540px; overflow-y: auto;">
          <?php foreach ($barangList as $b):
            $habis   = (int)$b['stok'] <= 0;
            $menipis = !$habis && (int)$b['stok'] <= (int)$b['stok_minimum'];
          ?>
            <div class="col-12 col-sm-6 pos-product-wrap"
                 data-name="<?= e(strtolower($b['kode_barang'] . ' ' . $b['nama_barang'])) ?>"
                 data-cat="<?= (int)$b['kategori_id'] ?>">
              <div class="pos-item-card <?= $habis ? 'out-of-stock' : '' ?>"
                   onclick='<?= $habis ? '' : 'addToCart(' . json_encode([
                     'id'         => (int)$b['id'],
                     'kode'       => $b['kode_barang'],
                     'nama'       => $b['nama_barang'],
                     'satuan'     => $b['satuan'],
                     'modal_awal' => (float)$b['harga_beli'],
                     'stok'       => (int)$b['stok'],
                   ], JSON_HEX_APOS | JSON_HEX_QUOT) . ')' ?>'>
                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                  <span class="badge badge-soft-navy" style="font-size:0.7rem;"><?= e($b['kode_barang']) ?></span>
                  <?php if ($habis): ?>
                    <span class="badge badge-soft-danger" style="font-size:0.7rem;">Habis</span>
                  <?php elseif ($menipis): ?>
                    <span class="badge badge-soft-warning" style="font-size:0.7rem;">Stok: <?= angka($b['stok']) ?></span>
                  <?php else: ?>
                    <span class="badge badge-soft-success" style="font-size:0.7rem;">Stok: <?= angka($b['stok']) ?></span>
                  <?php endif; ?>
                </div>
                <div class="fw-semibold small text-dark text-truncate" title="<?= e($b['nama_barang']) ?>"><?= e($b['nama_barang']) ?></div>
                <div class="d-flex justify-content-between align-items-center mt-2">
                  <span class="small text-muted"><?= e($b['nama_kategori'] ?? '-') ?></span>
                  <span class="small fw-medium text-success">Satuan: <?= e($b['satuan']) ?></span>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Keranjang & Input Harga Modal / Harga Jual Kanan -->
  <div class="col-12 col-lg-7">
    <form method="post" id="posForm" class="card card-clean">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="checkout">
      <input type="hidden" name="cart_json" id="cartJsonInput" value="[]">

      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-cart3 me-2"></i>Keranjang Transaksi &amp; Input Harga</span>
        <span class="badge badge-soft-navy"><?= e($previewNoTrx) ?></span>
      </div>

      <div class="card-body">
        <div class="row g-2 mb-3">
          <div class="col-md-4">
            <label class="form-label small fw-medium mb-1">Tanggal &amp; Jam</label>
            <input type="datetime-local" name="tanggal_penjualan" class="form-control form-control-sm" value="<?= date('Y-m-d\TH:i') ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium mb-1 d-flex justify-content-between align-items-center">
              <span>Pelanggan Tersimpan</span>
              <a href="master_data.php?tab=pelanggan&amp;tambah=1" class="small text-decoration-none">+ Baru</a>
            </label>
            <select name="pelanggan_id" id="selPelanggan" class="form-select form-select-sm" onchange="onSelectPelanggan()">
              <option value="0">-- Pembeli Umum --</option>
              <?php foreach ($pelangganList as $p): ?>
                <option value="<?= (int)$p['id'] ?>" data-nama="<?= e($p['nama_pelanggan']) ?>"><?= e($p['nama_pelanggan']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium mb-1">Nama Pembeli <span class="text-danger">*</span></label>
            <input type="text" name="nama_pembeli" id="inpNamaPembeli" class="form-control form-control-sm" value="Pembeli Umum" required>
          </div>
        </div>

        <!-- Tabel Keranjang dengan input Harga Modal & Harga Jual -->
        <div class="table-responsive border rounded-3 mb-3" style="max-height:290px; overflow-y:auto;">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr class="small">
                <th>Barang</th>
                <th class="text-center" style="width:105px;">Qty</th>
                <th style="width:125px;">Harga Modal (Rp)</th>
                <th style="width:125px;">Harga Jual (Rp)</th>
                <th class="text-end" style="width:110px;">Subtotal</th>
                <th style="width:28px;"></th>
              </tr>
            </thead>
            <tbody id="cartBody">
              <tr id="cartEmptyRow">
                <td colspan="6" class="text-center text-muted py-4 small">
                  Belum ada barang dipilih.<br>Klik produk di sebelah kiri lalu masukkan <strong>Harga Modal</strong> dan <strong>Harga Jual</strong>.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Ringkasan Total -->
        <div class="p-3 rounded-3 mb-3" style="background:var(--navy-100);">
          <div class="row g-1 small text-muted mb-2">
            <div class="col-4">Total Item: <strong class="text-dark" id="summaryItems">0 item</strong></div>
            <div class="col-4 text-center">Total Modal: <strong class="text-dark" id="summaryModal">Rp 0</strong></div>
            <div class="col-4 text-end">Laba Kotor: <strong class="text-success" id="summaryLaba">Rp 0</strong></div>
          </div>
          <div class="d-flex justify-content-between align-items-center pt-1 border-top">
            <span class="fw-bold" style="color:var(--navy-800);">Total Pembayaran</span>
            <span class="h4 mb-0 fw-bold text-success" id="summaryTotal">Rp 0</span>
          </div>
        </div>

        <!-- Metode Pembayaran -->
        <div class="row g-2 mb-3">
          <div class="col-md-4">
            <label class="form-label small fw-medium mb-1">Metode Pembayaran</label>
            <select name="metode_pembayaran" id="metodeBayar" class="form-select form-select-sm" onchange="onMetodeChange()">
              <option value="Tunai">Tunai</option>
              <option value="Transfer">Transfer</option>
              <option value="QRIS">QRIS</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium mb-1">Jumlah Bayar (Rp)</label>
            <input type="number" name="jumlah_bayar" id="jumlahBayar" class="form-control form-control-sm fw-bold" min="0" step="10" value="0" oninput="updateKembalian()" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-medium mb-1">Kembalian</label>
            <div class="form-control form-control-sm bg-light fw-bold" id="kembalianDisplay" style="color:var(--navy-800);">Rp 0</div>
          </div>
        </div>

        <div class="mb-3">
          <input type="text" name="catatan" class="form-control form-control-sm" placeholder="Catatan transaksi (opsional)...">
        </div>

        <div class="d-flex gap-2">
          <button type="button" class="btn btn-outline-secondary btn-sm" onclick="clearCart()" title="Kosongkan keranjang">
            <i class="bi bi-trash"></i>
          </button>
          <button type="submit" class="btn btn-emerald flex-grow-1 fw-semibold" id="btnCheckout" disabled>
            <i class="bi bi-check-circle me-1"></i>Simpan &amp; Selesaikan Transaksi
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
const cart = [];

// Filter produk real-time
function filterProducts() {
  const q = (document.getElementById('posSearch').value || '').toLowerCase().trim();
  const cat = document.getElementById('posCategory').value;
  document.querySelectorAll('.pos-product-wrap').forEach(el => {
    const matchName = !q || el.dataset.name.includes(q);
    const matchCat = cat === '0' || el.dataset.cat === cat;
    el.style.display = (matchName && matchCat) ? '' : 'none';
  });
}
document.getElementById('posSearch').addEventListener('input', filterProducts);
document.getElementById('posCategory').addEventListener('change', filterProducts);

function onSelectPelanggan() {
  const sel = document.getElementById('selPelanggan');
  const opt = sel.options[sel.selectedIndex];
  const inp = document.getElementById('inpNamaPembeli');
  if (sel.value === '0') {
    inp.value = 'Pembeli Umum';
  } else {
    inp.value = opt.dataset.nama || 'Pembeli Umum';
  }
}

function addToCart(item) {
  const existing = cart.find(c => c.id === item.id);
  if (existing) {
    if (existing.qty >= item.stok) {
      alert('Stok "' + item.nama + '" hanya tersedia ' + item.stok + ' ' + item.satuan + '.');
      return;
    }
    existing.qty += 1;
  } else {
    if (item.stok <= 0) return;
    cart.push({ ...item, qty: 1, harga_modal: '', harga_jual: '' });
  }
  renderCart();
}

function updateQty(id, delta) {
  const idx = cart.findIndex(c => c.id === id);
  if (idx === -1) return;
  const next = cart[idx].qty + delta;
  if (next <= 0) {
    cart.splice(idx, 1);
  } else if (next > cart[idx].stok) {
    alert('Maksimal stok tersedia: ' + cart[idx].stok + ' ' + cart[idx].satuan);
    cart[idx].qty = cart[idx].stok;
  } else {
    cart[idx].qty = next;
  }
  renderCart();
}

function setQtyDirect(id, val) {
  const idx = cart.findIndex(c => c.id === id);
  if (idx === -1) return;
  let q = parseInt(val, 10) || 1;
  if (q < 1) q = 1;
  if (q > cart[idx].stok) {
    alert('Maksimal stok tersedia: ' + cart[idx].stok + ' ' + cart[idx].satuan);
    q = cart[idx].stok;
  }
  cart[idx].qty = q;
  renderCart();
}

function updateItemPrice(id, field, val, inputEl) {
  const item = cart.find(c => c.id === id);
  if (!item) return;
  item[field] = val;
  const sub = item.qty * (Number(item.harga_jual) || 0);
  const tr = inputEl.closest('tr');
  if (tr) {
    const tdSub = tr.querySelector('.cart-row-sub');
    if (tdSub) tdSub.textContent = formatRupiah(sub);
  }
  updateTotalsOnly();
}

function removeFromCart(id) {
  const idx = cart.findIndex(c => c.id === id);
  if (idx !== -1) cart.splice(idx, 1);
  renderCart();
}

function clearCart() {
  if (cart.length === 0) return;
  if (!confirm('Kosongkan semua item di keranjang?')) return;
  cart.length = 0;
  renderCart();
}

let currentTotal = 0;

function updateTotalsOnly() {
  let totalItem = 0;
  let totalHarga = 0;
  let totalModal = 0;

  cart.forEach(item => {
    const qty = Number(item.qty) || 0;
    const modal = Number(item.harga_modal) || 0;
    const jual = Number(item.harga_jual) || 0;
    totalItem += qty;
    totalModal += qty * modal;
    totalHarga += qty * jual;
  });

  currentTotal = totalHarga;
  const laba = totalHarga - totalModal;

  document.getElementById('summaryItems').textContent = totalItem + ' item (' + cart.length + ' jenis)';
  document.getElementById('summaryModal').textContent = formatRupiah(totalModal);
  const labaEl = document.getElementById('summaryLaba');
  labaEl.textContent = formatRupiah(laba);
  labaEl.className = laba < 0 ? 'text-danger' : 'text-success';
  document.getElementById('summaryTotal').textContent = formatRupiah(totalHarga);

  document.getElementById('cartJsonInput').value = JSON.stringify(cart.map(c => ({
    id: c.id,
    qty: c.qty,
    harga_modal: Number(c.harga_modal) || 0,
    harga_jual: Number(c.harga_jual) || 0,
  })));

  const inpBayar = document.getElementById('jumlahBayar');
  inpBayar.value = Math.round(totalHarga);
  updateKembalian();
}

function renderCart() {
  const tbody = document.getElementById('cartBody');
  const btn = document.getElementById('btnCheckout');
  if (cart.length === 0) {
    tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4 small">Belum ada barang dipilih.<br>Klik produk di sebelah kiri lalu masukkan <strong>Harga Modal</strong> dan <strong>Harga Jual</strong>.</td></tr>';
    currentTotal = 0;
    document.getElementById('summaryItems').textContent = '0 item';
    document.getElementById('summaryModal').textContent = 'Rp 0';
    document.getElementById('summaryLaba').textContent = 'Rp 0';
    document.getElementById('summaryTotal').textContent = 'Rp 0';
    document.getElementById('cartJsonInput').value = '[]';
    document.getElementById('jumlahBayar').value = '0';
    btn.disabled = true;
    updateKembalian();
    return;
  }

  let html = '';
  cart.forEach(item => {
    const sub = item.qty * (Number(item.harga_jual) || 0);
    html += `
      <tr>
        <td>
          <div class="fw-semibold small">${escapeHtml(item.nama)}</div>
          <div class="text-muted" style="font-size:0.72rem;">Stok: ${item.stok} ${escapeHtml(item.satuan)}${item.modal_awal > 0 ? ' &bull; Modal awal: ' + formatRupiah(item.modal_awal) : ''}</div>
        </td>
        <td class="text-center">
          <div class="input-group input-group-sm">
            <button type="button" class="btn btn-outline-secondary px-1" onclick="updateQty(${item.id}, -1)">-</button>
            <input type="number" class="form-control text-center px-1" value="${item.qty}" min="1" max="${item.stok}" onchange="setQtyDirect(${item.id}, this.value)">
            <button type="button" class="btn btn-outline-secondary px-1" onclick="updateQty(${item.id}, 1)">+</button>
          </div>
        </td>
        <td>
          <input type="number" class="form-control form-control-sm" min="0" step="10" placeholder="Modal" value="${escapeHtml(item.harga_modal)}" oninput="updateItemPrice(${item.id}, 'harga_modal', this.value, this)" required>
        </td>
        <td>
          <input type="number" class="form-control form-control-sm" min="0" step="10" placeholder="Jual" value="${escapeHtml(item.harga_jual)}" oninput="updateItemPrice(${item.id}, 'harga_jual', this.value, this)" required>
        </td>
        <td class="text-end fw-semibold small cart-row-sub">${formatRupiah(sub)}</td>
        <td class="text-end">
          <button type="button" class="btn btn-sm text-danger p-0" onclick="removeFromCart(${item.id})" title="Hapus"><i class="bi bi-x-lg"></i></button>
        </td>
      </tr>
    `;
  });

  tbody.innerHTML = html;
  btn.disabled = false;
  updateTotalsOnly();
}

function onMetodeChange() {
  const metode = document.getElementById('metodeBayar').value;
  const inp = document.getElementById('jumlahBayar');
  if (metode !== 'Tunai') {
    inp.value = Math.round(currentTotal);
    inp.readOnly = true;
  } else {
    inp.readOnly = false;
  }
  updateKembalian();
}

function updateKembalian() {
  const bayar = Number(document.getElementById('jumlahBayar').value || 0);
  const kembali = bayar - currentTotal;
  const disp = document.getElementById('kembalianDisplay');
  if (kembali < 0) {
    disp.textContent = 'Kurang ' + formatRupiah(Math.abs(kembali));
    disp.style.color = '#DC2626';
  } else {
    disp.textContent = formatRupiah(kembali);
    disp.style.color = '#198754';
  }
}

function escapeHtml(str) {
  return String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

document.getElementById('posForm').addEventListener('submit', function(e) {
  if (cart.length === 0) {
    e.preventDefault();
    alert('Keranjang belanja masih kosong.');
    return;
  }
  const bayar = Number(document.getElementById('jumlahBayar').value || 0);
  if (bayar < currentTotal) {
    e.preventDefault();
    alert('Jumlah pembayaran tidak mencukupi total tagihan.');
  }
});
</script>
HTML;

include __DIR__ . '/includes/footer.php';
