# AR-194 — Tarif tetap JD Prosedur untuk Echo

Acuan: [AR-194](https://pelitainsani.atlassian.net/browse/AR-194).

## Perubahan

Pada `main_app/page/t_non_klinis/keuangan/laporan_keuangan_ralan_helper.php`:

- Query tindakan menambahkan `MAX(CASE WHEN LOWER(jp.nm_perawatan) LIKE '%echo%' THEN 1 ELSE 0 END) AS has_echo`. Sumber tetap gabungan `rawat_jl_dr`, `rawat_jl_pr`, dan `rawat_jl_drpr` dengan `jns_perawatan`.
- Filter `LOWER(jp.nm_perawatan) NOT LIKE '%administrasi%'` tetap berlaku untuk seluruh deteksi tindakan.
- Fakta per nomor rawat memiliki nilai awal `has_echo = 0` dan mengambil hasil agregasi SQL.
- Kalkulasi Echo mengisi `jd_prosedur = 150000`, `jd_pemeriksaan = 0`, serta `jd_rule = 'Poliklinik dengan Tindakan Echo (tarif tetap)'`.
- Prioritas: Poli Umum, Fisioterapi, HD, Operasi, Echo, Injeksi, lalu aturan pemeriksaan/tindakan poliklinik biasa. Echo bersama Injeksi memakai keterangan Echo, dengan nominal tetap Rp 150.000.
- Minimal satu tindakan Echo sudah cukup, termasuk tanpa item pemeriksaan poliklinik. Tindakan Echo berulang atau tercatat pada beberapa tabel tetap mendapat satu tarif per kunjungan.

Sebelumnya Echo masuk sebagai tindakan lain dan dapat memakai 40% klaim. Sekarang tarif tetap digunakan setelah pengecekan empat override di atas. Formula komponen biaya lain, klaim, pengamanan Hitung/Hitung Ulang, dan jalur ekspor tidak diubah. UI dan Excel tetap memakai hasil kalkulasi tersimpan yang sama.

## Validasi

```powershell
C:\xampp\php\php.exe -d extension=zip tests\keuangan_ralan_echo_test.php
C:\xampp\php\php.exe -d extension=zip tests\keuangan_ralan_echo_test.php --fixtures
```

- **89 pemeriksaan offline** lulus: tarif tetap pada beberapa nilai klaim, Echo tanpa pemeriksaan, Echo dengan Injeksi/Nebulizer, prioritas empat override, tarif non-Echo, penyimpanan/hitung ulang, ringkasan, dan nilai XLSX.
- **120 pemeriksaan dengan fixture SQL** lulus: cakupan offline ditambah query tindakan aktual dari tiga tabel, mapping fakta, variasi nama Echo/ECHO/Echocardiography, duplikasi, administrasi, serta upsert hasil kalkulasi aktual.
- Fixture SQL memakai temporary tables pada satu koneksi. Query penunjang yang tidak berubah diberi hasil kosong. Tidak ada penulisan ke data atau tabel permanen produksi.
- Contoh: klaim Rp 1.000.000, Echo, tanpa biaya tambahan lainnya menghasilkan JD Prosedur Rp 150.000, JK Rp 150.000, BHP default Rp 10.000, TOTAL Rp 310.000, dan MARGIN Rp 690.000. Nilai total/margin ini juga diperiksa pada penyimpanan, ringkasan, dan worksheet XLSX.
- PHP lint dan pemeriksaan whitespace lulus. Tidak ada perubahan antarmuka, sehingga pengujian browser tidak dijalankan untuk tiket ini.

Opsi `-d extension=zip` hanya memuat ekstensi ZIP untuk membaca ulang XLSX dalam proses uji CLI; tidak mengubah `php.ini`.

## Pemakaian

Gunakan **Hitung** pada kunjungan yang belum dihitung. Untuk hasil lama yang masih tersimpan dengan tarif 40%, gunakan **Hitung Ulang** agar tarif Echo, total biaya, margin, dan ekspornya diperbarui. Tidak dilakukan hitung ulang massal pada data produksi.
