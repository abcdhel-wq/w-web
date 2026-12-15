<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/auth.php';

require_role(['admin']);
verify_csrf();

$kode = strtoupper(trim($_POST['kode'] ?? ''));
$judul = trim($_POST['judul'] ?? '');
$penulis = trim($_POST['penulis'] ?? '');
$penerbit = trim($_POST['penerbit'] ?? '');
$stok = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);

if ($kode === '' || strlen($kode) > 20 || $judul === '' || strlen($judul) > 150 || $penulis === ''
    || strlen($penulis) > 100 || $penerbit === '' || strlen($penerbit) > 100 || $stok === false || $stok < 0) {
    header('Location: index.php?galat=input', true, 303);
    exit;
}

try {
    $stmt = $pdo->prepare('INSERT INTO buku (kode, judul, penulis, penerbit, stok) VALUES (:kode, :judul, :penulis, :penerbit, :stok)');
    $stmt->execute(['kode' => $kode, 'judul' => $judul, 'penulis' => $penulis, 'penerbit' => $penerbit, 'stok' => $stok]);
    header('Location: index.php?status=sukses', true, 303);
    exit;
} catch (PDOException $e) {
    error_log($e->getMessage());
    header('Location: index.php?galat=input', true, 303);
    exit;
}
