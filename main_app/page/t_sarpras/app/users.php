<?php
declare(strict_types=1);

function sarpras_accounts(): array {
    $rows=sql(db('SIMRS'),'SELECT id_users AS id_user,nama_lengkap AS nama_tampilan,username,jabatan AS keterangan_jabatan,level,akses_menu FROM tb_users ORDER BY nama_lengkap')->fetchAll();
    $extensions=sql(db(),'SELECT * FROM sipensa_users_ext')->fetchAll(PDO::FETCH_UNIQUE);
    foreach($rows as &$r){$ext=$extensions[$r['id_user']]??[];$r['nik']=$ext['nik']??null;$r['is_active']=$ext['is_active']??1;$r['permissions']=json_decode($ext['permissions_json']??'[]',true)?:[];}
    return $rows;
}
function save_user(array $input): void {
    require_permission('USER_MANAGEMENT_MANAGE');$id=filter_var($input['id_user']??null,FILTER_VALIDATE_INT);
    if(!$id||!sql(db('SIMRS'),'SELECT id_users FROM tb_users WHERE id_users=?',[$id])->fetchColumn())fail('Pilih akun APTD yang sudah tersedia.');
    $nik=text_input($input,'nik',20);if($nik!==''){$peg=employee($nik);if($peg['stts_aktif']!=='AKTIF')fail('Pilih pegawai aktif.');}
    $perms=$input['permissions']??[];if(!is_array($perms)||array_diff($perms,array_keys(permissions_catalog())))fail('Daftar izin tidak valid.');
    $active=isset($input['is_active'])?1:0;
    if($id===user()['id_user']&&(!$active||!in_array('USER_MANAGEMENT_MANAGE',$perms,true)))fail('Anda tidak dapat mencabut akses administrasi akun sendiri.');
    $d=db();$d->beginTransaction();try{
        sql($d,'INSERT INTO sipensa_users_ext(id_user,nik,is_active,permissions_json,updated_at) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE nik=VALUES(nik),is_active=VALUES(is_active),permissions_json=VALUES(permissions_json),updated_at=VALUES(updated_at)',[$id,$nik?:null,$active,json_encode(array_values(array_unique($perms)),JSON_THROW_ON_ERROR),now()]);
        audit(null,'USER_MANAGEMENT_MANAGE','Perbarui izin sarpras akun APTD #'.$id);$d->commit();
    }catch(Throwable $e){if($d->inTransaction())$d->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')fail('NIK sudah terhubung ke akun lain.');throw $e;}
}
function render_users(array $d): void {
    page_heading('ADMINISTRASI','Hak akses Sarpras','Pilih akun APTD, hubungkan NIK pegawai dan tentukan izin modul. Akses menu diberikan melalui CRUD User APTD.');
    $edit=$d['edit']??null;
    if($edit){?><section class="panel"><form method="post" class="panel-body stack"><?=csrf()?><input type="hidden" name="action" value="save_user"><input type="hidden" name="id_user" value="<?=(int)$edit['id_user']?>"><h2><?=e($edit['nama_tampilan'])?> (@<?=e($edit['username'])?>)</h2><?php field('Cari pegawai aktif','employee_search','','search','data-employee-search autocomplete="off"');?><div data-employee-results></div><?php field('NIK pegawai','nik',$edit['nik']);?><label><input type="checkbox" name="is_active" <?=$edit['is_active']?'checked':''?>> Aktif di modul Sarpras</label><div class="permission-grid"><?php foreach(permissions_catalog() as $code=>[$module,$label]):?><label class="permission-card"><input type="checkbox" name="permissions[]" value="<?=e($code)?>" <?=in_array($code,$edit['permissions'],true)?'checked':''?>><span><small><?=e($module)?></small><strong><?=e($label)?></strong></span></label><?php endforeach;?></div><button class="button primary">Simpan hak akses</button></form></section><?php }
    ?><section class="panel"><div class="table-wrap"><table><thead><tr><th>Pengguna APTD</th><th>NIK</th><th>Level</th><th>Akses Sarpras</th><th></th></tr></thead><tbody><?php foreach($d['users'] as $u):?><tr><td><?=e($u['nama_tampilan'])?><small>@<?=e($u['username'])?></small></td><td><?=e($u['nik'])?></td><td><?=e($u['level'])?></td><td><?=count($u['permissions'])?> izin / <?=$u['is_active']?'Aktif':'Nonaktif'?></td><td><a href="main_app.php?page=sarpras&amp;view=users&amp;edit=<?=(int)$u['id_user']?>">Edit akses</a></td></tr><?php endforeach;?></tbody></table></div></section><?php
}
