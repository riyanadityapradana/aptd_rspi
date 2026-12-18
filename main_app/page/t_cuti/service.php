<?php

class CutiForbidden extends RuntimeException {}

class AptdCutiService
{
    private $source;
    private $db;

    public function __construct(mysqli $source, mysqli $db)
    {
        $this->source = $source;
        $this->db = $db;
    }

    public static function query(mysqli $db, $sql, array $params = [])
    {
        $stmt = $db->prepare($sql);
        try {
            if ($params) { $stmt->bind_param(str_repeat('s', count($params)), ...$params); }
            $stmt->execute();
            $result = $stmt->get_result();
            return $result ? $result->fetch_all(MYSQLI_ASSOC) : $stmt->affected_rows;
        } finally { $stmt->close(); }
    }

    private function local($sql, array $params = []) { return self::query($this->db, $sql, $params); }
    private function source($sql, array $params = []) { return self::query($this->source, $sql, $params); }

    public static function text(array $input, $key, $max = 255)
    {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max) {
            throw new InvalidArgumentException('Isian ' . $key . ' tidak valid.');
        }
        return trim($value);
    }

    public function ready()
    {
        foreach (['cuti_master_pj','cuti_mapping_pegawai','cuti_verifikasi','cuti_audit_log'] as $table) {
            $this->local('SELECT 1 FROM ' . $table . ' LIMIT 1');
        }
    }

    public function actor($lock = false)
    {
        $user = aptd_access_current_user(true);
        $id = (int) ($_SESSION['id_user'] ?? $_SESSION['id_users'] ?? 0);
        if (!$user || !$user['valid'] || !aptd_can_access($user['level'], 'cuti_dashboard')) {
            throw new CutiForbidden('Anda tidak memiliki akses ke Dashboard Pengajuan Cuti.');
        }
        $account = $this->source('SELECT id_users, nama_lengkap, username FROM tb_users WHERE id_users = ?', [$id])[0];
        $masters = $this->local('SELECT * FROM cuti_master_pj WHERE id_user_aptd = ? ORDER BY id_pj' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        $active = array_values(array_filter($masters, function($master){ return (bool)$master['is_aktif']; }));
        $consistent = count(array_unique(array_column($masters,'nik_pegawai'))) <= 1;
        $employee = $active && $consistent ? ($this->source("SELECT nik,nama FROM pegawai WHERE nik = ? AND stts_aktif = 'AKTIF'", [$active[0]['nik_pegawai']])[0] ?? null) : null;
        $roles = $employee ? array_values(array_unique(array_column($active,'peran_cuti'))) : [];
        $admin = $user['level'] === 'admin'; // A wildcard menu grant never promotes the cuti role.
        if (!$admin && (!$roles || !$employee)) {
            throw new CutiForbidden('Akun belum ditetapkan sebagai pengguna cuti aktif atau pegawai sudah tidak AKTIF. Hubungi Admin/Kepegawaian.');
        }
        // AR-206: a valid Admin account never depends on an optional cuti master.
        // An absent/inactive employee link leaves NIK empty; audit still records id_user.
        // AR-213: combine active capabilities without replacing the primary identity.
        return ['id' => $id, 'nik' => $employee['nik'] ?? '', 'nama' => $employee['nama'] ?? $account['nama_lengkap'],
            'role' => $admin ? 'ADMIN' : (in_array('KEPEGAWAIAN',$roles,true) ? 'KEPEGAWAIAN' : 'PENANGGUNG_JAWAB'),
            'roles' => $roles,
            'can_verify_pj' => in_array('PENANGGUNG_JAWAB',$roles,true)];
    }

    public function audit(array $actor, $action, $target, array $details = [])
    {
        $this->local('INSERT INTO cuti_audit_log (nik_aktor,nama_aktor,peran_aktor,aksi,target_ref,detail_json,ip_address) VALUES (?,?,?,?,?,?,?)',
            [$actor['nik'], $actor['nama'], $actor['role'], $action, $target,
             json_encode(['id_user' => $actor['id'], 'roles' => $actor['roles'] ?? [$actor['role']], 'detail' => $details], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
             substr($_SERVER['REMOTE_ADDR'] ?? 'CLI', 0, 45)]);
    }

    public function denial($message, $action = 'ACCESS_DENIED')
    {
        $this->audit(['nik' => '', 'nama' => (string) ($_SESSION['nama_lengkap'] ?? 'Anonim'),
            'role' => 'DENIED', 'id' => (int) ($_SESSION['id_user'] ?? $_SESSION['id_users'] ?? 0)], $action, null, ['reason' => $message]);
    }

    public static function manager(array $actor) { return in_array($actor['role'], ['ADMIN','KEPEGAWAIAN'], true); }

    public static function canRecap(array $actor) { return self::manager($actor) || self::pjVerifier($actor); }

    public static function pjVerifier(array $actor)
    {
        return in_array($actor['role'],['ADMIN','KEPEGAWAIAN','PENANGGUNG_JAWAB'],true) && !empty($actor['can_verify_pj']);
    }

    public static function terminalDecision(array $verification)
    {
        // A first-stage rejection ends the workflow without inventing an HR decision.
        if (($verification['status_pj'] ?? '') === 'DITOLAK') { return 'DITOLAK'; }
        $final = $verification['status_kepegawaian'] ?? 'MENUNGGU';
        return $final === 'MENUNGGU' ? null : $final;
    }

    private function activeEmployee($nik)
    {
        $rows = $this->source("SELECT nik,nama,departemen FROM pegawai WHERE nik=? AND stts_aktif='AKTIF'", [$nik]);
        if (!$rows) { throw new InvalidArgumentException('Pilih pegawai AKTIF dari daftar pegawai yang tersedia.'); }
        return $rows[0];
    }

    private function pj($nik, $lock = false, $requireActive = true)
    {
        $row = $this->local("SELECT * FROM cuti_master_pj WHERE nik_pegawai=? AND peran_cuti='PENANGGUNG_JAWAB'" . ($requireActive ? ' AND is_aktif=1' : '') . ($lock ? ' FOR UPDATE' : ''), [$nik]);
        if (!$row) { throw new InvalidArgumentException('Kepala Ruangan tidak aktif atau tidak ditemukan.'); }
        if (!$requireActive) { return $row[0]; }
        $this->activeEmployee($nik);
        $active = aptd_user_has_active_status($this->source) ? ' AND is_aktif=1' : '';
        if (!$this->source('SELECT id_users FROM tb_users WHERE id_users=?' . $active, [$row[0]['id_user_aptd']])) {
            throw new InvalidArgumentException('Akun Kepala Ruangan tidak aktif.');
        }
        return $row[0];
    }

    public function mutate(array $input)
    {
        $token = self::text($input, 'csrf_token', 100);
        if (empty($_SESSION['cuti_csrf']) || !hash_equals($_SESSION['cuti_csrf'], $token)) {
            throw new CutiForbidden('Sesi formulir tidak valid. Muat ulang halaman.');
        }
        $action = self::text($input, 'handler', 40);
        $this->db->begin_transaction();
        try {
            $actor = $this->actor(true);
            if (in_array($action, ['set_pj_save','set_pj_delete'], true)) {
                $message = $this->saveMaster($actor, $input, $action);
            } elseif (in_array($action, ['mapping_bulk_save','mapping_delete'], true)) {
                $message = $this->saveMapping($actor, $input, $action);
            } elseif (in_array($action, ['verif_pj','verif_kepegawaian','sync_retry'], true)) {
                $message = $this->verify($actor, $input, $action);
            } else { throw new CutiForbidden('Tindakan tidak tersedia. Data cuti dan keputusan verifikasi tidak dapat dihapus atau direset.'); }
            $this->db->commit();
        } catch (Throwable $e) { $this->db->rollback(); throw $e; }
        if (in_array($action, ['verif_kepegawaian','sync_retry'], true)
            || ($action === 'verif_pj' && self::text($input, 'keputusan', 20) === 'DITOLAK')) {
            // Durable decision is committed first. Retry never changes that decision.
            return $this->synchronize(self::text($input, 'no_pengajuan', 17));
        }
        return $message;
    }

    private function saveMaster(array $actor, array $input, $action)
    {
        if (!self::manager($actor)) { throw new CutiForbidden('Hanya Admin dan Kepegawaian yang boleh mengatur Kepala Ruangan.'); }
        $id = self::text($input, 'id_pj', 12);
        $existing = $id !== '' ? ($this->local('SELECT * FROM cuti_master_pj WHERE id_pj=? FOR UPDATE', [$id])[0] ?? null) : null;
        if ($id !== '' && (!$existing || !ctype_digit($id))) { throw new InvalidArgumentException('Master peran tidak ditemukan.'); }
        if ($actor['role'] !== 'ADMIN' && $existing && $existing['peran_cuti']==='KEPEGAWAIAN'
            && (int) $existing['id_user_aptd'] === $actor['id'] && ($action === 'set_pj_delete' || self::text($input, 'is_aktif', 1) !== '1')) {
            throw new InvalidArgumentException('Hubungan akun sendiri tidak boleh dihapus atau dinonaktifkan.');
        }
        if ($action === 'set_pj_delete') {
            if (!$existing) { throw new InvalidArgumentException('Pilih master yang akan dihapus.'); }
            if ($existing['peran_cuti']==='PENANGGUNG_JAWAB' && $this->local('SELECT id_mapping FROM cuti_mapping_pegawai WHERE nik_pj=? LIMIT 1', [$existing['nik_pegawai']])) {
                throw new InvalidArgumentException('Hapus mapping Kepala Ruangan terlebih dahulu. Riwayat verifikasi tetap dipertahankan.');
            }
            $this->local('DELETE FROM cuti_master_pj WHERE id_pj=?', [$id]);
            $this->audit($actor, 'MASTER_DELETE', $id, ['before' => $existing]);
            return 'Master peran berhasil dihapus. Riwayat verifikasi dan audit tetap tersimpan.';
        }
        $user = self::text($input, 'id_user_aptd', 12);
        $nik = self::text($input, 'nik_pegawai', 20);
        $role = self::text($input, 'peran_cuti', 30);
        $label = self::text($input, 'jabatan_label', 100);
        $active = self::text($input, 'is_aktif', 1);
        if (!ctype_digit($user) || !in_array($role, ['KEPEGAWAIAN','PENANGGUNG_JAWAB'], true) || !in_array($active, ['0','1'], true) || $label === '') {
            throw new InvalidArgumentException('Akun, peran, jabatan, dan status wajib dipilih dengan benar.');
        }
        if (!$existing || $active === '1') { $this->activeEmployee($nik); }
        $activeAccount = aptd_user_has_active_status($this->source) ? ' AND is_aktif=1' : '';
        if ((!$existing || $active === '1') && !$this->source('SELECT id_users FROM tb_users WHERE id_users=?' . $activeAccount, [$user])) {
            throw new InvalidArgumentException('Pilih akun APTD yang aktif.');
        }
        if ($existing && ($existing['nik_pegawai'] !== $nik || (string) $existing['id_user_aptd'] !== $user)) {
            throw new InvalidArgumentException('Hubungan akun dan NIK tidak dapat diganti saat edit. Hapus master lalu buat hubungan baru.');
        }
        if ($existing && $existing['peran_cuti'] === 'PENANGGUNG_JAWAB' && $role !== $existing['peran_cuti']
            && $this->local('SELECT id_mapping FROM cuti_mapping_pegawai WHERE nik_pj=? LIMIT 1', [$nik])) {
            throw new InvalidArgumentException('Hapus mapping sebelum mengganti peran Kepala Ruangan.');
        }
        if ($existing && $existing['peran_cuti']==='KEPEGAWAIAN' && (int) $user === $actor['id'] && $actor['role'] === 'KEPEGAWAIAN' && $role !== 'KEPEGAWAIAN') {
            throw new InvalidArgumentException('Peran Kepegawaian sendiri tidak boleh dicabut.');
        }
        $related=$this->local('SELECT * FROM cuti_master_pj WHERE id_user_aptd=? OR nik_pegawai=? ORDER BY id_pj FOR UPDATE',[$user,$nik]);
        foreach($related as $master){
            if ($existing && $master['id_pj']===$existing['id_pj']) { continue; }
            if ((string)$master['id_user_aptd']!==$user || $master['nik_pegawai']!==$nik) {
                throw new InvalidArgumentException('Peran ganda harus memakai pasangan akun dan NIK yang sama dengan master yang sudah ada.');
            }
            if ($master['peran_cuti']===$role) {
                throw new InvalidArgumentException('Peran ini sudah terdaftar untuk akun/pegawai tersebut. Edit atau aktifkan entri yang sudah ada.');
            }
        }
        if (!$existing && $related) {
            $unique=[];
            foreach($this->local('SHOW INDEX FROM cuti_master_pj') as $index){
                if ((int)$index['Non_unique']===0) { $unique[$index['Key_name']][]=$index['Column_name']; }
            }
            if (in_array(['id_user_aptd'],$unique,true) || in_array(['nik_pegawai'],$unique,true)) {
                throw new InvalidArgumentException('Skema master belum mendukung peran ganda. Jalankan migrasi AR-213 terlebih dahulu.');
            }
        }
        if ($existing) {
            $this->local('UPDATE cuti_master_pj SET peran_cuti=?,jabatan_label=?,is_aktif=? WHERE id_pj=?', [$role,$label,$active,$id]);
        } else {
            $this->local('INSERT INTO cuti_master_pj (id_user_aptd,nik_pegawai,peran_cuti,jabatan_label,is_aktif) VALUES (?,?,?,?,?)', [$user,$nik,$role,$label,$active]);
            $id = (string) $this->db->insert_id;
        }
        $this->audit($actor, $existing ? 'MASTER_UPDATE' : 'MASTER_CREATE', $id,
            ['before' => $existing, 'after' => ['id_user_aptd'=>$user,'nik'=>$nik,'role'=>$role,'jabatan'=>$label,'aktif'=>$active]]);
        return 'Master peran cuti berhasil disimpan. Hak menu tetap diatur melalui CRUD User.';
    }

    private function saveMapping(array $actor, array $input, $action)
    {
        $nikPj = self::text($input, 'nik_pj', 20);
        if (!self::manager($actor) && $nikPj !== $actor['nik']) { throw new CutiForbidden('Kepala Ruangan hanya boleh mengelola mapping miliknya sendiri.'); }
        $this->pj($nikPj, true, $action !== 'mapping_delete' || !self::manager($actor));
        $niks = $input['selected_niks'] ?? [];
        if (!is_array($niks) || !$niks || count($niks) > 500) { throw new InvalidArgumentException('Pilih 1 sampai 500 pegawai dari daftar.'); }
        foreach ($niks as $nik) {
            if (!is_string($nik) || $nik === '' || mb_strlen($nik) > 20) { throw new InvalidArgumentException('Daftar pegawai tidak valid.'); }
        }
        $niks = array_values(array_unique($niks));
        foreach ($niks as $nik) {
            if ($action === 'mapping_delete') {
                $this->local('DELETE FROM cuti_mapping_pegawai WHERE nik_pj=? AND nik_pegawai=?', [$nikPj,$nik]);
            } else {
                $this->activeEmployee($nik);
                $this->local('INSERT INTO cuti_mapping_pegawai (nik_pj,nik_pegawai,created_by_nik) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nik_pj=VALUES(nik_pj)', [$nikPj,$nik,$actor['nik']]);
            }
        }
        $this->audit($actor, $action === 'mapping_delete' ? 'MAPPING_DELETE' : 'MAPPING_BULK_SAVE', $nikPj, ['niks' => $niks]);
        return $action === 'mapping_delete' ? 'Mapping terpilih berhasil dihapus.' : 'Mapping pegawai berhasil disimpan. Mapping halaman lain tetap dipertahankan.';
    }

    public static function fingerprint(array $row)
    {
        $data = [];
        foreach (['no_pengajuan','nik','tanggal','tanggal_awal','tanggal_akhir','urgensi','alamat','jumlah','kepentingan','nik_pj'] as $key) {
            $data[$key] = (string) $row[$key];
        }
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function verify(array $actor, array $input, $action)
    {
        $no = self::text($input, 'no_pengajuan', 17);
        $decision = self::text($input, 'keputusan', 20);
        $note = self::text($input, 'catatan', 255);
        if ($action === 'verif_pj' && !self::pjVerifier($actor)) { throw new CutiForbidden('Verifikasi pertama memerlukan master Kepala Ruangan aktif untuk akun ini.'); }
        if ($action !== 'verif_pj' && !self::manager($actor)) { throw new CutiForbidden('Verifikasi final dan sinkronisasi hanya untuk Admin/Kepegawaian.'); }
        if ($no === '' || ($action !== 'sync_retry' && !in_array($decision, ['DISETUJUI','DITOLAK'], true))) {
            throw new InvalidArgumentException('Pengajuan atau keputusan tidak valid.');
        }
        $row = $this->source('SELECT * FROM pengajuan_cuti WHERE no_pengajuan=?', [$no])[0] ?? null;
        if (!$row) { throw new InvalidArgumentException('Pengajuan tidak ditemukan.'); }
        if ($action === 'verif_pj') {
            $this->pj($actor['nik'], true);
            if (!$this->local('SELECT id_mapping FROM cuti_mapping_pegawai WHERE nik_pj=? AND nik_pegawai=? FOR UPDATE', [$actor['nik'],$row['nik']])) {
                throw new CutiForbidden('Pegawai ini tidak berada dalam mapping Kepala Ruangan Anda.');
            }
            $this->activeEmployee($row['nik']);
            $this->local('INSERT INTO cuti_verifikasi (no_pengajuan,nik_pengaju,source_hash) VALUES (?,?,?) ON DUPLICATE KEY UPDATE no_pengajuan=VALUES(no_pengajuan)', [$no,$row['nik'],self::fingerprint($row)]);
        }
        $verification = $this->local('SELECT * FROM cuti_verifikasi WHERE no_pengajuan=? FOR UPDATE', [$no])[0] ?? null;
        if (!$verification) { throw new InvalidArgumentException('Pengajuan belum diverifikasi Kepala Ruangan.'); }
        if ($action === 'sync_retry') {
            if (self::terminalDecision($verification) === null || $verification['sync_status'] === 'DONE') {
                throw new InvalidArgumentException('Tidak ada sinkronisasi yang perlu diulang.');
            }
            $this->audit($actor, 'SYNC_RETRY', $no);
            return '';
        }
        if ($action === 'verif_kepegawaian' && $verification['status_pj'] === 'DITOLAK') {
            throw new CutiForbidden('Pengajuan ditolak Kepala Ruangan. Proses berhenti; verifikasi lanjutan Kepegawaian tidak tersedia.');
        }
        if ($row['status'] !== 'Proses Pengajuan') { throw new InvalidArgumentException('Status SIMRS sudah final. Pengajuan ini hanya dapat dipantau.'); }
        if ($verification['source_hash'] !== self::fingerprint($row)) { throw new InvalidArgumentException('Data pengajuan SIMRS berubah sejak verifikasi. Hubungi administrator untuk pemeriksaan; keputusan tidak direset.'); }
        $stage = $action === 'verif_pj' ? 'pj' : 'kepegawaian';
        if ($verification['status_' . $stage] !== 'MENUNGGU') { throw new InvalidArgumentException('Keputusan tahap ini sudah tersimpan dan terkunci.'); }
        if ($action === 'verif_kepegawaian') {
            if ($verification['status_pj'] === 'MENUNGGU') { throw new InvalidArgumentException('Tunggu verifikasi Kepala Ruangan terlebih dahulu.'); }
        }
        if ($action === 'verif_pj') {
            $this->local('UPDATE cuti_verifikasi SET status_pj=?,nik_verifikator_pj=?,catatan_pj=?,waktu_verif_pj=NOW() WHERE no_pengajuan=?', [$decision,$actor['nik'],$note,$no]);
            if ($decision === 'DITOLAK') {
                $this->local("UPDATE cuti_verifikasi SET sync_status='PENDING',sync_error=NULL WHERE no_pengajuan=?", [$no]);
            }
        } else {
            $this->local("UPDATE cuti_verifikasi SET status_kepegawaian=?,nik_verifikator_sdm=?,catatan_sdm=?,waktu_verif_sdm=NOW(),sync_status='PENDING',sync_error=NULL WHERE no_pengajuan=?", [$decision,$actor['nik'],$note,$no]);
        }
        $this->audit($actor, $action === 'verif_pj' ? 'VERIFY_PJ' : 'VERIFY_FINAL', $no,
            ['decision'=>$decision,'note'=>$note,'stage'=>$action === 'verif_pj' ? 'KEPALA_RUANGAN' : 'KEPEGAWAIAN',
             'workflow_stopped'=>$action === 'verif_pj' && $decision === 'DITOLAK']);
        return 'Verifikasi tahap pertama tersimpan dan terkunci.';
    }

    public function synchronize($no)
    {
        // Outbox: local decision survives source/network failures and is never reset.
        $this->db->begin_transaction();
        try {
            $actor = $this->actor(true);
            $v = $this->local('SELECT * FROM cuti_verifikasi WHERE no_pengajuan=? FOR UPDATE', [$no])[0] ?? null;
            if (!self::manager($actor) && (!self::pjVerifier($actor) || !$v
                || $v['status_pj'] !== 'DITOLAK' || $v['nik_verifikator_pj'] !== $actor['nik'])) {
                throw new CutiForbidden('Sinkronisasi memerlukan Admin/Kepegawaian atau Kepala Ruangan untuk penolakannya sendiri.');
            }
            $decision = $v ? self::terminalDecision($v) : null;
            if ($decision === null) { throw new InvalidArgumentException('Keputusan akhir belum tersedia.'); }
            if ($v['sync_status'] === 'DONE') { $this->db->commit(); return 'Status final sudah tersinkron ke SIMRS.'; }
            $status = $decision === 'DISETUJUI' ? 'Disetujui' : 'Ditolak';
            $this->source->begin_transaction();
            try {
                $row = $this->source('SELECT * FROM pengajuan_cuti WHERE no_pengajuan=? FOR UPDATE', [$no])[0] ?? null;
                if (!$row || self::fingerprint($row) !== $v['source_hash'] || !in_array($row['status'], ['Proses Pengajuan',$status], true)) {
                    throw new DomainException('Data atau status SIMRS berubah. Perlu pemeriksaan administrator.');
                }
                $this->source('UPDATE pengajuan_cuti SET status=? WHERE no_pengajuan=? AND status=?', [$status,$no,'Proses Pengajuan']);
                $this->source->commit();
            } catch (Throwable $e) { $this->source->rollback(); throw $e; }
            $this->local("UPDATE cuti_verifikasi SET sync_status='DONE',sync_error=NULL,synced_at=NOW() WHERE no_pengajuan=?", [$no]);
            $this->audit($actor, 'SYNC_DONE', $no, ['status_simrs'=>$status,
                'decision_stage'=>$v['status_pj'] === 'DITOLAK' ? 'KEPALA_RUANGAN' : 'KEPEGAWAIAN']);
            $this->db->commit();
            return $v['status_pj'] === 'DITOLAK'
                ? 'Penolakan Kepala Ruangan terkunci. Status SIMRS menjadi Ditolak; proses verifikasi berhenti.'
                : 'Keputusan final tersimpan, terkunci, dan status SIMRS berhasil diperbarui.';
        } catch (Throwable $e) {
            $this->db->rollback();
            if ($e instanceof CutiForbidden || $e instanceof InvalidArgumentException) { throw $e; }
            error_log('APTD cuti sync ' . $no . ': ' . $e->getMessage());
            $state = $e instanceof DomainException ? 'CONFLICT' : 'PENDING';
            $this->db->begin_transaction();
            try {
                $v = $this->local('SELECT sync_status FROM cuti_verifikasi WHERE no_pengajuan=? FOR UPDATE', [$no])[0] ?? null;
                if ($v && $v['sync_status'] !== 'DONE') {
                    $this->local('UPDATE cuti_verifikasi SET sync_status=?,sync_error=? WHERE no_pengajuan=?', [$state,'Sinkronisasi belum selesai. Periksa koneksi dan data SIMRS.',$no]);
                    $this->audit($actor, 'SYNC_PENDING', $no, ['state'=>$state]);
                }
                $this->db->commit();
            } catch (Throwable $failure) { $this->db->rollback(); throw $failure; }
            return 'Keputusan final sudah terkunci. Status SIMRS belum tersinkron; gunakan Ulangi Sinkronisasi setelah koneksi/data diperiksa.';
        }
    }

    public function masters()
    {
        $rows = $this->local('SELECT * FROM cuti_master_pj ORDER BY jabatan_label,nik_pegawai');
        foreach ($rows as &$row) {
            $row['pegawai'] = $this->source('SELECT nama,stts_aktif FROM pegawai WHERE nik=?', [$row['nik_pegawai']])[0] ?? [];
            $row['akun'] = $this->source('SELECT username FROM tb_users WHERE id_users=?', [$row['id_user_aptd']])[0]['username'] ?? '(akun dihapus)';
        }
        return $rows;
    }

    public function accounts()
    {
        $condition = aptd_user_has_active_status($this->source) ? ' WHERE u.is_aktif=1' : '';
        return $this->source('SELECT u.id_users,u.username,u.nama_lengkap,p.nik AS employee_nik,
            p.nama AS employee_nama,p.jbtn AS employee_jabatan,p.stts_aktif AS employee_status
            FROM tb_users u LEFT JOIN pegawai p ON p.nik=u.username' . $condition . ' ORDER BY u.nama_lengkap,u.id_users');
    }

    public function masterEmployees()
    {
        if (!self::manager($this->actor())) { throw new CutiForbidden('Daftar pegawai master hanya untuk Admin dan Kepegawaian.'); }
        // Dropdown choices must include active employees beyond the table's 25-row page.
        return $this->source("SELECT nik,nama,jbtn,departemen,stts_aktif FROM pegawai WHERE stts_aktif='AKTIF' ORDER BY nama,nik");
    }

    public static function paging(array $input)
    {
        $page = self::text($input, 'p', 8);
        if ($page !== '' && (!ctype_digit($page) || (int) $page < 1)) { throw new InvalidArgumentException('Nomor halaman tidak valid.'); }
        return max(1, (int) $page);
    }

    public function employees(array $actor, array $input, $pj = '')
    {
        $page = self::paging($input);
        $search = self::text($input, 'search', 100);
        $onlyMapped = ($input['mapped'] ?? '') === '1';
        if (!self::manager($actor)) { $pj = $actor['nik']; }
        if ($pj !== '') { $this->pj($pj, false, !self::manager($actor)); }
        $mapped = $pj !== '' ? array_column($this->local('SELECT nik_pegawai FROM cuti_mapping_pegawai WHERE nik_pj=?', [$pj]), 'nik_pegawai') : [];
        $params = [];
        $where = $onlyMapped ? '1=1' : "stts_aktif='AKTIF'";
        if ($onlyMapped) {
            $where .= $mapped ? ' AND nik IN (' . implode(',', array_fill(0,count($mapped),'?')) . ')' : ' AND 1=0';
            $params = $mapped;
        }
        if ($search !== '') {
            $pattern = '%' . strtr($search, ['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
            $where .= " AND (nama LIKE ? ESCAPE '!' OR nik LIKE ? ESCAPE '!' OR departemen LIKE ? ESCAPE '!')";
            array_push($params, $pattern,$pattern,$pattern);
        }
        $count = (int) $this->source('SELECT COUNT(*) total FROM pegawai WHERE ' . $where, $params)[0]['total'];
        $page = min($page, max(1,(int) ceil($count / 25)));
        $rows = $this->source('SELECT nik,nama,departemen,stts_aktif FROM pegawai WHERE ' . $where . ' ORDER BY nama,nik LIMIT 25 OFFSET ' . (($page-1)*25), $params);
        return compact('rows','count','page','mapped');
    }

    public function applications(array $actor, array $input)
    {
        $page = self::paging($input);
        $where = '1=1'; $params = [];
        $mapped=[];
        if (!self::manager($actor) || self::pjVerifier($actor)) {
            $mapped = array_column($this->local('SELECT nik_pegawai FROM cuti_mapping_pegawai WHERE nik_pj=?', [$actor['nik']]), 'nik_pegawai');
        }
        if (!self::manager($actor)) {
            $where .= $mapped ? ' AND c.nik IN (' . implode(',',array_fill(0,count($mapped),'?')) . ')' : ' AND 1=0';
            $params = $mapped;
        }
        $scope = $where; $scopeParams = $params;
        $status = self::text($input,'filter_status',30);
        $urgency = self::text($input,'filter_urgensi',30);
        if ($status !== '') {
            if (!in_array($status,['Proses Pengajuan','Disetujui','Ditolak'],true)) { throw new InvalidArgumentException('Filter status tidak valid.'); }
            $where .= ' AND c.status=?'; $params[]=$status;
        }
        if ($urgency !== '') {
            if (!in_array($urgency,['Tahunan','Besar','Sakit','Bersalin','Alasan Penting','Keterangan Lainnya'],true)) { throw new InvalidArgumentException('Filter urgensi tidak valid.'); }
            $where .= ' AND c.urgensi=?'; $params[]=$urgency;
        }
        $start=self::text($input,'dari',10); $end=self::text($input,'sampai',10);
        foreach ([$start,$end] as $date) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if ($date !== '' && (!$parsed || $parsed->format('Y-m-d') !== $date)) { throw new InvalidArgumentException('Tanggal filter tidak valid.'); }
        }
        if ($start !== '' && $end !== '' && $start > $end) { throw new InvalidArgumentException('Tanggal awal harus sebelum atau sama dengan tanggal akhir.'); }
        if ($start !== '') { $where.=' AND c.tanggal_akhir>=?'; $params[]=$start; }
        if ($end !== '') { $where.=' AND c.tanggal_awal<=?'; $params[]=$end; }
        $search=self::text($input,'search',100);
        if ($search !== '') {
            $pattern='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $where.=" AND (c.no_pengajuan LIKE ? ESCAPE '!' OR c.nik LIKE ? ESCAPE '!' OR p.nama LIKE ? ESCAPE '!')";
            array_push($params,$pattern,$pattern,$pattern);
        }
        $from = ' FROM pengajuan_cuti c LEFT JOIN pegawai p ON p.nik=c.nik WHERE ';
        $count=(int)$this->source('SELECT COUNT(*) total'.$from.$where,$params)[0]['total'];
        $page=min($page,max(1,(int)ceil($count/25)));
        $rows=$this->source('SELECT c.*,p.nama,p.departemen,p.stts_aktif'.$from.$where.' ORDER BY c.tanggal DESC,c.no_pengajuan DESC LIMIT 25 OFFSET '.(($page-1)*25),$params);
        $verifications=[];
        if ($rows) {
            $ids=array_column($rows,'no_pengajuan');
            $verifications=array_column($this->local('SELECT * FROM cuti_verifikasi WHERE no_pengajuan IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids),null,'no_pengajuan');
        }
        // AR-207: aggregate all approved annual history for visible employees only.
        // Table filters/pagination select the displayed rows, never the balance inputs.
        $annualNiks=array_values(array_unique(array_column(array_filter($rows,function($row){ return $row['urgensi']==='Tahunan'; }),'nik')));
        $annualUsed=[];
        if ($annualNiks) {
            $annualUsed=array_column($this->source("SELECT nik,COALESCE(SUM(jumlah),0) used FROM pengajuan_cuti
                WHERE status='Disetujui' AND urgensi='Tahunan' AND nik IN (".implode(',',array_fill(0,count($annualNiks),'?')).') GROUP BY nik',$annualNiks),'used','nik');
        }
        foreach ($rows as &$row) {
            $row['verifikasi']=$verifications[$row['no_pengajuan']] ?? [];
            $row['can_verify_pj']=self::pjVerifier($actor) && in_array($row['nik'],$mapped,true)
                && $row['status']==='Proses Pengajuan' && $row['stts_aktif']==='AKTIF'
                && ($row['verifikasi']['status_pj'] ?? 'MENUNGGU')==='MENUNGGU';
            if ($row['urgensi']==='Tahunan') {
                $used=(int)($annualUsed[$row['nik']] ?? 0);
                $row['annual_balance']=['allowance'=>12,'used'=>$used,'remaining'=>12-$used,'period_label'=>'Semua riwayat'];
            }
        }
        $summary=self::manager($actor) ? $this->source('SELECT c.status,COUNT(*) total'.$from.$scope.' GROUP BY c.status',$scopeParams) : [];
        return compact('rows','count','page','summary');
    }

    public function recap(array $input, $allRows = false)
    {
        $actor=$this->actor();
        if (!self::canRecap($actor)) { throw new CutiForbidden('Anda tidak memiliki akses ke Rekap Cuti.'); }
        $can_filter_departments=self::manager($actor);
        $currentYear=(int)(new DateTimeImmutable('now',new DateTimeZone('Asia/Singapore')))->format('Y');
        $yearText=self::text($input,'tahun',4);
        if ($yearText!=='' && (!preg_match('/^[0-9]{4}$/D',$yearText) || (int)$yearText<1000 || (int)$yearText>$currentYear)) {
            throw new InvalidArgumentException('Tahun rekap tidak valid. Pilih tahun berjalan atau tahun sebelumnya.');
        }
        $year=$yearText==='' ? $currentYear : (int)$yearText;
        $page=self::paging($input);
        $name_search=self::text($input,'nama',100);
        $employeeWhere=" WHERE p.stts_aktif='AKTIF'";
        $departmentParams=[];
        $scope_type=$can_filter_departments ? 'GLOBAL' : 'MAPPING';
        $scope_nik=$can_filter_departments ? null : $actor['nik'];
        $scope_label='Pegawai AKTIF sesuai pilihan bangsal';
        $departments=[];$selected_departments=[];$department_filter_label='';
        if (!$can_filter_departments) {
            // Trust only the current actor's mapping; ignore all client ward/supervisor fields.
            $supervisor=$this->pj($actor['nik']);
            $scope_label='Pegawai AKTIF hasil mapping Kepala Ruangan '.$actor['nama'].' ('.$actor['nik'].') - '.$supervisor['jabatan_label'];
            $departmentParams=array_column($this->local('SELECT nik_pegawai FROM cuti_mapping_pegawai WHERE nik_pj=? ORDER BY nik_pegawai',[$actor['nik']]),'nik_pegawai');
            $employeeWhere.=$departmentParams ? ' AND p.nik IN ('.implode(',',array_fill(0,count($departmentParams),'?')).')' : ' AND 1=0';
        } else {
        $departments=$this->source("SELECT DISTINCT COALESCE(p.departemen,'') code,
            COALESCE(NULLIF(d.nama,''),CONCAT('Departemen tidak ditemukan (',COALESCE(NULLIF(p.departemen,''),'-'),')')) name
            FROM pegawai p LEFT JOIN departemen d ON d.dep_id=p.departemen
            WHERE p.stts_aktif='AKTIF' ORDER BY name,code");
        $departmentCodes=array_column($departments,'code');
        if (array_key_exists('bangsal_filter',$input) && $input['bangsal_filter']!=='1') {
            throw new InvalidArgumentException('Filter bangsal tidak valid.');
        }
        $hasDepartmentFilter=array_key_exists('bangsal_filter',$input) || array_key_exists('bangsal',$input);
        $selected_departments=$hasDepartmentFilter ? (array_key_exists('bangsal',$input) ? $input['bangsal'] : []) : $departmentCodes;
        if (!is_array($selected_departments) || count($selected_departments)>max(1,count($departmentCodes))*2) {
            throw new InvalidArgumentException('Pilihan bangsal tidak valid.');
        }
        foreach($selected_departments as $code){
            if (!is_string($code) || !in_array($code,$departmentCodes,true)) {
                throw new InvalidArgumentException('Bangsal tidak tersedia untuk pegawai AKTIF. Muat ulang Rekap Cuti.');
            }
        }
        // Canonical order follows the displayed department names; keep codes as strings.
        $selected_departments=array_values(array_filter($departmentCodes,function($code)use($selected_departments){return in_array($code,$selected_departments,true);}));
        $departmentNames=array_column(array_filter($departments,function($department)use($selected_departments){return in_array($department['code'],$selected_departments,true);}), 'name');
        $department_filter_label=count($selected_departments)===count($departmentCodes) ? 'Semua bangsal' :
            ($selected_departments ? implode(', ',$departmentNames) : 'Tidak ada bangsal dipilih');
        if (count($selected_departments)!==count($departmentCodes)) {
            $employeeWhere.=$selected_departments ? " AND COALESCE(p.departemen,'') IN (".implode(',',array_fill(0,count($selected_departments),'?')).')' : ' AND 1=0';
            $departmentParams=$selected_departments;
        }
        }
        $type=$this->source("SHOW COLUMNS FROM pengajuan_cuti WHERE Field='urgensi'")[0]['Type'] ?? '';
        if (!preg_match('/^enum\((.*)\)$/is',$type,$enum)) { throw new RuntimeException('Struktur urgensi sumber bukan ENUM.'); }
        preg_match_all("/'((?:[^'\\\\]|\\\\.|'')*)'/",$enum[1],$options);
        $urgencies=array_map(function($value){return stripslashes(str_replace("''","'",$value));},$options[1]);
        if (!$urgencies) { throw new RuntimeException('Daftar urgensi sumber kosong.'); }
        $yearSql=$can_filter_departments
            ? 'SELECT DISTINCT YEAR(tanggal) tahun FROM pengajuan_cuti WHERE tanggal>=? AND tanggal<? ORDER BY tahun DESC'
            : 'SELECT DISTINCT YEAR(c.tanggal) tahun FROM pengajuan_cuti c INNER JOIN pegawai p ON p.nik=c.nik'.$employeeWhere.' AND c.tanggal>=? AND c.tanggal<? ORDER BY tahun DESC';
        $yearParams=array_merge($can_filter_departments ? [] : $departmentParams,['1000-01-01',($currentYear+1).'-01-01']);
        $years=array_map('intval',array_column($this->source($yearSql,$yearParams),'tahun'));
        $years=array_values(array_unique(array_merge([$currentYear,$year],$years))); rsort($years,SORT_NUMERIC);
        if ($name_search!=='') {
            // Search literal name fragments; SQL wildcard characters are ordinary input.
            $employeeWhere.=" AND LOWER(p.nama) LIKE LOWER(?) ESCAPE '!'";
            $departmentParams[]='%'.strtr($name_search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        }
        $rows=$this->source("SELECT p.nik,p.nama,p.departemen,
            COALESCE(NULLIF(d.nama,''),CONCAT('Departemen tidak ditemukan (',COALESCE(NULLIF(p.departemen,''),'-'),')')) department_name
            FROM pegawai p LEFT JOIN departemen d ON d.dep_id=p.departemen
            ".$employeeWhere." ORDER BY department_name,p.nama,p.nik",$departmentParams);
        $usage=$this->source("SELECT c.nik,c.urgensi,COALESCE(SUM(c.jumlah),0) days
            FROM pengajuan_cuti c INNER JOIN pegawai p ON p.nik=c.nik
            ".$employeeWhere." AND c.status='Disetujui' AND c.tanggal>=? AND c.tanggal<? GROUP BY c.nik,c.urgensi",
            array_merge($departmentParams,[$year.'-01-01',($year+1).'-01-01']));
        $byEmployee=[]; $totals=array_fill_keys($urgencies,0);
        foreach($usage as $item){
            if (!array_key_exists($item['urgensi'],$totals)) { throw new RuntimeException('Data sumber memuat urgensi di luar ENUM.'); }
            $byEmployee[$item['nik']][$item['urgensi']]=(int)$item['days'];
        }
        foreach($rows as &$row){
            $row['days']=array_replace(array_fill_keys($urgencies,0),$byEmployee[$row['nik']] ?? []);
            $row['total']=array_sum($row['days']);
            foreach($urgencies as $urgency){$totals[$urgency]+=$row['days'][$urgency];}
        }
        unset($row);
        $count=count($rows); $grand_total=array_sum($totals);
        $page=min($page,max(1,(int)ceil($count/25))); $offset=($page-1)*25;
        if (!$allRows) { $rows=array_slice($rows,$offset,25); }
        $year_basis_label='Berdasarkan tanggal pengajuan';
        $filters=$can_filter_departments ? ['tahun'=>$year,'bangsal_filter'=>'1','bangsal'=>$selected_departments] : ['tahun'=>$year];
        if ($name_search!=='') { $filters['nama']=$name_search; }
        return compact('year','years','year_basis_label','urgencies','rows','count','page','offset','totals','grand_total',
            'departments','selected_departments','department_filter_label','filters','can_filter_departments','scope_type','scope_nik','scope_label','name_search');
    }

    public function logs(array $input)
    {
        $page=self::paging($input);
        $search=self::text($input,'search',100);
        $pattern='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        $where="aksi LIKE ? ESCAPE '!' OR target_ref LIKE ? ESCAPE '!' OR nama_aktor LIKE ? ESCAPE '!'";
        $params=[$pattern,$pattern,$pattern];
        $count=(int)$this->local('SELECT COUNT(*) total FROM cuti_audit_log WHERE '.$where,$params)[0]['total'];
        $page=min($page,max(1,(int)ceil($count/25)));
        $rows=$this->local('SELECT * FROM cuti_audit_log WHERE '.$where.' ORDER BY id_log DESC LIMIT 25 OFFSET '.(($page-1)*25),$params);
        return compact('rows','count','page');
    }
}
