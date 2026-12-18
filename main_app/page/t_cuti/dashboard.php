<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit('Buka modul melalui menu Input Data APTD.'); }
if (!isset($cutiError)) { echo '<div class="alert alert-danger">Modul cuti tidak dapat dibuka.</div>'; return; }
function cuti_h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function cuti_url(array $changes = [], $reset = false)
{
    $params = ['page'=>'cuti_dashboard','tab'=>$GLOBALS['cutiTab']];
    if (!$reset) {
        $keys=$GLOBALS['cutiTab']==='recap' ? ['p','tahun','nama'] : ['search','nik_pj','mapped','filter_status','filter_urgensi','dari','sampai','p','edit','tahun'];
        foreach ($keys as $key) {
            if (isset($_GET[$key]) && is_string($_GET[$key])) { $params[$key] = $_GET[$key]; }
        }
    }
    return 'main_app.php?' . http_build_query(array_merge($params,$changes));
}
function cuti_hidden($name,$value) { echo '<input type="hidden" name="'.cuti_h($name).'" value="'.cuti_h($value).'">'; }
function cuti_csrf($handler) { cuti_hidden('csrf_token',$_SESSION['cuti_csrf']); cuti_hidden('handler',$handler); }
function cuti_get_form($tab)
{
    echo '<form method="get" class="cuti-filters">';
    cuti_hidden('page','cuti_dashboard'); cuti_hidden('tab',$tab);
}
function cuti_pager(array $data, array $filters = [])
{
    $last=max(1,(int)ceil($data['count']/25));
    echo '<nav class="cuti-pager" aria-label="Halaman data"><span>'.cuti_h($data['count']).' data · Halaman '.cuti_h($data['page']).' / '.$last.'</span><div>';
    if ($data['page']>1) { echo '<a class="btn btn-sm btn-outline-secondary" href="'.cuti_h(cuti_url(array_merge($filters,['p'=>$data['page']-1]))).'">Sebelumnya</a> '; }
    if ($data['page']<$last) { echo '<a class="btn btn-sm btn-outline-secondary" href="'.cuti_h(cuti_url(array_merge($filters,['p'=>$data['page']+1]))).'">Berikutnya</a>'; }
    echo '</div></nav>';
}
function cuti_badge($status)
{
    $class=in_array($status,['DISETUJUI','Disetujui','DONE'],true) ? 'success' : (in_array($status,['DITOLAK','Ditolak','CONFLICT'],true) ? 'danger' : 'secondary');
    return '<span class="badge badge-'.$class.'">'.cuti_h($status).'</span>';
}
$cutiFlash=$_SESSION['cuti_flash'] ?? ''; unset($_SESSION['cuti_flash']);
?>
<link rel="stylesheet" href="../assets/assets-admin/css/cuti.css?v=<?= filemtime(__DIR__.'/../../../assets/assets-admin/css/cuti.css') ?>">
<section class="cuti-module">
    <div class="cuti-heading"><div><h1>Pengajuan Cuti</h1><p>Verifikasi berjenjang dan pemetaan pegawai.</p></div>
    <?php if ($cutiActor): ?><span class="cuti-role"><?= cuti_h($cutiActor['role']==='KEPEGAWAIAN' && !empty($cutiActor['can_verify_pj']) ? 'KEPEGAWAIAN + KEPALA RUANGAN' : str_replace('_',' ',$cutiActor['role'])) ?></span><?php endif; ?></div>
    <?php if ($cutiFlash): ?><div class="alert alert-info" role="status"><?= cuti_h($cutiFlash) ?></div><?php endif; ?>
    <?php if ($cutiError): ?><div class="alert alert-danger" role="alert"><?= cuti_h($cutiError) ?></div><?php endif; ?>
    <?php if ($cutiTab==='recap' && isset($cutiStatus) && $cutiStatus===422): ?><p><a class="btn btn-outline-primary" href="<?= cuti_h(cuti_url(['tab'=>'recap'],true)) ?>">Kembali ke Rekap Cuti</a></p></section><?php return; endif; ?>
    <?php if (!$cutiActor || (isset($cutiStatus) && in_array($cutiStatus,[403,503],true))): ?></section><?php return; endif; ?>
    <nav class="cuti-tabs" aria-label="Fitur pengajuan cuti">
    <?php
    $tabs=['cuti'=>'Daftar Cuti','mapping'=>'Mapping Pegawai'];
    if (AptdCutiService::canRecap($cutiActor)) { $tabs['recap']='Rekap Cuti'; }
    if (AptdCutiService::manager($cutiActor)) { $tabs['master']='Set Kepala Ruangan'; }
    if ($cutiActor['role']==='ADMIN') { $tabs['audit']='Log Audit'; }
    foreach ($tabs as $key=>$label): ?>
        <a class="<?= $key===$cutiTab ? 'active' : '' ?>" <?= $key===$cutiTab ? 'aria-current="page"' : '' ?> href="<?= cuti_h(cuti_url(['tab'=>$key],true)) ?>"><?= cuti_h($label) ?></a>
    <?php endforeach; ?></nav>
    <?php try {
    if ($cutiTab==='cuti') {
        $data=$cutiService->applications($cutiActor,$_GET);
        if ($data['summary']) { ?>
            <div class="cuti-summary" aria-label="Ringkasan seluruh pengajuan">
            <?php $counts=array_column($data['summary'],'total','status'); foreach (['Proses Pengajuan','Disetujui','Ditolak'] as $status): ?>
                <span><?= cuti_h($status) ?> <strong><?= cuti_h($counts[$status] ?? 0) ?></strong></span>
            <?php endforeach; ?><small>Seluruh periode</small></div>
        <?php }
        cuti_get_form('cuti'); ?>
            <label>Cari pegawai / pengajuan<input class="form-control" name="search" value="<?= cuti_h($_GET['search'] ?? '') ?>" maxlength="100" placeholder="Nama, NIK, nomor pengajuan"></label>
            <label>Status SIMRS<select class="form-control" name="filter_status"><option value="">Semua status</option><?php foreach (['Proses Pengajuan','Disetujui','Ditolak'] as $s): ?><option <?= ($_GET['filter_status'] ?? '')===$s ? 'selected' : '' ?>><?= cuti_h($s) ?></option><?php endforeach; ?></select></label>
            <label>Jenis cuti<select class="form-control" name="filter_urgensi"><option value="">Semua jenis</option><?php foreach (['Tahunan','Besar','Sakit','Bersalin','Alasan Penting','Keterangan Lainnya'] as $s): ?><option <?= ($_GET['filter_urgensi'] ?? '')===$s ? 'selected' : '' ?>><?= cuti_h($s) ?></option><?php endforeach; ?></select></label>
            <label>Dari tanggal cuti<input class="form-control" type="date" name="dari" value="<?= cuti_h($_GET['dari'] ?? '') ?>"></label>
            <label>Sampai tanggal cuti<input class="form-control" type="date" name="sampai" value="<?= cuti_h($_GET['sampai'] ?? '') ?>"></label>
            <button class="btn btn-primary">Tampilkan</button><a href="<?= cuti_h(cuti_url([],true)) ?>" class="btn btn-outline-secondary">Reset Filter</a>
        </form>
        <p class="small text-muted">Keputusan tiap tahap terkunci setelah disimpan. Penolakan Kepala Ruangan menghentikan proses; Kepegawaian hanya memantau.</p>
        <div class="cuti-table-wrap"><table class="table cuti-table"><thead><tr><th>Pegawai / Pengajuan</th><th>Rincian Cuti</th><th>Kepala Ruangan</th><th>Kepegawaian / SIMRS</th><th>Tindakan</th></tr></thead><tbody>
        <?php foreach ($data['rows'] as $row): $v=$row['verifikasi']; $pj=$v['status_pj'] ?? 'MENUNGGU'; $sdm=$v['status_kepegawaian'] ?? 'MENUNGGU'; ?>
            <tr><td><strong><?= cuti_h($row['nama'] ?: $row['nik']) ?></strong><small><?= cuti_h($row['nik'].' · '.$row['departemen']) ?></small><small><?= cuti_h($row['no_pengajuan']) ?></small><small>Diajukan <?= cuti_h($row['tanggal']) ?></small>
                <?php if ($row['urgensi']==='Tahunan' && isset($row['annual_balance'])): $balance=$row['annual_balance']; ?>
                    <span class="cuti-leave-balance<?= $balance['remaining']<0 ? ' cuti-leave-over' : '' ?>">
                        <strong>Sisa cuti tahunan: <?= cuti_h($balance['remaining']) ?> hari</strong>
                        <span>Terpakai <?= cuti_h($balance['used']) ?> dari <?= cuti_h($balance['allowance']) ?> hari · <?= cuti_h($balance['period_label']) ?></span>
                        <?php if ($balance['remaining']<0): ?><span>Melampaui jatah <?= cuti_h(abs($balance['remaining'])) ?> hari.</span>
                        <?php elseif ($balance['remaining']===0): ?><span>Jatah cuti tahunan telah habis.</span><?php endif; ?>
                    </span>
                <?php endif; ?></td>
            <td><strong><?= cuti_h($row['urgensi']) ?> · <?= cuti_h($row['jumlah']) ?> hari</strong><small><?= cuti_h($row['tanggal_awal'].' s.d. '.$row['tanggal_akhir']) ?></small><details><summary>Lihat rincian</summary><p><?= cuti_h($row['kepentingan']) ?></p><p>Alamat: <?= cuti_h($row['alamat']) ?></p></details></td>
            <td><?= cuti_badge($pj) ?><?php if ($pj!=='MENUNGGU'): ?><small><?= cuti_h($v['nik_verifikator_pj']) ?> · <?= cuti_h($v['waktu_verif_pj']) ?></small><small><?= cuti_h($v['catatan_pj']) ?></small><?php endif; ?></td>
            <td><?php if ($pj==='DITOLAK' && $sdm==='MENUNGGU'): ?><span class="badge badge-secondary">Tidak dilanjutkan</span><small>Ditolak Kepala Ruangan.</small><?php else: ?><?= cuti_badge($sdm) ?><?php endif; ?><?php if ($sdm!=='MENUNGGU'): ?><small><?= cuti_h($v['nik_verifikator_sdm'] ?: 'Admin (lihat log audit)') ?> · <?= cuti_h($v['waktu_verif_sdm']) ?></small><small><?= cuti_h($v['catatan_sdm']) ?></small><?php endif; ?><small>SIMRS: <?= cuti_badge($row['status']) ?></small>
                <?php if (AptdCutiService::terminalDecision($v)!==null): ?><small>Sinkronisasi: <?= cuti_badge($v['sync_status']) ?></small><?php endif; ?></td>
            <td class="cuti-actions"><?php
                $isPj=$cutiActor['role']==='PENANGGUNG_JAWAB';
                $firstStage=!empty($row['can_verify_pj']);
                $canVerify=$firstStage || (AptdCutiService::manager($cutiActor) && $row['status']==='Proses Pengajuan' && $pj==='DISETUJUI' && $sdm==='MENUNGGU');
                if ($canVerify): ?>
                <form method="post" data-cuti-confirm="Simpan verifikasi <?= $firstStage ? 'Kepala Ruangan' : 'final Kepegawaian' ?>? Keputusan ini akan terkunci dan tidak dapat diubah.">
                    <strong class="d-block mb-2"><?= $firstStage ? 'Verifikasi Kepala Ruangan' : 'Verifikasi Final' ?></strong>
                    <?php cuti_csrf($firstStage ? 'verif_pj' : 'verif_kepegawaian'); cuti_hidden('no_pengajuan',$row['no_pengajuan']); ?>
                    <label class="sr-only" for="note-<?= cuti_h($row['no_pengajuan']) ?>">Catatan untuk <?= cuti_h($row['no_pengajuan']) ?></label>
                    <textarea id="note-<?= cuti_h($row['no_pengajuan']) ?>" class="form-control form-control-sm" name="catatan" maxlength="255" rows="2" placeholder="Catatan (opsional)"></textarea>
                    <div class="cuti-buttons"><button class="btn btn-sm btn-success" name="keputusan" value="DISETUJUI">Setujui</button><button class="btn btn-sm btn-danger" name="keputusan" value="DITOLAK">Tolak</button></div>
                </form>
                <?php elseif ($pj==='DITOLAK'): ?><small>Ditolak Kepala Ruangan. Proses verifikasi berhenti; hanya pemantauan.</small>
                <?php elseif ($pj==='MENUNGGU' && !$isPj && $row['status']==='Proses Pengajuan'): ?><small>Menunggu Kepala Ruangan.</small>
                <?php else: ?><small><?= !$v && $row['status']!=='Proses Pengajuan' ? 'Riwayat final SIMRS.' : 'Keputusan tersimpan / hanya pemantauan.' ?></small><?php endif; ?>
                <?php if (AptdCutiService::terminalDecision($v)!==null && $v['sync_status']!=='DONE'): ?>
                    <p class="small text-danger">Status SIMRS belum tersinkron. <?= cuti_h($v['sync_error']) ?></p>
                    <?php if (AptdCutiService::manager($cutiActor)): ?>
                    <form method="post"><?php cuti_csrf('sync_retry'); cuti_hidden('no_pengajuan',$row['no_pengajuan']); ?><button class="btn btn-sm btn-outline-primary">Ulangi Sinkronisasi</button></form>
                    <?php else: ?><small>Hubungi Admin/Kepegawaian untuk mengulangi sinkronisasi.</small><?php endif; ?>
                <?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$data['rows']): ?><tr><td colspan="5" class="cuti-empty">Tidak ada pengajuan sesuai filter atau mapping pegawai Anda.</td></tr><?php endif; ?>
        </tbody></table></div><?php cuti_pager($data);
    } elseif ($cutiTab==='master') {
        if (!AptdCutiService::manager($cutiActor)) { throw new CutiForbidden('Fitur ini khusus Admin dan Kepegawaian.'); }
        $masters=$cutiService->masters(); $edit=null;
        $editId=AptdCutiService::text($_GET,'edit',12);
        foreach ($masters as $m) { if ((string)$m['id_pj']===$editId) { $edit=$m; } }
        $employees=$cutiService->masterEmployees();
        $accounts=$cutiService->accounts();
        $values=$edit ?? ['id_user_aptd'=>'','nik_pegawai'=>'','peran_cuti'=>'PENANGGUNG_JAWAB','jabatan_label'=>'','is_aktif'=>'1'];
        if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST' && ($_POST['handler'] ?? '')==='set_pj_save') {
            foreach (array_keys($values) as $key) { if (isset($_POST[$key]) && is_string($_POST[$key])) { $values[$key]=$_POST[$key]; } }
        }
        ?>
        <div class="cuti-panel"><h2><?= $edit ? 'Edit Master Peran' : 'Tambah Master Peran' ?></h2>
        <p class="small text-muted">Satu akun dan pegawai dapat memiliki peran Kepegawaian sekaligus Kepala Ruangan. Tambahkan satu entri untuk setiap peran dengan pasangan akun/NIK yang sama. Jabatan dan status dikelola per peran. Akses menu Dashboard Pengajuan Cuti diberikan melalui Administrasi → CRUD User.</p>
        <form method="post" class="cuti-master-form" data-cuti-master-mode="<?= $edit ? 'edit' : 'create' ?>">
            <?php cuti_csrf('set_pj_save'); if ($edit) { cuti_hidden('id_pj',$edit['id_pj']); } ?>
            <label for="cuti-account">Akun APTD<select id="cuti-account" required class="form-control cuti-searchable" name="id_user_aptd" data-placeholder="Cari nama atau username akun" aria-describedby="cuti-autofill-message"><option value="">Pilih akun</option><?php if ($edit): ?><option selected value="<?= cuti_h($edit['id_user_aptd']) ?>"><?= cuti_h($edit['akun']) ?></option><?php endif; ?><?php foreach ($accounts as $a): if ($edit && $edit['id_user_aptd']===$a['id_users']) { continue; } ?><option value="<?= cuti_h($a['id_users']) ?>" <?= (string)$values['id_user_aptd']===(string)$a['id_users'] ? 'selected' : '' ?> data-employee-nik="<?= cuti_h($a['employee_nik']) ?>" data-employee-status="<?= cuti_h($a['employee_status']) ?>"><?= cuti_h($a['nama_lengkap'].' ('.$a['username'].')') ?></option><?php endforeach; ?></select></label>
            <label for="cuti-employee">Pegawai AKTIF<select id="cuti-employee" required class="form-control cuti-searchable" name="nik_pegawai" data-placeholder="Cari nama, NIK, atau departemen" aria-describedby="cuti-autofill-message"><option value="">Pilih pegawai AKTIF</option>
            <?php if ($edit): ?><option selected value="<?= cuti_h($edit['nik_pegawai']) ?>"><?= cuti_h(($edit['pegawai']['nama'] ?? '').' · '.$edit['nik_pegawai']) ?></option><?php endif; ?>
            <?php foreach ($employees as $e): if ($edit && $edit['nik_pegawai']===$e['nik']) { continue; } ?><option value="<?= cuti_h($e['nik']) ?>" <?= $values['nik_pegawai']===$e['nik'] ? 'selected' : '' ?> data-jabatan="<?= cuti_h($e['jbtn']) ?>"><?= cuti_h($e['nama'].' · '.$e['nik'].' · '.$e['departemen']) ?></option><?php endforeach; ?></select></label>
            <label>Peran cuti<select class="form-control" name="peran_cuti"><option value="PENANGGUNG_JAWAB">Kepala Ruangan / Unit / Kasubag / Kabag / Direktur</option><option value="KEPEGAWAIAN" <?= $values['peran_cuti']==='KEPEGAWAIAN' ? 'selected' : '' ?>>Kepegawaian</option></select></label>
            <label for="cuti-jabatan">Jabatan / Unit<input id="cuti-jabatan" required class="form-control" name="jabatan_label" maxlength="100" value="<?= cuti_h($values['jabatan_label']) ?>" placeholder="Contoh: Kepala Ruangan Melati"></label>
            <label>Status<select class="form-control" name="is_aktif"><option value="1">Aktif</option><option value="0" <?= (string)$values['is_aktif']==='0' ? 'selected' : '' ?>>Nonaktif</option></select></label>
            <p id="cuti-autofill-message" class="cuti-autofill-message small text-muted" role="status"><?= $edit ? 'Data tersimpan dipertahankan saat membuka form edit.' : 'Pilih akun untuk mengisi data pegawai otomatis. Pilihan pegawai dan jabatan tetap dapat dikoreksi sebelum disimpan.' ?></p>
            <div class="cuti-buttons"><button class="btn btn-primary">Simpan Master</button><?php if ($edit): ?><a class="btn btn-outline-secondary" href="<?= cuti_h(cuti_url([],true)) ?>">Batal Edit</a><?php endif; ?></div>
        </form></div>
        <div class="cuti-table-wrap"><table class="table cuti-table"><thead><tr><th>Pegawai / Akun</th><th>Peran / Jabatan</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>
        <?php foreach ($masters as $m): ?><tr><td><strong><?= cuti_h($m['pegawai']['nama'] ?? $m['nik_pegawai']) ?></strong><small><?= cuti_h($m['nik_pegawai'].' · '.$m['akun']) ?></small></td><td><?= cuti_h(str_replace('_',' ',$m['peran_cuti'])) ?><small><?= cuti_h($m['jabatan_label']) ?></small></td><td><?= $m['is_aktif'] ? 'Aktif' : 'Nonaktif' ?><small>Pegawai: <?= cuti_h($m['pegawai']['stts_aktif'] ?? 'Tidak ditemukan') ?></small></td><td><a class="btn btn-sm btn-outline-primary" href="<?= cuti_h(cuti_url(['edit'=>$m['id_pj']],true)) ?>">Edit</a><form method="post" class="cuti-inline" data-cuti-confirm="Hapus master peran ini? Riwayat verifikasi tetap disimpan."><?php cuti_csrf('set_pj_delete'); cuti_hidden('id_pj',$m['id_pj']); ?><button class="btn btn-sm btn-outline-danger">Hapus</button></form></td></tr><?php endforeach; ?>
        <?php if (!$masters): ?><tr><td colspan="4" class="cuti-empty">Belum ada master peran cuti.</td></tr><?php endif; ?></tbody></table></div>
    <?php } elseif ($cutiTab==='mapping') {
        $manager=AptdCutiService::manager($cutiActor);
        $pj=$manager ? AptdCutiService::text($_GET,'nik_pj',20) : $cutiActor['nik'];
        $masters=$manager ? array_filter($cutiService->masters(),function($m){ return $m['peran_cuti']==='PENANGGUNG_JAWAB'; }) : [];
        $pjActive=!$manager;
        foreach ($masters as $m) { if ($m['nik_pegawai']===$pj) { $pjActive=$m['is_aktif'] && ($m['pegawai']['stts_aktif'] ?? '')==='AKTIF'; } }
        $data=$cutiService->employees($cutiActor,$_GET,$pj);
        cuti_get_form('mapping');
        if ($manager): ?><label>Kepala Ruangan<select class="form-control" name="nik_pj" required><option value="">Pilih Kepala Ruangan</option><?php foreach ($masters as $m): ?><option value="<?= cuti_h($m['nik_pegawai']) ?>" <?= $pj===$m['nik_pegawai'] ? 'selected' : '' ?>><?= cuti_h(($m['pegawai']['nama'] ?? '').' · '.$m['jabatan_label'].(!$m['is_aktif'] || ($m['pegawai']['stts_aktif'] ?? '')!=='AKTIF' ? ' (Nonaktif)' : '')) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <label>Cari pegawai<input name="search" class="form-control" maxlength="100" value="<?= cuti_h($_GET['search'] ?? '') ?>" placeholder="Nama / NIK / departemen"></label>
        <label>Daftar<select name="mapped" class="form-control"><option value="">Seluruh pegawai AKTIF</option><option value="1" <?= ($_GET['mapped'] ?? '')==='1' ? 'selected' : '' ?>>Pegawai yang sudah dipetakan</option></select></label>
        <button class="btn btn-primary">Tampilkan</button></form>
        <p class="small text-muted">Pilih pegawai dari daftar yang tersedia. Simpan menambahkan mapping terpilih; Hapus melepaskan mapping terpilih. Simpan pilihan sebelum berpindah halaman. Pegawai nonaktif hanya dapat dilepas dari mapping.</p>
        <?php if ($pj===''): ?><div class="alert alert-info">Pilih Kepala Ruangan lalu klik Tampilkan untuk mengelola mapping.</div><?php endif; ?>
        <?php if ($pj!=='' && !$pjActive): ?><div class="alert alert-warning">Kepala Ruangan ini nonaktif. Mapping lama dapat dilepas, tetapi pegawai baru tidak dapat ditambahkan.</div><?php endif; ?>
        <form method="post" data-cuti-confirm="Simpan perubahan mapping terpilih?">
        <?php cuti_hidden('csrf_token',$_SESSION['cuti_csrf']); cuti_hidden('nik_pj',$pj); ?>
        <div class="cuti-table-wrap"><table class="table cuti-table"><thead><tr><th><input type="checkbox" data-cuti-select-all aria-label="Pilih semua pegawai di halaman ini" <?= $pj==='' ? 'disabled' : '' ?>></th><th>NIK</th><th>Nama Pegawai</th><th>Departemen</th><th>Status Pegawai</th><th>Mapping</th></tr></thead><tbody>
        <?php foreach ($data['rows'] as $e): ?><tr><td><input type="checkbox" name="selected_niks[]" value="<?= cuti_h($e['nik']) ?>" aria-label="Pilih <?= cuti_h($e['nama']) ?>" <?= $pj==='' ? 'disabled' : '' ?>></td><td><?= cuti_h($e['nik']) ?></td><td><?= cuti_h($e['nama']) ?></td><td><?= cuti_h($e['departemen']) ?></td><td><?= cuti_h($e['stts_aktif']) ?></td><td><?= in_array($e['nik'],$data['mapped'],true) ? 'Sudah dipetakan' : 'Belum dipetakan' ?></td></tr><?php endforeach; ?>
        <?php if (!$data['rows']): ?><tr><td colspan="6" class="cuti-empty">Tidak ada pegawai sesuai pencarian.</td></tr><?php endif; ?></tbody></table></div>
        <div class="cuti-buttons"><button class="btn btn-primary" name="handler" value="mapping_bulk_save" <?= $pj==='' || !$pjActive ? 'disabled' : '' ?>>Simpan Mapping Terpilih</button><button class="btn btn-outline-danger" name="handler" value="mapping_delete" <?= $pj==='' ? 'disabled' : '' ?>>Hapus Mapping Terpilih</button></div>
        </form><?php cuti_pager($data);
    } elseif ($cutiTab==='recap') {
        $data=$cutiRecap ?? $cutiService->recap($_GET);
        cuti_get_form('recap'); ?>
        <label>Tahun<select name="tahun" class="form-control"><?php foreach($data['years'] as $year): ?><option value="<?= cuti_h($year) ?>" <?= $year===$data['year'] ? 'selected' : '' ?>><?= cuti_h($year) ?></option><?php endforeach; ?></select></label>
        <label for="cuti-recap-name">Nama pegawai<input id="cuti-recap-name" type="search" name="nama" class="form-control" maxlength="100" value="<?= cuti_h($data['name_search']) ?>" placeholder="Cari nama pegawai..."></label>
        <?php if ($data['can_filter_departments']): cuti_hidden('bangsal_filter','1'); ?>
        <div class="cuti-multicheck-field"><span id="cuti-bangsal-label">Bangsal</span>
        <details class="cuti-multicheck" data-cuti-multicheck>
            <summary aria-labelledby="cuti-bangsal-label cuti-bangsal-selection"><span id="cuti-bangsal-selection" data-cuti-selection-label><?= count($data['selected_departments']) ?> bangsal dipilih</span></summary>
            <div class="cuti-multicheck-panel">
                <input type="search" class="form-control" placeholder="Cari bangsal..." aria-label="Cari bangsal" autocomplete="off" data-cuti-option-search>
                <div class="cuti-multicheck-tools"><button type="button" class="btn btn-sm btn-outline-primary" data-cuti-check-visible>Pilih semua</button><button type="button" class="btn btn-sm btn-outline-secondary" data-cuti-clear-visible>Bersihkan pilihan</button></div>
                <div class="cuti-multicheck-options"><?php foreach($data['departments'] as $department): ?>
                    <label class="cuti-multicheck-option" data-cuti-option><input type="checkbox" name="bangsal[]" value="<?= cuti_h($department['code']) ?>" <?= in_array($department['code'],$data['selected_departments'],true) ? 'checked' : '' ?>><span><?= cuti_h($department['name']) ?></span></label>
                <?php endforeach; ?><p class="small text-muted" data-cuti-no-options hidden>Tidak ada bangsal yang cocok.</p></div>
                <small class="cuti-multicheck-hint">Saat mencari, tombol pilihan hanya berlaku untuk hasil pencarian. Tanpa pilihan, rekap kosong. Pilih Tampilkan atau Export PDF untuk menerapkan.</small>
            </div>
        </details></div>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary">Tampilkan</button>
        <button type="submit" name="download" value="pdf" class="btn btn-outline-primary">Export PDF</button>
        </form>
        <p class="small text-muted">Tahun <?= cuti_h($data['year']) ?> berdasarkan tanggal pengajuan. Hanya pegawai berstatus AKTIF, termasuk yang belum memiliki cuti disetujui. Satuan hari; hanya status Disetujui yang dijumlahkan.</p>
        <p class="small text-muted" data-cuti-recap-scope>Cakupan: <?= cuti_h($data['scope_label']) ?>.</p>
        <?php if ($data['name_search']!==''): ?><p class="small text-muted" data-cuti-recap-name>Nama pegawai: <?= cuti_h($data['name_search']) ?>.</p><?php endif; ?>
        <?php if ($data['can_filter_departments']): ?><p class="small text-muted">Bangsal: <?= cuti_h($data['department_filter_label']) ?>.</p><?php endif; ?>
        <div class="cuti-table-wrap"><table class="table cuti-table cuti-recap-table"><thead><tr><th>No.</th><th>Departemen</th><th>NIK</th><th>Nama Pegawai</th><?php foreach($data['urgencies'] as $urgency): ?><th class="cuti-number"><?= cuti_h($urgency) ?></th><?php endforeach; ?><th class="cuti-number">Total</th></tr></thead><tbody>
        <?php foreach($data['rows'] as $i=>$row): ?><tr><td><?= cuti_h($data['offset']+$i+1) ?></td><td><?= cuti_h($row['department_name']) ?></td><td><?= cuti_h($row['nik']) ?></td><td><?= cuti_h($row['nama']) ?></td><?php foreach($data['urgencies'] as $urgency): ?><td class="cuti-number"><?= cuti_h($row['days'][$urgency]) ?></td><?php endforeach; ?><td class="cuti-number"><strong><?= cuti_h($row['total']) ?></strong></td></tr><?php endforeach; ?>
        <?php if(!$data['rows']): ?><tr><td colspan="<?= count($data['urgencies'])+5 ?>" class="cuti-empty">Tidak ada data pegawai.</td></tr><?php endif; ?>
        </tbody><tfoot><tr><th colspan="4">Total seluruh pegawai</th><?php foreach($data['urgencies'] as $urgency): ?><th class="cuti-number"><?= cuti_h($data['totals'][$urgency]) ?></th><?php endforeach; ?><th class="cuti-number"><?= cuti_h($data['grand_total']) ?></th></tr></tfoot></table></div>
        <?php cuti_pager($data,$data['filters']);
    } elseif ($cutiTab==='audit') {
        if ($cutiActor['role']!=='ADMIN') { throw new CutiForbidden('Log audit hanya untuk Admin.'); }
        $data=$cutiService->logs($_GET); cuti_get_form('audit'); ?>
        <label>Cari aktivitas<input name="search" class="form-control" maxlength="100" value="<?= cuti_h($_GET['search'] ?? '') ?>" placeholder="Aksi, nomor pengajuan, nama aktor"></label><button class="btn btn-primary">Cari</button></form>
        <div class="cuti-table-wrap"><table class="table cuti-table"><thead><tr><th>Waktu</th><th>Aktor</th><th>Aksi / Referensi</th><th>Detail</th></tr></thead><tbody>
        <?php foreach ($data['rows'] as $log): ?><tr><td><?= cuti_h($log['created_at']) ?></td><td><?= cuti_h($log['nama_aktor']) ?><small><?= cuti_h($log['nik_aktor'].' · '.$log['peran_aktor']) ?></small></td><td><?= cuti_h($log['aksi']) ?><small><?= cuti_h($log['target_ref']) ?></small></td><td><details><summary>Lihat detail</summary><pre><?= cuti_h(json_encode(json_decode($log['detail_json']),JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre></details><small><?= cuti_h($log['ip_address']) ?></small></td></tr><?php endforeach; ?>
        <?php if (!$data['rows']): ?><tr><td colspan="4" class="cuti-empty">Belum ada aktivitas sesuai filter.</td></tr><?php endif; ?></tbody></table></div><?php cuti_pager($data);
    }
    } catch (Throwable $e) {
        if ($e instanceof InvalidArgumentException || $e instanceof CutiForbidden) { $message=$e->getMessage(); }
        else { error_log('APTD cuti view: '.$e->getMessage()); $message='Data cuti belum dapat ditampilkan. Hubungi administrator.'; }
        echo '<div class="alert alert-danger" role="alert">'.cuti_h($message).'</div>';
    } ?>
</section>
<script src="../assets/assets-admin/js/cuti.js?v=<?= filemtime(__DIR__.'/../../../assets/assets-admin/js/cuti.js') ?>"></script>
