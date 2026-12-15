<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['admin', 'petugas', 'anggota']);
$userRole = $user['role'] ?? 'anggota';
$isAdmin = $userRole === 'admin';
$isPetugas = $userRole === 'petugas';
$isAnggota = $userRole === 'anggota';

// Pencarian katalog buku (tersedia untuk kedua peran)
$q = trim($_GET['q'] ?? '');
$like = '%' . addcslashes($q, '%_\\') . '%';
$stmt = $pdo->prepare('SELECT id, kode, judul, penulis, penerbit, stok FROM buku WHERE judul LIKE :q1 OR penulis LIKE :q2 OR kode LIKE :q3 ORDER BY id DESC');
$stmt->execute(['q1' => $like, 'q2' => $like, 'q3' => $like]);
$daftarBuku = $stmt->fetchAll();

$bukuTerbaru = $pdo->query('SELECT id, kode, judul, penulis, stok FROM buku ORDER BY id DESC LIMIT 3')->fetchAll();

if ($isAdmin) {
    // KPI & data khusus Administrator (Manajerial & Master Koleksi)
    $totalJudul = (int) $pdo->query('SELECT COUNT(*) FROM buku')->fetchColumn();
    $totalStok = (int) $pdo->query('SELECT COALESCE(SUM(stok), 0) FROM buku')->fetchColumn();
    $totalDenda = (int) $pdo->query('SELECT COALESCE(SUM(denda), 0) FROM peminjaman')->fetchColumn();
    $totalStaf = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $totalAnggota = (int) $pdo->query('SELECT COUNT(*) FROM anggota')->fetchColumn();

    $bukuMenipis = $pdo->query('SELECT id, kode, judul, penulis, stok FROM buku WHERE stok <= 2 ORDER BY stok ASC, id DESC LIMIT 6')->fetchAll();
} elseif ($isPetugas) {
    // KPI & data khusus Petugas Sirkulasi (Operasional Meja Layanan)
    $menungguValidasi = (int) $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status IN ('menunggu_persetujuan', 'menunggu_pengembalian')")->fetchColumn();
    $sedangDipinjam = (int) $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status IN ('dipinjam', 'menunggu_pengembalian')")->fetchColumn();
    $terlambatCount = (int) $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status IN ('dipinjam', 'menunggu_pengembalian') AND tanggal_jatuh_tempo < CURDATE()")->fetchColumn();
    $totalAnggota = (int) $pdo->query('SELECT COUNT(*) FROM anggota')->fetchColumn();

    $pinjamanAktif = $pdo->query("
        SELECT p.id, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.status, p.denda,
               a.nama AS nama_anggota,
               COALESCE(SUM(pd.jumlah), 0) AS total_eksemplar,
               COALESCE(SUM(pd.jumlah_kembali), 0) AS total_kembali,
               GROUP_CONCAT(CONCAT(b.judul, ' (', (pd.jumlah - pd.jumlah_kembali), ' sisa)') SEPARATOR ', ') AS daftar_buku
        FROM peminjaman p
        JOIN anggota a ON a.id = p.anggota_id
        JOIN peminjaman_detail pd ON pd.peminjaman_id = p.id
        JOIN buku b ON b.id = pd.buku_id
        WHERE p.status IN ('menunggu_persetujuan', 'menunggu_pengembalian', 'dipinjam')
        GROUP BY p.id, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.status, p.denda, a.nama
        ORDER BY FIELD(p.status, 'menunggu_persetujuan', 'menunggu_pengembalian', 'dipinjam'), p.tanggal_jatuh_tempo ASC
        LIMIT 8
    ")->fetchAll();

    $riwayatTerbaru = $pdo->query("
        SELECT p.id, p.kode_peminjaman, p.tanggal_pinjam, p.status, a.nama AS nama_anggota,
               COALESCE(SUM(pd.jumlah), 0) AS total_eksemplar
        FROM peminjaman p
        JOIN anggota a ON a.id = p.anggota_id
        LEFT JOIN peminjaman_detail pd ON pd.peminjaman_id = p.id
        GROUP BY p.id, p.kode_peminjaman, p.tanggal_pinjam, p.status, a.nama
        ORDER BY p.id DESC
        LIMIT 5
    ")->fetchAll();
} else {
    // KPI & data khusus Portal Anggota
    $anggotaId = (int) ($user['anggota_id'] ?? 0);
    $totalJudul = (int) $pdo->query('SELECT COUNT(*) FROM buku')->fetchColumn();
    $totalStok = (int) $pdo->query('SELECT COALESCE(SUM(stok), 0) FROM buku')->fetchColumn();
    $pinjamanSaya = [];
    $sisaBukuSaya = 0;
    $dendaSaya = 0;
    $menungguSaya = 0;
    if ($anggotaId > 0) {
        $stSaya = $pdo->prepare("
            SELECT p.id, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.status, p.denda,
                   COALESCE(SUM(pd.jumlah), 0) AS total_eksemplar,
                   COALESCE(SUM(pd.jumlah_kembali), 0) AS total_kembali,
                   GROUP_CONCAT(CONCAT(b.judul, ' (', (pd.jumlah - pd.jumlah_kembali), ' eks)') SEPARATOR ', ') AS daftar_buku
            FROM peminjaman p
            JOIN peminjaman_detail pd ON pd.peminjaman_id = p.id
            JOIN buku b ON b.id = pd.buku_id
            WHERE p.anggota_id = :aid AND p.status IN ('menunggu_persetujuan', 'dipinjam', 'menunggu_pengembalian')
            GROUP BY p.id, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.status, p.denda
            ORDER BY p.id DESC
            LIMIT 5
        ");
        $stSaya->execute(['aid' => $anggotaId]);
        $pinjamanSaya = $stSaya->fetchAll();
        foreach ($pinjamanSaya as $ps) {
            if ($ps['status'] === 'menunggu_persetujuan' || $ps['status'] === 'menunggu_pengembalian') {
                $menungguSaya++;
            }
            if ($ps['status'] === 'dipinjam' || $ps['status'] === 'menunggu_pengembalian') {
                $sisaBukuSaya += max(0, (int) $ps['total_eksemplar'] - (int) $ps['total_kembali']);
            }
            $dendaSaya += status_peminjaman_info($ps)['estimasi_denda'];
        }
    }
}

$pesan = [
    'sukses' => ['type' => 'success', 'text' => 'Data buku berhasil disimpan.'],
    'diubah' => ['type' => 'success', 'text' => 'Data buku berhasil diperbarui.'],
    'dihapus' => ['type' => 'success', 'text' => 'Data buku berhasil dihapus.'],
    'pw_diubah' => ['type' => 'success', 'text' => 'Kata sandi baru berhasil disimpan. Selamat datang di BookHouse!'],
];
$galatMap = [
    'terpakai' => ['type' => 'danger', 'text' => 'Buku tidak dapat dihapus karena masih tercatat dalam transaksi peminjaman.'],
    'input' => ['type' => 'danger', 'text' => 'Input data buku tidak valid atau kode buku sudah digunakan.'],
];
$notifikasi = $pesan[$_GET['status'] ?? ''] ?? $galatMap[$_GET['galat'] ?? ''] ?? null;

$pageTitle = $isAdmin ? 'Master Buku & Statistik' : ($isPetugas ? 'Dashboard Sirkulasi' : 'Jelajah Katalog');
$activeNav = 'dashboard';
$searchAction = 'index.php';
$searchPlaceholder = 'Cari judul, penulis, atau kode buku...';
$searchValue = $q;
require __DIR__ . '/includes/layout_start.php';
?>

<?php if ($isAdmin): ?>
  <!-- ==================== WORKSPACE KHUSUS ADMINISTRATOR ==================== -->
  <div class="page-head">
    <div>
      <h1 class="page-title">Dashboard Administrator</h1>
      <p class="page-subtitle">Pengelolaan master koleksi buku, pemantauan stok, laporan manajerial PDF, dan akun staf.</p>
    </div>
    <div class="btn-group">
      <a href="laporan.php" class="btn btn-coral">Laporan & Export PDF</a>
      <a href="pengguna.php" class="btn btn-teal">Kelola Akun Staf</a>
    </div>
  </div>

  <?php if ($notifikasi): ?>
    <div class="alert alert-<?= aman($notifikasi['type']) ?>" role="status"><?= aman($notifikasi['text']) ?></div>
  <?php endif; ?>

  <section class="stats-grid" aria-label="Ringkasan manajerial">
    <div class="stat-card">
      <div class="stat-icon coral">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
      </div>
      <div>
        <div class="stat-label">Total Judul Buku</div>
        <div class="stat-value"><?= $totalJudul ?></div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon teal">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="7" y1="8" x2="17" y2="8"/><line x1="7" y1="12" x2="17" y2="12"/><line x1="7" y1="16" x2="12" y2="16"/></svg>
      </div>
      <div>
        <div class="stat-label">Total Stok Koleksi</div>
        <div class="stat-value"><?= $totalStok ?> eks</div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon amber">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
      </div>
      <div>
        <div class="stat-label">Total Denda Tercatat</div>
        <div class="stat-value" style="font-size:1.15rem;"><?= aman(format_rupiah($totalDenda)) ?></div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon slate">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
      </div>
      <div>
        <div class="stat-label">Staf / Anggota</div>
        <div class="stat-value" style="font-size:1.18rem;"><?= $totalStaf ?> / <?= $totalAnggota ?></div>
      </div>
    </div>
  </section>

  <section class="dashboard-grid">
    <div class="stack-col">
      <!-- Koleksi Terbaru -->
      <div class="soft-card">
        <div class="card-head">
          <h2 class="card-title">Koleksi Terbaru</h2>
          <a href="#katalog" class="card-link">Lihat master katalog</a>
        </div>
        <div class="book-tiles">
          <?php
          $coverColors = ['sage', 'gold', 'peach'];
          foreach ($bukuTerbaru as $idx => $bk):
              $coverClass = $coverColors[$idx % count($coverColors)];
              $stokBuku = (int) $bk['stok'];
              $stockBadgeClass = $stokBuku > 3 ? 'stock-high' : 'stock-low';
          ?>
            <div class="book-tile">
              <div class="book-cover <?= $coverClass ?>">
                <div class="book-cover-top">
                  <span class="book-code-pill"><?= aman($bk['kode']) ?></span>
                  <span class="stock-badge <?= $stockBadgeClass ?>">Stok <?= $stokBuku ?></span>
                </div>
                <svg class="book-cover-watermark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                  <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                </svg>
              </div>
              <div class="book-tile-body">
                <div class="book-tile-title"><?= aman($bk['judul']) ?></div>
                <div class="book-tile-meta"><?= aman($bk['penulis']) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
          <?php if (!$bukuTerbaru): ?>
            <p class="page-subtitle">Belum ada buku di katalog. Tambahkan buku melalui formulir di samping.</p>
          <?php endif; ?>
        </div>
      </div>

      <!-- Master Katalog Buku (Khusus Admin: Edit & Hapus) -->
      <div class="soft-card" id="katalog">
        <div class="card-head">
          <div>
            <h2 class="card-title">Master Katalog Buku</h2>
            <?php if ($q !== ''): ?>
              <p class="page-subtitle">Hasil pencarian untuk "<?= aman($q) ?>" · <a href="index.php" class="card-link">Reset pencarian</a></p>
            <?php endif; ?>
          </div>
          <span class="badge badge-neutral"><?= count($daftarBuku) ?> judul</span>
        </div>
        <div class="table-wrap">
          <table class="soft-table catalog-table">
            <thead>
              <tr>
                <th class="col-kode">Kode</th>
                <th class="col-judul">Judul</th>
                <th>Penulis</th>
                <th>Penerbit</th>
                <th class="col-stok">Stok</th>
                <th class="col-aksi">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($daftarBuku as $buku):
                  $stok = (int) $buku['stok'];
                  $stokBadge = $stok === 0 ? 'badge-danger' : ($stok > 3 ? 'badge-success' : 'badge-warning');
              ?>
                <tr>
                  <td class="col-kode"><span class="catalog-code-badge"><?= aman($buku['kode']) ?></span></td>
                  <td class="col-judul"><strong><?= aman($buku['judul']) ?></strong></td>
                  <td><?= aman($buku['penulis']) ?></td>
                  <td><?= aman($buku['penerbit']) ?></td>
                  <td class="col-stok">
                    <span class="badge <?= $stokBadge ?>"><?= $stok ?> eks</span>
                  </td>
                  <td class="col-aksi">
                    <div class="btn-group catalog-actions">
                      <a href="edit_buku.php?id=<?= (int) $buku['id'] ?>" class="btn btn-soft btn-sm">Edit</a>
                      <form method="post" action="hapus_buku.php" style="margin:0;" onsubmit="return confirm('Yakin hapus buku ini?')">
                        <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $buku['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$daftarBuku): ?>
                <tr>
                  <td colspan="6" class="empty-state-cell">
                    <div class="empty-state">
                      <div class="empty-state-title">Katalog buku masih kosong.</div>
                      <div class="empty-state-desc">Tambahkan koleksi buku baru melalui formulir di kolom kanan.</div>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="stack-col">
      <!-- Tambah Buku (Khusus Admin) -->
      <div class="soft-card">
        <div class="card-head">
          <h2 class="card-title">Tambah Buku Baru</h2>
        </div>
        <form method="post" action="simpan_buku.php" class="form-grid">
          <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
          <div class="form-group">
            <label class="form-label" for="kode">Kode Buku</label>
            <input class="soft-input" id="kode" name="kode" maxlength="20" placeholder="BK001" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="stok">Stok</label>
            <input class="soft-input" id="stok" type="number" name="stok" min="0" value="1" required>
          </div>
          <div class="form-group full">
            <label class="form-label" for="judul">Judul Buku</label>
            <input class="soft-input" id="judul" name="judul" maxlength="150" placeholder="Masukkan judul buku" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="penulis">Penulis</label>
            <input class="soft-input" id="penulis" name="penulis" maxlength="100" placeholder="Nama penulis" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="penerbit">Penerbit</label>
            <input class="soft-input" id="penerbit" name="penerbit" maxlength="100" placeholder="Nama penerbit" required>
          </div>
          <div class="form-group full">
            <button type="submit" class="btn btn-coral" style="width:100%;">Simpan Buku ke Katalog</button>
          </div>
        </form>
      </div>

      <!-- Peringatan Stok Menipis (Khusus Admin untuk Pengadaan) -->
      <div class="soft-card" id="stok-menipis">
        <div class="card-head">
          <h2 class="card-title">Peringatan Stok Menipis</h2>
          <span class="badge <?= count($bukuMenipis) > 0 ? 'badge-danger' : 'badge-success' ?>">
            <?= count($bukuMenipis) ?> buku
          </span>
        </div>
        <div class="activity-list">
          <?php foreach ($bukuMenipis as $bm): ?>
            <div class="activity-item">
              <div>
                <div class="activity-title"><?= aman($bm['kode']) ?> · <?= aman($bm['judul']) ?></div>
                <div class="activity-sub">Sisa stok: <strong style="color:var(--danger);"><?= (int) $bm['stok'] ?> eks</strong></div>
              </div>
              <a href="edit_buku.php?id=<?= (int) $bm['id'] ?>" class="btn btn-soft btn-sm">Restok</a>
            </div>
          <?php endforeach; ?>
          <?php if (!$bukuMenipis): ?>
            <p class="page-subtitle">Semua stok buku dalam kondisi aman (atau katalog masih kosong).</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>

<?php elseif ($isPetugas): ?>
  <!-- ==================== WORKSPACE KHUSUS PETUGAS SIRKULASI ==================== -->
  <div class="page-head">
    <div>
      <h1 class="page-title">Dashboard Meja Sirkulasi</h1>
      <p class="page-subtitle">Persetujuan peminjaman online, validasi pengembalian buku, pendaftaran anggota, dan cek stok.</p>
    </div>
    <div class="btn-group">
      <a href="peminjaman.php?filter=menunggu" class="btn btn-coral">Validasi Pengajuan (<?= $menungguValidasi ?>)</a>
      <a href="tambah_anggota.php" class="btn btn-teal">+ Daftarkan Anggota</a>
    </div>
  </div>

  <section class="stats-grid" aria-label="Ringkasan sirkulasi harian">
    <div class="stat-card">
      <div class="stat-icon coral">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
      </div>
      <div>
        <div class="stat-label">Menunggu Validasi</div>
        <div class="stat-value"><?= $menungguValidasi ?></div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon amber">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      </div>
      <div>
        <div class="stat-label">Sedang Dipinjam</div>
        <div class="stat-value"><?= $sedangDipinjam ?></div>
      </div>
    </div>

    <div class="">
      <div class="stat-icon coral">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
      </div>
      <div>
        <div class="stat-label">Terlambat Kembali</div>
        <div class="stat-value"><?= $terlambatCount ?></div>
      </div>
    </div>
    
<div class="stat-card">
      <div class="stat-icon amber">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
      </div>
      <div>
        <div class="stat-label">Ditolak</div>
        <div class="stat-value" style="font-size:1.15rem;">0</div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon slate">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/></svg>
      </div>
      <div>
        <div class="stat-label">Anggota Terdaftar</div>
        <div class="stat-value"><?= $totalAnggota ?></div>
      </div>
    </div>
  </section>

  <section class="dashboard-grid">
    <div class="stack-col">
      <!-- Antrean & Jadwal Pengembalian Buku -->
      <div class="soft-card">
        <div class="card-head">
          <h2 class="card-title">Antrean Pengembalian Buku</h2>
          <a href="peminjaman.php" class="card-link">Kelola semua transaksi</a>
        </div>
        <div class="table-wrap">
          <table class="soft-table">
            <thead>
              <tr>
                <th>Peminjam & Buku</th>
                <th>Jatuh Tempo</th>
                <th>Denda</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pinjamanAktif as $pjm):
                  $info = status_peminjaman_info($pjm);
              ?>
                <tr>
                  <td>
                    <div style="font-weight:700;"><?= aman($pjm['nama_anggota']) ?></div>
                    <div class="activity-sub"><?= aman($pjm['kode_peminjaman']) ?> · <?= aman($pjm['daftar_buku']) ?></div>
                  </td>
                  <td>
                    <div><?= aman(format_tanggal_id($pjm['tanggal_jatuh_tempo'])) ?></div>
                    <span class="badge <?= aman($info['badge']) ?>"><?= aman($info['label']) ?></span>
                  </td>
                  <td style="font-weight:700;"><?= aman(format_rupiah($info['estimasi_denda'])) ?></td>
                  <td>
                    <div class="btn-group">
                      <?php if ($pjm['status'] === 'menunggu_persetujuan'): ?>
                        <form method="post" action="validasi_peminjaman.php" style="margin:0;">
                          <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
                          <input type="hidden" name="id" value="<?= (int) $pjm['id'] ?>">
                          <input type="hidden" name="keputusan" value="setujui">
                          <button type="submit" class="btn btn-coral btn-sm">Setujui</button>
                        </form>
                        <form method="post" action="validasi_peminjaman.php" style="margin:0;">
                          <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
                          <input type="hidden" name="id" value="<?= (int) $pjm['id'] ?>">
                          <input type="hidden" name="keputusan" value="tolak">
                          <button type="submit" class="btn btn-danger btn-sm">Tolak</button>
                        </form>
                      <?php elseif ($pjm['status'] === 'menunggu_pengembalian'): ?>
                        <a href="pengembalian.php?id=<?= (int) $pjm['id'] ?>" class="btn btn-coral btn-sm">Validasi Kembali</a>
                      <?php else: ?>
                        <a href="pengembalian.php?id=<?= (int) $pjm['id'] ?>" class="btn btn-teal btn-sm">Kembalikan</a>
                        <a href="cetak_peminjaman.php?id=<?= (int) $pjm['id'] ?>" class="btn btn-soft btn-sm">Tanda</a>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$pinjamanAktif): ?>
                <tr>
                  <td colspan="4" class="empty-state-cell">
                    <div class="empty-state">
                      <div class="empty-state-icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                          <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                          <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                          <polyline points="9 10 11 12 15 8"/>
                        </svg>
                      </div>
                      <div class="empty-state-title">Tidak ada peminjaman aktif saat ini.</div>
                      <div class="empty-state-desc">Klik tombol "+ Buat Peminjaman" untuk mencatat transaksi baru.</div>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Cek Ketersediaan Katalog (Read-Only untuk Petugas) -->
      <div class="soft-card" id="katalog">
        <div class="card-head">
          <div>
            <h2 class="card-title">Cek Ketersediaan Katalog Buku</h2>
            <?php if ($q !== ''): ?>
              <p class="page-subtitle">Hasil pencarian untuk "<?= aman($q) ?>" · <a href="index.php" class="card-link">Reset pencarian</a></p>
            <?php else: ?>
              <p class="page-subtitle">Mode baca saja untuk pengecekan stok di meja layanan (edit/hapus koleksi oleh Admin).</p>
            <?php endif; ?>
          </div>
          <span class="badge badge-neutral"><?= count($daftarBuku) ?> judul</span>
        </div>
        <div class="table-wrap">
          <table class="soft-table catalog-table">
            <thead>
              <tr>
                <th class="col-kode">Kode</th>
                <th class="col-judul">Judul</th>
                <th>Penulis</th>
                <th>Penerbit</th>
                <th class="col-stok">Stok</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($daftarBuku as $buku):
                  $stok = (int) $buku['stok'];
                  $stokBadge = $stok === 0 ? 'badge-danger' : ($stok > 3 ? 'badge-success' : 'badge-warning');
              ?>
                <tr>
                  <td class="col-kode"><span class="catalog-code-badge"><?= aman($buku['kode']) ?></span></td>
                  <td class="col-judul"><strong><?= aman($buku['judul']) ?></strong></td>
                  <td><?= aman($buku['penulis']) ?></td>
                  <td><?= aman($buku['penerbit']) ?></td>
                  <td class="col-stok">
                    <span class="badge <?= $stokBadge ?>"><?= $stok ?> eks</span>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$daftarBuku): ?>
                <tr>
                  <td colspan="5" class="empty-state-cell">
                    <div class="empty-state">
                      <div class="empty-state-title">Tidak ada buku ditemukan.</div>
                      <div class="empty-state-desc">Minta Administrator untuk menambahkan koleksi buku baru ke katalog.</div>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="stack-col">
      <!-- Aktivitas Peminjaman Terbaru -->
      <div class="soft-card">
        <div class="card-head">
          <h2 class="card-title">Aktivitas Peminjaman</h2>
          <a href="peminjaman.php" class="card-link">Semua transaksi</a>
        </div>
        <div class="activity-list">
          <?php foreach ($riwayatTerbaru as $item): ?>
            <div class="activity-item">
              <div>
                <div class="activity-title"><?= aman($item['kode_peminjaman']) ?> · <?= aman($item['nama_anggota']) ?></div>
                <div class="activity-sub"><?= aman(format_tanggal_id($item['tanggal_pinjam'])) ?> · <?= (int) $item['total_eksemplar'] ?> buku</div>
              </div>
              <a href="cetak_peminjaman.php?id=<?= (int) $item['id'] ?>" class="btn btn-soft btn-sm">Tanda</a>
            </div>
          <?php endforeach; ?>
          <?php if (!$riwayatTerbaru): ?>
            <p class="page-subtitle">Belum ada riwayat peminjaman.</p>
          <?php endif; ?>
        </div>
      </div>

      <!-- Panduan SOP Meja Sirkulasi -->
      <div class="soft-card">
        <div class="card-head">
          <h2 class="card-title">SOP Layanan Sirkulasi</h2>
        </div>
        <ul style="margin:0;padding-left:18px;color:var(--text-secondary);font-size:0.86rem;display:flex;flex-direction:column;gap:8px;">
          <li>Daftarkan anggota baru beserta username & sandi awal di <strong>Kelola Anggota</strong>.</li>
          <li>Validasi pengajuan peminjaman online sebelum menyerahkan fisik buku.</li>
          <li>Periksa fisik buku sebelum menyetujui validasi pengembalian online.</li>
          <li>Batas peminjaman aktif maksimal <strong>5 buku</strong> dan denda <strong>Rp 2.000/hari/buku</strong>.</li>
        </ul>
      </div>
    </div>
  </section>

<?php else: ?>
  <!-- ==================== WORKSPACE KHUSUS ANGGOTA ==================== -->
  <div class="page-head">
    <div>
      <h1 class="page-title">Halo, <?= aman($user['nama']) ?></h1>
      <p class="page-subtitle">Cari koleksi buku, ajukan peminjaman online, dan pantau status persetujuan petugas.</p>
    </div>
    <a href="pinjaman_saya.php" class="btn btn-coral">+ Ajukan Peminjaman Online</a>
  </div>

  <?php if ($notifikasi): ?>
    <div class="alert alert-<?= aman($notifikasi['type']) ?>" role="status"><?= aman($notifikasi['text']) ?></div>
  <?php endif; ?>

  <section class="stats-grid" aria-label="Ringkasan anggota">
    <div class="stat-card">
      <div class="stat-icon coral">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
      </div>
      <div>
        <div class="stat-label">Koleksi Judul</div>
        <div class="stat-value"><?= $totalJudul ?></div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon amber">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      </div>
      <div>
        <div class="stat-label">Menunggu Validasi</div>
        <div class="stat-value"><?= $menungguSaya ?></div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon teal">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="7" y1="8" x2="17" y2="8"/><line x1="7" y1="12" x2="17" y2="12"/></svg>
      </div>
      <div>
        <div class="stat-label">Sedang Saya Pinjam</div>
        <div class="stat-value"><?= $sisaBukuSaya ?> eks</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon slate">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
      </div>
      <div>
        <div class="stat-label">Estimasi Denda</div>
        <div class="stat-value" style="font-size:1.15rem;"><?= aman(format_rupiah($dendaSaya)) ?></div>
      </div>
    </div>
  </section>

  <section class="dashboard-grid">
    <div class="stack-col">
      <!-- Koleksi Terbaru -->
      <div class="soft-card">
        <div class="card-head">
          <h2 class="card-title">Koleksi Terbaru</h2>
          <a href="pinjaman_saya.php" class="card-link">Pinjam online</a>
        </div>
        <div class="book-tiles">
          <?php
          $coverColors = ['sage', 'gold', 'peach'];
          foreach ($bukuTerbaru as $idx => $bk):
              $coverClass = $coverColors[$idx % count($coverColors)];
              $stokBuku = (int) $bk['stok'];
              $stockBadgeClass = $stokBuku > 3 ? 'stock-high' : 'stock-low';
          ?>
            <div class="book-tile">
              <div class="book-cover <?= $coverClass ?>">
                <div class="book-cover-top">
                  <span class="book-code-pill"><?= aman($bk['kode']) ?></span>
                  <span class="stock-badge <?= $stockBadgeClass ?>">Stok <?= $stokBuku ?></span>
                </div>
                <svg class="book-cover-watermark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                  <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                </svg>
              </div>
              <div class="book-tile-body">
                <div class="book-tile-title"><?= aman($bk['judul']) ?></div>
                <div class="book-tile-meta"><?= aman($bk['penulis']) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
          <?php if (!$bukuTerbaru): ?>
            <p class="page-subtitle">Belum ada buku di katalog saat ini.</p>
          <?php endif; ?>
        </div>
      </div>

      <!-- Katalog Buku -->
      <div class="soft-card" id="katalog">
        <div class="card-head">
          <div>
            <h2 class="card-title">Katalog Buku Tersedia</h2>
            <?php if ($q !== ''): ?>
              <p class="page-subtitle">Hasil pencarian untuk "<?= aman($q) ?>" · <a href="index.php" class="card-link">Reset pencarian</a></p>
            <?php endif; ?>
          </div>
          <span class="badge badge-neutral"><?= count($daftarBuku) ?> judul</span>
        </div>
        <div class="table-wrap">
          <table class="soft-table catalog-table">
            <thead>
              <tr>
                <th class="col-kode">Kode</th>
                <th class="col-judul">Judul</th>
                <th>Penulis</th>
                <th>Penerbit</th>
                <th class="col-stok">Stok</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($daftarBuku as $buku):
                  $stok = (int) $buku['stok'];
                  $stokBadge = $stok === 0 ? 'badge-danger' : ($stok > 3 ? 'badge-success' : 'badge-warning');
              ?>
                <tr>
                  <td class="col-kode"><span class="catalog-code-badge"><?= aman($buku['kode']) ?></span></td>
                  <td class="col-judul"><strong><?= aman($buku['judul']) ?></strong></td>
                  <td><?= aman($buku['penulis']) ?></td>
                  <td><?= aman($buku['penerbit']) ?></td>
                  <td class="col-stok">
                    <span class="badge <?= $stokBadge ?>"><?= $stok > 0 ? $stok . ' eks' : 'Habis' ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$daftarBuku): ?>
                <tr>
                  <td colspan="5" class="empty-state-cell">
                    <div class="empty-state">
                      <div class="empty-state-title">Buku tidak ditemukan.</div>
                      <div class="empty-state-desc">Coba kata kunci lain atau lihat kembali nanti.</div>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="stack-col">
      <div class="soft-card">
        <div class="card-head">
          <h2 class="card-title">Status Pinjaman Saya</h2>
          <a href="pinjaman_saya.php" class="card-link">Kelola / Ajukan</a>
        </div>
        <div class="activity-list">
          <?php foreach ($pinjamanSaya as $ps):
              $infoSaya = status_peminjaman_info($ps);
          ?>
            <div class="activity-item">
              <div>
                <div class="activity-title"><?= aman($ps['kode_peminjaman']) ?></div>
                <div class="activity-sub"><?= aman($ps['daftar_buku']) ?></div>
                <div class="activity-sub" style="margin-top:3px;">
                  <span class="badge <?= aman($infoSaya['badge']) ?>"><?= aman($infoSaya['label']) ?></span>
                </div>
              </div>
              <a href="pinjaman_saya.php" class="btn btn-soft btn-sm">Detail</a>
            </div>
          <?php endforeach; ?>
          <?php if (!$pinjamanSaya): ?>
            <p class="page-subtitle">Belum ada pengajuan atau pinjaman aktif. Klik tombol "+ Ajukan Peminjaman Online" di atas.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
