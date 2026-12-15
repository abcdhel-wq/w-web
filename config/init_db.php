<?php

function table_columns(PDO $pdo, string $table): array
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
    return array_column($stmt->fetchAll(), 'Field');
}

function ensure_database_schema(PDO $pdo): void
{
    static $initialized = false;
    if ($initialized) {
        return;
    }
    $initialized = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            nama VARCHAR(100) NOT NULL,
            email VARCHAR(150) NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('admin', 'petugas', 'anggota') NOT NULL DEFAULT 'anggota',
            anggota_id INT NULL,
            must_change_password TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Migrasi kolom users bila berasal dari skema lama
    $userCols = table_columns($pdo, 'users');
    if (!in_array('nama', $userCols, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN nama VARCHAR(100) NOT NULL DEFAULT '' AFTER username");
        if (in_array('nama_lengkap', $userCols, true)) {
            $pdo->exec("UPDATE users SET nama = nama_lengkap WHERE nama = ''");
        } else {
            $pdo->exec("UPDATE users SET nama = username WHERE nama = ''");
        }
    }
    if (in_array('nama_lengkap', $userCols, true)) {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN nama_lengkap VARCHAR(100) NOT NULL DEFAULT ''");
    }
    if (!in_array('email', $userCols, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN email VARCHAR(150) NULL UNIQUE AFTER nama");
        $pdo->exec("UPDATE users SET email = CONCAT(username, '@perpustakaan.local') WHERE email IS NULL OR email = ''");
    }
    if (!in_array('anggota_id', $userCols, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN anggota_id INT NULL AFTER role");
    }
    if (!in_array('must_change_password', $userCols, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER anggota_id");
    }
    $roleInfo = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
    if ($roleInfo && !str_contains((string) ($roleInfo['Type'] ?? ''), "'anggota'")) {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'petugas', 'anggota') NOT NULL DEFAULT 'anggota'");
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS buku (
            id INT AUTO_INCREMENT PRIMARY KEY,
            kode VARCHAR(20) NOT NULL UNIQUE,
            judul VARCHAR(150) NOT NULL,
            penulis VARCHAR(100) NOT NULL,
            penerbit VARCHAR(100) NOT NULL DEFAULT '-',
            stok INT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS anggota (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nama VARCHAR(100) NOT NULL,
            email VARCHAR(150) NOT NULL UNIQUE,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
            denda_telat INT UNSIGNED NOT NULL DEFAULT 0,
            denda_kondisi INT UNSIGNED NOT NULL DEFAULT 0,
            status_denda ENUM('tidak_ada', 'belum_lunas', 'lunas') NOT NULL DEFAULT 'tidak_ada',
            denda_dibayar INT UNSIGNED NOT NULL DEFAULT 0,
            metode_bayar_denda VARCHAR(30) NULL,
            tanggal_bayar_denda DATETIME NULL,
            petugas_bayar_id INT NULL,
            catatan_denda VARCHAR(255) NOT NULL DEFAULT '',
            catatan VARCHAR(255) NOT NULL DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_peminjaman_anggota FOREIGN KEY (anggota_id) REFERENCES anggota(id) ON DELETE RESTRICT,
            CONSTRAINT fk_peminjaman_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Migrasi kolom peminjaman bila berasal dari skema lama
    $pjmCols = table_columns($pdo, 'peminjaman');
    if (!in_array('user_id', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman ADD COLUMN user_id INT NULL AFTER anggota_id");
        if (in_array('petugas_id', $pjmCols, true)) {
            $pdo->exec("UPDATE peminjaman SET user_id = petugas_id WHERE user_id IS NULL");
        }
    }
    if (!in_array('denda', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman ADD COLUMN denda INT UNSIGNED NOT NULL DEFAULT 0 AFTER status");
    }
    if (!in_array('denda_telat', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman ADD COLUMN denda_telat INT UNSIGNED NOT NULL DEFAULT 0 AFTER denda");
        $pdo->exec("UPDATE peminjaman SET denda_telat = denda WHERE denda > 0 AND denda_telat = 0");
    }
    if (!in_array('denda_kondisi', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman ADD COLUMN denda_kondisi INT UNSIGNED NOT NULL DEFAULT 0 AFTER denda_telat");
    }
    if (!in_array('status_denda', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman ADD COLUMN status_denda ENUM('tidak_ada', 'belum_lunas', 'lunas') NOT NULL DEFAULT 'tidak_ada' AFTER denda_kondisi");
        $pdo->exec("UPDATE peminjaman SET status_denda = 'belum_lunas' WHERE denda > 0 AND status_denda = 'tidak_ada'");
    }
    if (!in_array('denda_dibayar', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman ADD COLUMN denda_dibayar INT UNSIGNED NOT NULL DEFAULT 0 AFTER status_denda");
    }
    if (!in_array('metode_bayar_denda', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman ADD COLUMN metode_bayar_denda VARCHAR(30) NULL AFTER denda_dibayar");
    }
    if (!in_array('tanggal_bayar_denda', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman ADD COLUMN tanggal_bayar_denda DATETIME NULL AFTER metode_bayar_denda");
    }
    if (!in_array('petugas_bayar_id', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman ADD COLUMN petugas_bayar_id INT NULL AFTER tanggal_bayar_denda");
    }
    if (!in_array('catatan_denda', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman ADD COLUMN catatan_denda VARCHAR(255) NOT NULL DEFAULT '' AFTER petugas_bayar_id");
    }
    if (in_array('buku_id', $pjmCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman MODIFY COLUMN buku_id INT NULL DEFAULT NULL");
    }
    $statusInfo = $pdo->query("SHOW COLUMNS FROM peminjaman LIKE 'status'")->fetch();
    if ($statusInfo && !str_contains((string) ($statusInfo['Type'] ?? ''), "'menunggu_persetujuan'")) {
        $pdo->exec("ALTER TABLE peminjaman MODIFY COLUMN status ENUM('menunggu_persetujuan', 'dipinjam', 'menunggu_pengembalian', 'dikembalikan', 'ditolak') NOT NULL DEFAULT 'dipinjam'");
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS peminjaman_detail (
            id INT AUTO_INCREMENT PRIMARY KEY,
            peminjaman_id INT NOT NULL,
            buku_id INT NOT NULL,
            jumlah INT UNSIGNED NOT NULL DEFAULT 1,
            jumlah_kembali INT UNSIGNED NOT NULL DEFAULT 0,
            jumlah_ajukan_kembali INT UNSIGNED NOT NULL DEFAULT 0,
            jumlah_rusak INT UNSIGNED NOT NULL DEFAULT 0,
            jumlah_hilang INT UNSIGNED NOT NULL DEFAULT 0,
            CONSTRAINT fk_detail_peminjaman FOREIGN KEY (peminjaman_id) REFERENCES peminjaman(id) ON DELETE CASCADE,
            CONSTRAINT fk_detail_buku FOREIGN KEY (buku_id) REFERENCES buku(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Migrasi kolom peminjaman_detail bila berasal dari skema lama
    $detCols = table_columns($pdo, 'peminjaman_detail');
    if (!in_array('jumlah_kembali', $detCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman_detail ADD COLUMN jumlah_kembali INT UNSIGNED NOT NULL DEFAULT 0 AFTER jumlah");
        // Sinkronkan transaksi yang sudah dikembalikan penuh sebelumnya
        $pdo->exec("
            UPDATE peminjaman_detail pd
            JOIN peminjaman p ON p.id = pd.peminjaman_id
            SET pd.jumlah_kembali = pd.jumlah
            WHERE p.status = 'dikembalikan'
        ");
    }
    if (!in_array('jumlah_ajukan_kembali', $detCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman_detail ADD COLUMN jumlah_ajukan_kembali INT UNSIGNED NOT NULL DEFAULT 0 AFTER jumlah_kembali");
    }
    if (!in_array('jumlah_rusak', $detCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman_detail ADD COLUMN jumlah_rusak INT UNSIGNED NOT NULL DEFAULT 0 AFTER jumlah_ajukan_kembali");
    }
    if (!in_array('jumlah_hilang', $detCols, true)) {
        $pdo->exec("ALTER TABLE peminjaman_detail ADD COLUMN jumlah_hilang INT UNSIGNED NOT NULL DEFAULT 0 AFTER jumlah_rusak");
    }

    // Seed akun admin & petugas default bila tabel users masih kosong
    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount === 0) {
        $stmtUser = $pdo->prepare('INSERT INTO users (username, nama, email, password_hash, role) VALUES (:username, :nama, :email, :password_hash, :role)');
        $stmtUser->execute([
            'username' => 'admin',
            'nama' => 'Admin Perpustakaan',
            'email' => 'admin@perpustakaan.local',
            'password_hash' => password_hash('admin123', PASSWORD_DEFAULT),
            'role' => 'admin',
        ]);
        $stmtUser->execute([
            'username' => 'petugas',
            'nama' => 'Siti Petugas',
            'email' => 'petugas@perpustakaan.local',
            'password_hash' => password_hash('petugas123', PASSWORD_DEFAULT),
            'role' => 'petugas',
        ]);
    }
}
