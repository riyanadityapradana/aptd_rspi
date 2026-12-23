<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../main_app/page/t_sarpras/app/config.php';
$saved=[];foreach(['SARPRAS_SYNC_ENABLED','SIMRS_SYNC_ENABLED'] as $key){$saved[$key]=getenv($key);putenv($key);}
$checks=0;
function flag_check(array $values,string $expected): void {global $checks;if(sarpras_sync_flag($values)!==$expected)throw new RuntimeException('Prioritas flag sinkronisasi tidak sesuai.');$checks++;}
try {
    flag_check([], '0');
    flag_check(['SIMRS_SYNC_ENABLED'=>'1'], '1');
    flag_check(['SIMRS_SYNC_ENABLED'=>'0'], '0');
    flag_check(['SARPRAS_SYNC_ENABLED'=>'0','SIMRS_SYNC_ENABLED'=>'1'], '0');
    flag_check(['SARPRAS_SYNC_ENABLED'=>'1','SIMRS_SYNC_ENABLED'=>'0'], '1');
    putenv('SIMRS_SYNC_ENABLED=1');flag_check([], '1');flag_check(['SARPRAS_SYNC_ENABLED'=>'0'], '0');
    putenv('SIMRS_SYNC_ENABLED=0');flag_check(['SIMRS_SYNC_ENABLED'=>'1'], '0');
    putenv('SARPRAS_SYNC_ENABLED=1');flag_check(['SARPRAS_SYNC_ENABLED'=>'0'], '1');
    putenv('SARPRAS_SYNC_ENABLED=0');flag_check(['SARPRAS_SYNC_ENABLED'=>'1','SIMRS_SYNC_ENABLED'=>'1'], '0');
    echo $checks." pemeriksaan konfigurasi sinkronisasi lulus.\n";
}finally{foreach($saved as $key=>$value)$value===false?putenv($key):putenv($key.'='.$value);}
