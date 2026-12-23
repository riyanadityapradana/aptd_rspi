import {spawn,spawnSync} from 'node:child_process';
import {readFileSync,unlinkSync,writeFileSync} from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..'),php='C:/xampp/php/php.exe';
const fixture=path.join(root,'storage/sarpras/test-fixture.json');
const setup=spawnSync(php,[path.join(root,'tests/sarpras_test.php'),'--keep-for-http'],{encoding:'utf8',windowsHide:true});
if(setup.error)throw setup.error;if(setup.status!==0)throw Error(setup.stdout+setup.stderr);console.log(setup.stdout.trim());
const server=spawn(php,['-S','127.0.0.1:18972','-t',root,path.join(root,'tests/sarpras_router.php')],{windowsHide:true,stdio:'ignore'});
let checks=0,cookie='';const base='http://127.0.0.1:18972/main_app/main_app.php?page=sarpras';
const check=(v,s)=>{if(!v)throw Error(s);checks++;};
async function get(url,options={}){const response=await fetch(url,{redirect:'manual',...options,headers:{Cookie:cookie,'X-Test-User':'1',...options.headers}});const c=response.headers.get('set-cookie');if(c)cookie=c.split(';')[0];return response;}
try{
 for(let n=0;n<40;n++){try{await fetch(base);break;}catch{await new Promise(r=>setTimeout(r,100));}}
 for(const view of ['monitoring','pengajuan','detail&id=QA-FAIL','laporan','users','audit']){const r=await get(base+'&view='+view);check(r.status===200,'Render '+view+': '+r.status);const h=await r.text();check(h.includes('id="aptdSidebar"')&&h.includes('id="aptdLayout"')&&h.includes('sarpras-module')&&!h.includes('api.php'),'Layout APTD '+view);check((h.match(/<html\b/g)||[]).length===1&&!h.includes('Kembali ke menu APTD'),'Satu shell '+view);}
 let navigation=await get(base+'&view=pengajuan');let shell=await navigation.text();
 check(shell.includes('>Penunjang Sarana &amp; Prasarana</summary>'),'Grup Sarpras mandiri');
 check((shell.match(/aria-current="page"/g)||[]).length===1,'Satu submenu aktif');
 const nonce=shell.match(/<script nonce="([^"]+)"/)[1];check(navigation.headers.get('content-security-policy').includes("'nonce-"+nonce+"'"),'Script shell memakai nonce CSP');
 navigation=await get(base,{headers:{'X-Test-User':'4'}});shell=await navigation.text();check(!shell.includes('page=sarpras&amp;view='),'Tanpa izin tidak menampilkan submenu');
 navigation=await get(base+'&view=users',{headers:{'X-Test-User':'4'}});check(navigation.status===403,'Akses langsung Manajemen User ditolak');
 let r=await get(base+'&view=detail&id=QA-FAIL');const html=await r.text();writeFileSync(path.join(root,'storage/sarpras/http-detail.html'),html);const token=html.match(/name="csrf" value="([a-f0-9]+)"/)[1];
 r=await get(base,{method:'POST',body:new URLSearchParams({action:'pj',no_pengajuan:'QA-FAIL',version:'1',status_proses:'Cek Teknis'})});check(r.status===419,'CSRF wajib');
 const upload=new FormData();for(const [k,v] of Object.entries({csrf:token,action:'upload',no_pengajuan:'QA-FAIL',version:'1',jenis_lampiran:'SURVEI_TEKNIS'}))upload.set(k,v);
 upload.set('foto',new Blob([readFileSync(path.join(root,'storage/sarpras/test.png'))],{type:'image/png'}),'survey.png');
 r=await get(base,{method:'POST',body:upload});check(r.status===302,'Upload berhasil: '+r.status);
 r=await get(base+'&view=detail&id=QA-FAIL');const detail=await r.text();const media=detail.match(/handler=media&amp;id=(\d+)/)[1];
 r=await get(base+'&handler=media&id='+media);const bytes=Buffer.from(await r.arrayBuffer());check(r.status===200&&bytes[0]===255&&bytes[1]===216,'PNG di-encode JPEG');
 r=await get(base+'&handler=media&id='+media,{headers:{'X-Test-User':'3'}});check(r.status===403,'Media wajib akses menu');
 for(const format of ['pdf','xlsx']){r=await get(base+'&view=laporan&export='+format);const bytes=Buffer.from(await r.arrayBuffer());check(r.status===200&&(format==='pdf'?bytes.subarray(0,4).toString()==='%PDF':bytes[0]===80&&bytes[1]===75),'Ekspor '+format);}
 r=await get(base+'&view=detail&id=QA-OK&export=pdf');check(r.status===200&&Buffer.from(await r.arrayBuffer()).subarray(0,4).toString()==='%PDF','PDF dokumen pengajuan');
 r=await get(base+'&handler=pegawai_search&q=QA');check(r.status===200&&(await r.json()).data.length===1,'Cari pegawai');
 r=await get(base+'&handler=pegawai_search&q=QA',{headers:{'X-Test-User':'4'}});check(r.status===403,'Cari pegawai admin saja');
 r=await get(base,{headers:{'X-Test-User':'3'}});shell=await r.text();check(r.status===403&&shell.includes('id="aptdSidebar"')&&!shell.includes('>Penunjang Sarana &amp; Prasarana</summary>'),'Tanpa akses_menu grup dan halaman tertutup');
 console.log(checks+' pemeriksaan HTTP lulus.');
}finally{
 server.kill();
 const config=JSON.parse(readFileSync(fixture,'utf8'));
 const cleanup=`$d=new PDO('mysql:host=127.0.0.1;charset=utf8mb4','root','');foreach(json_decode($argv[1],true) as $n){if(!preg_match('/^aptd_sarpras_test_(web|source)_\\d+_[a-f0-9]{6}$/D',$n))exit(1);if(str_contains($n,'_web_'))foreach($d->query('SELECT path_file FROM '.chr(96).$n.chr(96).'.sipensa_lampiran') as $r){if(preg_match('#^uploads/[a-f0-9]{40}\\.jpg$#D',$r['path_file'])){$p=$argv[2].'/'.$r['path_file'];if(is_file($p))unlink($p);}}$d->exec('DROP DATABASE IF EXISTS '.chr(96).$n.chr(96));}`;
 const result=spawnSync(php,['-r',cleanup,JSON.stringify(config),path.join(root,'storage/sarpras')],{encoding:'utf8',windowsHide:true});if(result.status!==0)console.error(result.stderr);
 unlinkSync(fixture);unlinkSync(path.join(root,'storage/sarpras/test.png'));
}
