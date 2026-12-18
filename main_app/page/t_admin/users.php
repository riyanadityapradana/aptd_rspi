<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once dirname(__DIR__, 3) . '/config/akses.php';
if (empty($_SESSION['login_aptd_rspi']) || $_SESSION['login_aptd_rspi'] !== true
    || !aptd_can_access(isset($_SESSION['level']) ? $_SESSION['level'] : '', 'users_admin')) {
    http_response_code(403);
    exit('Hanya admin yang dapat mengelola user dan akses.');
}
require_once dirname(dirname(dirname(__DIR__))) . '/config/koneksi.php';
require_once __DIR__ . '/users_helper.php';
if (empty($_SESSION['user_admin_csrf'])) {
    $_SESSION['user_admin_csrf'] = bin2hex(random_bytes(32));
}

if (($_GET['mode'] ?? '') === 'employee_search') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        echo json_encode(['error' => 'Metode permintaan tidak didukung.']);
        exit;
    }
    if (!hash_equals($_SESSION['user_admin_csrf'], aptd_admin_post_string($_POST, 'csrf_token'))) {
        http_response_code(403);
        echo json_encode(['error' => 'Sesi formulir tidak valid. Muat ulang halaman.']);
        exit;
    }

    try {
        echo json_encode(['employees' => aptd_admin_search_active_employees($mysqli, aptd_admin_post_string($_POST, 'q'))],
            JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        error_log('APTD pencarian pegawai gagal. Kode: ' . $exception->getCode());
        http_response_code(500);
        echo json_encode(['error' => 'Data pegawai gagal dimuat. Coba lagi.']);
    }
    exit;
}

$allowedLevels = ['admin', 'manajemen', 'kepegawaian', 'medis', 'non medis', 'users', 'rekammedis', 'gizi', 'moneta', 'keuangan', 'pemasaran', 'direktur', 'farmasi', 'perawat'];
$levelLabels = [
    'admin' => 'Admin',
    'manajemen' => 'Manajemen',
    'kepegawaian' => 'Kepegawaian',
    'medis' => 'Medis',
    'non medis' => 'Non Medis',
    'users' => 'Users',
    'rekammedis' => 'Rekam Medis',
    'gizi' => 'Gizi',
    'moneta' => 'Moneta',
    'keuangan' => 'Keuangan',
    'direktur' => 'Direktur',
    'farmasi' => 'Farmasi',
    'pemasaran' => 'Pemasaran',
    'perawat' => 'Perawat',
];
$message = '';
$error = '';
$currentUserId = isset($_SESSION['id_user'])
    ? (int) $_SESSION['id_user']
    : (isset($_SESSION['id_users']) ? (int) $_SESSION['id_users'] : 0);

function aptd_admin_user_level_label($level, array $labels)
{
    return isset($labels[$level]) ? $labels[$level] : ucfirst((string) $level);
}

function aptd_admin_user_last_login($tglLog, $jamLog)
{
    $tglLog = trim((string) $tglLog);
    $jamLog = trim((string) $jamLog);
    if ($tglLog === '' || strpos($tglLog, '0000-00-00') === 0) {
        return 'Belum pernah';
    }

    $timestamp = strtotime($tglLog);
    if ($timestamp === false) {
        return $tglLog;
    }

    $time = date('H:i:s', $timestamp);
    if ($time === '00:00:00' && $jamLog !== '' && $jamLog !== '00:00:00') {
        $time = $jamLog;
    }

    return date('d/m/Y', $timestamp) . ' ' . $time;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $message = aptd_admin_write_user($mysqli, $_POST, $currentUserId, $allowedLevels);
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('APTD simpan user: ' . $exception->getMessage());
        $error = 'User belum dapat disimpan. Silakan coba kembali.';
    }
}

$users = [];
$showStatus = aptd_user_has_active_status($mysqli);
$canChangeStatus = $showStatus && ($_SESSION['level'] ?? '') === 'admin';
$statusColumn = $showStatus ? ', is_aktif' : '';
$result = $mysqli->query("SELECT id_users, nama_lengkap, username, jabatan, level, tgl_log, jam_log, akses_menu$statusColumn FROM tb_users ORDER BY id_users ASC");
while ($row = $result->fetch_assoc()) {
    $users[] = $row;
}
?>
<style>
    .user-admin-page{padding:22px 0 34px;color:#17365d}
    .user-admin-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:18px}
    .user-admin-title{display:flex;align-items:center;gap:12px;margin:0 0 5px;font-size:22px;font-weight:800;color:#14375e}
    .user-admin-title:after{content:"";display:block;width:300px;max-width:28vw;height:1px;background:#b9cbe0}
    .user-admin-subtitle{margin:0;color:#607899;font-size:13px}
    .user-add-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;height:39px;padding:0 20px;border:0;border-radius:8px;background:#2c6fab;color:#fff;font-size:13px;font-weight:800;white-space:nowrap}
    .user-add-btn:hover{background:#215b8e;color:#fff}
    .user-search-bar{display:flex;align-items:center;gap:13px;padding:15px 20px;margin-bottom:20px;border:1px solid #dce6f1;border-radius:8px;background:#fff;box-shadow:0 8px 20px rgba(47,77,112,.08)}
    .user-search-label{margin:0;color:#526d90;font-size:13px;font-weight:700;white-space:nowrap}
    .user-search-wrap{position:relative;width:380px;max-width:100%}
    .user-search-input{width:100%;height:35px;padding:7px 12px 7px 34px;border:1px solid #c7d5e5;border-radius:7px;background:#f7f9fc;color:#253d5d;font-size:13px}
    .user-search-icon{position:absolute;left:12px;top:10px;color:#6c85a5;font-size:13px}
    .user-count{margin-left:auto;color:#587292;font-size:13px;font-weight:800;white-space:nowrap}
    .user-table-panel{overflow:hidden;border:1px solid #d5e1ed;border-radius:8px;background:#fff;box-shadow:0 10px 24px rgba(47,77,112,.1)}
    .user-table-title{padding:16px 22px;background:#1e4268;color:#fff;font-size:15px;font-weight:800}
    .user-table-scroll{overflow-x:auto}
    .user-table{width:100%;min-width:1040px;margin:0!important;border-collapse:collapse;color:#17365d}
    .user-table th{padding:11px 14px;border:0;border-bottom:1px solid #c7d5e5;background:#edf2f7;color:#607899;font-size:12px;font-weight:800;text-align:center;text-transform:uppercase}
    .user-table td{padding:10px 14px;border:0;border-bottom:1px solid #e4ebf3;vertical-align:middle;font-size:13px}
    .user-table tbody tr:last-child td{border-bottom:0}
    .user-table tbody tr:hover td{background:#f8fbff}
    .user-name{font-weight:800;color:#122f52}
    .user-you{display:inline-flex;margin-left:7px;padding:3px 7px;border-radius:999px;background:#daf5e4;color:#14723a;font-size:10px;font-weight:800;vertical-align:middle}
    .user-level{display:inline-flex;align-items:center;justify-content:center;padding:5px 10px;border-radius:999px;font-size:11px;font-weight:800;white-space:nowrap}
    .level-admin{background:#ffead4;color:#9b4809}.level-moneta{background:#dcecff;color:#15578f}.level-direktur{background:#efe0ff;color:#5c2788}
    .level-keuangan{background:#dcf5ea;color:#176747}.level-rekammedis{background:#fff2c9;color:#815d00}.level-pemasaran{background:#ffe5f0;color:#9a2c5a}.level-perawat{background:#e4f7ff;color:#126276}.level-default{background:#e8edf4;color:#48617f}
    .user-actions{display:flex;flex-wrap:wrap;justify-content:center;gap:6px}
    .user-actions form{margin:0}
    .user-action-btn{display:inline-flex;align-items:center;justify-content:center;gap:5px;height:29px;padding:0 10px;border-radius:6px;background:#fff;font-size:12px;font-weight:700;white-space:nowrap}
    .user-edit-btn{border:1px solid #8fc7f2;color:#1769a7}.user-edit-btn:hover{background:#edf7ff;color:#125685}
    .user-activate-btn{border:1px solid #9acdaf;color:#176747}.user-activate-btn:hover{background:#eaf7ef;color:#145139}
    .user-deactivate-btn{border:1px solid #ebc680;color:#855009}.user-deactivate-btn:hover{background:#fff5df;color:#694006}
    .user-delete-btn{border:1px solid #f0aaa5;color:#c64c44}.user-delete-btn:hover{background:#fff1f0;color:#a83d36}
    .user-action-btn:disabled{border-color:#d8dee7;color:#687689;background:#f4f6f8;cursor:not-allowed}
    .user-empty{padding:30px!important;text-align:center;color:#7186a1}
    .user-modal .modal-content{border:0;border-radius:8px;box-shadow:0 20px 50px rgba(20,49,82,.22)}
    .user-modal .modal-header{border-bottom:1px solid #e2e8f0;background:#f8fafc}
    .user-modal .modal-title{color:#17375e;font-size:18px;font-weight:800}
    .user-modal label{color:#344f70;font-size:12px;font-weight:800}
    .user-modal .form-control{height:38px;border-color:#cbd8e6;border-radius:6px;font-size:13px}
    .user-modal .modal-footer{border-top:1px solid #e2e8f0}
    .user-modal .modal-dialog{max-width:620px}
    .user-modal .modal-body{max-height:calc(100vh - 180px);overflow-y:auto}
    .user-employee-list{max-height:170px;overflow:auto;padding:4px;margin:5px 0 0;list-style:none;border:1px solid #cbd8e6;border-radius:7px;background:#fff;box-shadow:0 5px 14px rgba(20,49,82,.10)}
    .user-employee-list[hidden],.user-employee-status:empty{display:none}
    .user-employee-list li{padding:7px 9px;border-radius:4px;cursor:pointer;overflow-wrap:anywhere}
    .user-employee-list li:hover,.user-employee-list [aria-selected="true"]{background:#e8f1fc;color:#174780}
    .user-employee-list strong,.user-employee-list small{display:block}
    .user-employee-list small,.user-employee-help,.user-employee-status{color:#536981;font-size:12px}
    .user-access-fieldset legend{font-size:14px;font-weight:700;margin:0}
    .user-access-fieldset label{font-size:13px;display:flex;align-items:flex-start;gap:8px;font-weight:500;margin:0;padding:5px 3px;cursor:pointer}
    .user-access-fieldset input[type=checkbox]{margin-top:3px;accent-color:#245ba3}
    .user-access-fieldset .user-access-full{font-weight:700;margin-bottom:6px}
    .user-access-list{max-height:200px;overflow:auto;border:1px solid #dce5ef;border-radius:6px;padding:9px 11px}
    .user-access-list strong{display:block;font-size:12px;margin:5px 0;color:#3b5370}
    .user-access-list [hidden]{display:none!important}
    .user-modal .select2-selection--multiple{min-height:38px;border-color:#cbd8e6;font-size:13px}
    .user-modal .select2-selection__choice{max-width:100%;white-space:normal;overflow-wrap:anywhere}
    .user-modal .select2-search__field{max-width:100%}
    .user-access-summary{font-size:12px;color:#607899;margin-top:6px}
    .user-access-cell{font-size:12px;white-space:nowrap}
    @media(max-width:767.98px){
        .user-admin-page{padding-top:12px}.user-admin-head{display:block}.user-add-btn{width:100%;margin-top:14px}
        .user-admin-title:after{display:none}.user-search-bar{align-items:stretch;flex-wrap:wrap;padding:13px}.user-search-wrap{width:100%}.user-count{margin-left:0}
    }
</style>

<section class="user-admin-page">
    <div class="user-admin-head">
        <div>
            <h1 class="user-admin-title">Manajemen User</h1>
            <p class="user-admin-subtitle">Kelola akun dan hak akses pengguna aplikasi.</p>
        </div>
        <button type="button" class="user-add-btn" data-toggle="modal" data-target="#modalTambahUser">
            <span class="glyphicon glyphicon-plus" aria-hidden="true"></span>
            Tambah User
        </button>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <div class="user-search-bar">
        <label class="user-search-label" for="userSearch">Cari user:</label>
        <div class="user-search-wrap">
            <span class="glyphicon glyphicon-search user-search-icon" aria-hidden="true"></span>
            <input type="search" id="userSearch" class="user-search-input" placeholder="Nama, username, jabatan, atau level" autocomplete="off">
        </div>
        <span class="user-count" id="userCount"><?php echo count($users); ?> user</span>
    </div>

    <div class="user-table-panel">
        <div class="user-table-title">
            <span class="glyphicon glyphicon-user" aria-hidden="true"></span>
            Daftar User APTD-RSPI
        </div>
        <div class="user-table-scroll">
            <table class="user-table" id="userAdminTable">
                <thead>
                    <tr>
                        <th style="width:62px">No</th>
                        <th>Nama Lengkap</th>
                        <th>Username</th>
                        <th>Jabatan</th>
                        <th style="width:120px">Level</th>
                        <?php if ($showStatus): ?><th>Status</th><?php endif; ?>
                        <th>Akses</th>
                        <th style="width:175px">Login Terakhir</th>
                        <th style="width:<?= $canChangeStatus ? 255 : 145 ?>px">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr><td colspan="<?= $showStatus ? 9 : 8 ?>" class="user-empty">Belum ada data user.</td></tr>
                    <?php else: ?>
                        <?php foreach ($users as $index => $user): ?>
                            <?php
                            $isCurrentUser = (int) $user['id_users'] === $currentUserId;
                            $accountMenus = aptd_account_menus($user['level'], $user['akses_menu']);
                            $levelClass = in_array($user['level'], ['admin', 'moneta', 'direktur', 'keuangan', 'rekammedis', 'pemasaran', 'perawat'], true)
                                ? 'level-' . $user['level']
                                : 'level-default';
                            ?>
                            <tr data-user-row>
                                <td style="text-align:center"><?php echo $index + 1; ?></td>
                                <td class="user-name">
                                    <?php echo htmlspecialchars($user['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>
                                    <?php if ($isCurrentUser): ?><span class="user-you">Anda</span><?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($user['jabatan'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td style="text-align:center">
                                    <span class="user-level <?php echo htmlspecialchars($levelClass, ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars(aptd_admin_user_level_label($user['level'], $levelLabels), ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <?php if ($showStatus): ?>
                                    <td>
                                        <?php $isActive = (int) $user['is_aktif'] === 1; ?>
                                        <span class="badge <?= $isActive ? 'badge-success' : 'badge-secondary' ?>"><?= $isActive ? 'Aktif' : 'Nonaktif' ?></span>
                                    </td>
                                <?php endif; ?>
                                <td class="user-access-cell"><?php echo $accountMenus === ['*'] ? 'Semua menu' : count($accountMenus) . ' menu'; ?></td>
                                <td><?php echo htmlspecialchars(aptd_admin_user_last_login($user['tgl_log'], $user['jam_log']), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>
                                    <div class="user-actions">
                                        <button type="button"
                                                class="user-action-btn user-edit-btn"
                                                data-toggle="modal"
                                                data-target="#modalEditUser"
                                                data-id="<?php echo (int) $user['id_users']; ?>"
                                                data-nama="<?php echo htmlspecialchars($user['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-username="<?php echo htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-jabatan="<?php echo htmlspecialchars($user['jabatan'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-level="<?php echo htmlspecialchars($user['level'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-menus="<?php echo htmlspecialchars(json_encode($accountMenus), ENT_QUOTES, 'UTF-8'); ?>">
                                            <span class="glyphicon glyphicon-pencil" aria-hidden="true"></span>
                                            Edit
                                        </button>
                                        <?php if ($canChangeStatus): ?>
                                            <form method="post" onsubmit="return confirm('<?= $isActive ? 'Nonaktifkan akun ini? Akses pengguna akan dicabut.' : 'Aktifkan kembali akun ini?' ?>');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['user_admin_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="set_status">
                                                <input type="hidden" name="id_users" value="<?= (int) $user['id_users'] ?>">
                                                <input type="hidden" name="is_aktif" value="<?= $isActive ? '0' : '1' ?>">
                                                <button type="submit" class="user-action-btn <?= $isActive ? 'user-deactivate-btn' : 'user-activate-btn' ?>"<?= $isCurrentUser ? ' disabled title="Akun yang sedang digunakan"' : '' ?>>
                                                    <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" onsubmit="return confirm('Hapus user ini?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['user_admin_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id_users" value="<?php echo (int) $user['id_users']; ?>">
                                            <button type="submit" class="user-action-btn user-delete-btn" <?php echo $isCurrentUser ? 'disabled' : ''; ?>>
                                                <span class="glyphicon glyphicon-trash" aria-hidden="true"></span>
                                                Hapus
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade user-modal" id="modalTambahUser" tabindex="-1" role="dialog" aria-labelledby="modalTambahUserLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <form method="post" class="modal-content">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['user_admin_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="create">
                <div class="modal-header">
                    <h2 class="modal-title" id="modalTambahUserLabel">Tambah User</h2>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="form-group" id="createEmployeeField" data-search-url="page/t_admin/users.php?mode=employee_search">
                        <label for="createNama">Nama Lengkap</label>
                        <input type="text" id="createNama" name="nama_lengkap" class="form-control" maxlength="100" autocomplete="off" required
                               role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="createEmployeeOptions" aria-describedby="createEmployeeHelp">
                        <ul id="createEmployeeOptions" class="user-employee-list" role="listbox" aria-label="Pegawai aktif" hidden></ul>
                        <small id="createEmployeeHelp" class="user-employee-help">Ketik minimal 3 karakter untuk mencari pegawai aktif.</small>
                        <div class="user-employee-status" id="createEmployeeStatus" role="status"></div>
                    </div>
                    <div class="form-group"><label for="createUsername">Username</label><input type="text" id="createUsername" name="username" class="form-control" minlength="4" autocomplete="off" required></div>
                    <div class="form-group"><label for="createPassword">Password</label><input type="password" id="createPassword" name="password" class="form-control" minlength="6" autocomplete="new-password" required></div>
                    <div class="form-group"><label for="createJabatan">Jabatan</label><input type="text" id="createJabatan" name="jabatan" class="form-control" required></div>
                    <div class="form-group mb-0">
                        <label for="createLevel">Level</label>
                        <select id="createLevel" name="level" class="form-control" required>
                            <?php foreach ($allowedLevels as $level): ?>
                                <option value="<?php echo htmlspecialchars($level, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $level === 'users' ? ' selected' : ''; ?>><?php echo htmlspecialchars(aptd_admin_user_level_label($level, $levelLabels), ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php aptd_admin_render_access_choices('createAccess', aptd_level_menu_preset('users')); ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan User</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade user-modal" id="modalEditUser" tabindex="-1" role="dialog" aria-labelledby="modalEditUserLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <form method="post" class="modal-content">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['user_admin_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id_users" id="editUserId">
                <div class="modal-header">
                    <h2 class="modal-title" id="modalEditUserLabel">Edit User</h2>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="form-group"><label for="editNama">Nama Lengkap</label><input type="text" id="editNama" name="nama_lengkap" class="form-control" required></div>
                    <div class="form-group"><label for="editUsername">Username</label><input type="text" id="editUsername" name="username" class="form-control" minlength="4" autocomplete="off" required></div>
                    <div class="form-group"><label for="editPassword">Password Baru</label><input type="password" id="editPassword" name="password" class="form-control" minlength="6" autocomplete="new-password" placeholder="Kosongkan jika tidak diubah"></div>
                    <div class="form-group"><label for="editJabatan">Jabatan</label><input type="text" id="editJabatan" name="jabatan" class="form-control" required></div>
                    <div class="form-group mb-0">
                        <label for="editLevel">Level</label>
                        <select id="editLevel" name="level" class="form-control" required>
                            <?php foreach ($allowedLevels as $level): ?>
                                <option value="<?php echo htmlspecialchars($level, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(aptd_admin_user_level_label($level, $levelLabels), ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php aptd_admin_render_access_choices('editAccess'); ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</section>

<script>
    (function() {
        var searchInput = document.getElementById('userSearch');
        var countLabel = document.getElementById('userCount');
        var rows = Array.prototype.slice.call(document.querySelectorAll('[data-user-row]'));

        function filterUsers() {
            var keyword = searchInput ? searchInput.value.toLowerCase().trim() : '';
            var visible = 0;
            rows.forEach(function(row) {
                var dataCells = Array.from(row.cells).slice(0, -1);
                var matches = keyword === '' || dataCells.some(function(cell) {
                    return cell.textContent.toLowerCase().includes(keyword);
                });
                row.style.display = matches ? '' : 'none';
                if (matches) {
                    visible++;
                }
            });
            if (countLabel) {
                countLabel.textContent = visible + ' user';
            }
        }

        if (searchInput) {
            searchInput.addEventListener('input', filterUsers);
        }

        var roleMenus = <?php
            $roleMenus = [];
            foreach ($allowedLevels as $role) {
                $roleMenus[$role] = $role === 'admin' ? ['*'] : aptd_level_menu_preset($role);
            }
            echo json_encode($roleMenus, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        ?>;
        function syncAccess(prefix, menus) {
            var level = document.getElementById(prefix + 'Level');
            var fieldset = document.getElementById(prefix + 'Access');
            var options = Array.from(fieldset.querySelectorAll('input[type=checkbox]'));
            var wildcard = options[0];
            var admin = level.value === 'admin';
            if (menus) {
                options.forEach(function (option) { option.checked = menus.includes(option.value); });
            }
            if (admin) { wildcard.checked = true; }
            wildcard.disabled = admin;
            var selected = 0;
            options.slice(1).forEach(function (option) {
                option.disabled = wildcard.checked;
                if (option.disabled) { option.checked = false; }
                if (option.checked) { selected++; }
            });
            document.getElementById(prefix + 'AccessSummary').textContent = wildcard.checked ? 'Semua menu' : selected + ' menu dipilih';
        }
        ['create', 'edit'].forEach(function (prefix) {
            var level = document.getElementById(prefix + 'Level');
            var fieldset = document.getElementById(prefix + 'Access');
            var search = document.getElementById(prefix + 'AccessSearch');
            level.addEventListener('change', function () { syncAccess(prefix, roleMenus[level.value] || []); });
            fieldset.addEventListener('change', function () { syncAccess(prefix); });
            search.addEventListener('input', function () {
                var term = search.value.trim().toLowerCase();
                fieldset.querySelectorAll('[data-access-group]').forEach(function (group) {
                    var name = group.querySelector('strong').textContent;
                    var found = false;
                    group.querySelectorAll('label').forEach(function (option) {
                        option.hidden = !(name + ' ' + option.textContent).toLowerCase().includes(term);
                        found = found || !option.hidden;
                    });
                    group.hidden = !found;
                });
            });
            syncAccess(prefix, roleMenus[level.value] || []);
        });
        Array.prototype.forEach.call(document.querySelectorAll('.user-edit-btn'), function(button) {
            button.addEventListener('click', function() {
                document.getElementById('editUserId').value = button.getAttribute('data-id') || '';
                document.getElementById('editNama').value = button.getAttribute('data-nama') || '';
                document.getElementById('editUsername').value = button.getAttribute('data-username') || '';
                document.getElementById('editJabatan').value = button.getAttribute('data-jabatan') || '';
                document.getElementById('editLevel').value = button.getAttribute('data-level') || '';
                document.getElementById('editPassword').value = '';
                var search = document.getElementById('editAccessSearch');
                search.value = '';
                search.dispatchEvent(new Event('input'));
                syncAccess('edit', JSON.parse(button.getAttribute('data-menus') || '[]'));
            });
        });
        document.addEventListener('DOMContentLoaded', function() {
            if (window.jQuery) {
                var createModal = document.getElementById('modalTambahUser');
                jQuery(createModal).on('hidden.bs.modal', function () {
                    createModal.querySelector('form').reset();
                    document.getElementById('createAccessSearch').dispatchEvent(new Event('input'));
                    syncAccess('create', roleMenus.users);
                });
            }
            var submitted = <?php
                $submitted = null;
                if ($error !== '' && in_array(aptd_admin_post_string($_POST, 'action'), ['create', 'update'], true)) {
                    $submitted = [];
                    foreach (['action', 'id_users', 'nama_lengkap', 'username', 'jabatan', 'level'] as $key) {
                        $submitted[$key] = aptd_admin_post_string($_POST, $key);
                    }
                    $submitted['akses_menu'] = isset($_POST['akses_menu']) && is_array($_POST['akses_menu'])
                        ? array_values(array_filter($_POST['akses_menu'], 'is_string')) : [];
                }
                echo json_encode($submitted, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
            ?>;
            if (submitted && window.jQuery) {
                var prefix = submitted.action === 'create' ? 'create' : 'edit';
                ['Nama', 'Username', 'Jabatan', 'Level'].forEach(function(field) {
                    var key = field === 'Nama' ? 'nama_lengkap' : field.toLowerCase();
                    document.getElementById(prefix + field).value = submitted[key];
                });
                if (prefix === 'edit') { document.getElementById('editUserId').value = submitted.id_users; }
                syncAccess(prefix, submitted.akses_menu);
                jQuery(prefix === 'create' ? '#modalTambahUser' : '#modalEditUser').modal('show');
            }
        });
    })();
</script>
<script src="../assets/assets-admin/js/users-employee-search.js?v=<?= filemtime(dirname(__DIR__, 3) . '/assets/assets-admin/js/users-employee-search.js') ?>"></script>
