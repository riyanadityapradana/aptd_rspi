<?php
if (!isset($sarprasView) || !function_exists('render_page')) {
    echo '<div class="alert alert-danger">Layanan Sarpras belum tersedia. Hubungi administrator.</div>';
    return;
}
ob_start();
try {
    render_page($sarprasView, $sarprasData, $sarprasMessage, $sarprasError);
    echo ob_get_clean();
} catch (Throwable $exception) {
    ob_end_clean();
    error_log((string) $exception);
    echo '<div class="alert alert-danger">Layanan Sarpras belum tersedia. Hubungi administrator.</div>';
}
