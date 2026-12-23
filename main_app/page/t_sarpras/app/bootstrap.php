<?php
declare(strict_types=1);
const ROOT = __DIR__ . '/..';
const APTD_ROOT = __DIR__.'/../../../..';
require_once __DIR__.'/config.php';
function env(string $key,string $default=''): string {
    static $values=null;
    if($values===null){$values=[];$file=APTD_ROOT.'/.env';if(is_file($file))foreach(file($file,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line){$line=trim($line);if($line===''||$line[0]==='#'||!str_contains($line,'='))continue;[$k,$v]=explode('=',$line,2);$values[trim($k)]=trim(trim($v),"\"'");}}
    if($key==='SIMRS_SYNC_ENABLED')return sarpras_sync_flag($values,$default);
    $map=['STORAGE_PATH'=>'SARPRAS_STORAGE_PATH'];
    $name=$map[$key]??$key;$value=getenv($name);return $value===false?($values[$name]??$default):$value;
}
date_default_timezone_set(env('APP_TIMEZONE','Asia/Makassar'));
function storage_root(): string {return env('STORAGE_PATH')?:APTD_ROOT.'/storage/sarpras';}
ini_set('display_errors','0'); ini_set('log_errors','1');
if (is_dir(storage_root())) ini_set('error_log', storage_root().'/error.log');
function db(string $kind = 'WEB', bool $serverOnly = false): PDO {
    static $pool=[]; $key=$kind.($serverOnly?'server':''); if(isset($pool[$key]))return $pool[$key];
    global $server2,$username2,$password2,$database2;
    $remote=$kind==='SIMRS';
    $host=$remote?($server2??env('DB_SERVER2','192.168.1.4')):env('SARPRAS_DB_HOST','192.168.1.108');
    $port=(int)env($remote?'DB_PORT2':'SARPRAS_DB_PORT','3306');
    $name=$remote?($database2??env('DB_DATABASE2','sik9')):env('SARPRAS_DB_NAME','aptd_rspi');
    if(!$remote&&($name==='sik9'||$name===($database2??env('DB_DATABASE2','sik9'))))throw new RuntimeException('Database metadata harus terpisah dari SIMRS.');
    if(!preg_match('/^[a-zA-Z0-9_]+$/',(string)$name))throw new RuntimeException('Nama database tidak valid.');
    $username=$remote?($username2??env('DB_USERNAME2','root')):env('SARPRAS_DB_USER','root');
    $password=$remote?($password2??env('DB_PASSWORD2')):env('SARPRAS_DB_PASSWORD');
    $p=new PDO("mysql:host=$host;port=$port;".($serverOnly?'':"dbname=$name;").'charset=utf8mb4',$username,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5]);
    $p->exec("SET SESSION time_zone = '+08:00'");return $pool[$key]=$p;
}
function sql(PDO $db,string $sql,array $args=[]): PDOStatement {$s=$db->prepare($sql);$s->execute($args);return $s;}
function e(mixed $s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function money(mixed $v): string {$amount=round((float)$v,2);return 'Rp '.number_format($amount,$amount===round($amount)?0:2,',','.');}
function fail(string $message,int $status=422): never {throw new AppError($message,$status);}
class AppError extends RuntimeException {}
function go(string $url): never {header('Location: '.$url);exit;}
function now(): string {return date('Y-m-d H:i:s');}
function start_session(): void {
    if(session_status()!==PHP_SESSION_ACTIVE&&!session_start())fail('Sesi APTD tidak tersedia.',503);
    if(empty($_SESSION['sarpras_csrf']))$_SESSION['sarpras_csrf']=bin2hex(random_bytes(32));
}
function csrf(): string {return '<input type="hidden" name="csrf" value="'.e($_SESSION['sarpras_csrf']).'">';}
function check_csrf(): void {$token=(string)($_POST['csrf_token']??$_POST['csrf']??'');if($token===''||empty($_SESSION['sarpras_csrf'])||!hash_equals($_SESSION['sarpras_csrf'],$token))fail('Sesi formulir berakhir. Muat ulang halaman.',419);}
function user(): ?array {
    $account=aptd_access_current_user();
    if(!$account||!$account['valid']||!aptd_can_access($account['level'],'sarpras'))return null;
    $id=(int)($_SESSION['id_user']??$_SESSION['id_users']??0);
    $u=sql(db(),'SELECT * FROM sipensa_users_ext WHERE id_user=?',[$id])->fetch();
    if($u&&!$u['is_active'])return null;
    $permissions=$u?json_decode($u['permissions_json'],true):[];
    if(!is_array($permissions))return null;
    if($account['level']==='admin'&&!$u)$permissions=array_keys(permissions_catalog());
    return ['id_user'=>$id,'nik'=>$u['nik']??null,'nama_tampilan'=>$_SESSION['nama_lengkap']??'Pengguna APTD','username'=>$_SESSION['username']??'', 'keterangan_jabatan'=>$_SESSION['jabatan']??$account['level'],'must_change_password'=>false,'permissions'=>$permissions];
}
function can(string $p): bool {return in_array($p,user()['permissions']??[],true);}
function require_permission(string $p): void {if(!user())fail('Silakan masuk terlebih dahulu.',401);if(!can($p))fail('Anda tidak memiliki izin untuk fitur ini.',403);}
function actor(): string {$nik=user()['nik']??'';if(!$nik)fail('Hubungkan akun Anda ke NIK pegawai melalui Manajemen User sebelum melakukan tindakan.');return $nik;}
function text_input(array $a,string $key,int $max,bool $required=false): string {$v=trim((string)($a[$key]??''));if(($required&&$v==='')||mb_strlen($v)>$max)fail('Isian '.str_replace('_',' ',$key).' tidak valid (maksimal '.$max.' karakter).');return $v;}
function decimal_input(array $a,string $key): string {$v=trim((string)($a[$key]??''));if(!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/',$v))fail('Nominal '.str_replace('_',' ',$key).' harus angka positif, maksimal 2 desimal.');return $v;}
function permissions_catalog(): array {return [
 'MONITORING_SUMMARY_VIEW'=>['Monitoring','Lihat ringkasan monitoring'], 'PENGAJUAN_QUEUE_VIEW'=>['Pengajuan','Lihat seluruh antrean'], 'PENGAJUAN_FILTER_PJ_APPROVED'=>['Pengajuan','Lihat/filter Disetujui PJ'], 'PENGAJUAN_DETAIL_VIEW'=>['Pengajuan','Lihat detail pengajuan'],
 'LAMPIRAN_SURVEI_VIEW'=>['Lampiran','Lihat foto survei'], 'LAMPIRAN_SURVEI_UPLOAD'=>['Lampiran','Unggah/hapus foto survei'], 'LAMPIRAN_BAST_VIEW'=>['Lampiran','Lihat bukti serah terima'], 'LAMPIRAN_BAST_UPLOAD'=>['Lampiran','Unggah/hapus bukti serah terima'],
 'VERIFIKASI_PJ_ACTION'=>['Verifikasi','Verifikasi teknis PJ'], 'VALIDASI_KEUANGAN_VIEW'=>['Keuangan','Lihat validasi Keuangan'], 'VALIDASI_KEUANGAN_ACTION'=>['Keuangan','Validasi anggaran'], 'TINDAK_LANJUT_UPDATE'=>['Pelaksanaan','Perbarui progres dan realisasi'], 'TINDAK_LANJUT_CLOSE'=>['Pelaksanaan','Tutup pekerjaan menjadi Selesai'], 'LAPORAN_REKAP_VIEW'=>['Laporan','Lihat/ekspor rekapitulasi'], 'USER_MANAGEMENT_MANAGE'=>['Administrasi','Kelola akun dan hak akses'] ];}
require_once __DIR__.'/service.php';
require_once __DIR__.'/sync.php';
require_once __DIR__.'/execution.php';
require_once __DIR__.'/execution-tracking.php';

require_once __DIR__.'/users.php';
