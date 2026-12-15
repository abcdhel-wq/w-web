<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_login(true);
$wajib = !empty($user['must_change_password']);
$galat = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pwBaru = (string) ($_POST['password_baru'] ?? '');
    $pwKonfirmasi = (string) ($_POST['konfirmasi_password'] ?? '');

    if (strlen($pwBaru) < 6) {
        $galat = 'Kata sandi baru minimal 6 karakter.';
    } elseif ($pwBaru !== $pwKonfirmasi) {
        $galat = 'Konfirmasi kata sandi tidak cocok.';
    } else {
        $upd = $pdo->prepare('UPDATE users SET password_hash = :h, must_change_password = 0 WHERE id = :id');
        $upd->execute([
            'h' => password_hash($pwBaru, PASSWORD_DEFAULT),
            'id' => (int) $user['id'],
        ]);
        $_SESSION['user']['must_change_password'] = false;
        header('Location: index.php?status=pw_diubah', true, 303);
        exit;
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Ganti Kata Sandi - BookHouse</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-body">
  <main class="soft-card" style="width:min(460px, 100%);padding:30px;">
    <div class="brand" style="padding:0 0 14px;">
      <div class="brand-mark" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      </div>
      <div>
        <div class="brand-title">Ganti Kata Sandi</div>
        <div class="brand-sub"><?= aman($user['nama']) ?> (<?= aman($user['username']) ?>)</div>
      </div>
    </div>

    <?php if ($wajib): ?>
      <div class="alert alert-danger" style="margin-bottom:14px;background:#FFF0E8;color:#B83A00;border-color:#FDBA74;">
        Demi keamanan akun Anda, silakan ganti kata sandi awal yang diberikan petugas sebelum melanjutkan ke dashboard.
      </div>
    <?php endif; ?>

    <?php if ($galat !== ''): ?>
      <div class="alert alert-danger" role="alert" style="margin-bottom:14px;"><?= aman($galat) ?></div>
    <?php endif; ?>

    <form method="post" action="ganti_password.php" style="display:flex;flex-direction:column;gap:14px;">
      <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">

      <div class="form-group">
        <label class="form-label" for="password_baru">Kata Sandi Baru</label>
        <input class="soft-input" id="password_baru" type="password" name="password_baru" minlength="6" placeholder="Minimal 6 karakter" autocomplete="new-password" required>
      </div>

      <div class="form-group">
        <label class="form-label" for="konfirmasi_password">Konfirmasi Kata Sandi Baru</label>
        <input class="soft-input" id="konfirmasi_password" type="password" name="konfirmasi_password" minlength="6" placeholder="Ulangi kata sandi baru" autocomplete="new-password" required>
      </div>

      <button type="submit" class="btn btn-coral btn-pill" style="width:100%;">Simpan Kata Sandi Baru</button>
    </form>

    <div style="margin-top:16px;display:flex;justify-content:space-between;align-items:center;">
      <?php if (!$wajib): ?>
        <a href="index.php" class="card-link">Kembali ke Dashboard</a>
      <?php else: ?>
        <span></span>
      <?php endif; ?>
      <form method="post" action="logout.php" style="margin:0;">
        <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
        <button type="submit" class="btn btn-soft btn-sm">Keluar</button>
      </form>
    </div>
  </main>
</body>
</html>
