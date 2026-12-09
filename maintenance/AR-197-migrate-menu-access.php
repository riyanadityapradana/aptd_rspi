<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config/akses.php';

function aptd_menu_migration_plan(mysqli $connection, $lock = false)
{
    $sql = "SELECT id_users, level, akses_menu FROM tb_users
            WHERE akses_menu IS NOT NULL AND TRIM(akses_menu) <> ''
            ORDER BY id_users";
    $rows = $connection->query($sql . ($lock ? ' FOR UPDATE' : ''))->fetch_all(MYSQLI_ASSOC);
    $changes = [];
    foreach ($rows as $row) {
        $raw = json_decode($row['akses_menu']);
        $menus = aptd_decode_extra_menus($row['akses_menu']);
        if (!is_array($raw) || count($menus) !== count(array_unique($raw, SORT_REGULAR))) {
            throw new RuntimeException('Ada daftar akses lama yang perlu ditinjau sebelum konversi.');
        }
        if (aptd_menu_access_is_full($row['level'], $menus)) {
            continue;
        }
        $primaryMenus = array_values(array_unique(array_merge(aptd_level_menu_preset($row['level']), $menus)));
        $uncoveredRoutes = array_diff(aptd_role_pages($row['level']), aptd_extra_access_pages($primaryMenus));
        $new = json_encode(array_merge($primaryMenus, array_values($uncoveredRoutes)), JSON_THROW_ON_ERROR);
        if ($new !== $row['akses_menu']) {
            $changes[] = ['id' => (int) $row['id_users'], 'old' => $row['akses_menu'], 'new' => $new];
        }
    }
    return ['rows' => $rows, 'changes' => $changes];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== realpath(__FILE__)) {
    return;
}

$option = $argv[1] ?? '--plan';
if ($option !== '--plan' && !preg_match('/^--apply=([a-f0-9]{64})$/D', $option, $match)) {
    fwrite(STDERR, "Gunakan --plan atau --apply=HASH dari rencana yang disetujui.\n");
    exit(2);
}

require dirname(__DIR__) . '/config/koneksi.php';
$apply = $option !== '--plan';
try {
    if ($apply) { $mysqli->begin_transaction(); }
    $plan = aptd_menu_migration_plan($mysqli, $apply);
    $hash = hash('sha256', json_encode([$server2, $database2, $plan], JSON_THROW_ON_ERROR));
    printf("Target %s / %s\nAkun yang perlu dikonversi: %d\nHash rencana: %s\n",
        $server2, $database2, count($plan['changes']), $hash);
    if (!$apply) {
        exit;
    }
    if (!hash_equals($hash, $match[1])) {
        throw new RuntimeException('Rencana berubah. Periksa ulang dengan --plan sebelum menerapkan.');
    }
    $statement = $mysqli->prepare('UPDATE tb_users SET akses_menu = ? WHERE id_users = ? AND BINARY akses_menu = ?');
    foreach ($plan['changes'] as $change) {
        $statement->bind_param('sis', $change['new'], $change['id'], $change['old']);
        $statement->execute();
        if ($statement->affected_rows !== 1) {
            throw new RuntimeException('Data akun berubah selama konversi.');
        }
    }
    $statement->close();
    $mysqli->commit();
    printf("Konversi tersimpan untuk %d akun.\n", count($plan['changes']));
} catch (Throwable $exception) {
    if ($apply) { $mysqli->rollback(); }
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
