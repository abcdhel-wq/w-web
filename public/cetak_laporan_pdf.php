<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';
require __DIR__ . '/../config/laporan_query.php';
require __DIR__ . '/../config/pdf_generator.php';

$user = require_role(['admin']);
$data = ambil_data_laporan($pdo, $_GET);

$jenis = $data['jenis'];
$summary = $data['summary'];
$rows = $data['rows'];
$rekap = $data['rekap'];
$download = ($_GET['download'] ?? '') === '1';

$statusTeks = match ($data['statusFilter']) {
    'dipinjam' => 'Masih Dipinjam',
    'dikembalikan' => 'Sudah Dikembalikan',
    default => 'Semua Status',
};

$pdf = new SimplePdf('L', 'BookHouse Perpustakaan - ' . $data['judulLaporan']);
$pdf->drawHeaderBanner(
    strtoupper($data['judulLaporan']),
    'Perpustakaan BookHouse | Periode: ' . $data['periodeLabel'] . ' | Filter: ' . $statusTeks,
    strtoupper($jenis)
);

$pdf->drawSummaryCards([
    ['label' => 'Total Transaksi', 'value' => $summary['total_transaksi'] . ' transaksi'],
    ['label' => 'Total Buku Dipinjam', 'value' => $summary['total_eksemplar'] . ' eksemplar'],
    ['label' => 'Masih Dipinjam', 'value' => $summary['masih_dipinjam'] . ' (Telat: ' . $summary['terlambat'] . ')'],
    ['label' => 'Sudah Dikembalikan', 'value' => $summary['dikembalikan'] . ' transaksi'],
    ['label' => 'Total Denda', 'value' => format_rupiah($summary['total_denda']) . ' (Lunas: ' . format_rupiah($summary['denda_lunas']) . ')'],
]);

// Total lebar konten A4 Landscape = 841.89 - 72 = 769.89 pt
$columns = [
    ['label' => 'No', 'width' => 28.0, 'align' => 'C'],
    ['label' => 'Kode Pinjam', 'width' => 92.0, 'align' => 'L'],
    ['label' => 'Peminjam', 'width' => 105.0, 'align' => 'L'],
    ['label' => 'Daftar Buku', 'width' => 210.0, 'align' => 'L'],
    ['label' => 'Tgl Pinjam', 'width' => 72.0, 'align' => 'C'],
    ['label' => 'Jatuh Tempo', 'width' => 72.0, 'align' => 'C'],
    ['label' => 'Tgl Kembali', 'width' => 70.0, 'align' => 'C'],
    ['label' => 'Status', 'width' => 62.0, 'align' => 'C'],
    ['label' => 'Denda', 'width' => 58.89, 'align' => 'R'],
];

$tableRows = [];
foreach ($rows as $idx => $r) {
    $tableRows[] = [
        (string) ($idx + 1),
        $r['kode_peminjaman'],
        $r['nama_anggota'],
        $r['daftar_buku'],
        format_tanggal_id($r['tanggal_pinjam']),
        format_tanggal_id($r['tanggal_jatuh_tempo']),
        format_tanggal_id($r['tanggal_kembali']),
        $r['status_label'],
        format_rupiah((int) $r['estimasi_denda']) . ((int) $r['denda'] > 0 ? ($r['denda_lunas_flag'] ? ' [Lunas]' : ' [Blm]') : ''),
    ];
}

$pdf->drawTable($columns, $tableRows, 8.2);

if ($jenis !== 'harian' && $rekap) {
    $pdf->ensureSpace(70.0);
    $pdf->drawText(36.0, $pdf->getY(), 'Rekapitulasi ' . ($jenis === 'bulanan' ? 'Per Tanggal' : 'Per Bulan'), 10.5, 'B');
    $pdf->moveY(14.0);

    $rekapCols = [
        ['label' => 'Periode', 'width' => 260.0, 'align' => 'L'],
        ['label' => 'Jumlah Transaksi', 'width' => 170.0, 'align' => 'C'],
        ['label' => 'Total Eksemplar', 'width' => 170.0, 'align' => 'C'],
        ['label' => 'Total Denda', 'width' => 169.89, 'align' => 'R'],
    ];
    $rekapRows = [];
    foreach ($rekap as $rk) {
        $rekapRows[] = [
            $rk['periode'],
            $rk['transaksi'] . ' transaksi',
            $rk['eksemplar'] . ' buku',
            format_rupiah((int) $rk['denda']),
        ];
    }
    $pdf->drawTable($rekapCols, $rekapRows, 8.5);
}

$pdf->ensureSpace(88.0);
$sigY = $pdf->getY() - 6.0;
$pdf->drawAlignedText(565.0, $sigY, 220.0, 'Mengetahui, Petugas Perpustakaan', 9.2, 'R', 'C');
$pdf->drawLine(585.0, $sigY - 46.0, 765.0, $sigY - 46.0, [0.45, 0.50, 0.60], 0.7);
$pdf->drawAlignedText(565.0, $sigY - 58.0, 220.0, $user['nama'] ?? 'Petugas', 9.2, 'B', 'C');

$slugPeriode = match ($jenis) {
    'harian' => $data['tanggal'],
    'bulanan' => sprintf('%04d-%02d', $data['tahun'], $data['bulan']),
    default => (string) $data['tahun'],
};
$pdf->output('laporan-' . $jenis . '-' . $slugPeriode . '.pdf', $download);
