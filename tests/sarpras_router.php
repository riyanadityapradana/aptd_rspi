<?php
// Only the isolated PHP development server may execute this test fixture.
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
$config=json_decode(file_get_contents(__DIR__.'/../storage/sarpras/test-fixture.json'),true,512,JSON_THROW_ON_ERROR);
foreach(['local'=>'web','source'=>'source'] as $k=>$type)if(!preg_match('/^aptd_sarpras_test_'.$type.'_\d+_[a-f0-9]{6}$/D',$config[$k]))exit;
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')){return false;}
$server2='127.0.0.1';$username2='root';$password2='';$database2=$config['source'];
putenv('SARPRAS_DB_HOST=127.0.0.1');putenv('SARPRAS_DB_NAME='.$config['local']);putenv('SARPRAS_DB_USER=root');putenv('SARPRAS_DB_PASSWORD=');putenv('SARPRAS_SYNC_ENABLED=1');
session_save_path(__DIR__.'/../storage/sarpras');session_start();$_SESSION['login_aptd_rspi']=true;$_SESSION['id_user']=(int)($_SERVER['HTTP_X_TEST_USER']??$_SESSION['id_user']??1);$_SESSION['nama_lengkap']='Penguji HTTP';
if($path==='/__fixture_login'){$_SESSION['id_user']=(int)($_GET['id']??1);header('Location: /main_app/main_app.php?page=sarpras');exit;}
$mysqli=new mysqli('127.0.0.1','root','',$database2);
require __DIR__.'/../config/akses.php';require __DIR__.'/../main_app/main_app.php';
