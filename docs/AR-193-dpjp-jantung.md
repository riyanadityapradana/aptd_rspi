# AR-193: DPJP Spesialis Jantung S0015

Acuan: https://pelitainsani.atlassian.net/browse/AR-193

Konfigurasi pada `main_app/page/t_non_klinis/keuangan/laporan_keuangan_ranap_helper.php`, fungsi `aptd_keu_ranap_dpjp_rules()`, mencakup:

```php
'S0015' => 0.16, // Jantung
```

Entri ini sudah ditemukan pada perubahan lokal sebelum verifikasi tiket. Tidak diperlukan perubahan pada query atau penambahan formula khusus: alur perhitungan bersama memakai rule tersebut.

## Perilaku

- Dasar jasa DPJP: 16% dari klaim yang dipakai.
- Nilai bersih: `max(0, dasar - visite pengganti - telepon pengganti - fisioterapi - HD)`.
- Pengecualian pengurang HD untuk dokter `023.120813` tetap mengikuti fungsi existing.
- Visite dan telepon oleh dokter lain dengan spesialisasi S0015 dikenali sebagai dokter pengganti; batas visite pengganti existing tetap berlaku.
- `ket_dpjp` memakai format standar nama spesialis, S0015, sumber DPJP, `16% x claim`, serta rincian pengurang. Klaim nol diberi penanda `(CLAIM 0)`.
- Hasil masuk ke komponen jasa dokter, biaya laporan, margin, ringkasan, penyimpanan kalkulasi, dan ekspor Excel lewat alur yang sama.
- Sembilan rule lama dan kondisi khusus OG partus serta PHACO tidak diubah.

## Verifikasi

Jalankan dari direktori proyek:

```powershell
C:\xampp\php\php.exe tests\keuangan_ranap_dpjp_test.php
```

Hasil: **176 pemeriksaan lulus**, meliputi tarif dasar, pengurang terpisah/gabungan, minimum nol, klaim nol/pecahan, keterangan, dokter pengganti, regresi sembilan kode spesialisasi lama, kondisi khusus, total biaya/margin, ringkasan, binding INSERT/UPDATE hasil kalkulasi, dan nilai/keterangan Excel.

Contoh uji terintegrasi: klaim Rp 1.000.000 menghasilkan dasar Rp 160.000. Setelah visite pengganti Rp 40.000, telepon pengganti Rp 20.000, fisioterapi Rp 30.000, dan HD Rp 10.000, JD DPJP bersih menjadi Rp 60.000. Hasil tersimpan dan ekspor diperiksa terhadap angka ini.

Pengujian sepenuhnya offline menggunakan data buatan. Binding penyimpanan diuji melalui fixture mysqli tanpa koneksi; renderer SpreadsheetML aktual diuji setelah bagian autentikasi/pengambilan data. Pengujian ini tidak menjalankan endpoint HTTP atau menulis data produksi. PHP lint pada helper dan file pengujian lulus.

## Pemakaian

Pada Laporan Keuangan Rawat Inap, gunakan **Hitung** untuk episode yang belum dihitung atau **Hitung Ulang** untuk episode S0015 yang sudah mempunyai kalkulasi tersimpan. Rule baru tidak memperbarui seluruh snapshot historis secara massal. Tidak ada kalkulasi pasien produksi yang dijalankan dalam verifikasi ini.
