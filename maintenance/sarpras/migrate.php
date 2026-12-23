<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Config is loaded without opening the SIMRS connection or changing process state.
$config=dirname(__DIR__,2).'/.env';
if(is_file($config))foreach(file($config,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line){$line=trim($line);if($line===''||$line[0]==='#'||!str_contains($line,'='))continue;[$k,$v]=explode('=',$line,2);if(getenv(trim($k))===false)putenv(trim($k).'='.trim(trim($v),"\"'"));}
require dirname(__DIR__,2).'/main_app/page/t_sarpras/app/bootstrap.php';
try{
    $apply=in_array('--apply',$argv,true);$db=db();$schema=file_get_contents(__DIR__.'/schema.sql');$missing=[];
    foreach(explode(';',$schema) as $statement){if(!trim($statement))continue;preg_match('/CREATE TABLE (\w+)/',$statement,$m);$exists=sql($db,'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$m[1]])->fetchColumn();if(!$exists){$missing[]=$m[1];if($apply)$db->exec($statement);}else{
        preg_match_all('/[,(]\s*([a-z_]+)\s+(?:BIGINT|INT|VARCHAR|ENUM|TINYINT|DECIMAL|DATETIME|TEXT|DATE)\b/i',$statement,$fields);
        $actual=sql($db,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$m[1]])->fetchAll(PDO::FETCH_COLUMN);
        if(array_diff($fields[1],$actual))throw new RuntimeException('Schema tabel '.$m[1].' tidak lengkap; periksa sebelum migrasi.');
    }}
    echo json_encode(['database'=>env('SARPRAS_DB_NAME','aptd_rspi'),'mode'=>$apply?'apply':'check','missing_tables'=>$missing,'simrs_writes'=>0],JSON_PRETTY_PRINT).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,'Migrasi gagal: '.$e->getMessage().PHP_EOL);exit(1);}
