<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../main_app/page/t_non_klinis/keuangan/laporan_keuangan_ranap_echo_helper.php';
$mode = isset($argv[1]) ? $argv[1] : '--preflight';
if (!in_array($mode, ['--preflight', '--apply', '--verify', '--sql'], true)) {
    fwrite(STDERR, "Gunakan --preflight, --apply, --verify, atau --sql.\n"); exit(1);
}
if ($mode === '--sql') { echo aptd_keu_ranap_echo_migration_sql() . ";\n"; exit; }
require __DIR__ . '/../config/koneksi.php';
try {
    $result = aptd_keu_ranap_echo_migrate($mysqli, $mode === '--apply');
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit($mode === '--verify' && !$result['ready'] ? 2 : 0);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL); exit(1);
}
