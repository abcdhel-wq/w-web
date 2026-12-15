<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['petugas']);
verify_csrf();

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
$keputusan = $_POST['keputusan'] ?? '';
if (!$id || !in_array($keputusan, ['setujui', 'tolak'], true)) {
    http_response_code(400);
    exit('Permintaan validasi tidak valid.');
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT id, anggota_id, status FROM peminjaman WHERE id = :id FOR UPDATE');
    $stmt->execute(['id' => $id]);
    $pjm = $stmt->fetch();

    if (!$pjm || $pjm['status'] !== 'menunggu_persetujuan') {
        $pdo->rollBack();
        header('Location: peminjaman.php', true, 303);
        exit;
    }

    if ($keputusan === 'tolak') {
        $upd = $pdo->prepare("UPDATE peminjaman SET status = 'ditolak', user_id = :uid WHERE id = :id");
        $upd->execute(['uid' => (int) $user['id'], 'id' => $id]);
        $pdo->commit();
        header('Location: peminjaman.php?status=ditolak', true, 303);
        exit;
    }

    // Cek apakah anggota memiliki tunggakan denda belum lunas sebelum disetujui
    $cekDenda = $pdo->prepare("
        SELECT COUNT(*) FROM peminjaman
        WHERE anggota_id = :aid AND status_denda = 'belum_lunas' AND denda > denda_dibayar
    ");
    $cekDenda->execute(['aid' => (int) $pjm['anggota_id']]);
    if ((int) $cekDenda->fetchColumn() > 0) {
        $pdo->rollBack();
        header('Location: peminjaman.php?galat=denda_belum_lunas', true, 303);
        exit;
    }

    // Setujui: cek stok dan kurangi stok buku
    $detStmt = $pdo->prepare('SELECT buku_id, jumlah FROM peminjaman_detail WHERE peminjaman_id = :id');
    $detStmt->execute(['id' => $id]);
    $details = $detStmt->fetchAll();

    $cekBuku = $pdo->prepare('SELECT id, stok FROM buku WHERE id = :id FOR UPDATE');
    foreach ($details as $det) {
        $cekBuku->execute(['id' => (int) $det['buku_id']]);
        $bk = $cekBuku->fetch();
        if (!$bk || (int) $bk['stok'] < (int) $det['jumlah']) {
            $pdo->rollBack();
            header('Location: peminjaman.php?galat=stok', true, 303);
            exit;
        }
    }

    $updStok = $pdo->prepare('UPDATE buku SET stok = stok - :qty WHERE id = :id');
    foreach ($details as $det) {
        $updStok->execute(['qty' => (int) $det['jumlah'], 'id' => (int) $det['buku_id']]);
    }

    $updPjm = $pdo->prepare("UPDATE peminjaman SET status = 'dipinjam', user_id = :uid WHERE id = :id");
    $updPjm->execute(['uid' => (int) $user['id'], 'id' => $id]);

    $pdo->commit();
    header('Location: peminjaman.php?status=disetujui', true, 303);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    header('Location: peminjaman.php?galat=gagal', true, 303);
    exit;
}
