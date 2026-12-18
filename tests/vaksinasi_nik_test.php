<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/config/koneksi.php';
require dirname(__DIR__) . '/main_app/page/t_non_klinis/vaksinasi/vaksinasi_haji_helper.php';
$checks = 0;
function nik_check($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}
function nik_rejects($code, $callback) {
    try { $callback(); } catch (Throwable $exception) {
        nik_check($code === $exception->getCode(), 'Jenis penolakan sesuai: ' . $exception->getMessage()); return;
    }
    throw new RuntimeException('Input tidak valid harus ditolak.');
}
$mysqli->query('CREATE TEMPORARY TABLE pasien (no_rkm_medis VARCHAR(15) PRIMARY KEY, no_ktp VARCHAR(20) NULL) ENGINE=InnoDB');
$mysqli->query('CREATE TEMPORARY TABLE reg_periksa (no_rawat VARCHAR(30), no_rkm_medis VARCHAR(15), kd_poli VARCHAR(10), status_bayar VARCHAR(30), kd_pj VARCHAR(10)) ENGINE=InnoDB');
try {
    $mysqli->query("INSERT INTO pasien VALUES ('nik-test-1','1111111111111111'),('nik-test-2',NULL)");
    $mysqli->query("INSERT INTO reg_periksa VALUES ('visit-1','nik-test-1','U0053','Sudah Bayar','A09'),('visit-2','nik-test-2','U0053','Sudah Bayar','A96'),('visit-bad','nik-test-1','U0053','Belum Bayar','A09')");
    nik_check(!aptd_vh_can_edit_nik(), 'Tanpa sesi tidak dapat mengedit NIK');
    foreach (['', '123', '12345678901234567', '123456789012345X', ['1234567890123456']] as $invalid) {
        nik_rejects(0, function () use ($mysqli,$invalid) { aptd_vh_update_nik($mysqli,'nik-test-1','visit-1','1111111111111111',$invalid); });
    }
    foreach ([['nik-test-1','visit-2'], ['nik-test-1','visit-bad'], ['nik-test-2','visit-1'], ['missing','visit-1']] as $wrong) {
        nik_rejects(404, function () use ($mysqli,$wrong) { aptd_vh_update_nik($mysqli,$wrong[0],$wrong[1],'1111111111111111','0123456789012345'); });
    }
    nik_rejects(409, function () use ($mysqli) { aptd_vh_update_nik($mysqli,'nik-test-1','visit-1','STALE','0123456789012345'); });
    nik_check($mysqli->query("SELECT no_ktp FROM pasien WHERE no_rkm_medis='nik-test-1'")->fetch_assoc()['no_ktp'] === '1111111111111111', 'Penolakan tidak mengubah NIK');
    $nik = aptd_vh_update_nik($mysqli,'nik-test-1','visit-1','1111111111111111','0123456789012345');
    nik_check($nik === '0123456789012345', 'Hasil simpan tetap teks dengan nol di depan');
    nik_check($mysqli->query("SELECT no_ktp FROM pasien WHERE no_rkm_medis='nik-test-1'")->fetch_assoc()['no_ktp'] === $nik, 'NIK tersimpan pada RM yang tepat');
    nik_check($mysqli->query("SELECT no_ktp FROM pasien WHERE no_rkm_medis='nik-test-2'")->fetch_assoc()['no_ktp'] === null, 'Pasien lain tidak berubah');
    nik_rejects(409, function () use ($mysqli) { aptd_vh_update_nik($mysqli,'nik-test-1','visit-1','1111111111111111','1234567890123456'); });
    nik_check(aptd_vh_update_nik($mysqli,'nik-test-2','visit-2','','1234567890123456') === '1234567890123456', 'NIK kosong dapat dilengkapi');
} finally {
    $mysqli->query('DROP TEMPORARY TABLE reg_periksa');
    $mysqli->query('DROP TEMPORARY TABLE pasien');
}
echo 'PASS ' . $checks . " pemeriksaan; hanya tabel TEMPORARY, tanpa perubahan pasien produksi.\n";
