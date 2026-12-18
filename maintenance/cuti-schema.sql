CREATE TABLE IF NOT EXISTS cuti_master_pj (
 id_pj INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 id_user_aptd INT NOT NULL,
 nik_pegawai VARCHAR(20) NOT NULL,
 peran_cuti ENUM('KEPEGAWAIAN','PENANGGUNG_JAWAB') NOT NULL,
 jabatan_label VARCHAR(100) NOT NULL,
 is_aktif TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY user_role_unique (id_user_aptd,peran_cuti), UNIQUE KEY nik_role_unique (nik_pegawai,peran_cuti)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cuti_mapping_pegawai (
 id_mapping INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 nik_pj VARCHAR(20) NOT NULL,
 nik_pegawai VARCHAR(20) NOT NULL,
 created_by_nik VARCHAR(20) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY pj_pegawai_unique (nik_pj, nik_pegawai), KEY pegawai_idx (nik_pegawai)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cuti_verifikasi (
 id_verifikasi INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 no_pengajuan VARCHAR(17) NOT NULL,
 nik_pengaju VARCHAR(20) NOT NULL,
 source_hash CHAR(64) NOT NULL,
 status_pj ENUM('MENUNGGU','DISETUJUI','DITOLAK') NOT NULL DEFAULT 'MENUNGGU',
 nik_verifikator_pj VARCHAR(20) NULL,
 catatan_pj VARCHAR(255) NULL,
 waktu_verif_pj DATETIME NULL,
 status_kepegawaian ENUM('MENUNGGU','DISETUJUI','DITOLAK') NOT NULL DEFAULT 'MENUNGGU',
 nik_verifikator_sdm VARCHAR(20) NULL,
 catatan_sdm VARCHAR(255) NULL,
 waktu_verif_sdm DATETIME NULL,
 sync_status ENUM('NONE','PENDING','DONE','CONFLICT') NOT NULL DEFAULT 'NONE',
 sync_error VARCHAR(255) NULL,
 synced_at DATETIME NULL,
 UNIQUE KEY pengajuan_unique (no_pengajuan), KEY tahap_idx (status_pj,status_kepegawaian),
 KEY sync_idx (sync_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cuti_audit_log (
 id_log BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 nik_aktor VARCHAR(20) NOT NULL,
 nama_aktor VARCHAR(100) NOT NULL,
 peran_aktor VARCHAR(50) NOT NULL,
 aksi VARCHAR(60) NOT NULL,
 target_ref VARCHAR(50) NULL,
 detail_json LONGTEXT NOT NULL,
 ip_address VARCHAR(45) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY aktor_idx (nik_aktor), KEY aksi_idx (aksi), KEY created_idx (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
