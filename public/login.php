<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

if (current_user()) {
    if (!empty($_SESSION['user']['must_change_password'])) {
        header('Location: ganti_password.php', true, 303);
    } else {
        header('Location: index.php', true, 303);
    }
    exit;
}

$next = $_GET['next'] ?? $_POST['next'] ?? 'index.php';
if (!preg_match('/^[a-zA-Z0-9_.-]+(\?[a-zA-Z0-9_=&%.-]*)?$/', $next) || str_contains($next, '..')) {
    $next = 'index.php';
}

$mode = $_GET['mode'] ?? 'petugas';
if (!in_array($mode, ['petugas', 'anggota', 'admin'], true)) {
    $mode = 'petugas';
}

$galatLeft = '';
$galatAdmin = '';
$identityLeft = '';
$identityAdmin = '';
$leftRole = $mode === 'anggota' ? 'anggota' : 'petugas';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $loginRole = $_POST['login_role'] ?? 'petugas';
    if (!in_array($loginRole, ['petugas', 'anggota', 'admin'], true)) {
        $loginRole = 'petugas';
    }
    $mode = $loginRole;
    if ($loginRole !== 'admin') {
        $leftRole = $loginRole;
    }

    $identity = trim($_POST['identity'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if ($loginRole === 'admin') {
        $identityAdmin = $identity;
    } else {
        $identityLeft = $identity;
    }

    if ($identity === '' || $password === '') {
        $msg = 'Username/email dan kata sandi wajib diisi.';
        if ($loginRole === 'admin') {
            $galatAdmin = $msg;
        } else {
            $galatLeft = $msg;
        }
    } else {
        $res = attempt_login($pdo, $identity, $password, $loginRole);
        if ($res['ok']) {
            if (!empty($res['user']['must_change_password'])) {
                header('Location: ganti_password.php', true, 303);
                exit;
            }
            header('Location: ' . $next, true, 303);
            exit;
        }
        $msg = $res['error'] ?? 'Login gagal.';
        if ($loginRole === 'admin') {
            $galatAdmin = $msg;
        } else {
            $galatLeft = $msg;
        }
    }
}

$statusLogout = ($_GET['status'] ?? '') === 'logout';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Masuk - BookHouse Perpustakaan</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-body">
  <main class="auth-container <?= $mode === 'admin' ? 'active' : '' ?>" id="authContainer">
    <!-- Form Login Administrator (Sisi Kanan saat .active) -->
    <div class="form-container sign-up">
      <form method="post" action="login.php">
        <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
        <input type="hidden" name="next" value="<?= aman($next) ?>">
        <input type="hidden" name="login_role" value="admin">

        <div class="brand" style="padding:0 0 4px;">
          <div class="brand-mark" style="width:36px;height:36px;border-radius:11px;background:#111111;color:#F24E00;" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
            </svg>
          </div>
          <div>
            <div class="brand-title" style="font-size:1rem;">BookHouse</div>
            <div class="brand-sub">Portal Administrator</div>
          </div>
        </div>

        <h1 class="auth-title">Login Admin</h1>
        <p class="auth-sub">Khusus akun Administrator (Master Buku, Laporan PDF & Staf).</p>

        <?php if ($statusLogout && $mode === 'admin'): ?>
          <div class="alert alert-success" role="status" style="padding:9px 12px;font-size:0.8rem;">Anda berhasil keluar dari sesi.</div>
        <?php endif; ?>

        <?php if ($galatAdmin !== ''): ?>
          <div class="alert alert-danger" role="alert" style="padding:9px 12px;font-size:0.8rem;"><?= aman($galatAdmin) ?></div>
        <?php endif; ?>

        <input class="soft-input" id="admin_identity" name="identity" value="<?= aman($identityAdmin) ?>" placeholder="Username atau Email Admin" autocomplete="username" required>
        <input class="soft-input" id="admin_password" type="password" name="password" placeholder="Kata Sandi Admin" autocomplete="current-password" required>

        <button type="submit" class="btn btn-coral btn-pill" style="width:100%;padding:11px 18px;margin-top:2px;">
          Masuk sebagai Admin
        </button>

        <div class="mobile-auth-switch">
          Masuk sebagai Petugas / Anggota? <button type="button" id="mobileLeftBtn">Pindah Portal</button>
        </div>
      </form>
    </div>

    <!-- Form Login Petugas / Anggota (Sisi Kiri default) -->
    <div class="form-container sign-in">
      <form method="post" action="login.php" id="leftLoginForm">
        <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
        <input type="hidden" name="next" value="<?= aman($next) ?>">
        <input type="hidden" name="login_role" id="leftRoleInput" value="<?= aman($leftRole) ?>">

        <div class="brand" style="padding:0 0 2px;">
          <div class="brand-mark" style="width:36px;height:36px;border-radius:11px;" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
              <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
            </svg>
          </div>
          <div>
            <div class="brand-title" style="font-size:1rem;">BookHouse</div>
            <div class="brand-sub" id="leftPortalSub"><?= $leftRole === 'anggota' ? 'Portal Anggota Perpustakaan' : 'Portal Petugas Sirkulasi' ?></div>
          </div>
        </div>

        <div class="soft-tabs" style="align-self:flex-start;">
          <button type="button" class="soft-tab <?= $leftRole === 'petugas' ? 'active' : '' ?>" id="tabPetugas" style="border:0;cursor:pointer;font-family:inherit;">Petugas</button>
          <button type="button" class="soft-tab <?= $leftRole === 'anggota' ? 'active' : '' ?>" id="tabAnggota" style="border:0;cursor:pointer;font-family:inherit;">Anggota</button>
        </div>

        <h1 class="auth-title" id="leftTitle"><?= $leftRole === 'anggota' ? 'Login Anggota' : 'Login Petugas' ?></h1>
        <p class="auth-sub" id="leftDesc">
          <?= $leftRole === 'anggota'
              ? 'Masuk dengan email/username & sandi yang didaftarkan petugas.'
              : 'Khusus akun Petugas layanan peminjaman, pengembalian & anggota.' ?>
        </p>

        <?php if ($statusLogout && $mode !== 'admin'): ?>
          <div class="alert alert-success" role="status" style="padding:9px 12px;font-size:0.8rem;">Anda berhasil keluar dari sesi.</div>
        <?php endif; ?>

        <?php if ($galatLeft !== ''): ?>
          <div class="alert alert-danger" role="alert" style="padding:9px 12px;font-size:0.8rem;"><?= aman($galatLeft) ?></div>
        <?php endif; ?>

        <input class="soft-input" id="left_identity" name="identity" value="<?= aman($identityLeft) ?>" placeholder="Username atau Email" autocomplete="username" required>
        <input class="soft-input" id="left_password" type="password" name="password" placeholder="Kata Sandi" autocomplete="current-password" required>

        <button type="submit" class="btn btn-coral btn-pill" id="leftSubmitBtn" style="width:100%;padding:11px 18px;margin-top:2px;">
          <?= $leftRole === 'anggota' ? 'Masuk sebagai Anggota' : 'Masuk sebagai Petugas' ?>
        </button>

        <div class="demo-box" id="anggotaInfoBox" style="<?= $leftRole === 'anggota' ? '' : 'display:none;' ?>">
          Akun anggota didaftarkan oleh <strong>Petugas</strong> di meja layanan. Saat login pertama kali, Anda akan diminta mengganti kata sandi awal.
        </div>

        <div class="mobile-auth-switch">
          Masuk sebagai Admin? <button type="button" id="mobileAdminBtn">Pindah ke Login Admin</button>
        </div>
      </form>
    </div>

    <!-- Overlay Panel Geser antara Petugas/Anggota & Admin -->
    <div class="toggle-container">
      <div class="toggle">
        <div class="toggle-panel toggle-left">
          <h2>Petugas & Anggota</h2>
          <p>Masuk sebagai Petugas Sirkulasi untuk layanan meja depan, atau sebagai Anggota untuk mengajukan peminjaman & pengembalian online.</p>
          <button type="button" class="btn-ghost-cream" id="switchLeft">Login Petugas / Anggota</button>
        </div>
        <div class="toggle-panel toggle-right">
          <h2>Portal Admin</h2>
          <p>Masuk sebagai Administrator Perpustakaan untuk akses penuh master buku, laporan bulanan/tahunan PDF, dan kelola akun staf.</p>
          <button type="button" class="btn-ghost-cream" id="switchAdmin">Login Admin</button>
        </div>
      </div>
    </div>
  </main>

  <script>
    var authContainer = document.getElementById('authContainer');
    var switchAdmin = document.getElementById('switchAdmin');
    var switchLeft = document.getElementById('switchLeft');
    var mobileAdminBtn = document.getElementById('mobileAdminBtn');
    var mobileLeftBtn = document.getElementById('mobileLeftBtn');

    var tabPetugas = document.getElementById('tabPetugas');
    var tabAnggota = document.getElementById('tabAnggota');
    var leftRoleInput = document.getElementById('leftRoleInput');
    var leftTitle = document.getElementById('leftTitle');
    var leftPortalSub = document.getElementById('leftPortalSub');
    var leftDesc = document.getElementById('leftDesc');
    var leftSubmitBtn = document.getElementById('leftSubmitBtn');
    var anggotaInfoBox = document.getElementById('anggotaInfoBox');

    function setLeftRole(role) {
      leftRoleInput.value = role;
      var isAnggota = role === 'anggota';
      tabPetugas.classList.toggle('active', !isAnggota);
      tabAnggota.classList.toggle('active', isAnggota);
      leftTitle.textContent = isAnggota ? 'Login Anggota' : 'Login Petugas';
      leftPortalSub.textContent = isAnggota ? 'Portal Anggota Perpustakaan' : 'Portal Petugas Sirkulasi';
      leftDesc.textContent = isAnggota
        ? 'Masuk dengan email/username & sandi yang didaftarkan petugas.'
        : 'Khusus akun Petugas layanan peminjaman, pengembalian & anggota.';
      leftSubmitBtn.textContent = isAnggota ? 'Masuk sebagai Anggota' : 'Masuk sebagai Petugas';
      anggotaInfoBox.style.display = isAnggota ? '' : 'none';
    }

    if (tabPetugas) tabPetugas.addEventListener('click', function () { setLeftRole('petugas'); });
    if (tabAnggota) tabAnggota.addEventListener('click', function () { setLeftRole('anggota'); });

    function bukaAdmin() { authContainer.classList.add('active'); }
    function bukaLeft() { authContainer.classList.remove('active'); }

    if (switchAdmin) switchAdmin.addEventListener('click', bukaAdmin);
    if (switchLeft) switchLeft.addEventListener('click', bukaLeft);
    if (mobileAdminBtn) mobileAdminBtn.addEventListener('click', bukaAdmin);
    if (mobileLeftBtn) mobileLeftBtn.addEventListener('click', bukaLeft);
  </script>
</body>
</html>
