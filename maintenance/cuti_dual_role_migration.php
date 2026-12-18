<?php
// Shared by the guarded CLI migration and isolated regression fixtures.
class AptdCutiDualRoleMigration
{
    const SQL = "ALTER TABLE cuti_master_pj\n DROP INDEX user_unique, DROP INDEX nik_unique,\n ADD UNIQUE KEY user_role_unique (id_user_aptd,peran_cuti),\n ADD UNIQUE KEY nik_role_unique (nik_pegawai,peran_cuti)";

    public static function inspect(mysqli $db)
    {
        $table=$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cuti_master_pj'")->fetch_assoc();
        if (!$table || $table['ENGINE']!=='InnoDB') { throw new RuntimeException('cuti_master_pj harus tersedia dan memakai InnoDB.'); }
        $columns=array_column($db->query('SHOW COLUMNS FROM cuti_master_pj')->fetch_all(MYSQLI_ASSOC),null,'Field');
        foreach(['id_pj','id_user_aptd','nik_pegawai','peran_cuti','jabatan_label','is_aktif','created_at','updated_at'] as $column){
            if (!isset($columns[$column]) || $columns[$column]['Null']!=='NO') { throw new RuntimeException('Struktur kolom master tidak sesuai: '.$column); }
        }
        if ($columns['id_pj']['Extra']!=='auto_increment'
            || strtolower($columns['peran_cuti']['Type'])!=="enum('kepegawaian','penanggung_jawab')") {
            throw new RuntimeException('Primary key/ENUM master tidak sesuai.');
        }
        $indexes=[];
        foreach($db->query('SHOW INDEX FROM cuti_master_pj')->fetch_all(MYSQLI_ASSOC) as $index){
            if ((int)$index['Non_unique']===0){
                if ($index['Sub_part']!==null) { throw new RuntimeException('Indeks unik prefix tidak didukung.'); }
                $indexes[$index['Key_name']][(int)$index['Seq_in_index']]=$index['Column_name'];
            }
        }
        foreach($indexes as &$index){ksort($index);$index=array_values($index);}unset($index);
        if (($indexes['PRIMARY'] ?? [])!==['id_pj']) { throw new RuntimeException('Primary key id_pj tidak sesuai.'); }
        foreach([
            'SELECT id_user_aptd FROM cuti_master_pj GROUP BY id_user_aptd,peran_cuti HAVING COUNT(*)>1',
            'SELECT nik_pegawai FROM cuti_master_pj GROUP BY nik_pegawai,peran_cuti HAVING COUNT(*)>1',
            'SELECT id_user_aptd FROM cuti_master_pj GROUP BY id_user_aptd HAVING COUNT(DISTINCT nik_pegawai)>1',
            'SELECT nik_pegawai FROM cuti_master_pj GROUP BY nik_pegawai HAVING COUNT(DISTINCT id_user_aptd)>1'
        ] as $query){
            if ($db->query($query.' LIMIT 1')->num_rows) { throw new RuntimeException('Ditemukan duplikat peran atau pasangan akun/NIK yang tidak konsisten. Periksa data; migrasi tidak mengubah/menghapus baris.'); }
        }
        $old=['PRIMARY'=>['id_pj'],'user_unique'=>['id_user_aptd'],'nik_unique'=>['nik_pegawai']];
        $new=['PRIMARY'=>['id_pj'],'user_role_unique'=>['id_user_aptd','peran_cuti'],'nik_role_unique'=>['nik_pegawai','peran_cuti']];
        ksort($indexes);ksort($old);ksort($new);
        if ($indexes!==$old && $indexes!==$new) { throw new RuntimeException('Indeks master tidak cocok dengan skema lama atau AR-213. Tidak ada perubahan otomatis.'); }
        return ['ready'=>$indexes===$new,'rows'=>(int)$db->query('SELECT COUNT(*) n FROM cuti_master_pj')->fetch_assoc()['n'],
            'database'=>$db->query('SELECT DATABASE() db')->fetch_assoc()['db'],'indexes'=>$indexes];
    }

    public static function apply(mysqli $db)
    {
        $before=self::inspect($db);
        if ($before['ready']) { return $before; }
        // One ALTER replaces both unique constraints; no DML or identity changes.
        $db->query(self::SQL);
        $after=self::inspect($db);
        if (!$after['ready']) { throw new RuntimeException('Verifikasi indeks setelah migrasi gagal.'); }
        return $after;
    }
}
