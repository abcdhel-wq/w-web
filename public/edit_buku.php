<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['admin']);

$id = filter_var($_GET['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    exit('ID tidak valid.');
}

$stmt = $pdo->prepare('SELECT id, kode, judul, penulis, penerbit, stok FROM buku WHERE id = :id');
$stmt->execute(['id' => $id]);
$buku = $stmt->fetch();
if (!$buku) {
    http_response_code(404);
    exit('Buku tidak ditemukan.');
}

$galat = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $kode = strtoupper(trim($_POST['kode'] ?? ''));
    $judul = trim($_POST['judul'] ?? '');
    $penulis = trim($_POST['penulis'] ?? '');
    $penerbit = trim($_POST['penerbit'] ?? '');
    $stok = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);
    $buku = ['id' => $id, 'kode' => $kode, 'judul' => $judul, 'penulis' => $penulis, 'penerbit' => $penerbit, 'stok' => (int) $stok];

    if ($kode === '' || strlen($kode) > 20 || $judul === '' || strlen($judul) > 150 || $penulis === ''
        || strlen($penulis) > 100 || $penerbit === '' || strlen($penerbit) > 100 || $stok === false || $stok < 0) {
        $galat = 'Input tidak valid. Periksa data buku.';
    } else {
        try {
            $up = $pdo->prepare('UPDATE buku SET kode=:kode, judul=:judul, penulis=:penulis, penerbit=:penerbit, stok=:stok WHERE id=:id');
            $up->execute(['kode' => $kode, 'judul' => $judul, 'penulis' => $penulis, 'penerbit' => $penerbit, 'stok' => $stok, 'id' => $id]);
            header('Location: index.php?status=diubah', true, 303);
            exit;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $galat = 'Gagal memperbarui. Kode mungkin sudah digunakan.';
        }
    }
}

$pageTitle = 'Edit Buku';
$activeNav = 'dashboard';
require __DIR__ . '/includes/layout_start.php';
?>

<div class="page-head">
  <div>
    <h1 class="page-title">Edit Data Buku</h1>
    <p class="page-subtitle">Perbarui informasi katalog buku perpustakaan.</p>
  </div>
  <a href="index.php" class="btn btn-soft">Kembali ke Katalog</a>
</div>

<?php if ($galat !== ''): ?>
  <div class="alert alert-danger" role="alert"><?= aman($galat) ?></div>
<?php endif; ?>

<section class="soft-card" style="max-width:680px;">
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
    <input type="hidden" name="id" value="<?= (int) $buku['id'] ?>">

    <div class="form-group">
      <label class="form-label" for="kode">Kode Buku</label>
      <input class="soft-input" id="kode" name="kode" maxlength="20" required value="<?= aman($buku['kode']) ?>">
    </div>
    <div class="form-group">
      <label class="form-label" for="stok">Stok</label>
      <input class="soft-input" id="stok" type="number" name="stok" min="0" required value="<?= (int) $buku['stok'] ?>">
    </div>
    <div class="form-group full">
      <label class="form-label" for="judul">Judul Buku</label>
      <input class="soft-input" id="judul" name="judul" maxlength="150" required value="<?= aman($buku['judul']) ?>">
    </div>
    <div class="form-group">
      <label class="form-label" for="penulis">Penulis</label>
      <input class="soft-input" id="penulis" name="penulis" maxlength="100" required value="<?= aman($buku['penulis']) ?>">
    </div>
    <div class="form-group">
      <label class="form-label" for="penerbit">Penerbit</label>
      <input class="soft-input" id="penerbit" name="penerbit" maxlength="100" required value="<?= aman($buku['penerbit']) ?>">
    </div>
    <div class="form-group full btn-group" style="margin-top:6px;">
      <button type="submit" class="btn btn-coral">Simpan Perubahan</button>
      <a href="index.php" class="btn btn-soft">Batal</a>
    </div>
  </form>
</section>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
