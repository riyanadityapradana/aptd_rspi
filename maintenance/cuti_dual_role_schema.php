<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
require_once __DIR__.'/cuti_dual_role_migration.php';
$mode=$argv[1] ?? '--plan';
if ($mode==='--plan' && count($argv)<=2) { echo AptdCutiDualRoleMigration::SQL,";\n";exit; }
if (!(($mode==='--check' && count($argv)===2) || ($mode==='--apply' && count($argv)===4))) {
    fwrite(STDERR,"Gunakan --plan, --check, atau --apply HOST DATABASE.\n");exit(2);
}
try {
    require __DIR__.'/../config/koneksi.php';
    require __DIR__.'/../config/cuti.php';
    $host=getenv('CUTI_DB_HOST') ?: '192.168.1.108';$name=getenv('CUTI_DB_NAME') ?: 'aptd_rspi';
    if ($mode==='--apply' && [$argv[2],$argv[3]]!==[$host,$name]) { throw new RuntimeException('Konfirmasi target berbeda dari konfigurasi CUTI_DB.'); }
    if ($name===$database2 || strtolower($name)==='sik9') { throw new RuntimeException('Migrasi tidak boleh menyasar database sumber SIMRS.'); }
    $db=aptd_cuti_connection();
    $actual=$db->query('SELECT DATABASE() db,@@hostname server,@@port port')->fetch_assoc();
    if ($actual['db']!==$name) { throw new RuntimeException('Database aktif tidak cocok dengan target.'); }
    echo 'Target: ',$host,' / ',$name,'; server=',$actual['server'],'; port=',$actual['port'],PHP_EOL;
    $state=$mode==='--apply' ? AptdCutiDualRoleMigration::apply($db) : AptdCutiDualRoleMigration::inspect($db);
    echo json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),PHP_EOL;
    if (!$state['ready']) { echo "Migrasi AR-213 diperlukan. Pemeriksaan read-only; belum ada perubahan.\n";exit(2); }
    echo "Skema peran ganda siap. Primary key, data master, mapping, verifikasi dan audit dipertahankan.\n";
} catch(Throwable $e) { fwrite(STDERR,'Migrasi AR-213 gagal: '.$e->getMessage().PHP_EOL);exit(1); }
