# Dashboard Pengajuan Cuti

Implementasi berdasarkan [SDD Dashboard Pengajuan Cuti APTD RSPI](https://pelitainsani.atlassian.net/wiki/x/AYAoBg), ditambah penegasan pengguna pada 11 Desember 2026:

- Penolakan Kepala Ruangan menghentikan verifikasi lanjutan Kepegawaian sesuai AR-212.
- Kepala Ruangan memilih pegawai dari daftar pegawai yang sudah tersedia; hanya pegawai AKTIF dapat ditambahkan.

## Akses dan penyiapan akun

Menu **Input Data → Dashboard Pengajuan Cuti**, alamat `main_app/main_app.php?page=cuti_dashboard`.

Admin mendapatkan menu bawaan. Pengguna lain memerlukan centang **Dashboard Pengajuan Cuti** pada **Administrasi → CRUD User** serta master peran cuti aktif. Hak menu saja, termasuk pilihan akses penuh, tidak menjadikan pengguna Admin/Kepegawaian dalam modul cuti. Peran bisnis berasal dari `cuti_master_pj`; level `admin` menjadi Admin modul.

Pada **Set Kepala Ruangan → Tambah Master Peran**, cari akun melalui dropdown Akun APTD (nama atau username). Sesuai [AR-205](https://pelitainsani.atlassian.net/browse/AR-205), `tb_users.username` dicocokkan dengan `pegawai.nik`. Jika pegawai terkait AKTIF, Pegawai AKTIF terpilih otomatis, Jabatan / Unit diisi dari `pegawai.jbtn`, dan Status menjadi Aktif. Pengguna tetap dapat mengoreksi pilihan pegawai, jabatan, serta status sebelum menyimpan. Sesuai AR-213, pasangan akun/NIK yang sama dapat memiliki dua entri: satu Kepegawaian dan satu Kepala Ruangan. Peran Kepegawaian/Kepala Ruangan tetap dipilih pengguna; jabatan tidak otomatis menentukan peran.

Dropdown Pegawai AKTIF juga dapat dicari dan memuat seluruh pegawai AKTIF, termasuk yang berada di luar halaman pertama daftar pegawai. Mengganti pegawai pada form tambah mengisi jabatan pegawai yang baru. Jika username tidak cocok atau pegawai terkait nonaktif, autofill lama dibersihkan dan pesan menjelaskan bahwa pegawai AKTIF perlu dipilih manual. Baris Cari Pegawai dan paginasi pemilihan pegawai terpisah sudah dihapus dari form master; filter daftar cuti dan mapping tetap tersedia.

Koreksi manual NIK tidak dipaksa kembali ke username saat penyimpanan. Validasi server tetap mensyaratkan akun dan pegawai aktif untuk master baru. Data tersimpan pada form edit dan nilai manual setelah validasi gagal tidak ditimpa autofill saat halaman dibuka. Aset Select2 untuk modul cuti tersedia lokal di `assets/assets-admin/vendor/select2` agar pencarian dropdown tidak bergantung pada CDN.

Sesuai [AR-206](https://pelitainsani.atlassian.net/browse/AR-206), akun aktif dengan `level='admin'` dapat langsung mengakses Daftar Cuti, Mapping Pegawai, Rekap Cuti, Set Kepala Ruangan, dan Log Audit tanpa wajib terdaftar di master peran atau terhubung ke pegawai. Tidak ada banner pemblokiran maupun pengalihan paksa ke master. Jika Admin memiliki master opsional yang nonaktif atau pegawai terkait sudah tidak AKTIF, hak Admin tetap berasal dari level akun. Akun Admin yang dinonaktifkan pada `tb_users` tetap ditolak.

Admin boleh mengelola, menonaktifkan, atau menghapus master opsional miliknya sendiri tanpa kehilangan akses modul. Aturan mapping yang harus dilepas sebelum master Kepala Ruangan dihapus tetap berlaku. Kepegawaian tetap dilindungi dari penghapusan/penonaktifan master miliknya sendiri. Pengguna non-Admin tetap wajib memiliki izin menu, master peran aktif, serta pegawai AKTIF. Pilihan akses menu penuh atau pemalsuan level dalam sesi tidak menggantikan level akun dari database.

Jika Admin tidak mempunyai hubungan pegawai aktif, kolom NIK aktor tetap kosong; sistem tidak membuat NIK pengganti. Log audit tetap mencatat nama akun, peran ADMIN, serta `id_user` pada detail JSON. Untuk verifikasi final tanpa NIK, tampilan menunjukkan **Admin (lihat log audit)**. Akses Admin tidak mengubah aturan keputusan: tahap pertama tetap oleh Kepala Ruangan, finalisasi menunggu tahap pertama, penolakan Kepala Ruangan tidak dapat disetujui, dan keputusan yang tersimpan tetap terkunci.

Sesuai [AR-209](https://pelitainsani.atlassian.net/browse/AR-209), Admin dapat sekaligus bertindak sebagai verifikator Kepala Ruangan jika memiliki master aktif berperan `PENANGGUNG_JAWAB`, terhubung ke pegawai AKTIF, dan pengaju berada pada mapping milik Admin tersebut. Identitas perannya tetap `ADMIN`; kemampuan verifikasi pertama ditambahkan terpisah, sehingga akses master, rekap, audit, dan finalisasi tidak hilang. Admin yang belum terdaftar, memiliki master Kepegawaian, master nonaktif, atau pegawai terkait nonaktif tetap memperoleh akses umum Admin tetapi tidak mengambil alih verifikasi Kepala Ruangan.

Pada baris yang memenuhi syarat, form **Verifikasi Kepala Ruangan** memakai handler tahap pertama. Persetujuan tahap pertama terkunci dan status SIMRS tetap Proses Pengajuan. Admin dapat memakai form **Verifikasi Final** yang tampil kemudian sesuai aturan tahap kedua; ini merupakan tindakan terpisah. Sesuai [AR-212](https://pelitainsani.atlassian.net/browse/AR-212), penolakan tahap pertama langsung memperbarui SIMRS menjadi Ditolak dan menghentikan verifikasi; kedua keputusan final tidak tersedia di UI dan ditolak server.

Daftar Admin tetap memuat seluruh pengajuan, tetapi tombol tahap pertama hanya muncul untuk pegawai dalam mapping Admin sendiri. Mapping Kepala Ruangan lain tidak memberikan kewenangan tersebut. Server memeriksa ulang master, pegawai, akun, mapping, dan status keputusan saat POST, termasuk ketika mapping dicabut setelah halaman dibuka. Parameter NIK atau kemampuan verifikator dari klien tidak digunakan untuk menentukan identitas aktor. Aturan Kepala Ruangan non-Admin tetap berlaku.

Verifikasi pertama Admin dicatat sebagai `VERIFY_PJ` dengan referensi nomor pengajuan, NIK/nama aktor, peran `ADMIN`, ID akun pada `detail_json.id_user`, keputusan, catatan, dan detail tahap `KEPALA_RUANGAN`. Verifikasi final memakai `VERIFY_FINAL` dengan tahap `KEPEGAWAIAN`. Pengiriman ulang tidak menimpa keputusan atau menggandakan audit keputusan. Penghapusan master tidak menghapus riwayat verifikasi/audit. AR-209 tidak memerlukan migrasi database.

Admin dan Kepegawaian dapat mengelola master dan mapping semua Kepala Ruangan. Kepala Ruangan hanya mengelola mapping atas namanya sendiri dan hanya melihat/memverifikasi cuti pegawai dalam mapping itu. Sesuai skema SDD, pasangan Kepala Ruangan–pegawai unik; seorang pegawai dapat ada pada lebih dari satu Kepala Ruangan. Keputusan pertama yang berhasil tersimpan tetap mengunci tahap pertama untuk semua Kepala Ruangan tersebut.

Mapping berasal dari daftar pegawai SIMRS, bukan input NIK bebas atau penambahan pegawai baru. Centang pegawai lalu Simpan; pilihan halaman lain tetap dipertahankan. Untuk melepaskan mapping, centang pegawai lalu Hapus. Simpan pilihan sebelum berpindah halaman. Daftar **Pegawai yang sudah dipetakan** juga memuat pegawai nonaktif agar mapping lamanya dapat dilepas. Admin/Kepegawaian dapat melepas mapping milik Kepala Ruangan yang sudah nonaktif, tanpa mengizinkan penambahan baru.

## Peran ganda Kepegawaian dan Kepala Ruangan (AR-213)

Sesuai [AR-213](https://pelitainsani.atlassian.net/browse/AR-213), satu pasangan akun APTD/NIK dapat memiliki **satu entri KEPEGAWAIAN dan satu entri PENANGGUNG_JAWAB**. Tambahkan peran kedua melalui form Tambah Master Peran dengan pasangan akun/NIK yang sama. Jabatan/unit dan status aktif dikelola pada masing-masing entri. Mengganti label jabatan tidak mengizinkan duplikat peran yang sama. Satu akun tidak boleh memakai dua NIK dan satu NIK tidak boleh dipakai dua akun; koreksi manual hubungan akun/NIK pada pendaftaran pertama tetap tersedia sesuai AR-205. Mapping tetap berdasarkan NIK Kepala Ruangan.

Sistem membaca semua entri peran, menggabungkan kemampuan dari entri aktif yang pegawainya AKTIF, dan memeriksa ulang saat POST. Akun dengan kedua peran tampil sebagai **KEPEGAWAIAN + KEPALA RUANGAN** dan tetap memperoleh Set Kepala Ruangan, Mapping Pegawai, Rekap Cuti/PDF serta pemantauan seluruh pengajuan. Tombol verifikasi Kepala Ruangan hanya muncul untuk mapping miliknya sendiri. Persetujuan pertama dan keputusan final tetap dua tindakan terpisah, termasuk bila dilakukan akun yang sama. Penolakan pertama tetap mengikuti AR-212 dan menghentikan finalisasi.

Peran utama audit akun ganda tetap KEPEGAWAIAN; detail JSON memuat `roles` aktif dan tahap tindakan untuk membedakan `VERIFY_PJ` dari `VERIFY_FINAL`. Admin tetap beridentitas ADMIN dengan akses umum meskipun master opsionalnya kosong/nonaktif. Pembuatan, perubahan, dan penghapusan tiap entri peran memakai referensi `id_pj` terpisah pada `MASTER_CREATE`, `MASTER_UPDATE`, dan `MASTER_DELETE`, lengkap dengan nilai sebelum/sesudah yang relevan.

Menonaktifkan atau menghapus peran Kepala Ruangan tidak mencabut peran Kepegawaian yang masih aktif. Kepala Ruangan yang masih memiliki mapping harus melepas mapping sebelum entri perannya dihapus. Menghapus entri Kepegawaian tidak mensyaratkan pelepasan mapping milik entri Kepala Ruangan yang berbeda. Perlindungan Kepegawaian dari penghapusan/penonaktifan/pencabutan peran miliknya sendiri tetap berlaku; Admin dapat mengelolanya. Jika hanya peran Kepala Ruangan aktif, akses kembali ke cakupan Kepala Ruangan dan master ditolak; sesuai AR-214, rekap/PDF tetap tersedia hanya untuk pegawai hasil mapping. Riwayat keputusan dan audit tidak dihapus bersama master.

Skema terbaru mempertahankan `id_pj` sebagai PRIMARY KEY AUTO_INCREMENT dan memakai `UNIQUE(id_user_aptd,peran_cuti)` serta `UNIQUE(nik_pegawai,peran_cuti)`. Relasi berikut menggantikan batas satu baris master per akun/NIK pada SDD awal; SIMRS tetap hanya dirujuk secara logis dari database berbeda.

```mermaid
erDiagram
    TB_USERS_SIMRS ||--o{ CUTI_MASTER_PJ_APTD : memiliki_peran
    PEGAWAI_SIMRS ||--o{ CUTI_MASTER_PJ_APTD : identitas_pegawai
    PEGAWAI_SIMRS ||--o{ CUTI_MAPPING_PEGAWAI_APTD : kepala_ruangan
    CUTI_MASTER_PJ_APTD {
        int id_pj PK
        int id_user_aptd "unik bersama peran_cuti"
        varchar nik_pegawai "unik bersama peran_cuti"
        enum peran_cuti
        varchar jabatan_label
        tinyint is_aktif
    }
```

## Verifikasi dan konsistensi dua database

1. Pengajuan baru tetap dibuat di SIMRS. Modul tidak menyediakan pembuatan/penghapusan cuti.
2. Kepala Ruangan memilih Setujui/Tolak. Persetujuan tahap pertama dan audit tersimpan di APTD, dengan SIMRS tetap Proses Pengajuan. Penolakan langsung menyinkronkan status SIMRS menjadi Ditolak dan menghentikan proses.
3. Admin/Kepegawaian hanya dapat finalisasi setelah tahap pertama Disetujui. Bila Kepala Ruangan menolak, Admin/Kepegawaian hanya memantau; POST Setujui maupun Tolak ditolak server, termasuk ketika SIMRS masih menunggu sinkronisasi.
4. Keputusan final terkunci di APTD, kemudian status SIMRS diperbarui menjadi `Disetujui`/`Ditolak`.

Setiap tahap hanya dapat disimpan satu kali. Kunci transaksi dan indeks unik mencegah dua pengiriman menyimpan keputusan berbeda. Tidak ada handler reset/edit/hapus keputusan. Cuti yang sudah final di SIMRS sebelum ada verifikasi APTD ditampilkan sebagai riwayat, tanpa tombol verifikasi baru.

Dua koneksi database tidak memiliki satu transaksi atomik bersama. Karena itu `cuti_verifikasi` juga menyimpan outbox: `sync_status`, `sync_error`, `synced_at`, snapshot NIK pengaju dan hash rincian pengajuan. Keputusan akhir (penolakan Kepala Ruangan atau finalisasi Kepegawaian) beserta auditnya di-commit terlebih dahulu. Setelah SIMRS berhasil ditulis dalam permintaan yang sama, status sinkronisasi menjadi `DONE`. Kegagalan jaringan/tulis sumber atau acknowledgment lokal menyisakan `PENDING`; keputusan tetap terkunci. Admin/Kepegawaian dapat memakai **Ulangi Sinkronisasi**. Pengiriman ulang idempoten jika status SIMRS sudah sama dengan keputusan.

AR-212 berlaku untuk Kepala Ruangan biasa maupun Admin yang memenuhi syarat sebagai Kepala Ruangan bagi pegawai hasil mapping. Penolakan dicatat sebagai `VERIFY_PJ`, dengan identitas aktor, tahap `KEPALA_RUANGAN`, keputusan, catatan, serta `workflow_stopped=true`. `SYNC_DONE` mencatat status SIMRS dan `decision_stage=KEPALA_RUANGAN`. Sistem tidak membuat keputusan/audit Kepegawaian pengganti: `status_kepegawaian` tetap MENUNGGU di penyimpanan dan identitas/catatan/waktu verifikator SDM tetap kosong bila belum pernah memverifikasi. UI menampilkan **Tidak dilanjutkan**, status SIMRS sebenarnya, dan keadaan sinkronisasi. Riwayat verifikasi yang sudah ada tetap dipertahankan.

Penolakan tetap dapat dilihat Admin, Kepegawaian, dan Kepala Ruangan terkait sesuai mapping, termasuk melalui filter status Ditolak setelah sinkronisasi. Kepala Ruangan dapat menyinkronkan penolakannya sendiri sebagai bagian dari penyimpanan awal; pengulangan sinkronisasi melalui UI tetap untuk Admin/Kepegawaian. Jika sinkronisasi gagal, Kepala Ruangan melihat petunjuk menghubungi Admin/Kepegawaian. Pengulangan hanya mengirim keputusan yang sudah terkunci dan tidak menyediakan formulir verifikasi baru.

Penolakan Kepala Ruangan dari versi sebelumnya yang masih berstatus Proses Pengajuan dengan `sync_status=NONE` juga diblokir dari kedua aksi final. Admin/Kepegawaian dapat memakai **Ulangi Sinkronisasi** pada baris tersebut untuk menyelaraskan status menjadi Ditolak tanpa mengubah NIK, catatan, maupun waktu keputusan Kepala Ruangan. Tidak ada perubahan data otomatis saat membuka daftar, migrasi skema, atau pembaruan massal pengajuan lama.

Perubahan rincian SIMRS setelah verifikasi pertama diblokir pada finalisasi. Jika rincian berubah selama sinkronisasi atau status SIMRS berlawanan, status menjadi `CONFLICT`; modul tidak menimpa perubahan tersebut. Administrator harus memeriksa sumber, audit, dan keputusan yang terkunci. Tombol ulang tidak mengubah keputusan atau melewati pemeriksaan konflik.

Filter tanggal menggunakan irisan masa cuti, termasuk tanggal satu sisi dan lintas tahun. Daftar cuti, pegawai mapping, dan audit dipaginasi server, 25 baris per halaman. Dropdown pegawai pada form master memakai seluruh pilihan aktif. Ringkasan status untuk Admin/Kepegawaian mencakup seluruh periode. Pada ponsel filter bertumpuk dan tabel digeser mendatar; tindakan berada di kolom kanan.

## Peringatan sisa cuti Tahunan (AR-207)

Kolom **Pegawai / Pengajuan** memuat callout sisa cuti hanya pada baris dengan `urgensi='Tahunan'`, terlihat oleh Kepala Ruangan, Kepegawaian, dan Admin sesuai cakupan aksesnya. Perhitungan menggunakan `12 - SUM(pengajuan_cuti.jumlah)` per NIK, dengan kriteria sumber `status='Disetujui'` dan `urgensi='Tahunan'`.

Pengguna menegaskan pada 11 Desember 2026 bahwa perhitungan menggunakan **semua riwayat**, mengikuti kriteria [AR-207](https://pelitainsani.atlassian.net/browse/AR-207). Tidak ada pembatasan tahun, pengaruh pencarian/status/jenis/tanggal pada tabel, atau pengaruh halaman yang sedang dibuka. Data Tahunan yang telah Disetujui di SIMRS tetap dihitung walaupun tidak mempunyai riwayat verifikasi APTD. Pengajuan Proses Pengajuan/Ditolak dan jenis cuti selain Tahunan tidak dihitung.

Callout berlatar lembut menampilkan sisa hari, total terpakai dari jatah 12 hari, serta label **Semua riwayat**. Jika total terpakai 12 hari, tampil sisa 0 hari dan keterangan jatah telah habis. Jika total terpakai 15 hari, tampil sisa **-3 hari** beserta keterangan **Melampaui jatah 3 hari**; nilainya tidak disembunyikan dengan pembatas nol. Indikator ini merupakan informasi dan tidak menambahkan pembatasan persetujuan baru.

Agregasi dihitung sekali per halaman untuk NIK pada baris Tahunan yang memang boleh dilihat pengguna, dengan prepared statement. Tidak ada query saldo per baris, tabel/kolom penyimpanan baru, ataupun perubahan pada data cuti. Saldo dibaca ulang dari SIMRS ketika daftar dimuat. Persetujuan tahap pertama dan keputusan lokal yang masih menunggu sinkronisasi tidak mengurangi saldo; status sumber yang sudah Disetujui setelah finalisasi/sinkronisasi akan masuk perhitungan.

## Rekap Cuti dan PDF (AR-208 / AR-210 / AR-211 / AR-214 / AR-215)

Sesuai [AR-214](https://pelitainsani.atlassian.net/browse/AR-214), tab **Rekap Cuti** tersedia untuk Admin, Kepegawaian, dan Kepala Ruangan. Persyaratan izin menu, akun/master aktif, serta pegawai AKTIF untuk non-Admin tetap berlaku; pilihan akses menu penuh tidak menaikkan peran menjadi Kepegawaian. Kepala Ruangan tetap tidak memperoleh akses Set Kepala Ruangan atau Log Audit.

Untuk Kepala Ruangan, layar dan PDF hanya memuat pegawai AKTIF dari `cuti_mapping_pegawai` dengan `nik_pj` milik aktor yang sedang login. Pembatasan dipakai pada daftar pegawai, agregasi cuti, jumlah pegawai, total per urgensi, paginasi, dan pilihan tahun. Pegawai terpetakan tanpa cuti Disetujui tetap ditampilkan bernilai nol sesuai AR-208. Mapping kosong menghasilkan tabel kosong dan semua total nol. Mapping dibaca ulang setiap permintaan, termasuk saat PDF diunduh.

Filter **Bangsal** beserta daftar pilihannya disembunyikan untuk Kepala Ruangan. Server mengabaikan seluruh parameter bangsal dari klien, termasuk bentuk yang tidak valid; `nik_pj`, peran, maupun cakupan kiriman klien tidak menentukan cakupan rekap. Form dan tautan paginasi Kepala Ruangan mempertahankan tahun, pencarian nama, dan nomor halaman. Keterangan **Cakupan** di layar dan PDF menyebut nama, NIK, serta jabatan/unit Kepala Ruangan yang sebenarnya. Audit `EXPORT_RECAP_PDF` mencatat `scope_type=MAPPING`, NIK Kepala Ruangan, tahun, jumlah pegawai, dan total hari; filter bangsal kosong untuk cakupan ini.

Admin dan Kepegawaian tetap memperoleh cakupan seluruh pegawai AKTIF sesuai filter bangsal, dengan `scope_type=GLOBAL`. Akun ganda Kepegawaian + Kepala Ruangan mengikuti hak Kepegawaian selama peran tersebut aktif. Jika peran Kepegawaian dicabut/nonaktif dan Kepala Ruangan masih aktif, rekap otomatis terbatas mapping tanpa filter bangsal. Perubahan AR-214 tidak memerlukan migrasi database atau perubahan master/mapping produksi.

Sesuai [AR-215](https://pelitainsani.atlassian.net/browse/AR-215), input **Nama pegawai** tersedia bagi Admin, Kepegawaian, dan Kepala Ruangan. Parameter `nama` mencari bagian nama tanpa membedakan huruf besar/kecil, dengan panjang maksimal 100 karakter UTF-8. Spasi awal/akhir dibuang; input kosong/spasi menghapus filter nama. Pencarian hanya memakai `pegawai.nama`; NIK maupun nama departemen tidak ikut dicari. Karakter `%`, `_`, dan `!` diperlakukan sebagai teks biasa, bukan wildcard SQL; apostrof tetap aman melalui prepared statement. Bentuk parameter selain string, teks terlalu panjang, dan UTF-8 tidak valid ditolak dengan HTTP 422.

Filter nama digabungkan dengan tahun pengajuan, Bangsal untuk Admin/Kepegawaian, dan mapping Kepala Ruangan. Daftar, jumlah pegawai, total setiap urgensi, total keseluruhan, serta seluruh halaman PDF memakai filter yang sama. Pilihan tahun tetap tersedia sesuai cakupan peran tanpa dipersempit pencarian nama. Nama pegawai yang aktif dicari tetap terisi pada form dan terbawa ke halaman berikutnya; pencarian baru lewat Tampilkan memulai halaman pertama. Tombol Export PDF langsung memakai nama/tahun/checklist saat ini, termasuk perubahan yang belum ditekan Tampilkan. Layar dan PDF mencantumkan keterangan pencarian aktif, dan audit ekspor menambahkan nilai `nama` yang sudah dipangkas spasinya. Pencarian Kepala Ruangan tidak dapat membuka pegawai di luar mapping walaupun nama, NIK Kepala Ruangan, atau Bangsal pada URL dipalsukan. AR-215 tidak memerlukan migrasi database.

Sesuai keputusan pengguna pada 11 Desember 2026, filter **Tahun** menggunakan **`pengajuan_cuti.tanggal` (tanggal pengajuan)**. Default adalah tahun berjalan; pilihan juga mencakup tahun sebelumnya yang tercatat pada data, termasuk tahun dengan pengajuan yang belum disetujui. Tahun tidak valid, payload array, atau tahun mendatang ditolak. Pengajuan disaring dengan batas tanggal awal tahun sampai sebelum awal tahun berikutnya.

Sesuai [AR-210](https://pelitainsani.atlassian.net/browse/AR-210), rekap hanya menampilkan pegawai SIMRS dengan `pegawai.stts_aktif = 'AKTIF'`, termasuk yang jumlah cutinya nol. Aturan ini menggantikan cakupan semua status pada AR-208. Pegawai nonaktif tidak masuk baris, jumlah pegawai, maupun total hari pada tahun mana pun; status yang dipakai adalah status pegawai saat rekap dibuka. Query daftar dan agregasi sama-sama difilter, dan layar serta PDF memakai helper rekap yang sama. Nilai merupakan `SUM(jumlah)` hanya untuk status **Disetujui**, dikelompokkan per NIK dan urgensi. Kolom mengikuti seluruh opsi **ENUM** `pengajuan_cuti.urgensi` secara otomatis; urutannya mengikuti ENUM. Tersedia total tiap pegawai, total tiap urgensi, dan total seluruh pegawai aktif. Nilai sisa cuti AR-207 tetap dihitung dari semua riwayat dan tidak dipengaruhi filter tahun rekap.

Nama departemen berasal dari relasi `pegawai.departemen = departemen.dep_id`, memakai `departemen.nama`. Urutan berdasarkan nama departemen, kemudian nama pegawai dan NIK. Jika relasi departemen hilang, tampil keterangan **Departemen tidak ditemukan (kode)**. Tabel layar menggunakan 25 pegawai per halaman, tetap mempertahankan tahun aktif; baris total mencakup seluruh pegawai pada tahun tersebut.

Sesuai [AR-211](https://pelitainsani.atlassian.net/browse/AR-211) dan jawaban pengguna pada 12 Desember 2026, filter **Bangsal** memakai departemen pegawai yang tampil di rekap (`pegawai.departemen → departemen.dep_id/nama`). Pilihan memuat departemen yang memiliki pegawai AKTIF, termasuk keterangan pengganti untuk relasi master yang hilang. Filter tidak memakai tabel bangsal rawat inap. Halaman pertama kali dibuka memilih semua bangsal.

Dropdown menyediakan checkbox per bangsal, pencarian nama tanpa membedakan huruf besar/kecil, serta **Pilih semua** dan **Bersihkan pilihan**. Saat pencarian diisi, kedua tombol menjadi **Pilih semua hasil** dan **Bersihkan hasil** dan hanya mengubah hasil yang terlihat; pilihan yang tersembunyi tetap dipertahankan. Pencarian tanpa hasil tidak mengubah pilihan. Jika semua pilihan dibersihkan, rekap dan PDF kosong dengan total nol; petunjuk di dropdown menjelaskan perilaku ini. Dropdown dapat ditutup dengan Escape atau klik di luar dan menyesuaikan lebar layar ponsel.

Tombol **Tampilkan** dan **Export PDF** mengirim tahun serta checklist saat ini, sehingga perubahan pilihan dapat langsung diekspor tanpa menekan Tampilkan terlebih dahulu. Parameter `bangsal[]` berisi kode departemen; penanda `bangsal_filter=1` membedakan pilihan kosong dari kunjungan awal. Filter tetap terbawa saat berpindah halaman dan total mencakup semua pegawai aktif dalam bangsal terpilih. Server memvalidasi bentuk parameter dan kode terhadap daftar departemen yang tersedia, menolak kode tidak dikenal, serta memakai prepared statement untuk daftar dan agregasi. Jika departemen tidak lagi memiliki pegawai aktif, muat ulang tab rekap untuk memperbarui pilihan.

Tombol **Export PDF** menggunakan filter tahun, nama, dan bangsal sesuai peran saat ini dan selalu mencetak seluruh pegawai yang memenuhi filter, termasuk halaman yang belum dibuka. Data layar dan PDF memakai fungsi perhitungan yang sama. PDF lanskap memuat judul, tahun, dasar tanggal, cakupan mapping atau bangsal terpilih, pencarian nama aktif, tanggal/jam cetak UTC+08:00, tabel dengan header berulang, total, jumlah pegawai, dan nomor halaman. Kolom dinamis tetap tercetak; format memakai A4 dan beralih A3 bila opsi urgensi lebih dari sembilan. Nama pegawai/departemen serta teks pencarian di-escape pada HTML dan PDF. Ekspor dicatat sebagai `EXPORT_RECAP_PDF` pada audit dengan tahun, nama, kode bangsal terpilih, cakupan mapping, jumlah pegawai, dan total hari, lalu dikirim sebagai lampiran PDF tanpa cache.

Fitur ini memakai tabel sumber yang sudah ada dan TCPDF bawaan aplikasi; tidak membutuhkan migrasi database.

## Koneksi dan aktivasi

SIMRS menggunakan konfigurasi `DB_SERVER2`, `DB_USERNAME2`, `DB_PASSWORD2`, `DB_DATABASE2` yang sudah ada. Tambahkan konfigurasi database fitur pada `.env` APTD:

```dotenv
CUTI_DB_HOST=192.168.1.108
CUTI_DB_PORT=3306
CUTI_DB_NAME=aptd_rspi
CUTI_DB_USER=nama_user_database
CUTI_DB_PASSWORD=isi_password_database
```

Database tujuan harus dibuat terlebih dahulu oleh administrator. Migrasi hanya membuat empat tabel baru dan tidak membuat database, mengubah tabel SIMRS, atau mengubah akun pengguna. Jangan arahkan koneksi cuti ke database `sik9`.

Rencana pembuatan database tujuan setelah mendapat persetujuan, dijalankan pada **192.168.1.108**:

```sql
CREATE DATABASE IF NOT EXISTS aptd_rspi
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```powershell
C:\xampp\php\php.exe maintenance/cuti_schema.php --plan
C:\xampp\php\php.exe maintenance/cuti_schema.php --check
# Setelah target dan persetujuan perubahan database dipastikan:
C:\xampp\php\php.exe maintenance/cuti_schema.php --apply 192.168.1.108 aptd_rspi
C:\xampp\php\php.exe maintenance/cuti_schema.php --check
```

Migrasi dapat diulang. Sebelum CREATE, tabel yang sudah ada diperiksa kolom, tipe, nullable, engine InnoDB dan indeks uniknya. Tabel berbeda tidak diubah otomatis. Setelah apply jalankan check sekali lagi. Gunakan akun migrasi terpisah dari akun aplikasi jika pengaturan server mendukung.

Untuk instalasi lama, jalankan migrasi khusus **AR-213** sebelum menambahkan peran kedua. `cuti_schema.php` tidak mengubah indeks instalasi lama secara otomatis. Rencana DDL:

```sql
ALTER TABLE cuti_master_pj
 DROP INDEX user_unique, DROP INDEX nik_unique,
 ADD UNIQUE KEY user_role_unique (id_user_aptd,peran_cuti),
 ADD UNIQUE KEY nik_role_unique (nik_pegawai,peran_cuti);
```

```powershell
C:\xampp\php\php.exe maintenance/cuti_dual_role_schema.php --plan
C:\xampp\php\php.exe maintenance/cuti_dual_role_schema.php --check
# Setelah target dan persetujuan perubahan database dipastikan:
C:\xampp\php\php.exe maintenance/cuti_dual_role_schema.php --apply 192.168.1.108 aptd_rspi
C:\xampp\php\php.exe maintenance/cuti_dual_role_schema.php --check
C:\xampp\php\php.exe maintenance/cuti_schema.php --check
```

Preflight khusus memeriksa InnoDB, kolom, primary key/auto increment, ENUM, bentuk indeks lama/baru, duplikat peran, dan konsistensi pasangan akun/NIK. Bentuk indeks yang berbeda atau data tidak konsisten menghentikan proses tanpa menghapus/menggabungkan entri. Apply mengubah dua indeks dalam satu ALTER, tidak menjalankan DML, dan dapat diulang tanpa perubahan jika skema sudah baru. Database aktif dan konfirmasi HOST/DATABASE harus cocok, serta target tidak boleh database SIMRS. Hindari pengubahan master saat penerapan DDL. Pada skema lama, aplikasi tetap melayani peran tunggal dan memberi pesan migrasi AR-213 bila pengguna menambahkan peran kedua.

Hak akun aplikasi yang diperlukan: SIMRS SELECT pada `tb_users`/`pegawai`/`departemen`, SELECT dan UPDATE kolom `status` pada `pengajuan_cuti`; database APTD SELECT/INSERT/UPDATE/DELETE untuk master/mapping, SELECT/INSERT/UPDATE untuk verifikasi, dan **SELECT/INSERT saja untuk audit**. Modul tidak mempunyai operasi edit/hapus audit. Pembatasan hak audit pada server memperkuat sifat append-only.

Setelah migrasi: login Admin, buat master Kepegawaian/Kepala Ruangan, berikan menu melalui CRUD User, lalu atur mapping. Hubungan pegawai untuk Admin bersifat opsional. Uji pengajuan yang memang disiapkan untuk UAT; jangan memakai pengajuan nyata sebagai fixture.

## Verifikasi pengembangan

```powershell
C:\xampp\php\php.exe tests/cuti_test.php
C:\xampp\php\php.exe tests/user_access_test.php
C:\xampp\php\php.exe tests/login_security_test.php
```

Uji cuti otomatis membuat dua database fixture dengan nama acak `aptd_cuti_test_source_*` dan `aptd_cuti_test_web_*` di loopback, lalu menghapus keduanya. Tidak mengakses SIMRS produksi. Jika diperlukan, atur `CUTI_TEST_DB_HOST` (hanya localhost/127.0.0.1), `CUTI_TEST_DB_PORT`, `CUTI_TEST_DB_USER`, `CUTI_TEST_DB_PASSWORD`. Mode `--keep-for-browser` menyimpan nama fixture di direktori `.tmp/aptd-cuti-qa` di luar repositori; bersihkan dengan `--cleanup-browser` setelah server uji dihentikan.

Hasil 11 Desember 2026: 49 pemeriksaan integrasi cuti, 40 pemeriksaan browser/HTTP pada fixture, 1.459 pemeriksaan akses, dan 26 pemeriksaan keamanan login lulus. Browser meliputi master CRUD, bulk mapping, penonaktifan Kepala Ruangan dan pembersihan mapping lama, tahap pertama/final, penolakan POST palsu, pengiriman bersamaan, escaping HTML, serta empat tab pada viewport 1440×1000, 768×1024, 390×844. Ini bukan bukti aktivasi pada database produksi.

Verifikasi AR-205 pada 11 Desember 2026: 56 pemeriksaan integrasi cuti, 32 pemeriksaan browser/HTTP khusus AR-205, dan 1.459 pemeriksaan akses lulus. Skenario mencakup pencarian nama/username, autofill pegawai di luar 25 baris pertama, penyimpanan koreksi NIK/jabatan/status, form edit, nilai setelah validasi gagal, akun tanpa NIK cocok, pegawai nonaktif, escaping HTML, serta interaksi dropdown pada viewport 1440×1000, 768×1024, dan 390×844. Perubahan AR-205 tidak memerlukan migrasi database atau perubahan akun produksi.

Verifikasi AR-206 pada 11 Desember 2026: 73 pemeriksaan integrasi cuti dan 41 pemeriksaan browser/HTTP khusus AR-206 lulus. Admin tanpa master diuji membuka empat tab melalui URL langsung, melihat seluruh pengajuan, mengelola master/mapping, finalisasi dan sinkronisasi, membaca audit berisi ID akun/nama, serta mengelola master opsional miliknya sendiri. Uji juga memastikan akun Admin nonaktif ditolak, master nonaktif/pegawai nonaktif tidak mencabut hak akun Admin aktif, pemalsuan level sesi dan akses menu penuh non-Admin tidak memberikan bypass, serta pembatasan non-Admin dan aturan verifikasi tetap berlaku. Keempat tab diuji pada viewport 1440×1000, 768×1024, dan 390×844. Perubahan AR-206 tidak memerlukan migrasi database atau pengisian master Admin di server.

Verifikasi AR-207 pada 11 Desember 2026: 90 pemeriksaan integrasi cuti, 40 pemeriksaan browser/HTTP khusus AR-207, dan 1.459 pemeriksaan akses lulus. Skenario meliputi riwayat lintas tahun, pengajuan dengan status/jenis yang tidak memenuhi kriteria, saldo 12/1/0/negatif, konsistensi semua baris pegawai, filter dan halaman kedua, pembatasan mapping Kepala Ruangan, keputusan lokal yang belum tersinkron, dan pembaruan saldo setelah finalisasi. Callout diuji pada tiga peran dan viewport 1440×1000, 768×1024, dan 390×844. Tidak ada migrasi database pada AR-207.

Verifikasi AR-208 pada 11 Desember 2026: 112 pemeriksaan integrasi cuti, 55 pemeriksaan browser/HTTP, 43 pemeriksaan isi/layout PDF, 36 pemeriksaan berkas PDF hasil unduhan, serta 1.459 pemeriksaan akses lulus. Fixture mencakup 81 pegawai dan ENUM dengan satu opsi tambahan berisi koma. Nilai seluruh baris dan urutan empat halaman layar dibandingkan dengan data rekap; enam PDF unduhan dari Admin/Kepegawaian untuk tahun 2026/2025/2024 diperiksa independen. Pemeriksaan PDF mencakup seluruh NIK, nilai sampel per urgensi, judul, tahun, tanggal cetak, total, pengulangan header, dan batas halaman. Layout layar diperiksa pada 1440×1000, 768×1024, dan 390×844. Pemeriksaan sumber sebenarnya dilakukan read-only: 728 pegawai dan enam opsi urgensi berhasil dihitung dengan nama departemen serta total konsisten; tidak ada pengajuan/akun yang diubah.

Verifikasi AR-209 pada 11 Desember 2026: 138 pemeriksaan integrasi cuti, 37 pemeriksaan browser/HTTP khusus AR-209, dan 1.459 pemeriksaan akses lulus. Skenario mencakup Admin tanpa master, master Kepegawaian, master Penanggung Jawab dengan/tanpa mapping, pegawai di luar mapping, master/pegawai/akun nonaktif, pencabutan mapping setelah halaman terbuka, pengiriman ulang dan pengiriman bersamaan, penguncian keputusan, pemisahan tahap pertama/final, identitas audit, serta regresi Kepala Ruangan dan Kepegawaian non-Admin. Form tahap pertama dan jangkauan tombol saat tabel digeser diuji pada 1440×1000, 768×1024, serta 390×844. Semua tindakan verifikasi pengujian dilakukan pada dua database fixture lokal; tidak ada pengajuan produksi yang diverifikasi untuk pengujian.

Verifikasi AR-210 pada 11 Desember 2026: 148 pemeriksaan integrasi cuti dan 115 pemeriksaan browser/HTTP serta isi PDF lulus pada database fixture lokal. Skenario meliputi tahun 2026/2025/2024, status KELUAR/CUTI/kosong/NULL yang dikecualikan, pegawai aktif bernilai nol, perubahan status pegawai, jumlah pegawai, total per urgensi, dan kesamaan seluruh halaman layar dengan data ekspor. Enam PDF unduhan Admin/Kepegawaian diperiksa independen untuk memastikan seluruh NIK aktif tercetak, NIK/nama nonaktif tidak tercetak, tahun/jumlah/total sesuai, serta nama departemen tetap tampil. Label cakupan dan tombol PDF diuji pada viewport 1440×1000, 768×1024, dan 390×844. Tidak memerlukan migrasi database; tidak ada data produksi yang diubah untuk pengujian.

Verifikasi AR-211 pada 12 Desember 2026: 219 pemeriksaan integrasi cuti dan 474 pemeriksaan browser/HTTP serta isi PDF lulus. Data uji mencakup 15 kombinasi tahun dan pilihan bangsal (satu, banyak, semua, kosong, dan departemen dengan master hilang/label HTML), seluruh halaman layar, total per urgensi, serta akses Admin/Kepegawaian. Sebanyak 15 PDF hasil helper dan 30 respons unduhan diperiksa independen untuk kecocokan NIK, cakupan pegawai aktif, tahun, jumlah, total, dan keterangan bangsal. Klik tombol PDF sebenarnya juga diperiksa setelah perubahan checklist dan tahun tanpa Tampilkan. Interaksi pencarian/pilih semua/bersihkan, pilihan tersembunyi, pencarian tanpa hasil, escaping, paginasi, Escape, parameter tidak valid (HTTP 422), dan penolakan PDF Kepala Ruangan (HTTP 403) lulus. Dropdown diperiksa pada 1440×1000, 768×1024, dan 390×844. Seluruh pengujian memakai dua database fixture lokal; tidak ada perubahan data produksi atau migrasi database.

Verifikasi AR-212 pada 16 Desember 2026: 264 pemeriksaan integrasi cuti dan 88 pemeriksaan browser/HTTP lulus pada dua database fixture lokal. Skenario mencakup penolakan Kepala Ruangan dan Admin sesuai mapping, status SIMRS langsung Ditolak, pemantauan tiga peran, pemblokiran kedua keputusan lanjutan, pengiriman ulang, identitas/catatan audit, tidak adanya keputusan Kepegawaian buatan, serta penolakan final Kepegawaian sesudah persetujuan Kepala Ruangan. Kegagalan tulis sumber, kegagalan acknowledgment lokal, rollback audit keputusan, retry idempoten, konflik status sumber, dan penolakan lama dengan sync NONE diuji. Tampilan status/pemantauan diperiksa pada 1440×1000, 768×1024, dan 390×844, dengan tabel dapat digeser pada ponsel. Tidak memerlukan migrasi database; tidak ada pengajuan produksi yang diverifikasi atau diperbarui untuk pengujian.

Verifikasi AR-213 pada 16 Desember 2026: 300 pemeriksaan integrasi cuti dan 34 pemeriksaan browser/HTTP lulus pada fixture lokal. Migrasi diuji pada master terisi, mempertahankan seluruh kolom/ID di empat tabel, dapat diulang, dan menolak pasangan akun/NIK yang tidak konsisten. Skenario aplikasi mencakup dua urutan penambahan peran, batas unik SQL, duplikat saat tambah/edit, akses tab, mapping sendiri, persetujuan dua tahap oleh akun yang sama, penolakan AR-212, penonaktifan/penghapusan salah satu peran, perlindungan HR sendiri, Admin dengan dua master opsional, dan audit per entri/tahap. Tampilan diperiksa pada 1440×1000, 768×1024, dan 390×844. Pemeriksaan awal server secara read-only menemukan 26 entri master dengan indeks lama pada `192.168.1.108 / aptd_rspi` (`Win-ten:3306`). Setelah pengguna memberikan persetujuan khusus, migrasi `--apply 192.168.1.108 aptd_rspi` berhasil dijalankan pada 16 Desember 2026. Pemeriksaan AR-213 dan pemeriksaan empat tabel cuti sama-sama lulus. Indeks aktif menjadi `PRIMARY(id_pj)`, `user_role_unique(id_user_aptd,peran_cuti)`, dan `nik_role_unique(nik_pegawai,peran_cuti)`. Jumlah baris serta hash SHA-256 seluruh data sebelum/sesudah cocok: 26 master, 7 mapping, 0 verifikasi, dan 41 audit. Tidak dilakukan perubahan akun, penambahan peran, verifikasi cuti, atau pembaruan data SIMRS sebagai bagian dari migrasi.

Verifikasi AR-214 pada 18 Desember 2026: 359 pemeriksaan integrasi cuti dan 397 pemeriksaan browser/HTTP serta isi PDF lulus pada fixture lokal. Skenario mencakup dua Kepala Ruangan dengan mapping berbeda, mapping lebih dari satu halaman, beberapa departemen/tahun, pegawai nonaktif/nilai nol, mapping kosong atau dicabut, penambahan hak rekap tanpa hak master, parameter bangsal/NIK/peran palsu, dan perubahan kemampuan akun ganda. Sebanyak 15 PDF helper dan 21 hasil unduhan diperiksa independen untuk seluruh NIK/nilai baris, total, tahun, keterangan cakupan, dan filter bangsal sesuai peran, termasuk klik Export PDF dengan tahun yang belum ditampilkan. Audit ekspor memuat NIK Kepala Ruangan yang sebenarnya. Tampilan layar diperiksa pada 1440×1000, 768×1024, dan 390×844 serta halaman pertama PDF diperiksa visual. Smoke test pada koneksi sebenarnya dilakukan read-only: satu Kepala Ruangan aktif memperoleh tepat tiga pegawai terpetakan aktif, parameter bangsal palsu diabaikan, dan cakupan/jumlah/total konsisten. Tidak dilakukan perubahan data produksi atau migrasi skema untuk AR-214.

Verifikasi AR-215 pada 18 Desember 2026: 519 pemeriksaan integrasi cuti dan 300 pemeriksaan browser/HTTP serta isi PDF lulus pada dua database fixture lokal. Skenario meliputi pencarian sebagian nama, kapitalisasi, spasi, apostrof, huruf beraksen, karakter literal persen/underscore/tanda seru, input HTML, hasil kosong, beberapa halaman, kombinasi tahun/bangsal, dan pembatasan mapping Kepala Ruangan. Parameter array, UTF-8 tidak valid, serta nama lebih dari 100 karakter ditolak dengan HTTP 422. Sebanyak 13 PDF helper dan 14 hasil unduhan diperiksa independen untuk seluruh NIK/nilai baris, jumlah/total, tahun, konteks nama, dan cakupan peran. Klik Export PDF dengan perubahan nama/tahun yang belum ditampilkan juga lulus; audit menyimpan nama kanonis serta NIK Kepala Ruangan yang sebenarnya. Form diuji untuk Admin, Kepegawaian, dan Kepala Ruangan pada 1440×1000, 768×1024, dan 390×844. Tidak ada migrasi database atau perubahan data produksi untuk pengujian AR-215.

Preflight read-only menemukan struktur sumber sesuai SDD; `pengajuan_cuti`, `pegawai`, `tb_users` memakai InnoDB. Database `aptd_rspi` pada `192.168.1.108` semula belum tersedia (kode 1049).

Setelah pengguna menyetujui pembuatan database dan empat tabel pada 11 Desember 2026, database `aptd_rspi` dibuat di `192.168.1.108:3306` dengan `utf8mb4` / `utf8mb4_unicode_ci`. Migrasi `--apply 192.168.1.108 aptd_rspi` dan pemeriksaan `--check` berhasil. Keempat tabel memakai InnoDB; struktur kolom dan indeks unik sesuai migrasi. Tidak dilakukan pengisian master/mapping, perubahan akun, atau verifikasi pengajuan cuti. Aplikasi memakai koneksi cuti yang sudah dikonfigurasi (nilai bawaan host/nama sesuai target), tanpa perubahan kredensial atau konfigurasi server. Sesuai AR-206, penyiapan berikutnya dilakukan melalui menu Set Kepala Ruangan oleh Admin untuk menetapkan peran Kepegawaian/Kepala Ruangan dan mapping pegawai; Admin tidak wajib membuat master untuk dirinya sendiri.
