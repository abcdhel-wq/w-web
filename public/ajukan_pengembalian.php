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
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $anggotaId <= 0) {
    header('Location: pinjaman_saya.php?galat=gagal', true, 303);
    exit;
}

$inputItems = $_POST['item_kembali'] ?? null;

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT id, anggota_id, status FROM peminjaman WHERE id = :id FOR UPDATE');
    $stmt->execute(['id' => $id]);
    $pjm = $stmt->fetch();

    if (!$pjm || (int) $pjm['anggota_id'] !== $anggotaId || $pjm['status'] !== 'dipinjam') {
        $pdo->rollBack();
        header('Location: pinjaman_saya.php?galat=gagal', true, 303);
        exit;
    }

    $detStmt = $pdo->prepare('SELECT id, jumlah, jumlah_kembali FROM peminjaman_detail WHERE peminjaman_id = :id FOR UPDATE');
    $detStmt->execute(['id' => $id]);
    $details = $detStmt->fetchAll();

    $totalAjukan = 0;
    $updDet = $pdo->prepare('UPDATE peminjaman_detail SET jumlah_ajukan_kembali = :qty WHERE id = :did');

    foreach ($details as $det) {
        $did = (int) $det['id'];
        $sisa = max(0, (int) $det['jumlah'] - (int) $det['jumlah_kembali']);
        if (is_array($inputItems)) {
            $raw = $inputItems[$did] ?? $inputItems[(string) $did] ?? 0;
            $qty = filter_var($raw, FILTER_VALIDATE_INT);
            if ($qty === false || $qty < 0 || $qty > $sisa) {
                $pdo->rollBack();
                header('Location: pinjaman_saya.php?galat=jumlah_kembali', true, 303);
                exit;
            }
        } else {
            $qty = $sisa;
        }
        $updDet->execute(['qty' => $qty, 'did' => $did]);
        $totalAjukan += $qty;
    }

    if ($totalAjukan <= 0) {
        $pdo->rollBack();
        header('Location: pinjaman_saya.php?galat=jumlah_kembali', true, 303);
        exit;
    }

    $updPjm = $pdo->prepare("UPDATE peminjaman SET status = 'menunggu_pengembalian' WHERE id = :id");
    $updPjm->execute(['id' => $id]);

    $pdo->commit();
    header('Location: pinjaman_saya.php?status=ajukan_kembali', true, 303);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    header('Location: pinjaman_saya.php?galat=gagal', true, 303);
    exit;
}
