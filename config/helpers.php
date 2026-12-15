<?php
const TARIF_DENDA_TELAT = 2000;
const TARIF_DENDA_RUSAK = 25000;
const TARIF_DENDA_HILANG = 75000;

function aman(string $teks): string
{
    return htmlspecialchars($teks, ENT_QUOTES, 'UTF-8');
}

function format_rupiah(int $nominal): string
{
    return 'Rp ' . number_format($nominal, 0, ',', '.');
}

function nama_bulan_id(int $bulan): string
{
    $daftar = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    return $daftar[$bulan] ?? '';
}

function format_tanggal_id(?string $tanggal, bool $panjang = false): string
{
    if (!$tanggal) {
        return '-';
    }
    $ts = strtotime($tanggal);
    if ($ts === false) {
        return aman($tanggal);
    }
    $hari = (int) date('d', $ts);
    $bulan = (int) date('m', $ts);
    $tahun = date('Y', $ts);
    $namaBulan = nama_bulan_id($bulan);
    if (!$panjang) {
        $namaBulan = substr($namaBulan, 0, 3);
    }
    return sprintf('%02d %s %s', $hari, $namaBulan, $tahun);
}

function hitung_keterlambatan(string $jatuhTempo, ?string $tanggalKembali = null, int $tarifPerHari = 2000): array
{
    $pembanding = $tanggalKembali ?: date('Y-m-d');
    $tsJatuh = strtotime($jatuhTempo);
    $tsKembali = strtotime($pembanding);
    if ($tsJatuh === false || $tsKembali === false || $tsKembali <= $tsJatuh) {
        return ['hari' => 0, 'denda' => 0, 'terlambat' => false];
    }
    $hari = (int) floor(($tsKembali - $tsJatuh) / 86400);
    return [
        'hari' => $hari,
        'denda' => $hari * $tarifPerHari,
        'terlambat' => $hari > 0,
    ];
}

function status_peminjaman_info(array $row): array
{
    $dendaTercatat = (int) ($row['denda'] ?? 0);
    $status = (string) ($row['status'] ?? '');

    if ($status === 'menunggu_persetujuan') {
        return [
            'label' => 'Menunggu Persetujuan',
            'badge' => 'badge-warning',
            'hari_telat' => 0,
            'estimasi_denda' => 0,
        ];
    }

    if ($status === 'ditolak') {
        return [
            'label' => 'Ditolak',
            'badge' => 'badge-danger',
            'hari_telat' => 0,
            'estimasi_denda' => 0,
        ];
    }

    if ($status === 'dikembalikan') {
        return [
            'label' => 'Dikembalikan',
            'badge' => 'badge-success',
            'hari_telat' => 0,
            'estimasi_denda' => $dendaTercatat,
        ];
    }

    $totalPinjam = (int) ($row['total_eksemplar'] ?? 0);
    $totalKembali = (int) ($row['total_kembali'] ?? 0);
    $sisa = max(1, $totalPinjam > 0 ? ($totalPinjam - $totalKembali) : 1);

    $telat = hitung_keterlambatan((string) $row['tanggal_jatuh_tempo']);

    if ($status === 'menunggu_pengembalian') {
        return [
            'label' => 'Menunggu Validasi Kembali',
            'badge' => 'badge-warning',
            'hari_telat' => $telat['hari'],
            'estimasi_denda' => $dendaTercatat + ($telat['denda'] * $sisa),
        ];
    }

    if ($telat['terlambat']) {
        return [
            'label' => 'Terlambat (' . $telat['hari'] . ' hr)',
            'badge' => 'badge-danger',
            'hari_telat' => $telat['hari'],
            'estimasi_denda' => $dendaTercatat + ($telat['denda'] * $sisa),
        ];
    }

    if ($totalKembali > 0 && $totalPinjam > $totalKembali) {
        return [
            'label' => 'Sebagian (' . $totalKembali . '/' . $totalPinjam . ')',
            'badge' => 'badge-warning',
            'hari_telat' => 0,
            'estimasi_denda' => $dendaTercatat,
        ];
    }

    return [
        'label' => 'Dipinjam',
        'badge' => 'badge-warning',
        'hari_telat' => 0,
        'estimasi_denda' => $dendaTercatat,
    ];
}

function status_denda_info(array $row): array
{
    $totalDenda = (int) ($row['denda'] ?? 0);
    $dibayar = (int) ($row['denda_dibayar'] ?? 0);
    $statusDenda = (string) ($row['status_denda'] ?? 'tidak_ada');
    $sisa = max(0, $totalDenda - $dibayar);

    if ($totalDenda <= 0 || $statusDenda === 'tidak_ada') {
        return [
            'status' => 'tidak_ada',
            'label' => 'Tidak Ada Denda',
            'badge' => 'badge-neutral',
            'total_denda' => 0,
            'dibayar' => 0,
            'sisa_bayar' => 0,
            'lunas' => true,
        ];
    }

    if ($statusDenda === 'lunas' || $sisa === 0) {
        $metode = trim((string) ($row['metode_bayar_denda'] ?? ''));
        return [
            'status' => 'lunas',
            'label' => 'Lunas' . ($metode !== '' ? ' (' . $metode . ')' : ''),
            'badge' => 'badge-success',
            'total_denda' => $totalDenda,
            'dibayar' => max($dibayar, $totalDenda),
            'sisa_bayar' => 0,
            'lunas' => true,
        ];
    }

    return [
        'status' => 'belum_lunas',
        'label' => 'Belum Lunas',
        'badge' => 'badge-danger',
        'total_denda' => $totalDenda,
        'dibayar' => $dibayar,
        'sisa_bayar' => $sisa,
        'lunas' => false,
    ];
}
