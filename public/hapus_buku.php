<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/auth.php';

require_role(['admin']);
verify_csrf();

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    exit('ID tidak valid.');
}

try {
    $stmt = $pdo->prepare('DELETE FROM buku WHERE id = :id');
    $stmt->execute(['id' => $id]);
    header('Location: index.php?status=dihapus', true, 303);
    exit;
} catch (PDOException $e) {
    error_log($e->getMessage());
    if ($e->getCode() === '23000') {
        header('Location: index.php?galat=terpakai', true, 303);
        exit;
    }
    http_response_code(500);
    exit('Gagal menghapus buku.');
}
