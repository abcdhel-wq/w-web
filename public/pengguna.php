<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['admin']);

$notif = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'tambah') {
        $nama = trim($_POST['nama'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $role = $_POST['role'] ?? 'petugas';
        if (!in_array($role, ['admin', 'petugas'], true)) {
            $role = 'petugas';
        }

        if ($nama === '' || !preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            $notif = ['type' => 'danger', 'text' => 'Input tidak valid. Pastikan username (min. 3), email valid, dan sandi minimal 6 karakter.'];
        } else {
            try {
                $stmt = $pdo->prepare('INSERT INTO users (username, nama, email, password_hash, role) VALUES (:u, :n, :e, :h, :r)');
                $stmt->execute([
                    'u' => $username,
                    'n' => $nama,
                    'e' => $email,
                    'h' => password_hash($password, PASSWORD_DEFAULT),
                    'r' => $role,
                ]);
                $notif = ['type' => 'success', 'text' => 'Akun ' . $role . ' baru (' . $username . ') berhasil dibuat.'];
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $notif = ['type' => 'danger', 'text' => 'Gagal menambah akun. Username atau email mungkin sudah digunakan.'];
            }
        }
    } elseif ($action === 'ubah_role') {
        $targetId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $newRole = $_POST['role'] ?? '';
        if (!$targetId || !in_array($newRole, ['admin', 'petugas'], true)) {
            $notif = ['type' => 'danger', 'text' => 'Permintaan ubah peran tidak valid.'];
        } elseif ($targetId === (int) $user['id']) {
            $notif = ['type' => 'danger', 'text' => 'Anda tidak dapat mengubah peran akun Anda sendiri.'];
        } else {
            $upd = $pdo->prepare('UPDATE users SET role = :r WHERE id = :id');
            $upd->execute(['r' => $newRole, 'id' => $targetId]);
            $notif = ['type' => 'success', 'text' => 'Peran pengguna berhasil diperbarui.'];
        }
    } elseif ($action === 'hapus') {
        $targetId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$targetId || $targetId === (int) $user['id']) {
            $notif = ['type' => 'danger', 'text' => 'Anda tidak dapat menghapus akun Anda sendiri.'];
        } else {
            $del = $pdo->prepare('DELETE FROM users WHERE id = :id');
            $del->execute(['id' => $targetId]);
            $notif = ['type' => 'success', 'text' => 'Akun pengguna berhasil dihapus.'];
        }
    }
}

$daftarUsers = $pdo->query('SELECT id, username, nama, email, role, created_at FROM users ORDER BY FIELD(role, "admin", "petugas"), id ASC')->fetchAll();

$pageTitle = 'Kelola Pengguna';
$activeNav = 'pengguna';
$searchAction = 'index.php';
$searchPlaceholder = 'Cari judul atau penulis buku...';
require __DIR__ . '/includes/layout_start.php';
?>

<div class="page-head">
  <div>
    <h1 class="page-title">Kelola Pengguna & Hak Akses</h1>
    <p class="page-subtitle">Khusus Administrator: tambahkan akun petugas/admin dan atur peran pengguna sistem.</p>
  </div>
</div>

<?php if ($notif): ?>
  <div class="alert alert-<?= aman($notif['type']) ?>" role="status"><?= aman($notif['text']) ?></div>
<?php endif; ?>

<section class="dashboard-grid">
  <div class="stack-col">
    <div class="soft-card">
      <div class="card-head">
        <h2 class="card-title">Daftar Akun Terdaftar</h2>
        <span class="badge badge-neutral"><?= count($daftarUsers) ?> akun</span>
      </div>
      <div class="table-wrap">
        <table class="soft-table">
          <thead>
            <tr>
              <th>Pengguna</th>
              <th>Username</th>
              <th>Peran</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($daftarUsers as $u):
                $badgeCls = match ($u['role']) {
                    'admin' => 'badge-danger',
                    'petugas' => 'badge-warning',
                    default => 'badge-success',
                };
                $isSelf = (int) $u['id'] === (int) $user['id'];
            ?>
              <tr>
                <td>
                  <strong><?= aman($u['nama']) ?></strong>
                  <div class="activity-sub"><?= aman($u['email'] ?? '-') ?></div>
                </td>
                <td><code><?= aman($u['username']) ?></code></td>
                <td><span class="badge <?= $badgeCls ?>"><?= aman(ucfirst($u['role'])) ?></span></td>
                <td>
                  <?php if ($isSelf): ?>
                    <span class="badge badge-neutral">Akun Anda</span>
                  <?php else: ?>
                    <div class="btn-group">
                      <form method="post" action="pengguna.php" style="margin:0;display:flex;gap:6px;align-items:center;">
                        <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
                        <input type="hidden" name="action" value="ubah_role">
                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                        <select class="soft-select" name="role" style="min-height:34px;padding:4px 8px;width:auto;font-size:0.78rem;">
                          <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                          <option value="petugas" <?= $u['role'] === 'petugas' ? 'selected' : '' ?>>Petugas</option>
                        </select>
                        <button type="submit" class="btn btn-soft btn-sm">Ubah</button>
                      </form>
                      <form method="post" action="pengguna.php" style="margin:0;" onsubmit="return confirm('Hapus akun <?= aman($u['username']) ?>?')">
                        <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
                        <input type="hidden" name="action" value="hapus">
                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                      </form>
                    </div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="stack-col">
    <div class="soft-card">
      <div class="card-head">
        <h2 class="card-title">Tambah Akun Staf Baru</h2>
      </div>
      <form method="post" action="pengguna.php" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
        <input type="hidden" name="action" value="tambah">

        <div class="form-group full">
          <label class="form-label" for="nama">Nama Lengkap</label>
          <input class="soft-input" id="nama" name="nama" maxlength="100" placeholder="Contoh: Budi Pustakawan" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="username">Username</label>
          <input class="soft-input" id="username" name="username" maxlength="50" placeholder="budi.petugas" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="role">Peran</label>
          <select class="soft-select" id="role" name="role">
            <option value="petugas">Petugas Sirkulasi</option>
            <option value="admin">Administrator</option>
          </select>
        </div>
        <div class="form-group full">
          <label class="form-label" for="email">Email</label>
          <input class="soft-input" id="email" type="email" name="email" maxlength="150" placeholder="budi@perpustakaan.local" required>
        </div>
        <div class="form-group full">
          <label class="form-label" for="password">Kata Sandi</label>
          <input class="soft-input" id="password" type="password" name="password" minlength="6" placeholder="Minimal 6 karakter" required>
        </div>
        <div class="form-group full">
          <button type="submit" class="btn btn-coral" style="width:100%;">Buat Akun Staf</button>
        </div>
      </form>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
