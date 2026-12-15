<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['admin', 'petugas']);

$q = trim($_GET['q'] ?? '');
$like = '%' . addcslashes($q, '%_\\') . '%';
$stmt = $pdo->prepare("
    SELECT a.id, a.nama, a.email, a.created_at,
           COUNT(p.id) AS total_pinjam,
           SUM(CASE WHEN p.status = 'dipinjam' THEN 1 ELSE 0 END) AS sedang_pinjam
    FROM anggota a
    LEFT JOIN peminjaman p ON p.anggota_id = a.id
    WHERE a.nama LIKE :q1 OR a.email LIKE :q2
    GROUP BY a.id, a.nama, a.email, a.created_at
    ORDER BY a.id DESC
");
$stmt->execute(['q1' => $like, 'q2' => $like]);
$anggota = $stmt->fetchAll();

$pageTitle = 'Daftar Anggota';
$activeNav = 'anggota';
$searchAction = 'anggota.php';
$searchPlaceholder = 'Cari nama atau email anggota...';
$searchValue = $q;
require __DIR__ . '/includes/layout_start.php';
?>

<div class="page-head">
  <div>
    <h1 class="page-title"><?= ($user['role'] ?? '') === 'admin' ? 'Data Anggota (Audit)' : 'Kelola Anggota Perpustakaan' ?></h1>
    <p class="page-subtitle">Data anggota terdaftar beserta riwayat peminjaman aktif.</p>
  </div>
  <?php if (($user['role'] ?? '') === 'petugas'): ?>
    <a href="tambah_anggota.php" class="btn btn-coral">+ Tambah Anggota</a>
  <?php else: ?>
    <span class="badge badge-neutral">Mode Audit Administrator</span>
  <?php endif; ?>
</div>

<?php if (($_GET['status'] ?? '') === 'sukses'): ?>
  <div class="alert alert-success" role="status">Anggota baru berhasil ditambahkan.</div>
<?php endif; ?>

<section class="soft-card">
  <div class="card-head">
    <h2 class="card-title">Anggota Terdaftar</h2>
    <span class="badge badge-neutral"><?= count($anggota) ?> anggota</span>
  </div>
  <div class="table-wrap">
    <table class="soft-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Nama Lengkap</th>
          <th>Email</th>
          <th>Total Peminjaman</th>
          <th>Pinjaman Aktif</th>
          <th>Terdaftar</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($anggota as $item): ?>
          <tr>
            <td><strong>#<?= str_pad((string) $item['id'], 3, '0', STR_PAD_LEFT) ?></strong></td>
            <td><?= aman($item['nama']) ?></td>
            <td><?= aman($item['email']) ?></td>
            <td><?= (int) $item['total_pinjam'] ?> transaksi</td>
            <td>
              <?php $aktif = (int) $item['sedang_pinjam']; ?>
              <span class="badge <?= $aktif > 0 ? 'badge-warning' : 'badge-success' ?>">
                <?= $aktif > 0 ? $aktif . ' aktif' : 'Bebas pinjam' ?>
              </span>
            </td>
            <td><?= aman(format_tanggal_id($item['created_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$anggota): ?>
          <tr><td colspan="6" style="color:var(--text-secondary);">Belum ada anggota ditemukan.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
