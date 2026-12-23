<?php

function aptd_sarpras_views()
{
    return [
        'monitoring' => ['label' => 'Dashboard', 'permissions' => ['MONITORING_SUMMARY_VIEW']],
        'pengajuan' => ['label' => 'Daftar Pengajuan', 'permissions' => ['PENGAJUAN_QUEUE_VIEW', 'PENGAJUAN_FILTER_PJ_APPROVED']],
        'laporan' => ['label' => 'Laporan Rekap', 'permissions' => ['LAPORAN_REKAP_VIEW']],
        'users' => ['label' => 'Manajemen User', 'permissions' => ['USER_MANAGEMENT_MANAGE']],
        'audit' => ['label' => 'Log Audit', 'permissions' => ['USER_MANAGEMENT_MANAGE']],
    ];
}

function aptd_sarpras_navigation_items($level)
{
    if (!aptd_can_access($level, 'sarpras')) { return []; }
    try {
        // The module already loaded the same account and permissions for this request.
        if (defined('APTD_ROOT') && function_exists('user')) {
            $account = user();
            if (!$account) { return []; }
            $permissions = $account['permissions'];
        } else {
            $current = aptd_access_current_user();
            $id = (int) ($_SESSION['id_user'] ?? $_SESSION['id_users'] ?? 0);
            $database = getenv('SARPRAS_DB_NAME') ?: 'aptd_rspi';
            if (!preg_match('/^[a-zA-Z0-9_]+$/D', $database) || $database === (getenv('DB_DATABASE2') ?: 'sik9')) { return []; }
            $db = new PDO('mysql:host=' . (getenv('SARPRAS_DB_HOST') ?: '192.168.1.108')
                . ';port=' . (getenv('SARPRAS_DB_PORT') ?: '3306') . ';dbname=' . $database . ';charset=utf8mb4',
                getenv('SARPRAS_DB_USER') ?: 'root', getenv('SARPRAS_DB_PASSWORD') ?: '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 3]);
            $statement = $db->prepare('SELECT is_active, permissions_json FROM sipensa_users_ext WHERE id_user=?');
            $statement->execute([$id]);
            $record = $statement->fetch();
            if ($record && !$record['is_active']) { return []; }
            $permissions = $record ? json_decode($record['permissions_json'], true) : [];
            if (!$record && $current['level'] === 'admin') {
                $permissions = array_merge(...array_column(aptd_sarpras_views(), 'permissions'));
            }
        }
        if (!is_array($permissions)) { return []; }
        $items = [];
        foreach (aptd_sarpras_views() as $view => $definition) {
            if (!array_intersect($permissions, $definition['permissions'])) { continue; }
            $items['sarpras:' . $view] = ['page' => 'sarpras', 'view' => $view, 'label' => $definition['label'],
                'url' => 'main_app.php?page=sarpras&view=' . rawurlencode($view)];
        }
        return $items;
    } catch (Throwable $exception) {
        error_log('APTD navigasi Sarpras: ' . $exception->getMessage());
        return [];
    }
}

function aptd_menu_item_is_current(array $item, $page, $view = null)
{
    if ($item['page'] !== $page) { return false; }
    if (!isset($item['view'])) { return true; }
    $view = $view ?? (is_string($_GET['view'] ?? null) ? $_GET['view'] : 'monitoring');
    return $item['view'] === ($view === 'detail' ? 'pengajuan' : $view);
}
