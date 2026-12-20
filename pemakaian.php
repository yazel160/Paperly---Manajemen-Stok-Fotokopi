<?php
/*
 * Pemakaian harian (hanya petugas): mencatat banyak barang keluar sekaligus dalam satu formulir.
 * Setiap baris tetap menjadi satu mutasi "keluar" di tabel mutasi_stok, dengan aturan yang sama seperti
 * transaksi.php: jumlah bulat positif, stok awal harus sudah ada, stok tidak boleh negatif.
 * Semua baris disimpan dalam satu transaksi database: kalau satu baris ditolak, tidak ada yang tersimpan.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_petugas();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (!form_token_pakai()) {
        flash('warning', 'Formulir ini sudah pernah dikirim atau sudah kedaluwarsa, jadi tidak dicatat lagi. Cek menu Riwayat Mutasi, lalu isi ulang kalau memang belum tercatat.');
        redirect('pemakaian.php');
    }

    $tanggal = $_POST['tanggal'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');
    if ($catatan === '') $catatan = 'Pemakaian harian';
    $input   = is_array($_POST['jumlah'] ?? null) ? $_POST['jumlah'] : [];

    $err = [];
    if (!tanggal_valid($tanggal) || $tanggal > date('Y-m-d')) $err[] = 'Tanggal tidak valid (tidak boleh lebih dari hari ini).';
    if (mb_strlen($catatan) > 150) $err[] = 'Catatan maksimal 150 karakter.';

    // Kumpulkan hanya baris yang diisi (> 0)
    $baris = [];
    foreach ($input as $id => $v) {
        $v = trim((string) $v);
        if ($v === '' || $v === '0') continue;
        $n = filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
        if ($n === false) {
            $err[] = 'Jumlah harus berupa angka bulat positif (minimal 1).';
            break;
        }
        $baris[(int) $id] = $n;
    }
    if (!$err && !$baris) $err[] = 'Belum ada jumlah yang diisi. Isi minimal satu barang yang dipakai.';
    if ($err) {
        flash('error', implode(' ', array_unique($err)));
        redirect('pemakaian.php');
    }

    $gagal    = [];
    $berhasil = [];
    $kritisBaru = [];
    $pdo->beginTransaction();
    try {
        ksort($baris);
        foreach ($baris as $barangId => $jumlah) {
            $st = $pdo->prepare('SELECT id, nama, stok, stok_minimum, satuan, aktif, harga_beli, harga_jual FROM barang WHERE id = ? FOR UPDATE');
            $st->execute([$barangId]);
            $b = $st->fetch();

            $st = $pdo->prepare("SELECT tanggal FROM mutasi_stok WHERE barang_id = ? AND jenis = 'awal' ORDER BY id LIMIT 1");
            $st->execute([$barangId]);
            $tglAwal = $st->fetchColumn();

            $msg = null;
            if (!$b || (int) $b['aktif'] !== 1) {
                $msg = 'Barang tidak ditemukan atau sudah dinonaktifkan.';
            } elseif ($tglAwal === false) {
                $msg = $b['nama'] . ': catat stok awal terlebih dahulu.';
            } elseif ($tanggal < $tglAwal) {
                $msg = $b['nama'] . ': tanggal tidak boleh lebih awal dari stok awal (' . tgl($tglAwal) . ').';
            } elseif ((int) $b['stok'] < $jumlah) {
                $msg = $b['nama'] . ': stok tidak cukup (tersedia ' . angka($b['stok']) . ' ' . $b['satuan'] . ', diminta ' . angka($jumlah) . ').';
            } else {
                $msg = cek_saldo_tidak_negatif($pdo, $barangId, $tanggal, $jumlah);
                if ($msg !== null) $msg = $b['nama'] . ': ' . $msg;
            }

            if ($msg === null) {
                $up = $pdo->prepare('UPDATE barang SET stok = stok - ? WHERE id = ? AND stok >= ?');
                $up->execute([$jumlah, $barangId, $jumlah]);
                if ($up->rowCount() !== 1) $msg = $b['nama'] . ': stok tidak cukup.';
            }

            if ($msg !== null) {
                $gagal[] = $msg;
                continue;
            }
            simpan_mutasi(
                $pdo,
                $tanggal,
                $barangId,
                'keluar',
                $jumlah,
                null,
                $catatan,
                user()['id'],
                (int) $b['harga_beli'],
                (int) $b['harga_jual']
            );
            $stokBaru = (int) $b['stok'] - $jumlah;
            $berhasil[] = ['nama' => $b['nama'], 'jumlah' => $jumlah, 'satuan' => $b['satuan'], 'nilai' => $jumlah * (int) $b['harga_jual']];
            if ($stokBaru <= (int) $b['stok_minimum']) {
                $kritisBaru[] = $b['nama'] . ' (sisa ' . angka($stokBaru) . ' ' . $b['satuan'] . ')';
            }
        }

        if ($gagal) {
            $pdo->rollBack();   // semua atau tidak sama sekali
        } else {
            $pdo->commit();
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }

    if ($gagal) {
        flash('error', 'Tidak ada yang disimpan. Perbaiki dulu: ' . implode(' ', $gagal));
        redirect('pemakaian.php');
    }

    $nilai = array_sum(array_column($berhasil, 'nilai'));
    flash('success', 'Pemakaian harian tersimpan: ' . count($berhasil) . ' barang berkurang stoknya. Nilai setara harga jual ' . rupiah($nilai) . '.');
    if ($kritisBaru) {
        flash('warning', 'Peringatan stok: ' . implode(', ', $kritisBaru) . ' berstatus KRITIS. Segera lakukan pembelian!');
    }
    redirect('pemakaian.php');
}

$cari = trim($_GET['q'] ?? '');
$kat  = $_GET['kategori'] ?? '';
$daftarKategori = ['Kertas', 'Tinta & Toner', 'Alat Tulis', 'Lainnya'];

$sql = "SELECT b.id, b.kode, b.nama, b.kategori, b.satuan, b.stok, b.stok_minimum, b.harga_jual,
               (SELECT COALESCE(SUM(m.jumlah), 0) FROM mutasi_stok m WHERE m.barang_id = b.id AND m.jenis = 'keluar' AND m.tanggal = CURDATE()) AS hari_ini
          FROM barang b
         WHERE b.aktif = 1
           AND EXISTS (SELECT 1 FROM mutasi_stok a WHERE a.barang_id = b.id AND a.jenis = 'awal')
         ORDER BY b.kategori, b.nama";
$barangList = $pdo->query($sql)->fetchAll();
$belumAwal  = (int) $pdo->query("SELECT COUNT(*) FROM barang b WHERE b.aktif = 1 AND NOT EXISTS (SELECT 1 FROM mutasi_stok a WHERE a.barang_id = b.id AND a.jenis = 'awal')")->fetchColumn();

layout_start('Pemakaian Harian', 'pemakaian_harian');
?>
<div class="tabs" data-ind="line">
  <a class="tab" href="transaksi.php?jenis=awal"><?= icon('plus', 15) ?> Stok Awal</a>
  <a class="tab" href="transaksi.php?jenis=masuk"><?= icon('down', 15) ?> Barang Masuk</a>
  <a class="tab" href="transaksi.php?jenis=keluar"><?= icon('up', 15) ?> Barang Keluar</a>
  <a class="tab active" href="pemakaian.php" aria-current="page"><?= icon('layers', 15) ?> Pemakaian Harian</a>
</div>

<?php if ($belumAwal > 0): ?>
  <div class="alert alert-warning" style="margin:-4px 0 16px"><?= icon('alert', 18) ?><span><?= $belumAwal ?> barang aktif belum punya stok awal sehingga tidak muncul di daftar ini. <a href="transaksi.php?jenis=awal">Catat stok awal</a> terlebih dahulu.</span></div>
<?php endif; ?>

<?php if (!$barangList): ?>
  <div class="card">
    <div class="empty-state">
      <span class="es-ico"><?= icon('layers', 24) ?></span>
      <h3>Belum ada barang yang bisa dicatat</h3>
      <p>Pemakaian harian hanya menampilkan barang yang sudah memiliki stok awal. Tambahkan barang dan catat stok awalnya lebih dulu.</p>
      <div class="actions">
        <a class="btn btn-blue" href="transaksi.php?jenis=awal"><?= icon('plus', 16) ?> Catat Stok Awal</a>
        <a class="btn btn-light" href="barang.php?aksi=tambah">Tambah Barang</a>
      </div>
    </div>
  </div>
<?php else: ?>
<form method="post" data-sekali class="card" id="formHarian">
  <?= csrf_field() ?>
  <?= form_token_field() ?>
  <div class="harian-top">
    <div>
      <h2 style="margin:0 0 4px">Catat pemakaian sekaligus</h2>
      <p class="hint" style="margin:0">Isi jumlah barang yang terpakai hari ini, kosongkan yang tidak dipakai. Satu klik Simpan mencatat semuanya.</p>
    </div>
    <div class="harian-fields">
      <div class="field" style="margin:0">
        <label for="tanggal">Tanggal</label>
        <input type="date" id="tanggal" name="tanggal" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
      </div>
      <div class="field" style="margin:0;min-width:220px">
        <label for="catatan">Catatan (opsional)</label>
        <input type="text" id="catatan" name="catatan" maxlength="150" placeholder="Pemakaian harian">
      </div>
    </div>
  </div>

  <div class="harian-search no-print">
    <?= icon('search', 16) ?>
    <input type="text" id="cariHarian" placeholder="Cari barang di daftar ini..." aria-label="Cari barang">
  </div>

  <div class="table-scroll" style="margin-top:12px">
    <table id="tabelHarian">
      <thead>
        <tr>
          <th>Barang</th><th class="num">Stok</th><th>Satuan</th><th class="num">Sudah hari ini</th><th class="num" style="width:190px">Dipakai</th>
        </tr>
      </thead>
      <tbody>
        <?php $lastKat = null; foreach ($barangList as $b):
            $kritis = (int) $b['stok'] <= (int) $b['stok_minimum'];
            $habis  = (int) $b['stok'] <= 0; ?>
          <?php if ($b['kategori'] !== $lastKat): $lastKat = $b['kategori']; ?>
            <tr class="harian-kat"><td colspan="5"><?= e($b['kategori']) ?></td></tr>
          <?php endif; ?>
          <tr data-nama="<?= e(mb_strtolower($b['kode'] . ' ' . $b['nama'])) ?>">
            <td>
              <strong><?= e($b['nama']) ?></strong>
              <small class="muted"><?= e($b['kode']) ?><?= $habis ? ' &middot; <span class="num-out">stok habis</span>' : ($kritis ? ' &middot; <span class="num-out">stok kritis</span>' : '') ?></small>
            </td>
            <td class="num"><b><?= angka($b['stok']) ?></b></td>
            <td><?= e($b['satuan']) ?></td>
            <td class="num"><?= (int) $b['hari_ini'] > 0 ? angka($b['hari_ini']) : '-' ?></td>
            <td class="num">
              <div class="stepper" data-max="<?= (int) $b['stok'] ?>" data-harga="<?= (int) $b['harga_jual'] ?>">
                <button type="button" class="step-btn" data-d="-1" aria-label="Kurangi <?= e($b['nama']) ?>">&minus;</button>
                <input type="number" name="jumlah[<?= (int) $b['id'] ?>]" min="0" max="<?= (int) $b['stok'] ?>" step="1" placeholder="0" inputmode="numeric" aria-label="Jumlah <?= e($b['nama']) ?> terpakai">
                <button type="button" class="step-btn" data-d="1" aria-label="Tambah <?= e($b['nama']) ?>">+</button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="harian-foot">
    <div class="harian-sum" aria-live="polite">
      <span id="sumItem">0 barang diisi</span>
      <span class="dot-sep">&middot;</span>
      <span>Nilai setara harga jual <b id="sumNilai">Rp 0</b></span>
    </div>
    <div class="actions">
      <button class="btn btn-light" type="button" id="resetHarian">Kosongkan</button>
      <button class="btn btn-blue" type="submit"><?= icon('check', 16) ?> Simpan Pemakaian</button>
    </div>
  </div>
</form>
<?php endif; ?>

<script>
(function () {
  var form = document.getElementById('formHarian');
  if (!form) return;
  var fmt = new Intl.NumberFormat('id-ID');
  var inputs = Array.prototype.slice.call(form.querySelectorAll('.stepper input'));

  function hitung() {
    var n = 0, nilai = 0;
    inputs.forEach(function (inp) {
      var v = parseInt(inp.value, 10), st = inp.closest('.stepper');
      var max = parseInt(st.getAttribute('data-max'), 10), h = parseInt(st.getAttribute('data-harga'), 10) || 0;
      var over = !isNaN(v) && v > max;
      inp.classList.toggle('is-over', over);
      inp.setCustomValidity(over ? 'Jumlah melebihi stok tersedia (' + max + ').' : '');
      if (!isNaN(v) && v > 0) { n++; nilai += v * h; }
    });
    document.getElementById('sumItem').textContent = n + ' barang diisi';
    document.getElementById('sumNilai').textContent = 'Rp ' + fmt.format(nilai);
  }

  form.addEventListener('click', function (e) {
    var btn = e.target.closest('.step-btn');
    if (!btn) return;
    var inp = btn.parentElement.querySelector('input');
    var max = parseInt(btn.parentElement.getAttribute('data-max'), 10);
    var v = parseInt(inp.value, 10); if (isNaN(v)) v = 0;
    v = Math.max(0, Math.min(max, v + parseInt(btn.getAttribute('data-d'), 10)));
    inp.value = v === 0 ? '' : v;
    hitung();
  });
  inputs.forEach(function (i) { i.addEventListener('input', hitung); });

  document.getElementById('resetHarian').addEventListener('click', function () {
    var lama = inputs.map(function (i) { return i.value; });
    if (!lama.some(function (v) { return v !== ''; })) return;
    inputs.forEach(function (i) { i.value = ''; });
    hitung();
    if (window.Motion) {
      Motion.flash(inputs.filter(function (_, k) { return lama[k] !== ''; }));
      Motion.toast('Isian dikosongkan', 'Urungkan', function () {
        inputs.forEach(function (i, k) { i.value = lama[k]; });
        hitung();
        Motion.flash(inputs.filter(function (_, k) { return lama[k] !== ''; }));
      });
    }
  });

  var cari = document.getElementById('cariHarian');
  cari.addEventListener('input', function () {
    var q = cari.value.trim().toLowerCase();
    var lastKat = null;
    form.querySelectorAll('#tabelHarian tbody tr').forEach(function (tr) {
      if (tr.classList.contains('harian-kat')) {
        lastKat = tr;
        tr.hidden = true;
        return;
      }
      if (!tr.hasAttribute('data-nama')) return;
      var ok = q === '' || tr.getAttribute('data-nama').indexOf(q) !== -1;
      tr.hidden = !ok;
      if (ok && lastKat) lastKat.hidden = false;
    });
  });
  // Enter di kolom jumlah pindah ke baris berikutnya, bukan langsung menyimpan
  form.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.matches('.stepper input')) {
      e.preventDefault();
      var i = inputs.indexOf(e.target);
      var next = inputs.slice(i + 1).find(function (x) { return !x.closest('tr').hidden; });
      if (next) next.focus();
    }
  });
})();
</script>
<?php layout_end();
