<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['petugas']);

$galat = [
    'kosong' => 'Semua kolom (nama, email, username, dan kata sandi awal) wajib diisi.',
    'email' => 'Format email tidak valid.',
    'username' => 'Username harus 3-50 karakter (huruf, angka, titik, garis bawah, atau strip).',
    'password' => 'Kata sandi awal minimal 6 karakter.',
    'duplikat' => 'Email atau username sudah terdaftar.',
][$_GET['galat'] ?? ''] ?? '';

$pageTitle = 'Tambah Anggota';
$activeNav = 'anggota';
$searchAction = 'anggota.php';
$searchPlaceholder = 'Cari nama atau email anggota...';
require __DIR__ . '/includes/layout_start.php';
?>

<div class="page-head">
  <div>
    <h1 class="page-title">Tambah Anggota Baru</h1>
    <p class="page-subtitle">Daftarkan anggota beserta akun login awal untuk peminjaman online.</p>
  </div>
  <a href="anggota.php" class="btn btn-soft">Kembali ke Daftar Anggota</a>
</div>

<?php if ($galat !== ''): ?>
  <div class="alert alert-danger" role="alert"><?= aman($galat) ?></div>
<?php endif; ?>

<section class="soft-card" style="max-width:600px;">
  <form method="post" action="simpan_anggota.php" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">

    <div class="form-group full">
      <label class="form-label" for="nama">Nama Lengkap</label>
      <input class="soft-input" id="nama" name="nama" maxlength="100" placeholder="Contoh: Rina Kartika" required>
    </div>

    <div class="form-group">
      <label class="form-label" for="email">Alamat Email</label>
      <input class="soft-input" id="email" type="email" name="email" maxlength="150" placeholder="rina@example.com" required>
    </div>

    <div class="form-group">
      <label class="form-label" for="username">Username Login</label>
      <input class="soft-input" id="username" name="username" maxlength="50" placeholder="contoh: rina.kartika" required>
    </div>

    <div class="form-group full">
      <label class="form-label" for="password">Kata Sandi Awal (untuk login pertama)</label>
      <input class="soft-input" id="password" type="password" name="password" minlength="6" placeholder="Minimal 6 karakter" required>
      <span class="activity-sub">Anggota akan otomatis diarahkan ke halaman ganti kata sandi saat pertama kali login.</span>
    </div>

    <div class="form-group full btn-group" style="margin-top:6px;">
      <button type="submit" class="btn btn-coral">Simpan & Buat Akun Anggota</button>
      <a href="anggota.php" class="btn btn-soft">Batal</a>
    </div>
  </form>
</section>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
