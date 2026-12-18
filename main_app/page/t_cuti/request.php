<?php
require_once __DIR__ . '/../../../config/cuti.php';
require_once __DIR__ . '/service.php';

$cutiError = '';
$cutiActor = null;
$cutiService = null;
$cutiTab = isset($_GET['tab']) && is_string($_GET['tab']) ? $_GET['tab'] : 'cuti';
if (!in_array($cutiTab, ['cuti','master','mapping','audit','recap'], true)) { $cutiTab = 'cuti'; }
try {
    $cutiService = new AptdCutiService($mysqli, aptd_cuti_connection());
    $cutiService->ready();
    $cutiActor = $cutiService->actor();
    if (($cutiTab==='master' && !AptdCutiService::manager($cutiActor))
        || ($cutiTab==='recap' && !AptdCutiService::canRecap($cutiActor))
        || ($cutiTab === 'audit' && $cutiActor['role'] !== 'ADMIN')) {
        throw new CutiForbidden('Anda tidak memiliki akses ke fitur ini.');
    }
    if (empty($_SESSION['cuti_csrf'])) { $_SESSION['cuti_csrf'] = bin2hex(random_bytes(32)); }
    if ($cutiTab==='recap' && !isset($_GET['download']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET')==='GET') {
        $cutiRecap=$cutiService->recap($_GET);
    }
    if (isset($_GET['download'])) {
        if ($cutiTab!=='recap' || AptdCutiService::text($_GET,'download',12)!=='pdf' || ($_SERVER['REQUEST_METHOD'] ?? 'GET')!=='GET') {
            throw new InvalidArgumentException('Permintaan export rekap tidak valid.');
        }
        $report=$cutiService->recap($_GET,true);
        require_once __DIR__.'/recap_pdf.php';
        $pdf=aptd_cuti_recap_pdf($report);
        $cutiService->audit($cutiActor,'EXPORT_RECAP_PDF',(string)$report['year'],['employees'=>$report['count'],'days'=>$report['grand_total'],
            'bangsal'=>$report['selected_departments'],'scope_type'=>$report['scope_type'],'nik_pj'=>$report['scope_nik'],'nama'=>$report['name_search']]);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="rekap_cuti_'.$report['year'].'.pdf"');
        header('Content-Length: '.strlen($pdf));
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        echo $pdf;
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $_SESSION['cuti_flash'] = $cutiService->mutate($_POST);
        $redirect = ['page'=>'cuti_dashboard','tab'=>$cutiTab];
        foreach (['nik_pj','search','mapped','filter_status','filter_urgensi','dari','sampai','p','tahun'] as $key) {
            if (isset($_GET[$key]) && is_string($_GET[$key])) { $redirect[$key] = $_GET[$key]; }
        }
        header('Location: main_app.php?' . http_build_query($redirect), true, 303);
        exit;
    }
} catch (Throwable $e) {
    $cutiStatus = $e instanceof CutiForbidden ? 403 : ($e instanceof InvalidArgumentException ? 422 : 503);
    $cutiError = $cutiStatus === 503 ? 'Modul cuti belum siap atau koneksi database sedang tidak tersedia. Hubungi administrator.' : $e->getMessage();
    if ($cutiStatus === 503) { error_log('APTD cuti: ' . $e->getMessage()); }
    try {
        if ($cutiService) { $cutiService->denial($cutiError, $cutiStatus === 403 ? 'ACCESS_DENIED' : 'ACTION_REJECTED'); }
    } catch (Throwable $logError) { error_log('APTD cuti audit unavailable: ' . $logError->getMessage()); }
}
