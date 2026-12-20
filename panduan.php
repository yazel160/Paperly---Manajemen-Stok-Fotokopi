<?php
// Mengunduh panduan penggunaan Paperly dalam format Word (.doc).
require __DIR__ . '/includes/bootstrap.php';

$filename = 'Panduan-Penggunaan-' . APP_NAME . '.doc';
header('Content-Type: application/msword; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:w="urn:schemas-microsoft-com:office:word"
      xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta charset="utf-8">
<title>Panduan Penggunaan <?= e(APP_NAME) ?></title>
<style>
  body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; line-height: 1.5; color: #14201A; }
  h1 { font-size: 18pt; color: #146C34; margin-bottom: 4px; }
  h2 { font-size: 13pt; color: #14532D; margin-top: 18px; margin-bottom: 6px; border-bottom: 1px solid #D2D8D0; padding-bottom: 3px; }
  p { margin: 6px 0; }
  ol, ul { margin: 6px 0 10px 20px; }
  li { margin-bottom: 5px; }
  table { border-collapse: collapse; width: 100%; margin: 10px 0; }
  th, td { border: 1px solid #D2D8D0; padding: 6px 10px; text-align: left; font-size: 10.5pt; }
  th { background: #E4F4EA; color: #14532D; }
  .sub { color: #5F6F65; font-size: 10pt; margin-top: 0; }
</style>
</head>
<body>
  <h1>Panduan Penggunaan <?= e(APP_NAME) ?></h1>
  <p class="sub">Sistem Informasi Manajemen Fotokopi &bull; Panduan Petugas &amp; Pemilik</p>

  <h2>1. Pembagian Peran Pengguna</h2>
  <table>
    <tr>
      <th style="width:24%">Peran</th>
      <th>Hak Akses &amp; Tugas Utama</th>
    </tr>
    <tr>
      <td><strong>Petugas pw : petugas123</strong></td>
      <td>Mengelola Data Barang &amp; Supplier, mencatat Stok Awal, Barang Masuk, Barang Keluar, Pemakaian Harian, memantau Notifikasi Stok Kritis, serta mengisi ulang stok.</td>
    </tr>
    <tr>
      <td><strong>Pemilik pw : pemilik123</strong></td>
      <td>Memantau Dashboard, melihat Data Barang, Riwayat Mutasi, Notifikasi Stok Kritis, serta membuka dan mencetak Laporan persediaan.</td>
    </tr>
  </table>

  <h2>2. Urutan Penggunaan Aplikasi (Dari Awal)</h2>
  <ol>
    <li><strong>Login ke Aplikasi</strong><br>
      Masukkan <em>Username</em> dan <em>Password</em> pada halaman Masuk sesuai akun Petugas atau Pemilik.</li>
    <li><strong>Lengkapi Data Barang &amp; Supplier (Petugas)</strong><br>
      Buka menu <strong>Data Barang</strong> untuk menambahkan barang (kode, nama, kategori, satuan, stok minimum, harga beli &amp; harga jual). Jika ada pemasok tetap, tambahkan datanya di menu <strong>Supplier</strong>.</li>
    <li><strong>Isi Stok Awal Barang Terlebih Dahulu (Petugas)</strong><br>
      Sebelum mencatat transaksi masuk atau keluar, buka menu <strong>Stok Awal</strong> di rel kiri untuk mengisi jumlah stok awal masing-masing barang. Pengisian stok awal dilakukan satu kali per barang.</li>
    <li><strong>Catat Transaksi Harian (Petugas)</strong>
      <ul>
        <li><strong>Barang Masuk</strong>: Mencatat penambahan stok saat barang datang dari supplier.</li>
        <li><strong>Barang Keluar</strong>: Mencatat pengurangan stok (sistem otomatis menolak jika stok tidak mencukupi).</li>
        <li><strong>Pemakaian Harian</strong>: Mencatat pemakaian operasional fotokopi harian secara cepat.</li>
      </ul>
    </li>
    <li><strong>Pantau Notifikasi Stok Kritis (Petugas &amp; Pemilik)</strong><br>
      Klik ikon <strong>Lonceng</strong> di bilah atas untuk membuka halaman <strong>Notifikasi</strong>. Barang dengan stok di bawah atau sama dengan batas minimum akan ditandai <em>Kritis</em> atau <em>Habis</em>. Petugas dapat langsung klik tombol <strong>Isi Stok</strong> untuk menambah stok barang tersebut.</li>
    <li><strong>Periksa Riwayat Mutasi &amp; Laporan (Pemilik &amp; Petugas)</strong><br>
      Menu <strong>Riwayat Mutasi</strong> menampilkan seluruh catatan pergerakan stok. Khusus Pemilik, buka menu <strong>Laporan</strong> untuk melihat ringkasan dan mencetak laporan persediaan.</li>
    <li><strong>Pengaturan Akun, Tema &amp; Backup Database</strong><br>
      Klik menu <strong>Pengaturan</strong> (ikon pengatur di rel kiri atau profil di kanan atas) untuk mengubah nama profil, ganti password, ganti akun, atau mengunduh <strong>Backup Database (.sql)</strong>. Gunakan tombol tema di kanan atas untuk memilih mode <em>Terang</em>, <em>Gelap</em>, <em>Pekat</em>, atau <em>Hitam</em>.</li>
  </ol>
</body>
</html>