<?php
require_once __DIR__ . '/config/app.php';
require_admin();

$pageTitle  = 'Manajemen Pengguna & Aktivitas';
$activeMenu = 'pengguna';
$pdo        = db();
$tab        = ($_GET['tab'] ?? 'users') === 'aktivitas' ? 'aktivitas' : 'users';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_user') {
            $id       = (int) ($_POST['id'] ?? 0);
            $username = trim((string) ($_POST['username'] ?? ''));
            $nama     = trim((string) ($_POST['nama_lengkap'] ?? ''));
            $role     = ($_POST['role'] ?? 'kasir') === 'admin' ? 'admin' : 'kasir';
            $status   = ($_POST['status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
            $password = (string) ($_POST['password'] ?? '');

            if ($username === '' || $nama === '') {
                throw new RuntimeException('Username dan nama lengkap wajib diisi.');
            }
            if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
                throw new RuntimeException('Username minimal 3 karakter dan hanya boleh huruf, angka, titik, strip, atau underscore.');
            }

            if ($id === (int) current_user()['id'] && ($role !== 'admin' || $status !== 'aktif')) {
                throw new RuntimeException('Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.');
            }

            if ($id > 0) {
                if ($password !== '') {
                    if (strlen($password) < 6) throw new RuntimeException('Password baru minimal 6 karakter.');
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $pdo->prepare("UPDATE users SET username = ?, nama_lengkap = ?, role = ?, status = ?, password_hash = ? WHERE id = ?")
                        ->execute([$username, $nama, $role, $status, $hash, $id]);
                } else {
                    $pdo->prepare("UPDATE users SET username = ?, nama_lengkap = ?, role = ?, status = ? WHERE id = ?")
                        ->execute([$username, $nama, $role, $status, $id]);
                }
                log_activity('UPDATE', 'Pengguna', "Memperbarui pengguna {$username} (role: {$role}, status: {$status})");
                set_flash('success', "Data pengguna {$username} berhasil diperbarui.");
            } else {
                if (strlen($password) < 6) {
                    throw new RuntimeException('Password wajib diisi minimal 6 karakter untuk pengguna baru.');
                }
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare("INSERT INTO users (username, nama_lengkap, password_hash, role, status) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$username, $nama, $hash, $role, $status]);
                log_activity('CREATE', 'Pengguna', "Menambahkan pengguna baru {$username} ({$role})");
                set_flash('success', "Pengguna {$username} berhasil ditambahkan.");
            }
        } elseif ($action === 'delete_user') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id === (int) current_user()['id']) {
                throw new RuntimeException('Anda tidak dapat menghapus akun yang sedang digunakan.');
            }
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            log_activity('DELETE', 'Pengguna', "Menghapus pengguna ID #{$id}");
            set_flash('success', 'Pengguna berhasil dihapus.');
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            set_flash('danger', 'Username sudah digunakan atau pengguna masih terkait dengan riwayat transaksi (nonaktifkan statusnya jika tidak dipakai lagi).');
        } else {
            set_flash('danger', 'Gagal menyimpan pengguna: ' . $e->getMessage());
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('pengguna.php?tab=users');
}

$users = $pdo->query("SELECT id, username, nama_lengkap, role, status, created_at FROM users ORDER BY role ASC, nama_lengkap ASC")->fetchAll();

$logs = $pdo->query("
    SELECT r.*, u.username, u.nama_lengkap
    FROM riwayat_aktivitas r
    LEFT JOIN users u ON u.id = r.user_id
    ORDER BY r.id DESC
    LIMIT 100
")->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<ul class="nav nav-pills mb-3 gap-2">
  <li class="nav-item">
    <a class="nav-link <?= $tab === 'users' ? 'active' : 'bg-white border text-dark' ?>" style="<?= $tab === 'users' ? 'background:var(--navy-800);' : '' ?>" href="pengguna.php?tab=users">
      <i class="bi bi-people me-1"></i>Daftar Pengguna (<?= count($users) ?>)
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $tab === 'aktivitas' ? 'active' : 'bg-white border text-dark' ?>" style="<?= $tab === 'aktivitas' ? 'background:var(--navy-800);' : '' ?>" href="pengguna.php?tab=aktivitas">
      <i class="bi bi-activity me-1"></i>Riwayat Aktivitas Sistem
    </a>
  </li>
</ul>

<?php if ($tab === 'users'): ?>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="card card-clean">
      <div class="card-header" id="userFormTitle">Tambah Pengguna Baru</div>
      <div class="card-body">
        <form method="post" autocomplete="off">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_user">
          <input type="hidden" name="id" id="uId" value="0">
          <div class="mb-3">
            <label class="form-label small fw-medium">Username <span class="text-danger">*</span></label>
            <input type="text" name="username" id="uUsername" class="form-control form-control-sm" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-medium">Nama Lengkap <span class="text-danger">*</span></label>
            <input type="text" name="nama_lengkap" id="uNama" class="form-control form-control-sm" required>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-medium">Level / Role</label>
              <select name="role" id="uRole" class="form-select form-select-sm">
                <option value="kasir">Kasir</option>
                <option value="admin">Admin</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-medium">Status</label>
              <select name="status" id="uStatus" class="form-select form-select-sm">
                <option value="aktif">Aktif</option>
                <option value="nonaktif">Nonaktif</option>
              </select>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-medium" id="uPassLabel">Password <span class="text-danger">*</span></label>
            <input type="password" name="password" id="uPassword" class="form-control form-control-sm" minlength="6" placeholder="Minimal 6 karakter">
            <small class="text-muted" id="uPassHint">Password disimpan terenkripsi dengan <code>password_hash</code>.</small>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-emerald"><i class="bi bi-save me-1"></i>Simpan</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="resetUserForm()">Reset</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card card-clean">
      <div class="table-responsive">
        <table class="table table-clean table-hover mb-0">
          <thead>
            <tr>
              <th>Username</th>
              <th>Nama Lengkap</th>
              <th>Role</th>
              <th>Status</th>
              <th>Dibuat</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($users as $u): ?>
              <tr>
                <td class="fw-semibold" style="color:var(--navy-800);"><?= e($u['username']) ?></td>
                <td><?= e($u['nama_lengkap']) ?></td>
                <td>
                  <span class="badge <?= $u['role'] === 'admin' ? 'badge-soft-navy' : 'badge-soft-success' ?> text-uppercase">
                    <?= e($u['role']) ?>
                  </span>
                </td>
                <td>
                  <span class="badge <?= $u['status'] === 'aktif' ? 'badge-soft-success' : 'badge-soft-danger' ?>">
                    <?= e(ucfirst($u['status'])) ?>
                  </span>
                </td>
                <td class="small text-muted"><?= e(tanggal_indo($u['created_at'])) ?></td>
                <td class="text-center text-nowrap">
                  <button type="button" class="btn btn-sm btn-outline-navy py-0 px-2" onclick='editUser(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Edit">
                    <i class="bi bi-pencil"></i>
                  </button>
                  <?php if ((int)$u['id'] !== (int)current_user()['id']): ?>
                  <form method="post" class="d-inline" onsubmit="return confirm('Hapus pengguna <?= e($u['username']) ?>?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Hapus"><i class="bi bi-trash"></i></button>
                  </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php else: ?>
<div class="card card-clean">
  <div class="card-header"><i class="bi bi-shield-check me-2"></i>100 Riwayat Aktivitas Terakhir</div>
  <div class="table-responsive">
    <table class="table table-clean table-hover mb-0">
      <thead>
        <tr>
          <th>Waktu</th>
          <th>Pengguna</th>
          <th>Modul</th>
          <th>Aksi</th>
          <th>Deskripsi</th>
          <th>IP</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($logs)): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Belum ada catatan aktivitas.</td></tr>
        <?php else: ?>
          <?php foreach ($logs as $l): ?>
            <tr>
              <td class="small text-nowrap"><?= e(tanggal_indo($l['created_at'], true)) ?></td>
              <td class="small fw-semibold"><?= e($l['nama_lengkap'] ?? ($l['username'] ?? 'Sistem')) ?></td>
              <td><span class="badge badge-soft-navy"><?= e($l['modul']) ?></span></td>
              <td><span class="badge badge-soft-success"><?= e($l['aksi']) ?></span></td>
              <td class="small"><?= e($l['deskripsi']) ?></td>
              <td class="small text-muted"><?= e($l['ip_address'] ?? '-') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
function editUser(u) {
  document.getElementById('userFormTitle').textContent = 'Edit Pengguna: ' + u.username;
  document.getElementById('uId').value = u.id;
  document.getElementById('uUsername').value = u.username;
  document.getElementById('uNama').value = u.nama_lengkap;
  document.getElementById('uRole').value = u.role;
  document.getElementById('uStatus').value = u.status;
  document.getElementById('uPassword').value = '';
  document.getElementById('uPassLabel').innerHTML = 'Password Baru (Opsional)';
  document.getElementById('uPassHint').textContent = 'Kosongkan jika tidak ingin mengubah password.';
}
function resetUserForm() {
  document.getElementById('userFormTitle').textContent = 'Tambah Pengguna Baru';
  document.getElementById('uId').value = '0';
  document.getElementById('uUsername').value = '';
  document.getElementById('uNama').value = '';
  document.getElementById('uRole').value = 'kasir';
  document.getElementById('uStatus').value = 'aktif';
  document.getElementById('uPassword').value = '';
  document.getElementById('uPassLabel').innerHTML = 'Password <span class="text-danger">*</span>';
  document.getElementById('uPassHint').innerHTML = 'Password disimpan terenkripsi dengan <code>password_hash</code>.';
}
</script>
HTML;

include __DIR__ . '/includes/footer.php';
