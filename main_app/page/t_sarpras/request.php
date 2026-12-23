<?php
declare(strict_types=1);
// This controller is dispatched before APTD emits HTML. No standalone login or API.
if(!function_exists('aptd_can_access')||!aptd_can_access($_SESSION['level']??'','sarpras')){$sarprasStatus=403;return;}
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/export.php';
require_once __DIR__.'/app/views.php';
start_session();
header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Cache-Control: no-store');header('Referrer-Policy: same-origin');
$sarprasNonce=base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob: data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-".$sarprasNonce."'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
$view=(string)($_GET['view']??'monitoring');$data=[];$error=null;
try {
    if(!user())fail('Akun tidak aktif di modul Sarpras.',403);
    $handler=(string)($_GET['handler']??$_POST['handler']??'');$post=$_SERVER['REQUEST_METHOD']==='POST';
    if($post){
        check_csrf();
        $action=(string)($_POST['action']??match($handler){'verifikasi_pj'=>'pj','validasi_keuangan'=>'finance','tindak_lanjut'=>'progress','lampiran_upload'=>'upload','lampiran_delete'=>'delete_attachment','users_manage'=>'save_user',default=>''});
        $input=$_POST;
        foreach(['versi'=>'version','status_pj'=>'status_proses','status_keuangan'=>'status_validasi','status_progres'=>'status_tindak_lanjut','catatan_pelaksanaan'=>'catatan_tindak_lanjut','kategori'=>'jenis_lampiran'] as $old=>$new)if(isset($input[$old]))$input[$new]=$input[$old];
        if(isset($_FILES['file']))$_FILES['foto']=$_FILES['file'];
        if($action==='save_user'){save_user($input);$back='view=users';}
        elseif($action==='reconcile'){
            require_permission('USER_MANAGEMENT_MANAGE');actor();$job=sql(db(),'SELECT * FROM sipensa_sync_jobs WHERE id_job=?',[(int)($input['id_job']??0)])->fetch();
            if(!$job||!in_array($job['status'],['pending','review'],true))fail('Jurnal tidak tersedia untuk rekonsiliasi.',409);
            $result=reconcile_sync_job($job,true);audit($job['no_pengajuan'],'USER_MANAGEMENT_MANAGE','Rekonsiliasi jurnal #'.$job['id_job'].': '.$result);$back='view=audit';
        }else{if(!in_array($action,['pj','finance','progress','upload','delete_attachment'],true))fail('Operasi tidak dikenal.',404);$id=(string)($input['no_pengajuan']??'');mutate($id,$action,$input);$back='view=detail&id='.rawurlencode($id);}
        $_SESSION['sarpras_flash']='Perubahan berhasil disimpan.';go('main_app.php?page=sarpras&'.$back);
    }
    if($_SERVER['REQUEST_METHOD']!=='GET')fail('Metode tidak diizinkan.',405);
    if($handler==='media'){
        require_permission('PENGAJUAN_DETAIL_VIEW');$a=sql(db(),'SELECT * FROM sipensa_lampiran WHERE id_lampiran=?',[(int)($_GET['id']??0)])->fetch();if(!$a)fail('Lampiran tidak ditemukan.',404);
        require_permission($a['jenis_lampiran']==='SURVEI_TEKNIS'?'LAMPIRAN_SURVEI_VIEW':'LAMPIRAN_BAST_VIEW');$r=aggregate([source_record($a['no_pengajuan'])])[0];ensure_record_scope($r);
        if($a['jenis_lampiran']==='BUKTI_SERAH_TERIMA'&&!execution_ready($r))fail('Bukti belum tersedia.',403);
        $path=realpath(storage_root().'/'.$a['path_file']);$base=realpath(storage_root().'/uploads');if(!$path||!$base||!str_starts_with($path,$base.DIRECTORY_SEPARATOR)||!is_file($path))fail('Berkas tidak tersedia.',404);
        header('Content-Type: image/jpeg');header('Content-Length: '.filesize($path));session_write_close();readfile($path);exit;
    }
    if(in_array($handler,['pegawai_search','pemohon_search'],true)){
        require_permission($handler==='pegawai_search'?'USER_MANAGEMENT_MANAGE':'LAPORAN_REKAP_VIEW');$q=trim((string)($_GET['q']??''));
        if($handler==='pemohon_search')$rows=report_requesters($q);else{$term='%'.strtr(mb_substr($q,0,60),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';$rows=mb_strlen($q)<2?[]:sql(db('SIMRS'),"SELECT nik,nama,departemen,jbtn FROM pegawai WHERE stts_aktif='AKTIF' AND (nik LIKE ? ESCAPE '!' OR nama LIKE ? ESCAPE '!') ORDER BY nama LIMIT 25",[$term,$term])->fetchAll();}
        header('Content-Type: application/json; charset=UTF-8');echo json_encode(['data'=>$rows],JSON_THROW_ON_ERROR);exit;
    }
    if($view==='monitoring'&&!can('MONITORING_SUMMARY_VIEW'))$view=can('PENGAJUAN_QUEUE_VIEW')||can('PENGAJUAN_FILTER_PJ_APPROVED')?'pengajuan':(can('LAPORAN_REKAP_VIEW')?'laporan':(can('USER_MANAGEMENT_MANAGE')?'users':'welcome'));
    if($handler==='laporan_export'){$view='laporan';$_GET['export']=$_GET['format']??'pdf';}
    if(in_array($view,['monitoring','pengajuan','laporan'],true)){
        if($view==='monitoring')require_permission('MONITORING_SUMMARY_VIEW');elseif($view==='laporan')require_permission('LAPORAN_REKAP_VIEW');elseif(!can('PENGAJUAN_QUEUE_VIEW')&&!can('PENGAJUAN_FILTER_PJ_APPROVED'))fail('Akses antrean ditolak.',403);
        $query=$_GET;foreach(['tgl_awal'=>'from','tgl_akhir'=>'to','status_pj'=>'pj'] as $old=>$new)if(isset($query[$old]))$query[$new]=$query[$old];
        $f=filters($query,$view!=='pengajuan');$data=pengajuan_list($f,$view!=='pengajuan');
        if($view==='laporan'&&isset($_GET['export']))export_report((string)$_GET['export'],$data['rows'],$f);
        if($view==='pengajuan')$data['rows']=redacted_rows($data['rows']);
    }elseif($view==='detail'){$data=record_detail((string)($_GET['id']??$_GET['no_pengajuan']??''));if(($_GET['export']??'')==='pdf'){require __DIR__.'/app/document.php';export_pengajuan($data);}}
    elseif($view==='users'){require_permission('USER_MANAGEMENT_MANAGE');$data['users']=sarpras_accounts();if(isset($_GET['edit'])){foreach($data['users'] as $r)if($r['id_user']===(int)$_GET['edit'])$data['edit']=$r;if(!isset($data['edit']))fail('Akun tidak ditemukan.',404);}}
    elseif($view==='audit'){require_permission('USER_MANAGEMENT_MANAGE');$data['logs']=sql(db(),'SELECT l.*,u.nik AS nama_aktor FROM sipensa_audit_log l LEFT JOIN sipensa_users_ext u ON u.id_user=l.id_user_aktor ORDER BY id_log DESC LIMIT 200')->fetchAll();$data['sync']=sql(db(),"SELECT * FROM sipensa_sync_jobs WHERE status IN ('pending','review') ORDER BY id_job DESC LIMIT 100")->fetchAll();}
    elseif($view!=='welcome')fail('Halaman tidak ditemukan.',404);
}catch(Throwable $ex){$error=$ex instanceof AppError?$ex->getMessage():'Layanan Sarpras belum tersedia. Hubungi administrator.';http_response_code($ex instanceof AppError?$ex->getCode():503);if(!$ex instanceof AppError)error_log((string)$ex);$view='error';$data=[];}
$sarprasMessage=$_SESSION['sarpras_flash']??null;unset($_SESSION['sarpras_flash']);
$sarprasView=$view;$sarprasData=$data;$sarprasError=$error;$sarprasStatus=http_response_code()?:200;
// HTML stays inside the APTD shell. Binary/JSON handlers and redirects exit above.
