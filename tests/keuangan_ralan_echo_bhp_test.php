<?php
// Offline by default. --fixtures uses connection-local TEMPORARY tables only.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../main_app/page/t_non_klinis/keuangan/laporan_keuangan_ralan_helper.php';
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
$checks = 0;
function bhpEchoCheck($condition, $message) {
    global $checks; $checks++;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
}
function bhpEchoMoney($actual, $expected, $message) { bhpEchoCheck(abs((float) $actual - $expected) < .005, $message); }
class BhpEchoResult extends mysqli_result {
    private $rows;
    public function __construct(array $rows = []) { $this->rows = $rows; }
    public function fetch_assoc(): array|null|false { return array_shift($this->rows); }
    public function free(): void {}
}
class BhpEchoStatement extends mysqli_stmt {
    private $db; private $sql; private $values = [];
    public function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    public function bind_param(string $types, mixed &...$vars): bool { $this->values = &$vars; return true; }
    public function execute(?array $params = null): bool {
        preg_match('/^INSERT INTO lap_keuangan_bpjs_ralan \(([^)]+)\)/', $this->sql, $m);
        $row = array_combine(array_map('trim', explode(',', $m[1])), $this->values);
        $this->db->cache[$row['no_rawat']] = $row;
        return true;
    }
    public function close(): bool { return true; }
}
function bhpEchoMetadata() {
    $rows = [];
    foreach (aptd_keu_ralan_schema_definition('lap_keuangan_bpjs_ralan')['columns'] as $column => $sql) {
        $rows[] = ['Field' => $column, 'Key' => $column === 'no_rawat' ? 'PRI' : '',
            'Type' => $column === 'calc_biaya_echo' ? 'decimal(16,2)' : 'text', 'Null' => 'YES', 'Default' => null];
    }
    return $rows;
}
class BhpEchoConnection extends mysqli {
    public $native; public $cache = []; public $metadata; public $writes = 0;
    public function __construct($native = null) { $this->native = $native; $this->metadata = bhpEchoMetadata(); }
    public function real_escape_string(string $string): string { return $this->native ? $this->native->real_escape_string($string) : str_replace("'", "''", $string); }
    public function query(string $sql, int $result_mode = MYSQLI_STORE_RESULT): mysqli_result|bool {
        if (strpos($sql, 'SHOW COLUMNS FROM `') === 0) {
            if ($this->native) { return $this->native->query($sql); }
            if (strpos($sql, 'klaim_apotek_online_manual') !== false) {
                return new BhpEchoResult([['Field' => 'no_sep', 'Key' => 'PRI'], ['Field' => 'nominal_klaim'], ['Field' => 'tanggal_input'], ['Field' => 'user_input']]);
            }
            return new BhpEchoResult($this->metadata);
        }
        if (preg_match('/^\s*SELECT (treatments|echo_transactions)\.no_rawat/', $sql) && $this->native) {
            return $this->native->query($sql);
        }
        // Ancillary components are deliberately empty in these focused fixtures.
        if (preg_match('/^\s*SELECT\b/', $sql)) { return new BhpEchoResult(); }
        throw new LogicException('Unexpected fixture SQL');
    }
    public function prepare(string $sql): mysqli_stmt|false {
        if (strpos($sql, 'INSERT INTO lap_keuangan_bpjs_ralan (') !== 0) { throw new LogicException('Unexpected fixture write'); }
        $this->writes++;
        return $this->native ? $this->native->prepare($sql) : new BhpEchoStatement($this, $sql);
    }
}
function bhpEchoRow($id = 'MULTI') {
    $row = [];
    foreach (aptd_keu_ralan_cache_fields() as $key => $field) { $row[$key] = $field['default']; }
    return array_merge($row, ['no_rawat' => $id, 'nm_sps' => 'Jantung', 'nm_poli' => 'Poli Jantung', 'kd_poli' => 'JANT',
        'claim_used' => 1000000, 'claim_actual' => 1000000, 'claim_history' => 0, 'claim_source' => 'Aktual', 'total_tagihan' => 0,
        'klaim_apotek_online' => 20000, 'no_sep' => '', 'claim_history_no_rawat' => '', 'claim_history_match_source' => '',
        'target_diagnosis_code' => 'I00', 'target_diagnosis_source' => 'Aktual', 'claim_selected_raw' => 0,
        'no_rkm_medis' => '000001', 'nm_pasien' => 'Pasien Uji', 'nm_dokter' => 'Dokter Uji', 'tgl_registrasi' => '2026-12-04',
        'status_periksa' => 'Sudah', 'status_bayar' => 'Sudah Bayar', 'jenis_bayar' => 'BPJS', 'has_hitung' => 1, 'calculation_stale' => 0]);
}
$fee = aptd_keu_ralan_calculate_doctor_fee(1000000, ['specialist_name' => 'Jantung', 'has_echo' => 1, 'echo_cost' => 100000.25]);
bhpEchoMoney($fee['biaya_echo'], 100000.25, 'Echo mapped from transaction facts');
bhpEchoMoney($fee['biaya_bhp'], 10000, 'Fixed specialist BHP unchanged, no Echo duplication');
bhpEchoMoney($fee['jd_prosedur'], 150000, 'AR-194 JD unchanged');
bhpEchoMoney(aptd_keu_ralan_expense_total($fee), 410000.25, 'Echo counted once in total');
$noEcho = aptd_keu_ralan_calculate_doctor_fee(1000000, []);
bhpEchoMoney($noEcho['biaya_echo'], 0, 'No Echo defaults to zero');
bhpEchoMoney(aptd_keu_ralan_expense_total(['biaya_echo' => -500]), -500, 'Signed transaction corrections retained');

// Schema validation and migration plans never execute DDL themselves.
$good = new BhpEchoConnection();
bhpEchoCheck(aptd_keu_ralan_schema_plan($good) === ['statements' => [], 'blockers' => []], 'Valid schema needs no migration');
$missing = new BhpEchoConnection();
$missing->metadata = array_values(array_filter($missing->metadata, function ($r) { return $r['Field'] !== 'calc_biaya_echo'; }));
$ddl = 'ALTER TABLE `lap_keuangan_bpjs_ralan` ADD COLUMN `calc_biaya_echo` DECIMAL(16,2) DEFAULT NULL AFTER `calc_biaya_spirometri`';
bhpEchoCheck(aptd_keu_ralan_schema_plan($missing)['statements'] === [$ddl], 'Exact nullable positioned migration');
try { aptd_keu_ralan_store_calculation($missing, bhpEchoRow()); throw new LogicException('Missing schema accepted'); }
catch (AptdKeuRalanSchemaException $e) { bhpEchoCheck($missing->writes === 0, 'Missing schema blocks writes'); }
foreach ([['Type' => 'decimal(12,2)'], ['Null' => 'NO'], ['Default' => '0']] as $override) {
    $bad = new BhpEchoConnection();
    foreach ($bad->metadata as &$column) { if ($column['Field'] === 'calc_biaya_echo') { $column = array_merge($column, $override); } } unset($column);
    $plan = aptd_keu_ralan_schema_plan($bad);
    bhpEchoCheck(!empty($plan['blockers']) && empty($plan['statements']), 'Incompatible existing column is not altered automatically');
}
$bad = new BhpEchoConnection();
$position = array_search('calc_biaya_echo', array_column($bad->metadata, 'Field'), true);
$echoColumn = array_splice($bad->metadata, $position, 1)[0]; $bad->metadata[] = $echoColumn;
bhpEchoCheck(!empty(aptd_keu_ralan_schema_plan($bad)['blockers']), 'Wrong Echo position detected');

$native = null; $created = [];
try {
    if (in_array('--fixtures', $argv, true)) {
        require __DIR__ . '/../config/koneksi.php'; $native = $mysqli;
        foreach (['rawat_jl_dr', 'rawat_jl_drpr', 'rawat_jl_pr'] as $table) {
            $native->query("CREATE TEMPORARY TABLE `$table` (no_rawat VARCHAR(20), kd_jenis_prw VARCHAR(20), bhp DECIMAL(16,2) DEFAULT NULL)"); $created[] = $table;
        }
        $native->query('CREATE TEMPORARY TABLE jns_perawatan (kd_jenis_prw VARCHAR(20) PRIMARY KEY, nm_perawatan VARCHAR(100), bhp DECIMAL(16,2), tarif_tindakandr DECIMAL(16,2) DEFAULT 0, total_byrdrpr DECIMAL(16,2) DEFAULT 0, material DECIMAL(16,2) DEFAULT 0)'); $created[] = 'jns_perawatan';
        $native->query("INSERT INTO jns_perawatan(kd_jenis_prw,nm_perawatan,bhp) VALUES ('E','Echo',999999),('E2','BHP ECHO',888888),('E3','Echocardiography',777777),('N','BHP Non Echo Test',666666),('OTHER','Tindakan Lain',1000),('ADM','Administrasi Echo',123456)");
        $native->query("INSERT INTO rawat_jl_dr VALUES ('MULTI','E',20000),('MULTI','E2',5000),('MULTI','E2',5000),('NULL','E',NULL),('ZERO','E',0),('OTHER','OTHER',12345),('OUTSIDE','E',99999),('ADMIN','ADM',2500),('REFUND','E',-1000)");
        $native->query("INSERT INTO rawat_jl_drpr VALUES ('MULTI','E3',30000.25),('ONLY-DRPR','E',333)");
        $native->query("INSERT INTO rawat_jl_pr VALUES ('MULTI','E',40000),('ONLY-PR','E2',222)");
        // Start with the real legacy structure (Echo absent), apply only to this temporary table.
        $create = str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', aptd_keu_ralan_schema_create_sql('lap_keuangan_bpjs_ralan'));
        $create = str_replace('`calc_biaya_echo` DECIMAL(16,2) DEFAULT NULL, ', '', $create);
        $native->query($create); $created[] = 'lap_keuangan_bpjs_ralan';
        $native->query("INSERT INTO lap_keuangan_bpjs_ralan(no_rawat,calculated_at,calc_total,calc_margin) VALUES ('LEGACY','2026-12-01 00:00:00',123,456)");
        $native->query(str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', aptd_keu_ralan_schema_create_sql('klaim_apotek_online_manual'))); $created[] = 'klaim_apotek_online_manual';
        bhpEchoCheck(aptd_keu_ralan_schema_plan($native)['statements'] === [$ddl], 'Native preflight migration');
        $native->query($ddl);
        bhpEchoCheck(aptd_keu_ralan_schema_plan($native) === ['statements' => [], 'blockers' => []], 'Native migration valid and idempotent');
        $legacy = $native->query("SELECT * FROM lap_keuangan_bpjs_ralan WHERE no_rawat='LEGACY'")->fetch_assoc();
        bhpEchoCheck($legacy['calc_biaya_echo'] === null, 'Historical Echo remains NULL');
        bhpEchoMoney($legacy['calc_total'], 123, 'Migration leaves historical total unchanged');
        bhpEchoMoney($legacy['calc_margin'], 456, 'Migration leaves historical margin unchanged');
        $ids = ['MULTI', 'NULL', 'ZERO', 'OTHER', 'ADMIN', 'REFUND', 'ONLY-DRPR', 'ONLY-PR', 'EMPTY'];
        $inList = "'" . implode("','", $ids) . "'";
        $actual = array_column($native->query(aptd_keu_ralan_echo_cost_sql($inList))->fetch_all(MYSQLI_ASSOC), 'echo_cost', 'no_rawat');
        foreach (['MULTI' => 100000.25, 'NULL' => 0, 'ZERO' => 0, 'ADMIN' => 2500, 'REFUND' => -1000, 'ONLY-DRPR' => 333, 'ONLY-PR' => 222] as $id => $expected) {
            bhpEchoMoney($actual[$id], $expected, 'Transaction SQL ' . $id);
        }
        bhpEchoCheck(!isset($actual['OUTSIDE']) && !isset($actual['OTHER']) && !isset($actual['EMPTY']), 'Episode filter and non-Echo exclusion');
        $db = new BhpEchoConnection($native);
        $rows = array_map('bhpEchoRow', $ids); aptd_keu_ralan_apply_doctor_fees($db, $rows);
        $byId = array_column($rows, null, 'no_rawat'); $row = $byId['MULTI'];
        bhpEchoMoney($row['biaya_echo'], 100000.25, 'Three-source mapping');
        bhpEchoMoney($row['biaya_bhp'], 10000, 'General BHP unchanged');
        bhpEchoMoney($row['jd_prosedur'], 150000, 'JD rule regression');
        bhpEchoMoney($row['total'], 410000.25, 'Native total');
        bhpEchoMoney($row['margin'], 609999.75, 'Native margin includes pharmacy claim');
        foreach (['NULL', 'ZERO', 'OTHER', 'EMPTY'] as $id) { bhpEchoMoney($byId[$id]['biaya_echo'], 0, 'Zero fallback ' . $id); }
    } else {
        $db = new BhpEchoConnection(); $row = array_merge(bhpEchoRow(), $fee);
        $row['total'] = aptd_keu_ralan_expense_total($row); $row['margin'] = 1020000 - $row['total'];
    }
    foreach ([25000, 100000.25] as $echo) {
        $saved = array_merge($row, ['biaya_echo' => $echo]);
        $saved['total'] = aptd_keu_ralan_expense_total($saved); $saved['margin'] = 1020000 - $saved['total'];
        bhpEchoCheck(aptd_keu_ralan_store_calculation($db, $saved, 'fixture')['success'], 'Save or recalculate');
        $cache = $native ? $native->query("SELECT * FROM lap_keuangan_bpjs_ralan WHERE no_rawat='MULTI'")->fetch_assoc() : $db->cache['MULTI'];
        bhpEchoMoney($cache['calc_biaya_echo'], $echo, 'Persist Echo insert/update');
        bhpEchoMoney($cache['calc_total'], $saved['total'], 'Persist total');
        bhpEchoMoney($cache['calc_margin'], $saved['margin'], 'Persist margin');
    }
    // Execute the actual single/daily orchestration bodies with fixture visit retrieval
    // and claim storage stubs. Real fee calculation and cache upsert remain in use.
    eval('namespace Ar196Flow; function aptd_keu_ralan_count_rows(...$args){return count($GLOBALS["ar196_flow_rows"]);}
        function aptd_keu_ralan_fetch_rows($db,...$args){$rows=$GLOBALS["ar196_flow_rows"];if(count($args)>9 && $args[9]){\aptd_keu_ralan_apply_doctor_fees($db,$rows);}return $rows;}
        function aptd_keu_ralan_store_claim(...$args){return ["success"=>true];}');
    foreach (['aptd_keu_ralan_calculate_claim', 'aptd_keu_ralan_calculate_daily_batch'] as $name) {
        $ref = new ReflectionFunction($name); $source = file($ref->getFileName());
        eval('namespace Ar196Flow; use \\mysqli; use \\DateTime; ' . implode('', array_slice($source, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1)));
    }
    $GLOBALS['ar196_flow_rows'] = [bhpEchoRow()];
    $single = Ar196Flow\aptd_keu_ralan_calculate_claim($db, 'MULTI', '2026-12-04', '2026-12-04', '', 'fixture');
    bhpEchoCheck($single['success'], 'Single Hitung flow');
    if ($native) {
        $singleCache = $native->query("SELECT calc_biaya_echo FROM lap_keuangan_bpjs_ralan WHERE no_rawat='MULTI'")->fetch_assoc();
        bhpEchoMoney($singleCache['calc_biaya_echo'], 100000.25, 'Single Hitung persisted transaction sum');
    }
    $daily = Ar196Flow\aptd_keu_ralan_calculate_daily_batch($db, '2026-12-04', 0, 10, 'fixture');
    bhpEchoCheck($daily['success'] && $daily['processed'] === 1 && $daily['failed'] === 0, 'Daily Hitung flow');
    if ($native) {
        $dailyCache = $native->query("SELECT * FROM lap_keuangan_bpjs_ralan WHERE no_rawat='MULTI'")->fetch_assoc();
        bhpEchoMoney($dailyCache['calc_biaya_echo'], 100000.25, 'Daily persisted actual transaction sum');
        bhpEchoMoney($dailyCache['calc_total'], 410000.25, 'Daily persisted total');
        bhpEchoMoney($dailyCache['calc_margin'], 609999.75, 'Daily persisted margin');
    }

    // Cached NULL history must display zero without recomputing its stored total.
    $historical = array_merge(bhpEchoRow('LEGACY'), ['calculated_at' => '2026-12-01', 'cached_claim_source' => 'Aktual',
        'cached_claim_used' => 1000000, 'cached_claim_history_snapshot' => 0, 'cached_claim_apotek_snapshot' => 20000,
        'cached_claim_history_no_rawat' => '', 'cached_claim_diagnosis_code' => 'I00', 'cache_total' => 123, 'cache_biaya_echo' => null]);
    $historyRows = [$historical]; aptd_keu_ralan_apply_cached_calculations($historyRows);
    bhpEchoMoney($historyRows[0]['biaya_echo'], 0, 'Cached NULL becomes zero');
    bhpEchoMoney($historyRows[0]['total'], 123, 'Cached historical total retained');
    $pending = $historical; $pending['no_rawat'] = 'PENDING'; $pending['calculated_at'] = null;
    $pendingRows = [$pending]; aptd_keu_ralan_apply_cached_calculations($pendingRows);
    bhpEchoMoney($pendingRows[0]['biaya_echo'], 0, 'Uncalculated Echo zero');
    $renderRows = [$row, $historyRows[0], $pendingRows[0]];

    if (!class_exists('ZipArchive')) { throw new RuntimeException('Use php -d extension=zip for XLSX verification.'); }
    $path = tempnam(sys_get_temp_dir(), 'ar196-');
    try {
        file_put_contents($path, aptd_keu_ralan_build_xlsx($renderRows, '2026-12-04', '2026-12-04', 'Poli Jantung'));
        $zip = new ZipArchive(); bhpEchoCheck($zip->open($path) === true, 'Valid XLSX');
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml'); $zip->close();
        $doc = new DOMDocument(); bhpEchoCheck($doc->loadXML($xml), 'Valid worksheet');
        $xp = new DOMXPath($doc); $xp->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach (['AM4' => 'Spirometri', 'AN4' => 'Echo', 'AO4' => 'TOTAL', 'AP4' => 'MARGIN'] as $cell => $text) {
            bhpEchoCheck($xp->evaluate('string(//s:c[@r="' . $cell . '"]/s:is/s:t)') === $text, 'Excel column ' . $cell);
        }
        foreach (['AN6' => 100000.25, 'AO6' => 410000.25, 'AP6' => 609999.75, 'AN7' => 0, 'AN8' => 0, 'AN9' => 100000.25] as $cell => $value) {
            bhpEchoMoney($xp->evaluate('string(//s:c[@r="' . $cell . '"]/s:v)'), $value, 'Excel value ' . $cell);
        }
        bhpEchoCheck($xp->query('//s:row[@r="6"]/s:c')->length === 47, 'Excel row has 47 columns');
        bhpEchoCheck($xp->evaluate('string(//s:dimension/@ref)') === 'A1:AU9', 'Excel dimension');
        bhpEchoCheck($xp->query('//s:mergeCell[@ref="AQ4:AS4"]')->length === 1, 'Excel shifted description group');
    } finally { unlink($path); }

    // Real DataTables formatter, substituting auth and data retrieval only.
    $page = file_get_contents(__DIR__ . '/../main_app/page/t_non_klinis/keuangan/laporan_keuangan_ralan.php');
    $start = strpos($page, 'function aptd_keu_ralan_datatable_html(');
    $end = strpos($page, 'function aptd_keu_ralan_bulk_daily_response(');
    $formatter = substr($page, $start, $end - $start);
    $formatter = preg_replace('/^\s*require_once .*config\/akses\.php\x27;$/m', '', $formatter);
    eval('namespace Ar196View; use \\mysqli; use \\Throwable; function session_status(){return PHP_SESSION_ACTIVE;}
        function aptd_can_access(...$args){return true;}
        function aptd_keu_ralan_filters(){return ["2026-12-04","2026-12-04","JANT",true,""];}
        function aptd_keu_ralan_count_rows(...$args){return count($GLOBALS["ar196_view_rows"]);}
        function aptd_keu_ralan_fetch_rows(...$args){return $GLOBALS["ar196_view_rows"];} ' . $formatter);
    $_SESSION = ['login_aptd_rspi' => true, 'level' => 'admin']; $_GET = []; $_POST = ['draw' => 1];
    $GLOBALS['ar196_view_rows'] = $renderRows;
    ob_start(); try { Ar196View\aptd_keu_ralan_datatable_response($db); $response = json_decode(ob_get_contents(), true, 512, JSON_THROW_ON_ERROR); } finally { ob_end_clean(); }
    bhpEchoCheck(count($response['data'][0]) === 47, 'Web JSON has 47 columns');
    bhpEchoCheck(strpos($response['data'][0][39], 'Rp 100.000') !== false, 'Web Echo matches Excel');
    bhpEchoCheck(strpos($response['data'][1][39], 'Rp 0') !== false, 'Web historical NULL Rp 0');
    bhpEchoMoney($response['pageEcho'], 100000.25, 'Total Halaman Echo');
    $GLOBALS['ar196_view_rows'] = [];
    ob_start(); try { Ar196View\aptd_keu_ralan_datatable_response($db); $empty = json_decode(ob_get_contents(), true); } finally { ob_end_clean(); }
    bhpEchoCheck($empty['data'] === [] && $empty['pageEcho'] == 0, 'Empty result resets Echo footer');

    $renderAt = strpos($page, '?>', strpos($page, '$queryMessage ='));
    $view = substr($page, $renderAt + 2);
    $startDate = $endDate = '2026-12-04'; $kdPoli = 'JANT'; $poliLabel = 'Poli Jantung'; $poliOptions = [];
    $filterValid = true; $filterMessage = ''; $queryMessage = ''; $saveMessage = null;
    $canCalculateKeuangan = true; $reportPage = 0; $summary = aptd_keu_ralan_summary($renderRows);
    ob_start(); try { eval('ob_start(); ?>' . $view); $html = ob_get_contents(); } finally { ob_end_clean(); }
    $oldLibxml = libxml_use_internal_errors(true);
    try { $htmlDoc = new DOMDocument(); $htmlDoc->loadHTML($html); } finally { libxml_clear_errors(); libxml_use_internal_errors($oldLibxml); }
    $hx = new DOMXPath($htmlDoc);
    bhpEchoCheck($hx->query('//table[@id="table4"]/colgroup/col')->length === 47, 'Web colgroup has 47 columns');
    bhpEchoCheck($hx->query('//table[@id="table4"]/tfoot/tr/td')->length === 47, 'Web footer has 47 columns');
    bhpEchoCheck($hx->query('//td[@id="keuRalanFooterEcho"]/preceding-sibling::td')->length === 39, 'Echo footer at column 39');
    $renderArg = array_search('--render-dir', $argv, true);
    if ($renderArg !== false) {
        $dir = $argv[$renderArg + 1];
        file_put_contents($dir . '/ar196-view.html', $html);
        file_put_contents($dir . '/ar196-data.json', json_encode($response));
    }
} finally {
    if ($native) { foreach (array_reverse($created) as $table) { $native->query("DROP TEMPORARY TABLE `$table`"); } }
    restore_error_handler();
}
echo 'PASS ' . $checks . ' checks AR-196; ' . ($native ? 'temporary SQL fixtures only.' : 'offline, no database.') . PHP_EOL;
