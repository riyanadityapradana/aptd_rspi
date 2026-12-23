<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Deliberately requires an explicit account map; IDs in the two applications differ.
require dirname(__DIR__,2).'/main_app/page/t_sarpras/app/bootstrap.php';
$created=[];$target=null;$source=null;$committed=false;
try{
    $options=getopt('',['apply','map:','source-storage:']);$apply=isset($options['apply']);
    $name=env('SARPRAS_IMPORT_DB');if(!preg_match('/^[A-Za-z0-9_]+$/',$name)||$name==='sik9'||$name===env('DB_DATABASE2','sik9')||$name===env('SARPRAS_DB_NAME','aptd_rspi'))throw new RuntimeException('Tentukan SARPRAS_IMPORT_DB, terpisah dari SIMRS dan target.');
    $source=new PDO('mysql:host='.env('SARPRAS_IMPORT_HOST','127.0.0.1').';port='.env('SARPRAS_IMPORT_PORT','3306').';dbname='.$name.';charset=utf8mb4',env('SARPRAS_IMPORT_USER','root'),env('SARPRAS_IMPORT_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $source->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$source->exec('START TRANSACTION READ ONLY');
    $document=json_decode(file_get_contents($options['map']??''),true,512,JSON_THROW_ON_ERROR);if(!is_array($document)||!$document)throw new RuntimeException('Pemetaan akun wajib diisi.');
    $map=$document['accounts']??$document;$primary=$document['primary']??[];
    if(!is_array($map)||!is_array($primary))throw new RuntimeException('Format pemetaan akun tidak valid.');
    $root=realpath($options['source-storage']??'');if(!$root)throw new RuntimeException('Lokasi storage sumber wajib tersedia.');
    $target=db();$mapping=['tindak_lanjut_pengajuan'=>'sipensa_pengajuan_meta','validasi_pengajuan_inventaris'=>'sipensa_validasi_keuangan','lampiran_pengajuan_inventaris'=>'sipensa_lampiran','log_status_pengajuan'=>'sipensa_audit_log','sync_jobs'=>'sipensa_sync_jobs'];
    foreach(array_merge(['sipensa_users_ext'],array_values($mapping)) as $table)if(sql($target,'SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn())throw new RuntimeException('Target harus kosong: '.$table);
    $accounts=sql($source,'SELECT * FROM web_users')->fetchAll();$users=[];$groups=[];
    foreach($accounts as $u){$id=$map[$u['id_user']]??null;if(!is_int($id)||$id<=0)throw new RuntimeException('Setiap akun lama wajib dipetakan ke ID APTD.');
        if(!sql(db('SIMRS'),'SELECT id_users FROM tb_users WHERE id_users=?',[$id])->fetchColumn())throw new RuntimeException('Akun APTD tidak ditemukan: '.$id);
        $perms=sql($source,'SELECT kode_permission FROM user_permissions WHERE id_user=?',[$u['id_user']])->fetchAll(PDO::FETCH_COLUMN);if(array_diff($perms,array_keys(permissions_catalog())))throw new RuntimeException('Izin sumber tidak dikenal.');
        $groups[$id][(int)$u['id_user']]=[$id,$u['nik'],$u['is_active'],json_encode($perms,JSON_THROW_ON_ERROR),now()];
    }
    foreach($groups as $id=>$members){$selected=$primary[$id]??(count($members)===1?array_key_first($members):null);if(!is_int($selected)||!isset($members[$selected]))throw new RuntimeException('Pemetaan gabungan memerlukan ID akun SIPENSA utama untuk akun APTD #'.$id);$users[]=$members[$selected];}
    $sets=[];$files=[];$counts=[];
    foreach($mapping as $old=>$new){$rows=sql($source,'SELECT * FROM `'.$old.'`')->fetchAll();foreach($rows as &$r){if(isset($r['id_user_aktor'])){if(!isset($map[$r['id_user_aktor']]))throw new RuntimeException('Aktor audit/jurnal belum dipetakan.');$r['id_user_aktor']=$map[$r['id_user_aktor']];}
        if($old==='lampiran_pengajuan_inventaris'){$p=realpath($root.'/'.$r['path_file']);$uploadBase=realpath($root.'/uploads');if(!$p||!$uploadBase||!str_starts_with($p,$uploadBase.DIRECTORY_SEPARATOR)||!preg_match('#^uploads/[a-zA-Z0-9._-]+\.jpg$#',$r['path_file']))throw new RuntimeException('Lampiran sumber tidak tersedia/valid.');$files[]=[$p,$r['path_file']];}
        if($old==='tindak_lanjut_pengajuan'&&(!array_key_exists('jenis_pelaksanaan',$r)||!in_array($r['status_tindak_lanjut'],EXECUTION_STATES,true)))throw new RuntimeException('Migrasikan schema pelaksanaan SIPENSA sebelum impor.');
    }unset($r);$sets[$new]=$rows;$counts[$new]=count($rows);}
    foreach($files as [$p,$relative])if(file_exists(storage_root().'/'.$relative))throw new RuntimeException('Lampiran target sudah tersedia: '.$relative);
    if($apply){$target->beginTransaction();foreach($users as $u)sql($target,'INSERT INTO sipensa_users_ext VALUES(?,?,?,?,?)',$u);
        foreach($sets as $table=>$rows)foreach($rows as $r){foreach(array_keys($r) as $column)if(!preg_match('/^[a-z_]+$/',$column))throw new RuntimeException('Kolom tidak valid.');sql($target,'INSERT INTO `'.$table.'` (`'.implode('`,`',array_keys($r)).'`) VALUES('.implode(',',array_fill(0,count($r),'?')).')',array_values($r));}
        if(!is_dir(storage_root().'/uploads'))mkdir(storage_root().'/uploads',0700,true);
        foreach($files as [$p,$relative]){$dest=storage_root().'/'.$relative;$out=fopen($dest,'xb');if(!$out)throw new RuntimeException('Tidak dapat membuat lampiran target.');$created[]=$dest;$in=fopen($p,'rb');if(!$in)throw new RuntimeException('Lampiran sumber gagal dibaca.');$copied=stream_copy_to_stream($in,$out);fclose($in);fclose($out);if($copied===false||hash_file('sha256',$p)!==hash_file('sha256',$dest))throw new RuntimeException('Verifikasi lampiran gagal.');}
        $target->commit();$committed=true;
    }
    $source->rollBack();echo json_encode(['mode'=>$apply?'apply':'check','counts'=>$counts,'source_accounts'=>count($accounts),'accounts'=>count($users),'merged_accounts'=>count($accounts)-count($users),'photos'=>count($files),'simrs_writes'=>0],JSON_PRETTY_PRINT).PHP_EOL;
}catch(Throwable $e){if($target&&$target->inTransaction())$target->rollBack();if($source&&$source->inTransaction())$source->rollBack();if(!$committed)foreach($created as $p)if(is_file($p))unlink($p);fwrite(STDERR,'Impor dihentikan: '.$e->getMessage().PHP_EOL);exit(1);}
