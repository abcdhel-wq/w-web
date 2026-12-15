<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['admin', 'petugas', 'anggota']);

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    exit('ID peminjaman tidak valid.');
}

$stmt = $pdo->prepare("
    SELECT p.*, a.nama AS nama_anggota, a.email AS email_anggota, u.nama AS nama_petugas, ub.nama AS nama_petugas_bayar
    FROM peminjaman p
    JOIN anggota a ON a.id = p.anggota_id
    LEFT JOIN users u ON u.id = p.user_id
    LEFT JOIN users ub ON ub.id = p.petugas_bayar_id
    WHERE p.id = :id
");
$stmt->execute(['id' => $id]);
$pjm = $stmt->fetch();
if (!$pjm) {
    http_response_code(404);
    exit('Transaksi peminjaman tidak ditemukan.');
}

// Proteksi IDOR: anggota hanya boleh melihat tanda peminjaman miliknya sendiri
if (($user['role'] ?? '') === 'anggota' && (int) $pjm['anggota_id'] !== (int) ($user['anggota_id'] ?? 0)) {
    http_response_code(403);
    exit('Anda tidak memiliki izin untuk melihat tanda peminjaman ini.');
}

$detStmt = $pdo->prepare("
    SELECT pd.jumlah, pd.jumlah_kembali, pd.jumlah_rusak, pd.jumlah_hilang, b.kode, b.judul, b.penulis, b.penerbit
    FROM peminjaman_detail pd
    JOIN buku b ON b.id = pd.buku_id
    WHERE pd.peminjaman_id = :id
    ORDER BY pd.id ASC
");
$detStmt->execute(['id' => $id]);
$items = $detStmt->fetchAll();

$totalEksemplar = array_sum(array_map(fn ($r) => (int) $r['jumlah'], $items));
$totalKembali = array_sum(array_map(fn ($r) => (int) $r['jumlah_kembali'], $items));
$pjm['total_eksemplar'] = $totalEksemplar;
$pjm['total_kembali'] = $totalKembali;
$info = status_peminjaman_info($pjm);
$dendaInfo = status_denda_info($pjm);

// Output PDF langsung jika diminta ?format=pdf
if (($_GET['format'] ?? '') === 'pdf') {
    require __DIR__ . '/../config/pdf_generator.php';
    $download = ($_GET['download'] ?? '') === '1';

    $pdf = new SimplePdf('P', 'BookHouse Perpustakaan - Bukti Peminjaman Resmi');
    $pdf->drawHeaderBanner(
        'TANDA BUKTI PEMINJAMAN BUKU',
        'Perpustakaan BookHouse | Bukti Transaksi Resmi Peminjaman Koleksi',
        $pjm['kode_peminjaman']
    );

    $pdf->drawSummaryCards([
        ['label' => 'Peminjam', 'value' => $pjm['nama_anggota']],
        ['label' => 'Tanggal Pinjam', 'value' => format_tanggal_id($pjm['tanggal_pinjam'])],
        ['label' => 'Jatuh Tempo', 'value' => format_tanggal_id($pjm['tanggal_jatuh_tempo'])],
        ['label' => 'Status', 'value' => $info['label']],
    ]);

    // Informasi detail transaksi
    $cw = $pdf->getContentWidth();
    $topY = $pdf->getY();
    $boxH = 54.0;
    $pdf->drawRect(36.0, $topY - $boxH, $cw, $boxH, [0.97, 0.98, 0.99], [0.85, 0.88, 0.93], 0.6);
    $pdf->drawText(48.0, $topY - 17, 'Email Peminjam : ' . $pjm['email_anggota'], 9.0, 'R');
    $pdf->drawText(48.0, $topY - 32, 'Petugas Layanan : ' . ($pjm['nama_petugas'] ?: ($user['nama'] ?? '-')), 9.0, 'R');
    $pdf->drawText(48.0, $topY - 47, 'Catatan : ' . ($pjm['catatan'] !== '' ? $pjm['catatan'] : '-'), 9.0, 'R');
    $pdf->drawText(330.0, $topY - 17, 'Total Buku : ' . $totalEksemplar . ' eksemplar', 9.0, 'B');
    $pdf->drawText(330.0, $topY - 32, 'Tgl Kembali : ' . format_tanggal_id($pjm['tanggal_kembali']), 9.0, 'R');
    $pdf->drawText(330.0, $topY - 47, 'Denda : ' . format_rupiah($info['estimasi_denda']) . ($dendaInfo['total_denda'] > 0 ? ' (' . $dendaInfo['label'] . ')' : ''), 9.0, 'B');
    $pdf->setY($topY - $boxH - 14.0);

    $columns = [
        ['label' => 'No', 'width' => 30.0, 'align' => 'C'],
        ['label' => 'Kode', 'width' => 68.0, 'align' => 'L'],
        ['label' => 'Judul Buku', 'width' => 210.0, 'align' => 'L'],
        ['label' => 'Penulis', 'width' => 115.0, 'align' => 'L'],
        ['label' => 'Penerbit', 'width' => 65.0, 'align' => 'L'],
        ['label' => 'Qty', 'width' => 35.28, 'align' => 'C'],
    ];

    $rows = [];
    foreach ($items as $idx => $it) {
        $rows[] = [
            (string) ($idx + 1),
            $it['kode'],
            $it['judul'],
            $it['penulis'],
            $it['penerbit'],
            (string) $it['jumlah'],
        ];
    }

    $pdf->drawTable($columns, $rows, 8.8);

    $pdf->ensureSpace(120.0);
    $pdf->drawText(36.0, $pdf->getY(), 'Ketentuan: Keterlambatan Rp 2.000/hari/buku, Kerusakan Rp 25.000/buku, Kehilangan Rp 75.000/buku.', 8.5, 'I', [0.40, 0.45, 0.55]);
    $pdf->moveY(13.0);
    $pdf->drawText(36.0, $pdf->getY(), 'Harap membawa bukti ini saat pengembalian dan pelunasan denda di meja petugas.', 8.5, 'I', [0.40, 0.45, 0.55]);
    $pdf->moveY(26.0);

    $sigY = $pdf->getY();
    $pdf->drawAlignedText(36.0, $sigY, 220.0, 'Petugas Perpustakaan,', 9.5, 'R', 'C');
    $pdf->drawAlignedText(339.0, $sigY, 220.0, 'Peminjam,', 9.5, 'R', 'C');
    $pdf->drawLine(66.0, $sigY - 46.0, 226.0, $sigY - 46.0, [0.45, 0.50, 0.60], 0.7);
    $pdf->drawLine(369.0, $sigY - 46.0, 529.0, $sigY - 46.0, [0.45, 0.50, 0.60], 0.7);
    $pdf->drawAlignedText(36.0, $sigY - 58.0, 220.0, $pjm['nama_petugas'] ?: ($user['nama'] ?? 'Petugas'), 9.2, 'B', 'C');
    $pdf->drawAlignedText(339.0, $sigY - 58.0, 220.0, $pjm['nama_anggota'], 9.2, 'B', 'C');

    $pdf->output('tanda-peminjaman-' . $pjm['kode_peminjaman'] . '.pdf', $download);
}

$pageTitle = 'Cetak Tanda Peminjaman';
$activeNav = 'peminjaman';
$searchAction = 'peminjaman.php';
$searchPlaceholder = 'Cari transaksi peminjaman...';
require __DIR__ . '/includes/layout_start.php';
?>

<div class="page-head no-print">
  <div>
    <h1 class="page-title">Tanda Bukti Peminjaman</h1>
    <p class="page-subtitle">Cetak langsung atau unduh dalam format PDF resmi.</p>
  </div>
  <div class="btn-group">
    <button type="button" class="btn btn-coral" onclick="window.print()">Cetak / Print</button>
    <a href="cetak_peminjaman.php?id=<?= (int) $pjm['id'] ?>&format=pdf" class="btn btn-teal" target="_blank">Preview PDF</a>
    <a href="cetak_peminjaman.php?id=<?= (int) $pjm['id'] ?>&format=pdf&download=1" class="btn btn-soft">Download PDF</a>
    <a href="<?= ($user['role'] ?? '') === 'admin' ? 'laporan.php' : (($user['role'] ?? '') === 'anggota' ? 'pinjaman_saya.php' : 'peminjaman.php') ?>" class="btn btn-soft">Kembali</a>
  </div>
</div>

<?php if (($_GET['baru'] ?? '') === '1'): ?>
  <div class="alert alert-success no-print" role="status">
    Peminjaman berhasil dicatat! Silakan cetak atau unduh tanda peminjaman di bawah ini.
  </div>
<?php endif; ?>

<article class="print-sheet">
  <div class="receipt-header">
    <div>
      <div style="font-size:0.78rem;font-weight:800;text-transform:uppercase;letter-spacing:0.08em;color:var(--accent);">BookHouse Perpustakaan</div>
      <h2 style="margin:2px 0 4px;font-size:1.35rem;font-weight:800;">TANDA BUKTI PEMINJAMAN BUKU</h2>
      <div style="font-size:0.84rem;color:var(--text-secondary);">Dicetak pada <?= aman(date('d/m/Y H:i')) ?></div>
    </div>
    <div style="text-align:right;">
      <div style="font-size:0.76rem;color:var(--text-secondary);font-weight:600;">Nomor Transaksi</div>
      <div style="font-size:1.1rem;font-weight:800;color:var(--text-primary);"><?= aman($pjm['kode_peminjaman']) ?></div>
      <span class="badge <?= aman($info['badge']) ?>" style="margin-top:4px;"><?= aman($info['label']) ?></span>
    </div>
  </div>

  <div class="meta-grid">
    <div><strong>Nama Peminjam:</strong> <?= aman($pjm['nama_anggota']) ?></div>
    <div><strong>Tanggal Pinjam:</strong> <?= aman(format_tanggal_id($pjm['tanggal_pinjam'], true)) ?></div>
    <div><strong>Email Peminjam:</strong> <?= aman($pjm['email_anggota']) ?></div>
    <div><strong>Batas Pengembalian:</strong> <?= aman(format_tanggal_id($pjm['tanggal_jatuh_tempo'], true)) ?></div>
    <div><strong>Petugas Layanan:</strong> <?= aman($pjm['nama_petugas'] ?: ($user['nama'] ?? '-')) ?></div>
    <div><strong>Tanggal Kembali:</strong> <?= aman(format_tanggal_id($pjm['tanggal_kembali'], true)) ?></div>
    <div><strong>Total Eksemplar:</strong> <?= $totalEksemplar ?> buku</div>
    <div>
      <strong>Total Denda:</strong> <?= aman(format_rupiah($info['estimasi_denda'])) ?>
      <?php if ($dendaInfo['total_denda'] > 0): ?>
        <span class="badge <?= aman($dendaInfo['badge']) ?>" style="margin-left:4px;"><?= aman($dendaInfo['label']) ?></span>
      <?php endif; ?>
    </div>
    <?php if ($dendaInfo['total_denda'] > 0): ?>
      <div style="grid-column:1 / -1;">
        <strong>Rincian Denda:</strong>
        Keterlambatan <?= aman(format_rupiah((int) ($pjm['denda_telat'] ?? 0))) ?> ·
        Kerusakan/Kehilangan <?= aman(format_rupiah((int) ($pjm['denda_kondisi'] ?? 0))) ?>
        <?php if ($dendaInfo['lunas'] && !empty($pjm['tanggal_bayar_denda'])): ?>
          · Dilunasi <?= aman(date('d/m/Y H:i', strtotime($pjm['tanggal_bayar_denda']))) ?> (<?= aman($pjm['metode_bayar_denda'] ?: 'Tunai') ?><?= !empty($pjm['nama_petugas_bayar']) ? ', Kasir: ' . aman($pjm['nama_petugas_bayar']) : '' ?>)
        <?php endif; ?>
        <?php if (!empty($pjm['catatan_denda'])): ?>
          · Ket: <?= aman($pjm['catatan_denda']) ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($pjm['catatan'] !== ''): ?>
      <div style="grid-column:1 / -1;"><strong>Catatan:</strong> <?= aman($pjm['catatan']) ?></div>
    <?php endif; ?>
  </div>

  <div class="table-wrap">
    <table class="soft-table">
      <thead>
        <tr>
          <th>No</th>
          <th>Kode Buku</th>
          <th>Judul Buku</th>
          <th>Penulis</th>
          <th>Penerbit</th>
          <th>Pinjam</th>
          <th>Kembali / Sisa</th>
          <th>Kondisi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $idx => $it):
            $sisa = max(0, (int) $it['jumlah'] - (int) $it['jumlah_kembali']);
            $rsk = (int) ($it['jumlah_rusak'] ?? 0);
            $hlg = (int) ($it['jumlah_hilang'] ?? 0);
            $baik = max(0, (int) $it['jumlah_kembali'] - $rsk - $hlg);
            $kondisiParts = [];
            if ($baik > 0) $kondisiParts[] = 'Baik: ' . $baik;
            if ($rsk > 0) $kondisiParts[] = 'Rusak: ' . $rsk;
            if ($hlg > 0) $kondisiParts[] = 'Hilang: ' . $hlg;
        ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td><strong><?= aman($it['kode']) ?></strong></td>
            <td><?= aman($it['judul']) ?></td>
            <td><?= aman($it['penulis']) ?></td>
            <td><?= aman($it['penerbit']) ?></td>
            <td><strong><?= (int) $it['jumlah'] ?> eks</strong></td>
            <td><?= (int) $it['jumlah_kembali'] ?> / <strong><?= $sisa ?> eks</strong></td>
            <td><?= $kondisiParts ? aman(implode(', ', $kondisiParts)) : '-' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <p style="margin:16px 0 0;font-size:0.82rem;color:var(--text-secondary);">
    * Harap membawa tanda bukti ini saat pengembalian buku. Tarif denda: Keterlambatan Rp 2.000/hari/buku, Kerusakan Rp 25.000/buku, Kehilangan Rp 75.000/buku.
  </p>

  <div class="signature-grid">
    <div>
      <div>Petugas Perpustakaan,</div>
      <div class="signature-line"><?= aman($pjm['nama_petugas'] ?: ($user['nama'] ?? 'Petugas')) ?></div>
    </div>
    <div>
      <div>Peminjam,</div>
      <div class="signature-line"><?= aman($pjm['nama_anggota']) ?></div>
    </div>
  </div>
</article>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
