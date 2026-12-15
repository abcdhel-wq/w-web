<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['anggota']);
verify_csrf();

$anggotaId = (int) ($user['anggota_id'] ?? 0);
if ($anggotaId <= 0) {
    header('Location: pinjaman_saya.php?galat=akun', true, 303);
    exit;
}

$lamaHari = filter_var($_POST['lama_hari'] ?? 7, FILTER_VALIDATE_INT);
if ($lamaHari === false || $lamaHari < 1 || $lamaHari > 14) {
    $lamaHari = 7;
}
$tglPinjam = date('Y-m-d');
$tglTempo = date('Y-m-d', strtotime('+' . $lamaHari . ' days'));
$catatan = trim($_POST['catatan'] ?? '');
$bukuIds = $_POST['buku_id'] ?? [];
$jumlahList = $_POST['jumlah'] ?? [];

if (!is_array($bukuIds) || !is_array($jumlahList) || count($bukuIds) === 0) {
    header('Location: pinjaman_saya.php?galat=buku', true, 303);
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
    header('Location: pinjaman_saya.php?galat=buku', true, 303);
    exit;
}

try {
    $pdo->beginTransaction();

    // Blokir jika anggota masih memiliki pinjaman terlambat
    $cekTelat = $pdo->prepare("
        SELECT COUNT(*) FROM peminjaman
        WHERE anggota_id = :id AND status IN ('dipinjam', 'menunggu_pengembalian') AND tanggal_jatuh_tempo < CURDATE()
    ");
    $cekTelat->execute(['id' => $anggotaId]);
    if ((int) $cekTelat->fetchColumn() > 0) {
        $pdo->rollBack();
        header('Location: pinjaman_saya.php?galat=terlambat', true, 303);
        exit;
    }

    // Blokir jika anggota masih memiliki tunggakan denda belum lunas
    $cekDenda = $pdo->prepare("
        SELECT COUNT(*) FROM peminjaman
        WHERE anggota_id = :id AND status_denda = 'belum_lunas' AND denda > denda_dibayar
    ");
    $cekDenda->execute(['id' => $anggotaId]);
    if ((int) $cekDenda->fetchColumn() > 0) {
        $pdo->rollBack();
        header('Location: pinjaman_saya.php?galat=denda_belum_lunas', true, 303);
        exit;
    }

    // Batas maksimal 5 buku aktif + sedang diajukan
    $cekAktif = $pdo->prepare("
        SELECT COALESCE(SUM(pd.jumlah - pd.jumlah_kembali), 0)
        FROM peminjaman p
        JOIN peminjaman_detail pd ON pd.peminjaman_id = p.id
        WHERE p.anggota_id = :id AND p.status IN ('menunggu_persetujuan', 'dipinjam', 'menunggu_pengembalian')
    ");
    $cekAktif->execute(['id' => $anggotaId]);
    $sedangAktif = (int) $cekAktif->fetchColumn();
    if (($sedangAktif + array_sum($items)) > 5) {
        $pdo->rollBack();
        header('Location: pinjaman_saya.php?galat=batas', true, 303);
        exit;
    }

    // Cek ketersediaan stok buku (belum dikurangi sampai disetujui petugas)
    $cekBuku = $pdo->prepare('SELECT id, stok FROM buku WHERE id = :id');
    foreach ($items as $bid => $qty) {
        $cekBuku->execute(['id' => $bid]);
        $bk = $cekBuku->fetch();
        if (!$bk || (int) $bk['stok'] < $qty) {
            $pdo->rollBack();
            header('Location: pinjaman_saya.php?galat=stok', true, 303);
            exit;
        }
    }

    $kode = 'PJM-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
    $insPjm = $pdo->prepare("
        INSERT INTO peminjaman (kode_peminjaman, anggota_id, user_id, tanggal_pinjam, tanggal_jatuh_tempo, status, denda, catatan)
        VALUES (:kode, :aid, NULL, :pinjam, :tempo, 'menunggu_persetujuan', 0, :catatan)
    ");
    $insPjm->execute([
        'kode' => $kode,
        'aid' => $anggotaId,
        'pinjam' => $tglPinjam,
        'tempo' => $tglTempo,
        'catatan' => function_exists('mb_substr') ? mb_substr($catatan, 0, 255) : substr($catatan, 0, 255),
    ]);
    $pjmId = (int) $pdo->lastInsertId();

    $insDet = $pdo->prepare('INSERT INTO peminjaman_detail (peminjaman_id, buku_id, jumlah, jumlah_kembali, jumlah_ajukan_kembali) VALUES (:pid, :bid, :qty, 0, 0)');
    foreach ($items as $bid => $qty) {
        $insDet->execute(['pid' => $pjmId, 'bid' => $bid, 'qty' => $qty]);
    }

    $pdo->commit();
    header('Location: pinjaman_saya.php?status=diajukan', true, 303);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    header('Location: pinjaman_saya.php?galat=gagal', true, 303);
    exit;
}
