<?php
/**
 * Script instalasi & seed data awal untuk SISTEM INFORMASI PENJUALAN SEMBAKO
 * Dapat dijalankan via CLI: C:\xampp\php\php.exe database/seed.php
 */

date_default_timezone_set('Asia/Jakarta');

$host = '127.0.0.1';
$port = 3306;
$user = 'root';
$pass = '';
$dbName = 'db_sembako';

try {
    $pdoRoot = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $schemaPath = __DIR__ . '/sembako.sql';
    $sql = file_get_contents($schemaPath);
    if ($sql === false) {
        throw new RuntimeException("Gagal membaca file skema: {$schemaPath}");
    }

    $pdoRoot->exec($sql);
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // Cek apakah sudah ada data user (hindari duplikasi jika sudah pernah di-seed)
    $userCount = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($userCount > 0) {
        echo "Database '{$dbName}' sudah memiliki data ({$userCount} pengguna). Seed dilewati.\n";
        exit(0);
    }

    $pdo->beginTransaction();

    // 1. Users (Admin & Kasir)
    $stmtUser = $pdo->prepare("INSERT INTO users (username, nama_lengkap, password_hash, role, status) VALUES (?, ?, ?, ?, 'aktif')");
    $stmtUser->execute(['admin', 'Administrator Toko', password_hash('admin123', PASSWORD_DEFAULT), 'admin']);
    $adminId = (int) $pdo->lastInsertId();
    $stmtUser->execute(['kasir', 'Siti Rahmawati (Kasir)', password_hash('kasir123', PASSWORD_DEFAULT), 'kasir']);
    $kasirId = (int) $pdo->lastInsertId();

    // 2. Kategori Barang
    $kategoriList = [
        ['Beras & Biji-bijian', 'Beras premium, medium, ketan, dan kacang-kacangan'],
        ['Minyak & Lemak', 'Minyak goreng kemasan, curah, dan margarin'],
        ['Gula & Pemanis', 'Gula pasir, gula merah, dan sirup'],
        ['Tepung & Bahan Kue', 'Tepung terigu, tapioka, maizena'],
        ['Telur & Susu', 'Telur ayam negeri, susu kental manis, susu UHT'],
        ['Mie & Makanan Instan', 'Mie instan goreng dan kuah'],
        ['Bumbu & Kecap', 'Garam, kecap manis, saus, penyedap rasa'],
        ['Minuman & Gas', 'Kopi, teh, air mineral, dan gas LPG 3kg'],
    ];
    $stmtKat = $pdo->prepare("INSERT INTO kategori_barang (nama_kategori, keterangan) VALUES (?, ?)");
    $katIds = [];
    foreach ($kategoriList as $k) {
        $stmtKat->execute($k);
        $katIds[$k[0]] = (int) $pdo->lastInsertId();
    }

    // 3. Supplier
    $supplierList = [
        ['PT Sumber Pangan Nusantara', '0812-3456-7890', 'Jl. Raya Industri No. 45, Bekasi'],
        ['CV Berkah Sembako Jaya', '0813-9876-5432', 'Jl. Pasar Induk Blok B No. 12, Jakarta Timur'],
        ['UD Makmur Sentosa', '0857-2233-4455', 'Jl. Ahmad Yani No. 88, Karawang'],
        ['Agen Telur & Gas Sejahtera', '0821-7788-9900', 'Jl. Merdeka Selatan No. 19, Bogor'],
    ];
    $stmtSup = $pdo->prepare("INSERT INTO supplier (nama_supplier, telepon, alamat) VALUES (?, ?, ?)");
    $supIds = [];
    foreach ($supplierList as $s) {
        $stmtSup->execute($s);
        $supIds[$s[0]] = (int) $pdo->lastInsertId();
    }

    // 4. Pelanggan
    $pelangganList = [
        ['Warung Bu Tini', '0812-1111-2233', 'Jl. Melati No. 14, RT 02/05'],
        ['Toko Kelontong Pak Budi', '0813-2222-3344', 'Jl. Kenanga Raya No. 7, Blok C'],
        ['Rumah Makan Sederhana Jaya', '0856-3333-4455', 'Jl. Sudirman No. 102'],
        ['Ibu Dewi Kartika', '0878-4444-5566', 'Perumahan Griya Asri Blok D4'],
        ['Katering Berkah Ibu', '0822-5555-6677', 'Jl. Anggrek No. 29'],
    ];
    $stmtPel = $pdo->prepare("INSERT INTO pelanggan (nama_pelanggan, telepon, alamat) VALUES (?, ?, ?)");
    $pelIds = [];
    foreach ($pelangganList as $p) {
        $stmtPel->execute($p);
        $pelIds[$p[0]] = (int) $pdo->lastInsertId();
    }

    // 5. Barang Sembako (stok awal = 0, lalu diisi melalui stok_masuk agar mutasi konsisten!)
    $tglInput = date('Y-m-d', strtotime('-60 days'));
    $barangSeed = [
        ['BRG-0001', 'Beras Pandan Wangi 5kg', 'Beras & Biji-bijian', 'PT Sumber Pangan Nusantara', 'sak', 64000, 74000, 10, 65],
        ['BRG-0002', 'Beras Ramos Medium 25kg', 'Beras & Biji-bijian', 'UD Makmur Sentosa', 'sak', 295000, 325000, 6, 25],
        ['BRG-0003', 'Minyak Goreng Bimoli 2L', 'Minyak & Lemak', 'CV Berkah Sembako Jaya', 'pcs', 33000, 38000, 15, 80],
        ['BRG-0004', 'Minyak Goreng Kita 1L', 'Minyak & Lemak', 'CV Berkah Sembako Jaya', 'liter', 15500, 17500, 20, 95],
        ['BRG-0005', 'Gula Pasir Gulaku 1kg', 'Gula & Pemanis', 'PT Sumber Pangan Nusantara', 'kg', 15000, 17500, 15, 70],
        ['BRG-0006', 'Tepung Terigu Segitiga Biru 1kg', 'Tepung & Bahan Kue', 'PT Sumber Pangan Nusantara', 'kg', 11500, 14000, 15, 40],
        ['BRG-0007', 'Telur Ayam Negeri', 'Telur & Susu', 'Agen Telur & Gas Sejahtera', 'kg', 25500, 29000, 15, 55],
        ['BRG-0008', 'Indomie Goreng (1 Dus / 40 pcs)', 'Mie & Makanan Instan', 'CV Berkah Sembako Jaya', 'dus', 108000, 122000, 8, 35],
        ['BRG-0009', 'Kecap Manis Bango 520ml', 'Bumbu & Kecap', 'CV Berkah Sembako Jaya', 'pcs', 21000, 25000, 10, 28],
        ['BRG-0010', 'Garam Halus Cap Kapal 500g', 'Bumbu & Kecap', 'UD Makmur Sentosa', 'pcs', 4000, 5500, 20, 30],
        ['BRG-0011', 'Kopi Kapal Api Special 165g', 'Minuman & Gas', 'CV Berkah Sembako Jaya', 'pcs', 13500, 16500, 12, 22],
        ['BRG-0012', 'Gas LPG 3kg (Isi Ulang)', 'Minuman & Gas', 'Agen Telur & Gas Sejahtera', 'pcs', 18500, 22000, 12, 20],
    ];

    $stmtBrg = $pdo->prepare("
        INSERT INTO barang (kode_barang, nama_barang, kategori_id, supplier_id, satuan, harga_beli, harga_jual, stok, stok_minimum, tanggal_input)
        VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?)
    ");
    $brgMap = [];
    foreach ($barangSeed as $b) {
        $stmtBrg->execute([
            $b[0], $b[1], $katIds[$b[2]], $supIds[$b[3]], $b[4], $b[5], $b[6], $b[7], $tglInput
        ]);
        $id = (int) $pdo->lastInsertId();
        $brgMap[$b[0]] = [
            'id' => $id,
            'nama' => $b[1],
            'satuan' => $b[4],
            'harga_beli' => $b[5],
            'harga_jual' => $b[6],
            'supplier_id' => $supIds[$b[3]],
            'initial_qty' => $b[8],
        ];
    }

    // 6. Stok Masuk awal (2 faktur pembelian 45 hari lalu dan 12 hari lalu)
    $stmtSM = $pdo->prepare("INSERT INTO stok_masuk (no_faktur, tanggal_pembelian, supplier_id, total_pembelian, keterangan, user_id) VALUES (?, ?, ?, ?, ?, ?)");
    $stmtDSM = $pdo->prepare("INSERT INTO detail_stok_masuk (stok_masuk_id, barang_id, jumlah, harga_modal, subtotal) VALUES (?, ?, ?, ?, ?)");
    $stmtAddStok = $pdo->prepare("UPDATE barang SET stok = stok + ? WHERE id = ?");

    $tglSM1 = date('Y-m-d', strtotime('-45 days'));
    $stmtSM->execute(['SM-' . date('Ymd', strtotime('-45 days')) . '-0001', $tglSM1, $supIds['PT Sumber Pangan Nusantara'], 0, 'Pembelian stok awal gudang', $adminId]);
    $sm1Id = (int) $pdo->lastInsertId();
    $totalSM1 = 0;
    foreach ($brgMap as $kode => $info) {
        $qty = $info['initial_qty'];
        $sub = $qty * $info['harga_beli'];
        $totalSM1 += $sub;
        $stmtDSM->execute([$sm1Id, $info['id'], $qty, $info['harga_beli'], $sub]);
        $stmtAddStok->execute([$qty, $info['id']]);
    }
    $pdo->prepare("UPDATE stok_masuk SET total_pembelian = ? WHERE id = ?")->execute([$totalSM1, $sm1Id]);

    // Restok tambahan bulan ini (7 hari lalu)
    $tglSM2 = date('Y-m-d', strtotime('-7 days'));
    $restokItems = [
        ['BRG-0001', 20],
        ['BRG-0003', 30],
        ['BRG-0007', 25],
        ['BRG-0008', 15],
    ];
    $stmtSM->execute(['SM-' . date('Ymd', strtotime('-7 days')) . '-0002', $tglSM2, $supIds['CV Berkah Sembako Jaya'], 0, 'Restok barang cepat laku', $adminId]);
    $sm2Id = (int) $pdo->lastInsertId();
    $totalSM2 = 0;
    foreach ($restokItems as [$kode, $qty]) {
        $info = $brgMap[$kode];
        $sub = $qty * $info['harga_beli'];
        $totalSM2 += $sub;
        $stmtDSM->execute([$sm2Id, $info['id'], $qty, $info['harga_beli'], $sub]);
        $stmtAddStok->execute([$qty, $info['id']]);
    }
    $pdo->prepare("UPDATE stok_masuk SET total_pembelian = ? WHERE id = ?")->execute([$totalSM2, $sm2Id]);

    // 7. Penjualan sample across last 2 months & last 14 days (untuk grafik Harian, Mingguan, Bulanan)
    $salesPlan = [
        // [days_ago, buyer_name, metode, userId, items: [[kode, qty], ...], need_delivery, delivery_status, bensin, parkir, bongkar, lain, kendaraan]
        [40, 'Warung Bu Tini', 'Transfer', $adminId, [['BRG-0001', 10], ['BRG-0003', 12], ['BRG-0005', 15]], true, 'Selesai', 35000, 5000, 20000, 0, 'B 9123 KDA - Pak Joko'],
        [32, 'Toko Kelontong Pak Budi', 'Transfer', $adminId, [['BRG-0002', 5], ['BRG-0008', 6], ['BRG-0004', 20]], true, 'Selesai', 45000, 5000, 30000, 10000, 'B 9123 KDA - Pak Joko'],
        [24, 'Rumah Makan Sederhana Jaya', 'Tunai', $kasirId, [['BRG-0001', 8], ['BRG-0007', 12], ['BRG-0009', 6]], false, null, 0, 0, 0, 0, null],
        [18, 'Katering Berkah Ibu', 'QRIS', $kasirId, [['BRG-0002', 4], ['BRG-0003', 15], ['BRG-0006', 12]], true, 'Selesai', 30000, 4000, 25000, 0, 'B 4412 TYX - Mas Hendra'],
        [12, 'Ibu Dewi Kartika', 'Tunai', $kasirId, [['BRG-0001', 3], ['BRG-0005', 5], ['BRG-0011', 4], ['BRG-0012', 2]], false, null, 0, 0, 0, 0, null],
        [9, 'Warung Bu Tini', 'Transfer', $adminId, [['BRG-0001', 12], ['BRG-0004', 24], ['BRG-0008', 8], ['BRG-0010', 10]], true, 'Selesai', 40000, 5000, 25000, 5000, 'B 9123 KDA - Pak Joko'],
        [6, 'Pembeli Umum', 'QRIS', $kasirId, [['BRG-0003', 6], ['BRG-0007', 8], ['BRG-0006', 6], ['BRG-0011', 5]], false, null, 0, 0, 0, 0, null],
        [4, 'Toko Kelontong Pak Budi', 'Transfer', $adminId, [['BRG-0002', 6], ['BRG-0005', 20], ['BRG-0008', 10], ['BRG-0009', 8]], true, 'Selesai', 50000, 5000, 35000, 0, 'B 9123 KDA - Pak Joko'],
        [2, 'Rumah Makan Sederhana Jaya', 'QRIS', $kasirId, [['BRG-0001', 10], ['BRG-0003', 14], ['BRG-0007', 15], ['BRG-0012', 6]], true, 'Dalam Pengiriman', 35000, 4000, 20000, 0, 'B 4412 TYX - Mas Hendra'],
        [1, 'Katering Berkah Ibu', 'Transfer', $kasirId, [['BRG-0002', 5], ['BRG-0004', 18], ['BRG-0006', 10], ['BRG-0010', 8]], true, 'Diproses', 30000, 5000, 20000, 5000, 'B 9123 KDA - Pak Joko'],
        [0, 'Ibu Dewi Kartika', 'Tunai', $kasirId, [['BRG-0001', 4], ['BRG-0003', 5], ['BRG-0005', 6], ['BRG-0007', 6], ['BRG-0011', 6], ['BRG-0012', 4]], false, null, 0, 0, 0, 0, null],
    ];

    $stmtTrx = $pdo->prepare("
        INSERT INTO penjualan (no_transaksi, tanggal_penjualan, pelanggan_id, nama_pembeli, total_item, total_bayar, total_modal, metode_pembayaran, jumlah_bayar, kembalian, catatan, user_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtDet = $pdo->prepare("
        INSERT INTO detail_penjualan (penjualan_id, barang_id, nama_barang, satuan, jumlah, harga_jual, harga_modal, subtotal, subtotal_modal)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtSubStok = $pdo->prepare("UPDATE barang SET stok = stok - ? WHERE id = ?");
    $stmtSK = $pdo->prepare("INSERT INTO stok_keluar (tanggal, barang_id, jumlah, keterangan, jenis, penjualan_id, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmtKrm = $pdo->prepare("
        INSERT INTO pengiriman (no_pengiriman, penjualan_id, tanggal_pengiriman, pelanggan_id, nama_pembeli, alamat_pengiriman, kendaraan_pengemudi, status_pengiriman, catatan, user_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtBiayaKrm = $pdo->prepare("
        INSERT INTO biaya_pengiriman (pengiriman_id, biaya_bensin, biaya_parkir, biaya_bongkar_muat, biaya_lainnya, total_biaya)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $pelAlamatMap = [];
    foreach ($pelangganList as $p) {
        $pelAlamatMap[$p[0]] = $p[2];
    }

    $trxSeq = 1;
    $krmSeq = 1;
    foreach ($salesPlan as $plan) {
        [$daysAgo, $buyer, $metode, $uid, $items, $needDeliv, $delivStatus, $bensin, $parkir, $bongkar, $lain, $kendaraan] = $plan;
        $ts = strtotime("-{$daysAgo} days");
        $tglJam = date('Y-m-d', $ts) . ' ' . sprintf('%02d:%02d:00', 9 + ($trxSeq % 8), ($trxSeq * 13) % 60);
        $tglOnly = date('Y-m-d', $ts);
        $noTrx = 'TRX-' . date('Ymd', $ts) . '-' . str_pad((string)$trxSeq, 4, '0', STR_PAD_LEFT);
        $pelId = $pelIds[$buyer] ?? null;

        $totalItem = 0;
        $totalBayar = 0;
        $totalModal = 0;
        foreach ($items as [$kode, $qty]) {
            $b = $brgMap[$kode];
            $totalItem += $qty;
            $totalBayar += $qty * $b['harga_jual'];
            $totalModal += $qty * $b['harga_beli'];
        }

        $stmtTrx->execute([
            $noTrx, $tglJam, $pelId, $buyer, $totalItem, $totalBayar, $totalModal,
            $metode, $totalBayar, 0, 'Transaksi penjualan sembako', $uid
        ]);
        $penjualanId = (int) $pdo->lastInsertId();

        foreach ($items as [$kode, $qty]) {
            $b = $brgMap[$kode];
            $sub = $qty * $b['harga_jual'];
            $subModal = $qty * $b['harga_beli'];
            $stmtDet->execute([
                $penjualanId, $b['id'], $b['nama'], $b['satuan'], $qty, $b['harga_jual'], $b['harga_beli'], $sub, $subModal
            ]);
            $stmtSubStok->execute([$qty, $b['id']]);
            $stmtSK->execute([$tglOnly, $b['id'], $qty, "Penjualan {$noTrx}", 'penjualan', $penjualanId, $uid]);
        }

        if ($needDeliv) {
            $noKrm = 'KRM-' . date('Ymd', $ts) . '-' . str_pad((string)$krmSeq, 4, '0', STR_PAD_LEFT);
            $alamat = $pelAlamatMap[$buyer] ?? 'Alamat pelanggan di sekitar toko';
            $stmtKrm->execute([
                $noKrm, $penjualanId, $tglOnly, $pelId, $buyer, $alamat, $kendaraan, $delivStatus, "Pengiriman pesanan {$noTrx}", $uid
            ]);
            $krmId = (int) $pdo->lastInsertId();
            $totBiaya = $bensin + $parkir + $bongkar + $lain;
            $stmtBiayaKrm->execute([$krmId, $bensin, $parkir, $bongkar, $lain, $totBiaya]);
            $krmSeq++;
        }

        $trxSeq++;
    }

    // 8. Stok keluar manual (contoh barang rusak/pecah agar terlihat di riwayat stok keluar & membuat beberapa barang mendekati stok minimum)
    $manualOut = [
        [date('Y-m-d', strtotime('-5 days')), 'BRG-0007', 2, 'Telur pecah saat penataan rak'],
        [date('Y-m-d', strtotime('-3 days')), 'BRG-0011', 2, 'Kemasan sobek / pemakaian toko'],
        [date('Y-m-d', strtotime('-2 days')), 'BRG-0012', 3, 'Tabung retur ke agen'],
    ];
    foreach ($manualOut as [$tgl, $kode, $qty, $ket]) {
        $b = $brgMap[$kode];
        $stmtSubStok->execute([$qty, $b['id']]);
        $stmtSK->execute([$tgl, $b['id'], $qty, $ket, 'manual', null, $adminId]);
    }

    // 9. Biaya Operasional Lainnya (non-transportasi)
    $stmtBO = $pdo->prepare("INSERT INTO biaya_operasional (tanggal, kategori_biaya, deskripsi, nominal, pengiriman_id, user_id) VALUES (?, ?, ?, ?, NULL, ?)");
    $boList = [
        [date('Y-m-d', strtotime('-30 days')), 'Listrik & Air', 'Tagihan listrik dan air toko bulan lalu', 450000],
        [date('Y-m-d', strtotime('-25 days')), 'Kemasan & Plastik', 'Pembelian plastik kresek & karung kemasan', 175000],
        [date('Y-m-d', strtotime('-5 days')), 'Listrik & Air', 'Token listrik toko bulan berjalan', 350000],
        [date('Y-m-d', strtotime('-2 days')), 'Kebersihan & Keamanan', 'Iuran kebersihan dan keamanan lingkungan pasar', 150000],
    ];
    foreach ($boList as $bo) {
        $stmtBO->execute([$bo[0], $bo[1], $bo[2], $bo[3], $adminId]);
    }

    // 10. Riwayat Aktivitas awal
    $stmtLog = $pdo->prepare("INSERT INTO riwayat_aktivitas (user_id, aksi, modul, deskripsi, ip_address) VALUES (?, ?, ?, ?, ?)");
    $stmtLog->execute([$adminId, 'INIT', 'Sistem', 'Inisialisasi database dan data awal Sistem Informasi Penjualan Sembako', '127.0.0.1']);

    $pdo->commit();
    echo "Berhasil membuat database '{$dbName}' dan mengisi data awal!\n";
    echo "Akun default:\n";
    echo "  Admin -> username: admin | password: admin123\n";
    echo "  Kasir -> username: kasir | password: kasir123\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Error: " . $e->getMessage() . "\n");
    exit(1);
}
