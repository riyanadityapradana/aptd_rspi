<?php
// --fixtures executes the treatment SQL and cache upsert against connection-local
// TEMPORARY tables. Without that flag, no database connection is opened.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../main_app/page/t_non_klinis/keuangan/laporan_keuangan_ralan_helper.php';
$checks = 0;
function echo_check($condition, $message) {
    global $checks; $checks++;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
}
function echo_money($actual, $expected, $message) { echo_check(abs((float)$actual - $expected) < .005, $message); }
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
$facts = ['specialist_name'=>'Jantung', 'poli_name'=>'Poli Jantung', 'kd_poli'=>'JANT', 'has_poli'=>1,
    'has_other_treatment'=>1, 'has_echo'=>1, 'poli_doctor_fee'=>50000];
foreach ([0, 100000, 375000, 1000000, 1234567.89] as $claim) {
    foreach ([[], ['has_poli'=>0], ['has_injection'=>1], ['has_nebulizer'=>1]] as $extra) {
        $fee = aptd_keu_ralan_calculate_doctor_fee($claim, array_merge($facts,$extra));
        echo_money($fee['jd_prosedur'],150000,'Tarif tetap tidak mengikuti klaim');
        echo_money($fee['jd_pemeriksaan'],0,'Echo tidak menggandakan pemeriksaan');
        echo_check($fee['jd_rule']==='Poliklinik dengan Tindakan Echo (tarif tetap)','Keterangan Echo');
    }
}
foreach ([
    ['poli_name'=>'Poli Umum','has_general_poli_exam'=>1,'general_poli_doctor_fee'=>25000],
    ['has_physiotherapy'=>1], ['has_hd'=>1], ['has_operation'=>1],
    ['has_operation'=>1,'operation_has_phaco'=>1],
    ['has_operation'=>1,'kd_poli'=>'U0073'],
    ['has_operation'=>1,'operation_has_partus_kuret'=>1],
] as $override) {
    $withEcho=aptd_keu_ralan_calculate_doctor_fee(1000000,array_merge($facts,$override));
    $withoutEcho=aptd_keu_ralan_calculate_doctor_fee(1000000,array_merge($facts,$override,['has_echo'=>0]));
    echo_check($withEcho===$withoutEcho,'Prioritas rule lama tidak terpengaruh');
}
$regular=aptd_keu_ralan_calculate_doctor_fee(1000000,array_merge($facts,['has_echo'=>0]));
echo_money($regular['jd_prosedur'],400000,'Tindakan non-Echo tetap 40%');
$exam=aptd_keu_ralan_calculate_doctor_fee(1000000,array_merge($facts,['has_echo'=>0,'has_other_treatment'=>0]));
echo_money($exam['jd_pemeriksaan'],50000,'Pemeriksaan biasa tetap memakai tarif tindakan');
echo_money($exam['jd_prosedur'],0,'Pemeriksaan biasa tanpa JD prosedur');

$cardiologyFacts = array_merge($facts, ['kd_sps' => 'S0015', 'cardiology_exam_fee' => 42000.25]);
foreach ([[], ['has_injection' => 1], ['has_operation' => 1, 'operation_has_phaco' => 1],
    ['has_physiotherapy' => 1], ['has_hd' => 1], ['poli_name' => 'Poli Umum']] as $extra) {
    $fee = aptd_keu_ralan_calculate_doctor_fee(1000000, array_merge($cardiologyFacts, $extra, ['has_echo' => 0]));
    echo_money($fee['jd_pemeriksaan'], 42000.25, 'S0015 tanpa Echo memakai tarif satu pemeriksaan');
    echo_money($fee['jd_prosedur'], 0, 'Tindakan non-Echo tidak menjadi JD prosedur S0015');
    echo_money($fee['jd_hd'], 0, 'Tanpa Echo, JD utama S0015 tetap pemeriksaan');
}
$cardiologyEcho = aptd_keu_ralan_calculate_doctor_fee(1000000, $cardiologyFacts);
echo_money($cardiologyEcho['jd_prosedur'], 150000, 'S0015 dengan Echo memakai tarif tetap yang berlaku');
echo_money($cardiologyEcho['jd_pemeriksaan'], 0, 'S0015 dengan Echo tidak menambah JD pemeriksaan');
$cardiologyNoExam = aptd_keu_ralan_calculate_doctor_fee(1000000, array_merge($cardiologyFacts, ['has_echo' => 0, 'cardiology_exam_fee' => null]));
echo_money($cardiologyNoExam['jd_pemeriksaan'], 0, 'Tanpa pemeriksaan tidak mengambil tarif master');
echo_check(strpos($cardiologyNoExam['jd_rule'], 'tidak ditemukan') !== false, 'Keterangan jika pemeriksaan tidak ditemukan');

class EchoFixtureResult extends mysqli_result {
    private $items;
    public function __construct(array $items=[]) { $this->items=$items; }
    public function fetch_assoc(): array|null|false { return array_shift($this->items); }
    public function free(): void {}
}
class EchoFixtureStatement extends mysqli_stmt {
    private $db; private $sql; private $values=[];
    public function __construct($db,$sql) { $this->db=$db;$this->sql=$sql; }
    public function bind_param(string $types,mixed &...$vars): bool { $this->values=&$vars;return true; }
    public function execute(?array $params=null): bool {
        preg_match('/^INSERT INTO lap_keuangan_bpjs_ralan \(([^)]+)\)/',$this->sql,$m);
        $columns=array_map('trim',explode(',',$m[1]));
        $cache=array_combine($columns,$this->values);
        $this->db->cache[$cache['no_rawat']]=$cache;
        return true;
    }
    public function close(): bool { return true; }
}
class EchoFixtureConnection extends mysqli {
    public $native; public $cache=[];
    public function __construct($native=null) { $this->native=$native; }
    public function real_escape_string(string $string): string { return $this->native ? $this->native->real_escape_string($string) : str_replace("'","''",$string); }
    public function query(string $query,int $result_mode=MYSQLI_STORE_RESULT): mysqli_result|bool {
        if(strpos($query,'SHOW COLUMNS FROM `lap_keuangan_bpjs_ralan`')===0) {
            if($this->native) { return $this->native->query($query); }
            $definition=aptd_keu_ralan_schema_definition('lap_keuangan_bpjs_ralan');$rows=[];
            foreach($definition['columns']as$column=>$sql) { $rows[]=['Field'=>$column,'Key'=>$column==='no_rawat'?'PRI':'','Type'=>$column==='calc_biaya_echo'?'decimal(16,2)':'','Null'=>'YES','Default'=>null]; }
            return new EchoFixtureResult($rows);
        }
        if(preg_match('/^\s*SELECT (treatments|echo_transactions|t)\.no_rawat/',$query)) {
            if(!$this->native) { throw new LogicException('SQL fixtures require --fixtures'); }
            return $this->native->query($query);
        }
        // Unchanged ancillary queries have empty data in this focused fixture.
        if(preg_match('/^\s*SELECT\b/',$query)) { return new EchoFixtureResult(); }
        throw new LogicException('SQL di luar ruang lingkup fixture.');
    }
    public function prepare(string $query): mysqli_stmt|false {
        if(strpos($query,'INSERT INTO lap_keuangan_bpjs_ralan (')!==0) { throw new LogicException('Fixture hanya menerima upsert kalkulasi.'); }
        return $this->native ? $this->native->prepare($query) : new EchoFixtureStatement($this,$query);
    }
}
function echo_row($id='ECHO-DR') {
    return ['no_rawat'=>$id,'nm_sps'=>'Jantung','nm_poli'=>'Poli Jantung','kd_poli'=>'JANT',
        'claim_used'=>1000000,'claim_actual'=>1000000,'claim_history'=>0,'claim_source'=>'Aktual',
        'klaim_apotek_online'=>0,'total_tagihan'=>0,'no_sep'=>'','claim_history_no_rawat'=>'','target_diagnosis_code'=>'I00'];
}
$native=null; $created=[];
try {
    if(in_array('--fixtures',$argv,true)) {
        require __DIR__.'/../config/koneksi.php';$native=$mysqli;
        $doctorFields = ', kd_dokter VARCHAR(20), tgl_perawatan DATE, jam_rawat TIME, tarif_tindakandr DECIMAL(16,2)';
        $definitions=[
            'reg_periksa'=>'no_rawat VARCHAR(20) PRIMARY KEY, kd_dokter VARCHAR(20)',
            'rawat_jl_dr'=>'no_rawat VARCHAR(20), kd_jenis_prw VARCHAR(20), bhp DECIMAL(16,2) DEFAULT 0' . $doctorFields,
            'rawat_jl_pr'=>'no_rawat VARCHAR(20), kd_jenis_prw VARCHAR(20), bhp DECIMAL(16,2) DEFAULT 0',
            'rawat_jl_drpr'=>'no_rawat VARCHAR(20), kd_jenis_prw VARCHAR(20), bhp DECIMAL(16,2) DEFAULT 0' . $doctorFields,
            'jns_perawatan'=>'kd_jenis_prw VARCHAR(20) PRIMARY KEY,nm_perawatan VARCHAR(100),tarif_tindakandr DECIMAL(16,2) DEFAULT 0,bhp DECIMAL(16,2) DEFAULT 0,total_byrdrpr DECIMAL(16,2) DEFAULT 0,material DECIMAL(16,2) DEFAULT 0',
        ];
        foreach($definitions as$table=>$columns) { $native->query("CREATE TEMPORARY TABLE `$table` ($columns) ENGINE=InnoDB");$created[]=$table; }
        $native->query(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',aptd_keu_ralan_schema_create_sql('lap_keuangan_bpjs_ralan')));$created[]='lap_keuangan_bpjs_ralan';
        $native->query("INSERT INTO jns_perawatan(kd_jenis_prw,nm_perawatan,tarif_tindakandr) VALUES ('E1','Echo',0),('E2','ECHO',0),('E3','Echocardiography',0),('ADM','Administrasi Echo',0),('EXAM','Pemeriksaan Poliklinik',50000),('OTHER','Tindakan Lain',0),('PHYS','FISIOTERAPHY',0),('HD','Hemodialisa',0),('INJ','Inj. Obat',0)");
        $native->query("INSERT INTO rawat_jl_dr (no_rawat,kd_jenis_prw) VALUES ('ECHO-DR','E1'),('ADMIN','ADM'),('MULTI','E1'),('MULTI','E1'),('REGULAR','EXAM'),('REGULAR','OTHER'),('PHYS','E1'),('PHYS','PHYS'),('HD','E1'),('HD','HD'),('GENERAL','E1'),('ADMIN-EXAM','ADM'),('ADMIN-EXAM','EXAM'),('ECHO-INJ','E1'),('ECHO-INJ','INJ')");
        $native->query("INSERT INTO rawat_jl_pr (no_rawat,kd_jenis_prw) VALUES ('ECHO-PR','E2'),('MULTI','E2')");
        $native->query("INSERT INTO rawat_jl_drpr (no_rawat,kd_jenis_prw) VALUES ('ECHO-DRPR','E3'),('MULTI','E3')");
        $rows=[];foreach(['ECHO-DR','ECHO-PR','ECHO-DRPR','MULTI','ADMIN','ADMIN-EXAM','REGULAR','PHYS','HD','GENERAL','ECHO-INJ','EMPTY']as$id) { $rows[]=array_merge(echo_row($id),$id==='GENERAL'?['nm_poli'=>'Poli Umum']:[]); }
        $db=new EchoFixtureConnection($native);aptd_keu_ralan_apply_doctor_fees($db,$rows);$byId=array_column($rows,null,'no_rawat');
        foreach(['ECHO-DR','ECHO-PR','ECHO-DRPR','MULTI','ECHO-INJ']as$id) {
            echo_money($byId[$id]['jd_prosedur'],150000,'Deteksi SQL dan mapping '.$id);
            echo_check($byId[$id]['jd_rule']==='Poliklinik dengan Tindakan Echo (tarif tetap)','Rule SQL '.$id);
            echo_money($byId[$id]['total'],310000,'Total SQL '.$id);echo_money($byId[$id]['margin'],690000,'Margin SQL '.$id);
        }
        echo_money($byId['ADMIN']['jd_prosedur'],0,'Administrasi Echo dikecualikan');
        echo_money($byId['ADMIN-EXAM']['jd_prosedur'],0,'Administrasi tidak menjadi Echo/other treatment');
        echo_money($byId['ADMIN-EXAM']['jd_pemeriksaan'],50000,'Pemeriksaan dengan administrasi tetap normal');
        echo_money($byId['REGULAR']['jd_prosedur'],400000,'Query non-Echo tetap 40%');
        echo_money($byId['PHYS']['jd_prosedur'],65000,'Prioritas fisioterapi pada query');
        echo_money($byId['HD']['jd_hd'],210000,'Prioritas HD pada query');
        echo_money($byId['HD']['jd_prosedur'],0,'HD tidak ditambah tarif Echo');
        echo_money($byId['GENERAL']['jd_prosedur'],0,'Prioritas Poli Umum pada query');
        echo_money($byId['EMPTY']['jd_prosedur'],0,'Tidak ada tindakan tetap nol');
        $row=$byId['ECHO-DR'];

        $native->query("INSERT INTO jns_perawatan(kd_jenis_prw,nm_perawatan,tarif_tindakandr)
            VALUES ('CARD-EXAM','PEMERIKSAAN Jantung',99000)");
        $native->query("INSERT INTO reg_periksa VALUES ('CARD-FIRST','D-CARD'),('CARD-DR','D-CARD'),('CARD-ZERO','D-CARD'),
            ('CARD-NONE','D-CARD'),('CARD-ECHO','D-CARD'),('OUTSIDE','D-CARD')");
        $native->query("INSERT INTO rawat_jl_dr (no_rawat,kd_jenis_prw,kd_dokter,tgl_perawatan,jam_rawat,tarif_tindakandr)
            VALUES ('CARD-FIRST','CARD-EXAM','D-OTHER','2026-12-01','07:00:00',79000),
                   ('CARD-FIRST','CARD-EXAM','D-CARD','2026-12-01','09:00:00',59000),
                   ('CARD-FIRST','OTHER','D-CARD','2026-12-01','06:00:00',90000),
                   ('CARD-DR','CARD-EXAM','D-CARD','2026-12-01','07:00:00',36000),
                   ('CARD-ZERO','CARD-EXAM','D-CARD','2026-12-01','07:00:00',0),
                   ('CARD-ZERO','CARD-EXAM','D-CARD','2026-12-01','09:00:00',85000),
                   ('CARD-ECHO','CARD-EXAM','D-CARD','2026-12-01','08:00:00',42000),
                   ('OUTSIDE','CARD-EXAM','D-CARD','2026-12-01','08:00:00',57000)");
        $native->query("INSERT INTO rawat_jl_drpr (no_rawat,kd_jenis_prw,kd_dokter,tgl_perawatan,jam_rawat,tarif_tindakandr)
            VALUES ('CARD-FIRST','CARD-EXAM','D-CARD','2026-12-01','08:00:00',42000.25),
                   ('CARD-DR','CARD-EXAM','D-CARD','2026-12-01','07:00:00',65000)");
        $native->query("INSERT INTO rawat_jl_pr (no_rawat,kd_jenis_prw) VALUES ('CARD-NONE','CARD-EXAM'),('CARD-ECHO','E2')");

        $cardCases = ['CARD-FIRST' => 42000.25, 'CARD-DR' => 36000, 'CARD-ZERO' => 0, 'CARD-NONE' => 0];
        $cardRows = [];
        foreach (array_merge(array_keys($cardCases), ['CARD-ECHO']) as $id) {
            $cardRows[] = array_merge(echo_row($id), [
                'kd_sps' => 'S0015',
                'nm_sps' => $id === 'CARD-DR' ? '' : 'Jantung',
            ]);
        }
        aptd_keu_ralan_apply_doctor_fees($db, $cardRows);
        $cardRows = array_column($cardRows, null, 'no_rawat');
        foreach ($cardCases as $id => $expected) {
            echo_money($cardRows[$id]['jd_pemeriksaan'], $expected, 'Tarif transaksi pemeriksaan: ' . $id);
            echo_money($cardRows[$id]['jd_prosedur'], 0, 'JD prosedur nol: ' . $id);
        }
        echo_money($cardRows['CARD-ECHO']['jd_prosedur'], 150000, 'Echo petugas tetap terdeteksi pada S0015');
        $cardRow = $cardRows['CARD-FIRST'];
    } else {
        $db=new EchoFixtureConnection();$row=array_merge(echo_row(),aptd_keu_ralan_calculate_doctor_fee(1000000,$facts));
        $row['total']=aptd_keu_ralan_expense_total($row);$row['margin']=$row['claim_used']-$row['total'];
        $cardRow = array_merge(echo_row('CARD-FIRST'), aptd_keu_ralan_calculate_doctor_fee(1000000, array_merge($cardiologyFacts, ['has_echo' => 0])));
        $cardRow['total'] = aptd_keu_ralan_expense_total($cardRow);
        $cardRow['margin'] = $cardRow['claim_used'] - $cardRow['total'];
    }
    // Save an old amount first, then verify Hitung Ulang replaces it through the same upsert.
    foreach([400000,150000]as$fee) {
        $saved=array_merge($row,['jd_prosedur'=>$fee]);$saved['total']=aptd_keu_ralan_expense_total($saved);$saved['margin']=$saved['claim_used']-$saved['total'];
        $result=aptd_keu_ralan_store_calculation($db,$saved,'fixture');echo_check($result['success'],'Simpan kalkulasi');
        $cache=$native?$native->query("SELECT * FROM lap_keuangan_bpjs_ralan WHERE no_rawat='ECHO-DR'")->fetch_assoc():$db->cache['ECHO-DR'];
        echo_money($cache['calc_jd_prosedur'],$fee,'JD prosedur tersimpan/ditimpa');
        echo_money($cache['calc_total'],$saved['total'],'Total tersimpan');echo_money($cache['calc_margin'],$saved['margin'],'Margin tersimpan');
        echo_check($cache['rule_jd']==='Poliklinik dengan Tindakan Echo (tarif tetap)','Rule tersimpan');
    }
    $summary=aptd_keu_ralan_summary([$row]);echo_money($summary['total_jasa_dokter'],150000,'Ringkasan jasa dokter');echo_money($summary['total_margin'],690000,'Ringkasan margin');
    if($native) {
        $sum=$native->query('SELECT SUM(calc_jd_prosedur) AS jd, SUM(calc_margin) AS margin FROM lap_keuangan_bpjs_ralan')->fetch_assoc();
        echo_money($sum['jd'],150000,'Summary cache jasa dokter');echo_money($sum['margin'],690000,'Summary cache margin');
    }
    $summary=aptd_keu_ralan_summary([$row]);
    echo_money($summary['total_jasa_dokter'],150000,'Ringkasan JD mencakup tarif Echo');
    echo_money($summary['total_margin'],690000,'Ringkasan margin sesuai tarif Echo');
    $oldCard = array_merge($cardRow, ['jd_pemeriksaan' => 0, 'jd_prosedur' => 400000, 'total' => 560000, 'margin' => 440000]);
    echo_check(aptd_keu_ralan_store_calculation($db, $oldCard, 'fixture')['success'], 'Simpan snapshot lama S0015');
    echo_check(aptd_keu_ralan_store_calculation($db, $cardRow, 'fixture')['success'], 'Hitung Ulang S0015 tersimpan');
    $storedCard = $native
        ? $native->query("SELECT * FROM lap_keuangan_bpjs_ralan WHERE no_rawat='CARD-FIRST'")->fetch_assoc()
        : $db->cache['CARD-FIRST'];
    echo_money($storedCard['calc_jd_pemeriksaan'], 42000.25, 'Snapshot JD pemeriksaan S0015');
    echo_money($storedCard['calc_jd_prosedur'], 0, 'Snapshot prosedur lama ditimpa');
    echo_money($storedCard['calc_total'], 202000.25, 'Total biaya S0015');
    echo_money($storedCard['calc_margin'], 797999.75, 'Margin S0015');
    if(!class_exists('ZipArchive')) { throw new RuntimeException('Jalankan PHP CLI dengan -d extension=zip untuk verifikasi XLSX.'); }
    $ref=new ReflectionFunction('aptd_keu_ralan_build_xlsx');$source=file($ref->getFileName());$body=implode('',array_slice($source,$ref->getStartLine()-1,$ref->getEndLine()-$ref->getStartLine()+1));
    preg_match_all('/\$row\[\x27([^\x27]+)\x27\]/',$body,$fields);
    $row=array_merge(array_fill_keys(array_unique($fields[1]),''),$row,['claim_selected_raw'=>0,'claim_selected_source'=>'','stored_claim_history'=>0,'stored_claim_history_no_rawat'=>'','claim_history_no_rawat'=>'','no_rkm_medis'=>'000001','nm_pasien'=>'Pasien Uji','nm_dokter'=>'Dokter Uji','tgl_registrasi'=>'2026-12-01','has_hitung'=>1]);
    $cardRow = array_merge($row, $cardRow);
    $xlsx=aptd_keu_ralan_build_xlsx([$row, $cardRow],'2026-12-01','2026-12-01','Poli Jantung');$path=tempnam(sys_get_temp_dir(),'echo-');
    try {
        file_put_contents($path,$xlsx);$zip=new ZipArchive();echo_check($zip->open($path)===true,'XLSX valid');$xml=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();
        $doc=new DOMDocument();echo_check($doc->loadXML($xml),'XML worksheet valid');$xpath=new DOMXPath($doc);$xpath->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach(['Q6'=>150000,'AN6'=>0,'AO6'=>310000,'AP6'=>690000]as$cell=>$expected) { echo_money($xpath->evaluate('string(//s:c[@r="'.$cell.'"]/s:v)'),$expected,'Nilai Excel '.$cell); }
        foreach (['P7' => 42000.25, 'Q7' => 0, 'AO7' => 202000.25, 'AP7' => 797999.75] as $cell => $expected) {
            echo_money($xpath->evaluate('string(//s:c[@r="' . $cell . '"]/s:v)'), $expected, 'Nilai Excel S0015 ' . $cell);
        }
    }finally{unlink($path);}
}finally {
    if($native){foreach(array_reverse($created)as$table){$native->query("DROP TEMPORARY TABLE `$table`");}}
    restore_error_handler();
}
echo 'PASS '.$checks.' pemeriksaan AR-194/AR-200; '.($native?'SQL dan cache memakai temporary tables saja.':'offline, tanpa koneksi database.').PHP_EOL;
