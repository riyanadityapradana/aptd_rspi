<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$mode = $argv[1] ?? '--plan';
$sql = file_get_contents(__DIR__ . '/cuti-schema.sql');
if ($mode === '--plan' && count($argv) <= 2) { echo $sql; exit; }
if (!(($mode === '--check' && count($argv) === 2) || ($mode === '--apply' && count($argv) === 4))) {
    fwrite(STDERR, "Gunakan --plan, --check, atau --apply HOST DATABASE. Database tujuan harus sudah dibuat.\n"); exit(2);
}
require __DIR__ . '/../config/koneksi.php';
require __DIR__ . '/../config/cuti.php';
require __DIR__ . '/../main_app/page/t_cuti/service.php';
require __DIR__ . '/cuti_dual_role_migration.php';
try {
    $host = getenv('CUTI_DB_HOST') ?: '192.168.1.108';
    $name = getenv('CUTI_DB_NAME') ?: 'aptd_rspi';
    if ($mode === '--apply' && [$argv[2],$argv[3]] !== [$host,$name]) { throw new RuntimeException('Konfirmasi target berbeda dari konfigurasi CUTI_DB.'); }
    if ($name === $database2 || strtolower($name) === 'sik9') { throw new RuntimeException('Tabel cuti tidak boleh dibuat dalam database sumber SIMRS.'); }
    echo 'Target cuti: ', $host, ' / ', $name, PHP_EOL;
    $db = aptd_cuti_connection();
    $definitions = [];
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        preg_match('/CREATE TABLE IF NOT EXISTS (\w+)/', $statement, $m);
        $table = $m[1];
        preg_match_all('/^ (\w+) /m', $statement, $columns);
        $definitions[$table] = array_filter($columns[1], function ($column) { return !in_array($column,['UNIQUE','KEY'],true); });
    }
    $missing = [];
    foreach ($definitions as $table => $columns) {
        $rows = AptdCutiService::query($db, 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
        if (!$rows) { $missing[] = $table; continue; }
        if ($rows[0]['ENGINE'] !== 'InnoDB') { throw new RuntimeException($table . ' harus memakai InnoDB.'); }
        $actual = array_column($db->query('SHOW COLUMNS FROM ' . $table)->fetch_all(MYSQLI_ASSOC),'Field');
        if (array_diff($columns,$actual)) { throw new RuntimeException('Struktur ' . $table . ' tidak cocok. Migrasi otomatis dihentikan.'); }
        $ddl = '';
        foreach (array_filter(array_map('trim',explode(';',$sql))) as $candidate) {
            if (strpos($candidate,'CREATE TABLE IF NOT EXISTS '.$table.' (') === 0) { $ddl=$candidate; break; }
        }
        $normalize = function ($type) {
            return preg_replace('/\b(int|bigint)\(\d+\)/','$1',strtolower($type));
        };
        foreach ($db->query('SHOW COLUMNS FROM '.$table)->fetch_all(MYSQLI_ASSOC) as $column) {
            if (!preg_match('/^ '.preg_quote($column['Field'],'/').' (\w+(?:\([^\n]*?\))?(?: UNSIGNED)?)(.*)$/m',$ddl,$definition)) { continue; }
            $nullable = strpos($definition[2],'NOT NULL') === false && strpos($definition[2],'PRIMARY KEY') === false;
            if ($normalize($column['Type']) !== $normalize($definition[1]) || ($column['Null']==='YES') !== $nullable) {
                throw new RuntimeException('Tipe/nullable '.$table.'.'.$column['Field'].' tidak cocok.');
            }
        }
        $requiredUnique = [
            'cuti_master_pj'=>[['id_pj'],['id_user_aptd','peran_cuti'],['nik_pegawai','peran_cuti']],
            'cuti_mapping_pegawai'=>[['id_mapping'],['nik_pj','nik_pegawai']],
            'cuti_verifikasi'=>[['id_verifikasi'],['no_pengajuan']],
            'cuti_audit_log'=>[['id_log']],
        ];
        if ($table==='cuti_master_pj' && !AptdCutiDualRoleMigration::inspect($db)['ready']) {
            throw new RuntimeException('Indeks master masih versi lama. Jalankan maintenance/cuti_dual_role_schema.php untuk migrasi AR-213.');
        }
        $indexes=[];
        foreach ($db->query('SHOW INDEX FROM '.$table)->fetch_all(MYSQLI_ASSOC) as $index) {
            if ((int)$index['Non_unique']===0) { $indexes[$index['Key_name']][(int)$index['Seq_in_index']]=$index['Column_name']; }
        }
        $indexes=array_map(function($index){ ksort($index); return array_values($index); },$indexes);
        foreach ($requiredUnique[$table] as $required) {
            if (!in_array($required,$indexes,true)) { throw new RuntimeException('Indeks unik '.$table.' ('.implode(',',$required).') belum sesuai.'); }
        }
    }
    if ($missing && $mode === '--apply') {
        foreach (array_filter(array_map('trim',explode(';',$sql))) as $statement) { $db->query($statement); }
        $missing = [];
    }
    if ($missing) { echo 'Tabel belum tersedia: ', implode(', ',$missing), ". Tidak ada perubahan.\n"; exit(2); }
    (new AptdCutiService($mysqli,$db))->ready();
    echo "Empat tabel cuti siap. Data SIMRS dan akun tidak diubah.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Pemeriksaan/migrasi gagal: ' . $e->getMessage() . PHP_EOL); exit(1);
}
