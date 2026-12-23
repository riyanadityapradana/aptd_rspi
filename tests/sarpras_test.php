<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/akses.php';
$suffix=getmypid().'_'.bin2hex(random_bytes(3));$local='aptd_sarpras_test_web_'.$suffix;$remoteName='aptd_sarpras_test_source_'.$suffix;
$server2='127.0.0.1';$username2='root';$password2='';$database2=$remoteName;
foreach(['SARPRAS_DB_HOST'=>'127.0.0.1','SARPRAS_DB_NAME'=>$local,'SARPRAS_DB_USER'=>'root','SARPRAS_DB_PASSWORD'=>'','SARPRAS_SYNC_ENABLED'=>'1'] as $k=>$v)putenv($k.'='.$v);
require __DIR__.'/../main_app/page/t_sarpras/app/bootstrap.php';require __DIR__.'/../main_app/page/t_sarpras/app/views.php';require __DIR__.'/../main_app/page/t_sarpras/app/export.php';
$server=db('WEB',true);$created=[];$checks=0;
function verify(bool $v,string $message): void {global $checks;if(!$v)throw new RuntimeException($message);$checks++;}
function rejects(callable $f,int $status=0): void {try{$f();}catch(AppError $e){verify(!$status||$e->getCode()===$status,'Status penolakan salah: '.$e->getMessage());return;}throw new RuntimeException('Operasi seharusnya ditolak.');}
function session_as(int $id): void {$_SESSION=['login_aptd_rspi'=>true,'id_user'=>$id,'nama_lengkap'=>'Penguji','username'=>'qa','sarpras_csrf'=>bin2hex(random_bytes(32))];aptd_access_current_user(true);}
try{
    foreach([$local,$remoteName] as $n){$server->exec('CREATE DATABASE `'.$n.'` CHARACTER SET utf8mb4');$created[]=$n;}
    foreach(explode(';',file_get_contents(__DIR__.'/../maintenance/sarpras/schema.sql')) as $s)if(trim($s))db()->exec($s);
    $remote=db('SIMRS');
    $remote->exec('CREATE TABLE tb_users(id_users INT PRIMARY KEY,nama_lengkap VARCHAR(100),username VARCHAR(50),jabatan VARCHAR(50),level VARCHAR(20),akses_menu TEXT,is_aktif TINYINT) ENGINE=InnoDB');
    $remote->exec('CREATE TABLE pegawai(nik VARCHAR(20) PRIMARY KEY,nama VARCHAR(100),bidang VARCHAR(30),departemen VARCHAR(50),jbtn VARCHAR(50),stts_aktif VARCHAR(20)) ENGINE=InnoDB');
    $remote->exec('CREATE TABLE departemen(dep_id CHAR(4) PRIMARY KEY,nama VARCHAR(25)) ENGINE=InnoDB');
    $remote->exec("CREATE TABLE setting(nama_instansi VARCHAR(60),alamat_instansi VARCHAR(150),kabupaten VARCHAR(30),propinsi VARCHAR(30),kontak VARCHAR(50),email VARCHAR(50),logo LONGBLOB) ENGINE=InnoDB;INSERT INTO setting VALUES('RS PENGUJIAN','Jl. Uji','Kota Uji','Provinsi Uji','021123','uji@example.test',NULL)");
    $remote->exec('CREATE TABLE pengajuan_inventaris(no_pengajuan VARCHAR(20) PRIMARY KEY,tanggal DATE,nik VARCHAR(20),urgensi VARCHAR(20),latar_belakang VARCHAR(200),nama_barang VARCHAR(100),spesifikasi VARCHAR(200),jumlah DOUBLE,harga DOUBLE,total DOUBLE,keterangan VARCHAR(100),nik_pj VARCHAR(20),status VARCHAR(30)) ENGINE=InnoDB');
    $remote->exec("INSERT INTO pegawai VALUES('QA001','Pegawai Penguji','Penunjang','UPSD','Teknisi','AKTIF');INSERT INTO departemen VALUES('UPSD','Penunjang')");
    foreach([[1,'admin',null],[2,'users','["sarpras"]'],[3,'users','[]'],[4,'users','["sarpras"]'],[5,'users','["*"]']] as [$id,$level,$menus])sql($remote,'INSERT INTO tb_users VALUES(?,?,?,?,?,?,1)',[$id,'Penguji '.$id,'qa'.$id,'QA',$level,$menus]);
    $mysqli=new mysqli('127.0.0.1','root','',$remoteName);$mysqli->set_charset('utf8mb4');
    session_save_path(__DIR__.'/../storage/sarpras');start_session();session_as(1);verify(count(user()['permissions'])===15,'Bootstrap admin');verify(isset(aptd_extra_menu_catalog()['sarpras']),'Menu tersedia');
    save_user(['id_user'=>1,'nik'=>'QA001','is_active'=>1,'permissions'=>array_keys(permissions_catalog())]);
    save_user(['id_user'=>2,'is_active'=>1,'permissions'=>['PENGAJUAN_FILTER_PJ_APPROVED','PENGAJUAN_DETAIL_VIEW']]);
    save_user(['id_user'=>5,'is_active'=>1,'permissions'=>['LAPORAN_REKAP_VIEW']]);
    session_as(2);verify(approved_only(),'Cakupan approved-only');rejects(fn()=>require_permission('VALIDASI_KEUANGAN_ACTION'),403);
    session_as(3);verify(user()===null,'Menu wajib');session_as(4);verify(user()['permissions']===[],'Tidak ada izin implisit non-admin');
    session_as(1);start_session();$_POST=['csrf'=>''];rejects(fn()=>check_csrf(),419);$_POST=['csrf'=>$_SESSION['sarpras_csrf']];check_csrf();$checks++;
    foreach(['QA-OK','QA-FAIL','QA-REJECT','QA-REVIEW','QA-PARTIAL'] as $id)sql($remote,'INSERT INTO pengajuan_inventaris VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,date('Y-m-d'),'QA001','Biasa','Alasan','Barang uji','Spek',2,10,20,'','QA001','Proses Pengajuan']);
    foreach(['QA-OK','QA-FAIL','QA-REJECT','QA-REVIEW','QA-PARTIAL'] as $id){mutate($id,'pj',['version'=>0,'status_proses'=>'Disetujui PJ']);verify(source_record($id)['status']==='Proses Pengajuan','PJ tidak menulis status SIMRS');}
    rejects(fn()=>mutate('QA-OK','pj',['version'=>0,'status_proses'=>'Cek Teknis']),409);
    rejects(fn()=>mutate('QA-OK','pj',['version'=>1,'status_proses'=>'Ditolak PJ']));
    $finance=['version'=>1,'status_validasi'=>'Disetujui Keuangan','jumlah_disetujui'=>'2','anggaran_disetujui'=>'20','catatan'=>'Pengujian'];
    putenv('SARPRAS_SYNC_ENABLED=0');rejects(fn()=>mutate('QA-OK','finance',$finance),409);
    verify((int)sql(db(),'SELECT COUNT(*) FROM sipensa_validasi_keuangan')->fetchColumn()===0,'Flag nonaktif tidak menyimpan keputusan');
    verify((int)sql(db(),'SELECT COUNT(*) FROM sipensa_sync_jobs')->fetchColumn()===0,'Flag nonaktif tidak membuat jurnal');
    putenv('SARPRAS_SYNC_ENABLED=1');
    session_as(2);rejects(fn()=>mutate('QA-OK','finance',$finance),403);session_as(1);
    mutate('QA-OK','finance',$finance);verify(source_record('QA-OK')['status']==='Disetujui','Finance sync');verify((int)sql(db(),"SELECT COUNT(*) FROM sipensa_sync_jobs WHERE status='applied'")->fetchColumn()===1,'Jurnal applied');
    rejects(fn()=>mutate('QA-OK','finance',$finance));
    mutate('QA-PARTIAL','finance',['version'=>1,'status_validasi'=>'Disetujui Sebagian','jumlah_disetujui'=>'1','anggaran_disetujui'=>'10','catatan'=>'Setuju sebagian']);
    verify(source_record('QA-PARTIAL')['status']==='Disetujui','Persetujuan sebagian tersinkron sebagai Disetujui');
    verify(record_detail('QA-PARTIAL')['validasi_keuangan']['status_validasi']==='Disetujui Sebagian','Rincian persetujuan sebagian tetap tercatat lokal');
    $remote->exec("CREATE TRIGGER test_reject_update BEFORE UPDATE ON pengajuan_inventaris FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture SIMRS failure'");
    rejects(fn()=>mutate('QA-FAIL','finance',$finance),503);
    verify(!sql(db(),"SELECT no_pengajuan FROM sipensa_validasi_keuangan WHERE no_pengajuan='QA-FAIL'")->fetchColumn(),'Rollback finance lokal');
    verify((int)sql(db(),"SELECT version FROM sipensa_pengajuan_meta WHERE no_pengajuan='QA-FAIL'")->fetchColumn()===1,'Versi tidak berubah saat gagal');
    verify(sql(db(),"SELECT status FROM sipensa_sync_jobs WHERE no_pengajuan='QA-FAIL'")->fetchColumn()==='failed','Jurnal kegagalan bertahan');$remote->exec('DROP TRIGGER test_reject_update');
    mutate('QA-REJECT','finance',['version'=>1,'status_validasi'=>'Ditolak Keuangan','jumlah_disetujui'=>'0','anggaran_disetujui'=>'0','catatan'=>'Gunakan internal']);verify(source_record('QA-REJECT')['status']==='Ditolak','Penolakan tersinkron');
    mutate('QA-REJECT','progress',['version'=>2,'status_tindak_lanjut'=>'Sedang Diproses','estimasi_selesai'=>date('Y-m-d')]);$r=record_detail('QA-REJECT');verify($r['tindak_lanjut']['jenis_pelaksanaan']===INTERNAL_EXECUTION_STATUS,'Metode internal');verify($r['tindak_lanjut']['nilai_realisasi']===null,'Tanpa anggaran');
    rejects(fn()=>mutate('QA-OK','progress',['version'=>2,'status_tindak_lanjut'=>'Selesai','jenis_pelaksanaan'=>EXECUTION_TYPES[0],'nilai_realisasi'=>'20','no_referensi_pengadaan'=>'SPK','catatan_tindak_lanjut'=>'Selesai']));
    sql(db(),"INSERT INTO sipensa_lampiran(no_pengajuan,nik_uploader,jenis_lampiran,nama_file_asli,path_file,mime_type,ukuran_file,uploaded_at) VALUES('QA-OK','QA001','BUKTI_SERAH_TERIMA','qa.jpg','uploads/qa.jpg','image/jpeg',1,NOW())");
    mutate('QA-OK','progress',['version'=>2,'status_tindak_lanjut'=>'Selesai','jenis_pelaksanaan'=>EXECUTION_TYPES[0],'nilai_realisasi'=>'20','no_referensi_pengadaan'=>'SPK','catatan_tindak_lanjut'=>'Selesai']);verify(record_detail('QA-OK')['tindak_lanjut']['tgl_selesai']!==null,'Waktu selesai otomatis');
    rejects(fn()=>mutate('QA-OK','delete_attachment',['version'=>3,'jenis_lampiran'=>'BUKTI_SERAH_TERIMA','id_lampiran'=>1]));
    mutate('QA-REVIEW','finance',$finance);$job=sql(db(),"SELECT * FROM sipensa_sync_jobs WHERE no_pengajuan='QA-REVIEW'")->fetch();sql(db(),"UPDATE sipensa_sync_jobs SET status='pending' WHERE id_job=?",[$job['id_job']]);verify(reconcile_sync_job($job,true)==='already_applied','Rekonsiliasi idempoten');
    session_as(2);$detail=record_detail('QA-OK');verify($detail['validasi_keuangan']===null,'Rincian keuangan disembunyikan');
    sql($remote,"UPDATE pengajuan_inventaris SET status='Proses Pengajuan' WHERE no_pengajuan='QA-FAIL'");
    sql(db(),"UPDATE sipensa_pengajuan_meta SET status_proses='Cek Teknis' WHERE no_pengajuan='QA-FAIL'");rejects(fn()=>record_detail('QA-FAIL'),403);
    session_as(1);$_GET=['page'=>'sarpras','view'=>'pengajuan'];$f=filters($_GET);verify($f['page']===1,'Route tidak menimpa paginasi');
    verify(str_contains(link_to(['page'=>2]),'pageno=2')&&str_contains(link_to(['page'=>2]),'page=sarpras'),'Paginasi mempertahankan route');
    ob_start();render_page('pengajuan',pengajuan_list($f),null,null);$html=ob_get_clean();verify(str_contains($html,'name="page" value="sarpras"'),'Filter GET mempertahankan route');verify(!str_contains($html,'api.php'),'Tidak memakai REST API');verify(str_contains($html,'sarpras-module')&&!str_contains($html,'<html')&&!str_contains($html,'Kembali ke menu APTD'),'Konten mengikuti layout APTD');
    verify(!in_array('sarpras',array_column(aptd_get_menu_definitions()['menuInput'][0],'page'),true),'Sarpras keluar dari Input Data');
    $nav=aptd_visible_menu_sections('admin');verify(count($nav['menuSarpras']['items'])===5,'Lima submenu admin');
    verify(aptd_menu_item_is_current($nav['menuSarpras']['items']['sarpras:pengajuan'],'sarpras','detail'),'Detail mengaktifkan Daftar Pengajuan');
    session_as(2);$nav=aptd_visible_menu_sections('users');verify(array_keys($nav['menuSarpras']['items'])===['sarpras:pengajuan'],'Submenu mengikuti izin approved-only');verify(aptd_entry_page()==='sarpras','Entry page memakai route dasar untuk akun hanya Sarpras');
    session_as(3);verify(!isset(aptd_visible_menu_sections('users')['menuSarpras']),'Grup tanpa akses_menu disembunyikan');
    session_as(4);verify(!isset(aptd_visible_menu_sections('users')['menuSarpras']),'Grup tanpa izin fitur disembunyikan');
    session_as(5);$nav=aptd_visible_menu_sections('users');verify(array_keys($nav['menuSarpras']['items'])===['sarpras:laporan'],'Wildcard APTD tetap memakai izin Sarpras');
    session_as(1);
    $rows=pengajuan_list(filters([],true),true)['rows'];verify(count(report_columns())===count(report_values($rows[0])),'Kolom ekspor sinkron');
    ob_start();render_users(['users'=>sarpras_accounts(),'edit'=>sarpras_accounts()[0]]);$html=ob_get_clean();verify(!str_contains($html,'name="password"'),'Tidak membuat password terpisah');
    $remote->exec('UPDATE tb_users SET is_aktif=0 WHERE id_users=2');session_as(2);verify(user()===null,'Nonaktif APTD mencabut akses');
    session_as(1);rejects(fn()=>save_user(['id_user'=>1,'nik'=>'QA001','permissions'=>[]]));
}catch(Throwable $e){fwrite(STDERR,$e.PHP_EOL);$failed=true;}
finally{
    if(!isset($failed)&&in_array('--keep-for-http',$argv,true)){
        $remote->exec('UPDATE tb_users SET is_aktif=1 WHERE id_users=2');
        file_put_contents(__DIR__.'/../storage/sarpras/test-fixture.json',json_encode(['local'=>$local,'source'=>$remoteName],JSON_THROW_ON_ERROR));
        $im=imagecreatetruecolor(20,20);imagepng($im,__DIR__.'/../storage/sarpras/test.png');imagedestroy($im);
    }else foreach($created as $n)$server->exec('DROP DATABASE `'.$n.'`');
    if(session_status()===PHP_SESSION_ACTIVE)session_destroy();
}
echo $checks." pemeriksaan sarpras lulus.\n";exit(isset($failed)?1:0);
