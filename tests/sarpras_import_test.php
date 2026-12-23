<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$server=new PDO('mysql:host=127.0.0.1;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$suffix=getmypid().'_'.bin2hex(random_bytes(3));$names=[];$files=[];$createdFiles=[];$checks=0;
function run_cli(array $args): string {$p=proc_open(array_merge([PHP_BINARY],$args),[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);if($code!==0)throw new RuntimeException($out.$error);return $out;}
function check_import(bool $condition): void {global $checks;if(!$condition)throw new RuntimeException('Verifikasi migrasi gagal.');$checks++;}
try{
    foreach(['old','new','source'] as $kind){$n='aptd_sarpras_import_'.$kind.'_'.$suffix;$server->exec('CREATE DATABASE `'.$n.'` CHARACTER SET utf8mb4');$names[$kind]=$n;}
    $old=new PDO('mysql:host=127.0.0.1;dbname='.$names['old'],'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    foreach(explode(';',file_get_contents(__DIR__.'/../../sipensa-rspi/database/schema.sql')) as $s)if(trim($s))$old->exec($s);
    $old->exec("INSERT INTO web_users(id_user,nik,nama_tampilan,username,password_hash,created_at,updated_at) VALUES(1,'QA001','Penguji','qa','unused',NOW(),NOW());INSERT INTO master_permissions VALUES('PENGAJUAN_DETAIL_VIEW','Detail','Pengajuan',NULL,1);INSERT INTO user_permissions VALUES(1,'PENGAJUAN_DETAIL_VIEW',NULL,NOW());INSERT INTO tindak_lanjut_pengajuan(no_pengajuan,status_proses,updated_at,version) VALUES('QA-MIGRATE','Disetujui PJ',NOW(),7);INSERT INTO log_status_pengajuan(id_log,no_pengajuan,nik_aktor,id_user_aktor,aksi_permission,catatan_log,created_at) VALUES(5,'QA-MIGRATE','QA001',1,'VERIFIKASI_PJ_ACTION','Riwayat asli',NOW())");
    $server->exec('CREATE TABLE `'.$names['source'].'`.tb_users(id_users INT PRIMARY KEY)');$server->exec('INSERT INTO `'.$names['source'].'`.tb_users VALUES(42)');
    $store=__DIR__.'/../storage/sarpras';$token=bin2hex(random_bytes(10));$photo=$token.'.jpg';
    if(!is_dir($store.'/uploads'))mkdir($store.'/uploads',0700,true);$image=imagecreatetruecolor(20,20);imagejpeg($image,$store.'/uploads/'.$photo);imagedestroy($image);$files[]=$store.'/uploads/'.$photo;
    $stmt=$old->prepare("INSERT INTO lampiran_pengajuan_inventaris(no_pengajuan,nik_uploader,jenis_lampiran,nama_file_asli,path_file,mime_type,ukuran_file,uploaded_at) VALUES('QA-MIGRATE','QA001','SURVEI_TEKNIS','foto.jpg',?,'image/jpeg',?,NOW())");$stmt->execute(['uploads/'.$photo,filesize($store.'/uploads/'.$photo)]);
    $map=$store.'/test-map-'.$token.'.json';file_put_contents($map,'{"1":42}');$files[]=$map;
    $targetStorage=$store.'/import-test-'.$token;mkdir($targetStorage,0700,true);
    foreach(['SARPRAS_DB_HOST'=>'127.0.0.1','SARPRAS_DB_NAME'=>$names['new'],'SARPRAS_DB_USER'=>'root','SARPRAS_DB_PASSWORD'=>'','SARPRAS_IMPORT_HOST'=>'127.0.0.1','SARPRAS_IMPORT_DB'=>$names['old'],'SARPRAS_IMPORT_USER'=>'root','SARPRAS_IMPORT_PASSWORD'=>'','DB_SERVER2'=>'127.0.0.1','DB_DATABASE2'=>$names['source'],'DB_USERNAME2'=>'root','DB_PASSWORD2'=>'','SARPRAS_STORAGE_PATH'=>$targetStorage] as $k=>$v)putenv($k.'='.$v);
    $migration=__DIR__.'/../maintenance/sarpras/migrate.php';$import=__DIR__.'/../maintenance/sarpras/import.php';
    $check=json_decode(run_cli([$migration]),true);check_import(count($check['missing_tables'])===6);
    run_cli([$migration,'--apply']);$check=json_decode(run_cli([$migration]),true);check_import($check['missing_tables']===[]);
    $args=[$import,'--map='.$map,'--source-storage='.$store];$check=json_decode(run_cli($args),true);check_import($check['accounts']===1&&$check['photos']===1);
    $target=new PDO('mysql:host=127.0.0.1;dbname='.$names['new'],'root','');check_import((int)$target->query('SELECT COUNT(*) FROM sipensa_users_ext')->fetchColumn()===0);
    $check=json_decode(run_cli(array_merge($args,['--apply'])),true);check_import($check['simrs_writes']===0);$createdFiles[]=$targetStorage.'/uploads/'.$photo;
    check_import((int)$target->query('SELECT id_user FROM sipensa_users_ext')->fetchColumn()===42);check_import((int)$target->query('SELECT id_user_aktor FROM sipensa_audit_log')->fetchColumn()===42);check_import((int)$target->query('SELECT version FROM sipensa_pengajuan_meta')->fetchColumn()===7);
    check_import(hash_file('sha256',$store.'/uploads/'.$photo)===hash_file('sha256',$targetStorage.'/uploads/'.$photo));
    try{run_cli(array_merge($args,['--apply']));throw new RuntimeException('Impor ulang seharusnya ditolak.');}catch(RuntimeException $e){check_import(str_contains($e->getMessage(),'Target harus kosong'));}
    foreach(['sipensa_users_ext','sipensa_pengajuan_meta','sipensa_validasi_keuangan','sipensa_lampiran','sipensa_audit_log','sipensa_sync_jobs'] as $table)$target->exec('DELETE FROM `'.$table.'`');
    unlink($targetStorage.'/uploads/'.$photo);$createdFiles=[];
    $old->exec("INSERT INTO web_users(id_user,nik,nama_tampilan,username,password_hash,created_at,updated_at) VALUES(2,'QA002','Akun utama','primary','unused',NOW(),NOW())");
    file_put_contents($map,'{"1":42,"2":42}');
    try{run_cli($args);throw new RuntimeException('Gabungan ambigu seharusnya ditolak.');}catch(RuntimeException $e){check_import(str_contains($e->getMessage(),'utama'));}
    file_put_contents($map,'{"accounts":{"1":42,"2":42},"primary":{"42":2}}');
    $check=json_decode(run_cli($args),true);check_import($check['source_accounts']===2&&$check['accounts']===1&&$check['merged_accounts']===1);
    run_cli(array_merge($args,['--apply']));$createdFiles[]=$targetStorage.'/uploads/'.$photo;
    check_import($target->query('SELECT nik FROM sipensa_users_ext')->fetchColumn()==='QA002');
    check_import(json_decode($target->query('SELECT permissions_json FROM sipensa_users_ext')->fetchColumn(),true)===[]);
    check_import($target->query('SELECT nik_aktor FROM sipensa_audit_log')->fetchColumn()==='QA001');
    check_import((int)$target->query('SELECT id_user_aktor FROM sipensa_audit_log')->fetchColumn()===42);
    echo $checks." pemeriksaan migrasi lulus.\n";
}finally{foreach($names as $n)$server->exec('DROP DATABASE `'.$n.'`');foreach(array_merge($files,$createdFiles) as $p)if(is_file($p))unlink($p);if(isset($targetStorage)){if(is_dir($targetStorage.'/uploads'))rmdir($targetStorage.'/uploads');if(is_dir($targetStorage))rmdir($targetStorage);}}
