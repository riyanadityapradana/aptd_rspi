<?php
// Integration fixtures always use two NEW, uniquely named databases on loopback.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require __DIR__ . '/../config/akses.php';
require __DIR__ . '/../main_app/page/t_cuti/service.php';
date_default_timezone_set('Asia/Makassar');
$host=getenv('CUTI_TEST_DB_HOST') ?: '127.0.0.1';
if (!in_array($host,['127.0.0.1','localhost'],true)) { throw new RuntimeException('Fixture hanya boleh di loopback.'); }
$user=getenv('CUTI_TEST_DB_USER') ?: 'root'; $password=getenv('CUTI_TEST_DB_PASSWORD') ?: '';
$port=(int)(getenv('CUTI_TEST_DB_PORT') ?: 3306);
$admin=new mysqli($host,$user,$password,'',$port);
$fixtureFile=dirname(__DIR__,2).'/.tmp/aptd-cuti-qa/fixture.json';
if (in_array('--cleanup-browser',$argv,true)) {
    if (is_file($fixtureFile)) {
        $fixture=json_decode(file_get_contents($fixtureFile),true,512,JSON_THROW_ON_ERROR);
        foreach (['source','web'] as $key) {
            $name=$fixture[$key] ?? '';
            if (!preg_match('/^aptd_cuti_test_(source|web)_\d+_[a-f0-9]{6}$/D',$name)) { throw new RuntimeException('Nama fixture tidak aman.'); }
            $admin->query('DROP DATABASE IF EXISTS `'.$name.'`');
        }
        unlink($fixtureFile);
    }
    echo "Fixture browser dibersihkan.\n"; exit;
}
if (in_array('--keep-for-browser',$argv,true) && is_file($fixtureFile)) { throw new RuntimeException('Bersihkan fixture browser lama terlebih dahulu.'); }
$suffix=getmypid().'_'.bin2hex(random_bytes(3));
$sourceName='aptd_cuti_test_source_'.$suffix; $localName='aptd_cuti_test_web_'.$suffix;
$created=[]; $checks=0;
function cuti_check($value,$message) { global $checks; if (!$value) { throw new RuntimeException($message); } $checks++; }
function cuti_reject(callable $callback,$message) {
    try { $callback(); } catch (CutiForbidden | InvalidArgumentException $e) { cuti_check(true,$message); return; }
    throw new RuntimeException('Tidak ditolak: '.$message);
}
function cuti_session($id) {
    $_SESSION=['login_aptd_rspi'=>true,'id_user'=>$id,'cuti_csrf'=>'fixture-csrf','nama_lengkap'=>'Aktor Uji'];
    aptd_access_current_user(true);
}
function cuti_post($handler,array $data=[]) {
    global $service;
    return $service->mutate(array_merge(['handler'=>$handler,'csrf_token'=>'fixture-csrf'],$data));
}
function cuti_seed_application($no,$nik='E1',$start='2026-12-20',$end='2026-12-22') {
    global $mysqli;
    AptdCutiService::query($mysqli,"INSERT INTO pengajuan_cuti (no_pengajuan,tanggal,tanggal_awal,tanggal_akhir,nik,urgensi,alamat,jumlah,kepentingan,nik_pj,status) VALUES (?,'2026-12-11',?,?,?,'Tahunan','Alamat Uji',3,'Keperluan Uji','P1','Proses Pengajuan')",[$no,$start,$end,$nik]);
}
function cuti_status($no) {
    global $mysqli;
    return AptdCutiService::query($mysqli,'SELECT status FROM pengajuan_cuti WHERE no_pengajuan=?',[$no])[0]['status'];
}
function cuti_verification($no) {
    global $db;
    return AptdCutiService::query($db,'SELECT * FROM cuti_verifikasi WHERE no_pengajuan=?',[$no])[0];
}
try {
    foreach ([$sourceName,$localName] as $name) { $admin->query('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4'); $created[]=$name; }
    $mysqli=new mysqli($host,$user,$password,$sourceName,$port); $mysqli->set_charset('utf8mb4');
    $db=new mysqli($host,$user,$password,$localName,$port); $db->set_charset('utf8mb4');
    $mysqli->query("CREATE TABLE tb_users (id_users INT PRIMARY KEY,nama_lengkap VARCHAR(100),username VARCHAR(100),level VARCHAR(30),akses_menu TEXT,is_aktif TINYINT NULL DEFAULT 1) ENGINE=InnoDB");
    $mysqli->query("CREATE TABLE pegawai (nik VARCHAR(20) PRIMARY KEY,nama VARCHAR(50),departemen CHAR(4),stts_aktif VARCHAR(20)) ENGINE=InnoDB");
    $mysqli->query("CREATE TABLE pengajuan_cuti (no_pengajuan VARCHAR(17) PRIMARY KEY,tanggal DATE,tanggal_awal DATE,tanggal_akhir DATE,nik VARCHAR(20),urgensi ENUM('Tahunan','Besar','Sakit','Bersalin','Alasan Penting','Keterangan Lainnya'),alamat VARCHAR(100),jumlah INT,kepentingan VARCHAR(70),nik_pj VARCHAR(20),status ENUM('Proses Pengajuan','Disetujui','Ditolak')) ENGINE=InnoDB");
    $mysqli->query('CREATE TABLE departemen (dep_id CHAR(4) PRIMARY KEY,nama VARCHAR(25) NOT NULL) ENGINE=InnoDB');
    $mysqli->query("INSERT INTO departemen VALUES ('ADM','Administrasi'),('SDM','Kepegawaian'),('UNIT','Zeta Pelayanan'),('HTML','<b>Departemen Uji</b>')");
    foreach (array_filter(array_map('trim',explode(';',file_get_contents(__DIR__.'/../maintenance/cuti-schema.sql')))) as $sql) { $db->query($sql); }
    // Exercise old installations first, then migrate their populated tables for AR-213.
    $db->query('ALTER TABLE cuti_master_pj DROP INDEX user_role_unique, DROP INDEX nik_role_unique, ADD UNIQUE KEY user_unique (id_user_aptd), ADD UNIQUE KEY nik_unique (nik_pegawai)');
    $mysqli->query("INSERT INTO tb_users VALUES (1,'Admin Uji','admin','admin',NULL,1),(2,'HR Uji','hr','users','[\"cuti_dashboard\"]',1),(3,'PJ Satu','pj1','users','[\"cuti_dashboard\"]',1),(4,'PJ Dua','pj2','users','[\"cuti_dashboard\"]',1),(5,'Belum Terdaftar','none','users','[\"cuti_dashboard\"]',1),(6,'Tanpa Menu','nomenu','users','[]',1)");
    $mysqli->query("INSERT INTO pegawai VALUES ('A','Admin Uji','ADM','AKTIF'),('H','HR Uji','SDM','AKTIF'),('P1','PJ Satu','UNIT','AKTIF'),('P2','PJ Dua','UNIT','AKTIF'),('E1','Pegawai Satu','UNIT','AKTIF'),('E2','Pegawai Dua','UNIT','AKTIF'),('OFF','Pegawai Keluar','UNIT','KELUAR'),('XSS','<img src=x onerror=alert(1)>','UNIT','AKTIF')");
    for ($i=0;$i<27;$i++) { AptdCutiService::query($mysqli,"INSERT INTO pegawai VALUES (?,?, 'UNIT','AKTIF')",['F'.$i,'Fixture '.sprintf('%02d',$i)]); }
    $mysqli->query("ALTER TABLE pegawai ADD COLUMN jbtn VARCHAR(25) NOT NULL DEFAULT 'Staf Uji'");
    $mysqli->query("UPDATE pegawai SET jbtn='Kepala Fixture 26' WHERE nik='F26'");
    $mysqli->query("UPDATE pegawai SET jbtn='Jabatan Pegawai Satu' WHERE nik='E1'");
    $mysqli->query("INSERT INTO tb_users VALUES (7,'Akun Cocok F26','F26','users','[\"cuti_dashboard\"]',1),(8,'Akun Pegawai Nonaktif','OFF','users','[\"cuti_dashboard\"]',1)");
    $service=new AptdCutiService($mysqli,$db); $service->ready();
    cuti_session(5); cuti_reject(function()use($service){$service->actor();},'Akun tanpa master ditolak');
    cuti_session(6); cuti_reject(function()use($service){$service->actor();},'Akun tanpa menu ditolak');
    cuti_session(1); cuti_check($service->actor()['role']==='ADMIN' && $service->actor()['nik']==='', 'AR-206 Admin tanpa master tetap dikenali dengan identitas akun');
    foreach ([[1,'A','KEPEGAWAIAN'],[2,'H','KEPEGAWAIAN'],[3,'P1','PENANGGUNG_JAWAB'],[4,'P2','PENANGGUNG_JAWAB']] as [$id,$nik,$role]) {
        cuti_post('set_pj_save',['id_user_aptd'=>(string)$id,'nik_pegawai'=>$nik,'peran_cuti'=>$role,'jabatan_label'=>'Unit Uji','is_aktif'=>'1']);
    }
    cuti_check($service->actor()['nik']==='A','Master opsional menyediakan identitas pegawai Admin');
    cuti_reject(function(){cuti_post('set_pj_save',['id_user_aptd'=>'5','nik_pegawai'=>'OFF','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Unit','is_aktif'=>'1']);},'Master pegawai tidak aktif ditolak');
    cuti_session(2); cuti_reject(function(){cuti_post('set_pj_delete',['id_pj'=>'2']);},'Kepegawaian tidak menghapus hubungan sendiri'); cuti_session(1);
    cuti_post('mapping_bulk_save',['nik_pj'=>'P1','selected_niks'=>['E1','XSS','E1']]);
    cuti_post('mapping_bulk_save',['nik_pj'=>'P2','selected_niks'=>['E2']]);
    cuti_reject(function(){cuti_post('mapping_bulk_save',['nik_pj'=>'P1','selected_niks'=>['F0','OFF']]);},'Bulk nonaktif gagal atomik');
    cuti_check(!$db->query("SELECT 1 FROM cuti_mapping_pegawai WHERE nik_pegawai='F0'")->num_rows,'Bulk tidak menyisakan sebagian mapping');
    cuti_post('mapping_bulk_save',['nik_pj'=>'P1','selected_niks'=>['F0']]);
    cuti_check((int)$db->query("SELECT COUNT(*) n FROM cuti_mapping_pegawai WHERE nik_pj='P1'")->fetch_assoc()['n']===3,'Simpan halaman lain mempertahankan mapping lama');
    cuti_post('mapping_delete',['nik_pj'=>'P1','selected_niks'=>['F0']]);
    cuti_check((int)$db->query("SELECT COUNT(*) n FROM cuti_mapping_pegawai WHERE nik_pj='P1'")->fetch_assoc()['n']===2,'Hapus mapping hanya target terpilih');
    foreach (['CUTI01','CUTI02','CUTI03','CUTI04','CUTI05','CUTI06'] as $no) { cuti_seed_application($no); }
    cuti_seed_application('OTHER','E2'); cuti_seed_application('XSS01','XSS');
    cuti_seed_application('CROSS','E1','2026-12-29','2027-01-03');
    cuti_session(3); $actor=$service->actor();
    cuti_check(count($service->applications($actor,[])['rows'])===8,'PJ hanya melihat mapping sendiri');
    cuti_reject(function(){cuti_post('set_pj_delete',['id_pj'=>'2']);},'PJ tidak bisa master');
    cuti_reject(function(){cuti_post('mapping_bulk_save',['nik_pj'=>'P2','selected_niks'=>['E1']]);},'PJ tidak bisa mapping untuk PJ lain');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'OTHER','keputusan'=>'DISETUJUI']);},'PJ tidak memverifikasi pegawai luar mapping');
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI01','keputusan'=>'DISETUJUI']);},'PJ tidak dapat finalisasi');
    cuti_reject(function()use($service){$service->mutate(['handler'=>'verif_pj','csrf_token'=>'wrong']);},'CSRF ditolak');
    cuti_post('verif_pj',['no_pengajuan'=>'CUTI01','keputusan'=>'DISETUJUI','catatan'=>'Tahap 1']);
    cuti_check(cuti_status('CUTI01')==='Proses Pengajuan','Tahap 1 tidak menulis status final SIMRS');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'CUTI01','keputusan'=>'DITOLAK']);},'Tahap 1 terkunci');
    cuti_post('verif_pj',['no_pengajuan'=>'CUTI02','keputusan'=>'DITOLAK']);
    cuti_check(cuti_status('CUTI02')==='Ditolak' && cuti_verification('CUTI02')['sync_status']==='DONE','AR-212 penolakan Kepala Ruangan langsung menyinkronkan status Ditolak');
    foreach (['CUTI03','CUTI04','CUTI05','CUTI06'] as $no) { cuti_post('verif_pj',['no_pengajuan'=>$no,'keputusan'=>'DISETUJUI']); }
    cuti_check($service->applications($actor,['dari'=>'2027-01-01','sampai'=>'2027-01-02'])['count']===1,'Rentang overlap lintas tahun');
    cuti_check($service->applications($actor,['dari'=>'2027-01-01'])['count']===1,'Filter tanggal satu sisi');
    cuti_reject(function()use($service,$actor){$service->applications($actor,['dari'=>'2026-02-30']);},'Tanggal mustahil ditolak');
    cuti_reject(function()use($service,$actor){$service->applications($actor,['dari'=>'2027-01-01','sampai'=>'2026-01-01']);},'Rentang terbalik ditolak');
    cuti_session(2); cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'CROSS','keputusan'=>'DISETUJUI']);},'Final sebelum PJ ditolak');
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI02','keputusan'=>'DISETUJUI']);},'Penolakan PJ tidak dapat disetujui final walau POST dipalsukan');
    cuti_check(cuti_verification('CUTI02')['status_kepegawaian']==='MENUNGGU','Penolakan POST tidak menyimpan keputusan');
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI02','keputusan'=>'DITOLAK']);},'AR-212 penolakan lanjutan Kepegawaian juga diblokir');
    cuti_check(cuti_status('CUTI02')==='Ditolak' && cuti_verification('CUTI02')['nik_verifikator_sdm']===null,'AR-212 penolakan Kepala Ruangan tidak membuat verifikasi Kepegawaian');
    cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI01','keputusan'=>'DISETUJUI']);
    cuti_check(cuti_status('CUTI01')==='Disetujui' && cuti_verification('CUTI01')['sync_status']==='DONE','Persetujuan final tersinkron');
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI01','keputusan'=>'DITOLAK']);},'Final tidak dapat diganti');
    cuti_reject(function(){cuti_post('delete',['no_pengajuan'=>'CUTI01']);},'Penghapusan cuti dilarang');
    cuti_check($service->employees($service->actor(),[])['count']===34,'Daftar mapping hanya pegawai aktif');
    cuti_check(count($service->employees($service->actor(),['p'=>'2'])['rows'])===9,'Paginasi pegawai server-side');
    $mysqli->query("UPDATE pegawai SET stts_aktif='KELUAR' WHERE nik='H'");
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI03','keputusan'=>'DISETUJUI']);},'Pegawai verifikator nonaktif ditolak');
    $mysqli->query("UPDATE pegawai SET stts_aktif='AKTIF' WHERE nik='H'");
    $mysqli->query('UPDATE tb_users SET is_aktif=0 WHERE id_users=2');
    cuti_reject(function()use($service){$service->actor();},'Sesi akun nonaktif ditolak');
    $mysqli->query('UPDATE tb_users SET is_aktif=1 WHERE id_users=2');
    $mysqli->query("UPDATE pengajuan_cuti SET kepentingan='Diubah setelah tahap satu' WHERE no_pengajuan='CUTI03'");
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI03','keputusan'=>'DISETUJUI']);},'Perubahan sumber sesudah tahap 1 diblokir');
    $mysqli->query("CREATE TRIGGER fail_cuti BEFORE UPDATE ON pengajuan_cuti FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture source write failure'");
    cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI04','keputusan'=>'DISETUJUI']);
    cuti_check(cuti_verification('CUTI04')['sync_status']==='PENDING' && cuti_status('CUTI04')==='Proses Pengajuan','Gagal sumber menyisakan outbox PENDING');
    $mysqli->query('DROP TRIGGER fail_cuti');
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI04','keputusan'=>'DITOLAK']);},'Keputusan saat pending juga terkunci');
    cuti_post('sync_retry',['no_pengajuan'=>'CUTI04']);
    cuti_check(cuti_status('CUTI04')==='Disetujui' && cuti_verification('CUTI04')['sync_status']==='DONE','Retry menyelesaikan sinkronisasi keputusan yang sama');
    $db->query("CREATE TRIGGER fail_sync_audit BEFORE INSERT ON cuti_audit_log FOR EACH ROW BEGIN IF NEW.aksi='SYNC_DONE' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture local acknowledgement failure'; END IF; END");
    cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI05','keputusan'=>'DISETUJUI']);
    cuti_check(cuti_status('CUTI05')==='Disetujui' && cuti_verification('CUTI05')['sync_status']==='PENDING','Commit sumber diikuti gagal acknowledgment dapat dipulihkan');
    $db->query('DROP TRIGGER fail_sync_audit');
    cuti_post('sync_retry',['no_pengajuan'=>'CUTI05']);
    cuti_check(cuti_verification('CUTI05')['sync_status']==='DONE','Retry idempotent ketika sumber sudah final sesuai keputusan');
    $mysqli->query("CREATE TRIGGER fail_cuti BEFORE UPDATE ON pengajuan_cuti FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture source failure'");
    cuti_post('verif_kepegawaian',['no_pengajuan'=>'CUTI06','keputusan'=>'DISETUJUI']);
    $mysqli->query('DROP TRIGGER fail_cuti');
    $mysqli->query("UPDATE pengajuan_cuti SET status='Ditolak' WHERE no_pengajuan='CUTI06'");
    cuti_post('sync_retry',['no_pengajuan'=>'CUTI06']);
    cuti_check(cuti_verification('CUTI06')['sync_status']==='CONFLICT' && cuti_status('CUTI06')==='Ditolak','Konflik sumber tidak ditimpa');
    $service->denial('fixture forbidden action');
    cuti_check((int)$db->query("SELECT COUNT(*) n FROM cuti_audit_log WHERE aksi='ACCESS_DENIED'")->fetch_assoc()['n']>0,'Penolakan akses diaudit');
    cuti_check((int)$db->query("SELECT COUNT(*) n FROM cuti_audit_log WHERE aksi='VERIFY_FINAL' AND target_ref='CUTI01'")->fetch_assoc()['n']===1,'Replay tidak menduplikasi audit final');
    cuti_session(1); cuti_check(count($service->logs([])['rows'])>0,'Log audit dapat dibaca');
    $mysqli->query("UPDATE pegawai SET stts_aktif='KELUAR' WHERE nik='P2'");
    $mysqli->query('UPDATE tb_users SET is_aktif=0 WHERE id_users=4');
    cuti_post('set_pj_save',['id_pj'=>'4','id_user_aptd'=>'4','nik_pegawai'=>'P2','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Unit Nonaktif','is_aktif'=>'0']);
    cuti_check($service->employees($service->actor(),['mapped'=>'1'],'P2')['count']===1,'Mapping Kepala Ruangan nonaktif tetap dapat ditinjau untuk pembersihan');
    cuti_reject(function(){cuti_post('mapping_bulk_save',['nik_pj'=>'P2','selected_niks'=>['E1']]);},'Tidak menambah mapping pada Kepala Ruangan nonaktif');
    cuti_post('mapping_delete',['nik_pj'=>'P2','selected_niks'=>['E2']]);
    cuti_check($service->employees($service->actor(),['mapped'=>'1'],'P2')['count']===0,'Mapping Kepala Ruangan nonaktif dapat dilepas oleh Admin');
    $mysqli->query("UPDATE pegawai SET stts_aktif='AKTIF' WHERE nik='P2'");
    $mysqli->query('UPDATE tb_users SET is_aktif=1 WHERE id_users=4');
    cuti_post('set_pj_save',['id_pj'=>'4','id_user_aptd'=>'4','nik_pegawai'=>'P2','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Unit Uji','is_aktif'=>'1']);
    cuti_post('mapping_bulk_save',['nik_pj'=>'P2','selected_niks'=>['E2']]);
    $mysqli->query("UPDATE tb_users SET akses_menu='[\"*\"]' WHERE id_users=3");
    cuti_session(3); cuti_check($service->actor()['role']==='PENANGGUNG_JAWAB','Wildcard hak menu tidak menaikkan peran cuti');
    cuti_reject(function(){cuti_post('set_pj_delete',['id_pj'=>'2']);},'Wildcard tetap tidak memberi kewenangan master kepada Kepala Ruangan');
    $mysqli->query("UPDATE tb_users SET akses_menu='[\"cuti_dashboard\"]' WHERE id_users=3");
    cuti_session(1);
    $accounts=array_column($service->accounts(),null,'id_users');
    cuti_check($accounts[7]['employee_nik']==='F26' && $accounts[7]['employee_nama']==='Fixture 26'
        && $accounts[7]['employee_jabatan']==='Kepala Fixture 26' && $accounts[7]['employee_status']==='AKTIF','AR-205 username direlasikan ke NIK dengan data autofill');
    cuti_check($accounts[5]['employee_nik']===null,'AR-205 akun tanpa NIK cocok tetap tersedia untuk koreksi manual');
    cuti_check($accounts[8]['employee_status']==='KELUAR','AR-205 status pegawai sumber dipertahankan untuk mencegah autofill nonaktif');
    $choices=array_column($service->masterEmployees(),null,'nik');
    cuti_check(count($choices)===34 && isset($choices['F26']) && !isset($choices['OFF']),'AR-205 dropdown koreksi memuat semua pegawai aktif termasuk di luar halaman pertama');
    cuti_post('set_pj_save',['id_user_aptd'=>'7','nik_pegawai'=>'F25','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Koreksi Manual','is_aktif'=>'0']);
    $manual=$db->query('SELECT * FROM cuti_master_pj WHERE id_user_aptd=7')->fetch_assoc();
    cuti_check($manual['nik_pegawai']==='F25' && $manual['jabatan_label']==='Koreksi Manual' && (int)$manual['is_aktif']===0,'AR-205 pilihan NIK jabatan dan status manual tersimpan tanpa dipaksa kembali ke username');
    cuti_post('set_pj_delete',['id_pj'=>(string)$manual['id_pj']]);
    cuti_reject(function(){cuti_post('set_pj_save',['id_user_aptd'=>'7','nik_pegawai'=>'OFF','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Palsu','is_aktif'=>'1']);},'AR-205 koreksi pegawai nonaktif lewat POST tetap ditolak');
    cuti_session(3); cuti_reject(function()use($service){$service->masterEmployees();},'AR-205 daftar master tidak dibuka untuk Kepala Ruangan');
    cuti_session(1);
    // Exercise the whole Admin workflow without any master or employee identity.
    cuti_post('set_pj_delete',['id_pj'=>'1']);
    $unlinked=$service->actor();
    cuti_check($unlinked['role']==='ADMIN' && $unlinked['nik']==='' && $unlinked['nama']==='Admin Uji','AR-206 Admin memakai nama akun ketika tidak memiliki master');
    cuti_check($service->applications($unlinked,[])['count']===9,'AR-206 Admin tanpa master melihat semua pengajuan termasuk di luar mapping');
    cuti_check(count($service->masterEmployees())===34 && count($service->masters())===3,'AR-206 Admin tanpa master membaca master dan pilihan pegawai');
    cuti_post('mapping_bulk_save',['nik_pj'=>'P1','selected_niks'=>['F26']]);
    cuti_check(in_array('F26',$service->employees($unlinked,['mapped'=>'1'],'P1')['mapped'],true),'AR-206 Admin tanpa master menambahkan mapping');
    cuti_post('mapping_delete',['nik_pj'=>'P1','selected_niks'=>['F26']]);
    cuti_check(!in_array('F26',$service->employees($unlinked,['mapped'=>'1'],'P1')['mapped'],true),'AR-206 Admin tanpa master menghapus mapping');
    cuti_session(3); cuti_post('verif_pj',['no_pengajuan'=>'CROSS','keputusan'=>'DISETUJUI']);
    cuti_session(1);
    cuti_post('verif_kepegawaian',['no_pengajuan'=>'CROSS','keputusan'=>'DISETUJUI']);
    cuti_check(cuti_status('CROSS')==='Disetujui' && cuti_verification('CROSS')['sync_status']==='DONE','AR-206 Admin tanpa master dapat finalisasi dan sinkronisasi');
    $audit=$db->query("SELECT * FROM cuti_audit_log WHERE aksi='VERIFY_FINAL' AND target_ref='CROSS'")->fetch_assoc();
    cuti_check($audit['nik_aktor']==='' && $audit['nama_aktor']==='Admin Uji' && $audit['peran_aktor']==='ADMIN'
        && json_decode($audit['detail_json'],true)['id_user']===1,'AR-206 audit Admin tanpa master tetap memuat id akun dan nama');
    cuti_check(count($service->logs([])['rows'])>0,'AR-206 Admin tanpa master dapat membaca audit');
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'OTHER','keputusan'=>'DISETUJUI']);},'AR-206 akses Admin tidak melewati syarat verifikasi pertama');
    cuti_seed_application('A206SYNC'); cuti_seed_application('A206REJ');
    cuti_session(3);
    cuti_post('verif_pj',['no_pengajuan'=>'A206SYNC','keputusan'=>'DISETUJUI']);
    cuti_post('verif_pj',['no_pengajuan'=>'A206REJ','keputusan'=>'DITOLAK']);
    cuti_session(1);
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'A206REJ','keputusan'=>'DISETUJUI']);},'AR-206 Admin tanpa master tidak boleh menyetujui penolakan Kepala Ruangan');
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'A206REJ','keputusan'=>'DITOLAK']);},'AR-212 Admin tanpa master tidak dapat melanjutkan penolakan Kepala Ruangan');
    cuti_check(cuti_status('A206REJ')==='Ditolak','AR-212 penolakan Kepala Ruangan sudah final bagi Admin tanpa master');
    $mysqli->query("CREATE TRIGGER fail_cuti BEFORE UPDATE ON pengajuan_cuti FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture Admin source failure'");
    cuti_post('verif_kepegawaian',['no_pengajuan'=>'A206SYNC','keputusan'=>'DISETUJUI']);
    cuti_check(cuti_verification('A206SYNC')['sync_status']==='PENDING','AR-206 kegagalan sinkronisasi Admin tanpa master tetap tercatat');
    $mysqli->query('DROP TRIGGER fail_cuti');
    cuti_post('sync_retry',['no_pengajuan'=>'A206SYNC']);
    cuti_check(cuti_verification('A206SYNC')['sync_status']==='DONE' && cuti_status('A206SYNC')==='Disetujui','AR-206 Admin tanpa master dapat mengulang sinkronisasi');
    $mysqli->query('UPDATE tb_users SET is_aktif=0 WHERE id_users=1');
    cuti_reject(function()use($service){$service->actor();},'AR-206 Admin dengan akun nonaktif tetap ditolak');
    $mysqli->query('UPDATE tb_users SET is_aktif=1 WHERE id_users=1');
    cuti_session(5); $_SESSION['level']='admin';
    cuti_reject(function()use($service){$service->actor();},'AR-206 pemalsuan level sesi tidak memberikan bypass Admin');
    $mysqli->query("UPDATE tb_users SET akses_menu='[\"*\"]' WHERE id_users=5");
    cuti_session(5); cuti_reject(function()use($service){$service->actor();},'AR-206 akses menu penuh non-Admin tetap memerlukan master');
    $mysqli->query("UPDATE tb_users SET akses_menu='[\"cuti_dashboard\"]' WHERE id_users=5");
    // Test an optional inactive link, and preserve the browser fixture as unlinked.
    cuti_session(1);
    cuti_post('set_pj_save',['id_user_aptd'=>'1','nik_pegawai'=>'A','peran_cuti'=>'KEPEGAWAIAN','jabatan_label'=>'Admin Opsional','is_aktif'=>'1']);
    $adminMaster=$db->query('SELECT id_pj FROM cuti_master_pj WHERE id_user_aptd=1')->fetch_assoc();
    cuti_post('set_pj_save',['id_pj'=>(string)$adminMaster['id_pj'],'id_user_aptd'=>'1','nik_pegawai'=>'A','peran_cuti'=>'KEPEGAWAIAN','jabatan_label'=>'Admin Opsional','is_aktif'=>'0']);
    cuti_check($service->actor()['role']==='ADMIN' && $service->actor()['nik']==='','AR-206 master opsional nonaktif tidak memblokir Admin');
    cuti_post('set_pj_save',['id_pj'=>(string)$adminMaster['id_pj'],'id_user_aptd'=>'1','nik_pegawai'=>'A','peran_cuti'=>'KEPEGAWAIAN','jabatan_label'=>'Admin Opsional','is_aktif'=>'1']);
    $mysqli->query("UPDATE pegawai SET stts_aktif='KELUAR' WHERE nik='A'");
    cuti_check($service->actor()['role']==='ADMIN' && $service->actor()['nik']==='','AR-206 pegawai opsional nonaktif tidak memblokir akun Admin aktif');
    $mysqli->query("UPDATE pegawai SET stts_aktif='AKTIF' WHERE nik='A'");
    cuti_post('set_pj_delete',['id_pj'=>(string)$adminMaster['id_pj']]);
    // AR-207 uses source-approved annual history, regardless of display filters.
    foreach ([['A207ZERO','F4',3,'Proses Pengajuan','Tahunan','2026-12-20'],
        ['A207ZOTHER','F4',9,'Disetujui','Sakit','2026-12-20'],
        ['A207POS','F5',3,'Proses Pengajuan','Tahunan','2026-12-20'],
        ['A207USED1','F5',4,'Disetujui','Tahunan','2026-12-20'],
        ['A207USED2','F5',2,'Disetujui','Tahunan','2026-12-21'],
        ['A207OLD','F5',5,'Disetujui','Tahunan','2025-02-01'],
        ['A207REJECT','F5',8,'Ditolak','Tahunan','2026-12-20'],
        ['A207SICK','F5',9,'Disetujui','Sakit','2026-12-20'],
        ['A207BIG','F5',5,'Disetujui','Besar','2026-12-20'],
        ['A207EXACT','F6',12,'Disetujui','Tahunan','2026-12-20'],
        ['A207OVER','F7',15,'Disetujui','Tahunan','2026-12-20']] as [$no,$nik,$days,$status,$urgency,$start]) {
        cuti_seed_application($no,$nik,$start,$start);
        AptdCutiService::query($mysqli,'UPDATE pengajuan_cuti SET jumlah=?,status=?,urgensi=?,tanggal=? WHERE no_pengajuan=?',[$days,$status,$urgency,$start,$no]);
    }
    cuti_post('mapping_bulk_save',['nik_pj'=>'P1','selected_niks'=>['F4','F5','F6']]);
    cuti_post('mapping_bulk_save',['nik_pj'=>'P2','selected_niks'=>['F7']]);
    $annualRows=array_column($service->applications($service->actor(),['search'=>'A207'])['rows'],null,'no_pengajuan');
    cuti_check($annualRows['A207ZERO']['annual_balance']===['allowance'=>12,'used'=>0,'remaining'=>12,'period_label'=>'Semua riwayat'],'AR-207 pegawai tanpa Tahunan Disetujui menyisakan 12 hari');
    cuti_check($annualRows['A207POS']['annual_balance']['used']===11 && $annualRows['A207POS']['annual_balance']['remaining']===1,'AR-207 menjumlahkan Tahunan Disetujui lintas tahun dan mengecualikan status/jenis lain');
    cuti_check($annualRows['A207EXACT']['annual_balance']['remaining']===0,'AR-207 pemakaian tepat 12 menyisakan nol');
    cuti_check($annualRows['A207OVER']['annual_balance']['remaining']===-3,'AR-207 kelebihan jatah mempertahankan sisa negatif');
    cuti_check(!isset($annualRows['A207SICK']['annual_balance']) && !isset($annualRows['A207BIG']['annual_balance']),'AR-207 tidak menambahkan indikator pada jenis selain Tahunan');
    foreach (['A207POS','A207USED1','A207REJECT','A207OLD'] as $no) {
        cuti_check($annualRows[$no]['annual_balance']['remaining']===1,'AR-207 setiap pengajuan Tahunan pegawai yang sama memuat saldo identik');
    }
    $filtered=$service->applications($service->actor(),['search'=>'A207POS','filter_status'=>'Proses Pengajuan','filter_urgensi'=>'Tahunan','dari'=>'2026-12-01','sampai'=>'2026-12-31']);
    cuti_check(count($filtered['rows'])===1 && $filtered['rows'][0]['annual_balance']['used']===11,'AR-207 pencarian status urgensi dan tanggal tidak mengurangi riwayat saldo');
    for ($i=0;$i<30;$i++) { cuti_seed_application('A207PAGE'.sprintf('%02d',$i),'F5'); }
    $secondPage=$service->applications($service->actor(),['search'=>'A207PAGE','p'=>'2']);
    cuti_check($secondPage['count']===30 && count($secondPage['rows'])===5 && $secondPage['rows'][0]['annual_balance']['remaining']===1,'AR-207 saldo halaman kedua tetap menghitung seluruh riwayat bukan baris halaman');
    cuti_session(3);
    $pjBalances=$service->applications($service->actor(),['search'=>'A207']);
    cuti_check(!in_array('A207OVER',array_column($pjBalances['rows'],'no_pengajuan'),true),'AR-207 indikator tidak membuka pengajuan di luar mapping Kepala Ruangan');
    $pjFiltered=$service->applications($service->actor(),['search'=>'A207POS']);
    cuti_check($pjFiltered['rows'][0]['annual_balance']['remaining']===1,'AR-207 Kepala Ruangan mendapatkan perhitungan yang sama');
    cuti_post('verif_pj',['no_pengajuan'=>'A207POS','keputusan'=>'DISETUJUI']);
    cuti_check($service->applications($service->actor(),['search'=>'A207POS'])['rows'][0]['annual_balance']['remaining']===1,'AR-207 persetujuan Kepala Ruangan belum mengurangi saldo SIMRS');
    cuti_session(2);
    cuti_check($service->applications($service->actor(),['search'=>'A207POS'])['rows'][0]['annual_balance']['remaining']===1,'AR-207 Kepegawaian mendapatkan perhitungan yang sama');
    $mysqli->query("CREATE TRIGGER fail_cuti BEFORE UPDATE ON pengajuan_cuti FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture AR207 source failure'");
    cuti_post('verif_kepegawaian',['no_pengajuan'=>'A207POS','keputusan'=>'DISETUJUI']);
    cuti_check($service->applications($service->actor(),['search'=>'A207POS'])['rows'][0]['annual_balance']['remaining']===1,'AR-207 keputusan lokal yang belum tersinkron tidak mengurangi saldo sumber');
    $mysqli->query('DROP TRIGGER fail_cuti');
    cuti_post('sync_retry',['no_pengajuan'=>'A207POS']);
    cuti_check($service->applications($service->actor(),['search'=>'A207POS'])['rows'][0]['annual_balance']['remaining']===-2,'AR-207 saldo diperbarui setelah finalisasi berhasil ke sumber');
    // Restore the pending application for independent browser verification.
    $mysqli->query("UPDATE pengajuan_cuti SET status='Proses Pengajuan' WHERE no_pengajuan='A207POS'");
    $db->query("DELETE FROM cuti_verifikasi WHERE no_pengajuan='A207POS'");
    cuti_session(1);
    // AR-209: Admin identity and an active, mapped PJ capability can coexist.
    foreach(['A209OK','A209REJ','A209WAIT'] as $no){cuti_seed_application($no,'E1');}
    cuti_seed_application('A209OUT','E2');
    cuti_check($service->actor()['role']==='ADMIN' && !AptdCutiService::pjVerifier($service->actor()),'AR-209 Admin tanpa master tetap Admin tetapi bukan verifikator tahap pertama');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A209OK','keputusan'=>'DISETUJUI']);},'AR-209 Admin tanpa master tidak mendapat bypass tahap pertama');
    cuti_post('set_pj_save',['id_user_aptd'=>'1','nik_pegawai'=>'A','peran_cuti'=>'KEPEGAWAIAN','jabatan_label'=>'Admin SDM','is_aktif'=>'1']);
    $adminMaster=$db->query('SELECT id_pj FROM cuti_master_pj WHERE id_user_aptd=1')->fetch_assoc();
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A209OK','keputusan'=>'DISETUJUI']);},'AR-209 master Kepegawaian tidak memenuhi peran Kepala Ruangan untuk Admin');
    cuti_post('set_pj_save',['id_pj'=>(string)$adminMaster['id_pj'],'id_user_aptd'=>'1','nik_pegawai'=>'A','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Admin Karu','is_aktif'=>'1']);
    cuti_check($service->actor()['role']==='ADMIN' && AptdCutiService::pjVerifier($service->actor()),'AR-209 Admin mempertahankan peran Admin sambil memiliki kemampuan verifikasi Karu');
    cuti_check(!$service->applications($service->actor(),['search'=>'A209OK'])['rows'][0]['can_verify_pj'],'AR-209 Admin Karu tanpa mapping tidak menampilkan tombol tahap pertama');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A209OK','keputusan'=>'DISETUJUI']);},'AR-209 mapping Kepala Ruangan lain tidak dianggap sebagai mapping Admin');
    cuti_post('mapping_bulk_save',['nik_pj'=>'A','selected_niks'=>['E1']]);
    cuti_check($service->applications($service->actor(),['search'=>'A209OK'])['rows'][0]['can_verify_pj'],'AR-209 baris pegawai hasil mapping Admin menampilkan kemampuan verifikasi');
    cuti_check(!$service->applications($service->actor(),['search'=>'A209OUT'])['rows'][0]['can_verify_pj'],'AR-209 Admin tetap melihat data global tetapi tidak memverifikasi Karu di luar mapping');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A209OUT','keputusan'=>'DISETUJUI','nik_pj'=>'P2','can_verify_pj'=>'1']);},'AR-209 pemalsuan NIK Kepala Ruangan dan kemampuan pada POST tidak melewati mapping');
    cuti_post('verif_pj',['no_pengajuan'=>'A209OK','keputusan'=>'DISETUJUI','catatan'=>'Admin melakukan verifikasi Karu']);
    $adminFirst=cuti_verification('A209OK');
    cuti_check($adminFirst['status_pj']==='DISETUJUI' && $adminFirst['nik_verifikator_pj']==='A'
        && $adminFirst['status_kepegawaian']==='MENUNGGU' && cuti_status('A209OK')==='Proses Pengajuan','AR-209 persetujuan tahap pertama Admin tidak otomatis memfinalisasi SIMRS');
    $adminAudit=$db->query("SELECT * FROM cuti_audit_log WHERE aksi='VERIFY_PJ' AND target_ref='A209OK'")->fetch_assoc();
    $adminDetail=json_decode($adminAudit['detail_json'],true);
    cuti_check($adminAudit['peran_aktor']==='ADMIN' && $adminAudit['nik_aktor']==='A' && $adminAudit['nama_aktor']==='Admin Uji'
        && $adminDetail['id_user']===1 && $adminDetail['detail']['stage']==='KEPALA_RUANGAN'
        && $adminDetail['detail']['decision']==='DISETUJUI','AR-209 audit memuat identitas Admin nomor pengajuan dan tahap Kepala Ruangan');
    cuti_check(!$service->applications($service->actor(),['search'=>'A209OK'])['rows'][0]['can_verify_pj'],'AR-209 tombol tahap pertama berhenti setelah keputusan Admin tersimpan');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A209OK','keputusan'=>'DITOLAK']);},'AR-209 Admin tidak dapat mengganti keputusan tahap pertama');
    cuti_session(3);cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A209OK','keputusan'=>'DITOLAK']);},'AR-209 Karu lain tidak dapat menimpa keputusan Admin pada pegawai yang sama');cuti_session(1);
    cuti_check((int)$db->query("SELECT COUNT(*) n FROM cuti_audit_log WHERE aksi='VERIFY_PJ' AND target_ref='A209OK'")->fetch_assoc()['n']===1,'AR-209 replay tidak menduplikasi audit keputusan');
    cuti_post('verif_pj',['no_pengajuan'=>'A209REJ','keputusan'=>'DITOLAK']);
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'A209REJ','keputusan'=>'DISETUJUI']);},'AR-209 penolakan tahap pertama Admin tetap tidak dapat disetujui final');
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'A209REJ','keputusan'=>'DITOLAK']);},'AR-212 Admin Karu tidak dapat melakukan verifikasi lanjutan setelah penolakan');
    cuti_check(cuti_status('A209REJ')==='Ditolak' && cuti_verification('A209REJ')['sync_status']==='DONE','AR-212 penolakan Admin sebagai Kepala Ruangan langsung mengakhiri proses dan memperbarui SIMRS');
    cuti_post('verif_kepegawaian',['no_pengajuan'=>'A209OK','keputusan'=>'DISETUJUI']);
    cuti_check(cuti_status('A209OK')==='Disetujui' && cuti_verification('A209OK')['sync_status']==='DONE','AR-209 akses final Admin tetap tersedia setelah tahap pertama');
    cuti_post('set_pj_save',['id_pj'=>(string)$adminMaster['id_pj'],'id_user_aptd'=>'1','nik_pegawai'=>'A','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Admin Karu','is_aktif'=>'0']);
    cuti_check($service->actor()['role']==='ADMIN' && !AptdCutiService::pjVerifier($service->actor()),'AR-209 master Karu nonaktif mencabut kemampuan tahap pertama tanpa mencabut hak Admin');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A209WAIT','keputusan'=>'DISETUJUI']);},'AR-209 Admin dengan master nonaktif ditolak backend tahap pertama');
    cuti_post('set_pj_save',['id_pj'=>(string)$adminMaster['id_pj'],'id_user_aptd'=>'1','nik_pegawai'=>'A','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Admin Karu','is_aktif'=>'1']);
    $mysqli->query("UPDATE pegawai SET stts_aktif='KELUAR' WHERE nik='A'");
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A209WAIT','keputusan'=>'DISETUJUI']);},'AR-209 pegawai Admin nonaktif tidak menjadi verifikator Kepala Ruangan');
    $mysqli->query("UPDATE pegawai SET stts_aktif='AKTIF' WHERE nik='A'");
    $mysqli->query('UPDATE tb_users SET is_aktif=0 WHERE id_users=1');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A209WAIT','keputusan'=>'DISETUJUI']);},'AR-209 akun Admin nonaktif tetap ditolak');
    $mysqli->query('UPDATE tb_users SET is_aktif=1 WHERE id_users=1');
    $staleAdmin=$service->actor();
    cuti_post('mapping_delete',['nik_pj'=>'A','selected_niks'=>['E1']]);
    cuti_check(!$service->applications($staleAdmin,['search'=>'A209WAIT'])['rows'][0]['can_verify_pj'],'AR-209 daftar memeriksa ulang mapping meskipun identitas aktor telah dimuat');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A209WAIT','keputusan'=>'DISETUJUI']);},'AR-209 pencabutan mapping setelah halaman terbuka berlaku pada POST');
    cuti_post('set_pj_delete',['id_pj'=>(string)$adminMaster['id_pj']]);
    cuti_check($service->actor()['role']==='ADMIN' && !AptdCutiService::pjVerifier($service->actor()),'AR-209 menghapus master Karu hanya mencabut kemampuan tahap pertama Admin');
    cuti_session(3);cuti_post('verif_pj',['no_pengajuan'=>'A209WAIT','keputusan'=>'DISETUJUI']);
    cuti_check(cuti_verification('A209WAIT')['nik_verifikator_pj']==='P1','AR-209 verifikasi Kepala Ruangan non-Admin tetap berjalan');
    cuti_session(1);
    // AR-212: first-stage rejection is terminal, including outbox failures and old records.
    foreach(['CUTI02','A209REJ'] as $no){
        $before=cuti_verification($no);
        foreach([1,2] as $id){
            cuti_session($id);
            foreach(['DISETUJUI','DITOLAK'] as $decision){
                cuti_reject(function()use($no,$decision){cuti_post('verif_kepegawaian',['no_pengajuan'=>$no,'keputusan'=>$decision]);},'AR-212 Admin/Kepegawaian menolak semua keputusan lanjutan');
            }
            cuti_check(cuti_verification($no)===$before,'AR-212 percobaan lanjutan tidak mengubah keputusan atau identitas verifikator');
            cuti_check($service->applications($service->actor(),['search'=>$no])['count']===1,'AR-212 penolakan tetap terlihat oleh Admin dan Kepegawaian');
        }
        cuti_check($before['status_kepegawaian']==='MENUNGGU' && $before['nik_verifikator_sdm']===null
            && $before['waktu_verif_sdm']===null && $before['catatan_sdm']===null,'AR-212 tidak menciptakan catatan final Kepegawaian');
        cuti_check((int)$db->query("SELECT COUNT(*) n FROM cuti_audit_log WHERE aksi='VERIFY_FINAL' AND target_ref='".$no."'")->fetch_assoc()['n']===0,'AR-212 tidak menciptakan audit final Kepegawaian');
        $audit=$db->query("SELECT * FROM cuti_audit_log WHERE aksi='VERIFY_PJ' AND target_ref='".$no."'")->fetch_assoc();
        $detail=json_decode($audit['detail_json'],true)['detail'];
        cuti_check($detail['workflow_stopped']===true && $detail['stage']==='KEPALA_RUANGAN' && $detail['decision']==='DITOLAK','AR-212 audit penolakan menyatakan tahap dan penghentian proses');
    }
    cuti_seed_application('A212FINAL');
    cuti_session(3);cuti_post('verif_pj',['no_pengajuan'=>'A212FINAL','keputusan'=>'DISETUJUI']);
    cuti_check(cuti_status('A212FINAL')==='Proses Pengajuan','AR-212 persetujuan Kepala Ruangan tetap menunggu tahap final');
    cuti_session(2);cuti_post('verif_kepegawaian',['no_pengajuan'=>'A212FINAL','keputusan'=>'DITOLAK','catatan'=>'Ditolak Kepegawaian']);
    $final=cuti_verification('A212FINAL');
    cuti_check(cuti_status('A212FINAL')==='Ditolak' && $final['status_pj']==='DISETUJUI' && $final['status_kepegawaian']==='DITOLAK'
        && $final['nik_verifikator_sdm']==='H' && $final['catatan_sdm']==='Ditolak Kepegawaian' && $final['sync_status']==='DONE','AR-212 Kepegawaian dapat menolak setelah Kepala Ruangan menyetujui');
    foreach(['DISETUJUI','DITOLAK'] as $decision){cuti_reject(function()use($decision){cuti_post('verif_kepegawaian',['no_pengajuan'=>'A212FINAL','keputusan'=>$decision]);},'AR-212 keputusan penolakan tahap final terkunci');}
    foreach(['A212PEND','A212ACK','A212CON','A212OLD','A212AUDIT'] as $no){cuti_seed_application($no);}
    $mysqli->query("CREATE TRIGGER fail_cuti BEFORE UPDATE ON pengajuan_cuti FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture AR212 rejection source failure'");
    cuti_session(3);cuti_post('verif_pj',['no_pengajuan'=>'A212PEND','keputusan'=>'DITOLAK','catatan'=>'Tolak saat sumber gagal']);
    $pending=cuti_verification('A212PEND');
    cuti_check($pending['status_pj']==='DITOLAK' && $pending['status_kepegawaian']==='MENUNGGU' && $pending['sync_status']==='PENDING'
        && cuti_status('A212PEND')==='Proses Pengajuan','AR-212 kegagalan sumber mempertahankan penolakan terkunci dengan outbox PENDING');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A212PEND','keputusan'=>'DISETUJUI']);},'AR-212 pengiriman ulang tidak mengubah penolakan saat pending');
    cuti_session(4);cuti_reject(function()use($service){$service->synchronize('A212PEND');},'AR-212 Karu lain tidak dapat menyinkronkan penolakan yang bukan miliknya');
    cuti_session(2);
    foreach(['DISETUJUI','DITOLAK'] as $decision){cuti_reject(function()use($decision){cuti_post('verif_kepegawaian',['no_pengajuan'=>'A212PEND','keputusan'=>$decision]);},'AR-212 pending sinkronisasi juga memblokir kedua keputusan lanjutan');}
    $mysqli->query('DROP TRIGGER fail_cuti');
    cuti_post('sync_retry',['no_pengajuan'=>'A212PEND','keputusan'=>'DISETUJUI']);
    cuti_check(cuti_status('A212PEND')==='Ditolak' && cuti_verification('A212PEND')['sync_status']==='DONE'
        && cuti_verification('A212PEND')['catatan_pj']==='Tolak saat sumber gagal','AR-212 ulangi sinkronisasi tidak mengganti keputusan walau payload keputusan dipalsukan');
    cuti_check((int)$db->query("SELECT COUNT(*) n FROM cuti_audit_log WHERE aksi='VERIFY_PJ' AND target_ref='A212PEND'")->fetch_assoc()['n']===1,'AR-212 retry tidak menggandakan audit keputusan');
    $db->query("CREATE TRIGGER fail_sync_audit BEFORE INSERT ON cuti_audit_log FOR EACH ROW BEGIN IF NEW.aksi='SYNC_DONE' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture AR212 local acknowledgement failure'; END IF; END");
    cuti_session(3);cuti_post('verif_pj',['no_pengajuan'=>'A212ACK','keputusan'=>'DITOLAK']);
    cuti_check(cuti_status('A212ACK')==='Ditolak' && cuti_verification('A212ACK')['sync_status']==='PENDING','AR-212 gagal acknowledgment sesudah sumber Ditolak tetap dapat dipulihkan');
    $db->query('DROP TRIGGER fail_sync_audit');
    cuti_session(1);cuti_post('sync_retry',['no_pengajuan'=>'A212ACK']);
    cuti_check(cuti_verification('A212ACK')['sync_status']==='DONE' && cuti_verification('A212ACK')['nik_verifikator_sdm']===null,'AR-212 retry idempoten tidak menciptakan keputusan Kepegawaian');
    cuti_reject(function(){cuti_post('sync_retry',['no_pengajuan'=>'A212ACK']);},'AR-212 retry selesai tidak dapat dikirim ulang');
    $mysqli->query("CREATE TRIGGER fail_cuti BEFORE UPDATE ON pengajuan_cuti FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture AR212 conflict seed'");
    cuti_session(3);cuti_post('verif_pj',['no_pengajuan'=>'A212CON','keputusan'=>'DITOLAK']);
    $mysqli->query('DROP TRIGGER fail_cuti');
    $mysqli->query("UPDATE pengajuan_cuti SET status='Disetujui' WHERE no_pengajuan='A212CON'");
    cuti_session(1);cuti_post('sync_retry',['no_pengajuan'=>'A212CON']);
    cuti_check(cuti_verification('A212CON')['sync_status']==='CONFLICT' && cuti_status('A212CON')==='Disetujui','AR-212 sinkronisasi tidak menimpa status sumber yang berlawanan');
    cuti_reject(function(){cuti_post('verif_kepegawaian',['no_pengajuan'=>'A212CON','keputusan'=>'DISETUJUI']);},'AR-212 konflik sinkronisasi tidak membuka kembali verifikasi');
    $oldRow=$mysqli->query("SELECT * FROM pengajuan_cuti WHERE no_pengajuan='A212OLD'")->fetch_assoc();
    AptdCutiService::query($db,"INSERT INTO cuti_verifikasi (no_pengajuan,nik_pengaju,source_hash,status_pj,nik_verifikator_pj,catatan_pj,waktu_verif_pj)
        VALUES ('A212OLD','E1',?,'DITOLAK','P1','Penolakan versi lama','2026-12-10 08:00:00')",[AptdCutiService::fingerprint($oldRow)]);
    cuti_session(2);cuti_post('sync_retry',['no_pengajuan'=>'A212OLD']);
    cuti_check(cuti_status('A212OLD')==='Ditolak' && cuti_verification('A212OLD')['sync_status']==='DONE'
        && cuti_verification('A212OLD')['waktu_verif_pj']==='2026-12-10 08:00:00' && cuti_verification('A212OLD')['nik_verifikator_sdm']===null,'AR-212 penolakan lama dengan sync NONE dapat disinkronkan tanpa mengubah riwayat');
    $db->query("CREATE TRIGGER fail_pj_audit BEFORE INSERT ON cuti_audit_log FOR EACH ROW BEGIN IF NEW.aksi='VERIFY_PJ' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture AR212 decision audit failure'; END IF; END");
    cuti_session(3);$auditFailed=false;
    try{cuti_post('verif_pj',['no_pengajuan'=>'A212AUDIT','keputusan'=>'DITOLAK']);}catch(mysqli_sql_exception $e){$auditFailed=true;}
    cuti_check($auditFailed && cuti_status('A212AUDIT')==='Proses Pengajuan'
        && (int)$db->query("SELECT COUNT(*) n FROM cuti_verifikasi WHERE no_pengajuan='A212AUDIT'")->fetch_assoc()['n']===0,'AR-212 gagal audit keputusan melakukan rollback sebelum menyentuh SIMRS');
    $db->query('DROP TRIGGER fail_pj_audit');
    cuti_post('verif_pj',['no_pengajuan'=>'A212AUDIT','keputusan'=>'DITOLAK']);
    cuti_check(cuti_status('A212AUDIT')==='Ditolak','AR-212 penolakan dapat dikirim lagi setelah transaksi audit yang gagal di-rollback');
    cuti_session(1);
    // AR-213 migration preserves populated historical tables and supports both roles.
    require_once __DIR__.'/../maintenance/cuti_dual_role_migration.php';
    cuti_check(!AptdCutiDualRoleMigration::inspect($db)['ready'],'AR-213 preflight detects legacy single-role indexes');
    cuti_reject(function(){cuti_post('set_pj_save',['id_user_aptd'=>'2','nik_pegawai'=>'H','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Karu HR','is_aktif'=>'1']);},'AR-213 second role on unmigrated database returns an actionable validation error');
    $snapshots=[];
    foreach(['cuti_master_pj','cuti_mapping_pegawai','cuti_verifikasi','cuti_audit_log'] as $table){$snapshots[$table]=$db->query('SELECT * FROM '.$table)->fetch_all(MYSQLI_ASSOC);}
    cuti_check(AptdCutiDualRoleMigration::apply($db)['ready'],'AR-213 migration replaces the two unique indexes');
    foreach($snapshots as $table=>$rows){cuti_check($db->query('SELECT * FROM '.$table)->fetch_all(MYSQLI_ASSOC)===$rows,'AR-213 migration preserves all columns and IDs in '.$table);}
    cuti_check(AptdCutiDualRoleMigration::apply($db)['ready'],'AR-213 migration can be repeated without changing data');
    // A separate fixture table tests the preflight refusal without altering the real target.
    $mysqli->query('CREATE TABLE cuti_master_pj LIKE `'.$localName.'`.cuti_master_pj');
    $mysqli->query("INSERT INTO cuti_master_pj (id_user_aptd,nik_pegawai,peran_cuti,jabatan_label) VALUES (99,'BAD1','KEPEGAWAIAN','Satu'),(99,'BAD2','PENANGGUNG_JAWAB','Dua')");
    $badMigration=false;try{AptdCutiDualRoleMigration::apply($mysqli);}catch(RuntimeException $e){$badMigration=true;}
    cuti_check($badMigration && (int)$mysqli->query('SELECT COUNT(*) n FROM cuti_master_pj')->fetch_assoc()['n']===2,'AR-213 migration refuses inconsistent account/NIK data without deleting it');
    $mysqli->query('DROP TABLE cuti_master_pj');
    cuti_post('set_pj_save',['id_user_aptd'=>'2','nik_pegawai'=>'H','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Karu HR','is_aktif'=>'1']);
    $hrPj=$db->query("SELECT * FROM cuti_master_pj WHERE id_user_aptd=2 AND peran_cuti='PENANGGUNG_JAWAB'")->fetch_assoc();
    cuti_session(2);$dual=$service->actor();
    cuti_check($dual['role']==='KEPEGAWAIAN' && AptdCutiService::manager($dual) && AptdCutiService::pjVerifier($dual)
        && count($dual['roles'])===2 && $dual['nik']==='H','AR-213 both active capabilities combine without losing HR identity');
    cuti_reject(function(){cuti_post('set_pj_save',['id_user_aptd'=>'2','nik_pegawai'=>'H','peran_cuti'=>'KEPEGAWAIAN','jabatan_label'=>'Label berbeda','is_aktif'=>'1']);},'AR-213 different job label does not allow duplicate same role');
    cuti_reject(function()use($hrPj){cuti_post('set_pj_save',['id_pj'=>(string)$hrPj['id_pj'],'id_user_aptd'=>'2','nik_pegawai'=>'H','peran_cuti'=>'KEPEGAWAIAN','jabatan_label'=>'Bentrok peran','is_aktif'=>'1']);},'AR-213 edit cannot collide with existing role');
    $duplicateFailed=false;try{$db->query("INSERT INTO cuti_master_pj (id_user_aptd,nik_pegawai,peran_cuti,jabatan_label) VALUES (2,'H','KEPEGAWAIAN','Duplikat SQL')");}catch(mysqli_sql_exception $e){$duplicateFailed=$e->getCode()===1062;}
    cuti_check($duplicateFailed,'AR-213 database unique constraints also reject duplicate role inserts');
    cuti_reject(function(){cuti_post('set_pj_save',['id_user_aptd'=>'2','nik_pegawai'=>'E1','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Identitas palsu','is_aktif'=>'1']);},'AR-213 one account cannot assume a second employee identity');
    cuti_reject(function(){cuti_post('set_pj_save',['id_user_aptd'=>'5','nik_pegawai'=>'H','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Akun lain','is_aktif'=>'1']);},'AR-213 one employee cannot be shared by different accounts');
    cuti_post('mapping_bulk_save',['nik_pj'=>'H','selected_niks'=>['E1']]);
    foreach(['A213OK','A213REJ'] as $no){cuti_seed_application($no);}
    cuti_seed_application('A213OUT','E2');
    cuti_check($service->applications($dual,['search'=>'A213OK'])['rows'][0]['can_verify_pj'],'AR-213 HR with a PJ role can verify its mapped employee');
    cuti_check(!$service->applications($dual,['search'=>'A213OUT'])['rows'][0]['can_verify_pj'],'AR-213 global HR monitoring does not grant PJ verification outside own mapping');
    cuti_reject(function(){cuti_post('verif_pj',['no_pengajuan'=>'A213OUT','keputusan'=>'DISETUJUI','nik_pj'=>'P2']);},'AR-213 forged supervisor cannot bypass mapping for dual-role HR');
    cuti_post('verif_pj',['no_pengajuan'=>'A213OK','keputusan'=>'DISETUJUI','catatan'=>'HR sebagai Kepala Ruangan']);
    cuti_check(cuti_status('A213OK')==='Proses Pengajuan' && cuti_verification('A213OK')['nik_verifikator_pj']==='H','AR-213 first-stage approval remains separate from final approval');
    cuti_post('verif_kepegawaian',['no_pengajuan'=>'A213OK','keputusan'=>'DISETUJUI','catatan'=>'HR tahap final']);
    cuti_check(cuti_status('A213OK')==='Disetujui' && cuti_verification('A213OK')['nik_verifikator_sdm']==='H','AR-213 same dual-role account can perform the separate final step');
    $dualAudit=$db->query("SELECT * FROM cuti_audit_log WHERE target_ref='A213OK' AND aksi='VERIFY_PJ'")->fetch_assoc();
    $dualDetail=json_decode($dualAudit['detail_json'],true);
    cuti_check($dualAudit['peran_aktor']==='KEPEGAWAIAN' && $dualDetail['detail']['stage']==='KEPALA_RUANGAN'
        && count($dualDetail['roles'])===2 && $dualDetail['id_user']===2,'AR-213 audit separates account identity active roles and acted stage');
    cuti_post('verif_pj',['no_pengajuan'=>'A213REJ','keputusan'=>'DITOLAK']);
    cuti_check(cuti_status('A213REJ')==='Ditolak' && cuti_verification('A213REJ')['nik_verifikator_sdm']===null,'AR-213 dual-role rejection follows AR-212 without inventing HR finalization');
    foreach(['DISETUJUI','DITOLAK'] as $decision){cuti_reject(function()use($decision){cuti_post('verif_kepegawaian',['no_pengajuan'=>'A213REJ','keputusan'=>$decision]);},'AR-213 dual-role account cannot continue after first-stage rejection');}
    cuti_post('set_pj_save',['id_pj'=>(string)$hrPj['id_pj'],'id_user_aptd'=>'2','nik_pegawai'=>'H','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Karu HR Nonaktif','is_aktif'=>'0']);
    cuti_check(AptdCutiService::manager($service->actor()) && !AptdCutiService::pjVerifier($service->actor()),'AR-213 disabling own PJ role preserves active HR access');
    cuti_reject(function(){cuti_post('set_pj_delete',['id_pj'=>'2']);},'AR-213 own HR role remains protected');
    cuti_reject(function()use($hrPj){cuti_post('set_pj_delete',['id_pj'=>(string)$hrPj['id_pj']]);},'AR-213 mapped PJ role cannot be deleted even when HR role remains');
    cuti_post('mapping_delete',['nik_pj'=>'H','selected_niks'=>['E1']]);
    cuti_post('set_pj_delete',['id_pj'=>(string)$hrPj['id_pj']]);
    cuti_check($service->actor()['role']==='KEPEGAWAIAN' && !AptdCutiService::pjVerifier($service->actor()),'AR-213 deleting own PJ role preserves HR account and historical verification');
    cuti_check(cuti_verification('A213OK')['nik_verifikator_pj']==='H','AR-213 deleting role does not remove verification history');
    foreach(['MASTER_CREATE','MASTER_UPDATE','MASTER_DELETE'] as $action){
        $audit=AptdCutiService::query($db,'SELECT * FROM cuti_audit_log WHERE aksi=? AND target_ref=?',[$action,(string)$hrPj['id_pj']]);
        cuti_check(count($audit)>0,'AR-213 dual-role CRUD has a distinct audit reference for '.$action);
    }
    cuti_session(1);cuti_post('set_pj_save',['id_user_aptd'=>'3','nik_pegawai'=>'P1','peran_cuti'=>'KEPEGAWAIAN','jabatan_label'=>'PJ menjadi HR juga','is_aktif'=>'1']);
    $pjHr=$db->query("SELECT * FROM cuti_master_pj WHERE id_user_aptd=3 AND peran_cuti='KEPEGAWAIAN'")->fetch_assoc();
    cuti_session(3);cuti_check(AptdCutiService::manager($service->actor()) && AptdCutiService::pjVerifier($service->actor()),'AR-213 adding HR after PJ also combines both capabilities');
    cuti_session(1);cuti_post('set_pj_save',['id_pj'=>(string)$pjHr['id_pj'],'id_user_aptd'=>'3','nik_pegawai'=>'P1','peran_cuti'=>'KEPEGAWAIAN','jabatan_label'=>'HR nonaktif','is_aktif'=>'0']);
    cuti_session(3);cuti_check($service->actor()['role']==='PENANGGUNG_JAWAB' && AptdCutiService::pjVerifier($service->actor()),'AR-213 inactive HR does not hide active PJ role regardless of row order');
    cuti_check($service->recap(['tahun'=>'2026'])['scope_type']==='MAPPING','AR-214 inactive HR with active PJ can only read mapped recap');
    cuti_session(1);cuti_post('set_pj_delete',['id_pj'=>(string)$pjHr['id_pj']]);
    cuti_check((int)$db->query("SELECT COUNT(*) n FROM cuti_mapping_pegawai WHERE nik_pj='P1'")->fetch_assoc()['n']>0,'AR-213 deleting HR role is allowed while separate PJ role has mappings');
    // AR-208/AR-210: annual recap follows submission date, active employees, and source ENUM.
    $mysqli->query("ALTER TABLE pengajuan_cuti MODIFY urgensi ENUM('Tahunan','Besar','Sakit','Bersalin','Alasan Penting','Keterangan Lainnya','Dinas, Khusus')");
    $mysqli->query("UPDATE pegawai SET departemen='MISS' WHERE nik='F26'");
    $mysqli->query("UPDATE pegawai SET departemen='HTML' WHERE nik='XSS'");
    AptdCutiService::query($mysqli,"INSERT INTO pegawai (nik,nama,departemen,stts_aktif) VALUES ('000208','Pegawai Nol Depan','ADM','AKTIF')");
    for($i=0;$i<45;$i++){
        AptdCutiService::query($mysqli,'INSERT INTO pegawai (nik,nama,departemen,stts_aktif) VALUES (?,?,?,?)',
            ['R'.sprintf('%03d',$i),'Rekap Fixture '.sprintf('%03d',$i),'UNIT',$i%2 ? 'KELUAR' : 'AKTIF']);
    }
    $mysqli->query("INSERT INTO pegawai (nik,nama,departemen,stts_aktif) VALUES
        ('A210CUTI','AR210 Pegawai Cuti','UNIT','CUTI'),
        ('A210EMPTY','AR210 Status Kosong','UNIT',''),
        ('A210NULL','AR210 Status Null','UNIT',NULL)");
    $urgencies=['Tahunan','Besar','Sakit','Bersalin','Alasan Penting','Keterangan Lainnya','Dinas, Khusus'];
    foreach($urgencies as $i=>$urgency){
        $no='A208U'.$i; cuti_seed_application($no,'F20');
        AptdCutiService::query($mysqli,'UPDATE pengajuan_cuti SET urgensi=?,jumlah=?,status=? WHERE no_pengajuan=?',[$urgency,$i+2,'Disetujui',$no]);
    }
    foreach([['A208OLD','F20',11,'Disetujui','2025-02-02','2026-01-02'],
        ['A208CROSS','F21',12,'Disetujui','2025-12-31','2026-01-02'],
        ['A208REJ','F20',80,'Ditolak','2026-03-01','2026-03-01'],
        ['A208PEND','F20',90,'Proses Pengajuan','2024-03-01','2026-03-01'],
        ['A208OFF','OFF',3,'Disetujui','2026-03-01','2026-03-01'],
        ['A210OFFOLD','OFF',17,'Disetujui','2025-03-01','2025-03-01'],
        ['A210CUTI','A210CUTI',19,'Disetujui','2026-03-01','2026-03-01'],
        ['A210EMPTY','A210EMPTY',23,'Disetujui','2026-03-01','2026-03-01'],
        ['A210NULL','A210NULL',29,'Disetujui','2026-03-01','2026-03-01']] as [$no,$nik,$days,$status,$submitted,$start]){
        cuti_seed_application($no,$nik,$start,$start);
        AptdCutiService::query($mysqli,'UPDATE pengajuan_cuti SET tanggal=?,jumlah=?,status=? WHERE no_pengajuan=?',[$submitted,$days,$status,$no]);
    }
    $recap=$service->recap(['tahun'=>'2026'],true); $recapRows=array_column($recap['rows'],null,'nik');
    cuti_check($recap['urgencies']===$urgencies,'AR-208 kolom mengikuti seluruh ENUM termasuk label dengan koma');
    cuti_check($recapRows['F20']['days']===array_combine($urgencies,[2,3,4,5,6,7,8]) && $recapRows['F20']['total']===35,'AR-208 menjumlahkan semua urgensi Disetujui sesuai tahun pengajuan');
    cuti_check($recapRows['F21']['total']===0,'AR-208 tanggal mulai tahun ini tidak memasukkan pengajuan tahun lalu');
    $previous=$service->recap(['tahun'=>'2025'],true); $previousRows=array_column($previous['rows'],null,'nik');
    cuti_check($previousRows['F20']['days']['Tahunan']===11 && $previousRows['F21']['days']['Tahunan']===12,'AR-208 rekap tahun sebelumnya sesuai tanggal pengajuan');
    cuti_check(in_array(2024,$recap['years'],true) && in_array(2025,$recap['years'],true) && $recap['years'][0]===(int)date('Y'),'AR-208 pilihan tahun berasal dari data ditambah tahun berjalan');
    cuti_check($recapRows['F22']['total']===0 && !isset($recapRows['OFF']),'AR-210 pegawai aktif bernilai nol tetap tampil dan pegawai keluar dikecualikan');
    cuti_check($recapRows['F20']['department_name']==='Zeta Pelayanan' && $recapRows['F26']['department_name']==='Departemen tidak ditemukan (MISS)','AR-208 nama departemen dari master dan fallback jelas untuk relasi hilang');
    cuti_check($recap['rows'][0]['department_name']==='<b>Departemen Uji</b>' && $recapRows['000208']['nik']==='000208','AR-208 urut departemen serta NIK nol depan dipertahankan');
    $pageTwo=$service->recap(['tahun'=>'2026','p'=>'2']);
    cuti_check(count($pageTwo['rows'])===25 && $pageTwo['offset']===25 && $pageTwo['totals']===$recap['totals'],'AR-208 paginasi tidak mengubah total seluruh pegawai');
    cuti_check(count($recap['rows'])===$recap['count'] && $recap['count']>50 && $recap['grand_total']===array_sum(array_column($recap['rows'],'total')),'AR-208 ekspor memuat semua pegawai dan total cocok');
    $zero=$service->recap(['tahun'=>'2024'],true);
    cuti_check($zero['grand_total']===0 && $zero['count']===$recap['count'],'AR-208 tahun tanpa cuti disetujui tetap memuat semua pegawai dengan nol');
    $activeNiks=array_column($mysqli->query("SELECT nik FROM pegawai WHERE stts_aktif='AKTIF'")->fetch_all(MYSQLI_ASSOC),'nik');
    sort($activeNiks,SORT_STRING);
    foreach([$recap,$previous,$zero] as $activeReport){
        $actualNiks=array_column($activeReport['rows'],'nik'); sort($actualNiks,SORT_STRING);
        cuti_check($actualNiks===$activeNiks && $activeReport['count']===count($activeNiks),'AR-210 setiap tahun hanya memuat seluruh pegawai AKTIF beserta jumlah yang benar');
        $expectedUsage=AptdCutiService::query($mysqli,"SELECT c.urgensi,SUM(c.jumlah) days FROM pengajuan_cuti c
            JOIN pegawai p ON p.nik=c.nik WHERE p.stts_aktif='AKTIF' AND c.status='Disetujui'
            AND YEAR(c.tanggal)=? GROUP BY c.urgensi",[$activeReport['year']]);
        $expectedTotals=array_fill_keys($urgencies,0);
        foreach($expectedUsage as $item){$expectedTotals[$item['urgensi']]=(int)$item['days'];}
        cuti_check($activeReport['totals']===$expectedTotals && $activeReport['grand_total']===array_sum($expectedTotals),'AR-210 total semua urgensi mengecualikan cuti pegawai nonaktif di setiap tahun');
        $screenRows=[];
        for($p=1;$p<=(int)ceil($activeReport['count']/25);$p++){
            $screen=$service->recap(['tahun'=>(string)$activeReport['year'],'p'=>(string)$p]);
            $screenRows=array_merge($screenRows,$screen['rows']);
        }
        cuti_check($screenRows===$activeReport['rows'],'AR-210 seluruh halaman layar sama dengan data ekspor termasuk urutan departemen');
    }
    $mysqli->query("UPDATE pegawai SET stts_aktif='KELUAR' WHERE nik='F20'");
    $changed=$service->recap(['tahun'=>'2026'],true);
    cuti_check(!in_array('F20',array_column($changed['rows'],'nik'),true) && $changed['count']===$recap['count']-1 && $changed['grand_total']===$recap['grand_total']-35,'AR-210 perubahan status langsung menghapus baris dan kontribusi total tanpa cache');
    $mysqli->query("UPDATE pegawai SET stts_aktif='AKTIF' WHERE nik='F20'");
    foreach(['invalid','2026 OR 1=1','2026.0','0999',(string)((int)date('Y')+1),['2026']] as $badYear){
        cuti_reject(function()use($service,$badYear){$service->recap(['tahun'=>$badYear]);},'AR-208 tahun tidak valid ditolak');
    }
    cuti_session(2); cuti_check($service->recap(['tahun'=>'2026'],true)['totals']===$recap['totals'],'AR-208 Kepegawaian mendapat data yang sama dengan Admin');
    cuti_session(3); $pjRecap=$service->recap(['tahun'=>'2026'],true);
    cuti_check($pjRecap['scope_type']==='MAPPING' && $pjRecap['count']<$recap['count'] && !in_array('F20',array_column($pjRecap['rows'],'nik'),true),'AR-214 Kepala Ruangan membaca rekap hanya sesuai mapping');
    $mysqli->query("UPDATE tb_users SET akses_menu='[\"*\"]' WHERE id_users=3");
    cuti_check($service->recap(['tahun'=>'2026'],true)['rows']===$pjRecap['rows'],'AR-214 wildcard menu tidak memperluas cakupan rekap Kepala Ruangan');
    $mysqli->query("UPDATE tb_users SET akses_menu='[\"cuti_dashboard\"]' WHERE id_users=3");
    cuti_session(1);
    require_once __DIR__.'/../main_app/page/t_cuti/recap_pdf.php';
    $pdf=aptd_cuti_recap_pdf($recap);
    cuti_check(strpos($pdf,'%PDF-')===0 && substr(rtrim($pdf),-5)==='%%EOF','AR-208 PDF valid');
    preg_match_all('~/Type\s*/Page\b~',$pdf,$pdfPages);
    cuti_check(count($pdfPages[0])>1,'AR-208 seluruh pegawai menghasilkan PDF beberapa halaman');
    if(!is_dir(dirname($fixtureFile))){mkdir(dirname($fixtureFile),0777,true);}
    file_put_contents(dirname($fixtureFile).'/ar208-recap.pdf',$pdf);
    file_put_contents(dirname($fixtureFile).'/ar208-expected.json',json_encode($recap,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    file_put_contents(dirname($fixtureFile).'/ar208-zero.pdf',aptd_cuti_recap_pdf($zero));
    file_put_contents(dirname($fixtureFile).'/ar210-previous.pdf',aptd_cuti_recap_pdf($previous));
    file_put_contents(dirname($fixtureFile).'/ar210-reports.json',json_encode([$recap,$previous,$zero],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    // AR-211: departments are the employee departments, not the inpatient ward master.
    $options=array_column($recap['departments'],'name','code');
    cuti_check($options['UNIT']==='Zeta Pelayanan' && $options['MISS']==='Departemen tidak ditemukan (MISS)' && $options['HTML']==='<b>Departemen Uji</b>','AR-211 dropdown memakai nama departemen pegawai aktif beserta fallback');
    $filteredReports=[];
    foreach(['2026','2025','2024'] as $year){
        $all=$service->recap(['tahun'=>$year],true);
        foreach([['UNIT'],['ADM','SDM'],['MISS','HTML'],[],array_column($all['departments'],'code')] as $selection){
            $input=['tahun'=>$year,'bangsal_filter'=>'1','bangsal'=>$selection];
            $filtered=$service->recap($input,true);
            $expectedRows=array_values(array_filter($all['rows'],function($row)use($selection){return in_array($row['departemen'],$selection,true);}));
            $expectedTotals=array_fill_keys($urgencies,0);
            foreach($expectedRows as $row){foreach($urgencies as $urgency){$expectedTotals[$urgency]+=$row['days'][$urgency];}}
            cuti_check($filtered['rows']===$expectedRows && $filtered['count']===count($expectedRows)
                && $filtered['totals']===$expectedTotals && $filtered['grand_total']===array_sum($expectedTotals),'AR-211 filter satu/banyak/semua/kosong konsisten untuk tahun '.$year);
            $screenRows=[];
            for($p=1;$p<=max(1,(int)ceil($filtered['count']/25));$p++){
                $screen=$service->recap(array_merge($input,['p'=>(string)$p]));
                $screenRows=array_merge($screenRows,$screen['rows']);
                cuti_check($screen['totals']===$filtered['totals'] && $screen['filters']===$filtered['filters'],'AR-211 total dan parameter bangsal bertahan pada setiap halaman');
            }
            cuti_check($screenRows===$filtered['rows'],'AR-211 data semua halaman sama dengan data PDF terfilter');
            $filteredReports[]=$filtered;
        }
    }
    $duplicates=$service->recap(['tahun'=>'2026','bangsal'=>['UNIT','ADM','UNIT']],true);
    cuti_check($duplicates['selected_departments']===['ADM','UNIT'],'AR-211 pilihan dideduplikasi dan diurutkan sesuai nama departemen');
    cuti_check($service->recap(['tahun'=>'2026','bangsal_filter'=>'1'],true)['count']===0,'AR-211 tidak memilih bangsal menghasilkan rekap kosong');
    foreach([['bangsal'=>'UNIT'],['bangsal'=>[['UNIT']]],['bangsal'=>null],['bangsal'=>['BOGUS']],['bangsal'=>["UNIT' OR 1=1 --"]],['bangsal'=>[1]],['bangsal_filter'=>['1']],['bangsal_filter'=>'0'],['bangsal_filter'=>null]] as $badFilter){
        cuti_reject(function()use($service,$badFilter){$service->recap(array_merge(['tahun'=>'2026'],$badFilter),true);},'AR-211 filter bangsal palsu/tidak valid ditolak server');
    }
    cuti_session(2);
    cuti_check($service->recap(['tahun'=>'2026','bangsal'=>['UNIT','ADM']],true)['rows']===$duplicates['rows'],'AR-211 Admin dan Kepegawaian memperoleh hasil bangsal yang sama');
    cuti_session(3);
    cuti_check($service->recap(['tahun'=>'2026','bangsal'=>['UNIT']],true)['rows']===$pjRecap['rows'],'AR-214 parameter bangsal diabaikan untuk Kepala Ruangan');
    cuti_session(1);
    file_put_contents(dirname($fixtureFile).'/ar211-reports.json',json_encode($filteredReports,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    foreach($filteredReports as $i=>$filtered){file_put_contents(dirname($fixtureFile).'/ar211-'.$i.'.pdf',aptd_cuti_recap_pdf($filtered));}
    // AR-214: every output, count and total follows the authenticated PJ mapping.
    $mappedForP1=array_merge(array_map(function($i){return 'F'.$i;},range(0,26)),['R000','R002','000208','H','OFF','A210CUTI','A210EMPTY','A210NULL']);
    foreach($mappedForP1 as $nik){AptdCutiService::query($db,"INSERT INTO cuti_mapping_pegawai (nik_pj,nik_pegawai,created_by_nik) VALUES ('P1',?,'A') ON DUPLICATE KEY UPDATE nik_pj=VALUES(nik_pj)",[$nik]);}
    cuti_seed_application('A214PRIVATE','E2');
    $mysqli->query("UPDATE pengajuan_cuti SET tanggal='2019-02-01',status='Disetujui',jumlah=42 WHERE no_pengajuan='A214PRIVATE'");
    $scopedReports=[];
    foreach([3=>'P1',4=>'P2'] as $id=>$nikPj){
        $expectedNiks=array_column(AptdCutiService::query($mysqli,'SELECT p.nik FROM pegawai p JOIN `'.$localName.'`.cuti_mapping_pegawai m ON m.nik_pegawai=p.nik WHERE m.nik_pj=? AND p.stts_aktif=\'AKTIF\' ORDER BY p.nik',[$nikPj]),'nik');
        sort($expectedNiks,SORT_STRING);
        foreach(['2026','2025','2024','2019'] as $year){
            cuti_session(1);$global=$service->recap(['tahun'=>$year],true);
            $expectedRows=array_values(array_filter($global['rows'],function($row)use($expectedNiks){return in_array($row['nik'],$expectedNiks,true);}));
            $expectedTotals=array_fill_keys($urgencies,0);foreach($expectedRows as $row){foreach($urgencies as $urgency){$expectedTotals[$urgency]+=$row['days'][$urgency];}}
            cuti_session($id);$scoped=$service->recap(['tahun'=>$year],true);
            cuti_check($scoped['rows']===$expectedRows && $scoped['count']===count($expectedNiks),'AR-214 only active own-mapped employees appear for '.$nikPj.' year '.$year);
            cuti_check($scoped['totals']===$expectedTotals && $scoped['grand_total']===array_sum($expectedTotals),'AR-214 totals exclude all other employees for '.$nikPj.' year '.$year);
            cuti_check(!$scoped['can_filter_departments'] && $scoped['departments']===[] && $scoped['selected_departments']===[]
                && $scoped['scope_type']==='MAPPING' && $scoped['scope_nik']===$nikPj && strpos($scoped['scope_label'],$nikPj)!==false,'AR-214 report exposes own context and no global department options');
            $screenRows=[];for($p=1;$p<=max(1,(int)ceil($scoped['count']/25));$p++){
                $screen=$service->recap(['tahun'=>$year,'p'=>(string)$p,'nik_pj'=>'PALSUI','bangsal'=>['BOGUS']]);$screenRows=array_merge($screenRows,$screen['rows']);
                cuti_check($screen['filters']===['tahun'=>(int)$year] && $screen['totals']===$scoped['totals'],'AR-214 pagination drops client ward/supervisor values and keeps scoped totals');
            }
            cuti_check($screenRows===$scoped['rows'],'AR-214 complete screen pages equal PDF input');
            $scopedReports[]=['user'=>$id,'report'=>$scoped];
        }
        cuti_check(in_array(2019,$service->recap(['tahun'=>'2026'])['years'],true)===($id===4),'AR-214 year choices do not reveal records from another supervisor');
    }
    cuti_session(3);$baseline=$service->recap(['tahun'=>'2026'],true);
    foreach([['bangsal'=>['ADM']],['bangsal_filter'=>'1'],['bangsal_filter'=>['bad'],'bangsal'=>[['SQL']]],['bangsal'=>null,'nik_pj'=>'P2'],['bangsal'=>"' OR 1=1 --",'role'=>'ADMIN','scope_type'=>'GLOBAL','id_user_aptd'=>'4']] as $attack){
        cuti_check($service->recap(array_merge(['tahun'=>'2026'],$attack),true)===$baseline,'AR-214 forged ward, role or supervisor parameters are fully ignored for PJ');
    }
    $db->query("DELETE FROM cuti_mapping_pegawai WHERE nik_pj='P1' AND nik_pegawai='F20'");
    $revoked=$service->recap(['tahun'=>'2026'],true);
    cuti_check($revoked['count']===$baseline['count']-1 && $revoked['grand_total']===$baseline['grand_total']-35,'AR-214 mapping revocation is immediately reflected in count and totals');
    $db->query("INSERT INTO cuti_mapping_pegawai (nik_pj,nik_pegawai,created_by_nik) VALUES ('P1','F20','A')");
    $mysqli->query("INSERT INTO tb_users VALUES (9,'Karu Tanpa Mapping','F23','users','[\"cuti_dashboard\"]',1)");
    cuti_session(1);cuti_post('set_pj_save',['id_user_aptd'=>'9','nik_pegawai'=>'F23','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Unit Kosong','is_aktif'=>'1']);
    cuti_session(9);$empty=$service->recap(['tahun'=>'2026','bangsal_filter'=>'1','bangsal'=>['UNIT']],true);
    cuti_check($empty['rows']===[] && $empty['count']===0 && $empty['grand_total']===0,'AR-214 supervisor without mappings gets an empty report and zero totals');
    $scopedReports[]=['user'=>9,'report'=>$empty];
    $mysqli->query('UPDATE tb_users SET is_aktif=0 WHERE id_users=9');
    cuti_reject(function()use($service){$service->recap(['tahun'=>'2026'],true);},'AR-214 inactive account cannot export mapped recap');
    $mysqli->query('UPDATE tb_users SET is_aktif=1 WHERE id_users=9');
    $db->query('UPDATE cuti_master_pj SET is_aktif=0 WHERE id_user_aptd=9');
    cuti_reject(function()use($service){$service->recap(['tahun'=>'2026'],true);},'AR-214 inactive PJ role cannot open mapped recap');
    $db->query('UPDATE cuti_master_pj SET is_aktif=1 WHERE id_user_aptd=9');
    $mysqli->query("UPDATE tb_users SET akses_menu='[]' WHERE id_users=9");
    cuti_reject(function()use($service){$service->recap(['tahun'=>'2026'],true);},'AR-214 missing menu permission cannot be bypassed with recap URL');
    $mysqli->query("UPDATE tb_users SET akses_menu='[\"cuti_dashboard\"]' WHERE id_users=9");
    cuti_session(1);cuti_post('set_pj_save',['id_user_aptd'=>'2','nik_pegawai'=>'H','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'Karu HR AR214','is_aktif'=>'1']);
    cuti_post('mapping_bulk_save',['nik_pj'=>'H','selected_niks'=>['E2']]);
    cuti_session(2);$dualReport=$service->recap(['tahun'=>'2026'],true);
    cuti_check($dualReport['scope_type']==='GLOBAL' && $dualReport['can_filter_departments'] && $dualReport['rows']===$recap['rows'],'AR-214 active dual-role HR retains global scope and ward filtering');
    cuti_session(1);$db->query('UPDATE cuti_master_pj SET is_aktif=0 WHERE id_user_aptd=2 AND peran_cuti=\'KEPEGAWAIAN\'');
    cuti_session(2);$pjOnly=$service->recap(['tahun'=>'2026','bangsal'=>['BOGUS']],true);
    cuti_check($pjOnly['scope_type']==='MAPPING' && array_column($pjOnly['rows'],'nik')===['E2'],'AR-214 revoked HR capability immediately switches dual account to own mapping');
    $db->query('UPDATE cuti_master_pj SET is_aktif=1 WHERE id_user_aptd=2 AND peran_cuti=\'KEPEGAWAIAN\'');
    cuti_session(1);
    foreach(['KEPEGAWAIAN','PENANGGUNG_JAWAB'] as $role){cuti_post('set_pj_save',['id_user_aptd'=>'1','nik_pegawai'=>'A','peran_cuti'=>$role,'jabatan_label'=>'Admin AR214','is_aktif'=>'1']);}
    cuti_check($service->recap(['tahun'=>'2026'],true)['scope_type']==='GLOBAL','AR-214 Admin with optional PJ role retains global recap');
    foreach([1,2] as $id){foreach(['2026','2025','2024'] as $year){cuti_session($id);$scopedReports[]=['user'=>$id,'report'=>$service->recap(['tahun'=>$year],true)];}}
    foreach($scopedReports as $i=>$case){file_put_contents(dirname($fixtureFile).'/ar214-'.$i.'.pdf',aptd_cuti_recap_pdf($case['report']));}
    file_put_contents(dirname($fixtureFile).'/ar214-reports.json',json_encode($scopedReports,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    cuti_session(1);
    // AR-215: literal, case-insensitive name search combines with existing scope.
    $literalNames=['S215PC'=>'Tim 100% Aktif','S215US'=>'Tim_Unit','S215EX'=>'Tim!Unit','S215QUOTE'=>"D'Angelo O'Brien",'S215UNI'=>'Érika Nur'];
    foreach($literalNames as $nik=>$name){
        AptdCutiService::query($mysqli,"INSERT INTO pegawai (nik,nama,departemen,stts_aktif) VALUES (?,?,'UNIT','AKTIF')",[$nik,$name]);
        AptdCutiService::query($db,"INSERT INTO cuti_mapping_pegawai (nik_pj,nik_pegawai,created_by_nik) VALUES ('P1',?,'A')",[$nik]);
        cuti_seed_application($nik,$nik);AptdCutiService::query($mysqli,"UPDATE pengajuan_cuti SET status='Disetujui' WHERE no_pengajuan=?",[$nik]);
    }
    $mysqli->query("UPDATE pegawai SET nama='Tim 100% Keluar' WHERE nik='OFF'");
    $nameReports=[];
    foreach([1,2,3,4] as $id){
        cuti_session($id);$unfiltered=$service->recap(['tahun'=>'2026'],true);
        foreach(['Fixture','  fIXtURE 20  ','tidak-ada-nama-215','%','_','!',"O'BRIEN",'éRIKA','onerror=alert(1)','Pegawai Dua'] as $name){
            $input=['tahun'=>'2026','nama'=>$name];$found=$service->recap($input,true);
            $expectedRows=array_values(array_filter($unfiltered['rows'],function($row)use($name){return mb_stripos($row['nama'],trim($name),0,'UTF-8')!==false;}));
            $expectedTotals=array_fill_keys($urgencies,0);foreach($expectedRows as $row){foreach($urgencies as $urgency){$expectedTotals[$urgency]+=$row['days'][$urgency];}}
            cuti_check($found['rows']===$expectedRows && $found['count']===count($expectedRows),'AR-215 name fragments match literal text and remain in role scope');
            cuti_check($found['totals']===$expectedTotals && $found['grand_total']===array_sum($expectedTotals),'AR-215 counts and urgency totals follow the name filter');
            cuti_check($found['name_search']===trim($name) && $found['filters']['nama']===trim($name),'AR-215 canonical search is retained for links and PDF');
            if($name==='Fixture'){
                $pages=[];for($p=1;$p<=max(1,(int)ceil($found['count']/25));$p++){
                    $part=$service->recap(array_merge($input,['p'=>(string)$p]));$pages=array_merge($pages,$part['rows']);
                    cuti_check($part['filters']['nama']==='Fixture' && $part['totals']===$found['totals'],'AR-215 search and all-result totals survive pagination');
                }
                cuti_check($pages===$found['rows'],'AR-215 PDF input matches all filtered screen pages');
            }
            if(($id===1 && in_array($name,['  fIXtURE 20  ','%',"O'BRIEN",'éRIKA'],true))
                || ($id===2 && $name==='Fixture') || ($id===3 && in_array($name,['Fixture','Pegawai Dua','onerror=alert(1)'],true))
                || ($id===4 && in_array($name,['Pegawai Dua','tidak-ada-nama-215'],true))){$nameReports[]=['user'=>$id,'input'=>$input,'report'=>$found];}
        }
        cuti_check($service->recap(['tahun'=>'2026','nama'=>'   '],true)===$unfiltered,'AR-215 empty or whitespace search restores original scoped report');
        foreach([['bad'],str_repeat('x',101),"\xC3\x28",123] as $bad){
            cuti_reject(function()use($service,$bad){$service->recap(['tahun'=>'2026','nama'=>$bad]);},'AR-215 malformed, too long or invalid UTF-8 search is rejected');
        }
    }
    foreach([1,2] as $id){foreach(['2026','2025'] as $year){foreach([['UNIT'],['ADM']] as $wards){
        cuti_session($id);$base=$service->recap(['tahun'=>$year,'bangsal'=>$wards],true);
        $input=['tahun'=>$year,'bangsal_filter'=>'1','bangsal'=>$wards,'nama'=>'Fixture 20'];$found=$service->recap($input,true);
        $expectedRows=array_values(array_filter($base['rows'],function($row){return strpos($row['nama'],'Fixture 20')!==false;}));
        cuti_check($found['rows']===$expectedRows && $found['grand_total']===array_sum(array_column($expectedRows,'total')),'AR-215 name, selected wards and submission year combine correctly');
        if($year==='2025' && $id===2){$nameReports[]=['user'=>$id,'input'=>$input,'report'=>$found];}
    }}}
    cuti_session(3);$forged=$service->recap(['tahun'=>'2026','nama'=>'Pegawai Dua','nik_pj'=>'P2','bangsal_filter'=>['invalid'],'bangsal'=>['UNIT']],true);
    cuti_check($forged['count']===0 && $forged['scope_nik']==='P1','AR-215 name search cannot reveal an employee outside own mapping');
    $input=['tahun'=>'2026','nama'=>'"><img src=x onerror=alert(215)>'];$nameReports[]=['user'=>3,'input'=>$input,'report'=>$service->recap($input,true)];
    cuti_session(1);$allNames=$service->recap(['tahun'=>'2026'],true);
    foreach($nameReports as $i=>$case){file_put_contents(dirname($fixtureFile).'/ar215-'.$i.'.pdf',aptd_cuti_recap_pdf($case['report']));}
    file_put_contents(dirname($fixtureFile).'/ar215-reports.json',json_encode($nameReports,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    file_put_contents(dirname($fixtureFile).'/ar215-all.json',json_encode($allNames,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    echo 'PASS ', $checks, " pemeriksaan integrasi cuti; dua database fixture lokal.\n";
    if (in_array('--keep-for-browser',$argv,true)) {
        foreach (['BROWSER1','BROWSER2','BROWSER3','BROWSER4','BROWSER5'] as $no) { cuti_seed_application($no); }
        // No secrets are written; browser fixture server uses the same loopback defaults.
        if (!is_dir(dirname($fixtureFile))) { mkdir(dirname($fixtureFile),0777,true); }
        file_put_contents($fixtureFile,json_encode(['source'=>$sourceName,'web'=>$localName]));
        $created=[];
        echo "Fixture dipertahankan untuk QA browser. Hapus dengan --cleanup-browser.\n";
    }
} finally {
    foreach ($created as $name) {
        if (!preg_match('/^aptd_cuti_test_(source|web)_\d+_[a-f0-9]{6}$/D',$name)) { throw new RuntimeException('Nama cleanup fixture tidak aman.'); }
        $admin->query('DROP DATABASE `'.$name.'`');
    }
}
