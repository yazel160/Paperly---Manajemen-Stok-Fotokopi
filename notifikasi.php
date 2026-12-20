<?php
// Notifikasi stok kritis: daftar barang yang stoknya <= stok_minimum beserta tombol isi stok.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_login();

$pdo         = db();
$petugas     = is_petugas();
$totalBarang = (int) $pdo->query('SELECT COUNT(*) FROM barang WHERE aktif = 1')->fetchColumn();

$items = $pdo->query(
    "SELECT b.id, b.kode, b.nama, b.kategori, b.satuan, b.stok, b.stok_minimum,
            (SELECT COUNT(*) FROM mutasi_stok m WHERE m.barang_id = b.id AND m.jenis = 'awal') AS ada_awal
       FROM barang b
      WHERE b.aktif = 1 AND b.stok <= b.stok_minimum
      ORDER BY (b.stok = 0) DESC, (b.stok_minimum - b.stok) DESC, b.nama"
)->fetchAll();

$habisCount = count(array_filter($items, fn($b) => (int) $b['stok'] === 0));

layout_start('Notifikasi', 'notifikasi');
?>
<?php if ($totalBarang === 0): ?>
  <div class="card empty-state" style="text-align:center; padding:42px 24px">
    <div style="display:inline-grid; place-items:center; width:54px; height:54px; border-radius:50%; background:var(--subtle); color:var(--muted); border:1px solid var(--line); margin:0 auto 14px">
      <?= icon('box', 26) ?>
    </div>
    <h2 style="margin:0 0 6px">Belum Ada Barang</h2>
    <p style="margin:0 0 18px; color:var(--muted)">Tambahkan barang terlebih dahulu di menu Data Barang untuk mulai memantau stok.</p>
    <a href="barang.php" class="btn btn-light"><?= icon('box', 16) ?> Buka Data Barang</a>
  </div>
<?php elseif (!$items): ?>
  <div class="card empty-state" style="text-align:center; padding:42px 24px">
    <div style="display:inline-grid; place-items:center; width:54px; height:54px; border-radius:50%; background:var(--ok-bg); color:var(--ok); margin:0 auto 14px">
      <?= icon('check', 26) ?>
    </div>
    <h2 style="margin:0 0 6px">Semua Stok Aman</h2>
    <p style="margin:0 0 18px; color:var(--muted)">Tidak ada barang yang stoknya berada di bawah atau sama dengan batas minimum.</p>
    <a href="barang.php" class="btn btn-light"><?= icon('box', 16) ?> Lihat Data Barang</a>
  </div>
<?php else: ?>
  <div class="alert alert-error" role="status">
    <?= icon('alert', 20) ?>
    <span>
      Terdapat <strong><?= count($items) ?></strong> barang dengan stok kritis<?php if ($habisCount > 0): ?> (<strong><?= $habisCount ?></strong> di antaranya habis)<?php endif; ?>.
      <?php if ($petugas): ?>Segera isi stok agar operasional fotokopi tetap berjalan lancar.<?php endif; ?>
    </span>
  </div>

  <div class="card table-wrap">
    <div class="card-head">
      <div>
        <h2>Daftar Barang Stok Kritis</h2>
        <p class="card-sub">Barang aktif dengan jumlah stok kurang dari atau sama dengan stok minimum.</p>
      </div>
      <?php if ($petugas): ?>
        <a href="transaksi.php?jenis=masuk" class="btn btn-primary"><?= icon('down', 16) ?> Catat Barang Masuk</a>
      <?php endif; ?>
    </div>

    <div class="table-scroll">
      <table class="table">
        <thead>
          <tr>
            <th>Kode</th>
            <th>Nama Barang</th>
            <th>Kategori</th>
            <th class="num">Stok Saat Ini</th>
            <th class="num">Stok Minimum</th>
            <th>Status</th>
            <th style="text-align:right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $b):
            $stok = (int) $b['stok'];
            $min  = (int) $b['stok_minimum'];
            $adaAwal = (int) $b['ada_awal'] > 0;
            $habis = $stok === 0;
          ?>
            <tr>
              <td><span class="code-pill"><?= e($b['kode']) ?></span></td>
              <td><strong><?= e($b['nama']) ?></strong></td>
              <td><?= e($b['kategori']) ?></td>
              <td class="num"><strong class="<?= $habis ? 'num-out' : '' ?>"><?= number_format($stok, 0, ',', '.') ?></strong> <?= e($b['satuan']) ?></td>
              <td class="num"><?= number_format($min, 0, ',', '.') ?> <?= e($b['satuan']) ?></td>
              <td>
                <?php if ($habis): ?>
                  <span class="badge badge-low">Habis</span>
                <?php else: ?>
                  <span class="badge badge-out">Kritis</span>
                <?php endif; ?>
              </td>
              <td style="text-align:right">
                <div class="actions" style="justify-content:flex-end">
                  <?php if ($petugas): ?>
                    <a href="transaksi.php?jenis=<?= $adaAwal ? 'masuk' : 'awal' ?>&amp;barang=<?= (int) $b['id'] ?>" class="btn btn-primary btn-sm">
                      <?= icon('plus', 15) ?> <?= $adaAwal ? 'Isi Stok' : 'Stok Awal' ?>
                    </a>
                  <?php else: ?>
                    <a href="barang.php?tampil=kritis" class="btn btn-light btn-sm">
                      <?= icon('box', 15) ?> Lihat Barang
                    </a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>
<?php layout_end();