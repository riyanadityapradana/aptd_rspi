<?php
// Offline regression: no database connection, patient data, or persistent writes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../main_app/page/t_non_klinis/keuangan/laporan_keuangan_ranap_helper.php';

$checks = 0;
function dpjp_check($condition, $message)
{
    global $checks;
    $checks++;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
}
function dpjp_close($actual, $expected, $message)
{
    dpjp_check(abs((float) $actual - (float) $expected) < 0.005, $message);
}
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$base = [
    'claim' => 1000000, 'kd_sps_dpjp' => 'S0015', 'nm_sps_dpjp' => 'Spesialis Jantung',
    'kd_dokter_dpjp_status' => 'DPJP-UJI', 'dpjp_source' => 'DPJP SEP',
    'has_operasi' => 0, 'has_partus' => 0, 'has_phaco_tanpa_anestesi' => 0, 'has_phaco_anestesi' => 0,
    'jd_visit_pengganti' => 0, 'jd_telpon_pengganti' => 0, 'fisio' => 0, 'hd' => 0,
];
dpjp_close(aptd_keu_ranap_calculate_dpjp_fee($base), 160000, 'Jantung 16%');
foreach ([
    ['jd_visit_pengganti' => 40000], ['jd_telpon_pengganti' => 20000], ['fisio' => 30000], ['hd' => 10000],
    ['jd_visit_pengganti' => 40000, 'jd_telpon_pengganti' => 20000, 'fisio' => 30000, 'hd' => 10000],
    ['jd_visit_pengganti' => 200000],
] as $deductions) {
    $row = array_merge($base, $deductions);
    $expected = max(0, 160000 - array_sum($deductions));
    dpjp_close(aptd_keu_ranap_calculate_dpjp_fee($row), $expected, 'Komponen pengurang dan minimum nol');
    $condition = aptd_keu_ranap_dpjp_condition($row);
    dpjp_check(strpos($condition, 'Spesialis Jantung (S0015, DPJP SEP) - 16% x claim') === 0, 'Nama, kode, sumber, persentase');
    dpjp_check(strpos($condition, 'belum ada rule') === false, 'Rule ditemukan');
    dpjp_check(strpos($condition, 'JD Visite Pengganti') !== false && strpos($condition, 'JD Telpon Pengganti') !== false
        && strpos($condition, 'HD') !== false && strpos($condition, 'Fisio') !== false, 'Detail pengurang tersedia');
}
foreach ([0, -100000, 0.01, 1234567.89] as $claim) {
    $row = array_merge($base, ['claim' => $claim]);
    dpjp_close(aptd_keu_ranap_calculate_dpjp_fee($row), max(0, $claim * 0.16), 'Batas nilai klaim');
    dpjp_check((strpos(aptd_keu_ranap_dpjp_condition($row), '(CLAIM 0)') !== false) === ($claim <= 0), 'Penanda CLAIM 0');
}
foreach (['DPJP SEP', 'status_dpjp'] as $source) {
    dpjp_check(strpos(aptd_keu_ranap_dpjp_condition(array_merge($base, ['dpjp_source' => $source])), $source) !== false, 'Sumber DPJP');
}

// The existing nine rates and specialty exceptions must remain unchanged.
$oldRates = ['S0001' => .19, 'S0005' => .18, 'S0006' => .18, 'S0007' => .19, 'S0009' => .19,
    'S0010' => .19, 'S0011' => .19, 'S0013' => .19, 'S0018' => .16];
foreach ($oldRates as $specialty => $rate) {
    foreach ([0, 1000000, 1234567.89] as $claim) {
        foreach ([0, 50000, 2000000] as $deduction) {
            $row = array_merge($base, ['kd_sps_dpjp' => $specialty, 'claim' => $claim, 'has_operasi' => 1, 'fisio' => $deduction]);
            dpjp_close(aptd_keu_ranap_calculate_dpjp_fee($row), max(0, $claim * $rate - $deduction), 'Regresi ' . $specialty);
        }
    }
}
dpjp_close(aptd_keu_ranap_calculate_dpjp_fee(array_merge($base, ['kd_sps_dpjp' => 'S0001', 'has_partus' => 1])), 250000, 'OG partus tetap 25%');
dpjp_close(aptd_keu_ranap_calculate_dpjp_fee(array_merge($base, ['kd_sps_dpjp' => 'S0010', 'has_phaco_tanpa_anestesi' => 1])), 240000, 'Phaco tanpa anestesi tetap 24%');
dpjp_close(aptd_keu_ranap_calculate_dpjp_fee(array_merge($base, ['kd_sps_dpjp' => 'S0010', 'has_phaco_anestesi' => 1])), 190000, 'Phaco anestesi tetap 19%');
dpjp_close(aptd_keu_ranap_calculate_dpjp_fee(array_merge($base, ['kd_sps_dpjp' => 'UNKNOWN'])), 0, 'Kode tidak terdaftar tetap nol');
dpjp_close(aptd_keu_ranap_dpjp_deduction(array_merge($base, ['kd_dokter_dpjp_status' => '023.120813', 'hd' => 10000])), 0, 'Pengecualian HD existing tetap berlaku');

$visit = aptd_keu_ranap_calculate_visit_fee(array_merge($base, ['visit_items' =>
    'DPJP-UJI~S0015~40000~2026-12-01~08:00:00~Visite|PENGGANTI~S0015~40000~2026-12-01~09:00:00~Visite']));
$phone = aptd_keu_ranap_calculate_telpon_fee(array_merge($base, ['telp_items' =>
    'DPJP-UJI~S0015~20000~2026-12-01~08:00:00~Telepon|PENGGANTI~S0015~20000~2026-12-01~09:00:00~Telepon']));
dpjp_close($visit['pengganti'], 40000, 'Visite pengganti sesama S0015');
dpjp_close($visit['total'], 0, 'Visite DPJP utama tidak masuk visite raber');
dpjp_close($phone['pengganti'], 20000, 'Telepon pengganti sesama S0015');
dpjp_close($phone['total'], 0, 'Telepon DPJP utama tidak masuk telepon raber');
$limitedVisit = aptd_keu_ranap_calculate_visit_fee(array_merge($base, ['visit_items' => implode('|', array_fill(0, 4,
    'PENGGANTI~S0015~40000~2026-12-01~09:00:00~Visite'))]));
dpjp_close($limitedVisit['pengganti'], 120000, 'Batas visite pengganti existing tetap tiga');
$other = aptd_keu_ranap_calculate_telpon_fee(array_merge($base, ['telp_items' =>
    'DOKTER-LAIN~S0013~30000~2026-12-01~09:00:00~Telepon']));
dpjp_close($other['pengganti'], 0, 'Spesialis berbeda bukan pengganti S0015');
dpjp_close($other['total'], 30000, 'Spesialis berbeda tetap raber');

$row = array_merge(array_fill_keys(array_keys(aptd_keu_ranap_cache_map()), 0), $base, [
    'no_rawat' => 'AR193-UJI', 'has_hitung' => 1, 'jd_visit_pengganti' => $visit['pengganti'],
    'jd_telpon_pengganti' => $phone['pengganti'], 'fisio' => 30000, 'hd' => 10000, 'obat' => 50000, 'jk' => 150000,
]);
$row['jd_dpjp'] = aptd_keu_ranap_calculate_dpjp_fee($row);
$row['ket_dpjp'] = aptd_keu_ranap_dpjp_condition($row);
$row['total_jasa_dokter'] = aptd_keu_ranap_sum_doctor_fee($row);
$row['total_biaya_laporan'] = aptd_keu_ranap_sum_report_cost($row);
$row['margin'] = $row['claim'] - $row['total_biaya_laporan'];
dpjp_close($row['jd_dpjp'], 60000, 'Fee bersih integrasi');
dpjp_close($row['total_jasa_dokter'], 120000, 'Total JD termasuk fee bersih/pengganti');
dpjp_close($row['total_biaya_laporan'], 360000, 'Total biaya integrasi');
dpjp_close($row['margin'], 640000, 'Margin integrasi');
$without = array_merge($row, ['jd_dpjp' => 0]);
$summary = aptd_keu_ranap_summary([$row]);
$oldSummary = aptd_keu_ranap_summary([$without]);
dpjp_close($summary['total_jasa_dokter'] - $oldSummary['total_jasa_dokter'], 60000, 'Kartu ringkasan mencakup JD DPJP S0015');
dpjp_close($summary['total_margin'], 640000, 'Kartu total margin');
foreach (['jd_dpjp', 'ket_dpjp', 'jd_visit_pengganti', 'jd_telpon_pengganti', 'total_biaya_laporan', 'margin'] as $field) {
    dpjp_check(isset(aptd_keu_ranap_cache_map()[$field]), 'Nilai terhubung ke penyimpanan ' . $field);
}

// Exercise INSERT and UPDATE bindings of the real persistence function without
// connecting mysqli or executing SQL. Any unexpected statement is rejected.
class DpjpFixtureResult extends mysqli_result
{
    private $rows;
    public function __construct($input) { $this->rows = is_array($input) ? $input : [['total' => $input ? 1 : 0]]; }
    public function fetch_assoc(): array|null|false { return array_shift($this->rows); }
    public function free(): void {}
}
class DpjpFixtureStatement extends mysqli_stmt
{
    private $db;
    private $sql;
    private $values = [];
    public function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    public function bind_param(string $types, mixed &...$vars): bool { $this->values = $vars; return true; }
    public function execute(?array $params = null): bool
    {
        if (strpos($this->sql, 'SELECT COUNT(*)') !== 0) { $this->db->writes[] = ['sql' => $this->sql, 'values' => $this->values]; }
        return true;
    }
    public function get_result(): mysqli_result|false { return new DpjpFixtureResult($this->db->exists); }
    public function close(): bool { return true; }
}
class DpjpFixtureConnection extends mysqli
{
    public $exists;
    public $writes = [];
    public function __construct($exists) { $this->exists = $exists; }
    public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT): mysqli_result|bool
    {
        if ($query !== 'SHOW COLUMNS FROM lap_keuangan_bpjs') { throw new LogicException('Metadata di luar fixture.'); }
        $rows = [];
        foreach (aptd_keu_ranap_cache_columns() as $field => $definition) {
            $rows[] = ['Field' => $field, 'Type' => $field === 'calc_echo' ? 'decimal(16,2)' : 'text', 'Null' => 'YES', 'Default' => null];
        }
        return new DpjpFixtureResult($rows);
    }
    public function prepare(string $query): mysqli_stmt|false
    {
        if (!preg_match('/^(SELECT COUNT\(\*\) AS total FROM|UPDATE|INSERT INTO) lap_keuangan_bpjs\b/', $query)) {
            throw new LogicException('SQL di luar fixture penyimpanan.');
        }
        return new DpjpFixtureStatement($this, $query);
    }
}
foreach ([false, true] as $exists) {
    $db = new DpjpFixtureConnection($exists);
    aptd_keu_ranap_store_calculation($db, $row);
    dpjp_check(count($db->writes) === 1, 'Satu operasi simpan hasil kalkulasi');
    $write = $db->writes[0];
    dpjp_check(strpos($write['sql'], $exists ? 'UPDATE ' : 'INSERT INTO ') === 0, 'Cabang Hitung/Hitung Ulang');
    $columns = array_values(aptd_keu_ranap_cache_map());
    foreach (['calc_jd_dpjp' => 60000, 'calc_jd_visit_pengganti' => 40000, 'calc_jd_telpon_pengganti' => 20000,
        'calc_total_biaya_laporan' => 360000, 'calc_margin' => 640000] as $column => $expected) {
        $offset = array_search($column, $columns, true) + ($exists ? 0 : 3);
        dpjp_close($write['values'][$offset], $expected, 'Nilai tersimpan ' . $column);
    }
    $offset = array_search('calc_ket_dpjp', $columns, true) + ($exists ? 0 : 3);
    dpjp_check($write['values'][$offset] === $row['ket_dpjp'], 'Keterangan tersimpan');
    dpjp_check($exists ? end($write['values']) === $row['no_rawat'] : $write['values'][0] === $row['no_rawat'], 'Simpan hanya nomor rawat terpilih');
}

// Exercise the actual SpreadsheetML renderer, starting after authorization and
// data acquisition. Input is a synthetic row; no HTTP/DB endpoint is invoked.
$exportSource = file_get_contents(__DIR__ . '/../main_app/page/t_non_klinis/keuangan/export_laporan_keuangan_ranap.php');
preg_match_all('/\$row\[\x27([^\x27]+)\x27\]/', $exportSource, $fields);
$row = array_merge(array_fill_keys(array_unique($fields[1]), ''), $row, [
    'no_rkm_medis' => '000001', 'nama_pasien_umur' => 'Pasien Uji', 'lama_dirawat' => 1,
    'claim_actual' => 1000000, 'claim_history' => 0, 'claim_source_label' => 'Aktual',
]);
$rows = [$row]; $filterBy = 'masuk'; $startDate = '2026-12-01';
$rendererStart = strpos($exportSource, 'function aptd_keu_ranap_export_xml(');
$rendererEnd = strrpos($exportSource, "\nexit;");
dpjp_check($rendererStart !== false && $rendererEnd !== false, 'Renderer ekspor ditemukan');
ob_start();
try { eval(substr($exportSource, $rendererStart, $rendererEnd - $rendererStart)); $xml = ob_get_contents(); }
finally { ob_end_clean(); }
$document = new DOMDocument();
dpjp_check($document->loadXML($xml), 'Excel XML valid');
$xpath = new DOMXPath($document); $xpath->registerNamespace('ss', 'urn:schemas-microsoft-com:office:spreadsheet');
$xmlRows = $xpath->query('//ss:Table/ss:Row');
$headers = []; foreach ($xpath->query('ss:Cell/ss:Data', $xmlRows->item(0)) as $cell) { $headers[] = $cell->textContent; }
$cells = $xpath->query('ss:Cell', $xmlRows->item(1));
foreach (['JD DPJP' => 60000, 'JD Visite Pengganti' => 40000, 'JD Telpon Pengganti' => 20000, 'TOTAL' => 360000, 'MARGIN' => 640000] as $label => $expected) {
    $index = array_search($label, $headers, true);
    dpjp_check($index !== false, 'Kolom Excel ' . $label);
    $data = $xpath->query('ss:Data', $cells->item($index))->item(0);
    dpjp_close($data->textContent, $expected, 'Nilai Excel ' . $label);
    dpjp_check($data->getAttributeNS('urn:schemas-microsoft-com:office:spreadsheet', 'Type') === 'Number', 'Tipe angka Excel ' . $label);
}
$conditionIndex = array_search('Ket. JD DPJP', $headers, true);
dpjp_check($xpath->query('ss:Data', $cells->item($conditionIndex))->item(0)->textContent === $row['ket_dpjp'], 'Keterangan Excel identik');
restore_error_handler();
echo 'PASS ' . $checks . " pemeriksaan AR-193; offline, tanpa perubahan data produksi.\n";
