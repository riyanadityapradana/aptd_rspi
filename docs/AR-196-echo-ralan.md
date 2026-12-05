# AR-196 — BHP Echo rawat jalan

Acuan: [AR-196](https://pelitainsani.atlassian.net/browse/AR-196), dibaca 4 Desember 2026. Tiket tidak memiliki komentar atau tautan desain tambahan saat diperiksa.

## Perubahan aplikasi

- Kolom Echo ditambahkan sesudah Spirometri dan sebelum TOTAL pada Detail Keuangan Rawat Jalan dan ekspor XLSX. Web, colgroup, footer, indeks DataTables, kelompok header Excel, merge, serta dimensi worksheet sekarang memakai 47 kolom.
- BHP transaksi `rawat_jl_dr`, `rawat_jl_drpr`, dan `rawat_jl_pr` dijumlahkan melalui `UNION ALL`, lalu dihubungkan ke `jns_perawatan.kd_jenis_prw` dengan kondisi `LOWER(nm_perawatan) LIKE '%echo%'`. Nomor rawat dibatasi daftar kunjungan yang sedang dihitung. Semua nama yang memenuhi kondisi tiket masuk agregasi BHP Echo; pengecualian administrasi pada aturan jasa dokter AR-194 tetap terpisah.
- Sumber biaya adalah `bhp` transaksi. NULL menjadi nol; transaksi berulang tetap dijumlahkan; tidak memakai fallback BHP master. Koreksi transaksi negatif tetap mengikuti nilai sumber.
- BHP umum rawat jalan adalah tarif tetap per spesialis, bukan penjumlahan transaksi tindakan. Aturan tersebut tidak diubah dan tidak mengakumulasi BHP Echo. Biaya Echo ditambahkan satu kali dalam TOTAL.
- Tarif JD Echo AR-194 tetap Rp 150.000 sesuai prioritas aturan sebelumnya. `MARGIN = klaim digunakan + klaim apotek online - TOTAL` tetap mengikuti rumus rawat jalan yang ada.
- Mapping skema bersama menyimpan `biaya_echo` ke `calc_biaya_echo` melalui upsert yang sama untuk Hitung, Hitung Ulang, serta Hitung Data Harian. Pemuatan snapshot lama bernilai NULL menghasilkan Echo Rp 0 tanpa menghitung ulang TOTAL secara otomatis.
- Total Halaman menjumlahkan Echo pada hasil halaman aktif setelah pencarian/paginasi. Excel menambahkan total Echo pada baris TOTAL LAPORAN.

## Skema dan status penerapan

Pemeriksaan `maintenance/keuangan_ralan_schema.php --check` pada koneksi aplikasi `192.168.1.4 / sik9` menunjukkan hanya kolom `calc_biaya_echo` yang masih perlu ditambahkan. Tidak ada blocker struktur lain. DDL berikut **belum diterapkan pada database produksi**:

```sql
ALTER TABLE `lap_keuangan_bpjs_ralan`
ADD COLUMN `calc_biaya_echo` DECIMAL(16,2) DEFAULT NULL
AFTER `calc_biaya_spirometri`;
```

Salinan siap ditinjau: [maintenance/AR-196-echo-ralan.sql](../maintenance/AR-196-echo-ralan.sql).

Validator aplikasi hanya membaca `SHOW COLUMNS`. Tipe decimal(16,2), nullable, DEFAULT NULL, serta posisi sesudah Spirometri dan sebelum TOTAL diperiksa. Definisi atau posisi kolom yang sudah ada tetapi berbeda menjadi blocker untuk peninjauan manual; tidak ada MODIFY otomatis. Skrip pemeliharaan menghasilkan ADD dengan AFTER untuk kolom yang belum ada. Validasi skema tetap menghentikan penggunaan laporan/hitung/ekspor sampai migrasi selesai, mengikuti mekanisme laporan rawat jalan yang sudah ada.

DDL produksi memerlukan persetujuan khusus sesuai [ketentuan pemeliharaan](../maintenance/README-keuangan-ralan.md). ALTER dapat menunggu metadata lock. Perubahan ini menambahkan kolom nullable, tidak menghapus data dan tidak menghitung ulang snapshot lama.

Sesudah persetujuan, jalankan SQL manual di atas pada target yang benar, atau gunakan:

```powershell
C:\xampp\php\php.exe maintenance\keuangan_ralan_schema.php --apply --confirm-server=192.168.1.4 --confirm-database=sik9
C:\xampp\php\php.exe maintenance\keuangan_ralan_schema.php --check
```

Sesudah `--check` menyatakan struktur siap, muat ulang halaman lalu gunakan Hitung Ulang untuk kunjungan terpilih atau Hitung Data Harian pada tanggal yang diperlukan. Belum ada kalkulasi pasien produksi yang diperbarui oleh pengerjaan tiket ini. Status dan komentar Jira tidak diubah.

## Verifikasi

```powershell
C:\xampp\php\php.exe -d extension=zip tests\keuangan_ralan_echo_bhp_test.php
C:\xampp\php\php.exe -d extension=zip tests\keuangan_ralan_echo_bhp_test.php --fixtures
C:\xampp\php\php.exe tests\keuangan_ralan_schema_test.php
C:\xampp\php\php.exe -d extension=zip tests\keuangan_ralan_echo_test.php
C:\xampp\php\php.exe -d extension=zip tests\keuangan_ralan_echo_test.php --fixtures
```

- AR-196: 49 pemeriksaan offline dan 75 pemeriksaan dengan fixture SQL lulus. Fixture memakai temporary tables per koneksi, termasuk migrasi terhadap salinan struktur lama, NULL historis, penolakan simpan sebelum migrasi, tiga sumber, transaksi berulang, nol/NULL, beda tarif master, filter episode, koreksi negatif, insert/upsert ulang, total, margin, dan ekspor XLSX.
- Badan fungsi orkestrasi Hitung dan Hitung Data Harian diuji dengan pengambilan kunjungan serta penyimpanan klaim diganti sumber buatan; kalkulasi biaya dan upsert cache aktual tetap dieksekusi. Ini bukan pengujian POST ke endpoint produksi.
- Formatter JSON DataTables, markup halaman, serta pembuat XLSX aktual diuji memakai baris baru, NULL historis, belum dihitung, dan hasil kosong. Autentikasi/pengambilan data diganti fixture; tidak menguji sesi pengguna produksi.
- Edge headless: 28 pemeriksaan lulus pada 1440, 1024, dan 390 px. Memeriksa jumlah/urutan kolom, nilai Echo, footer, pencarian, hasil kosong, overflow dokumen, dan exception/dialog JavaScript. Pada layar kecil tabel tetap dapat digeser horizontal; perilaku enam kolom tetap mengikuti desain sebelumnya. Screenshot data buatan: `C:\xampp\htdocs\.tmp\ar196-desktop.png`.
- Regresi AR-194: 90 offline dan 121 fixture SQL lulus. Regresi skema: 65 pemeriksaan offline lulus.
- SQL Echo dipersiapkan terhadap metadata MariaDB aplikasi tanpa mengeksekusi SELECT pasien. Tidak ada SET SESSION, DDL produksi, atau pembaruan kalkulasi produksi dalam pemeriksaan tersebut.
- PHP lint dan git diff --check lulus.
