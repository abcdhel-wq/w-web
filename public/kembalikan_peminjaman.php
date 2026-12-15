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
if (!$id) {
    http_response_code(400);
    exit('ID peminjaman tidak valid.');
}

$inputBaik = $_POST['item_baik'] ?? $_POST['item_kembali'] ?? null;
$inputRusak = $_POST['item_rusak'] ?? [];
$inputHilang = $_POST['item_hilang'] ?? [];
$isPartialForm = is_array($inputBaik) || is_array($inputRusak) || is_array($inputHilang);

$catatanDendaInput = trim((string) ($_POST['catatan_denda'] ?? ''));
$bayarLangsung = ($_POST['bayar_sekarang'] ?? '') === '1';
$metodeBayar = trim((string) ($_POST['metode_bayar'] ?? 'Tunai'));
if (!in_array($metodeBayar, ['Tunai', 'QRIS', 'Transfer'], true)) {
    $metodeBayar = 'Tunai';
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('
        SELECT id, tanggal_jatuh_tempo, status, denda, denda_telat, denda_kondisi, status_denda, denda_dibayar, catatan_denda
        FROM peminjaman
        WHERE id = :id
        FOR UPDATE
    ');
    $stmt->execute(['id' => $id]);
    $pjm = $stmt->fetch();

    if (!$pjm || !in_array($pjm['status'], ['dipinjam', 'menunggu_pengembalian'], true)) {
        $pdo->rollBack();
        header('Location: peminjaman.php', true, 303);
        exit;
    }

    if (($_POST['action'] ?? '') === 'tolak_kembali' && $pjm['status'] === 'menunggu_pengembalian') {
        $pdo->prepare('UPDATE peminjaman_detail SET jumlah_ajukan_kembali = 0 WHERE peminjaman_id = :id')->execute(['id' => $id]);
        $pdo->prepare("UPDATE peminjaman SET status = 'dipinjam' WHERE id = :id")->execute(['id' => $id]);
        $pdo->commit();
        header('Location: peminjaman.php?status=tolak_kembali', true, 303);
        exit;
    }

    $detStmt = $pdo->prepare('SELECT id, buku_id, jumlah, jumlah_kembali FROM peminjaman_detail WHERE peminjaman_id = :id FOR UPDATE');
    $detStmt->execute(['id' => $id]);
    $details = $detStmt->fetchAll();

    if (!$details) {
        $pdo->rollBack();
        header('Location: peminjaman.php?galat=gagal', true, 303);
        exit;
    }

    $toProcess = [];
    $totalProcessedNow = 0;
    $totalRusakNow = 0;
    $totalHilangNow = 0;
    $totalRemainingAfter = 0;

    foreach ($details as $det) {
        $detailId = (int) $det['id'];
        $sisa = max(0, (int) $det['jumlah'] - (int) $det['jumlah_kembali']);

        if ($isPartialForm) {
            $rawBaik = is_array($inputBaik) ? ($inputBaik[$detailId] ?? $inputBaik[(string) $detailId] ?? 0) : 0;
            $rawRusak = is_array($inputRusak) ? ($inputRusak[$detailId] ?? $inputRusak[(string) $detailId] ?? 0) : 0;
            $rawHilang = is_array($inputHilang) ? ($inputHilang[$detailId] ?? $inputHilang[(string) $detailId] ?? 0) : 0;

            $qtyBaik = filter_var($rawBaik, FILTER_VALIDATE_INT);
            $qtyRusak = filter_var($rawRusak, FILTER_VALIDATE_INT);
            $qtyHilang = filter_var($rawHilang, FILTER_VALIDATE_INT);

            if ($qtyBaik === false || $qtyRusak === false || $qtyHilang === false || $qtyBaik < 0 || $qtyRusak < 0 || $qtyHilang < 0) {
                $pdo->rollBack();
                header('Location: pengembalian.php?id=' . $id . '&galat=jumlah', true, 303);
                exit;
            }
            $totalItem = $qtyBaik + $qtyRusak + $qtyHilang;
            if ($totalItem > $sisa) {
                $pdo->rollBack();
                header('Location: pengembalian.php?id=' . $id . '&galat=jumlah', true, 303);
                exit;
            }
        } else {
            $qtyBaik = $sisa;
            $qtyRusak = 0;
            $qtyHilang = 0;
            $totalItem = $sisa;
        }

        if ($totalItem > 0) {
            $toProcess[] = [
                'detail_id' => $detailId,
                'buku_id' => (int) $det['buku_id'],
                'baik' => $qtyBaik,
                'rusak' => $qtyRusak,
                'hilang' => $qtyHilang,
                'total' => $totalItem,
            ];
            $totalProcessedNow += $totalItem;
            $totalRusakNow += $qtyRusak;
            $totalHilangNow += $qtyHilang;
        }
        $totalRemainingAfter += ($sisa - $totalItem);
    }

    if ($totalProcessedNow === 0) {
        $pdo->rollBack();
        header('Location: pengembalian.php?id=' . $id . '&galat=kosong', true, 303);
        exit;
    }

    // Buku kondisi Baik & Rusak dikembalikan ke stok; buku Hilang TIDAK menambah stok
    $updStok = $pdo->prepare('UPDATE buku SET stok = stok + :qty WHERE id = :buku_id');
    $updDet = $pdo->prepare('
        UPDATE peminjaman_detail
        SET jumlah_kembali = jumlah_kembali + :total,
            jumlah_rusak = jumlah_rusak + :rusak,
            jumlah_hilang = jumlah_hilang + :hilang,
            jumlah_ajukan_kembali = 0
        WHERE id = :detail_id
    ');

    foreach ($toProcess as $ret) {
        $stokKembali = $ret['baik'] + $ret['rusak'];
        if ($stokKembali > 0) {
            $updStok->execute([
                'qty' => $stokKembali,
                'buku_id' => $ret['buku_id'],
            ]);
        }
        $updDet->execute([
            'total' => $ret['total'],
            'rusak' => $ret['rusak'],
            'hilang' => $ret['hilang'],
            'detail_id' => $ret['detail_id'],
        ]);
    }
    $pdo->prepare('UPDATE peminjaman_detail SET jumlah_ajukan_kembali = 0 WHERE peminjaman_id = :id')->execute(['id' => $id]);

    $hariIni = date('Y-m-d');
    $telat = hitung_keterlambatan($pjm['tanggal_jatuh_tempo'], $hariIni, TARIF_DENDA_TELAT);
    $tambahanTelat = $telat['denda'] * $totalProcessedNow;
    $tambahanKondisi = ($totalRusakNow * TARIF_DENDA_RUSAK) + ($totalHilangNow * TARIF_DENDA_HILANG);

    $dendaTelatBaru = (int) ($pjm['denda_telat'] ?? 0) + $tambahanTelat;
    $dendaKondisiBaru = (int) ($pjm['denda_kondisi'] ?? 0) + $tambahanKondisi;
    $dendaTotalBaru = $dendaTelatBaru + $dendaKondisiBaru;
    $sudahBayar = (int) ($pjm['denda_dibayar'] ?? 0);

    $catatanGabung = trim((string) ($pjm['catatan_denda'] ?? ''));
    if ($catatanDendaInput !== '') {
        $catatanGabung = $catatanGabung !== '' ? ($catatanGabung . ' | ' . $catatanDendaInput) : $catatanDendaInput;
    }
    $catatanGabung = function_exists('mb_substr') ? mb_substr($catatanGabung, 0, 255) : substr($catatanGabung, 0, 255);

    if ($dendaTotalBaru <= 0) {
        $statusDenda = 'tidak_ada';
        $dendaDibayarBaru = 0;
        $metodeFinal = null;
        $tglBayarSql = 'NULL';
        $petugasBayarId = null;
    } elseif ($bayarLangsung) {
        $statusDenda = 'lunas';
        $dendaDibayarBaru = $dendaTotalBaru;
        $metodeFinal = $metodeBayar;
        $tglBayarSql = 'NOW()';
        $petugasBayarId = (int) ($user['id'] ?? 0) ?: null;
    } else {
        $statusDenda = ($sudahBayar >= $dendaTotalBaru) ? 'lunas' : 'belum_lunas';
        $dendaDibayarBaru = $sudahBayar;
        $metodeFinal = null;
        $tglBayarSql = 'tanggal_bayar_denda';
        $petugasBayarId = null;
    }

    $statusPjm = $totalRemainingAfter === 0 ? 'dikembalikan' : 'dipinjam';
    $tglKembaliVal = $totalRemainingAfter === 0 ? $hariIni : null;

    if ($bayarLangsung && $dendaTotalBaru > 0) {
        $updPjm = $pdo->prepare("
            UPDATE peminjaman
            SET status = :status,
                tanggal_kembali = COALESCE(:kembali, tanggal_kembali),
                denda = :denda,
                denda_telat = :denda_telat,
                denda_kondisi = :denda_kondisi,
                status_denda = :status_denda,
                denda_dibayar = :denda_dibayar,
                metode_bayar_denda = :metode,
                tanggal_bayar_denda = NOW(),
                petugas_bayar_id = :petugas_bayar,
                catatan_denda = :catatan_denda
            WHERE id = :id
        ");
        $updPjm->execute([
            'status' => $statusPjm,
            'kembali' => $tglKembaliVal,
            'denda' => $dendaTotalBaru,
            'denda_telat' => $dendaTelatBaru,
            'denda_kondisi' => $dendaKondisiBaru,
            'status_denda' => $statusDenda,
            'denda_dibayar' => $dendaDibayarBaru,
            'metode' => $metodeFinal,
            'petugas_bayar' => $petugasBayarId,
            'catatan_denda' => $catatanGabung,
            'id' => $id,
        ]);
    } else {
        $updPjm = $pdo->prepare("
            UPDATE peminjaman
            SET status = :status,
                tanggal_kembali = COALESCE(:kembali, tanggal_kembali),
                denda = :denda,
                denda_telat = :denda_telat,
                denda_kondisi = :denda_kondisi,
                status_denda = :status_denda,
                denda_dibayar = :denda_dibayar,
                catatan_denda = :catatan_denda
            WHERE id = :id
        ");
        $updPjm->execute([
            'status' => $statusPjm,
            'kembali' => $tglKembaliVal,
            'denda' => $dendaTotalBaru,
            'denda_telat' => $dendaTelatBaru,
            'denda_kondisi' => $dendaKondisiBaru,
            'status_denda' => $statusDenda,
            'denda_dibayar' => $dendaDibayarBaru,
            'catatan_denda' => $catatanGabung,
            'id' => $id,
        ]);
    }

    $pdo->commit();

    if ($totalRemainingAfter === 0) {
        header('Location: peminjaman.php?status=kembali&denda=' . $dendaTotalBaru . '&lunas=' . ($statusDenda === 'lunas' ? '1' : '0'), true, 303);
        exit;
    }
    header('Location: peminjaman.php?status=sebagian&kembali=' . $totalProcessedNow . '&sisa=' . $totalRemainingAfter . '&denda=' . $dendaTotalBaru, true, 303);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    header('Location: peminjaman.php?galat=gagal', true, 303);
    exit;
}
