<?php
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/auth.php';

$user = require_role(['petugas']);

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    exit('ID peminjaman tidak valid.');
}

$stmt = $pdo->prepare("
    SELECT p.*, a.nama AS nama_anggota, a.email AS email_anggota, ub.nama AS nama_petugas_bayar
    FROM peminjaman p
    JOIN anggota a ON a.id = p.anggota_id
    LEFT JOIN users ub ON ub.id = p.petugas_bayar_id
    WHERE p.id = :id
");
$stmt->execute(['id' => $id]);
$pjm = $stmt->fetch();

if (!$pjm) {
    http_response_code(404);
    exit('Transaksi peminjaman tidak ditemukan.');
}

$detStmt = $pdo->prepare("
    SELECT pd.id, pd.jumlah, pd.jumlah_kembali, pd.jumlah_ajukan_kembali, pd.jumlah_rusak, pd.jumlah_hilang,
           b.kode, b.judul, b.penulis
    FROM peminjaman_detail pd
    JOIN buku b ON b.id = pd.buku_id
    WHERE pd.peminjaman_id = :id
    ORDER BY pd.id ASC
");
$detStmt->execute(['id' => $id]);
$items = $detStmt->fetchAll();

$totalPinjam = array_sum(array_map(fn ($r) => (int) $r['jumlah'], $items));
$totalKembali = array_sum(array_map(fn ($r) => (int) $r['jumlah_kembali'], $items));
$pjm['total_eksemplar'] = $totalPinjam;
$pjm['total_kembali'] = $totalKembali;
$info = status_peminjaman_info($pjm);
$dendaInfo = status_denda_info($pjm);

$galatMap = [
    'jumlah' => 'Jumlah (Baik + Rusak + Hilang) tidak valid atau melebihi sisa buku yang dipinjam.',
    'kosong' => 'Masukkan minimal 1 buku yang diproses pengembaliannya.',
    'nominal_kurang' => 'Nominal pembayaran denda kurang dari sisa denda yang harus dilunasi.',
];
$galat = $galatMap[$_GET['galat'] ?? ''] ?? '';
$statusSukses = ($_GET['status'] ?? '') === 'denda_lunas'
    ? 'Pembayaran denda berhasil divalidasi lunas.'
    : '';

$pageTitle = 'Proses Pengembalian & Denda';
$activeNav = 'peminjaman';
$searchAction = 'peminjaman.php';
$searchPlaceholder = 'Cari transaksi peminjaman...';
require __DIR__ . '/includes/layout_start.php';
?>

<div class="page-head">
  <div>
    <h1 class="page-title">Pengembalian Buku & Validasi Denda</h1>
    <p class="page-subtitle">Transaksi <strong><?= aman($pjm['kode_peminjaman']) ?></strong> · Periksa kondisi fisik buku (Baik / Rusak / Hilang) dan validasi pembayaran denda.</p>
  </div>
  <div class="btn-group">
    <a href="cetak_peminjaman.php?id=<?= (int) $pjm['id'] ?>" class="btn btn-soft">Lihat Tanda Peminjaman</a>
    <a href="peminjaman.php" class="btn btn-soft">Kembali</a>
  </div>
</div>

<?php if ($galat !== ''): ?>
  <div class="alert alert-danger" role="alert"><?= aman($galat) ?></div>
<?php endif; ?>
<?php if ($statusSukses !== ''): ?>
  <div class="alert alert-success" role="status"><?= aman($statusSukses) ?></div>
<?php endif; ?>

<section class="soft-card">
  <div class="card-head">
    <div>
      <h2 class="card-title">Detail Peminjam & Status</h2>
      <p class="page-subtitle"><?= aman($pjm['nama_anggota']) ?> (<?= aman($pjm['email_anggota']) ?>)</p>
    </div>
    <div class="btn-group">
      <span class="badge <?= aman($info['badge']) ?>"><?= aman($info['label']) ?></span>
      <?php if ($dendaInfo['total_denda'] > 0): ?>
        <span class="badge <?= aman($dendaInfo['badge']) ?>">Denda: <?= aman($dendaInfo['label']) ?></span>
      <?php endif; ?>
    </div>
  </div>

  <div class="meta-grid" style="margin-bottom:18px;">
    <div><strong>Tanggal Pinjam:</strong> <?= aman(format_tanggal_id($pjm['tanggal_pinjam'], true)) ?></div>
    <div><strong>Jatuh Tempo:</strong> <?= aman(format_tanggal_id($pjm['tanggal_jatuh_tempo'], true)) ?></div>
    <div><strong>Progress Kembali:</strong> <?= $totalKembali ?> / <?= $totalPinjam ?> buku</div>
    <div>
      <strong>Total Denda Tercatat:</strong>
      <span style="color:<?= $dendaInfo['lunas'] ? 'var(--success)' : 'var(--danger)' ?>;font-weight:700;">
        <?= aman(format_rupiah($dendaInfo['total_denda'])) ?>
      </span>
      <?php if ($dendaInfo['total_denda'] > 0): ?>
        <div class="activity-sub">
          Telat: <?= aman(format_rupiah((int) ($pjm['denda_telat'] ?? 0))) ?> · Rusak/Hilang: <?= aman(format_rupiah((int) ($pjm['denda_kondisi'] ?? 0))) ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($pjm['status'] === 'dikembalikan'): ?>
    <div class="alert alert-success" style="margin-bottom:16px;">
      Seluruh buku pada transaksi ini sudah diproses pada <?= aman(format_tanggal_id($pjm['tanggal_kembali'], true)) ?>.
    </div>

    <div class="table-wrap" style="margin-bottom:16px;">
      <table class="soft-table">
        <thead>
          <tr>
            <th>Kode</th>
            <th>Judul Buku</th>
            <th>Dipinjam</th>
            <th>Kondisi Akhir</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $it):
              $rsk = (int) ($it['jumlah_rusak'] ?? 0);
              $hlg = (int) ($it['jumlah_hilang'] ?? 0);
              $baik = max(0, (int) $it['jumlah_kembali'] - $rsk - $hlg);
          ?>
            <tr>
              <td><span class="catalog-code-badge"><?= aman($it['kode']) ?></span></td>
              <td><strong><?= aman($it['judul']) ?></strong></td>
              <td><?= (int) $it['jumlah'] ?> eks</td>
              <td>
                <?php if ($baik > 0): ?><span class="badge badge-success">Baik: <?= $baik ?></span> <?php endif; ?>
                <?php if ($rsk > 0): ?><span class="badge badge-warning">Rusak: <?= $rsk ?></span> <?php endif; ?>
                <?php if ($hlg > 0): ?><span class="badge badge-danger">Hilang: <?= $hlg ?></span> <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="alert" style="margin-bottom:16px;background:#F6F6F5;color:var(--text-primary);border:1px solid var(--border-soft);">
      <strong>Ketentuan Denda:</strong>
      Keterlambatan <strong><?= aman(format_rupiah(TARIF_DENDA_TELAT)) ?>/hari/buku</strong> ·
      Kerusakan <strong><?= aman(format_rupiah(TARIF_DENDA_RUSAK)) ?>/buku</strong> (stok kembali) ·
      Kehilangan <strong><?= aman(format_rupiah(TARIF_DENDA_HILANG)) ?>/buku</strong> (stok <u>tidak</u> kembali).
    </div>

    <?php if ($pjm['status'] === 'menunggu_pengembalian'): ?>
      <div class="alert alert-danger" style="margin-bottom:16px;background:#FFF0E8;color:#B83A00;border-color:#FDBA74;">
        <strong>Pengajuan Pengembalian Online:</strong> Anggota telah mengajukan pengembalian. Periksa fisik buku lalu masukkan jumlah Baik, Rusak, atau Hilang di bawah sebelum validasi.
      </div>
    <?php endif; ?>

    <form method="post" action="kembalikan_peminjaman.php" id="form-pengembalian" style="display:flex;flex-direction:column;gap:16px;">
      <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
      <input type="hidden" name="id" value="<?= (int) $pjm['id'] ?>">

      <div class="table-wrap">
        <table class="soft-table">
          <thead>
            <tr>
              <th>Kode</th>
              <th>Judul Buku</th>
              <th>Sisa</th>
              <th style="width:110px;">Baik</th>
              <th style="width:110px;">Rusak</th>
              <th style="width:110px;">Hilang</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $it):
                $sisa = max(0, (int) $it['jumlah'] - (int) $it['jumlah_kembali']);
                $ajukan = (int) ($it['jumlah_ajukan_kembali'] ?? 0);
                $defaultVal = ($pjm['status'] === 'menunggu_pengembalian' && $ajukan <= $sisa) ? $ajukan : $sisa;
            ?>
              <tr>
                <td><span class="catalog-code-badge"><?= aman($it['kode']) ?></span></td>
                <td>
                  <strong><?= aman($it['judul']) ?></strong>
                  <div class="activity-sub"><?= aman($it['penulis']) ?> · Pinjam <?= (int) $it['jumlah'] ?> / Kembali <?= (int) $it['jumlah_kembali'] ?></div>
                </td>
                <td>
                  <span class="badge <?= $sisa > 0 ? 'badge-warning' : 'badge-success' ?>">
                    <?= $sisa > 0 ? $sisa . ' eks' : 'Selesai' ?>
                  </span>
                </td>
                <td>
                  <?php if ($sisa > 0): ?>
                    <input class="soft-input js-qty-baik" type="number" name="item_baik[<?= (int) $it['id'] ?>]" min="0" max="<?= $sisa ?>" value="<?= $defaultVal ?>" required>
                  <?php else: ?>
                    <input type="hidden" name="item_baik[<?= (int) $it['id'] ?>]" value="0">
                    <span class="activity-sub">-</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($sisa > 0): ?>
                    <input class="soft-input js-qty-rusak" type="number" name="item_rusak[<?= (int) $it['id'] ?>]" min="0" max="<?= $sisa ?>" value="0" required>
                  <?php else: ?>
                    <input type="hidden" name="item_rusak[<?= (int) $it['id'] ?>]" value="0">
                    <span class="activity-sub">-</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($sisa > 0): ?>
                    <input class="soft-input js-qty-hilang" type="number" name="item_hilang[<?= (int) $it['id'] ?>]" min="0" max="<?= $sisa ?>" value="0" required>
                  <?php else: ?>
                    <input type="hidden" name="item_hilang[<?= (int) $it['id'] ?>]" value="0">
                    <span class="activity-sub">-</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="form-grid cols-2">
        <div class="form-group">
          <label class="form-label" for="catatan_denda">Catatan Kondisi / Denda (Opsional)</label>
          <input class="soft-input" id="catatan_denda" name="catatan_denda" maxlength="255" placeholder="Misal: Sampul sobek, halaman basah, atau buku hilang">
        </div>
        <div class="form-group">
          <label class="form-label">Estimasi Denda Pengembalian Ini</label>
          <div id="estimasi-box" style="padding:11px 14px;border-radius:12px;background:#F6F6F5;border:1px solid var(--border-soft);font-size:0.86rem;">
            <strong id="estimasi-total" style="font-size:1rem;color:var(--text-primary);">Rp 0</strong>
            <div id="estimasi-rincian" class="activity-sub" style="margin-top:2px;">Tidak ada denda tambahan.</div>
          </div>
        </div>
      </div>

      <!-- Opsi langsung validasi pembayaran denda saat pengembalian -->
      <div id="box-bayar-langsung" style="display:none;padding:14px 16px;border-radius:14px;background:#FFF7ED;border:1px solid #FDBA74;">
        <div class="form-grid cols-2" style="align-items:center;">
          <label style="display:flex;align-items:center;gap:10px;font-weight:700;cursor:pointer;">
            <input type="checkbox" name="bayar_sekarang" value="1" id="chk-bayar-sekarang" style="width:18px;height:18px;accent-color:var(--accent);">
            <span>Validasi pembayaran denda lunas sekarang</span>
          </label>
          <div class="form-group" style="margin:0;">
            <select class="soft-select" name="metode_bayar" aria-label="Metode pembayaran denda">
              <option value="Tunai">Metode: Tunai</option>
              <option value="QRIS">Metode: QRIS</option>
              <option value="Transfer">Metode: Transfer Bank</option>
            </select>
          </div>
        </div>
        <div class="activity-sub" style="margin-top:6px;">
          Jika tidak dicentang, denda dicatat sebagai <strong>Belum Lunas</strong> dan anggota diblokir dari peminjaman baru sampai dilunasi.
        </div>
      </div>

      <div class="btn-group" style="justify-content:flex-end;">
        <a href="peminjaman.php" class="btn btn-soft">Batal</a>
        <?php if ($pjm['status'] === 'menunggu_pengembalian'): ?>
          <button type="submit" name="action" value="tolak_kembali" class="btn btn-danger" onclick="return confirm('Tolak pengajuan pengembalian ini? Status akan kembali ke Dipinjam.')">Tolak Pengajuan</button>
        <?php endif; ?>
        <button type="submit" class="btn btn-coral">Validasi & Proses Pengembalian</button>
      </div>
    </form>

    <script>
      (function () {
        var hariTelat = <?= (int) $info['hari_telat'] ?>;
        var tarifTelat = <?= (int) TARIF_DENDA_TELAT ?>;
        var tarifRusak = <?= (int) TARIF_DENDA_RUSAK ?>;
        var tarifHilang = <?= (int) TARIF_DENDA_HILANG ?>;
        var dendaSebelumnya = <?= (int) ($pjm['denda'] ?? 0) ?>;
        var sudahBayar = <?= (int) ($pjm['denda_dibayar'] ?? 0) ?>;

        function fmtRp(n) {
          return 'Rp ' + n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }

        function hitung() {
          var baik = 0, rusak = 0, hilang = 0;
          document.querySelectorAll('.js-qty-baik').forEach(function (el) { baik += Math.max(0, parseInt(el.value || '0', 10)); });
          document.querySelectorAll('.js-qty-rusak').forEach(function (el) { rusak += Math.max(0, parseInt(el.value || '0', 10)); });
          document.querySelectorAll('.js-qty-hilang').forEach(function (el) { hilang += Math.max(0, parseInt(el.value || '0', 10)); });

          var totalProses = baik + rusak + hilang;
          var dTelat = hariTelat * tarifTelat * totalProses;
          var dRusak = rusak * tarifRusak;
          var dHilang = hilang * tarifHilang;
          var totalBaru = dTelat + dRusak + dHilang;
          var totalTagihan = Math.max(0, (dendaSebelumnya + totalBaru) - sudahBayar);

          var elTotal = document.getElementById('estimasi-total');
          var elRinci = document.getElementById('estimasi-rincian');
          var boxBayar = document.getElementById('box-bayar-langsung');
          if (!elTotal || !elRinci) return;

          elTotal.textContent = fmtRp(totalTagihan);
          elTotal.style.color = totalTagihan > 0 ? 'var(--danger)' : 'var(--success)';

          var parts = [];
          if (dTelat > 0) parts.push('Telat ' + hariTelat + ' hr: ' + fmtRp(dTelat));
          if (dRusak > 0) parts.push('Rusak ' + rusak + ' eks: ' + fmtRp(dRusak));
          if (dHilang > 0) parts.push('Hilang ' + hilang + ' eks: ' + fmtRp(dHilang));
          if (dendaSebelumnya > sudahBayar) parts.push('Tunggakan sebelumnya: ' + fmtRp(dendaSebelumnya - sudahBayar));
          elRinci.textContent = parts.length ? parts.join(' · ') : 'Tidak ada denda tambahan.';

          if (boxBayar) {
            boxBayar.style.display = totalTagihan > 0 ? 'block' : 'none';
          }
        }

        document.querySelectorAll('.js-qty-baik, .js-qty-rusak, .js-qty-hilang').forEach(function (el) {
          el.addEventListener('input', hitung);
          el.addEventListener('change', hitung);
        });
        hitung();
      })();
    </script>
  <?php endif; ?>
</section>

<!-- Panel Validasi Pembayaran Denda (muncul bila ada denda tercatat) -->
<?php if ($dendaInfo['total_denda'] > 0): ?>
<section class="soft-card">
  <div class="card-head">
    <div>
      <h2 class="card-title">Validasi Pembayaran Denda</h2>
      <p class="page-subtitle">Status pelunasan denda transaksi <?= aman($pjm['kode_peminjaman']) ?></p>
    </div>
    <span class="badge <?= aman($dendaInfo['badge']) ?>"><?= aman($dendaInfo['label']) ?></span>
  </div>

  <?php if ($dendaInfo['lunas']): ?>
    <div class="alert alert-success" style="margin:0;">
      Denda sebesar <strong><?= aman(format_rupiah($dendaInfo['total_denda'])) ?></strong> telah <strong>LUNAS</strong>
      melalui <strong><?= aman($pjm['metode_bayar_denda'] ?: 'Tunai') ?></strong>
      <?php if (!empty($pjm['tanggal_bayar_denda'])): ?>
        pada <?= aman(date('d/m/Y H:i', strtotime($pjm['tanggal_bayar_denda']))) ?>
      <?php endif; ?>
      <?php if (!empty($pjm['nama_petugas_bayar'])): ?>
        (Divalidasi oleh: <?= aman($pjm['nama_petugas_bayar']) ?>)
      <?php endif; ?>.
      <?php if (!empty($pjm['catatan_denda'])): ?>
        <div style="margin-top:4px;">Catatan: <?= aman($pjm['catatan_denda']) ?></div>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <form method="post" action="bayar_denda.php" class="form-grid cols-3" style="align-items:end;">
      <input type="hidden" name="csrf_token" value="<?= aman(csrf_token()) ?>">
      <input type="hidden" name="id" value="<?= (int) $pjm['id'] ?>">
      <input type="hidden" name="redirect" value="pengembalian">

      <div class="form-group">
        <label class="form-label" for="nominal_bayar">Nominal Diterima (Sisa: <?= aman(format_rupiah($dendaInfo['sisa_bayar'])) ?>)</label>
        <input class="soft-input" id="nominal_bayar" type="number" name="nominal_bayar" min="<?= (int) $dendaInfo['sisa_bayar'] ?>" value="<?= (int) $dendaInfo['sisa_bayar'] ?>" required>
      </div>

      <div class="form-group">
        <label class="form-label" for="metode_bayar_lunas">Metode Pembayaran</label>
        <select class="soft-select" id="metode_bayar_lunas" name="metode_bayar" required>
          <option value="Tunai">Tunai</option>
          <option value="QRIS">QRIS</option>
          <option value="Transfer">Transfer Bank</option>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label" for="catatan_bayar">Catatan Pembayaran (Opsional)</label>
        <input class="soft-input" id="catatan_bayar" name="catatan_denda" maxlength="120" placeholder="Misal: No. referensi transfer / bukti QRIS">
      </div>

      <div style="grid-column:1 / -1;display:flex;justify-content:flex-end;gap:10px;">
        <button type="submit" class="btn btn-coral" onclick="return confirm('Validasi pembayaran denda sebesar <?= aman(format_rupiah($dendaInfo['sisa_bayar'])) ?> sebagai LUNAS?')">
          Validasi Pelunasan Denda
        </button>
      </div>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
