<?php

$host = '127.0.0.1';          // alamat server MySQL 
$port = '3306';               // port bawaan MySQL
$db   = 'perpustakaan_web';   // nama database yang diimpor dari sql/perpustakaan.sql
$user = 'root';               // username bawaan XAMPP
$pass = '';                   // password bawaan XAMPP kosong

// DSN = teks alamat lengkap yang dibutuhkan PDO untuk terhubung
$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";

try {
    // $pdo = objek koneksi, dipakai semua halaman untuk menjalankan query
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,            // error query dilempar sebagai exception
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // hasil query berupa array ['kolom' => nilai]
        PDO::ATTR_EMULATE_PREPARES => false,                    // pakai prepared statement asli (lebih aman)
    ]);
    require_once __DIR__ . '/init_db.php';
    ensure_database_schema($pdo);
} catch (PDOException $e) {
    error_log($e->getMessage());                // detail error disimpan di log, tidak ditampilkan ke pengunjung
    http_response_code(500);
    exit('Koneksi database tidak tersedia.');
}
