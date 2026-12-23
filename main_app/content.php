<?php
$routes = aptd_get_routes();
$levelLogin = isset($_SESSION['level']) ? $_SESSION['level'] : '';

if (!isset($routes[$page])) {
    http_response_code(404);
    echo '<div class="alert alert-warning mt-3">Halaman yang diminta tidak ditemukan.</div>';
    return;
}

if (!aptd_can_access($levelLogin, $page)) {
    http_response_code(403);
    echo '<div class="alert alert-danger mt-3">Anda tidak memiliki hak akses ke menu ini.</div>';
    return;
}

require_once __DIR__ . '/' . $routes[$page];
?>
