<?php
require_once __DIR__ . '/../config/app.php';
require_login();

$pageTitle   = $pageTitle ?? APP_NAME;
$activeMenu  = $activeMenu ?? '';
$user        = current_user();
$flash       = get_flash();

// Hitung jumlah barang stok menipis untuk badge sidebar
$lowStockCount = (int) db()->query("SELECT COUNT(*) FROM barang WHERE stok <= stok_minimum")->fetchColumn();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> &mdash; <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css?v=3" rel="stylesheet">
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="app-wrapper">
  <!-- Sidebar -->
  <aside class="app-sidebar" id="appSidebar">
    <div class="sidebar-brand">
      <div class="sidebar-brand-icon">
        <i class="bi bi-basket2-fill"></i>
      </div>
      <div>
        <div class="sidebar-brand-title">SI PENJUALAN SEMBAKO</div>
        <div class="sidebar-brand-sub"><?= e(STORE_NAME) ?></div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="sidebar-section">Menu Utama</div>
      <a href="index.php" class="sidebar-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
        <i class="bi bi-speedometer2"></i> <span>Dashboard</span>
      </a>
      <a href="kasir.php" class="sidebar-link <?= $activeMenu === 'kasir' ? 'active' : '' ?>">
        <i class="bi bi-cart-check"></i> <span>Transaksi Kasir</span>
      </a>
      <a href="riwayat_penjualan.php" class="sidebar-link <?= $activeMenu === 'riwayat' ? 'active' : '' ?>">
        <i class="bi bi-receipt"></i> <span>Riwayat Penjualan</span>
      </a>

      <div class="sidebar-section">Barang &amp; Stok</div>
      <a href="barang.php" class="sidebar-link <?= $activeMenu === 'barang' ? 'active' : '' ?>">
        <i class="bi bi-box-seam"></i>
        <span class="flex-grow-1">Data Barang</span>
        <?php if ($lowStockCount > 0): ?>
          <span class="badge bg-warning text-dark rounded-pill" title="Stok menipis"><?= $lowStockCount ?></span>
        <?php endif; ?>
      </a>
      <a href="stok.php" class="sidebar-link <?= $activeMenu === 'stok' ? 'active' : '' ?>">
        <i class="bi bi-arrow-left-right"></i> <span>Manajemen Stok</span>
      </a>
      <a href="master_data.php?tab=kategori" class="sidebar-link <?= $activeMenu === 'kategori' ? 'active' : '' ?>">
        <i class="bi bi-tags"></i> <span>Kategori Barang</span>
      </a>
      <a href="master_data.php?tab=supplier" class="sidebar-link <?= $activeMenu === 'supplier' ? 'active' : '' ?>">
        <i class="bi bi-building"></i> <span>Data Supplier</span>
      </a>
      <a href="master_data.php?tab=pelanggan" class="sidebar-link <?= $activeMenu === 'pelanggan' ? 'active' : '' ?>">
        <i class="bi bi-person-lines-fill"></i> <span>Data Pelanggan</span>
      </a>

      <div class="sidebar-section">Pengiriman &amp; Keuangan</div>
      <a href="pengiriman.php" class="sidebar-link <?= $activeMenu === 'pengiriman' ? 'active' : '' ?>">
        <i class="bi bi-truck"></i> <span>Pengiriman &amp; Transportasi</span>
      </a>
      <?php if (is_admin()): ?>
      <a href="keuntungan.php" class="sidebar-link <?= $activeMenu === 'keuntungan' ? 'active' : '' ?>">
        <i class="bi bi-graph-up-arrow"></i> <span>Laba &amp; Biaya Operasional</span>
      </a>
      <?php endif; ?>
      <a href="laporan.php" class="sidebar-link <?= $activeMenu === 'laporan' ? 'active' : '' ?>">
        <i class="bi bi-file-earmark-bar-graph"></i> <span>Laporan</span>
      </a>

      <?php if (is_admin()): ?>
      <div class="sidebar-section">Administrasi</div>
      <a href="pengguna.php" class="sidebar-link <?= $activeMenu === 'pengguna' ? 'active' : '' ?>">
        <i class="bi bi-people"></i> <span>Pengguna &amp; Aktivitas</span>
      </a>
      <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
      <div class="d-flex align-items-center justify-content-between">
        <div class="text-truncate me-2">
          <div class="fw-semibold small text-white text-truncate"><?= e($user['nama_lengkap']) ?></div>
          <span class="badge bg-light text-dark text-uppercase" style="font-size:0.65rem;"><?= e($user['role']) ?></span>
        </div>
        <a href="logout.php" class="btn btn-sm btn-outline-light" title="Keluar" onclick="return confirm('Yakin ingin keluar dari sistem?')">
          <i class="bi bi-box-arrow-right"></i>
        </a>
      </div>
    </div>
  </aside>

  <!-- Main Wrapper -->
  <div class="app-main">
    <header class="app-topbar no-print">
      <div class="d-flex align-items-center gap-3">
        <button class="btn btn-outline-secondary btn-sm d-lg-none" id="btnSidebarToggle" type="button" aria-label="Menu">
          <i class="bi bi-list fs-5"></i>
        </button>
        <div>
          <h1 class="h5 mb-0 fw-bold" style="color:var(--navy-800);"><?= e($pageTitle) ?></h1>
        </div>
      </div>
      <div class="d-flex align-items-center gap-3">
        <span class="text-muted small d-none d-md-inline">
          <i class="bi bi-calendar3 me-1"></i><?= e(tanggal_indo(date('Y-m-d'))) ?>
        </span>
        <a href="kasir.php" class="btn btn-sm btn-emerald">
          <i class="bi bi-plus-circle me-1"></i><span class="d-none d-sm-inline">Transaksi Baru</span>
        </a>
      </div>
    </header>

    <main class="app-content">
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show alert-auto-dismiss" role="alert">
          <?= e($flash['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
      <?php endif; ?>
