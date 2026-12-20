<?php
/*
 * Dua laporan manajerial (khusus pemilik, bisa dicetak lewat tombol Cetak):
 *   1. Persediaan dan mutasi per periode : saldo awal periode, penerimaan, pengeluaran, saldo akhir
 *   2. Pemakaian barang dan stok kritis  : pemakaian selama periode + saldo untuk prioritas pembelian
 * Nilai rupiah penerimaan/pemakaian memakai harga snapshot saat transaksi dicatat,
 * sehingga laporan lama tidak berubah ketika harga master barang diperbarui.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_pemilik();

$pdo = db();
$daftarKategori = ['Kertas', 'Tinta & Toner', 'Alat Tulis', 'Lainnya'];

$jenis = ($_GET['jenis'] ?? 'persediaan') === 'pemakaian' ? 'pemakaian' : 'persediaan';

// Validasi periode: jangan menukar atau mengabaikan tanggal secara diam-diam.
$dariInput   = trim($_GET['dari'] ?? '');
$sampaiInput = trim($_GET['sampai'] ?? '');
$dariDefault   = date('Y-m-01');
$sampaiDefault = date('Y-m-d');
$dari   = $dariInput !== '' ? $dariInput : $dariDefault;
$sampai = $sampaiInput !== '' ? $sampaiInput : $sampaiDefault;
$errorFilter = '';

if (!tanggal_valid($dari)) {
    $errorFilter = 'Tanggal "Dari" tidak valid, jadi laporan memakai awal bulan ini.';
    $dari = $dariDefault;
}
if (!tanggal_valid($sampai)) {
    $errorFilter = trim($errorFilter . ' Tanggal "Sampai" tidak valid, jadi laporan memakai tanggal hari ini.');
    $sampai = $sampaiDefault;
}
if ($dari > $sampai) {
    $errorFilter = 'Tanggal "Dari" tidak boleh setelah tanggal "Sampai". Laporan ditampilkan untuk bulan ini.';
    $dari = $dariDefault;
    $sampai = $sampaiDefault;
}

$kat = $_GET['kategori'] ?? '';
if (!in_array($kat, $daftarKategori, true)) $kat = '';
$semua = ($_GET['semua'] ?? '') === '1';
$filterKat = $kat !== '' ? ' WHERE b.kategori = ?' : '';

// Harga snapshot tersedia setelah migrasi; database lama tetap memakai harga master.
$pakaiSnapshot = mutasi_punya_harga($pdo);
$hargaBeli = $pakaiSnapshot ? 'COALESCE(m.harga_beli, b.harga_beli)' : 'b.harga_beli';
$hargaJual = $pakaiSnapshot ? 'COALESCE(m.harga_jual, b.harga_jual)' : 'b.harga_jual';
$ketHarga = $pakaiSnapshot
    ? 'nilai barang masuk dan keluar memakai harga saat transaksi dicatat'
    : 'nilai barang masuk dan keluar memakai harga master saat laporan dibuka (jalankan <code>migrasi_harga_transaksi.sql</code> agar laporan lama tidak berubah)';

if ($jenis === 'persediaan') {
    // Saldo awal periode = seluruh mutasi SEBELUM tanggal "dari" (termasuk periode sebelumnya).
    // Penerimaan periode ikut menghitung stok awal yang dicatat di dalam periode.
    $st = $pdo->prepare(
        "SELECT b.kode, b.nama, b.satuan, b.aktif, b.harga_beli, b.harga_jual,
                COALESCE(SUM(CASE WHEN m.tanggal < ? THEN (CASE WHEN m.jenis = 'keluar' THEN -m.jumlah ELSE m.jumlah END) END), 0) AS saldo_awal,
                COALESCE(SUM(CASE WHEN m.tanggal BETWEEN ? AND ? AND m.jenis IN ('awal','masuk') THEN m.jumlah END), 0) AS penerimaan,
                COALESCE(SUM(CASE WHEN m.tanggal BETWEEN ? AND ? AND m.jenis IN ('awal','masuk') THEN m.jumlah * $hargaBeli END), 0) AS nilai_terima,
                COALESCE(SUM(CASE WHEN m.tanggal BETWEEN ? AND ? AND m.jenis = 'keluar' THEN m.jumlah END), 0) AS pengeluaran,
                COALESCE(SUM(CASE WHEN m.tanggal BETWEEN ? AND ? AND m.jenis = 'keluar' THEN m.jumlah * $hargaBeli END), 0) AS nilai_keluar
           FROM barang b
           LEFT JOIN mutasi_stok m ON m.barang_id = b.id AND m.tanggal <= ?"
        . $filterKat .
        ' GROUP BY b.id, b.kode, b.nama, b.satuan, b.aktif, b.harga_beli, b.harga_jual ORDER BY b.kode'
    );
    $args = [$dari, $dari, $sampai, $dari, $sampai, $dari, $sampai, $dari, $sampai, $sampai];
    if ($kat !== '') $args[] = $kat;
    $st->execute($args);
    $rows = $st->fetchAll();
} else {
    $st = $pdo->prepare(
        "SELECT b.kode, b.nama, b.satuan, b.stok_minimum, b.harga_beli, b.harga_jual,
                COALESCE(SUM(CASE WHEN m.jenis = 'keluar' AND m.tanggal BETWEEN ? AND ? THEN m.jumlah END), 0) AS pemakaian,
                COALESCE(SUM(CASE WHEN m.jenis = 'keluar' AND m.tanggal BETWEEN ? AND ? THEN m.jumlah * $hargaJual END), 0) AS nilai_jual,
                COALESCE(SUM(CASE WHEN m.jenis = 'keluar' AND m.tanggal BETWEEN ? AND ? THEN m.jumlah * $hargaBeli END), 0) AS nilai_modal,
                COALESCE(SUM(CASE WHEN m.jenis = 'keluar' THEN -m.jumlah ELSE m.jumlah END), 0) AS saldo
           FROM barang b
           LEFT JOIN mutasi_stok m ON m.barang_id = b.id AND m.tanggal <= ?
          WHERE b.aktif = 1" . ($kat !== '' ? ' AND b.kategori = ?' : '') .
        ' GROUP BY b.id, b.kode, b.nama, b.satuan, b.stok_minimum, b.harga_beli, b.harga_jual'
    );
    $args = [$dari, $sampai, $dari, $sampai, $dari, $sampai, $sampai];
    if ($kat !== '') $args[] = $kat;
    $st->execute($args);
    $rows = $st->fetchAll();

    foreach ($rows as &$r) {
        $r['kritis']     = (int) $r['saldo'] <= (int) $r['stok_minimum'];
        $r['kekurangan'] = max(0, (int) $r['stok_minimum'] - (int) $r['saldo']);
    }
    unset($r);

    // Urutan prioritas pembelian: yang kritis dulu (paling tipis di atas), lalu pemakaian terbanyak.
    usort($rows, function ($a, $b) {
        if ($a['kritis'] !== $b['kritis']) return $a['kritis'] ? -1 : 1;
        if ($a['kritis']) {
            $sel = ((int) $a['saldo'] - (int) $a['stok_minimum']) <=> ((int) $b['saldo'] - (int) $b['stok_minimum']);
            if ($sel !== 0) return $sel;
        }
        return (int) $b['pemakaian'] <=> (int) $a['pemakaian'];
    });
    $no = 0;
    foreach ($rows as &$r) {
        $r['prioritas'] = $r['kritis'] ? ++$no : null;
    }
    unset($r);
}

// Total rupiah untuk ringkasan laporan (dihitung sebelum penyaringan tampilan).
$tot = ['nilai_akhir' => 0, 'nilai_terima' => 0, 'nilai_keluar' => 0, 'nilai_jual' => 0, 'nilai_modal' => 0, 'restock' => 0];
foreach ($rows as $r) {
    if ($jenis === 'persediaan') {
        $akhir = (int) $r['saldo_awal'] + (int) $r['penerimaan'] - (int) $r['pengeluaran'];
        $tot['nilai_akhir']  += $akhir * (int) $r['harga_beli']; // valuasi persediaan memakai harga beli terbaru
        $tot['nilai_terima'] += (int) $r['nilai_terima'];
        $tot['nilai_keluar'] += (int) $r['nilai_keluar'];
    } else {
        $tot['nilai_jual']  += (int) $r['nilai_jual'];
        $tot['nilai_modal'] += (int) $r['nilai_modal'];
        $tot['restock']     += (int) $r['kekurangan'] * (int) $r['harga_beli'];
    }
}

// Laporan pemakaian default hanya menampilkan barang yang terpakai atau kritis.
$rowsTampil = $rows;
if ($jenis === 'pemakaian' && !$semua) {
    $rowsTampil = array_values(array_filter($rows, fn($r) => (int) $r['pemakaian'] > 0 || $r['kritis']));
}
$jumlahKritis = $jenis === 'pemakaian' ? count(array_filter($rows, fn($r) => $r['kritis'])) : 0;

$qs = fn(array $o = []) => http_build_query(array_merge([
    'jenis'    => $jenis,
    'dari'     => $dari,
    'sampai'   => $sampai,
    'kategori' => $kat,
    'semua'    => $semua ? '1' : '0',
], $o));

layout_start('Laporan', 'laporan');
?>
<div class="tabs no-print" data-ind="line">
  <a class="tab <?= $jenis === 'persediaan' ? 'active' : '' ?>" href="laporan.php?<?= e($qs(['jenis' => 'persediaan'])) ?>"<?= $jenis === 'persediaan' ? ' aria-current="page"' : '' ?>>Persediaan dan Mutasi</a>
  <a class="tab <?= $jenis === 'pemakaian' ? 'active' : '' ?>" href="laporan.php?<?= e($qs(['jenis' => 'pemakaian'])) ?>"<?= $jenis === 'pemakaian' ? ' aria-current="page"' : '' ?>>Pemakaian dan Stok Kritis</a>
</div>

<?php if ($errorFilter !== ''): ?>
  <div class="alert alert-warning no-print" role="alert"><?= icon('alert', 20) ?><span><?= e($errorFilter) ?></span></div>
<?php endif; ?>

<form class="card no-print" method="get" data-rentang style="margin-bottom:18px">
  <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
  <div class="toolbar" style="margin-bottom:0">
    <div class="actions" style="flex:1;align-items:end">
      <div><label for="dari">Dari tanggal</label><input type="date" id="dari" name="dari" value="<?= e($dari) ?>" required></div>
      <div><label for="sampai">Sampai tanggal</label><input type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>" required></div>
      <div>
        <label for="kategori">Kategori</label>
        <select id="kategori" name="kategori">
          <option value="">Semua kategori</option>
          <?php foreach ($daftarKategori as $k): ?><option <?= $kat === $k ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php if ($jenis === 'pemakaian'): ?>
        <div>
          <label class="check-inline" for="semua"><input type="checkbox" id="semua" name="semua" value="1" <?= $semua ? 'checked' : '' ?>> Tampilkan semua barang</label>
        </div>
      <?php endif; ?>
      <button class="btn btn-blue" type="submit">Tampilkan</button>
    </div>
    <button class="btn btn-light" type="button" onclick="window.print()"><?= icon('printer', 16) ?> Cetak Laporan</button>
  </div>
</form>

<div class="print-only">
  <h2><?= $jenis === 'persediaan' ? 'Laporan Persediaan dan Mutasi Stok' : 'Laporan Pemakaian Barang dan Stok Kritis' ?></h2>
  <div>Fotokopi - Kertas A4 dan Perlengkapan &middot; Periode <?= e(tgl($dari)) ?> s/d <?= e(tgl($sampai)) ?><?= $kat !== '' ? ' &middot; Kategori ' . e($kat) : '' ?> &middot; Dicetak <?= e(date('d/m/Y H:i')) ?></div>
</div>

<?php if ($jenis === 'persediaan'): ?>
<div class="sum-grid">
  <div class="sum-box"><span>Nilai persediaan akhir</span><strong><?= rupiah($tot['nilai_akhir']) ?></strong></div>
  <div class="sum-box"><span>Nilai barang diterima (periode)</span><strong><?= rupiah($tot['nilai_terima']) ?></strong></div>
  <div class="sum-box"><span>Nilai barang keluar (modal)</span><strong><?= rupiah($tot['nilai_keluar']) ?></strong></div>
</div>

<div class="card table-wrap">
  <div class="card-head">
    <h2>Persediaan dan Mutasi per Periode</h2>
    <span class="hint" style="margin:0"><?= e(tgl($dari)) ?> &ndash; <?= e(tgl($sampai)) ?></span>
  </div>
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>No</th><th>Kode</th><th>Nama Barang</th><th>Satuan</th>
          <th class="num">Saldo Awal</th><th class="num">Barang Masuk</th><th class="num">Pemakaian</th><th class="num">Saldo Akhir</th><th class="num">Harga Beli</th><th class="num">Nilai Akhir</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rowsTampil): ?><tr><td colspan="10" class="empty">Belum ada data barang.</td></tr><?php endif; ?>
        <?php foreach ($rowsTampil as $i => $r):
            $akhir = (int) $r['saldo_awal'] + (int) $r['penerimaan'] - (int) $r['pengeluaran']; ?>
          <tr class="<?= (int) $r['aktif'] === 0 ? 'row-off' : '' ?>">
            <td style="color:var(--muted)"><?= $i + 1 ?></td>
            <td><span class="code-pill"><?= e($r['kode']) ?></span></td>
            <td><strong><?= e($r['nama']) ?></strong><?= (int) $r['aktif'] === 0 ? ' (nonaktif)' : '' ?></td>
            <td><?= e($r['satuan']) ?></td>
            <td class="num"><?= angka($r['saldo_awal']) ?></td>
            <td class="num num-in"><?= $r['penerimaan'] > 0 ? '+' : '' ?><?= angka($r['penerimaan']) ?></td>
            <td class="num num-out"><?= $r['pengeluaran'] > 0 ? '-' : '' ?><?= angka($r['pengeluaran']) ?></td>
            <td class="num"><b><?= angka($akhir) ?></b></td>
            <td class="num"><?= rupiah($r['harga_beli']) ?></td>
            <td class="num"><b><?= rupiah($akhir * (int) $r['harga_beli']) ?></b></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if ($rowsTampil): ?>
      <tfoot>
        <tr class="tr-total">
          <td colspan="9" style="text-align:right"><b>Total nilai persediaan akhir</b></td>
          <td class="num"><b><?= rupiah($tot['nilai_akhir']) ?></b></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
  <div class="table-foot">
    <p class="hint">Saldo awal = seluruh mutasi sebelum <?= e(tgl($dari)) ?>. Barang masuk sudah termasuk stok awal yang dicatat pada periode ini. Saldo akhir = saldo awal + barang masuk - pemakaian, per <?= e(tgl($sampai)) ?>. Nilai akhir memakai harga beli terbaru; <?= $ketHarga ?>.</p>
  </div>
</div>

<?php else: ?>
<div class="sum-grid">
  <div class="sum-box"><span>Nilai pemakaian (harga jual)</span><strong><?= rupiah($tot['nilai_jual']) ?></strong></div>
  <div class="sum-box"><span>Nilai modal pemakaian</span><strong><?= rupiah($tot['nilai_modal']) ?></strong></div>
  <div class="sum-box"><span>Dana restock barang kritis</span><strong><?= rupiah($tot['restock']) ?></strong></div>
</div>

<div class="card table-wrap">
  <div class="card-head">
    <h2>Pemakaian Barang dan Stok Kritis</h2>
    <span class="hint" style="margin:0"><?= $jumlahKritis ?> barang kritis per <?= e(tgl($sampai)) ?></span>
  </div>
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>Prioritas</th><th>Kode</th><th>Nama Barang</th><th>Satuan</th>
          <th class="num">Dipakai</th><th class="num">Saldo Stok</th><th class="num">Minimum</th><th class="num">Kekurangan</th><th class="num">Nilai Jual</th><th class="num">Nilai Modal</th><th class="num">Restock</th><th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rowsTampil): ?>
          <tr><td colspan="12" class="empty">Tidak ada barang yang dipakai pada periode ini dan tidak ada stok kritis. Centang "Tampilkan semua barang" untuk melihat seluruh barang.</td></tr>
        <?php endif; ?>
        <?php foreach ($rowsTampil as $r): ?>
          <tr>
            <td><?= $r['prioritas'] ? '<span class="badge badge-low">#' . (int) $r['prioritas'] . '</span>' : '-' ?></td>
            <td><span class="code-pill"><?= e($r['kode']) ?></span></td>
            <td><strong><?= e($r['nama']) ?></strong></td>
            <td><?= e($r['satuan']) ?></td>
            <td class="num"><?= angka($r['pemakaian']) ?></td>
            <td class="num"><b><?= angka($r['saldo']) ?></b></td>
            <td class="num"><?= angka($r['stok_minimum']) ?></td>
            <td class="num"><?= $r['kekurangan'] > 0 ? '<span class="num-out">' . angka($r['kekurangan']) . '</span>' : '-' ?></td>
            <td class="num"><?= rupiah($r['nilai_jual']) ?></td>
            <td class="num"><?= rupiah($r['nilai_modal']) ?></td>
            <td class="num"><?= $r['kekurangan'] > 0 ? rupiah((int) $r['kekurangan'] * (int) $r['harga_beli']) : '-' ?></td>
            <td><?= $r['kritis'] ? '<span class="badge badge-low">Kritis</span>' : '<span class="badge badge-ok">Aman</span>' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if ($rowsTampil): ?>
      <tfoot>
        <tr class="tr-total">
          <td colspan="8" style="text-align:right"><b>Total</b></td>
          <td class="num"><b><?= rupiah($tot['nilai_jual']) ?></b></td>
          <td class="num"><b><?= rupiah($tot['nilai_modal']) ?></b></td>
          <td class="num"><b><?= rupiah($tot['restock']) ?></b></td>
          <td></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
  <div class="table-foot">
    <p class="hint">Barang kritis (saldo sama dengan atau di bawah batas minimum) diurutkan paling tipis lebih dulu, lalu yang pemakaiannya terbanyak. Saldo stok dihitung per <?= e(tgl($sampai)) ?>. Kekurangan = batas minimum - saldo. Nilai jual = pemakaian x harga jual <?= $pakaiSnapshot ? 'saat transaksi' : 'master saat ini' ?>; nilai modal = pemakaian x harga beli <?= $pakaiSnapshot ? 'saat transaksi' : 'master saat ini' ?>; dana restock = kekurangan x harga beli terbaru (perkiraan).</p>
  </div>
</div>
<?php endif; ?>
<?php layout_end(); ?>