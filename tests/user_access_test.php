<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require_once $root . '/config/akses.php';
require_once $root . '/main_app/page/t_admin/users_helper.php';
require_once $root . '/maintenance/AR-197-migrate-menu-access.php';
date_default_timezone_set('Asia/Makassar');
$checks = 0;
function access_check($ok, $message)
{
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    $checks++;
}
function access_rejects($callback, $message)
{
    try { $callback(); } catch (InvalidArgumentException $exception) { access_check(true, $message); return; }
    throw new RuntimeException($message);
}
foreach (aptd_get_access_map() as $level => $pages) {
    foreach (array_keys(aptd_get_routes()) as $page) {
        access_check(!aptd_can_access($level, $page), 'Tanpa identitas DB, level tidak memberikan akses');
    }
}
$catalog = aptd_extra_menu_catalog();
access_check(!isset($catalog['users_admin']) && isset($catalog['beranda']), 'Beranda dapat dipilih, administrasi perlu akses penuh');
foreach ($catalog as $menu => $item) {
    access_check(isset(aptd_get_routes()[$menu]), 'Menu memiliki route');
    access_check(in_array($menu, aptd_extra_access_pages([$menu]), true), 'Submenu utama terbawa');
}
access_check(aptd_validate_extra_menus(['data_vaksinasi_haji', 'data_vaksinasi_haji']) === ['data_vaksinasi_haji'], 'Duplikasi menu dinormalisasi');
foreach (['*', ['*', 'beranda'], ['users_admin'], ['export_vaksinasi_haji_pdf'], ['tidak_ada'], [['data_vaksinasi_haji']]] as $bad) {
    access_rejects(function () use ($bad) { aptd_validate_extra_menus($bad); }, 'Payload akses palsu ditolak');
}
foreach ([null, '', 'invalid JSON', '{"0":"beranda"}', '["users_admin","*",["data_vaksinasi_haji"]]'] as $json) {
    access_check(aptd_decode_extra_menus($json) === [], 'Data akses rusak tidak memberi tambahan');
}
access_check(aptd_validate_extra_menus(['*']) === ['*'], 'Wildcard tunggal valid');
access_check(aptd_account_menus('medis', null) === aptd_level_menu_preset('medis'), 'NULL memakai preset');
access_check(aptd_account_menus('medis', '[]') === [], 'Array kosong mencabut semua menu');
access_check(in_array('export_vaksinasi_haji_pdf', aptd_extra_access_pages(['data_vaksinasi_haji']), true), 'PDF terkait terbawa');
access_check(!in_array('export_diare', aptd_extra_access_pages(['data_vaksinasi_haji']), true), 'Ekspor lain tidak ikut terbuka');
access_check(aptd_direct_report_pages('page/t_klinis/t_kode_penyakit/export_kode_penyakit.php', ['mode' => 'ranap_bedah']) === ['data_pasien_kode_penyakit_bedah_ranap'], 'Ekspor diperiksa per mode');
access_check(aptd_direct_report_pages('page/t_klinis/t_kode_penyakit/kode_penyakit_details.php', ['mode' => 'invalid']) === [], 'Mode palsu ditolak');
access_check(aptd_direct_report_pages('page/t_non_klinis/keuangan/laporan_keuangan_ranap_helper.php', []) === [], 'Helper bukan endpoint');

if (in_array('--db', $argv, true)) {
    $withStatus = !in_array('--legacy-schema', $argv, true);
    require $root . '/config/koneksi.php';
    // Hanya koneksi ini melihat tabel sementara, bukan akun produksi.
    $mysqli->query('CREATE TEMPORARY TABLE tb_users (id_users INT PRIMARY KEY AUTO_INCREMENT, nama_lengkap VARCHAR(100), username VARCHAR(100) UNIQUE, password VARCHAR(100), jabatan VARCHAR(100), level VARCHAR(30), tgl_log DATETIME, jam_log TIME, akses_menu TEXT NULL) ENGINE=InnoDB');
    $mysqli->query('CREATE TEMPORARY TABLE pegawai (nik VARCHAR(20) PRIMARY KEY, nama VARCHAR(50) NOT NULL, jbtn VARCHAR(25) NOT NULL, stts_aktif VARCHAR(15) NOT NULL) ENGINE=InnoDB');
    try {
        $mysqli->query("INSERT INTO tb_users (id_users,nama_lengkap,username,password,jabatan,level) VALUES (1,'Admin Uji','admin_uji',MD5('secret12'),'Uji','admin'),(2,'Medis Uji','medis_uji',MD5('secret12'),'Uji','medis')");
        if ($withStatus) {
            $mysqli->query('ALTER TABLE tb_users ADD COLUMN is_aktif TINYINT(1) NULL DEFAULT 1');
            $column = aptd_user_active_column($mysqli);
            access_check($column['Null'] === 'YES' && (string) $column['Default'] === '1', 'Skema status AR-202 nullable dan default 1');
            access_check($mysqli->query('SELECT COUNT(*) AS total FROM tb_users WHERE is_aktif = 1')->fetch_assoc()['total'] === '2', 'Akun yang sudah ada mendapat status aktif saat migrasi');
        }
        $_SESSION = ['login_aptd_rspi' => true, 'id_user' => 1, 'level' => 'admin', 'user_admin_csrf' => 'fixture-csrf'];
        aptd_access_current_user(true);
        $levels = array_keys(aptd_get_access_map());
        $mysqli->query("INSERT INTO pegawai VALUES ('000182','Sari Uji','Staf Uji','AKTIF'),
            ('000183','Sari Uji Lama','Staf Uji','KELUAR'),('000184','Sari Uji Cuti','Staf Uji','CUTI'),
            ('000185','Sari Uji Luar','Staf Uji','TENAGA LUAR'),('000186','Pegawai 10%_! Uji','Medis','AKTIF')");
        foreach (['Sa', ['Sari'], str_repeat('a', 51)] as $term) {
            access_check(aptd_admin_search_active_employees($mysqli, $term) === [], 'Pencarian AR-201 menolak input di luar batas');
        }
        $employees = aptd_admin_search_active_employees($mysqli, '  ari ');
        access_check($employees === [['nama' => 'Sari Uji', 'nik' => '000182', 'jbtn' => 'Staf Uji']], 'AR-201 mencari nama, hanya hasil status AKTIF, NIK tetap teks');
        access_check(array_column(aptd_admin_search_active_employees($mysqli, '%_!'), 'nik') === ['000186'], 'Karakter LIKE diperlakukan literal');
        $employee = $employees[0];
        $input = [
            'action' => 'create', 'nama_lengkap' => $employee['nama'], 'username' => $employee['nik'],
            'password' => $employee['nik'], 'jabatan' => $employee['jbtn'], 'level' => 'users',
            'akses_menu' => ['data_vaksinasi_haji'], 'csrf_token' => 'fixture-csrf',
        ];
        aptd_admin_write_user($mysqli, $input, 1, $levels);
        $created = $mysqli->query("SELECT * FROM tb_users WHERE username='000182'")->fetch_assoc();
        access_check($created['nama_lengkap'] === $employee['nama'] && $created['jabatan'] === $employee['jbtn'] && $created['level'] === 'users', 'Data autofill dan level Users tersimpan');
        access_check(hash_equals(md5('000182'), $created['password']), 'Password NIK disimpan sebagai hash autentikasi aplikasi');
        if ($withStatus) {
            access_check((int) $created['is_aktif'] === 1, 'Tambah User menyimpan status aktif');
        }
        access_rejects(function () use ($mysqli, $input, $levels) { aptd_admin_write_user($mysqli, $input, 1, $levels); }, 'NIK yang sudah menjadi username tidak bisa didaftarkan ulang');
        access_check(aptd_decode_extra_menus($created['akses_menu']) === ['data_vaksinasi_haji'], 'Daftar izin disimpan saat create');
        $userId = (int) $created['id_users'];
        $_SESSION = ['login_aptd_rspi' => true, 'id_user' => $userId, 'level' => 'users'];
        aptd_access_current_user(true);
        access_check(aptd_can_access('users', 'data_vaksinasi_haji') && aptd_can_access('users', 'export_vaksinasi_haji_pdf'), 'Akun dapat membuka halaman dan PDF terkait');
        access_check(!aptd_can_access('users', 'beranda') && !aptd_can_access('users', 'diare_data') && !aptd_can_access('users', 'users_admin'), 'Hanya menu terpilih yang dibuka');
        if ($withStatus) {
            foreach (['0', 'NULL'] as $inactive) {
                $mysqli->query("UPDATE tb_users SET is_aktif = $inactive WHERE id_users = $userId");
                aptd_access_current_user(true);
                access_check(!aptd_can_access('users', 'data_vaksinasi_haji') && !aptd_can_access('users', 'export_vaksinasi_haji_pdf'), 'Sesi lama berhenti mengakses laporan saat status bukan 1');
            }
            $mysqli->query('UPDATE tb_users SET is_aktif = 1 WHERE id_users = ' . $userId);
            aptd_access_current_user(true);
        }
        access_rejects(function () use ($mysqli, $input, $userId, $levels) { aptd_admin_write_user($mysqli, $input, $userId, $levels); }, 'Nonadmin tidak dapat menyimpan user');
        $_SESSION = ['login_aptd_rspi' => true, 'id_user' => 1, 'level' => 'admin', 'user_admin_csrf' => 'fixture-csrf'];
        aptd_access_current_user(true);
        $update = array_merge($input, ['action' => 'update', 'id_users' => (string) $userId, 'password' => '', 'level' => 'medis', 'akses_menu' => ['data_vaksinasi_haji', 'adime_gizi']]);
        aptd_admin_write_user($mysqli, $update, 1, $levels);
        access_check($mysqli->query('SELECT password FROM tb_users WHERE id_users=' . $userId)->fetch_assoc()['password'] === $created['password'], 'Password kosong tidak mengubah hash');
        $_SESSION = ['login_aptd_rspi' => true, 'id_user' => $userId, 'level' => 'users'];
        aptd_access_current_user(true);
        access_check($_SESSION['level'] === 'medis' && !aptd_can_access('users', 'diare_data') && aptd_can_access('users', 'adime_gizi'), 'Preset yang dicabut tetap tertutup tanpa login ulang');
        $_SESSION = ['login_aptd_rspi' => true, 'id_user' => 1, 'level' => 'admin', 'user_admin_csrf' => 'fixture-csrf'];
        aptd_access_current_user(true);
        $update['akses_menu'] = [];
        aptd_admin_write_user($mysqli, $update, 1, $levels);
        $_SESSION = ['login_aptd_rspi' => true, 'id_user' => $userId, 'level' => 'medis'];
        aptd_access_current_user(true);
        access_check(!aptd_can_access('medis', 'diare_data') && !aptd_can_access('medis', 'data_vaksinasi_haji') && !aptd_can_access('medis', 'export_vaksinasi_haji_pdf'), 'Pencabutan menutup halaman dan PDF');
        $_SESSION = ['login_aptd_rspi' => true, 'id_user' => 1, 'level' => 'admin', 'user_admin_csrf' => 'fixture-csrf'];
        aptd_access_current_user(true);
        $update['akses_menu'] = ['*'];
        aptd_admin_write_user($mysqli, $update, 1, $levels);
        $_SESSION = ['login_aptd_rspi' => true, 'id_user' => $userId, 'level' => 'medis'];
        aptd_access_current_user(true);
        foreach (array_keys(aptd_get_routes()) as $route) {
            access_check(aptd_can_access('medis', $route), 'Wildcard membuka semua rute terdaftar');
        }
        access_check(!aptd_can_access('medis', 'bukan_route'), 'Wildcard tidak membuka rute yang tidak terdaftar');
        $_SESSION = ['login_aptd_rspi' => true, 'id_user' => 1, 'level' => 'admin', 'user_admin_csrf' => 'fixture-csrf'];
        aptd_access_current_user(true);
        aptd_admin_write_user($mysqli, array_merge($update, ['id_users' => '2', 'username' => 'medis_uji', 'akses_menu' => ['rekap_pasien_prmrj']]), 1, $levels);
        $plan = aptd_menu_migration_plan($mysqli);
        access_check(count($plan['changes']) === 1, 'Migrasi hanya memilih akun dengan daftar lama');
        $planMenus = aptd_decode_extra_menus($plan['changes'][0]['new']);
        $before = array_unique(array_merge(aptd_role_pages('medis'), aptd_extra_access_pages(['rekap_pasien_prmrj'])));
        $after = aptd_extra_access_pages($planMenus);
        access_check(!array_diff($before, $after) && !array_diff($after, $before), 'Izin sebelum dan sesudah migrasi identik');
        access_check(in_array('rekap_pasien_prmrj_detail', $after, true), 'Akses detail mengikuti menu');
        $update['akses_menu'] = [];
        foreach ([['csrf_token' => 'bad'], ['akses_menu' => ['users_admin']], ['akses_menu' => 'data_vaksinasi_haji'], ['username' => 'medis_uji'], ['id_users' => '99999', 'action' => 'update']] as $bad) {
            $bad = array_merge($update, $bad);
            access_rejects(function () use ($mysqli, $bad, $levels) { aptd_admin_write_user($mysqli, $bad, 1, $levels); }, 'Simpan invalid dibatalkan');
        }
        access_check($mysqli->query('SELECT COUNT(*) AS total FROM tb_users')->fetch_assoc()['total'] === '3', 'Simpan gagal tidak membuat akun tambahan');
        $changeSelf = array_merge($update, ['id_users' => '1']);
        access_rejects(function () use ($mysqli, $changeSelf, $levels) { aptd_admin_write_user($mysqli, $changeSelf, 1, $levels); }, 'Admin tidak menurunkan dirinya sendiri');
        $statusChange = ['action' => 'set_status', 'id_users' => (string) $userId, 'is_aktif' => '0', 'csrf_token' => 'fixture-csrf'];
        if ($withStatus) {
            foreach ([['id_users' => '1'], ['id_users' => '99999'], ['is_aktif' => '2'], ['is_aktif' => ['0']], ['csrf_token' => 'bad']] as $bad) {
                $invalid = array_replace($statusChange, $bad);
                access_rejects(function () use ($mysqli, $invalid, $levels) { aptd_admin_write_user($mysqli, $invalid, 1, $levels); }, 'Perubahan status tidak valid ditolak');
            }
            access_check(aptd_admin_write_user($mysqli, $statusChange, 1, $levels) === 'Akun berhasil dinonaktifkan.', 'Aksi menonaktifkan akun');
            access_check(aptd_admin_write_user($mysqli, $statusChange, 1, $levels) === 'Akun sudah nonaktif.', 'POST ulang tidak membalik status');
            $disabled = $mysqli->query('SELECT * FROM tb_users WHERE id_users=' . $userId)->fetch_assoc();
            access_check((int) $disabled['is_aktif'] === 0 && $disabled['password'] === $created['password']
                && $disabled['akses_menu'] === '["*"]', 'Aksi mengubah status tanpa mengubah kredensial atau hak akses');
            $adminSession = $_SESSION;
            $_SESSION = ['login_aptd_rspi' => true, 'id_user' => $userId, 'level' => 'medis', 'user_admin_csrf' => 'fixture-csrf'];
            aptd_access_current_user(true);
            access_check(!aptd_can_access('medis', 'beranda') && !aptd_can_access('medis', 'export_vaksinasi_haji_pdf'), 'Akun nonaktif dengan akses penuh kehilangan akses sesi');
            $_SESSION = $adminSession;
            aptd_access_current_user(true);
            $statusChange['is_aktif'] = '1';
            access_check(aptd_admin_write_user($mysqli, $statusChange, 1, $levels) === 'Akun berhasil diaktifkan.', 'Aksi mengaktifkan kembali akun');
            access_check((int) $mysqli->query('SELECT is_aktif FROM tb_users WHERE id_users=' . $userId)->fetch_assoc()['is_aktif'] === 1, 'Aktivasi menyimpan status 1');
            $_SESSION = ['login_aptd_rspi' => true, 'id_user' => $userId, 'level' => 'medis', 'user_admin_csrf' => 'fixture-csrf'];
            aptd_access_current_user(true);
            $disableAdmin = array_replace($statusChange, ['id_users' => '1', 'is_aktif' => '0']);
            access_rejects(function () use ($mysqli, $disableAdmin, $userId, $levels) { aptd_admin_write_user($mysqli, $disableAdmin, $userId, $levels); }, 'Wildcard nonadmin tidak memberi izin mengubah status');
            $_SESSION = $adminSession;
            aptd_access_current_user(true);
        } else {
            access_rejects(function () use ($mysqli, $statusChange, $levels) { aptd_admin_write_user($mysqli, $statusChange, 1, $levels); }, 'Aksi status ditolak bila kolom belum tersedia');
        }
        aptd_admin_write_user($mysqli, ['action' => 'delete', 'id_users' => (string) $userId, 'csrf_token' => 'fixture-csrf'], 1, $levels);
        $_SESSION = ['login_aptd_rspi' => true, 'id_user' => $userId, 'level' => 'admin'];
        aptd_access_current_user(true);
        access_check(!aptd_can_access('admin', 'beranda') && !aptd_can_access('admin', 'users_admin'), 'Akun terhapus tidak dapat memakai sesi lama');
    } finally {
        $mysqli->query('DROP TEMPORARY TABLE pegawai');
        $mysqli->query('DROP TEMPORARY TABLE tb_users');
        $_SESSION = [];
        aptd_access_current_user(true);
    }
    echo "Integrasi SQL: tabel sementara saja, tanpa perubahan akun produksi.\n";
}
echo 'PASS ' . $checks . " pemeriksaan akses.\n";
