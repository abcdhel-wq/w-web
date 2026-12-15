<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(bool $allowPasswordChangePage = false): array
{
    $user = current_user();
    if (!$user) {
        $next = basename($_SERVER['PHP_SELF'] ?? 'index.php');
        $query = $_SERVER['QUERY_STRING'] ?? '';
        if ($query !== '') {
            $next .= '?' . $query;
        }
        header('Location: login.php?next=' . urlencode($next), true, 303);
        exit;
    }

    if (!$allowPasswordChangePage && !empty($user['must_change_password'])) {
        header('Location: ganti_password.php', true, 303);
        exit;
    }

    return $user;
}

function has_role(array $allowedRoles, ?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!$u) {
        return false;
    }
    return in_array($u['role'] ?? '', $allowedRoles, true);
}

function require_role(array $allowedRoles): array
{
    $user = require_login();
    if (!has_role($allowedRoles, $user)) {
        http_response_code(403);
        $label = htmlspecialchars(implode(', ', $allowedRoles), ENT_QUOTES, 'UTF-8');
        exit('<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Akses Ditolak</title><link rel="stylesheet" href="assets/style.css"></head><body class="login-body"><div class="soft-card" style="max-width:460px;text-align:center;"><h1 style="margin:0 0 8px;">Akses Ditolak (403)</h1><p style="color:var(--text-secondary);margin:0 0 18px;">Halaman atau tindakan ini hanya tersedia untuk peran: <strong>' . $label . '</strong>.</p><a href="index.php" class="btn btn-coral">Kembali ke Dashboard</a></div></body></html>');
    }
    return $user;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($token) || $expected === '' || !hash_equals($expected, $token)) {
        http_response_code(403);
        exit('Token keamanan tidak valid. Silakan muat ulang halaman.');
    }
}

function attempt_login(PDO $pdo, string $identity, string $password, ?string $expectedRole = null): array
{
    $stmt = $pdo->prepare('SELECT id, username, nama, email, password_hash, role, anggota_id, must_change_password FROM users WHERE username = :id1 OR email = :id2 LIMIT 1');
    $stmt->execute([
        'id1' => $identity,
        'id2' => $identity,
    ]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        return ['ok' => false, 'error' => 'Username/email atau kata sandi salah.'];
    }

    if ($expectedRole !== null && $user['role'] !== $expectedRole) {
        $namaPeran = match ($user['role']) {
            'admin' => 'Administrator',
            'petugas' => 'Petugas Sirkulasi',
            default => 'Anggota',
        };
        return ['ok' => false, 'error' => 'Akun ini terdaftar sebagai ' . $namaPeran . '. Silakan masuk melalui form Login ' . $namaPeran . '.'];
    }

    session_regenerate_id(true);
    $safeUser = [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'nama' => $user['nama'],
        'email' => $user['email'],
        'role' => $user['role'],
        'anggota_id' => $user['anggota_id'] !== null ? (int) $user['anggota_id'] : null,
        'must_change_password' => (int) ($user['must_change_password'] ?? 0) === 1,
    ];
    $_SESSION['user'] = $safeUser;
    csrf_token();
    return ['ok' => true, 'user' => $safeUser];
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}
