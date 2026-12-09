# AR-197 — Navigasi dan akses menu

[Tiket AR-197](https://pelitainsani.atlassian.net/browse/AR-197)

Sidebar dapat ditutup pada desktop dan dibuka sebagai panel pada layar kecil. Beranda menjadi Direktori Modul dengan pencarian dan pengelompokan layanan. Keduanya memakai katalog rute yang sama dan hanya menampilkan grup dengan menu yang dapat diakses.

Daftar JSON `tb_users.akses_menu` mengatur akses menu, termasuk ekspor dan detail yang dipetakan. `["*"]` atau level `admin` memberi akses penuh. Akun lama dengan kolom NULL masih memakai preset level. Saat admin menyimpan pilihan, `[]` berarti semua menu dicabut. Form edit membuka pilihan yang tersimpan, sedangkan perubahan level mengisi ulang centang dengan preset level baru. Tindakan sensitif seperti menyimpan diagnosa dan klaim atau menghitung laporan keuangan memiliki aturan tindakan tersendiri. Akun dengan akses penuh juga dapat menjalankan tindakan tersebut.

## Penerapan

AR-197 diterapkan pada 7 Desember 2026 di `C:\xampp\htdocs\aptd_rspi`, setelah konversi pada database `192.168.1.4 / sik9` disetujui. Basis checkout adalah commit `a0b61d9`. Sebanyak 24 berkas aplikasi, pemeliharaan, dan pengujian disalin dari checkout staging dan diverifikasi terhadap sumbernya.

Pemeriksaan baca saja pada `192.168.1.4 / sik9` tanggal 7 Desember 2026 menemukan dua akun dengan JSON akses tambahan dari sistem lama. Konversi menggabungkan preset lama dengan pilihan tambahan tersebut. Perbandingan izin rute sebelum dan sesudah menghasilkan 7 dan 14 izin pada masing-masing akun, tanpa izin yang bertambah atau hilang. Akun dengan NULL tidak perlu dikonversi. Tiga rute ekspor lama sudah terdaftar tetapi berkasnya tidak ada pada commit dasar (`export_blmSEP`, `export_sdhSEP`, dan `export_top_10_poli_ralan`).

Proses konversi yang digunakan:

1. Siapkan rencana dari koneksi yang digunakan aplikasi. Perintah ini hanya membaca data.

   ```powershell
   C:\xampp\php\php.exe maintenance\AR-197-migrate-menu-access.php --plan
   ```

2. Saat konversi disetujui, hindari penyimpanan akun dari form lama selama perpindahan versi. Gunakan hash rencana yang diperiksa, lalu pasang kode AR-197 ke checkout aktif. Jika daftar lama berubah, alat menolak transaksi dan meminta rencana baru. Simpan cadangan `id_users` dan `akses_menu` akun terdampak untuk pemulihan.

   ```powershell
   C:\xampp\php\php.exe maintenance\AR-197-migrate-menu-access.php --apply=HASH_RENCANA
   ```

   Jalankan konversi sekali sebelum form AR-197 dipakai. Daftar eksplisit yang dibuat setelah AR-197 aktif sudah menggunakan semantik baru.

3. Uji login admin dan satu akun terbatas. Periksa menu yang diizinkan, akses langsung ke laporan dan ekspor terkait, serta respons 403 untuk rute yang dicabut.

Konversi berhasil menyimpan daftar menu untuk dua akun. Pemeriksaan sesudah pemasangan mengonfirmasi bahwa kedua akun tetap memiliki izin yang sama untuk 7 dan 14 rute. Tidak diperlukan perubahan skema. Cadangan daftar akses lama berada di checkout staging yang ditolak Apache dengan HTTP 403.

## Pengujian

- 1.555 pemeriksaan akses lulus dengan akun buatan dan temporary table. Cakupan mencakup simpan, pencabutan, wildcard, penolakan tanpa identitas, rute turunan, dan perbandingan izin sebelum/sesudah konversi.
- 20 pemeriksaan Edge lulus pada 1440, 1024, dan 390 px untuk sidebar, pencarian, filter berdasarkan izin, status rute yang dicabut, dan formulir preset. Halaman dirender dengan akun buatan.
- Regresi kalkulasi Echo rawat inap dan jalan secara offline lulus. PHP lint, sintaks JavaScript, dan pemeriksaan whitespace Git lulus.
- 24 pemeriksaan login dan keamanan sesi lulus pada server fixture terisolasi.
- Pemeriksaan HTTP pada aplikasi aktif mengonfirmasi pengalihan ke login untuk pengunjung tanpa sesi, HTTP 403 pada URL langsung Beranda, ekspor dan detail, serta HTTP 200 untuk CSS dan JavaScript sidebar.
- Jira menyediakan dua referensi gambar sebaris dalam deskripsi. Isi gambar tidak tersedia melalui daftar lampiran konektor, sehingga tampilan dibuat berdasarkan kriteria tertulis.
