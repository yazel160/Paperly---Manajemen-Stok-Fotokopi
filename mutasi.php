<?php
// Riwayat mutasi stok: bisa disaring menurut barang, jenis mutasi, dan periode. Dibuka petugas maupun pemilik.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();

$barangId = (int) ($_GET['barang'] ?? 0);
$jenis    = $_GET['jenis'] ?? '';
$dariRaw  = trim($_GET['dari'] ?? '');
$sampaiRaw = trim($_GET['sampai'] ?? '');
$q        = trim($_GET['q'] ?? '');
$dari     = tanggal_valid($dariRaw) ? $dariRaw : '';
$sampai   = tanggal_valid($sampaiRaw) ? $sampaiRaw : '';
$dariTampil = $dari;
$sampaiTampil = $sampai;
$errorFilter = '';
if ($dariRaw !== '' && !tanggal_valid($dariRaw)) {
    $errorFilter = 'Tanggal "Dari" tidak valid. Filter tanggal diabaikan.';
}
if ($sampaiRaw !== '' && !tanggal_valid($sampaiRaw)) {
    $errorFilter = trim($errorFilter . ' Tanggal "Sampai" tidak valid. Filter tanggal diabaikan.');
}
if ($dari !== '' && $sampai !== '' && $dari > $sampai) {
    $errorFilter = 'Tanggal "Dari" tidak boleh setelah tanggal "Sampai". Filter tanggal diabaikan.';
    $dari = '';
    $sampai = '';
}
if ($errorFilter !== '') {
    // Tampilkan isian asli agar pengguna bisa memperbaiki, tapi jangan pakai filternya.
    $dariTampil = $dariRaw;
    $sampaiTampil = $sampaiRaw;
}
if (!in_array($jenis, ['awal', 'masuk', 'keluar'], true)) $jenis = '';

$where = [];
$args  = [];
if ($barangId > 0)  { $where[] = 'm.barang_id = ?'; $args[] = $barangId; }
if ($jenis !== '')  { $where[] = 'm.jenis = ?';     $args[] = $jenis; }
if ($dari !== '')   { $where[] = 'm.tanggal >= ?';  $args[] = $dari; }
if ($sampai !== '') { $where[] = 'm.tanggal <= ?';  $args[] = $sampai; }
if ($q !== '')      { $where[] = '(b.nama LIKE ? OR b.kode LIKE ? OR m.catatan LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }

$batas = 300;
$st = $pdo->prepare(
    'SELECT m.tanggal, m.jenis, m.jumlah, m.catatan,
            b.kode, b.nama AS barang, b.satuan, s.nama AS supplier, u.nama AS petugas
       FROM mutasi_stok m
       JOIN barang b ON b.id = m.barang_id
       LEFT JOIN supplier s ON s.id = m.supplier_id
       LEFT JOIN users u ON u.id = m.user_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY m.tanggal DESC, m.id DESC LIMIT ' . $batas
);
$st->execute($args);
$rows = $st->fetchAll();

$daftarBarang = $pdo->query('SELECT id, kode, nama FROM barang ORDER BY kode')->fetchAll();

layout_start('Riwayat Mutasi', 'mutasi');
?>
<form class="card no-print" method="get" data-rentang style="margin-bottom:16px">
  <?php if ($errorFilter !== ''): ?>
    <div class="alert alert-warning" role="alert" style="margin:0 0 14px"><?= icon('alert', 18) ?><span><?= e($errorFilter) ?></span></div>
  <?php endif; ?>
  <div class="form-row">
    <div class="field" style="margin:0">
      <label for="q">Cari</label>
      <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama, kode, atau catatan">
    </div>
    <div class="field" style="margin:0">
      <label for="barang">Barang</label>
      <select id="barang" name="barang">
        <option value="0">Semua barang</option>
        <?php foreach ($daftarBarang as $b): ?>
          <option value="<?= (int) $b['id'] ?>" <?= $barangId === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['kode']) ?> - <?= e($b['nama']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="margin:0">
      <label for="jenis">Jenis mutasi</label>
      <select id="jenis" name="jenis">
        <option value="">Semua jenis</option>
        <?php foreach (['awal', 'masuk', 'keluar'] as $j): ?>
          <option value="<?= $j ?>" <?= $jenis === $j ? 'selected' : '' ?>><?= e(label_jenis($j)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="margin:0">
      <label for="dari">Dari tanggal</label>
      <input type="date" id="dari" name="dari" value="<?= e($dariTampil) ?>">
    </div>
    <div class="field" style="margin:0">
      <label for="sampai">Sampai tanggal</label>
      <input type="date" id="sampai" name="sampai" value="<?= e($sampaiTampil) ?>">
    </div>
  </div>
  <div class="actions" style="margin-top:14px">
    <button class="btn btn-blue" type="submit">Terapkan</button>
    <a class="btn btn-light" href="mutasi.php">Reset</a>
  </div>
</form>

<div class="card table-wrap">
  <div class="card-head">
    <h2>Daftar Mutasi</h2>
    <span class="hint" style="margin:0"><?= angka(count($rows)) ?> mutasi ditampilkan</span>
  </div>
  <div class="table-scroll">
    <table>
      <thead>
        <tr><th>Tanggal</th><th>Jenis</th><th>Barang</th><th class="num">Jumlah</th><th>Supplier</th><th>Petugas</th><th>Catatan</th></tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?><tr><td colspan="7" class="empty">Tidak ada mutasi yang cocok.</td></tr><?php endif; ?>
        <?php foreach ($rows as $t):
            $badge = $t['jenis'] === 'keluar' ? 'badge-out' : ($t['jenis'] === 'awal' ? 'badge-awal' : 'badge-in'); ?>
          <tr>
            <td><?= e(tgl($t['tanggal'])) ?></td>
            <td><span class="badge <?= $badge ?>"><?= e(label_jenis($t['jenis'])) ?></span></td>
            <td><span class="code-pill"><?= e($t['kode']) ?></span> <strong><?= e($t['barang']) ?></strong></td>
            <td class="num <?= $t['jenis'] === 'keluar' ? 'num-out' : 'num-in' ?>"><?= $t['jenis'] === 'keluar' ? '-' : '+' ?><?= angka($t['jumlah']) ?> <?= e($t['satuan']) ?></td>
            <td><?= e($t['supplier'] ?? '-') ?></td>
            <td><?= e($t['petugas'] ?? '-') ?></td>
            <td class="wrap"><?= e($t['catatan'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if (count($rows) >= $batas): ?>
    <div class="table-foot">
      <p class="hint">Menampilkan <?= $batas ?> mutasi terbaru. Persempit dengan filter untuk melihat yang lain.</p>
    </div>
  <?php endif; ?>
</div>
<?php layout_end();
