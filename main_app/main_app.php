<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (!isset($mysqli)) { require_once __DIR__ . '/../config/koneksi.php'; }
require_once __DIR__ . '/../config/akses.php';

if (!isset($_SESSION['login_aptd_rspi']) || $_SESSION['login_aptd_rspi'] !== true) {
    header('Location: ../login/login.php');
    exit;
}

$currentUser = aptd_access_current_user();
if (empty($currentUser['valid'])) {
    header('Location: ../login/logout.php');
    exit;
}
$page = $_GET['page'] ?? '';
$page = $page === '' ? aptd_entry_page() : (is_string($page) ? $page : '_invalid');
$namaLogin = isset($_SESSION['nama_lengkap']) ? $_SESSION['nama_lengkap'] : 'Pengguna';
$levelLogin = isset($_SESSION['level']) ? $_SESSION['level'] : '-';

if ($page === 'sarpras') { require __DIR__.'/page/t_sarpras/request.php'; }

// Process cuti forms before output so redirects and HTTP errors remain valid.
if ($page === 'cuti_dashboard') { require __DIR__ . '/page/t_cuti/request.php'; }

if (strpos($page, 'export_') === 0) {
    $routes = aptd_get_routes();

    if (!isset($routes[$page])) {
        http_response_code(404);
        echo 'Halaman export yang diminta tidak ditemukan.';
        exit;
    }

    if (!aptd_can_access($levelLogin, $page)) {
        http_response_code(403);
        echo 'Anda tidak memiliki hak akses ke export ini.';
        exit;
    }

    require_once($routes[$page]);
    exit;
}

$menuSections = aptd_visible_menu_sections($levelLogin);
$canOpenHome = aptd_can_access($levelLogin, 'beranda');
$topbarTitle = $page === 'beranda' ? 'Beranda' : 'APTD RSPI';
foreach ($menuSections as $section) {
    foreach ($section['items'] as $item) {
        if (aptd_menu_item_is_current($item, $page, $sarprasView ?? null)) {
            $topbarTitle = ($page === 'sarpras' ? 'Penunjang Sarana & Prasarana / ' : '') . $item['label'];
            break 2;
        }
    }
}
$routeStatus = !isset(aptd_get_routes()[$page]) ? 404 : (aptd_can_access($levelLogin, $page) ? 200 : 403);
if ($page === 'cuti_dashboard' && isset($cutiStatus)) { $routeStatus = $cutiStatus; }
if ($page === 'sarpras' && isset($sarprasStatus)) { $routeStatus = $sarprasStatus; }
http_response_code($routeStatus);
?>
<!DOCTYPE html>
<html lang="id">
    <head>
        <title>APLIKASI TARIKAN DATA RSPI</title>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <meta name="description" content="">
        <meta name="author" content="">

        <link rel="icon" type="image/png" href="../assets/assets-admin/img/logo1.png?v=20260706">
        <link href="../assets/assets-admin/css/bootstrap.min.css" rel="stylesheet">
        <link href="../assets/assets-admin/css/dataTables.bootstrap4.min.css" rel="stylesheet">
        <link href="../assets/assets-admin/css/style.css" rel="stylesheet">
        <link href="<?= in_array($page, ['cuti_dashboard', 'sarpras'], true) ? '../assets/assets-admin/vendor/select2/select2.min.css' : 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css' ?>" rel="stylesheet">
        <link href="../assets/assets-admin/css/bootstrap-datepicker.css" rel="stylesheet">
        <link href="../assets/assets-admin/css/glyphicon.css" rel="stylesheet" type="text/css">
        <?php if ($page !== 'sarpras'): ?><link href="https://unpkg.com/gijgo@1.9.13/css/gijgo.min.css" rel="stylesheet" type="text/css"><?php endif; ?>

        <link href="../assets/assets-admin/css/aptd-shell.css?v=<?= filemtime(__DIR__ . '/../assets/assets-admin/css/aptd-shell.css') ?>" rel="stylesheet">
        <link href="../assets/assets-admin/css/aptd-tables.css?v=<?= filemtime(__DIR__ . '/../assets/assets-admin/css/aptd-tables.css') ?>" rel="stylesheet">
        <?php if ($page === 'sarpras'): ?>
        <link href="../assets/sarpras/aptd.css?v=<?= filemtime(__DIR__ . '/../assets/sarpras/aptd.css') ?>" rel="stylesheet">
        <script src="../assets/sarpras/app.js?v=<?= filemtime(__DIR__ . '/../assets/sarpras/app.js') ?>" defer></script>
        <?php endif; ?>
    </head>
    <body>
        <a class="aptd-skip" href="#pages">Lewati ke konten</a>
        <div class="aptd-layout" id="aptdLayout">
            <?php require __DIR__ . "/sidebar.php"; ?>
            <div class="aptd-main" id="aptdMain">
                <header class="aptd-topbar">
                    <div class="aptd-topbar-start">
                        <button type="button" class="aptd-toggle" id="aptdSidebarToggle" aria-label="Buka navigasi" aria-controls="aptdSidebar" aria-expanded="false"><span class="glyphicon glyphicon-menu-hamburger" aria-hidden="true"></span></button>
                        <span class="aptd-topbar-title"><?= aptd_shell_html($topbarTitle) ?></span>
                    </div>
                    <div class="aptd-topbar-user">
                        <div class="aptd-account">
                            <span class="aptd-avatar glyphicon glyphicon-user" aria-hidden="true"></span>
                            <div class="aptd-profile"><strong><?= aptd_shell_html($namaLogin) ?></strong><span><?= aptd_shell_html($levelLogin) ?></span></div>
                        </div>
                        <a class="aptd-logout" href="../login/logout.php"><span class="glyphicon glyphicon-log-out" aria-hidden="true"></span> Logout</a>
                    </div>
                </header>
                <main class="aptd-content" id="pages" tabindex="-1"><?php require __DIR__ . "/content.php"; ?></main>
                <footer class="aptd-footer">&copy; <?= date("Y") ?> IT-RSPI &middot; Aplikasi Tarikan Data RSPI</footer>
            </div>
        </div>
        <script src="../assets/assets-admin/js/aptd-shell.js"></script>
        <script src="../assets/assets-admin/js/jquery-3.4.1.js"></script>
        <script src="../assets/assets-admin/js/popper.min.js"></script>
        <script src="../assets/assets-admin/js/bootstrap.min.js"></script>
        <script src="<?= in_array($page, ['cuti_dashboard', 'sarpras'], true) ? '../assets/assets-admin/vendor/select2/select2.min.js' : 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js' ?>"></script>
        <script src="../assets/assets-admin/js/jquery.dataTables.min.js"></script>
        <script src="../assets/assets-admin/js/dataTables.bootstrap4.min.js"></script>
        <script src="../assets/assets-admin/js/bootstrap-datepicker.min.js"></script>
        <script<?= isset($sarprasNonce) ? ' nonce="' . aptd_shell_html($sarprasNonce) . '"' : '' ?>>
            if (window.jQuery && $.fn.dataTable) {
                $.fn.dataTable.defaults.dom = '<"aptd-dt-controls"lf>r<"aptd-dt-viewport"t><"aptd-dt-footer"ip>';
                $(document).on('init.dt', function(event, settings) {
                    if (!document.getElementById('pages').contains(settings.nTable)) { return; }
                    $(settings.nTableWrapper).find('.dataTables_filter input').attr('aria-label', 'Cari dalam tabel');
                });
            }
            function goBack() { window.history.back(); }
            function initDataTable(selector, options) {
                if (!window.jQuery || !$.fn.DataTable) { return false; }
                var initialized = false;
                $(selector).each(function() {
                    if ($.fn.DataTable.isDataTable(this)) {
                        initialized = true;
                        return;
                    }
                    if (!this.tHead || !this.tHead.rows.length || !this.tBodies.length) { return; }
                    var rows = $(this).children('tbody').children('tr');
                    var mergedCells = rows.children().filter(function() { return this.colSpan > 1 || this.rowSpan > 1; });
                    var tableOptions = $.extend(true, {}, options);
                    if (mergedCells.length) {
                        var columns = Array.from(this.tHead.rows[0].cells).reduce(function(count, cell) {
                            return count + cell.colSpan;
                        }, 0);
                        // DataTables can render a no-data row itself, but cannot read a merged tbody cell.
                        if (rows.length !== 1 || rows[0].cells.length !== 1 || mergedCells[0].colSpan !== columns
                            || mergedCells[0].children.length) { return; }
                        var message = $('<div>').text(mergedCells[0].textContent.trim()).html();
                        tableOptions.language = $.extend({}, tableOptions.language, {sEmptyTable: message});
                        rows.remove();
                    }
                    $(this).DataTable(tableOptions);
                    initialized = true;
                });
                return initialized;
            }
            $(document).ready(function() {
                if ($.fn.select2) { $('select.select2').select2({ placeholder: '-Pilih-', allowClear: true, width: '100%' }); }
                setTimeout(function() { $('#info').fadeIn('slow'); }, 0);
                setTimeout(function() { $('#info').fadeOut('slow'); }, 3000);
                var baseLanguage = { decimal: '', sEmptyTable: 'Tidak ada data yang tersedia pada tabel ini', sProcessing: 'Sedang memproses...', sLengthMenu: 'Tampilkan _MENU_ entri', sZeroRecords: 'Tidak ditemukan data yang sesuai', sInfo: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ entri', sInfoEmpty: 'Tidak ada entri', sInfoFiltered: '(disaring dari _MAX_ entri keseluruhan)', sInfoPostFix: '', sSearch: '', searchPlaceholder: 'Cari dalam tabel...', sUrl: '', oPaginate: { sFirst: 'Pertama', sPrevious: 'Sebelumnya', sNext: 'Selanjutnya', sLast: 'Terakhir' } };
                initDataTable('#table1', { paging: false, ordering: true, info: false, language: baseLanguage });
                initDataTable('#table2, #table22, #table4', { lengthChange: false, paging: true, pagingType: 'simple_numbers', scrollCollapse: true, ordering: true, info: true, language: baseLanguage });
                initDataTable('#table3', { searching: true, paging: true, pagingType: 'simple_numbers', scrollCollapse: true, ordering: true, info: false, language: baseLanguage });
            });
        </script>
    </body>
</html>

