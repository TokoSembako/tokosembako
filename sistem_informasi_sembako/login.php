<?php
require_once __DIR__ . '/config/app.php';

if (is_logged_in()) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $stmt = db()->prepare("SELECT id, username, nama_lengkap, password_hash, role, status FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if ($user['status'] !== 'aktif') {
                $error = 'Akun Anda sedang dinonaktifkan. Hubungi Administrator.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user'] = [
                    'id'           => (int) $user['id'],
                    'username'     => $user['username'],
                    'nama_lengkap' => $user['nama_lengkap'],
                    'role'         => $user['role'],
                ];
                log_activity('LOGIN', 'Autentikasi', "Pengguna {$user['username']} ({$user['role']}) masuk ke sistem", (int) $user['id']);
                set_flash('success', 'Selamat datang, ' . $user['nama_lengkap'] . '!');
                redirect('index.php');
            }
        } else {
            $error = 'Username atau password salah.';
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Masuk &mdash; <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="login-page">
  <div class="login-card">
    <div class="text-center mb-4">
      <div class="d-inline-flex align-items-center justify-content-center rounded-3 mb-3" style="width:56px;height:56px;background:var(--navy-800);color:#fff;font-size:1.6rem;">
        <i class="bi bi-basket2-fill"></i>
      </div>
      <h1 class="h5 fw-bold mb-1" style="color:var(--navy-800);"><?= e(APP_NAME) ?></h1>
      <p class="text-muted small mb-0">Silakan masuk dengan akun Anda</p>
    </div>

    <?php if ($error !== ''): ?>
      <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
      </div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label fw-medium small">Username</label>
        <div class="input-group">
          <span class="input-group-text bg-white"><i class="bi bi-person text-muted"></i></span>
          <input type="text" name="username" class="form-control" placeholder="Masukkan username" value="<?= e($_POST['username'] ?? '') ?>" required autofocus>
        </div>
      </div>
      <div class="mb-4">
        <label class="form-label fw-medium small">Password</label>
        <div class="input-group">
          <span class="input-group-text bg-white"><i class="bi bi-lock text-muted"></i></span>
          <input type="password" name="password" class="form-control" placeholder="Masukkan password" required>
        </div>
      </div>
      <button type="submit" class="btn btn-navy w-100 py-2 fw-semibold">
        <i class="bi bi-box-arrow-in-right me-1"></i> Masuk ke Sistem
      </button>
    </form>

    <div class="mt-4 pt-3 border-top small text-muted">
      <div class="fw-semibold mb-1 text-dark">Akun Demo:</div>
      <div class="d-flex justify-content-between">
        <span>Kasir: <code>kasir</code> / <code>kasir123</code></span>
      </div>
    </div>
  </div>
</div>
</body>
</html>
