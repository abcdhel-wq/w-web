CREATE DATABASE IF NOT EXISTS perpustakaan_web
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE perpustakaan_web;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  nama VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin', 'petugas', 'anggota') NOT NULL DEFAULT 'anggota',
  anggota_id INT NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS buku (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(20) NOT NULL UNIQUE,
  judul VARCHAR(150) NOT NULL,
  penulis VARCHAR(100) NOT NULL,
  penerbit VARCHAR(100) NOT NULL DEFAULT '-',
  stok INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS anggota (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS peminjaman (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kode_peminjaman VARCHAR(30) NOT NULL UNIQUE,
  anggota_id INT NOT NULL,
  user_id INT NULL,
  tanggal_pinjam DATE NOT NULL,
  tanggal_jatuh_tempo DATE NOT NULL,
  tanggal_kembali DATE NULL,
  status ENUM('menunggu_persetujuan', 'dipinjam', 'menunggu_pengembalian', 'dikembalikan', 'ditolak') NOT NULL DEFAULT 'dipinjam',
  denda INT UNSIGNED NOT NULL DEFAULT 0,
  catatan VARCHAR(255) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_peminjaman_anggota FOREIGN KEY (anggota_id) REFERENCES anggota(id) ON DELETE RESTRICT,
  CONSTRAINT fk_peminjaman_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS peminjaman_detail (
  id INT AUTO_INCREMENT PRIMARY KEY,
  peminjaman_id INT NOT NULL,
  buku_id INT NOT NULL,
  jumlah INT UNSIGNED NOT NULL DEFAULT 1,
  jumlah_kembali INT UNSIGNED NOT NULL DEFAULT 0,
  jumlah_ajukan_kembali INT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_detail_peminjaman FOREIGN KEY (peminjaman_id) REFERENCES peminjaman(id) ON DELETE CASCADE,
  CONSTRAINT fk_detail_buku FOREIGN KEY (buku_id) REFERENCES buku(id) ON DELETE RESTRICT
);

-- Data awal agar aplikasi langsung bisa diuji
INSERT IGNORE INTO buku (kode, judul, penulis, penerbit, stok) VALUES
  ('BK001', 'Pemrograman Web dengan PHP', 'Budi Santoso', 'Informatika', 5),
  ('BK002', 'Basis Data MySQL', 'Siti Aminah', 'Andi Offset', 3),
  ('BK003', 'Dasar-Dasar HTML dan CSS', 'Andi Pratama', 'Elex Media', 7),
  ('BK004', 'Algoritma & Struktur Data', 'Rinaldi Munir', 'Informatika', 4),
  ('BK005', 'Desain UI/UX Modern', 'Dewi Lestari', 'Gramedia', 6);

INSERT IGNORE INTO anggota (nama, email) VALUES
  ('Fals Fadel', 'fadel@example.com'),
  ('Dedi Kurniawan', 'dedi@example.com'),
  ('Sari Wulandari', 'sari@example.com');
