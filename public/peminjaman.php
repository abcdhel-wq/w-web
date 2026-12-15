<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['petugas']);

$anggotaList = $pdo->query('SELECT id, nama, email FROM anggota ORDER BY nama ASC')->fetchAll();
$bukuList = $pdo->query('SELECT id, kode, judul, penulis, stok FROM buku WHERE stok > 0 ORDER BY judul ASC')->fetchAll();

$q = trim($_GET['q'] ?? '');
$filter = $_GET['filter'] ?? 'semua';
if (!in_array($filter, ['semua', 'menunggu', 'dipinjam', 'terlambat', 'denda', 'dikembalikan'], true)) {
    $filter = 'semua';
}

$where = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(p.kode_peminjaman LIKE :q1 OR a.nama LIKE :q2 OR b.judul LIKE :q3)';
    $params['q1'] = $like;
    $params['q2'] = $like;
    $params['q3'] = $like;
}
if ($filter === 'menunggu') {
    $where[] = "p.status IN ('menunggu_persetujuan', 'menunggu_pengembalian')";
} elseif ($filter === 'dipinjam') {
    $where[] = "p.status IN ('dipinjam', 'menunggu_pengembalian')";
} elseif ($filter === 'terlambat') {
    $where[] = "p.status IN ('dipinjam', 'menunggu_pengembalian') AND p.tanggal_jatuh_tempo < CURDATE()";
} elseif ($filter === 'denda') {
    $where[] = "p.status_denda = 'belum_lunas' AND p.denda > p.denda_dibayar";
} elseif ($filter === 'dikembalikan') {
    $where[] = "p.status IN ('dikembalikan', 'ditolak')";
}

$sql = "
    SELECT p.id, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.tanggal_kembali,
           p.status, p.denda, p.denda_telat, p.denda_kondisi, p.status_denda, p.denda_dibayar, p.metode_bayar_denda, p.catatan,
           a.nama AS nama_anggota, a.email AS email_anggota,
           COALESCE(SUM(pd.jumlah), 0) AS total_eksemplar,
           COALESCE(SUM(pd.jumlah_kembali), 0) AS total_kembali,
           GROUP_CONCAT(
               CONCAT(b.kode, ' - ', b.judul, ' (', pd.jumlah, ' eks', IF(pd.jumlah_kembali > 0 AND pd.jumlah_kembali < pd.jumlah, CONCAT(', kembali ', pd.jumlah_kembali), IF(pd.jumlah_kembali >= pd.jumlah, ', selesai', '')), ')')
               SEPARATOR ', '
           ) AS daftar_buku
    FROM peminjaman p
    JOIN anggota a ON a.id = p.anggota_id
    JOIN peminjaman_detail pd ON pd.peminjaman_id = p.id
    JOIN buku b ON b.id = pd.buku_id
";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' GROUP BY p.id, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.tanggal_kembali, p.status, p.denda, p.denda_telat, p.denda_kondisi, p.status_denda, p.denda_dibayar, p.metode_bayar_denda, p.catatan, a.nama, a.email ORDER BY p.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftarPeminjaman = $stmt->fetchAll();

$dendaNotif = (int) ($_GET['denda'] ?? 0);
$kembaliNotif = (int) ($_GET['kembali'] ?? 0);
$sisaNotif = (int) ($_GET['sisa'] ?? 0);

$statusMap = [
    'sukses' => ['type' => 'success', 'text' => 'Transaksi peminjaman berhasil disimpan.'],
    'disetujui' => ['type' => 'success', 'text' => 'Pengajuan peminjaman online disetujui dan stok buku diperbarui.'],
    'ditolak' => ['type' => 'danger', 'text' => 'Pengajuan peminjaman online telah ditolak.'],
    'tolak_kembali' => ['type' => 'danger', 'text' => 'Pengajuan pengembalian ditolak; status dikembalikan ke Dipinjam.'],
    'kembali' => [
        'type' => 'success',
        'text' => 'Seluruh buku pada transaksi telah divalidasi kembali dan stok diperbarui.' . ($dendaNotif > 0 ? ' Total denda: ' . format_rupiah($dendaNotif) . (($_GET['lunas'] ?? '') === '1' ? ' (Lunas).' : ' (Belum Lunas — silakan validasi pembayaran).') : ''),
    ],
    'denda_lunas' => [
        'type' => 'success',
        'text' => 'Pembayaran denda berhasil divalidasi LUNAS.' . ($dendaNotif > 0 ? ' Nominal: ' . format_rupiah($dendaNotif) . '.' : ''),
    ],
    'sebagian' => [
        'type' => 'success',
        'text' => 'Pengembalian sebagian dicatat (' . $kembaliNotif . ' buku diproses, sisa ' . $sisaNotif . ' buku masih dipinjam).' . ($dendaNotif > 0 ? ' Denda tercatat: ' . format_rupiah($dendaNotif) . '.' : ''),
    ],
];
$galatMap = [
    'anggota' => ['type' => 'danger', 'text' => 'Pilih anggota peminjam yang valid.'],
    'terlambat' => ['type' => 'danger', 'text' => 'Anggota masih memiliki pinjaman terlambat yang belum dikembalikan.'],
    'denda_belum_lunas' => ['type' => 'danger', 'text' => 'Anggota masih memiliki tunggakan denda belum lunas. Validasi pelunasan denda terlebih dahulu.'],
    'batas' => ['type' => 'danger', 'text' => 'Melebihi batas maksimal 5 buku aktif yang sedang dipinjam per anggota.'],
    'tanggal' => ['type' => 'danger', 'text' => 'Tanggal jatuh tempo tidak boleh lebih awal dari tanggal pinjam.'],
    'buku' => ['type' => 'danger', 'text' => 'Pilih minimal satu buku dengan jumlah valid.'],
    'stok' => ['type' => 'danger', 'text' => 'Stok buku tidak mencukupi untuk peminjaman ini.'],
    'gagal' => ['type' => 'danger', 'text' => 'Terjadi kesalahan saat memproses peminjaman.'],
];
$notif = $statusMap[$_GET['status'] ?? ''] ?? $galatMap[$_GET['galat'] ?? ''] ?? null;

$today = date('Y-m-d');
$defaultTempo = date('Y-m-d', strtotime('+7 days'));

$pageTitle = 'Peminjaman Buku';
$activeNav = 'peminjaman';
$searchAction = 'peminjaman.php';
$searchPlaceholder = 'Cari kode pinjam, peminjam, atau judul buku...';
$searchValue = $q;
require __DIR__ . '/includes/layout_start.php';
?>

<div class="page-head">
  <div>
    <h1 class="page-title">Peminjaman & Pengembalian</h1>
    <p class="page-subtitle">Catat transaksi peminjaman, cetak tanda bukti, dan proses pengembalian buku.</p>
  </div>
  <a href="tambah_anggota.php" class="btn btn-soft">+ Daftarkan Anggota</a>
</div>

<?php if ($notif): ?>
  <div class="alert alert-<?= aman($notif['type']) ?>" role="status"><?= aman($notif['text']) ?></div>
<?php endif; ?>

<section class="soft-card">
  <div class="card-head">
    <h2 class="card-title">Buat Transaksi Peminjaman Baru</h2>
    <span class="badge badge-neutral">Telat Rp 2.000/hr · Rusak Rp 25.000 · Hilang Rp 75.000</span>
  </div>

  <?php if (!$anggotaList || !$bukuList): ?>
    <div class="alert alert-danger">
      Pastikan tersedia minimal 1 anggota terdaftar dan 1 buku dengan stok lebih dari 0 untuk membuat transaksi peminjaman.
    </div>
  <?php else: ?>
    <form method="post" action="simpan_peminjaman.php" style="display:flex;flex-direction:column;gap:16px;">
      <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">

      <div class="form-grid cols-3">
        <div class="form-group">
          <label class="form-label" for="anggota_id">Anggota Peminjam</label>
          <select class="soft-select" id="anggota_id" name="anggota_id" required>
            <option value="">-- Pilih Anggota --</option>
            <?php foreach ($anggotaList as $ag): ?>
              <option value="<?= (int) $ag['id'] ?>"><?= aman($ag['nama']) ?> (<?= aman($ag['email']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="tanggal_pinjam">Tanggal Pinjam</label>
          <input class="soft-input" id="tanggal_pinjam" type="date" name="tanggal_pinjam" value="<?= aman($today) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="tanggal_jatuh_tempo">Tanggal Jatuh Tempo</label>
          <input class="soft-input" id="tanggal_jatuh_tempo" type="date" name="tanggal_jatuh_tempo" value="<?= aman($defaultTempo) ?>" required>
        </div>
      </div>

      <div>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;gap:10px;flex-wrap:wrap;">
          <label class="form-label" style="margin:0;">Daftar Buku yang Dipinjam</label>
          <button type="button" class="btn btn-soft btn-sm" onclick="tambahBarisBuku()">+ Tambah Buku Lain</button>
        </div>
        <div id="daftar-baris-buku" style="display:flex;flex-direction:column;gap:10px;">
          <div class="form-grid" style="grid-template-columns:1fr 130px auto;align-items:end;">
            <div class="form-group">
              <select class="soft-select" name="buku_id[]" required>
                <option value="">-- Pilih Buku --</option>
                <?php foreach ($bukuList as $bk): ?>
                  <option value="<?= (int) $bk['id'] ?>">
                    <?= aman($bk['kode']) ?> - <?= aman($bk['judul']) ?> (Stok: <?= (int) $bk['stok'] ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <input class="soft-input" type="number" name="jumlah[]" min="1" value="1" required title="Jumlah eksemplar">
            </div>
            <div>
              <button type="button" class="btn btn-danger btn-sm" onclick="hapusBarisBuku(this)">Hapus</button>
            </div>
          </div>
        </div>
      </div>

      <div class="form-grid" style="grid-template-columns:1fr auto;align-items:end;">
        <div class="form-group">
          <label class="form-label" for="catatan">Catatan (Opsional)</label>
          <input class="soft-input" id="catatan" name="catatan" maxlength="255" placeholder="Misal: Keperluan tugas akhir / referensi kuliah">
        </div>
        <button type="submit" class="btn btn-coral">Simpan & Cetak Tanda Peminjaman</button>
      </div>
    </form>
  <?php endif; ?>
</section>

<section class="soft-card">
  <div class="card-head" style="flex-wrap:wrap;">
    <div>
      <h2 class="card-title">Riwayat & Status Peminjaman</h2>
      <?php if ($q !== ''): ?>
        <p class="page-subtitle">Filter kata kunci: "<?= aman($q) ?>" · <a href="peminjaman.php" class="card-link">Reset</a></p>
      <?php endif; ?>
    </div>
    <div class="soft-tabs">
      <a href="peminjaman.php?filter=semua<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="soft-tab <?= $filter === 'semua' ? 'active' : '' ?>">Semua</a>
      <a href="peminjaman.php?filter=menunggu<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="soft-tab <?= $filter === 'menunggu' ? 'active' : '' ?>">Menunggu Validasi</a>
      <a href="peminjaman.php?filter=dipinjam<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="soft-tab <?= $filter === 'dipinjam' ? 'active' : '' ?>">Dipinjam</a>
      <a href="peminjaman.php?filter=terlambat<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="soft-tab <?= $filter === 'terlambat' ? 'active' : '' ?>">Terlambat</a>
      <a href="peminjaman.php?filter=denda<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="soft-tab <?= $filter === 'denda' ? 'active' : '' ?>">Denda Belum Lunas</a>
      <a href="peminjaman.php?filter=dikembalikan<?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="soft-tab <?= $filter === 'dikembalikan' ? 'active' : '' ?>">Selesai</a>
    </div>
  </div>

  <div class="table-wrap">
    <table class="soft-table">
      <thead>
        <tr>
          <th>Kode</th>
          <th>Peminjam</th>
          <th>Buku Dipinjam</th>
          <th>Tgl Pinjam</th>
          <th>Jatuh Tempo</th>
          <th>Status & Denda</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($daftarPeminjaman as $pjm):
            $info = status_peminjaman_info($pjm);
            $dendaInfo = status_denda_info($pjm);
        ?>
          <tr>
            <td><strong><?= aman($pjm['kode_peminjaman']) ?></strong></td>
            <td>
              <div style="font-weight:700;"><?= aman($pjm['nama_anggota']) ?></div>
              <div class="activity-sub"><?= aman($pjm['email_anggota']) ?></div>
            </td>
            <td>
              <div><?= aman($pjm['daftar_buku']) ?></div>
              <div class="activity-sub">Total <?= (int) $pjm['total_eksemplar'] ?> eksemplar</div>
            </td>
            <td><?= aman(format_tanggal_id($pjm['tanggal_pinjam'])) ?></td>
            <td><?= aman(format_tanggal_id($pjm['tanggal_jatuh_tempo'])) ?></td>
            <td>
              <span class="badge <?= aman($info['badge']) ?>"><?= aman($info['label']) ?></span>
              <?php if ($info['estimasi_denda'] > 0): ?>
                <div class="activity-sub" style="margin-top:4px;color:<?= $dendaInfo['total_denda'] > 0 && $dendaInfo['lunas'] ? 'var(--success)' : 'var(--danger)' ?>;font-weight:700;">
                  Denda: <?= aman(format_rupiah($info['estimasi_denda'])) ?>
                  <?php if ($dendaInfo['total_denda'] > 0): ?>
                    · <?= aman($dendaInfo['label']) ?>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </td>
            <td>
              <div class="btn-group">
                <?php if ($pjm['status'] === 'menunggu_persetujuan'): ?>
                  <form method="post" action="validasi_peminjaman.php" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
                    <input type="hidden" name="id" value="<?= (int) $pjm['id'] ?>">
                    <input type="hidden" name="keputusan" value="setujui">
                    <button type="submit" class="btn btn-coral btn-sm">Setujui</button>
                  </form>
                  <form method="post" action="validasi_peminjaman.php" style="margin:0;" onsubmit="return confirm('Tolak pengajuan peminjaman <?= aman($pjm['kode_peminjaman']) ?>?')">
                    <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
                    <input type="hidden" name="id" value="<?= (int) $pjm['id'] ?>">
                    <input type="hidden" name="keputusan" value="tolak">
                    <button type="submit" class="btn btn-danger btn-sm">Tolak</button>
                  </form>
                <?php elseif ($pjm['status'] === 'menunggu_pengembalian'): ?>
                  <a href="pengembalian.php?id=<?= (int) $pjm['id'] ?>" class="btn btn-coral btn-sm">Validasi Kembali</a>
                  <a href="cetak_peminjaman.php?id=<?= (int) $pjm['id'] ?>" class="btn btn-soft btn-sm">Tanda</a>
                <?php else: ?>
                  <a href="cetak_peminjaman.php?id=<?= (int) $pjm['id'] ?>" class="btn btn-soft btn-sm">Cetak Tanda</a>
                  <a href="cetak_peminjaman.php?id=<?= (int) $pjm['id'] ?>&format=pdf" class="btn btn-soft btn-sm" target="_blank">PDF</a>
                  <?php if ($pjm['status'] === 'dipinjam'): ?>
                    <a href="pengembalian.php?id=<?= (int) $pjm['id'] ?>" class="btn btn-teal btn-sm">Kembalikan</a>
                  <?php elseif (!$dendaInfo['lunas']): ?>
                    <a href="pengembalian.php?id=<?= (int) $pjm['id'] ?>" class="btn btn-coral btn-sm">Bayar Denda</a>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$daftarPeminjaman): ?>
          <tr><td colspan="7" style="color:var(--text-secondary);">Belum ada data peminjaman untuk filter ini.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
  function tambahBarisBuku() {
    var container = document.getElementById('daftar-baris-buku');
    if (!container || !container.firstElementChild) return;
    var clone = container.firstElementChild.cloneNode(true);
    var sel = clone.querySelector('select');
    var qty = clone.querySelector('input[type="number"]');
    if (sel) sel.selectedIndex = 0;
    if (qty) qty.value = 1;
    container.appendChild(clone);
  }

  function hapusBarisBuku(btn) {
    var container = document.getElementById('daftar-baris-buku');
    if (!container) return;
    if (container.children.length <= 1) {
      alert('Minimal harus ada 1 buku yang dipinjam.');
      return;
    }
    btn.closest('.form-grid').remove();
  }
</script>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
