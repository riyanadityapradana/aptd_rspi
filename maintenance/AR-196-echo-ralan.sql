-- AR-196: jalankan hanya setelah target dan perubahan skema disetujui.
-- Target hasil pemeriksaan aplikasi: 192.168.1.4 / sik9.
-- Tidak menghitung ulang snapshot lama. Jangan jalankan ulang jika kolom sudah ada.
ALTER TABLE `lap_keuangan_bpjs_ralan`
ADD COLUMN `calc_biaya_echo` DECIMAL(16,2) DEFAULT NULL
AFTER `calc_biaya_spirometri`;
