<?php
// Data barang. Semua pengguna boleh melihat; hanya petugas yang boleh tambah/ubah/nonaktifkan/hapus.
// Stok TIDAK diubah manual di sini: stok awal, penerimaan, dan pemakaian dicatat di menu Transaksi.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();
$daftarKategori = ['Kertas', 'Tinta & Toner', 'Alat Tulis', 'Lainnya'];
$errors = [];
$form = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_petugas();
    $aksi = $_POST['aksi'] ?? '';
    $id   = (int) ($_POST['id'] ?? 0);

    if ($aksi === 'toggle') {
        $st = $pdo->prepare('SELECT nama, aktif FROM barang WHERE id = ?');
        $st->execute([$id]);
        $b = $st->fetch();
        if (!$b) {
            flash('error', 'Barang tidak ditemukan.');
        } else {
            $pdo->prepare('UPDATE barang SET aktif = 1 - aktif WHERE id = ?')->execute([$id]);
            flash('success', 'Barang "' . $b['nama'] . '" ' . ((int) $b['aktif'] === 1 ? 'dinonaktifkan' : 'diaktifkan kembali') . '.');
        }
        redirect('barang.php?tampil=semua');
    }

    if ($aksi === 'hapus') {
        try {
            $pdo->prepare('DELETE FROM barang WHERE id = ?')->execute([$id]);
            flash('success', 'Barang dihapus.');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                flash('error', 'Barang ini sudah punya riwayat mutasi, jadi tidak bisa dihapus. Nonaktifkan saja.');
            } else {
                throw $ex;
            }
        }
        redirect('barang.php');
    }

    if ($aksi === 'simpan') {
        $form = [
            'id'           => $id,
            'kode'         => strtoupper(trim($_POST['kode'] ?? '')),
            'nama'         => trim($_POST['nama'] ?? ''),
            'kategori'     => $_POST['kategori'] ?? '',
            'satuan'       => trim($_POST['satuan'] ?? ''),
            'stok_minimum' => $_POST['stok_minimum'] ?? '0',
            'harga_beli'   => trim($_POST['harga_beli'] ?? '0'),
            'harga_jual'   => trim($_POST['harga_jual'] ?? '0'),
        ];

        if ($form['kode'] === '' || strlen($form['kode']) > 20) $errors[] = 'Kode barang wajib diisi (maksimal 20 karakter).';
        if ($form['nama'] === '' || mb_strlen($form['nama']) > 100) $errors[] = 'Nama barang wajib diisi (maksimal 100 karakter).';
        if (!in_array($form['kategori'], $daftarKategori, true)) $errors[] = 'Pilih kategori yang tersedia.';
        if ($form['satuan'] === '' || mb_strlen($form['satuan']) > 20) $errors[] = 'Satuan dasar wajib diisi (maksimal 20 karakter).';
        if (filter_var($form['stok_minimum'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) $errors[] = 'Batas stok minimum harus angka 0 atau lebih.';
        foreach (['harga_beli' => 'Harga beli', 'harga_jual' => 'Harga jual'] as $f => $lbl) {
            if ($form[$f] === '') $form[$f] = '0';
            if (filter_var($form[$f], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2000000000]]) === false) $errors[] = $lbl . ' harus berupa angka rupiah 0 atau lebih (tanpa titik atau koma).';
        }

        if (!$errors) {
            try {
                if ($id > 0) {
                    // Satuan dasar dikunci kalau barang sudah punya mutasi, supaya riwayat tetap konsisten.
                    $st = $pdo->prepare('SELECT COUNT(*) FROM mutasi_stok WHERE barang_id = ?');
                    $st->execute([$id]);
                    if ((int) $st->fetchColumn() > 0) {
                        $st = $pdo->prepare('SELECT satuan FROM barang WHERE id = ?');
                        $st->execute([$id]);
                        $form['satuan'] = $st->fetchColumn() ?: $form['satuan'];
                    }
                    $pdo->prepare('UPDATE barang SET kode=?, nama=?, kategori=?, satuan=?, stok_minimum=?, harga_beli=?, harga_jual=? WHERE id=?')
                        ->execute([$form['kode'], $form['nama'], $form['kategori'], $form['satuan'], (int) $form['stok_minimum'], (int) $form['harga_beli'], (int) $form['harga_jual'], $id]);
                    flash('success', 'Data barang diperbarui.');
                } else {
                    $pdo->prepare('INSERT INTO barang (kode, nama, kategori, satuan, stok_minimum, harga_beli, harga_jual, stok, aktif) VALUES (?,?,?,?,?,?,?,0,1)')
                        ->execute([$form['kode'], $form['nama'], $form['kategori'], $form['satuan'], (int) $form['stok_minimum'], (int) $form['harga_beli'], (int) $form['harga_jual']]);
                    flash('success', 'Barang baru ditambahkan. Lanjutkan dengan mencatat stok awalnya di menu Transaksi > Stok Awal.');
                }
                redirect('barang.php');
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $errors[] = 'Kode barang "' . $form['kode'] . '" sudah dipakai barang lain.';
                } else {
                    throw $ex;
                }
            }
        }
    }
}

/* ---------- Tampilan form tambah/ubah ---------- */
$aksiGet = $_GET['aksi'] ?? '';
if ($form !== null || in_array($aksiGet, ['tambah', 'edit'], true)) {
    require_petugas();
    $terkunci = false;
    if ($form === null) {
        if ($aksiGet === 'edit') {
            $st = $pdo->prepare('SELECT * FROM barang WHERE id = ?');
            $st->execute([(int) ($_GET['id'] ?? 0)]);
            $form = $st->fetch();
            if (!$form) {
                flash('error', 'Barang tidak ditemukan.');
                redirect('barang.php');
            }
        } else {
            $form = ['id' => 0, 'kode' => '', 'nama' => '', 'kategori' => 'Kertas', 'satuan' => '', 'stok_minimum' => 0, 'harga_beli' => 0, 'harga_jual' => 0];
        }
    }
    $edit = (int) $form['id'] > 0;
    if ($edit) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM mutasi_stok WHERE barang_id = ?');
        $st->execute([(int) $form['id']]);
        $terkunci = (int) $st->fetchColumn() > 0;
    }

    layout_start($edit ? 'Ubah Barang' : 'Tambah Barang', 'barang');
    ?>
    <div class="card" style="max-width:640px">
      <?php if ($errors): ?>
        <ul class="errors"><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
        <div class="form-row">
          <div class="field">
            <label for="kode">Kode barang</label>
            <input type="text" id="kode" name="kode" value="<?= e($form['kode']) ?>" maxlength="20" required>
          </div>
          <div class="field">
            <label for="kategori">Kategori</label>
            <select id="kategori" name="kategori">
              <?php foreach ($daftarKategori as $k): ?>
                <option <?= $form['kategori'] === $k ? 'selected' : '' ?>><?= e($k) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="field">
          <label for="nama">Nama barang</label>
          <input type="text" id="nama" name="nama" value="<?= e($form['nama']) ?>" maxlength="100" required>
        </div>
        <div class="form-row">
          <div class="field">
            <label for="satuan">Satuan dasar</label>
            <input type="text" id="satuan" name="satuan" value="<?= e($form['satuan']) ?>" maxlength="20" placeholder="Rim, Botol, Pcs" <?= $terkunci ? 'readonly' : 'required' ?>>
            <div class="hint"><?= $terkunci ? 'Dikunci karena barang sudah punya mutasi.' : 'Semua mutasi barang ini dicatat dalam satuan ini.' ?></div>
          </div>
          <div class="field">
            <label for="stok_minimum">Batas stok minimum</label>
            <input type="number" id="stok_minimum" name="stok_minimum" min="0" value="<?= e($form['stok_minimum']) ?>" required>
            <div class="hint">Barang berstatus kritis jika stok sama dengan atau di bawah angka ini.</div>
          </div>
        </div>
        <div class="form-row">
          <div class="field">
            <label for="harga_beli">Harga beli per satuan (Rp)</label>
            <input type="number" id="harga_beli" name="harga_beli" min="0" step="1" value="<?= e($form['harga_beli'] ?? 0) ?>" placeholder="48000" required>
            <div class="hint">Harga dari supplier. Dipakai menghitung nilai persediaan.</div>
          </div>
          <div class="field">
            <label for="harga_jual">Harga jual per satuan (Rp)</label>
            <input type="number" id="harga_jual" name="harga_jual" min="0" step="1" value="<?= e($form['harga_jual'] ?? 0) ?>" placeholder="55000" required>
            <div class="hint">Harga ke pelanggan. Dipakai untuk nilai jual dan nilai modal pada laporan pemakaian.</div>
          </div>
        </div>
        <?php if ($edit): ?>
          <div class="field">
            <label>Stok tersedia saat ini</label>
            <input type="text" value="<?= angka($form['stok'] ?? 0) ?> <?= e($form['satuan']) ?>" disabled>
            <div class="hint">Stok berubah lewat menu Transaksi, bukan diubah manual.</div>
          </div>
        <?php endif; ?>
        <div class="actions">
          <button class="btn btn-blue" type="submit">Simpan</button>
          <a class="btn btn-light" href="barang.php">Batal</a>
        </div>
      </form>
    </div>
    <?php
    layout_end();
    exit;
}

/* ---------- Tampilan daftar (pencarian dan penyaringan) ---------- */
$q      = trim($_GET['q'] ?? '');
$kat    = $_GET['kategori'] ?? '';
$tampil = $_GET['tampil'] ?? 'aktif';
if (!in_array($tampil, ['aktif', 'kritis', 'nonaktif', 'semua'], true)) $tampil = 'aktif';

$where = [];
$args  = [];
if ($q !== '') {
    $where[] = '(b.nama LIKE ? OR b.kode LIKE ?)';
    $args[] = '%' . $q . '%';
    $args[] = '%' . $q . '%';
}
if (in_array($kat, $daftarKategori, true)) {
    $where[] = 'b.kategori = ?';
    $args[] = $kat;
}
if ($tampil === 'aktif')    $where[] = 'b.aktif = 1';
if ($tampil === 'nonaktif') $where[] = 'b.aktif = 0';
if ($tampil === 'kritis')   $where[] = 'b.aktif = 1 AND b.stok <= b.stok_minimum';

$sql = "SELECT b.*,
               (SELECT COUNT(*) FROM mutasi_stok m WHERE m.barang_id = b.id) AS n_mutasi,
               (SELECT COUNT(*) FROM mutasi_stok m WHERE m.barang_id = b.id AND m.jenis = 'awal') AS ada_awal
          FROM barang b" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY b.kode';
$st = $pdo->prepare($sql);
$st->execute($args);
$rows = $st->fetchAll();
$totalNilai = 0;
foreach ($rows as $b) {
    if ((int) $b['aktif'] === 1) $totalNilai += (int) $b['stok'] * (int) $b['harga_beli'];
}

layout_start('Data Barang', 'barang');
?>
<form class="toolbar" method="get">
  <div class="actions">
    <div class="search search-mobile">
      <?= icon('search', 16) ?>
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau kode barang..." aria-label="Cari barang">
    </div>
    <?php if ($q !== ''): ?>
      <span class="filter-chip">
        <span>Cari: <strong><?= e($q) ?></strong></span>
        <a href="barang.php" title="Hapus pencarian" aria-label="Hapus pencarian">&times;</a>
      </span>
    <?php endif; ?>
    <select name="kategori" style="width:auto" aria-label="Kategori">
      <option value="">Semua kategori</option>
      <?php foreach ($daftarKategori as $k): ?><option <?= $kat === $k ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?>
    </select>
    <select name="tampil" style="width:auto" aria-label="Tampilkan">
      <option value="aktif" <?= $tampil === 'aktif' ? 'selected' : '' ?>>Barang aktif</option>
      <option value="kritis" <?= $tampil === 'kritis' ? 'selected' : '' ?>>Stok kritis</option>
      <option value="nonaktif" <?= $tampil === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
      <option value="semua" <?= $tampil === 'semua' ? 'selected' : '' ?>>Semua</option>
    </select>
    <button class="btn btn-light" type="submit">Terapkan</button>
  </div>
  <?php if (is_petugas()): ?>
    <a class="btn btn-blue" href="barang.php?aksi=tambah"><?= icon('plus', 16) ?> Tambah Barang</a>
  <?php endif; ?>
</form>

<div class="card table-wrap">
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>No</th><th>Kode</th><th>Nama Barang</th><th>Kategori</th>
          <th class="num">Stok</th><th class="num">Minimum</th><th class="num">Harga Beli</th><th class="num">Nilai Stok</th><th>Status</th>
          <?php if (is_petugas()): ?><th>Aksi</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="<?= is_petugas() ? 10 : 9 ?>">
            <div class="empty-state">
              <span class="es-ico"><?= icon('search', 22) ?></span>
              <h3>Tidak ada barang yang cocok</h3>
              <p>Coba kata kunci lain, atau reset filter kategori dan status.</p>
              <div class="actions"><a class="btn btn-light" href="barang.php">Reset filter</a></div>
            </div>
          </td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $i => $b): ?>
          <tr class="<?= (int) $b['aktif'] === 0 ? 'row-off' : '' ?>">
            <td class="num" style="text-align:left;color:var(--muted)"><?= $i + 1 ?></td>
            <td><span class="code-pill"><?= e($b['kode']) ?></span></td>
            <td><strong><?= e($b['nama']) ?></strong></td>
            <td><?= e($b['kategori']) ?></td>
            <td class="num"><strong><?= angka($b['stok']) ?></strong> <span class="unit"><?= e($b['satuan']) ?></span></td>
            <td class="num"><?= angka($b['stok_minimum']) ?> <span class="unit"><?= e($b['satuan']) ?></span></td>
            <td class="num"><?= rupiah($b['harga_beli']) ?></td>
            <td class="num"><b><?= rupiah((int) $b['stok'] * (int) $b['harga_beli']) ?></b></td>
            <td>
              <?php if ((int) $b['aktif'] === 0): ?><span class="badge badge-off">Nonaktif</span>
              <?php elseif ((int) $b['ada_awal'] === 0): ?><span class="badge badge-warn">Belum ada stok awal</span>
              <?php elseif (stok_menipis($b)): ?><span class="badge badge-low">Kritis</span>
              <?php else: ?><span class="badge badge-ok">Aman</span><?php endif; ?>
            </td>
            <?php if (is_petugas()): ?>
              <td>
                <div class="actions">
                  <a class="btn-icon" href="barang.php?aksi=edit&amp;id=<?= (int) $b['id'] ?>" title="Ubah" aria-label="Ubah <?= e($b['nama']) ?>"><?= icon('edit', 15) ?></a>
                  <form method="post" data-confirm="<?= (int) $b['aktif'] === 1 ? 'Nonaktifkan barang ini? Barang tidak akan muncul di form transaksi, tetapi riwayatnya tetap tersimpan.' : 'Aktifkan kembali barang ini?' ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="toggle">
                    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                    <button class="btn btn-light btn-sm" type="submit"><?= (int) $b['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                  </form>
                  <?php if ((int) $b['n_mutasi'] === 0): ?>
                    <form method="post" onsubmit="return confirm('Hapus barang ini?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="hapus">
                      <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                      <button class="btn-icon danger" type="submit" title="Hapus" aria-label="Hapus <?= e($b['nama']) ?>"><?= icon('trash', 15) ?></button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="table-foot">
    <p class="hint" style="margin-bottom:6px"><b>Nilai persediaan (barang aktif pada daftar ini): <?= rupiah($totalNilai) ?></b> &mdash; dihitung dari stok x harga beli.</p>
    <p class="hint">Barang yang sudah punya riwayat mutasi tidak bisa dihapus, hanya dinonaktifkan supaya riwayatnya tetap terbaca.</p>
  </div>
</div>
<?php layout_end();
