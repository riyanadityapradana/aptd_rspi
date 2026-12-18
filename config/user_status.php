<?php

function aptd_user_active_column($connection)
{
    $result = $connection->query("SHOW COLUMNS FROM tb_users WHERE Field = 'is_aktif'");
    if (!$result) {
        throw new RuntimeException('Status akun tidak dapat diperiksa.');
    }
    $column = $result->fetch_assoc();
    $result->free();
    return $column;
}

function aptd_user_has_active_status($connection)
{
    static $checked;
    if ($checked === null) {
        $checked = new SplObjectStorage();
    }
    if (!$checked->contains($connection)) {
        $checked[$connection] = (bool) aptd_user_active_column($connection);
    }
    return $checked[$connection];
}
