<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['petugas']);
verify_csrf();

$anggotaId = filter_var($_POST['anggota_id'] ?? null, FILTER_VALIDATE_INT);
$tglPinjam = trim($_POST['tanggal_pinjam'] ?? '');
$tglTempo = trim($_POST['tanggal_jatuh_tempo'] ?? '');
$catatan = trim($_POST['catatan'] ?? '');
$bukuIds = $_POST['buku_id'] ?? [];
$jumlahList = $_POST['jumlah'] ?? [];

if (!$anggotaId || $anggotaId <= 0) {
    header('Location: peminjaman.php?galat=anggota', true, 303);
    exit;
}

$d1 = DateTime::createFromFormat('Y-m-d', $tglPinjam);
$d2 = DateTime::createFromFormat('Y-m-d', $tglTempo);
if (!$d1 || $d1->format('Y-m-d') !== $tglPinjam || !$d2 || $d2->format('Y-m-d') !== $tglTempo || $tglTempo < $tglPinjam) {
    header('Location: peminjaman.php?galat=tanggal', true, 303);
    exit;
}

if (!is_array($bukuIds) || !is_array($jumlahList) || count($bukuIds) === 0) {
    header('Location: peminjaman.php?galat=buku', true, 303);
    exit;
}

$items = [];
foreach ($bukuIds as $idx => $rawBukuId) {
    $bid = filter_var($rawBukuId, FILTER_VALIDATE_INT);
    $qty = filter_var($jumlahList[$idx] ?? null, FILTER_VALIDATE_INT);
    if (!$bid || $bid <= 0 || !$qty || $qty <= 0) {
        continue;
    }
    $items[$bid] = ($items[$bid] ?? 0) + $qty;
}

if (!$items) {
    header('Location: peminjaman.php?galat=buku', true, 303);
    exit;
}

try {
    $pdo->beginTransaction();

    $cekAnggota = $pdo->prepare('SELECT id FROM anggota WHERE id = :id');
    $cekAnggota->execute(['id' => $anggotaId]);
    if (!$cekAnggota->fetchColumn()) {
        $pdo->rollBack();
        header('Location: peminjaman.php?galat=anggota', true, 303);
        exit;
    }

    // Keamanan 1: Blokir jika anggota masih memiliki pinjaman terlambat yang belum dikembalikan
    $cekTelat = $pdo->prepare("
        SELECT COUNT(*) FROM peminjaman
        WHERE anggota_id = :id AND status IN ('dipinjam', 'menunggu_pengembalian') AND tanggal_jatuh_tempo < CURDATE()
    ");
    $cekTelat->execute(['id' => $anggotaId]);
    if ((int) $cekTelat->fetchColumn() > 0) {
        $pdo->rollBack();
        header('Location: peminjaman.php?galat=terlambat', true, 303);
        exit;
    }

    // Keamanan 1b: Blokir jika anggota masih memiliki tunggakan denda belum lunas
    $cekDenda = $pdo->prepare("
        SELECT COUNT(*) FROM peminjaman
        WHERE anggota_id = :id AND status_denda = 'belum_lunas' AND denda > denda_dibayar
    ");
    $cekDenda->execute(['id' => $anggotaId]);
    if ((int) $cekDenda->fetchColumn() > 0) {
        $pdo->rollBack();
        header('Location: peminjaman.php?galat=denda_belum_lunas', true, 303);
        exit;
    }

    // Keamanan 2: Batasi maksimal 5 buku aktif yang sedang dipinjam per anggota
    $maksPinjamAktif = 5;
    $cekAktif = $pdo->prepare("
        SELECT COALESCE(SUM(pd.jumlah - pd.jumlah_kembali), 0)
        FROM peminjaman p
        JOIN peminjaman_detail pd ON pd.peminjaman_id = p.id
        WHERE p.anggota_id = :id AND p.status = 'dipinjam'
    ");
    $cekAktif->execute(['id' => $anggotaId]);
    $sedangDipinjam = (int) $cekAktif->fetchColumn();
    $jumlahDiminta = array_sum($items);
    if (($sedangDipinjam + $jumlahDiminta) > $maksPinjamAktif) {
        $pdo->rollBack();
        header('Location: peminjaman.php?galat=batas', true, 303);
        exit;
    }

    $cekBuku = $pdo->prepare('SELECT id, stok FROM buku WHERE id = :id FOR UPDATE');
    foreach ($items as $bid => $qty) {
        $cekBuku->execute(['id' => $bid]);
        $bk = $cekBuku->fetch();
        if (!$bk || (int) $bk['stok'] < $qty) {
            $pdo->rollBack();
            header('Location: peminjaman.php?galat=stok', true, 303);
            exit;
        }
    }

    $prefix = 'PJM-' . date('Ymd', strtotime($tglPinjam)) . '-';
    $kodePeminjaman = $prefix . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));

    $insPjm = $pdo->prepare('
        INSERT INTO peminjaman (kode_peminjaman, anggota_id, user_id, tanggal_pinjam, tanggal_jatuh_tempo, status, denda, catatan)
        VALUES (:kode, :anggota_id, :user_id, :pinjam, :tempo, :status, 0, :catatan)
    ');
    $insPjm->execute([
        'kode' => $kodePeminjaman,
        'anggota_id' => $anggotaId,
        'user_id' => $user['id'] ?? null,
        'pinjam' => $tglPinjam,
        'tempo' => $tglTempo,
        'status' => 'dipinjam',
        'catatan' => function_exists('mb_substr') ? mb_substr($catatan, 0, 255) : substr($catatan, 0, 255),
    ]);
    $peminjamanId = (int) $pdo->lastInsertId();

    $insDet = $pdo->prepare('INSERT INTO peminjaman_detail (peminjaman_id, buku_id, jumlah) VALUES (:pjm_id, :buku_id, :jumlah)');
    $updStok = $pdo->prepare('UPDATE buku SET stok = stok - :qty WHERE id = :id');

    foreach ($items as $bid => $qty) {
        $insDet->execute(['pjm_id' => $peminjamanId, 'buku_id' => $bid, 'jumlah' => $qty]);
        $updStok->execute(['qty' => $qty, 'id' => $bid]);
    }

    $pdo->commit();
    header('Location: cetak_peminjaman.php?id=' . $peminjamanId . '&baru=1', true, 303);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    header('Location: peminjaman.php?galat=gagal', true, 303);
    exit;
}
