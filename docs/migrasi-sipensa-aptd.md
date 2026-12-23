# Penunjang Sarana & Prasarana APTD

Acuan: [SDD Migrasi SIPENSA RSPI ke APTD RSPI](https://pelitainsani.atlassian.net/wiki/x/AQBdBg), versi 1, 21 Desember 2026.

Menu utama **Penunjang Sarana & Prasarana** di sidebar APTD membuka `main_app/main_app.php?page=sarpras`. Sesuai [AR-219](https://pelitainsani.atlassian.net/browse/AR-219), Dashboard, Daftar Pengajuan, Laporan Rekap, Manajemen User dan Log Audit menjadi submenu di bawah grup tersebut. Halaman memakai sidebar, topbar dan tema utama APTD. Dashboard, antrean, detail, persetujuan PJ, Keuangan, pelaksanaan, lampiran, laporan dan administrasi diproses server-side. Tidak ada endpoint REST, login kedua, atau pembuatan pengajuan baru.

## Akun dan izin

Identitas login, level, `akses_menu` dan status aktif dibaca ulang oleh guard APTD dari `sik9.tb_users` setiap request. Admin dapat membuka modul untuk mengatur identitas pegawai dan 15 permission. Akun non-admin harus diberi menu `sarpras` melalui **CRUD User APTD** dan izin melalui **Manajemen User** di modul Sarpras. Penambahan izin modul tidak otomatis membuka akses menu APTD. Modul tidak membuat akun/password atau mengubah tabel `tb_users`.

Sidebar dan direktori Beranda menampilkan submenu berdasarkan izin Sarpras pengguna. Akses `sarpras` tetap satu pilihan pada pengaturan `akses_menu`; URL lama tetap berlaku. Halaman detail mengaktifkan submenu Daftar Pengajuan. Formulir, handler media/AJAX dan ekspor disiapkan sebelum HTML layout dikirim, sementara konten halaman dirender di dalam shell APTD. CSS komponen dibatasi pada `.sarpras-module` agar tidak mengubah sidebar, topbar atau modul lain. Perubahan AR-219 tidak memerlukan migrasi database tambahan.

Sebelum admin memiliki extension lokal, ia mendapat 15 izin untuk bootstrap. Setelah extension tersimpan, izin yang disimpan berlaku. Hubungkan NIK pegawai aktif sebelum melakukan keputusan, unggahan atau rekonsiliasi. Admin tidak dapat menonaktifkan atau mencabut izin administrasi akun sendiri. Setiap mutasi memerlukan token CSRF sesi APTD; keputusan pengajuan juga memerlukan versi terkini.

## Penyimpanan dan konfigurasi

Tambahkan ke `.env` APTD dengan kredensial server yang benar:

```dotenv
SARPRAS_DB_HOST=192.168.1.108
SARPRAS_DB_PORT=3306
SARPRAS_DB_NAME=aptd_rspi
SARPRAS_DB_USER=nama_user_lokal
SARPRAS_DB_PASSWORD=isi_password
SARPRAS_SYNC_ENABLED=0
SIMRS_SYNC_ENABLED=0
```

Sumber SIMRS menggunakan koneksi APTD `DB_SERVER2`, `DB_USERNAME2`, `DB_PASSWORD2`, `DB_DATABASE2` dan opsional `DB_PORT2`. Schema sumber tidak dimigrasikan. Target metadata harus terpisah dari database sumber.

Sesuai [AR-220](https://pelitainsani.atlassian.net/browse/AR-220), `SIMRS_SYNC_ENABLED` juga didukung sebagai nama konfigurasi. Jika `SARPRAS_SYNC_ENABLED` tersedia, nilai spesifik modul tersebut memiliki prioritas, termasuk nilai `0`. Sinkronisasi hanya aktif untuk nilai persis `1`; tanpa konfigurasi, sinkronisasi tetap nonaktif. Konfigurasi tidak menyimpan keputusan dan tidak menjalankan sinkronisasi otomatis: penulisan status SIMRS tetap memerlukan validasi Keuangan oleh pengguna berizin.

Pada pelaksanaan AR-220 tanggal 23 Desember 2026, kedua flag di `.env` APTD lokal dan `192.168.1.108/aptd_rspi` diatur ke `1`. File `.env` dilindungi `.htaccess` dan tidak dimasukkan Git. Konfigurasi portal SIPENSA lama tidak diubah. Koneksi `192.168.1.4/sik9`, tabel sumber InnoDB dan izin UPDATE telah diperiksa secara baca-saja; tidak ada keputusan pengajuan asli yang diubah untuk pengujian.

Pada pemeriksaan awal AR-220, file modul baru belum tersedia di server. Setelah instruksi pemasangan langsung, pada 23 Desember 2026 modul Sarpras beserta integrasi AR-219 dan konfigurasi AR-220 telah dipasang ke `C:/xampp/htdocs/aptd_rspi` di server `192.168.1.108`. URL aksesnya `http://192.168.1.108/aptd_rspi/`. Pemasangan mencakup 54 file, termasuk dua foto yang dirujuk database; tujuh file lama dicadangkan sebelum diperbarui. File modul lain dan konfigurasi koneksi server dipertahankan.

Verifikasi server lulus untuk dashboard APTD, detail pengajuan `PI20261210001`, pembuatan PDF dan XLSX, dua file foto, kesiapan schema dan flag sinkronisasi aktif. Semua 54 hash file cocok dengan paket, jumlah baris enam tabel Sarpras tetap sama, dan record contoh SIMRS tetap sama. Pengujian server menggunakan pembacaan data; tidak menyimpan keputusan Keuangan asli. Installer satu kali dan tiga bagian paket telah dihapus, akses tanpa sesi tetap diarahkan ke login, serta konfigurasi, direktori kode privat dan cadangan ditolak melalui HTTP.

Cadangan pemasangan tersimpan di server pada `storage/sarpras/deploy-sarpras-20261223-051432-409402f2/`, dilindungi `.htaccess`. Direktori `original/` memuat versi tujuh file lama dan `manifest.json` mencatat hash file untuk penelusuran/pemulihan. Pemasangan tidak melakukan impor ulang akun/audit, tidak mengubah keputusan, serta tidak mengubah konfigurasi portal SIPENSA lama. Akun `232.271116` tetap ditangani analis sesuai arahan pengguna.

Enam tabel lokal: `sipensa_users_ext`, `sipensa_pengajuan_meta`, `sipensa_validasi_keuangan`, `sipensa_lampiran`, `sipensa_audit_log`, `sipensa_sync_jobs`. Kolom bisnis lama dipertahankan supaya persetujuan final, versi, tanggal, lampiran dan jurnal tidak berubah. Tidak ada foreign key lintas server. Kunci lampiran ditentukan dari keputusan Keuangan/status selesai.

Storage default `storage/sarpras`, dilindungi `.htaccess`. Dapat dipindahkan ke luar document root menggunakan `SARPRAS_STORAGE_PATH` absolut. Beri akun Apache izin tulis pada direktori ini. Jika server tidak menggunakan Apache, wajib blokir akses HTTP ke storage, direktori `app`, library dan maintenance. Foto diakses melalui handler `media` yang memeriksa sesi, izin dan cakupan pengajuan; format JPG/PNG/WebP maksimum 5 MB/20 MP di-encode ulang menjadi JPEG.

## Pemasangan dan pemindahan data

1. Backup database lokal SIPENSA, database lokal APTD, storage SIPENSA dan file aplikasi. Jadwalkan penghentian perubahan di SIPENSA dan modul APTD selama cutover. Periksa schema pelaksanaan SIPENSA sudah versi terbaru; importer menolak status pelaksanaan lama yang belum dimigrasikan.
2. Dari direktori APTD, jalankan `php maintenance/sarpras/migrate.php --check` (opsi bawaan juga hanya check), lalu `php maintenance/sarpras/migrate.php --apply` pada target yang sudah diverifikasi. Database target harus sudah ada. Perintah hanya membuat tabel lokal yang belum tersedia; schema parsial yang tidak sesuai harus diperiksa, bukan ditimpa otomatis. DDL MySQL tidak dapat di-rollback, sehingga pemasangan dapat diulang jika terhenti.
3. Buat JSON privat di luar document root yang memetakan **semua ID akun SIPENSA ke ID akun APTD**. Contoh `{"1":42,"2":57}`. Verifikasi pemetaan bersama administrator; jangan menyamakan ID hanya karena nilainya sama. Aktor audit dan jurnal ikut dipetakan. Akun APTD tujuan harus sudah ada. Jika beberapa akun lama digabung ke satu akun APTD, tentukan akun SIPENSA utama secara eksplisit, misalnya `{"accounts":{"1":1,"5":1},"primary":{"1":5}}`. NIK, status aktif dan izin tujuan mengikuti akun utama; izin tidak digabung otomatis. ID aktor audit/jurnal dipetakan, sedangkan NIK aktor historis tetap asli.
4. Atur environment `SARPRAS_IMPORT_HOST`, `SARPRAS_IMPORT_PORT`, `SARPRAS_IMPORT_DB`, `SARPRAS_IMPORT_USER`, `SARPRAS_IMPORT_PASSWORD` ke database SIPENSA lama. Importer membaca konfigurasi `.env` APTD, tetapi variabel environment proses memiliki prioritas. Gunakan akun sumber read-only.
5. Jalankan `php maintenance/sarpras/import.php --map=C:/private/account-map.json --source-storage=C:/xampp/htdocs/sipensa-rspi/storage` untuk pratinjau. Target harus kosong, termasuk extension akun; lakukan impor sebelum admin menyimpan konfigurasi modul. Periksa jumlah akun, metadata, persetujuan, audit, jurnal dan foto.
6. Ulangi perintah dengan `--apply`. Pembacaan sumber memakai snapshot read-only; penulisan enam tabel target memakai transaksi. Importer memeriksa keberadaan foto dan verifikasi hash salinannya. Kegagalan membatalkan transaksi target dan menghapus file baru. Impor ulang ke target berisi data ditolak agar riwayat tidak terduplikasi. Impor tidak memperbarui SIMRS.
7. Beri akses menu Sarpras pada akun APTD yang dipetakan. Uji login akun PJ/Keuangan, foto, riwayat final, laporan dan jurnal. Setelah cutover disetujui, atur `SARPRAS_SYNC_ENABLED=1` untuk mengaktifkan finalisasi Keuangan. Hentikan penggunaan portal SIPENSA lama agar keputusan tidak dikerjakan dari dua aplikasi.

Perubahan file aplikasi ini tidak menjalankan DDL maupun pemindahan data operasional secara otomatis. Kredensial, pemetaan akun dan file storage server perlu diverifikasi saat pemasangan.

## Sinkronisasi dan pemulihan

PJ hanya menyimpan keputusan lokal. Keuangan menulis jurnal terlebih dahulu, kemudian menjalankan transaksi lokal dan transaksi tabel `pengajuan_inventaris` SIMRS (harus InnoDB). Kegagalan update SIMRS membatalkan keputusan lokal dan mempertahankan jurnal `failed`. Jika commit SIMRS berhasil tetapi commit lokal gagal/tidak pasti, jurnal `pending` memblokir perubahan pengajuan sampai diperiksa.

**Log Audit → Rekonsiliasi jurnal** hanya memulihkan keputusan lokal ketika status SIMRS, versi, nilai keputusan dan jurnal sesuai. Rekonsiliasi tidak menulis SIMRS, tidak mengganti keputusan final, serta menandai konflik `review` untuk pemeriksaan manual. Keputusan Keuangan mengunci survei. Penutupan pelaksanaan memerlukan catatan, foto BAST, dan referensi SPK/faktur serta nilai realisasi untuk pengajuan beranggaran.

## Verifikasi

```text
php tests/sarpras_test.php
php tests/sarpras_config_test.php
node tests/sarpras_http.mjs
php tests/sarpras_import_test.php
php tests/user_access_test.php
```

Fixture memakai database baru bernama `aptd_sarpras_test_*` atau `aptd_sarpras_import_*` di loopback; tidak memakai database operasional. Uji HTTP memulai server PHP loopback pada port 18972, memerlukan Node dengan FormData/fetch dan PHP GD/PDO MySQL. Uji import memerlukan PHP `proc_open`. Jalankan dari workspace yang juga memiliki sumber `sipensa-rspi` untuk fixture schema lama.

Alur dan HTTP diuji secara otomatis; pemasangan server aktif dan tampilan browser pada perangkat fisik perlu verifikasi saat UAT.

Verifikasi AR-219: 47 pemeriksaan alur/akses modul, 33 pemeriksaan HTTP melalui shell APTD, 28 pemeriksaan browser Chrome headless, dan 1.475 pemeriksaan regresi akses lulus. Browser diuji pada viewport 1440×1000, 768×1024 dan 390×844: satu sidebar/topbar APTD, submenu aktif, izin, direktori Beranda, filter, drawer dan tidak ada overflow halaman. Pengujian menggunakan database fixture loopback, tanpa perubahan database operasional. Pengujian ini tidak menyatakan pemasangan perubahan file AR-219 ke server sudah dilakukan.

CSS terisolasi di `assets/sarpras/aptd.css`; jika komponen sumber di `app.css` atau `theme.css` diperbarui, jalankan `node maintenance/sarpras/build-styles.cjs` untuk membangun ulang stylesheet APTD. Skrip tersebut tidak mengakses database.

Verifikasi AR-220: 10 pemeriksaan prioritas konfigurasi, 54 pemeriksaan alur/akses dan 33 pemeriksaan HTTP lulus pada fixture loopback. Pengujian mencakup flag nonaktif, izin Keuangan, persetujuan penuh/sebagian, penolakan, jurnal dan rollback. Uji baca halaman detail nyata `PI20261210001` pada kode APTD lokal berhasil dengan flag aktif dan isi record SIMRS tetap sama. Akses HTTP ke `.env` APTD server ditolak dengan status 403, sedangkan halaman login server tetap merespons 200.
