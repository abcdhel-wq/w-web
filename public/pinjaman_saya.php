<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['anggota']);
$anggotaId = (int) ($user['anggota_id'] ?? 0);

$bukuList = $pdo->query('SELECT id, kode, judul, penulis, stok FROM buku WHERE stok > 0 ORDER BY judul ASC')->fetchAll();

$filter = $_GET['filter'] ?? 'semua';
if (!in_array($filter, ['semua', 'menunggu', 'dipinjam', 'dikembalikan'], true)) {
    $filter = 'semua';
}

$daftarPinjaman = [];
$detailMap = [];
if ($anggotaId > 0) {
    $where = ['p.anggota_id = :aid'];
    $params = ['aid' => $anggotaId];
    if ($filter === 'menunggu') {
        $where[] = "p.status IN ('menunggu_persetujuan', 'menunggu_pengembalian')";
    } elseif ($filter === 'dipinjam') {
        $where[] = "p.status = 'dipinjam'";
    } elseif ($filter === 'dikembalikan') {
        $where[] = "p.status IN ('dikembalikan', 'ditolak')";
    }

    $sql = "
        SELECT p.id, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.tanggal_kembali,
               p.status, p.denda, p.denda_telat, p.denda_kondisi, p.status_denda, p.denda_dibayar, p.metode_bayar_denda, p.catatan,
               COALESCE(SUM(pd.jumlah), 0) AS total_eksemplar,
               COALESCE(SUM(pd.jumlah_kembali), 0) AS total_kembali,
               GROUP_CONCAT(
                   CONCAT(b.kode, ' - ', b.judul, ' (', pd.jumlah, ' eks', IF(pd.jumlah_kembali > 0 AND pd.jumlah_kembali < pd.jumlah, CONCAT(', kembali ', pd.jumlah_kembali), ''), ')')
                   SEPARATOR ', '
               ) AS daftar_buku
        FROM peminjaman p
        JOIN peminjaman_detail pd ON pd.peminjaman_id = p.id
        JOIN buku b ON b.id = pd.buku_id
        WHERE " . implode(' AND ', $where) . "
        GROUP BY p.id, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.tanggal_kembali, p.status, p.denda, p.denda_telat, p.denda_kondisi, p.status_denda, p.denda_dibayar, p.metode_bayar_denda, p.catatan
        ORDER BY p.id DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $daftarPinjaman = $stmt->fetchAll();

    // Ambil detail item untuk transaksi yang sedang dipinjam agar bisa ajukan pengembalian parsial
    $activeIds = array_map(fn ($r) => (int) $r['id'], array_filter($daftarPinjaman, fn ($r) => $r['status'] === 'dipinjam'));
    if ($activeIds) {
        $in = implode(',', array_fill(0, count($activeIds), '?'));
        $stDet = $pdo->prepare("
            SELECT pd.id, pd.peminjaman_id, pd.jumlah, pd.jumlah_kembali, b.kode, b.judul
            FROM peminjaman_detail pd
            JOIN buku b ON b.id = pd.buku_id
            WHERE pd.peminjaman_id IN ($in)
            ORDER BY pd.id ASC
        ");
        $stDet->execute(array_values($activeIds));
        foreach ($stDet->fetchAll() as $d) {
            $detailMap[(int) $d['peminjaman_id']][] = $d;
        }
    }
}

$statusMap = [
    'diajukan' => ['type' => 'success', 'text' => 'Pengajuan peminjaman berhasil dikirim! Menunggu persetujuan petugas.'],
    'ajukan_kembali' => ['type' => 'success', 'text' => 'Pengajuan pengembalian dikirim! Silakan serahkan buku ke petugas untuk validasi.'],
];
$galatMap = [
    'akun' => ['type' => 'danger', 'text' => 'Data akun anggota tidak valid. Hubungi petugas.'],
    'buku' => ['type' => 'danger', 'text' => 'Pilih minimal satu buku dengan jumlah valid.'],
    'terlambat' => ['type' => 'danger', 'text' => 'Anda masih memiliki pinjaman terlambat. Kembalikan terlebih dahulu sebelum meminjam lagi.'],
    'denda_belum_lunas' => ['type' => 'danger', 'text' => 'Anda masih memiliki tunggakan denda yang belum lunas. Silakan lunasi di meja petugas terlebih dahulu.'],
    'batas' => ['type' => 'danger', 'text' => 'Total buku aktif & pengajuan melebihi batas maksimal 5 buku.'],
    'stok' => ['type' => 'danger', 'text' => 'Stok buku yang dipilih tidak mencukupi.'],
    'jumlah_kembali' => ['type' => 'danger', 'text' => 'Jumlah buku yang diajukan kembali tidak valid.'],
    'gagal' => ['type' => 'danger', 'text' => 'Terjadi kesalahan saat memproses permintaan.'],
];
$notif = $statusMap[$_GET['status'] ?? ''] ?? $galatMap[$_GET['galat'] ?? ''] ?? null;

$pageTitle = 'Pinjaman Saya';
$activeNav = 'pinjaman_saya';
$searchAction = 'index.php';
$searchPlaceholder = 'Cari judul atau penulis buku...';
require __DIR__ . '/includes/layout_start.php';
?>

<div class="page-head">
  <div>
    <h1 class="page-title">Peminjaman Online & Riwayat Saya</h1>
    <p class="page-subtitle">Ajukan peminjaman buku secara online (perlu persetujuan petugas) dan ajukan pengembalian buku.</p>
  </div>
  <a href="index.php" class="btn btn-soft">Kembali ke Katalog</a>
</div>

<?php if ($notif): ?>
  <div class="alert alert-<?= aman($notif['type']) ?>" role="status"><?= aman($notif['text']) ?></div>
<?php endif; ?>

<!-- Form Pengajuan Peminjaman Online -->
<section class="soft-card">
  <div class="card-head">
    <h2 class="card-title">Ajukan Peminjaman Buku Online</h2>
    <span class="badge badge-neutral">Maks. 5 buku aktif · Perlu persetujuan petugas</span>
  </div>

  <?php if (!$bukuList): ?>
    <p class="page-subtitle">Belum ada buku tersedia untuk dipinjam saat ini.</p>
  <?php else: ?>
    <form method="post" action="ajukan_peminjaman.php" style="display:flex;flex-direction:column;gap:14px;">
      <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">

      <div>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;gap:10px;flex-wrap:wrap;">
          <label class="form-label" style="margin:0;">Pilih Buku</label>
          <button type="button" class="btn btn-soft btn-sm" onclick="tambahBarisOnline()">+ Tambah Buku Lain</button>
        </div>
        <div id="baris-online" style="display:flex;flex-direction:column;gap:10px;">
          <div class="form-grid" style="grid-template-columns:1fr 120px auto;align-items:end;">
            <div class="form-group">
              <select class="soft-select" name="buku_id[]" required>
                <option value="">-- Pilih Buku --</option>
                <?php foreach ($bukuList as $bk): ?>
                  <option value="<?= (int) $bk['id'] ?>"><?= aman($bk['kode']) ?> - <?= aman($bk['judul']) ?> (Stok: <?= (int) $bk['stok'] ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <input class="soft-input" type="number" name="jumlah[]" min="1" max="5" value="1" required>
            </div>
            <div>
              <button type="button" class="btn btn-danger btn-sm" onclick="hapusBarisOnline(this)">Hapus</button>
            </div>
          </div>
        </div>
      </div>

      <div class="form-grid cols-3" style="align-items:end;">
        <div class="form-group">
          <label class="form-label" for="lama_hari">Lama Peminjaman</label>
          <select class="soft-select" id="lama_hari" name="lama_hari">
            <option value="3">3 Hari</option>
            <option value="7" selected>7 Hari (Reguler)</option>
            <option value="14">14 Hari</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="catatan">Catatan (Opsional)</label>
          <input class="soft-input" id="catatan" name="catatan" maxlength="255" placeholder="Misal: Diambil siang ini">
        </div>
        <div class="form-group">
          <button type="submit" class="btn btn-coral" style="width:100%;">Kirim Pengajuan Peminjaman</button>
        </div>
      </div>
    </form>
  <?php endif; ?>
</section>

<!-- Daftar Peminjaman Saya -->
<section class="soft-card">
  <div class="card-head" style="flex-wrap:wrap;">
    <h2 class="card-title">Daftar Pengajuan & Pinjaman Saya</h2>
    <div class="soft-tabs">
      <a href="pinjaman_saya.php?filter=semua" class="soft-tab <?= $filter === 'semua' ? 'active' : '' ?>">Semua</a>
      <a href="pinjaman_saya.php?filter=menunggu" class="soft-tab <?= $filter === 'menunggu' ? 'active' : '' ?>">Menunggu Validasi</a>
      <a href="pinjaman_saya.php?filter=dipinjam" class="soft-tab <?= $filter === 'dipinjam' ? 'active' : '' ?>">Dipinjam</a>
      <a href="pinjaman_saya.php?filter=dikembalikan" class="soft-tab <?= $filter === 'dikembalikan' ? 'active' : '' ?>">Selesai / Ditolak</a>
    </div>
  </div>

  <div class="table-wrap">
    <table class="soft-table">
      <thead>
        <tr>
          <th>Kode</th>
          <th>Buku</th>
          <th>Tgl Pinjam / Tempo</th>
          <th>Status & Denda</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($daftarPinjaman as $pjm):
            $info = status_peminjaman_info($pjm);
            $dendaInfo = status_denda_info($pjm);
            $pid = (int) $pjm['id'];
            $detItems = $detailMap[$pid] ?? [];
        ?>
          <tr>
            <td><span class="catalog-code-badge"><?= aman($pjm['kode_peminjaman']) ?></span></td>
            <td>
              <div><?= aman($pjm['daftar_buku']) ?></div>
              <?php if ($pjm['catatan'] !== ''): ?>
                <div class="activity-sub">Catatan: <?= aman($pjm['catatan']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <div><?= aman(format_tanggal_id($pjm['tanggal_pinjam'])) ?></div>
              <div class="activity-sub">Tempo: <?= aman(format_tanggal_id($pjm['tanggal_jatuh_tempo'])) ?></div>
            </td>
            <td>
              <span class="badge <?= aman($info['badge']) ?>"><?= aman($info['label']) ?></span>
              <?php if ($info['estimasi_denda'] > 0): ?>
                <div class="activity-sub" style="margin-top:4px;color:<?= $dendaInfo['total_denda'] > 0 && $dendaInfo['lunas'] ? 'var(--success)' : 'var(--danger)' ?>;font-weight:700;">
                  Denda: <?= aman(format_rupiah($info['estimasi_denda'])) ?>
                  <?php if ($dendaInfo['total_denda'] > 0): ?>
                    · <?= aman($dendaInfo['label']) ?>
                  <?php endif; ?>
                </div>
                <?php if (!$dendaInfo['lunas']): ?>
                  <div class="activity-sub" style="color:var(--danger);">Lunasi di meja petugas agar bisa meminjam lagi.</div>
                <?php endif; ?>
              <?php endif; ?>
            </td>
            <td>
              <div class="btn-group">
                <?php if (in_array($pjm['status'], ['dipinjam', 'menunggu_pengembalian', 'dikembalikan'], true)): ?>
                  <a href="cetak_peminjaman.php?id=<?= $pid ?>" class="btn btn-soft btn-sm">Tanda</a>
                <?php endif; ?>
                <?php if ($pjm['status'] === 'dipinjam'): ?>
                  <button type="button" class="btn btn-coral btn-sm" onclick="toggleReturnBox(<?= $pid ?>)">Ajukan Kembali</button>
                <?php endif; ?>
              </div>
              <?php if ($pjm['status'] === 'dipinjam' && $detItems): ?>
                <form id="ret-box-<?= $pid ?>" method="post" action="ajukan_pengembalian.php" style="display:none;margin-top:10px;padding:12px;border-radius:12px;background:#F6F6F5;border:1px solid var(--border-soft);">
                  <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
                  <input type="hidden" name="id" value="<?= $pid ?>">
                  <div style="font-size:0.78rem;font-weight:700;margin-bottom:8px;">Pilih jumlah buku yang akan dikembalikan ke petugas:</div>
                  <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:10px;">
                    <?php foreach ($detItems as $di):
                        $sisa = max(0, (int) $di['jumlah'] - (int) $di['jumlah_kembali']);
                        if ($sisa <= 0) continue;
                    ?>
                      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:0.8rem;">
                        <span><?= aman($di['kode']) ?> - <?= aman($di['judul']) ?> (Sisa <?= $sisa ?>)</span>
                        <input class="soft-input" type="number" name="item_kembali[<?= (int) $di['id'] ?>]" min="0" max="<?= $sisa ?>" value="<?= $sisa ?>" style="width:76px;min-height:34px;padding:4px 8px;">
                      </div>
                    <?php endforeach; ?>
                  </div>
                  <button type="submit" class="btn btn-teal btn-sm">Kirim Pengajuan Pengembalian</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$daftarPinjaman): ?>
          <tr>
            <td colspan="5" class="empty-state-cell">
              <div class="empty-state">
                <div class="empty-state-title">Belum ada pengajuan atau riwayat peminjaman.</div>
                <div class="empty-state-desc">Gunakan formulir di atas untuk mengajukan peminjaman buku secara online.</div>
              </div>
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
  function tambahBarisOnline() {
    var c = document.getElementById('baris-online');
    if (!c || !c.firstElementChild) return;
    var clone = c.firstElementChild.cloneNode(true);
    var s = clone.querySelector('select');
    var q = clone.querySelector('input[type="number"]');
    if (s) s.selectedIndex = 0;
    if (q) q.value = 1;
    c.appendChild(clone);
  }
  function hapusBarisOnline(btn) {
    var c = document.getElementById('baris-online');
    if (!c || c.children.length <= 1) return;
    btn.closest('.form-grid').remove();
  }
  function toggleReturnBox(id) {
    var el = document.getElementById('ret-box-' + id);
    if (el) el.style.display = el.style.display === 'none' ? 'block' : 'none';
  }
</script>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
