# Sistem Informasi Manajemen Stok Kertas dan Perlengkapan Fotokopi

Proyek akhir mata kuliah Sistem Informasi Manajemen Perusahaan, Kelompok 1.
Aplikasi web: **PHP + MySQL** (dijalankan dengan Laragon), tampilan HTML/CSS; grafik dashboard memakai Chart.js dari CDN (ada tampilan cadangan bila offline).
Kertas yang dikelola hanya satu jenis: **Kertas A4** (satuan dasar: Rim).

## 1. Cara menjalankan (Laragon, Windows)

1. Pasang [Laragon](https://laragon.org) (versi Full atau Lite, PHP 8.0 atau lebih baru).
2. Salin folder `fotokopi` ke `C:\laragon\www\`.
3. Buka Laragon, klik **Start All** sampai `Apache` (atau Nginx) dan `MySQL` berjalan.
4. Buat database dan isi tabelnya:
   - Klik tombol **Database** di Laragon (membuka HeidiSQL), atau buka `http://localhost/phpmyadmin` bila tersedia.
   - Import `database.sql` (di HeidiSQL: **File > Load SQL file**, lalu tekan **F9**; di phpMyAdmin: tab **Import**, pilih file, klik **Go**).
   - Database `fotokopi_stok` dibuat otomatis. Isinya **kosong**, hanya dua akun login. Jangan import ulang kalau data sudah terisi, karena tabel dikosongkan.
   - Data contoh tidak disertakan dalam paket ini. Isi data melalui aplikasi setelah login sebagai petugas.
5. Buka `http://localhost/fotokopi/` di peramban. Bila Auto Virtual Hosts Laragon aktif, alamat `http://fotokopi.test` juga bisa dipakai.
6. Kalau MySQL memakai password atau port lain, ubah `config.php`. Bawaan Laragon: host `localhost`, user `root`, password kosong.

| Peran | Username | Password |
|---|---|---|
| Petugas | `petugas` | `petugas123` |
| Pemilik | `pemilik` | `pemilik123` |

Ganti password lewat menu **Pengaturan** sebelum dipakai sungguhan.

### Memperbarui dari versi lama (database sudah berisi data)

Versi terbaru menambah kolom `harga_beli` dan `harga_jual` pada tabel `barang`, serta kolom snapshot `harga_beli` dan `harga_jual` pada tabel `mutasi_stok`. Jangan import ulang `database.sql`. Cukup:

1. Jalankan isi `migrasi_harga.sql` sekali bila tabel `barang` belum punya kolom harga (HeidiSQL atau tab **SQL** di phpMyAdmin). Tidak ada data yang dihapus.
2. Jalankan isi `migrasi_harga_transaksi.sql` sekali untuk menambah snapshot harga pada riwayat mutasi. Migrasi ini juga mengisi snapshot mutasi lama memakai harga master saat migrasi dijalankan.
3. Timpa file PHP, folder `includes/` dan `assets/` dengan versi baru. Jangan menimpa `config.php` bila koneksimu sudah disesuaikan.
4. Isi/perbarui harga tiap barang lewat **Data Barang > Ubah**.

### Pemakaian pertama kali (data masih kosong)

1. Login sebagai **petugas**, buka **Data Barang > Tambah Barang** (mis. `KB001`, Kertas A4, kategori Kertas, satuan Rim, batas minimum 3, harga beli dan harga jual per rim).
2. Buka **Transaksi > Stok Awal**, pilih barangnya, isi tanggal dan jumlah stok yang ada sekarang.
3. Setelah itu catat **Barang Masuk** (beli) dan **Barang Keluar** (terpakai/terjual) seperti biasa. Untuk pemakaian banyak barang dalam sehari, pakai menu **Pemakaian Harian**.
4. Login sebagai **pemilik** untuk memantau dashboard (termasuk nilai persediaan) dan membaca laporan.

### Pemecahan masalah singkat

- *Table 'fotokopi_stok.users' doesn't exist*: `database.sql` belum di-import.
- *Unknown column 'harga_beli'*: `migrasi_harga.sql` belum dijalankan pada database lama.
- *Nilai laporan lama ikut berubah saat harga barang diubah*: jalankan `migrasi_harga_transaksi.sql` agar setiap transaksi menyimpan harga saat dicatat.
- *Tidak bisa terhubung ke database*: pastikan MySQL di Laragon berjalan (hijau) dan isi `config.php` sesuai.
- Tampilan tidak berubah setelah menimpa file: tekan **Ctrl+F5**.

## 2. Hak akses

| Fitur | Petugas | Pemilik |
|---|---|---|
| Dashboard, notifikasi stok kritis | Ya | Ya |
| Data Barang (lihat, cari, saring) | Ya | Ya |
| Tambah/ubah/nonaktifkan/hapus barang | Ya | Tidak |
| Transaksi: stok awal, barang masuk, barang keluar, pemakaian harian (banyak barang sekaligus) | Ya | Tidak |
| Supplier | Ya | Tidak |
| Riwayat Mutasi (saring per barang, jenis, periode) | Ya | Ya |
| Laporan persediaan dan laporan pemakaian + stok kritis | Tidak | Ya |
| Ubah password sendiri | Ya | Ya |

Pembatasan dicek di sisi server (`require_petugas()` dan `require_pemilik()`), bukan hanya dengan menyembunyikan menu.

## 3. Alur sistem dan file yang menanganinya

| Langkah flowchart | File |
|---|---|
| Login, data valid? (tidak: kembali ke login) | `index.php` |
| Menu utama, notifikasi stok kritis | `dashboard.php` |
| Jenis transaksi: stok awal / barang masuk / barang keluar | `transaksi.php` |
| Pemakaian banyak barang sekaligus (semua baris atau tidak sama sekali) | `pemakaian.php` |
| Stok cukup? (tidak: ditolak, stok tetap) | `transaksi.php` + `cek_saldo_tidak_negatif()` di `includes/bootstrap.php` |
| Tambah / kurangi stok, simpan ke database (satu transaksi database) | `transaksi.php` |
| Stok <= minimum? Ya: peringatan stok kritis | `transaksi.php`, `dashboard.php` |
| Laporan | `laporan.php` |

## 4. Aturan proses (sesuai panduan)

- Stok tersedia = stok awal + penerimaan - pemakaian.
- **Stok awal dicatat satu kali** per barang. Barang masuk dan pemakaian baru bisa dicatat setelah stok awal ada.
- Jumlah harus bilangan bulat positif. Khusus stok awal boleh 0 (barang baru yang belum ada isinya).
- Pemakaian yang melebihi stok **ditolak** dan stok tetap. Pemakaian bertanggal lampau juga ditolak jika membuat saldo negatif di tanggal mana pun.
- Tanggal mutasi tidak boleh di masa depan dan tidak boleh lebih awal dari tanggal stok awal barang tsb.
- Satuan dasar dikunci setelah barang punya mutasi (semua mutasi tetap dalam satu satuan).
- Barang berstatus **kritis** bila stok <= batas minimum.
- Barang yang sudah punya mutasi tidak bisa dihapus, hanya **dinonaktifkan** (riwayat tetap terbaca, barang tidak muncul di form transaksi).
- Klik Simpan berulang atau kirim ulang formulir yang sama **tidak** mencatat transaksi dua kali (token formulir sekali pakai + tombol dimatikan setelah diklik).
- Setiap simpan transaksi mengubah stok tepat satu kali; baris barang dikunci (`SELECT ... FOR UPDATE`) di dalam transaksi database.

## 5. Laporan

1. **Persediaan dan Mutasi per periode**: saldo awal periode (seluruh mutasi sebelum tanggal awal), penerimaan, pengeluaran, saldo akhir. Stok awal yang dicatat di dalam periode dihitung sebagai barang masuk.
2. **Pemakaian dan Stok Kritis**: total pemakaian tiap barang selama periode, saldo stok, batas minimum, kekurangan, dan **urutan prioritas pembelian** (kritis dulu, paling tipis di atas, lalu pemakaian terbanyak). Secara bawaan hanya barang yang terpakai atau kritis yang ditampilkan; centang **Tampilkan semua barang** untuk melihat seluruh barang aktif.

Laporan juga menampilkan nilai rupiah: nilai persediaan akhir (saldo x harga beli terbaru), nilai barang masuk dan keluar (memakai harga snapshot saat transaksi dicatat), nilai pemakaian setara harga jual, nilai modal pemakaian, dan perkiraan dana restock barang kritis. Dashboard menampilkan nilai persediaan dan jumlah transaksi 30 hari terakhir.

Keduanya hanya dapat dibuka oleh **pemilik**, dapat disaring menurut periode dan kategori, dan dicetak dengan tombol **Cetak Laporan** (tampilan cetak peramban, bisa disimpan sebagai PDF).

## 6. Kamus data

**users**: `id` INT PK; `nama` VARCHAR(100); `username` VARCHAR(50) unik; `password` VARCHAR(255) (hash bcrypt); `role` ENUM(petugas, pemilik); `created_at`.

**barang**: `id` INT PK; `kode` VARCHAR(20) unik, wajib; `nama` VARCHAR(100) wajib; `kategori` VARCHAR(30) (Kertas, Tinta & Toner, Alat Tulis, Lainnya); `satuan` VARCHAR(20) satuan dasar; `stok_minimum` INT >= 0; `harga_beli` INT >= 0 (Rp per satuan dasar, untuk nilai persediaan dan nilai modal); `harga_jual` INT >= 0 (Rp per satuan dasar, untuk nilai jual pada laporan pemakaian); `stok` INT saldo berjalan (selalu sama dengan jumlah mutasi barang tsb); `aktif` TINYINT(1) 1 = aktif.

**supplier**: `id` INT PK; `nama` VARCHAR(100) wajib; `telepon` VARCHAR(30); `alamat` VARCHAR(200).

**mutasi_stok**: `id` INT PK; `tanggal` DATE wajib, tidak di masa depan; `barang_id` FK ke barang; `jenis` ENUM(awal, masuk, keluar); `jumlah` INT (>= 1; stok awal boleh 0); `harga_beli` INT snapshot harga beli saat transaksi; `harga_jual` INT snapshot harga jual saat transaksi; `supplier_id` FK ke supplier (opsional, hanya penerimaan); `catatan` VARCHAR(150); `user_id` FK ke users (petugas pencatat); `created_at`.

Relasi: `barang` 1 - N `mutasi_stok`; `supplier` 1 - N `mutasi_stok`; `users` 1 - N `mutasi_stok`.
(Untuk ERD di Draw.io, pakai empat tabel di atas.)

## 7. Hasil pengujian

Pengujian otomatis pada versi sebelum fitur harga dan pemakaian harian: 105 pemeriksaan lulus dengan data contoh, ditambah 19 pemeriksaan pada database kosong (login, hak akses, validasi, aturan stok, laporan, simpan berulang, data tetap setelah keluar akun, riwayat setelah ubah data barang, keamanan dasar).
Skenario uji dari panduan Kelompok 1:

| Uji | Tindakan | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 1 | Stok awal 10 rim, masuk 5 rim, keluar 8 rim | Saldo akhir 7 rim | Lulus |
| 2 | Setelah uji 1, keluarkan 9 rim | Ditolak, stok tetap 7 rim | Lulus |
| 3 | Batas minimum 7 rim | Barang stok 7 rim masuk daftar stok kritis | Lulus |
| 4 | Periode setelah stok awal tercatat | Saldo awal periode membawa stok periode sebelumnya | Lulus |

Keamanan dasar yang sudah ada: kueri berparameter (anti SQL injection), semua keluaran di-escape (anti XSS), token CSRF di setiap form, password di-hash, ID sesi diganti saat login.

**Catatan penting:** pengujian otomatis dijalankan dengan SQLite karena MySQL tidak tersedia di lingkungan pembuatan. Kode PHP-nya sama, hanya driver database yang diganti. Jalankan skenario uji di atas sekali lagi di Laragon (MySQL) sebelum demonstrasi, karena fitur harga dan pemakaian harian ditambahkan setelah pengujian otomatis itu.

Pemeriksaan manual pada versi ini (MySQL 8, Laragon): login kedua peran, menu Laporan hanya untuk pemilik (petugas dialihkan), penyaringan tanggal tidak valid menampilkan peringatan, snapshot harga tersimpan saat transaksi, laporan lama tidak berubah setelah harga master diperbarui, formulir pemakaian menolak jumlah melebihi stok, dan tampilan cetak laporan tetap rapi.

## 8. Catatan untuk kelompok

- Panduan meminta pencatatan bagian yang dibantu AI. Aplikasi ini dibuat dengan bantuan Claude; catat di log kegiatan, dan pastikan setiap anggota paham alur dan kodenya.
- Struktur kode: `includes/bootstrap.php` (database, keamanan, aturan stok, helper tampilan), `includes/layout.php` (kerangka halaman), satu file PHP per halaman, `assets/` (JS dan favicon), `assets/css/` (tampilan). Berkas pendukung: `database.sql` (instalasi baru), `migrasi_harga.sql` dan `migrasi_harga_transaksi.sql` (database lama).
- Struktur CSS ada di `assets/css/` dan dimuat berurutan: `base.css` (token warna, reset) → `layout.css` (bilah atas, rel, footer) → `components.css` (kartu, tombol, form, tabel) → CSS halaman (`dashboard.css`, `pemakaian.css`, `laporan.css`, `settings.css`, `login.css`) → `responsive.css` → `motion.css` (hover/gerak) → `theme.css` (mode gelap) → `print.css`. Halaman aplikasi memuat semuanya lewat `stylesheet()` di `includes/layout.php`; halaman masuk (`index.php`) hanya memuat yang dibutuhkan.
- Pengembangan lanjutan (di luar lingkup): konversi satuan (rim ke lembar), pengelolaan akun pengguna, ekspor laporan ke Excel/PDF, backup otomatis, dukungan banyak toko.
