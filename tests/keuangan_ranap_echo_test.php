<?php
// --fixtures uses only connection-local temporary tables. No production rows
// or schema are changed. --render-dir emits synthetic HTML for browser checks.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../main_app/page/t_non_klinis/keuangan/laporan_keuangan_ranap_helper.php';
$checks = 0;
function re_check($ok, $message) { global $checks; $checks++; if (!$ok) { throw new RuntimeException('FAIL: ' . $message); } }
function re_money($actual, $expected, $message) { re_check(abs((float)$actual - $expected) < .005, $message); }
set_error_handler(function ($severity,$message,$file,$line) { throw new ErrorException($message,0,$severity,$file,$line); });
class RanapEchoResult extends mysqli_result {
    private $rows;
    public function __construct(array $rows) { $this->rows=$rows; }
    public function fetch_assoc(): array|null|false { return array_shift($this->rows); }
    public function free(): void {}
}
class RanapEchoSchemaFixture extends mysqli {
    public $columns;
    public function __construct(array $columns) { $this->columns=$columns; }
    public function query(string $sql,int $result_mode=MYSQLI_STORE_RESULT): mysqli_result|bool {
        if($sql!=='SHOW COLUMNS FROM lap_keuangan_bpjs') { throw new LogicException('Fixture menolak DDL/SQL selain metadata.'); }
        return new RanapEchoResult($this->columns);
    }
}
class RanapEchoPrepareStatement extends mysqli_stmt {
    public function __construct() {}
    public function bind_param(string $types,mixed &...$vars): bool { return true; }
    public function execute(?array $params=null): bool { return true; }
    public function get_result(): mysqli_result|false { return new RanapEchoResult([]); }
    public function close(): bool { return true; }
}
class RanapEchoPrepareConnection extends mysqli {
    private $native; public $prepared=0;
    public function __construct($native) { $this->native=$native; }
    public function real_escape_string(string $value): string { return $this->native->real_escape_string($value); }
    public function query(string $sql,int $result_mode=MYSQLI_STORE_RESULT): mysqli_result|bool {
        if($sql==='SHOW COLUMNS FROM lap_keuangan_bpjs'){return $this->native->query($sql);}
        if(strpos($sql,'SET SESSION group_concat_max_len')===0){return true;}
        throw new LogicException('Persiapan query menolak perubahan data/skema.');
    }
    public function prepare(string $sql): mysqli_stmt|false {
        if(!preg_match('/^\s*SELECT\b/',$sql)){throw new LogicException('Hanya SELECT boleh dipersiapkan.');}
        $statement=$this->native->prepare($sql);$statement->close();$this->prepared++;
        // Do not execute the actual SELECT or load patient rows.
        return new RanapEchoPrepareStatement();
    }
}
$schemaRows=[];
foreach(['calc_spirometri','calc_echo','calc_total_biaya_laporan']as$field) {
    $schemaRows[]=['Field'=>$field,'Type'=>'decimal(16,2)','Null'=>'YES','Default'=>null];
}
$schemaDb=new RanapEchoSchemaFixture($schemaRows);
re_check(aptd_keu_ranap_echo_migrate($schemaDb)['ready'],'Skema cocok');
foreach(['type','null','default','position','anchor']as$case) {
    $bad=$schemaRows;
    if($case==='type'){$bad[1]['Type']='varchar(50)';}
    if($case==='null'){$bad[1]['Null']='NO';}
    if($case==='default'){$bad[1]['Default']='0.00';}
    if($case==='position'){$bad=[$bad[0],$bad[2],$bad[1]];}
    if($case==='anchor'){$bad=[$bad[2]];}
    try { aptd_keu_ranap_echo_migrate(new RanapEchoSchemaFixture($bad)); throw new LogicException('Skema tidak sesuai diterima'); }
    catch(RuntimeException $e) { re_check(true,'Skema invalid ditolak sebelum DDL'); }
}
foreach([0,null,100000]as$echo) {
    $cost=aptd_keu_ranap_sum_report_cost(['total_jasa_dokter'=>0,'bhp'=>17000,'echo'=>$echo]);
    re_money($cost,17000+(float)$echo,'Cost Echo dan NULL');
}
$native=null;$created=[];
try {
    if(in_array('--fixtures',$argv,true)) {
        require __DIR__.'/../config/koneksi.php';$native=$mysqli;
        $prepareDb=new RanapEchoPrepareConnection($native);
        re_check(aptd_keu_ranap_fetch_rows($prepareDb,'2026-12-01','2026-12-02')===[],'Query kalkulasi valid; tidak mengeksekusi SELECT pasien');
        re_check(aptd_keu_ranap_fetch_report_rows($prepareDb,'2026-12-01','2026-12-02','masuk',false)===[],'Query laporan kompatibel dengan skema sebelum migrasi');
        re_check($prepareDb->prepared===2,'Dua query utama berhasil dipersiapkan pada MariaDB');
        foreach(['rawat_inap_dr','rawat_inap_pr','rawat_inap_drpr']as$table) {
            $native->query("CREATE TEMPORARY TABLE `$table` (no_rawat VARCHAR(20),kd_jenis_prw VARCHAR(20),bhp DECIMAL(16,2) NULL)");$created[]=$table;
        }
        // A MariaDB temporary table cannot appear more than once per query;
        // identical master copies provide the same data to each UNION branch.
        foreach(range(0,2)as$i) {
            $table='ar195_master_'.$i;
            $native->query("CREATE TEMPORARY TABLE `$table` (kd_jenis_prw VARCHAR(20) PRIMARY KEY,nm_perawatan VARCHAR(100),bhp DECIMAL(16,2))");$created[]=$table;
            $native->query("INSERT INTO `$table` VALUES ('E1','Echo',999999),('E2','ECHO',999999),('E3','Echocardiography',999999),('EB','BHP Echo',999999),('EN','Echo NULL',999999),('G1','BHP Umum',7000),('G2','BHP Standar',7000),('N','Tindakan Lain',0)");
        }
        $native->query("INSERT INTO rawat_inap_dr VALUES ('E','E1',20000),('E','EB',5000),('E','EB',5000),('E','G1',10000),('OUTSIDE','E1',900000)");
        $native->query("INSERT INTO rawat_inap_pr VALUES ('E','E2',30000),('E','G2',0),('E','EN',NULL)");
        $native->query("INSERT INTO rawat_inap_drpr VALUES ('E','E3',40000),('E','EN',0),('N','N',70000)");
        $rewrite=function($sql){$index=0;return preg_replace_callback('/JOIN jns_perawatan_inap jpi/',function()use(&$index){return 'JOIN ar195_master_'.($index++).' jpi';},$sql);};
        $filter="SELECT 'E' AS no_rawat UNION ALL SELECT 'N' AS no_rawat";
        $echoRows=$native->query($rewrite(aptd_keu_ranap_echo_sql($filter)))->fetch_all(MYSQLI_ASSOC);
        $bhpRows=$native->query($rewrite(aptd_keu_ranap_bhp_sql($filter)))->fetch_all(MYSQLI_ASSOC);
        re_check(count($echoRows)===1&&$echoRows[0]['no_rawat']==='E','Hanya episode terpilih dan nama Echo');
        re_money($echoRows[0]['echo'],100000,'Tiga tabel, case-insensitive, transaksi berulang, NULL/zero tidak memakai master');
        re_money($bhpRows[0]['bhp'],17000,'BHP umum tidak menghitung BHP Echo lagi; fallback non-Echo tetap');
        $columns=['no_rawat VARCHAR(20) PRIMARY KEY','jum_claim DECIMAL(16,2) DEFAULT 0','jum_jdoperator DECIMAL(16,2) DEFAULT 0',
            'claim_actual DECIMAL(16,2) NULL','claim_history DECIMAL(16,2) NULL','claim_history_no_rawat VARCHAR(20) NULL','claim_history_diagnose_code VARCHAR(20) NULL'];
        foreach(aptd_keu_ranap_cache_columns()as$field=>$definition) { if($field!=='calc_echo'){$columns[]='`'.$field.'` '.$definition;} }
        $native->query('CREATE TEMPORARY TABLE lap_keuangan_bpjs ('.implode(',',$columns).') ENGINE=InnoDB');$created[]='lap_keuangan_bpjs';
        $native->query("INSERT INTO lap_keuangan_bpjs(no_rawat,calculated_at,calc_total_biaya_laporan) VALUES ('LEGACY','2026-11-01',123000)");
        $preflight=aptd_keu_ranap_echo_migrate($native);
        re_check(!$preflight['ready']&&!$preflight['applied'],'Preflight tidak menerapkan DDL');
        $loaded=$native->query('SELECT no_rawat'.aptd_keu_ranap_cache_select_sql($native).' FROM lap_keuangan_bpjs manual')->fetch_assoc();
        re_money($loaded['echo'],0,'Laporan tetap terbaca sebelum kolom ada');
        re_money($loaded['total_biaya_laporan'],123000,'Snapshot lama tidak dihitung ulang saat load');
        try { aptd_keu_ranap_store_calculation($native,['no_rawat'=>'E','echo'=>100000]); throw new LogicException('Write Echo sebelum migrasi diterima'); }
        catch(RuntimeException $e){re_check(strpos($e->getMessage(),'AR-195')!==false,'Write Echo sebelum migrasi ditolak');}
        re_check((int)$native->query('SELECT COUNT(*) AS n FROM lap_keuangan_bpjs')->fetch_assoc()['n']===1,'Tidak ada partial write sebelum migrasi');
        $plain=array_merge(array_fill_keys(array_keys(aptd_keu_ranap_cache_map()),0),['no_rawat'=>'PLAIN','claim_actual'=>0,'claim_history'=>0]);
        aptd_keu_ranap_store_calculation($native,$plain);
        re_check((int)$native->query("SELECT COUNT(*) AS n FROM lap_keuangan_bpjs WHERE no_rawat='PLAIN'")->fetch_assoc()['n']===1,'Kalkulasi tanpa Echo tetap bisa disimpan sebelum migrasi');
        $migration=aptd_keu_ranap_echo_migrate($native,true);
        re_check($migration['ready']&&$migration['applied'],'Migrasi diterapkan pada temporary table');
        re_check(!aptd_keu_ranap_echo_migrate($native,true)['applied'],'Migrasi idempoten');
        $loaded=$native->query('SELECT no_rawat'.aptd_keu_ranap_cache_select_sql($native).' FROM lap_keuangan_bpjs manual')->fetch_assoc();
        re_money($loaded['echo'],0,'Kolom NULL lama dibaca nol');
        re_check($native->query("SELECT calc_echo FROM lap_keuangan_bpjs WHERE no_rawat='LEGACY'")->fetch_assoc()['calc_echo']===null,'Migrasi mempertahankan NULL pada data lama');
        $cacheRow=array_fill_keys(array_keys(aptd_keu_ranap_cache_map()),0);
        $cacheRow=array_merge($cacheRow,['no_rawat'=>'E','claim'=>1000000,'bhp'=>17000,'echo'=>100000]);
        foreach([100000,125000]as$amount) {
            $cacheRow['echo']=$amount;$cacheRow['total_biaya_laporan']=aptd_keu_ranap_sum_report_cost($cacheRow);$cacheRow['margin']=$cacheRow['claim']-$cacheRow['total_biaya_laporan'];
            aptd_keu_ranap_store_calculation($native,$cacheRow);
            $stored=$native->query("SELECT * FROM lap_keuangan_bpjs WHERE no_rawat='E'")->fetch_assoc();
            re_money($stored['calc_echo'],$amount,'Hitung/Hitung Ulang menyimpan Echo');
            re_money($stored['calc_total_biaya_laporan'],17000+$amount,'Cost tersimpan sekali');
            re_money($stored['calc_margin'],1000000-17000-$amount,'Margin tersimpan');
        }
    }
}finally{if($native){foreach(array_reverse($created)as$table){$native->query("DROP TEMPORARY TABLE `$table`");}}}

// Actual view and SpreadsheetML rendering, using synthetic already-loaded data.
$viewFile=__DIR__.'/../main_app/page/t_non_klinis/keuangan/laporan_keuangan_ranap.php';
$exportFile=__DIR__.'/../main_app/page/t_non_klinis/keuangan/export_laporan_keuangan_ranap.php';
$viewSource=file_get_contents($viewFile);$exportSource=file_get_contents($exportFile);
preg_match_all('/\$row\[\x27([^\x27]+)\x27\]/',$viewSource.$exportSource,$fields);
$row=array_merge(array_fill_keys(array_unique($fields[1]),''),array_fill_keys(array_keys(aptd_keu_ranap_cache_map()),0),[
    'no_rawat'=>'E','no_rkm_medis'=>'000001','nama_pasien_umur'=>'Pasien Uji','claim'=>1000000,'claim_actual'=>1000000,'claim_history'=>0,
    'claim_source_label'=>'Aktual','has_hitung'=>1,'bhp'=>17000,'echo'=>100000,'total_biaya_laporan'=>117000,'margin'=>883000,
    'tanggal_masuk'=>'2026-12-01','tanggal_keluar'=>'2026-12-02','lama_dirawat'=>1,
]);
$legacy=array_merge($row,['no_rawat'=>'LEGACY','echo'=>null,'total_biaya_laporan'=>17000,'margin'=>983000]);
$pending=array_merge($row,['no_rawat'=>'PENDING','has_hitung'=>0,'echo'=>0,'total_biaya_laporan'=>0,'margin'=>0]);
$rows=[$row,$legacy,$pending];$filterBy='masuk';$startDate='2026-12-01';
$start=strpos($exportSource,'function aptd_keu_ranap_export_xml(');$end=strrpos($exportSource,"\nexit;");
ob_start();try{eval(substr($exportSource,$start,$end-$start));$xml=ob_get_contents();}finally{ob_end_clean();}
$doc=new DOMDocument();re_check($doc->loadXML($xml),'Excel XML valid');$xp=new DOMXPath($doc);$xp->registerNamespace('ss','urn:schemas-microsoft-com:office:spreadsheet');
$xmlRows=$xp->query('//ss:Table/ss:Row');$headers=[];foreach($xp->query('ss:Cell/ss:Data',$xmlRows->item(0))as$cell){$headers[]=$cell->textContent;}
$echoIndex=array_search('Echo',$headers,true);
re_check(count($headers)===62&&$headers[$echoIndex-1]==='Spirometri'&&$headers[$echoIndex+1]==='TOTAL','Urutan dan 62 kolom Excel');
foreach([1,2,3]as$index){re_check($xp->query('ss:Cell',$xmlRows->item($index))->length===62,'Jumlah cell Excel konsisten');}
foreach(['Echo'=>100000,'TOTAL'=>117000,'MARGIN'=>883000]as$label=>$expected){$i=array_search($label,$headers,true);re_money($xp->query('ss:Data',$xp->query('ss:Cell',$xmlRows->item(1))->item($i))->item(0)->textContent,$expected,'Angka Excel '.$label);}
re_money($xp->query('ss:Data',$xp->query('ss:Cell',$xmlRows->item(2))->item($echoIndex))->item(0)->textContent,0,'NULL lama di Excel aman');
eval('namespace Ar195View; function aptd_keu_ranap_fetch_report_rows($db,$start,$end,$filter){return $GLOBALS["ar195_view_rows"];}');
$viewSource=str_replace('__DIR__',var_export(realpath(dirname($viewFile)),true),$viewSource);
$render=function($fixtureRows)use($viewSource){
    $GLOBALS['ar195_view_rows']=$fixtureRows;$mysqli=null;$_GET=['start_date'=>'2026-12-01','end_date'=>'2026-12-02'];$_POST=[];$_SESSION=['level'=>'admin'];
    ob_start();try{eval('namespace Ar195View; ?>'.$viewSource);return ob_get_contents();}finally{ob_end_clean();}
};
$html=$render($rows);$viewDoc=new DOMDocument();$old=libxml_use_internal_errors(true);$viewDoc->loadHTML('<?xml encoding="utf-8"?>'.$html);libxml_clear_errors();libxml_use_internal_errors($old);$vx=new DOMXPath($viewDoc);
re_check($vx->query('//table[@id="table4"]/colgroup/col')->length===62,'Colgroup web 62 kolom');
$echoHeader=$vx->query('//table[@id="table4"]/thead/tr/th[text()="Echo"]')->item(0);
re_check($echoHeader!==null&&$echoHeader->nextSibling!==null,'Header Echo tersedia');
foreach($vx->query('//table[@id="table4"]/tbody/tr')as$index=>$tr){
    $cells=$vx->query('td',$tr);re_check($cells->length===62,'62 cell web pada data baru/lama/belum dihitung');
    if($index<2){re_check(trim($cells->item($echoIndex)->textContent)===($index===0?'100.000':'0'),'Nilai Echo web sesuai Excel');}
}
$emptyHtml=$render([]);re_check(strpos($emptyHtml,'colspan="62"')!==false,'Hasil kosong mencakup 62 kolom');
$dirArg=array_search('--render-dir',$argv,true);
if($dirArg!==false&&isset($argv[$dirArg+1])){
    $dir=$argv[$dirArg+1];if(!is_dir($dir)){throw new RuntimeException('Direktori render harus sudah ada.');}
    $assets='file:///'.str_replace('\\','/',realpath(__DIR__.'/../assets/assets-admin')).'/';
    $head='<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="'.$assets.'css/bootstrap.min.css"><link rel="stylesheet" href="'.$assets.'css/dataTables.bootstrap4.min.css"><script src="'.$assets.'js/jquery-3.4.1.js"></script><script src="'.$assets.'js/jquery.dataTables.min.js"></script><script src="'.$assets.'js/dataTables.bootstrap4.min.js"></script></head><body style="padding:16px">';
    file_put_contents($dir.'/ar195-view.html',$head.$html.'</body></html>');
}
restore_error_handler();echo 'PASS '.$checks.' pemeriksaan AR-195'.($native?'; SQL dan migrasi hanya pada temporary tables.':'; offline tanpa koneksi database.').PHP_EOL;
