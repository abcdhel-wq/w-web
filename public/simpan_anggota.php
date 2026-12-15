<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/auth.php';

require_role(['petugas']);
verify_csrf();

$nama = trim($_POST['nama'] ?? '');
$email = trim($_POST['email'] ?? '');
$username = trim($_POST['username'] ?? '');
$password = (string) ($_POST['password'] ?? '');

if ($nama === '' || $email === '' || $username === '' || $password === '' || strlen($nama) > 100) {
    header('Location: tambah_anggota.php?galat=kosong', true, 303);
    exit;
}
if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: tambah_anggota.php?galat=email', true, 303);
    exit;
}
if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
    header('Location: tambah_anggota.php?galat=username', true, 303);
    exit;
}
if (strlen($password) < 6) {
    header('Location: tambah_anggota.php?galat=password', true, 303);
    exit;
}

try {
    $pdo->beginTransaction();

    $cekDup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :u OR email = :e');
    $cekDup->execute(['u' => $username, 'e' => $email]);
    if ((int) $cekDup->fetchColumn() > 0) {
        $pdo->rollBack();
        header('Location: tambah_anggota.php?galat=duplikat', true, 303);
        exit;
    }

    $stmt = $pdo->prepare('INSERT INTO anggota (nama, email) VALUES (:nama, :email)');
    $stmt->execute(['nama' => $nama, 'email' => $email]);
    $anggotaId = (int) $pdo->lastInsertId();

    $stmtUser = $pdo->prepare("
        INSERT INTO users (username, nama, email, password_hash, role, anggota_id, must_change_password)
        VALUES (:u, :n, :e, :h, 'anggota', :aid, 1)
    ");
    $stmtUser->execute([
        'u' => $username,
        'n' => $nama,
        'e' => $email,
        'h' => password_hash($password, PASSWORD_DEFAULT),
        'aid' => $anggotaId,
    ]);

    $pdo->commit();
    header('Location: anggota.php?status=sukses', true, 303);
    exit;
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000') {
        header('Location: tambah_anggota.php?galat=duplikat', true, 303);
        exit;
    }
    error_log($e->getMessage());
    http_response_code(500);
    exit('Gagal menyimpan anggota.');
}
