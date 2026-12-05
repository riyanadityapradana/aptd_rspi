<?php

function aptd_keu_ranap_echo_sql($filterSql)
{
    // Echo uses transaction BHP, including zero/NULL, rather than master tariffs.
    $parts = [];
    foreach (['rawat_inap_dr', 'rawat_inap_drpr', 'rawat_inap_pr'] as $table) {
        $parts[] = "SELECT ri.no_rawat, COALESCE(ri.bhp, 0) AS nilai_bhp
            FROM $table ri
            INNER JOIN ($filterSql) f ON f.no_rawat = ri.no_rawat
            INNER JOIN jns_perawatan_inap jpi ON jpi.kd_jenis_prw = ri.kd_jenis_prw
            WHERE LOWER(jpi.nm_perawatan) LIKE '%echo%'";
    }
    return 'SELECT echo_raw.no_rawat, SUM(echo_raw.nilai_bhp) AS echo FROM ('
        . implode(' UNION ALL ', $parts) . ') echo_raw GROUP BY echo_raw.no_rawat';
}

function aptd_keu_ranap_bhp_sql($filterSql)
{
    $parts = [];
    // Preserve the existing generic BHP sources and master-tariff fallback.
    // Echo, including a treatment named BHP Echo, belongs only to the Echo cost.
    foreach (['rawat_inap_dr', 'rawat_inap_pr'] as $table) {
        $parts[] = "SELECT ri.no_rawat,
            SUM(CASE WHEN IFNULL(ri.bhp, 0) > 0 THEN ri.bhp ELSE IFNULL(jpi.bhp, 0) END) AS nilai_bhp
            FROM $table ri
            INNER JOIN ($filterSql) f ON f.no_rawat = ri.no_rawat
            INNER JOIN jns_perawatan_inap jpi ON jpi.kd_jenis_prw = ri.kd_jenis_prw
            WHERE jpi.nm_perawatan LIKE '%BHP%' AND LOWER(jpi.nm_perawatan) NOT LIKE '%echo%'
            GROUP BY ri.no_rawat";
    }
    return 'SELECT bhp_total.no_rawat, SUM(bhp_total.nilai_bhp) AS bhp FROM ('
        . implode(' UNION ALL ', $parts) . ') bhp_total GROUP BY bhp_total.no_rawat';
}

function aptd_keu_ranap_echo_schema(mysqli $db)
{
    $result = $db->query('SHOW COLUMNS FROM lap_keuangan_bpjs');
    $columns = [];
    while ($column = $result->fetch_assoc()) { $columns[$column['Field']] = $column; }
    $result->free();
    $names = array_keys($columns);
    $column = isset($columns['calc_echo']) ? $columns['calc_echo'] : null;
    $position = array_search('calc_echo', $names, true);
    $compatible = $column !== null
        && strtolower($column['Type']) === 'decimal(16,2)'
        && $column['Null'] === 'YES' && $column['Default'] === null;
    return [
        'exists' => $column !== null, 'compatible' => $compatible,
        'position_valid' => $position !== false && $position > 0 && isset($names[$position + 1])
            && $names[$position - 1] === 'calc_spirometri' && $names[$position + 1] === 'calc_total_biaya_laporan',
        'has_anchor' => isset($columns['calc_spirometri']),
        'anchor_next' => isset($columns['calc_spirometri'])
            ? (isset($names[array_search('calc_spirometri', $names, true) + 1]) ? $names[array_search('calc_spirometri', $names, true) + 1] : null)
            : null,
    ];
}

function aptd_keu_ranap_echo_migration_sql()
{
    return 'ALTER TABLE `lap_keuangan_bpjs` ADD COLUMN `calc_echo` decimal(16,2) DEFAULT NULL AFTER `calc_spirometri`';
}

function aptd_keu_ranap_echo_migrate(mysqli $db, $apply = false)
{
    $schema = aptd_keu_ranap_echo_schema($db);
    if ($schema['exists']) {
        if (!$schema['compatible'] || !$schema['position_valid']) {
            throw new RuntimeException('calc_echo sudah ada tetapi tipe, NULL/default, atau posisinya tidak sesuai AR-195. Tidak ada perubahan otomatis.');
        }
        return ['ready' => true, 'applied' => false, 'sql' => null];
    }
    if (!$schema['has_anchor'] || $schema['anchor_next'] !== 'calc_total_biaya_laporan') {
        throw new RuntimeException('Urutan kolom acuan tidak sesuai. Tinjau skema sebelum menerapkan AR-195.');
    }
    $sql = aptd_keu_ranap_echo_migration_sql();
    if (!$apply) { return ['ready' => false, 'applied' => false, 'sql' => $sql]; }
    $db->query($sql);
    $after = aptd_keu_ranap_echo_schema($db);
    if (!$after['compatible'] || !$after['position_valid']) { throw new RuntimeException('Verifikasi kolom Echo gagal setelah migrasi.'); }
    return ['ready' => true, 'applied' => true, 'sql' => $sql];
}

function aptd_keu_ranap_echo_schema_message()
{
    return 'Penyimpanan biaya Echo belum tersedia. Hubungi administrator untuk menerapkan migrasi database AR-195, lalu lakukan Hitung Ulang.';
}
