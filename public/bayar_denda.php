<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['petugas']);
verify_csrf();

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
$metode = trim((string) ($_POST['metode_bayar'] ?? 'Tunai'));
$catatanBayar = trim((string) ($_POST['catatan_denda'] ?? ''));
$nominalInput = filter_var($_POST['nominal_bayar'] ?? null, FILTER_VALIDATE_INT);
$redirectTo = ($_POST['redirect'] ?? '') === 'pengembalian' ? 'pengembalian.php?id=' . (int) $id : 'peminjaman.php';

if (!$id) {
    http_response_code(400);
    exit('ID peminjaman tidak valid.');
}

if (!in_array($metode, ['Tunai', 'QRIS', 'Transfer'], true)) {
    $metode = 'Tunai';
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT id, denda, denda_dibayar, status_denda, catatan_denda FROM peminjaman WHERE id = :id FOR UPDATE');
    $stmt->execute(['id' => $id]);
    $pjm = $stmt->fetch();

    if (!$pjm) {
        $pdo->rollBack();
        header('Location: peminjaman.php?galat=gagal', true, 303);
        exit;
    }

    $totalDenda = (int) $pjm['denda'];
    $sudahBayar = (int) $pjm['denda_dibayar'];
    $sisa = max(0, $totalDenda - $sudahBayar);

    if ($totalDenda <= 0 || $sisa === 0 || $pjm['status_denda'] === 'lunas') {
        $pdo->rollBack();
        header('Location: ' . $redirectTo . (str_contains($redirectTo, '?') ? '&' : '?') . 'status=denda_lunas', true, 303);
        exit;
    }

    if ($nominalInput !== false && $nominalInput !== null && $nominalInput < $sisa) {
        $pdo->rollBack();
        header('Location: pengembalian.php?id=' . $id . '&galat=nominal_kurang', true, 303);
        exit;
    }

    $catatanFinal = trim((string) $pjm['catatan_denda']);
    if ($catatanBayar !== '') {
        $catatanFinal = $catatanFinal !== '' ? ($catatanFinal . ' | ' . $catatanBayar) : $catatanBayar;
    }
    $catatanFinal = function_exists('mb_substr') ? mb_substr($catatanFinal, 0, 255) : substr($catatanFinal, 0, 255);

    $upd = $pdo->prepare("
        UPDATE peminjaman
        SET status_denda = 'lunas',
            denda_dibayar = :bayar,
            metode_bayar_denda = :metode,
            tanggal_bayar_denda = NOW(),
            petugas_bayar_id = :pid,
            catatan_denda = :catatan
        WHERE id = :id
    ");
    $upd->execute([
        'bayar' => $totalDenda,
        'metode' => $metode,
        'pid' => (int) ($user['id'] ?? 0) ?: null,
        'catatan' => $catatanFinal,
        'id' => $id,
    ]);

    $pdo->commit();
    $sep = str_contains($redirectTo, '?') ? '&' : '?';
    header('Location: ' . $redirectTo . $sep . 'status=denda_lunas&denda=' . $totalDenda, true, 303);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    header('Location: peminjaman.php?galat=gagal', true, 303);
    exit;
}
