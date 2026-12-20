<?php
// Data supplier (opsional dipilih saat penerimaan). Hanya petugas yang mengelola.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_petugas();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $nama    = trim($_POST['nama'] ?? '');
        $telepon = trim($_POST['telepon'] ?? '');
        $alamat  = trim($_POST['alamat'] ?? '');
        if ($nama === '' || mb_strlen($nama) > 100 || mb_strlen($telepon) > 30 || mb_strlen($alamat) > 200) {
            flash('error', 'Nama supplier wajib diisi (maksimal 100 karakter); telepon maksimal 30 dan alamat maksimal 200 karakter.');
        } else {
            $pdo->prepare('INSERT INTO supplier (nama, telepon, alamat) VALUES (?,?,?)')
                ->execute([$nama, $telepon !== '' ? $telepon : null, $alamat !== '' ? $alamat : null]);
            flash('success', 'Supplier ditambahkan.');
        }
    } elseif ($aksi === 'hapus') {
        try {
            $pdo->prepare('DELETE FROM supplier WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Supplier dihapus.');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                flash('error', 'Supplier ini sudah tercatat di transaksi barang masuk, jadi tidak bisa dihapus.');
            } else {
                throw $ex;
            }
        }
    }
    redirect('supplier.php');
}

$rows = $pdo->query('SELECT id, nama, telepon, alamat FROM supplier ORDER BY nama')->fetchAll();

layout_start('Supplier', 'supplier');
?>
<div class="grid cols-split">
  <div class="card table-wrap">
    <div class="card-head">
      <h2>Daftar Supplier</h2>
    </div>
    <div class="table-scroll">
      <table>
        <thead>
          <tr><th>No</th><th>Nama</th><th>Telepon</th><th>Alamat</th><?php if (is_petugas()): ?><th>Aksi</th><?php endif; ?></tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?><tr><td colspan="<?= is_petugas() ? 5 : 4 ?>" class="empty">Belum ada supplier.</td></tr><?php endif; ?>
          <?php foreach ($rows as $i => $s): ?>
            <tr>
              <td style="color:var(--muted)"><?= $i + 1 ?></td>
              <td><strong><?= e($s['nama']) ?></strong></td>
              <td><?= e($s['telepon'] ?? '-') ?></td>
              <td class="wrap"><?= e($s['alamat'] ?? '-') ?></td>
              <?php if (is_petugas()): ?>
                <td>
                  <form method="post" data-confirm="Hapus supplier <?= e($s['nama']) ?>? Supplier yang sudah dipakai transaksi tidak bisa dihapus.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                    <button class="btn-icon danger" type="submit" title="Hapus" aria-label="Hapus <?= e($s['nama']) ?>"><?= icon('trash', 15) ?></button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if (is_petugas()): ?>
    <div class="card">
      <h2>Tambah Supplier</h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="tambah">
        <div class="field"><label for="nama">Nama supplier</label><input type="text" id="nama" name="nama" maxlength="100" placeholder="Nama toko atau distributor" required></div>
        <div class="field"><label for="telepon">Telepon</label><input type="text" id="telepon" name="telepon" maxlength="30" placeholder="Opsional"></div>
        <div class="field"><label for="alamat">Alamat</label><input type="text" id="alamat" name="alamat" maxlength="200" placeholder="Opsional"></div>
        <button class="btn btn-blue" type="submit"><?= icon('plus', 16) ?> Simpan Supplier</button>
      </form>
    </div>
  <?php endif; ?>
</div>
<?php layout_end();
