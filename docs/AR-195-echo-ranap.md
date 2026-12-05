# AR-195 — Biaya BHP Echo rawat inap

Acuan: [AR-195](https://pelitainsani.atlassian.net/browse/AR-195).

## Ruang lingkup

Kolom **Echo** ditambahkan pada laporan keuangan rawat inap dan ekspor Excel, sesudah Spirometri dan sebelum TOTAL. Rincian teknis tiket ini khusus rawat inap; tarif JD Echo rawat jalan AR-194 tidak diubah.

Query Echo menjumlahkan BHP transaksi pada `rawat_inap_dr`, `rawat_inap_drpr`, dan `rawat_inap_pr`, yang dihubungkan ke `jns_perawatan_inap` melalui `kd_jenis_prw` dan memenuhi `LOWER(nm_perawatan) LIKE '%echo%'`. Query dibatasi oleh daftar nomor rawat/filter laporan yang sama dengan komponen lain.

Sumber nilai adalah `bhp` transaksi, bukan tarif master. NULL dianggap nol; transaksi berulang tetap dijumlahkan sebagai transaksi terpisah. BHP Echo yang bernama mengandung BHP dikeluarkan dari agregasi BHP umum agar tidak terhitung ganda. Sumber dan fallback tarif master BHP non-Echo tetap mengikuti aturan sebelumnya.

`echo` dimasukkan satu kali dalam `total_biaya_laporan`; margin tetap `claim - total_biaya_laporan`. Saat Hitung/Hitung Ulang, nilainya disimpan sebagai `calc_echo`. Snapshot lama tidak dihitung ulang massal.

## Skema dan penerapan

Spesifikasi kolom:

```sql
ALTER TABLE `lap_keuangan_bpjs`
ADD COLUMN `calc_echo` decimal(16,2) DEFAULT NULL AFTER `calc_spirometri`;
```

Pemeriksaan awal menunjukkan kolom belum ada. Pengguna kemudian menerapkan DDL secara manual pada 4 Desember 2026. Verifikasi ulang melalui `--verify` pada koneksi aplikasi menghasilkan `ready: true`: tipe decimal(16,2), nullable, DEFAULT NULL, serta posisi sesudah `calc_spirometri` dan sebelum `calc_total_biaya_laporan` sudah sesuai. Alat verifikasi hanya membaca metadata dan tidak menjalankan DDL tambahan.

Alat migrasi CLI tersedia:

```powershell
C:\xampp\php\php.exe maintenance\keuangan_ranap_echo_schema.php --sql
C:\xampp\php\php.exe maintenance\keuangan_ranap_echo_schema.php --preflight
# Jalankan hanya sesudah persetujuan perubahan skema produksi:
C:\xampp\php\php.exe maintenance\keuangan_ranap_echo_schema.php --apply
C:\xampp\php\php.exe maintenance\keuangan_ranap_echo_schema.php --verify
```

Migrasi idempoten dan memeriksa tipe decimal(16,2), nullable, DEFAULT NULL, serta posisi sesudah `calc_spirometri` dan sebelum `calc_total_biaya_laporan`. Jika kolom atau urutan yang sudah ada tidak sesuai, alat menolak perubahan otomatis. Tidak ada UPDATE data lama atau hitung ulang pasien.

Kode halaman tidak menambahkan `calc_echo` otomatis. Sebelum migrasi, proyeksi laporan mengembalikan Echo = 0 dan kalkulasi tanpa biaya Echo tetap dapat disimpan. Kalkulasi dengan biaya Echo bukan nol ditolak sebelum perubahan konteks klaim/penyimpanan, disertai petunjuk migrasi, agar tidak ada hasil setengah tersimpan. Nilai NULL pada kolom yang sudah ditambahkan dibaca/ditampilkan sebagai 0.

## File

- `laporan_keuangan_ranap_echo_helper.php`: SQL Echo/BHP, inspeksi skema, dan migrasi khusus.
- `laporan_keuangan_ranap_helper.php`: query kalkulasi, pemetaan cache, fallback laporan, penjagaan penyimpanan, dan total biaya.
- `laporan_keuangan_ranap.php`: header, colgroup, isi tabel, hasil kosong, dan baris belum dihitung menjadi 62 kolom.
- `export_laporan_keuangan_ranap.php`: urutan kolom dan fallback NULL yang sama dengan web.
- `maintenance/keuangan_ranap_echo_schema.php`: CLI preflight/apply/verify.

## Pengujian

```powershell
C:\xampp\php\php.exe tests\keuangan_ranap_echo_test.php
C:\xampp\php\php.exe tests\keuangan_ranap_echo_test.php --fixtures
C:\xampp\php\php.exe tests\keuangan_ranap_dpjp_test.php
C:\xampp\php\php.exe -d extension=zip tests\keuangan_ralan_echo_test.php
```

- 26 pemeriksaan offline dan 48 pemeriksaan fixture SQL lulus.
- Fixture SQL mencakup tiga sumber, variasi nama/huruf, BHP Echo yang juga mengandung BHP, transaksi berulang, NULL/zero transaksi dengan tarif master berbeda, filter nomor rawat, dan BHP non-Echo dengan fallback master.
- Migrasi, penyimpanan baru/ulang, NULL historis, penolakan penulisan Echo sebelum migrasi, serta penyimpanan non-Echo sebelum migrasi diuji pada temporary tables satu koneksi. Salinan master identik dipakai karena MariaDB tidak mengizinkan referensi berulang pada temporary table yang sama dalam UNION.
- Dua query utama dipersiapkan pada MariaDB aktif untuk memeriksa validitas SQL; SELECT pasien tidak dieksekusi dan SET SESSION tidak dijalankan pada pemeriksaan ini.
- Renderer web dan SpreadsheetML aktual diperiksa menggunakan data buatan untuk baris baru, NULL historis, belum dihitung, jumlah/urutan 62 kolom, Echo, TOTAL, MARGIN, dan hasil kosong. Bagian autentikasi/pengambilan data pada fixture render diganti sumber buatan; ini bukan pengujian endpoint produksi.
- 25 pemeriksaan browser Edge headless lulus pada 1440, 1024, dan 390 px: DataTables, jumlah/urutan kolom, nilai Echo baru/lama, pencarian, overflow, serta exception/dialog JavaScript.
- Regresi AR-193: 176 pemeriksaan lulus. Regresi AR-194 offline: 89 pemeriksaan lulus. PHP lint dan git diff --check lulus.

Tidak ada data pasien produksi yang diubah selama pengujian. Setelah migrasi disetujui dan selesai, gunakan Hitung/Hitung Ulang untuk episode yang dipilih agar Echo, TOTAL, MARGIN, dan hasil ekspor memakai kalkulasi baru.
