<?php

function ambil_data_laporan(PDO $pdo, array $query): array
{
    $jenis = $query['jenis'] ?? 'harian';
    if (!in_array($jenis, ['harian', 'bulanan', 'tahunan'], true)) {
        $jenis = 'harian';
    }

    $statusFilter = $query['status'] ?? 'semua';
    if (!in_array($statusFilter, ['semua', 'dipinjam', 'dikembalikan'], true)) {
        $statusFilter = 'semua';
    }

    $tanggal = trim((string) ($query['tanggal'] ?? date('Y-m-d')));
    $dt = DateTime::createFromFormat('Y-m-d', $tanggal);
    if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
        $tanggal = date('Y-m-d');
    }

    $bulan = (int) ($query['bulan'] ?? date('m'));
    if ($bulan < 1 || $bulan > 12) {
        $bulan = (int) date('m');
    }

    $tahun = (int) ($query['tahun'] ?? date('Y'));
    if ($tahun < 2000 || $tahun > 2100) {
        $tahun = (int) date('Y');
    }

    if ($jenis === 'harian') {
        $startDate = $tanggal;
        $endDate = $tanggal;
        $periodeLabel = format_tanggal_id($tanggal, true);
        $judulLaporan = 'Laporan Peminjaman Harian';
    } elseif ($jenis === 'bulanan') {
        $startDate = sprintf('%04d-%02d-01', $tahun, $bulan);
        $endDate = date('Y-m-t', strtotime($startDate));
        $periodeLabel = nama_bulan_id($bulan) . ' ' . $tahun;
        $judulLaporan = 'Laporan Peminjaman Bulanan';
    } else {
        $startDate = sprintf('%04d-01-01', $tahun);
        $endDate = sprintf('%04d-12-31', $tahun);
        $periodeLabel = 'Tahun ' . $tahun;
        $judulLaporan = 'Laporan Peminjaman Tahunan';
    }

    $where = [
        'p.tanggal_pinjam BETWEEN :start_date AND :end_date',
        "p.status IN ('dipinjam', 'menunggu_pengembalian', 'dikembalikan')",
    ];
    $params = [
        'start_date' => $startDate,
        'end_date' => $endDate,
    ];

    if ($statusFilter === 'dipinjam') {
        $where[] = "p.status IN ('dipinjam', 'menunggu_pengembalian')";
    } elseif ($statusFilter === 'dikembalikan') {
        $where[] = "p.status = 'dikembalikan'";
    }

    $sql = "
        SELECT p.id, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.tanggal_kembali,
               p.status, p.denda, p.denda_telat, p.denda_kondisi, p.status_denda, p.denda_dibayar, p.metode_bayar_denda, p.catatan,
               a.nama AS nama_anggota, a.email AS email_anggota,
               u.nama AS nama_petugas,
               COALESCE(SUM(pd.jumlah), 0) AS total_eksemplar,
               COALESCE(SUM(pd.jumlah_kembali), 0) AS total_kembali,
               GROUP_CONCAT(CONCAT(b.kode, ' - ', b.judul, ' (', pd.jumlah, ')') SEPARATOR ', ') AS daftar_buku
        FROM peminjaman p
        JOIN anggota a ON a.id = p.anggota_id
        LEFT JOIN users u ON u.id = p.user_id
        JOIN peminjaman_detail pd ON pd.peminjaman_id = p.id
        JOIN buku b ON b.id = pd.buku_id
        WHERE " . implode(' AND ', $where) . "
        GROUP BY p.id, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_jatuh_tempo, p.tanggal_kembali,
                 p.status, p.denda, p.denda_telat, p.denda_kondisi, p.status_denda, p.denda_dibayar, p.metode_bayar_denda, p.catatan, a.nama, a.email, u.nama
        ORDER BY p.tanggal_pinjam ASC, p.id ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $summary = [
        'total_transaksi' => count($rows),
        'total_eksemplar' => 0,
        'masih_dipinjam' => 0,
        'terlambat' => 0,
        'dikembalikan' => 0,
        'total_denda' => 0,
        'denda_lunas' => 0,
        'denda_belum_lunas' => 0,
    ];

    $rekapMap = [];
    foreach ($rows as &$row) {
        $info = status_peminjaman_info($row);
        $dendaInfo = status_denda_info($row);
        $row['status_label'] = $info['label'];
        $row['status_badge'] = $info['badge'];
        $row['estimasi_denda'] = $info['estimasi_denda'];
        $row['denda_status_label'] = $dendaInfo['total_denda'] > 0 ? $dendaInfo['label'] : '-';
        $row['denda_lunas_flag'] = $dendaInfo['lunas'];

        $eksemplar = (int) $row['total_eksemplar'];
        $summary['total_eksemplar'] += $eksemplar;
        $summary['total_denda'] += $info['estimasi_denda'];
        if ($dendaInfo['total_denda'] > 0) {
            if ($dendaInfo['lunas']) {
                $summary['denda_lunas'] += $dendaInfo['total_denda'];
            } else {
                $summary['denda_belum_lunas'] += $dendaInfo['sisa_bayar'];
            }
        }

        if ($row['status'] === 'dikembalikan') {
            $summary['dikembalikan']++;
        } else {
            $summary['masih_dipinjam']++;
            if ($info['hari_telat'] > 0) {
                $summary['terlambat']++;
            }
        }

        if ($jenis === 'bulanan') {
            $key = $row['tanggal_pinjam'];
            $label = format_tanggal_id($key);
        } elseif ($jenis === 'tahunan') {
            $m = (int) date('m', strtotime($row['tanggal_pinjam']));
            $key = sprintf('%02d', $m);
            $label = nama_bulan_id($m) . ' ' . $tahun;
        } else {
            $key = $row['kode_peminjaman'];
            $label = $row['nama_anggota'] . ' (' . $row['kode_peminjaman'] . ')';
        }

        if (!isset($rekapMap[$key])) {
            $rekapMap[$key] = [
                'periode' => $label,
                'transaksi' => 0,
                'eksemplar' => 0,
                'denda' => 0,
            ];
        }
        $rekapMap[$key]['transaksi']++;
        $rekapMap[$key]['eksemplar'] += $eksemplar;
        $rekapMap[$key]['denda'] += $info['estimasi_denda'];
    }
    unset($row);

    ksort($rekapMap);

    return [
        'jenis' => $jenis,
        'tanggal' => $tanggal,
        'bulan' => $bulan,
        'tahun' => $tahun,
        'statusFilter' => $statusFilter,
        'startDate' => $startDate,
        'endDate' => $endDate,
        'periodeLabel' => $periodeLabel,
        'judulLaporan' => $judulLaporan,
        'rows' => $rows,
        'summary' => $summary,
        'rekap' => array_values($rekapMap),
    ];
}
