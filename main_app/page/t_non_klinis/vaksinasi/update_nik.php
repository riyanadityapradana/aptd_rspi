<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function aptd_vh_nik_response($status, $payload)
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    aptd_vh_nik_response(405, ['success' => false, 'message' => 'Gunakan POST.']);
}
if (empty($_SESSION['login_aptd_rspi']) || $_SESSION['login_aptd_rspi'] !== true) {
    aptd_vh_nik_response(403, ['success' => false, 'message' => 'Akses ditolak.']);
}
require_once dirname(__DIR__, 4) . '/config/akses.php';
require_once __DIR__ . '/vaksinasi_haji_helper.php';
if (!aptd_vh_can_edit_nik()) {
    aptd_vh_nik_response(403, ['success' => false, 'message' => 'Hanya admin yang dapat mengubah NIK.']);
}
$token = $_POST['csrf_token'] ?? null;
if (!is_string($token) || empty($_SESSION['vh_nik_csrf']) || !hash_equals($_SESSION['vh_nik_csrf'], $token)) {
    aptd_vh_nik_response(403, ['success' => false, 'message' => 'Sesi formulir tidak valid. Muat ulang halaman.']);
}
require_once dirname(__DIR__, 4) . '/config/koneksi.php';
try {
    $nik = aptd_vh_update_nik($mysqli, $_POST['no_rkm_medis'] ?? null, $_POST['no_rawat'] ?? null,
        $_POST['old_nik'] ?? null, $_POST['nik'] ?? null);
    aptd_vh_nik_response(200, ['success' => true, 'nik' => $nik]);
} catch (InvalidArgumentException $exception) {
    aptd_vh_nik_response(422, ['success' => false, 'message' => $exception->getMessage()]);
} catch (Throwable $exception) {
    $status = in_array($exception->getCode(), [404, 409], true) ? $exception->getCode() : 500;
    if ($status === 500) { error_log('APTD update NIK vaksinasi gagal: ' . get_class($exception)); }
    aptd_vh_nik_response($status, ['success' => false, 'message' => $status === 500
        ? 'NIK belum dapat disimpan. Silakan coba kembali.' : $exception->getMessage()]);
}
