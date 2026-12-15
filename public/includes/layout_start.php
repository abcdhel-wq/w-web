<?php
$pageTitle = $pageTitle ?? 'BookHouse Perpustakaan';
$activeNav = $activeNav ?? 'dashboard';
$searchAction = $searchAction ?? 'index.php';
$searchPlaceholder = $searchPlaceholder ?? 'Cari judul atau penulis buku...';
$searchValue = $searchValue ?? '';

$userRole = $user['role'] ?? 'anggota';
$isAdmin = $userRole === 'admin';
$isPetugas = $userRole === 'petugas';
$isAnggota = $userRole === 'anggota';
$roleLabel = match ($userRole) {
    'admin' => 'Administrator',
    'petugas' => 'Petugas Sirkulasi',
    default => 'Anggota',
};

$inisial = 'BH';
if (!empty($user['nama'])) {
    $parts = preg_split('/\s+/', trim($user['nama'])) ?: [];
    $inisial = strtoupper(substr($parts[0] ?? 'B', 0, 1) . substr($parts[1] ?? ($parts[0][1] ?? ''), 0, 1));
}

$badgeTopbarCount = 0;
if (isset($pdo) && $pdo instanceof PDO) {
    if ($isAdmin) {
        $badgeTopbarCount = (int) $pdo->query('SELECT COUNT(*) FROM buku WHERE stok <= 2')->fetchColumn();
    } elseif ($isPetugas) {
        // Petugas: hitung total pengajuan online + validasi pengembalian yang menunggu
        $badgeTopbarCount = (int) $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status IN ('menunggu_persetujuan', 'menunggu_pengembalian')")->fetchColumn();
    } elseif (!empty($user['anggota_id'])) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM peminjaman WHERE anggota_id = :aid AND status IN ('menunggu_persetujuan', 'dipinjam', 'menunggu_pengembalian')");
        $st->execute(['aid' => (int) $user['anggota_id']]);
        $badgeTopbarCount = (int) $st->fetchColumn();
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= aman($pageTitle) ?> - BookHouse</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-shell">
  <div class="sidebar-backdrop no-print" id="sidebarBackdrop" aria-hidden="true"></div>

  <aside class="sidebar no-print" id="sidebar" data-collapsed="false">
    <div class="sidebar-top">
      <div class="sidebar-header">
        <a href="index.php" class="brand" title="BookHouse Perpustakaan">
          <div class="brand-mark" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
              <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
            </svg>
          </div>
          <div class="brand-text">
            <div class="brand-title">BookHouse</div>
            <div class="brand-sub"><?= aman($roleLabel) ?></div>
          </div>
        </a>

        <button type="button" class="sidebar-toggle-btn" id="sidebarToggleBtn" aria-label="Buka atau tutup sidebar" aria-expanded="true" title="Tutup / Kecilkan Sidebar">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="15 18 9 12 15 6"/>
          </svg>
        </button>
      </div>

      <div class="nav-label"><?= $isAdmin ? 'Manajemen & Audit' : ($isPetugas ? 'Meja Sirkulasi' : 'Portal Anggota') ?></div>
      <nav class="nav-section" aria-label="Navigasi utama">
        <?php if ($isAdmin): ?>
          <a href="index.php" class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" title="Master Buku & Statistik">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
            <span>Master Buku</span>
          </a>
          <a href="laporan.php" class="nav-link <?= $activeNav === 'laporan' ? 'active' : '' ?>" title="Laporan & Export PDF">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            <span>Laporan & PDF</span>
          </a>
          <a href="pengguna.php" class="nav-link <?= $activeNav === 'pengguna' ? 'active' : '' ?>" title="Kelola Akun Staf">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <span>Kelola Staf</span>
          </a>
          <a href="anggota.php" class="nav-link <?= $activeNav === 'anggota' ? 'active' : '' ?>" title="Data Anggota (Audit)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <span>Data Anggota</span>
          </a>
        <?php elseif ($isPetugas): ?>
          <a href="index.php" class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" title="Dashboard Sirkulasi">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
            <span>Dashboard Sirkulasi</span>
          </a>
          <a href="peminjaman.php" class="nav-link <?= $activeNav === 'peminjaman' ? 'active' : '' ?>" title="Peminjaman, Validasi & Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
            <span>Peminjaman & Validasi</span>
          </a>
          <a href="anggota.php" class="nav-link <?= $activeNav === 'anggota' ? 'active' : '' ?>" title="Kelola Anggota">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <span>Kelola Anggota</span>
          </a>
        <?php else: ?>
          <a href="index.php" class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" title="Jelajah Katalog">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
            <span>Jelajah Katalog</span>
          </a>
          <a href="pinjaman_saya.php" class="nav-link <?= $activeNav === 'pinjaman_saya' ? 'active' : '' ?>" title="Pinjam Online & Riwayat">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <span>Pinjaman Saya</span>
          </a>
          <a href="ganti_password.php" class="nav-link" title="Ganti Kata Sandi">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span>Ganti Kata Sandi</span>
          </a>
        <?php endif; ?>
      </nav>
    </div>

    <div class="nav-section">
      <div class="nav-label">Akun</div>
      <form method="post" action="logout.php" style="margin:0;">
        <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
        <button type="submit" class="nav-link logout" title="Keluar" style="width:100%;border:0;background:transparent;cursor:pointer;font-family:inherit;text-align:left;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
          <span>Keluar</span>
        </button>
      </form>
    </div>
  </aside>
  <script>
    (function () {
      try {
        if (window.innerWidth > 767 && localStorage.getItem('bookhouse_sidebar_collapsed') === 'true') {
          var sb = document.getElementById('sidebar');
          var btn = document.getElementById('sidebarToggleBtn');
          if (sb) {
            sb.classList.add('sidebar-collapsed');
            sb.setAttribute('data-collapsed', 'true');
          }
          if (btn) btn.setAttribute('aria-expanded', 'false');
        }
      } catch (e) {}
    })();
  </script>

  <div class="main-area">
    <header class="topbar no-print">
      <div class="topbar-left">
        <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Buka menu navigasi">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>
        <form class="search-pill" method="get" action="<?= aman($searchAction) ?>">
          <input type="search" name="q" value="<?= aman($searchValue) ?>" placeholder="<?= aman($searchPlaceholder) ?>">
          <button type="submit" class="btn btn-coral btn-pill btn-sm">Cari</button>
        </form>
      </div>

      <div class="topbar-right">
        <a href="<?= $isAdmin ? 'index.php#stok-menipis' : ($isPetugas ? 'peminjaman.php?filter=menunggu' : 'pinjaman_saya.php') ?>" class="icon-chip" title="<?= $isAdmin ? 'Buku stok menipis' : ($isPetugas ? 'Menunggu persetujuan / validasi' : 'Pinjaman saya') ?>">
          <?php if ($isAdmin): ?>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
          <?php else: ?>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
          <?php endif; ?>
          <?php if ($badgeTopbarCount > 0): ?>
            <span class="dot-count"><?= $badgeTopbarCount ?></span>
          <?php endif; ?>
        </a>

        <div class="user-chip">
          <div class="avatar-circle"><?= aman($inisial) ?></div>
          <div class="user-meta">
            <div class="user-name"><?= aman($user['nama'] ?? 'Pengguna') ?></div>
            <div class="user-role"><?= aman($roleLabel) ?></div>
          </div>
        </div>
      </div>
    </header>
