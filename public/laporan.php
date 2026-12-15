<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';
require __DIR__ . '/../config/laporan_query.php';

$user = require_role(['admin']);
$isAdmin = true;
$data = ambil_data_laporan($pdo, $_GET);

$jenis = $data['jenis'];
$tanggal = $data['tanggal'];
$bulan = $data['bulan'];
$tahun = $data['tahun'];
$statusFilter = $data['statusFilter'];
$summary = $data['summary'];
$rows = $data['rows'];
$rekap = $data['rekap'];

$pdfQuery = http_build_query([
    'jenis' => $jenis,
    'tanggal' => $tanggal,
    'bulan' => $bulan,
    'tahun' => $tahun,
    'status' => $statusFilter,
]);

$pageTitle = $data['judulLaporan'];
$activeNav = 'laporan';
$searchAction = 'peminjaman.php';
$searchPlaceholder = 'Cari transaksi peminjaman...';
require __DIR__ . '/includes/layout_start.php';
?>

<div class="page-head no-print">
  <div>
    <h1 class="page-title"><?= aman($data['judulLaporan']) ?></h1>
    <p class="page-subtitle">Periode: <strong><?= aman($data['periodeLabel']) ?></strong></p>
  </div>
  <div class="btn-group">
    <a href="cetak_laporan_pdf.php?<?= aman($pdfQuery) ?>" class="btn btn-coral" target="_blank">Preview PDF</a>
    <a href="cetak_laporan_pdf.php?<?= aman($pdfQuery) ?>&download=1" class="btn btn-teal">Download PDF</a>
    <button type="button" class="btn btn-soft" onclick="window.print()">Cetak / Print</button>
  </div>
</div>

<!-- Filter Laporan -->
<section class="soft-card no-print">
  <div class="card-head" style="flex-wrap:wrap;">
    <div class="soft-tabs">
      <a href="laporan.php?jenis=harian&tanggal=<?= aman($tanggal) ?>&status=<?= aman($statusFilter) ?>" class="soft-tab <?= $jenis === 'harian' ? 'active' : '' ?>">Laporan Harian</a>
      <?php if ($isAdmin): ?>
        <a href="laporan.php?jenis=bulanan&bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&status=<?= aman($statusFilter) ?>" class="soft-tab <?= $jenis === 'bulanan' ? 'active' : '' ?>">Laporan Bulanan</a>
        <a href="laporan.php?jenis=tahunan&tahun=<?= $tahun ?>&status=<?= aman($statusFilter) ?>" class="soft-tab <?= $jenis === 'tahunan' ? 'active' : '' ?>">Laporan Tahunan</a>
      <?php endif; ?>
    </div>
    <?php if (!$isAdmin): ?>
      <span class="badge badge-neutral">Laporan bulanan & tahunan khusus Administrator</span>
    <?php endif; ?>
  </div>

  <form method="get" action="laporan.php" class="form-grid cols-3" style="align-items:end;">
    <input type="hidden" name="jenis" value="<?= aman($jenis) ?>">

    <?php if ($jenis === 'harian'): ?>
      <div class="form-group">
        <label class="form-label" for="tanggal">Pilih Tanggal</label>
        <input class="soft-input" id="tanggal" type="date" name="tanggal" value="<?= aman($tanggal) ?>" required>
      </div>
    <?php elseif ($jenis === 'bulanan'): ?>
      <div class="form-group">
        <label class="form-label" for="bulan">Pilih Bulan</label>
        <select class="soft-select" id="bulan" name="bulan">
          <?php for ($m = 1; $m <= 12; $m++): ?>
            <option value="<?= $m ?>" <?= $bulan === $m ? 'selected' : '' ?>><?= aman(nama_bulan_id($m)) ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="tahun_b">Tahun</label>
        <input class="soft-input" id="tahun_b" type="number" name="tahun" min="2000" max="2100" value="<?= $tahun ?>" required>
      </div>
    <?php else: ?>
      <div class="form-group">
        <label class="form-label" for="tahun_t">Pilih Tahun</label>
        <input class="soft-input" id="tahun_t" type="number" name="tahun" min="2000" max="2100" value="<?= $tahun ?>" required>
      </div>
    <?php endif; ?>

    <div class="form-group">
      <label class="form-label" for="status">Filter Status</label>
      <select class="soft-select" id="status" name="status">
        <option value="semua" <?= $statusFilter === 'semua' ? 'selected' : '' ?>>Semua Status</option>
        <option value="dipinjam" <?= $statusFilter === 'dipinjam' ? 'selected' : '' ?>>Masih Dipinjam</option>
        <option value="dikembalikan" <?= $statusFilter === 'dikembalikan' ? 'selected' : '' ?>>Sudah Dikembalikan</option>
      </select>
    </div>

    <div class="form-group">
      <button type="submit" class="btn btn-coral">Tampilkan Laporan</button>
    </div>
  </form>
</section>

<!-- Header khusus Print -->
<div class="print-only" style="margin-bottom:14px;padding-bottom:10px;border-bottom:2px solid #cbd5e1;">
  <div style="font-size:0.78rem;font-weight:800;color:#F24E00;text-transform:uppercase;letter-spacing:0.06em;">BookHouse Perpustakaan</div>
  <h2 style="margin:2px 0 4px;font-size:1.3rem;"><?= aman($data['judulLaporan']) ?></h2>
  <div style="font-size:0.86rem;color:#475569;">Periode: <?= aman($data['periodeLabel']) ?> | Dicetak: <?= aman(date('d/m/Y H:i')) ?></div>
</div>

<!-- KPI Summary -->
<section class="stats-grid">
  <div class="stat-card">
    <div class="stat-icon coral">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
    </div>
    <div>
      <div class="stat-label">Total Transaksi</div>
      <div class="stat-value"><?= $summary['total_transaksi'] ?></div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon slate">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
    </div>
    <div>
      <div class="stat-label">Total Buku Dipinjam</div>
      <div class="stat-value"><?= $summary['total_eksemplar'] ?> eks</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon amber">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
    </div>
    <div>
      <div class="stat-label">Aktif / Dikembalikan</div>
      <div class="stat-value"><?= $summary['masih_dipinjam'] ?> / <?= $summary['dikembalikan'] ?></div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon teal">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
    </div>
    <div>
      <div class="stat-label">Total Denda</div>
      <div class="stat-value" style="font-size:1.12rem;"><?= aman(format_rupiah($summary['total_denda'])) ?></div>
      <div class="activity-sub">Lunas: <?= aman(format_rupiah($summary['denda_lunas'])) ?> · Tunggakan: <?= aman(format_rupiah($summary['denda_belum_lunas'])) ?></div>
    </div>
  </div>
</section>

<?php if ($jenis !== 'harian' && $rekap): ?>
<section class="soft-card">
  <div class="card-head">
    <h2 class="card-title">Rekapitulasi <?= $jenis === 'bulanan' ? 'Per Tanggal' : 'Per Bulan' ?> (<?= aman($data['periodeLabel']) ?>)</h2>
  </div>
  <div class="table-wrap">
    <table class="soft-table">
      <thead>
        <tr>
          <th>Periode</th>
          <th>Jumlah Transaksi</th>
          <th>Total Eksemplar</th>
          <th>Total Denda</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rekap as $rk): ?>
          <tr>
            <td><strong><?= aman($rk['periode']) ?></strong></td>
            <td><?= (int) $rk['transaksi'] ?> transaksi</td>
            <td><?= (int) $rk['eksemplar'] ?> buku</td>
            <td><?= aman(format_rupiah((int) $rk['denda'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<section class="soft-card">
  <div class="card-head">
    <div>
      <h2 class="card-title">Rincian Transaksi Peminjaman</h2>
      <p class="page-subtitle"><?= aman($data['judulLaporan']) ?> · <?= aman($data['periodeLabel']) ?></p>
    </div>
    <span class="badge badge-neutral"><?= count($rows) ?> data</span>
  </div>
  <div class="table-wrap">
    <table class="soft-table">
      <thead>
        <tr>
          <th>No</th>
          <th>Kode</th>
          <th>Peminjam</th>
          <th>Buku Dipinjam</th>
          <th>Tgl Pinjam</th>
          <th>Jatuh Tempo</th>
          <th>Tgl Kembali</th>
          <th>Status</th>
          <th>Denda</th>
          <th class="no-print">Tanda</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $idx => $r): ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td><strong><?= aman($r['kode_peminjaman']) ?></strong></td>
            <td><?= aman($r['nama_anggota']) ?></td>
            <td><?= aman($r['daftar_buku']) ?></td>
            <td><?= aman(format_tanggal_id($r['tanggal_pinjam'])) ?></td>
            <td><?= aman(format_tanggal_id($r['tanggal_jatuh_tempo'])) ?></td>
            <td><?= aman(format_tanggal_id($r['tanggal_kembali'])) ?></td>
            <td><span class="badge <?= aman($r['status_badge']) ?>"><?= aman($r['status_label']) ?></span></td>
            <td>
              <div><?= aman(format_rupiah((int) $r['estimasi_denda'])) ?></div>
              <?php if ((int) $r['denda'] > 0): ?>
                <div class="activity-sub" style="color:<?= $r['denda_lunas_flag'] ? 'var(--success)' : 'var(--danger)' ?>;font-weight:700;">
                  <?= aman($r['denda_status_label']) ?>
                </div>
              <?php endif; ?>
            </td>
            <td class="no-print">
              <a href="cetak_peminjaman.php?id=<?= (int) $r['id'] ?>" class="btn btn-soft btn-sm">Cetak</a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="10" style="color:var(--text-secondary);">Tidak ada transaksi peminjaman pada periode <?= aman($data['periodeLabel']) ?>.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
