<?php
// Loaded after config/koneksi.php, which reads the application's .env.
function aptd_cuti_connection()
{
    $host = getenv('CUTI_DB_HOST') ?: '192.168.1.108';
    $name = getenv('CUTI_DB_NAME') ?: 'aptd_rspi';
    if (strtolower($name) === 'sik9' || $name === (getenv('DB_DATABASE2') ?: 'sik9')) {
        throw new RuntimeException('Koneksi cuti harus terpisah dari database sumber SIMRS.');
    }
    $db = mysqli_init();
    $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    $db->real_connect($host, getenv('CUTI_DB_USER') ?: 'root', getenv('CUTI_DB_PASSWORD') ?: '', $name,
        (int) (getenv('CUTI_DB_PORT') ?: 3306));
    $db->set_charset('utf8mb4');
    return $db;
}
