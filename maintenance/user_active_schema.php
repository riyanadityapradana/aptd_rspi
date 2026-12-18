<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$sql = 'ALTER TABLE tb_users ADD COLUMN is_aktif TINYINT(1) NULL DEFAULT 1';
$mode = $argv[1] ?? '--plan';
if ($mode === '--plan' && count($argv) <= 2) {
    echo $sql, ';', PHP_EOL;
    exit;
}
$apply = $mode === '--apply' && count($argv) === 4;
if (!$apply && !($mode === '--check' && count($argv) === 2)) {
    fwrite(STDERR, "Gunakan --plan, --check, atau --apply SERVER DATABASE.\n");
    exit(2);
}

require __DIR__ . '/../config/koneksi.php';
try {
    if ($apply && [$argv[2], $argv[3]] !== [$server2, $database2]) {
        throw new RuntimeException('Target konfirmasi berbeda dari koneksi aplikasi.');
    }
    echo 'Target: ', $server2, ' / ', $database2, PHP_EOL;
    $column = aptd_user_active_column($mysqli);
    if (!$column && !$apply) {
        echo $sql, ";\nKolom belum tersedia. Pemeriksaan tidak mengubah database.\n";
        exit(2);
    }
    if (!$column) {
        $mysqli->query($sql);
        $column = aptd_user_active_column($mysqli);
    }
    if (!$column || !in_array(strtolower($column['Type']), ['tinyint(1)', "enum('0','1')"], true)
        || $column['Null'] !== 'YES' || !in_array((string) $column['Default'], ['1', "'1'"], true)) {
        throw new RuntimeException('Definisi kolom is_aktif berbeda dari AR-202. Periksa secara manual.');
    }
    echo "Struktur is_aktif siap. Default akun baru adalah 1.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
