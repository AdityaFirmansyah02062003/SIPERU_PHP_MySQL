<?php
declare(strict_types=1);
session_start();
require dirname(__DIR__).'/src/Siperu.php';
$base=dirname(__DIR__);
$uploadDir=$base.'/data/uploads';
if(!is_dir($uploadDir)) @mkdir($uploadDir,0777,true);
$app=new Siperu();
$app->seed($base.'/data/seed.json');
function e($v){return htmlspecialchars((string)($v??''),ENT_QUOTES,'UTF-8');}
function badge($s){
  $map=['DRAF'=>['#f1f5f9','#cbd5e1','#334155','Belum dikirim'],'MENUNGGU'=>['#fffbeb','#fcd34d','#92400e','Menunggu verifikasi BAUSP - Belum mengunci slot'],
        'DISETUJUI'=>['#ecfdf5','#6ee7b7','#065f46','Hak pakai berlaku'],'DITOLAK'=>['#fef2f2','#fca5a5','#991b1b','Pengajuan ditolak'],
        'DIBATALKAN'=>['#f8fafc','#e2e8f0','#475569','Dibatalkan peminjam'],'BARU'=>['#fffbeb','#fcd34d','#92400e','Terkirim'],
        'DIBALAS'=>['#ecfdf5','#6ee7b7','#065f46','Ditanggapi'],'TERKIRIM'=>['#fffbeb','#fcd34d','#92400e','Terkirim']];
  $c=$map[$s]??['#f1f5f9','#cbd5e1','#334155',''];
  return '<span class="badge" title="'.e($c[3]).'" style="background:'.$c[0].';border-color:'.$c[1].';color:'.$c[2].'">'.e($s).($s==='MENUNGGU'?' <span class="badge-note">- Belum mengunci slot</span>':'').'</span>';
}
function fmt($iso){$m=['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];$t=strtotime($iso);return date('d',$t).' '.$m[(int)date('n',$t)-1].' '.date('Y, H.i',$t).' WIB';}
function fmtRange($a,$b){return date('Y-m-d',strtotime($a))===date('Y-m-d',strtotime($b))?fmt($a).' - '.date('H.i',strtotime($b)).' WIB':fmt($a).' - '.fmt($b);}
function kb($bytes){if(!$bytes)return '-';return $bytes<1024?$bytes.' B':($bytes<1048576?round($bytes/1024,1).' KB':round($bytes/1048576,2).' MB');}
$user=$_SESSION['user']??null;
$page=$_GET['page']??($user?($user['peran']==='admin'?'admin-dasbor':'indeks'):'login');
$flash=$_SESSION['flash']??'';unset($_SESSION['flash']);
$adminPages=['admin-dasbor','admin-persetujuan','admin-detail-verifikasi','admin-ruangan','admin-jadwal','admin-laporan','admin-laporan-csv','admin-pengaturan','admin-sop','admin-helpdesk'];
$peminjamPages=['indeks','detail-ruangan','kalender','ajukan','draf','berhasil','pengajuan-saya','detail-pengajuan','helpdesk'];
if($user && in_array($page,$adminPages,true) && $user['peran']!=='admin'){$_SESSION['flash']='Halaman itu hanya untuk Admin Ruangan BAUSP.';header('Location: ?page=indeks');exit;}
if($user && in_array($page,$peminjamPages,true) && $user['peran']!=='peminjam'){$_SESSION['flash']='Halaman itu hanya untuk Peminjam.';header('Location: ?page=admin-dasbor');exit;}

function storeUpload(Siperu $app,string $uploadDir): ?array {
  if(empty($_FILES['lampiran']['name'])) return null;
  $f=$_FILES['lampiran'];
  if($f['error']!==UPLOAD_ERR_OK) throw new DomainException('Unggahan lampiran gagal. Coba lagi.');
  $meta=['namaBerkas'=>basename($f['name']),'mimeType'=>$f['type']?:'application/octet-stream','ukuranByte'=>(int)$f['size']];
  $app->validateDocument($meta);
  $stored='lampiran-'.bin2hex(random_bytes(6)).'-'.preg_replace('/[^A-Za-z0-9._-]/','_',basename($f['name']));
  if(!move_uploaded_file($f['tmp_name'],$uploadDir.'/'.$stored)) throw new DomainException('Berkas lampiran gagal disimpan di server.');
  return $meta+['namaTersimpan'=>$stored,'diunggahPada'=>date('c'),'ringkasanPratinjau'=>null];
}
function sampleDoc(string $uploadDir,string $judul,string $pemohon,string $ruang): array {
  $pdf=Siperu::samplePdf($judul,$pemohon,$ruang);
  $stored='contoh-surat-'.bin2hex(random_bytes(6)).'.pdf';
  file_put_contents($uploadDir.'/'.$stored,$pdf);
  return ['namaBerkas'=>'Contoh_Surat_Permohonan_Data_Uji.pdf','mimeType'=>'application/pdf','ukuranByte'=>strlen($pdf),
          'namaTersimpan'=>$stored,'diunggahPada'=>date('c'),
          'ringkasanPratinjau'=>"Surat Permohonan Peminjaman Ruangan (Data Uji) - Pemohon: $pemohon - Ruangan: $ruang - Kegiatan: $judul"];
}

if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  $a=$_POST['action']??'';
  if($a==='login'){
    if(trim($_POST['nim']??'')===''||($_POST['password']??'')==='') throw new DomainException('NIM/NIDN dan kata sandi tidak boleh kosong.');
    $u=$app->login(trim($_POST['nim']),$_POST['password'],$_POST['peran']);
    if(!$u) throw new DomainException('NIM/NIDN atau kata sandi tidak sesuai.');
    $_SESSION['user']=$u;header('Location: ?page='.($u['peran']==='admin'?'admin-dasbor':'indeks'));exit;
  }
  if(!$user) throw new DomainException('Silakan login dulu.');
  if($a==='logout'){session_destroy();header('Location: ?page=login');exit;}
  if($a==='ajukan'){
    $mulai=$_POST['tanggal'].'T'.$_POST['jam_mulai'].':00+07:00';$selesai=$_POST['tanggal'].'T'.$_POST['jam_selesai'].':00+07:00';
    $room=$app->one('SELECT * FROM ruangan WHERE id=?',[$_POST['ruangan_id']]);
    $dokMeta=storeUpload($app,$uploadDir);
    if(!$dokMeta && !empty($_POST['contoh_surat'])) $dokMeta=sampleDoc($uploadDir,$_POST['nama_kegiatan']?:'Kegiatan Akademik Mahasiswa UDINUS',$_POST['peminjam_nama']?:$user['nama'],$room['kode']??'Ruangan UDINUS');
    $in=['id'=>$_POST['id']??null,'ruangan_id'=>$_POST['ruangan_id'],'mulai'=>$mulai,'selesai'=>$selesai,'nama_kegiatan'=>trim($_POST['nama_kegiatan']??''),'keperluan'=>trim($_POST['keperluan']??''),'jumlah_peserta'=>(int)($_POST['jumlah_peserta']??0),'peminjam_nama'=>trim($_POST['peminjam_nama']??''),'peminjam_email'=>trim($_POST['peminjam_email']??''),'peminjam_unit'=>trim($_POST['peminjam_unit']??''),'dokumenMeta'=>$dokMeta,'hapusLampiran'=>!empty($_POST['hapus_lampiran'])];
    $p=$app->createApplication($user,$in,($_POST['mode']??'')==='draf');
    $_SESSION['flash']=$p['status']==='DRAF'?'Draf pengajuan berhasil disimpan.':'Pengajuan '.$p['kode_tiket'].' berhasil terkirim dan berstatus MENUNGGU.';
    header('Location: ?page='.(($p['status']==='DRAF')?'draf':'berhasil').'&id='.$p['id']);exit;
  }
  if($a==='batal'){$p=$app->cancel($user,$_POST['id'],$_POST['alasan']??'');$_SESSION['flash']='Pengajuan '.$p['kode_tiket'].' berhasil dibatalkan.';header('Location: ?page=pengajuan-saya');exit;}
  if($a==='hapus-draf'){$app->deleteDraft($user,$_POST['id']);$_SESSION['flash']='Draf pengajuan berhasil dihapus.';header('Location: ?page=draf');exit;}
  if($a==='setujui'||$a==='tolak'){$p=$app->decide($user,$_POST['id'],$a==='setujui'?'DISETUJUI':'DITOLAK',$_POST['alasan']??'');$_SESSION['flash']='Pengajuan '.$p['kode_tiket'].' '.$p['status'].'. Peminjam menerima notifikasi.';header('Location: ?page='.($_POST['kembali']??'admin-persetujuan'));exit;}
  if($a==='helpdesk'){$app->createTicket($user,$_POST['kategori'],$_POST['subjek'],$_POST['pesan']);$_SESSION['flash']='Pertanyaan Anda telah diteruskan ke Helpdesk BAUSP.';header('Location: ?page=helpdesk');exit;}
  if($a==='balas-helpdesk'){$app->replyTicket($user,$_POST['id'],$_POST['pesan']);$_SESSION['flash']='Balasan tiket terkirim ke peminjam.';header('Location: ?page=admin-helpdesk');exit;}
  if($a==='notif-baca'){$app->markNotificationRead($user,$_POST['id']);header('Location: ?page=pengajuan-saya');exit;}
  if($a==='notif-baca-semua'){$app->markAllNotificationsRead($user);header('Location: ?page=pengajuan-saya');exit;}
  if($a==='ruangan-simpan'){
    $r=$app->saveRoom($user,['kode'=>$_POST['kode'],'nama'=>$_POST['nama'],'jenis'=>$_POST['jenis'],'kapasitas'=>$_POST['kapasitas'],'fasilitas'=>$_POST['fasilitas'],'deskripsi'=>$_POST['deskripsi'],'aktif'=>isset($_POST['aktif'])],$_POST['id']?:null);
    $_SESSION['flash']='Ruangan '.$r['kode'].' berhasil disimpan.';header('Location: ?page=admin-ruangan');exit;
  }
  if($a==='ruangan-toggle'){$r=$app->toggleRoom($user,$_POST['id']);$_SESSION['flash']='Ruangan '.$r['kode'].($r['aktif']?' diaktifkan.':' dinonaktifkan.');header('Location: ?page=admin-ruangan');exit;}
  if($a==='jadwal-simpan'){
    $j=$app->saveSchedule($user,['ruangan_id'=>$_POST['ruangan_id'],'kode_matkul'=>$_POST['kode_matkul'],'kegiatan'=>$_POST['kegiatan'],'dosen'=>$_POST['dosen'],'mulai'=>$_POST['tanggal'].'T'.$_POST['jam_mulai'].':00+07:00','selesai'=>$_POST['tanggal'].'T'.$_POST['jam_selesai'].':00+07:00'],$_POST['id']?:null);
    $_SESSION['flash']='Jadwal kuliah berhasil disimpan ke data lokal SIPERU.';header('Location: ?page=admin-jadwal');exit;
  }
  if($a==='jadwal-toggle'){$j=$app->toggleSchedule($user,$_POST['id']);$_SESSION['flash']=$j['aktif']?'Jadwal akademik diaktifkan (memblokir slot).':'Jadwal akademik dinonaktifkan.';header('Location: ?page=admin-jadwal');exit;}
  if($a==='jadwal-hapus'){$app->deleteSchedule($user,$_POST['id']);$_SESSION['flash']='Jadwal kuliah dihapus dari data lokal.';header('Location: ?page=admin-jadwal');exit;}
  if($a==='simulasi-siakad'){$app->simulateSiakad($user);$_SESSION['flash']='Catatan pengecekan adaptor SIAKAD bersyarat berhasil dicatat.';header('Location: ?page=admin-jadwal');exit;}
  if($a==='pengaturan'){$app->saveSettings($user,$_POST);$_SESSION['flash']='Pengaturan sistem SIPERU berhasil disimpan.';header('Location: ?page=admin-pengaturan');exit;}
 }catch(Throwable $ex){$flash=$ex->getMessage();}
}

// Unduhan lampiran (pemilik atau admin) dan rekap CSV (admin).
if($page==='unduh-lampiran' && $user){
  try{
    $p=$app->applicationFor($user,$_GET['id']??'');
    if(empty($p['dokumen'])) throw new DomainException('Dokumen lampiran tidak ditemukan.');
    $path=$uploadDir.'/'.basename((string)$p['dokumen_tersimpan']);
    if(empty($p['dokumen_tersimpan']) || !is_file($path)){
      // Lampiran data uji lama tanpa berkas fisik: sajikan PDF contoh agar tetap bisa diperiksa.
      $room=$app->one('SELECT kode FROM ruangan WHERE id=?',[$p['ruangan_id']]);
      $pdf=Siperu::samplePdf($p['nama_kegiatan'],$p['peminjam_nama'],$room['kode']??'Ruangan UDINUS');
      header('Content-Type: application/pdf');header('Content-Disposition: inline; filename="'.basename($p['dokumen']).'"');echo $pdf;exit;
    }
    header('Content-Type: '.($p['dokumen_mime']?:'application/pdf'));
    header('Content-Disposition: inline; filename="'.basename($p['dokumen']).'"');
    header('Content-Length: '.filesize($path));readfile($path);exit;
  }catch(Throwable $ex){$flash=$ex->getMessage();$page=$user['peran']==='admin'?'admin-persetujuan':'pengajuan-saya';}
}
if($page==='admin-laporan-csv' && $user){
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="rekap-penggunaan-ruangan.csv"');
  echo $app->reportCsv(['gedung'=>$_GET['gedung']??'','lantai'=>$_GET['lantai']??'','tanggalMulai'=>$_GET['tanggalMulai']??'','tanggalSelesai'=>$_GET['tanggalSelesai']??'']);exit;
}
$rooms=$app->all('SELECT * FROM ruangan ORDER BY kode');
$roomBy=[];foreach($rooms as $r)$roomBy[$r['id']]=$r;
$settings=$app->settings();
function roomImg($r,$cls='roomimg'){
  $f=$r['jenis']==='Auditorium'?'udinus_auditorium_hall_1797269051429.jpg':($r['jenis']==='Studio'?'udinus_studio_lab_1797269052589.jpg':'udinus_seminar_room_1797269052251.jpg');
  return '<div class="roomimgwrap '.$cls.'"><img src="assets/'.$f.'" alt="'.e($r['nama'].' ('.$r['kode'].') - '.$r['jenis'].' UDINUS').'"><div class="roomimg-grad"></div><div class="roomimg-meta"><span class="mono code-chip">'.e($r['kode']).'</span><span>'.e($r['jenis']).'</span></div></div>';
}
$titles=['indeks'=>'Beranda / Indeks Ruangan','detail-ruangan'=>'Detail Ruangan','kalender'=>'Kalender Ketersediaan','ajukan'=>'Ajukan Peminjaman','draf'=>'Draf Pengajuan','berhasil'=>'Pengajuan Berhasil','pengajuan-saya'=>'Pengajuan Saya','detail-pengajuan'=>'Detail Pengajuan','helpdesk'=>'Helpdesk BAUSP','admin-dasbor'=>'Dasbor','admin-persetujuan'=>'Persetujuan','admin-detail-verifikasi'=>'Detail Verifikasi','admin-ruangan'=>'Kelola Ruangan','admin-jadwal'=>'Jadwal Kuliah','admin-laporan'=>'Laporan & Rekap','admin-helpdesk'=>'Tiket Helpdesk Masuk','admin-pengaturan'=>'Pengaturan Sistem','admin-sop'=>'Pusat Bantuan & SOP BAUSP'];
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SIPERU UDINUS</title>
<style>
:root{--navy:#003366;--blue:#004A99;--accent:#0066CC;--gold:#D97706}
*{box-sizing:border-box}body{margin:0;font-family:'Plus Jakarta Sans',-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;background:#f8fafc;color:#0f172a;font-size:15px}
a{color:var(--blue);text-decoration:none}button,input,select,textarea{font:inherit}.mono{font-family:'IBM Plex Mono',ui-monospace,monospace}
h1{font-size:26px;letter-spacing:-.02em;margin:0 0 6px;color:#0f172a}h2{font-size:19px;margin:22px 0 10px}h3{margin:0 0 10px;font-size:16px}.muted{color:#64748b;font-size:14px}.small{font-size:12.5px}
.layout{display:flex;min-height:100vh}.side{width:256px;flex-shrink:0;background:#002855;color:#fff;display:flex;flex-direction:column;position:sticky;top:0;height:100vh}
.brand{padding:20px;border-bottom:1px solid rgba(255,255,255,.1);display:flex;gap:12px;align-items:center}.logo{width:36px;height:36px;border-radius:8px;background:#fff;color:var(--navy);font-weight:800;font-size:12px;display:flex;align-items:center;justify-content:center}
.brand b{font-size:16px;letter-spacing:-.01em}.brand .sub{font-size:11px;color:#bfdbfe}
nav.main{flex:1;padding:16px 12px;display:flex;flex-direction:column;gap:4px;overflow-y:auto}
.nav{display:flex;align-items:center;gap:12px;padding:10px 14px;border-radius:8px;color:#dbeafe;font-size:14px;font-weight:500;border:0;background:none;width:100%;text-align:left;cursor:pointer}
.nav:hover{background:rgba(255,255,255,.1);color:#fff}.nav.active{background:#0052A5;color:#fff;font-weight:600}.nav.logout{color:#fecaca}.nav.logout:hover{background:rgba(69,10,10,.5);color:#fff}
.nav .count{margin-left:auto;background:#f59e0b;color:#020617;font-size:11px;font-weight:700;padding:1px 7px;border-radius:5px}
.account{padding:16px;border-top:1px solid rgba(255,255,255,.1);background:#001F44;font-size:12px}.account b{color:#fff}.account .dim{color:#bfdbfe;margin-top:2px}.account .proto{margin-top:10px;padding-top:10px;border-top:1px solid rgba(255,255,255,.1);color:#fde68a;font-size:11px}
.content{flex:1;min-width:0;display:flex;flex-direction:column}
header.top{position:sticky;top:0;z-index:30;background:#fff;border-bottom:1px solid #e2e8f0;height:64px;display:flex;align-items:center;justify-content:space-between;padding:0 32px;gap:16px}
.crumb{font-size:14px}.crumb b{color:var(--navy)}.crumb span{color:#94a3b8;margin:0 8px}.crumb i{font-style:normal;color:#334155;font-weight:500}
.banner{background:#eff6ff;border-bottom:1px solid #bfdbfe;padding:8px 32px;font-size:12px;color:#334155;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.banner b{color:var(--navy)}
main{flex:1;padding:32px;max-width:1280px;width:100%;margin:0 auto}
.card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:22px}.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:18px}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px}.stat-num{font-size:32px;font-weight:800;letter-spacing:-.02em}
.badge{display:inline-flex;align-items:center;gap:6px;padding:2px 8px;font-size:12px;font-weight:600;border:1px solid;border-radius:5px;white-space:nowrap}.badge-note{font-weight:400;opacity:.85}
.btn{background:var(--navy);color:#fff;border:0;border-radius:8px;padding:10px 18px;font-weight:600;font-size:14px;cursor:pointer;display:inline-block}.btn:hover{background:var(--blue)}
.btn2{background:#fff;color:var(--navy);border:1px solid #cbd5e1;border-radius:8px;padding:9px 15px;font-weight:600;font-size:14px;cursor:pointer;display:inline-block}.btn2:hover{background:#f1f5f9}
.btn-sm{padding:6px 12px;font-size:13px}.danger{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;border-radius:8px;padding:9px 15px;font-weight:600;font-size:14px;cursor:pointer}.danger:hover{background:#fee2e2}
label{display:block;font-weight:600;font-size:13px;color:#334155;margin:16px 0 6px}input,select,textarea{width:100%;padding:10px 14px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;font-size:14px;color:#0f172a}
input:focus,select:focus,textarea:focus{outline:none;border-color:var(--blue);box-shadow:0 0 0 3px rgba(0,74,153,.18)}
table{width:100%;border-collapse:collapse;background:#fff;font-size:14px}th{text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#f8fafc;padding:12px 16px;border-bottom:1px solid #e2e8f0}
td{padding:13px 16px;border-bottom:1px solid #eef2f7;vertical-align:top}tr:hover td{background:#fbfdff}.tw{overflow:auto;border:1px solid #e2e8f0;border-radius:12px;background:#fff}
.notice{background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a5f;padding:14px 16px;border-radius:10px;margin:16px 0;font-size:14px}
.notice.err{background:#fef2f2;border-color:#fecaca;color:#7f1d1d}.notice.ok{background:#ecfdf5;border-color:#a7f3d0;color:#064e3b}.notice.warn{background:#fffbeb;border-color:#fde68a;color:#78350f}
.filters{display:grid;grid-template-columns:2fr 1fr 1fr 1fr 1fr 1fr auto;gap:10px;margin:18px 0;align-items:end}.filters label{margin:0 0 5px}
.roomimgwrap{position:relative;overflow:hidden;background:#e2e8f0;border-radius:10px;height:176px}.roomimgwrap img{width:100%;height:100%;object-fit:cover;display:block}
.roomimg-grad{position:absolute;inset:0;background:linear-gradient(to top,rgba(2,6,23,.65),rgba(2,6,23,.15),transparent)}
.roomimg-meta{position:absolute;bottom:10px;left:12px;right:12px;display:flex;justify-content:space-between;align-items:center;color:#fff;font-size:12px;font-weight:500}
.code-chip{background:rgba(0,51,102,.92);padding:2px 8px;border-radius:5px;font-size:12px;font-weight:600}
.steps{display:flex;gap:8px;margin:20px 0}.step{flex:1;padding:12px;background:#e2e8f0;border-radius:9px;text-align:center;font-size:13.5px;color:#475569}.step.on{background:var(--navy);color:#fff;font-weight:700}.step.done{background:#dbeafe;color:var(--navy);font-weight:600}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin:16px 0}.tab{padding:8px 16px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;font-size:13.5px;font-weight:600;color:#334155}.tab.on{background:var(--navy);color:#fff;border-color:var(--navy)}
.kv{display:grid;grid-template-columns:190px 1fr;gap:9px 18px;font-size:14px}.kv dt{color:#64748b;font-weight:600}.kv dd{margin:0}
.cal{display:grid;gap:6px;overflow-x:auto}.cell{background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:8px;font-size:12px;min-height:52px}.cell.head{background:var(--navy);color:#fff;font-weight:700;text-align:center;min-height:0}
.cell.busy{background:#dbeafe;border-color:#93c5fd}.cell.approved{background:#d1fae5;border-color:#6ee7b7}.cell.pending{background:#fef3c7;border-color:#fcd34d}.cell.free{background:#f0fdf4}.cell.free a{color:#166534;font-weight:600}
.login-wrap{min-height:100vh;display:flex;background:#f1f5f9}.login-left{width:46%;background:var(--navy);color:#fff;position:relative;overflow:hidden;display:flex;flex-direction:column;justify-content:space-between;padding:48px}
.login-left img.bg{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.35}.login-left .shade{position:absolute;inset:0;background:linear-gradient(135deg,rgba(0,34,68,.95),rgba(0,51,102,.9),rgba(0,74,153,.8))}
.login-left>*{position:relative;z-index:1}.login-left h1{color:#fff;font-size:36px;line-height:1.2;max-width:460px}.login-left p{color:#dbeafe;line-height:1.65}
.login-right{flex:1;display:flex;align-items:center;justify-content:center;padding:40px;background:#f8fafc}.login-card{width:100%;max-width:448px;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:36px}
.role-tabs{display:grid;grid-template-columns:1fr 1fr;gap:6px;padding:4px;background:#f1f5f9;border:1px solid #e2e8f0;border-radius:9px;margin-bottom:8px}
.role-tabs label{margin:0}.role-tabs input{display:none}.role-tabs span{display:block;text-align:center;padding:10px;border-radius:7px;font-size:13px;font-weight:600;color:#475569;cursor:pointer}
.role-tabs input:checked+span{background:var(--navy);color:#fff}
@media(max-width:1000px){.side{display:none}.login-left{display:none}.filters{grid-template-columns:1fr 1fr}main{padding:20px}header.top,.banner{padding-left:20px;padding-right:20px}}
</style></head><body>
<?php if($page==='login'||!$user): ?>
<div class="login-wrap">
 <aside class="login-left">
  <img class="bg" src="assets/udinus_campus_login_1797269052307.jpg" alt="Kampus UDINUS"><div class="shade"></div>
  <div>
   <div style="display:flex;gap:12px;align-items:center;border-bottom:1px solid rgba(147,197,253,.3);padding-bottom:16px;margin-bottom:32px">
    <div class="logo" style="width:40px;height:40px">UDN</div>
    <div><div style="font-weight:700;color:#dbeafe">UNIVERSITAS DIAN NUSWANTORO</div><div style="font-size:12px;color:#bfdbfe">Semarang - Tahun Akademik <?=e($settings['tahunAkademikAktif'])?></div></div>
   </div>
   <h1>SIPERU - Sistem Informasi Peminjaman Ruangan</h1>
   <p>Portal terpadu peminjaman ruang kelas, studio, seminar, dan auditorium Universitas Dian Nuswantoro Semarang. Ajukan, pantau status, dan terima keputusan BAUSP dalam satu portal.</p>
  </div>
  <div>
   <div style="background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);border-radius:10px;padding:16px">
    <div style="font-size:12px;font-weight:700;color:#dbeafe">Ketentuan Status &amp; Antrean</div>
    <p style="font-size:12px;margin:6px 0 0">Status MENUNGGU berarti permohonan diterima sistem dan belum mengunci slot. Hak pakai ruangan baru berlaku setelah status DISETUJUI oleh Admin BAUSP.</p>
   </div>
   <p style="font-size:12px;color:#bfdbfe">Lingkungan Prototipe - Data Uji - <?=count($rooms)?> ruangan terdaftar*</p>
  </div>
 </aside>
 <main class="login-right" style="max-width:none;margin:0">
  <div class="login-card">
   <div style="font-size:12px;font-weight:700;color:var(--blue)">Portal Autentikasi SIPERU</div>
   <h2 style="font-size:24px;margin:6px 0 4px">Selamat Datang</h2>
   <p class="muted" style="margin-top:0">Silakan masuk menggunakan kredensial akun akademik terdaftar Anda.</p>
   <?php if($flash):?><div class="notice err"><?=e($flash)?></div><?php endif;?>
   <form method="post"><input type="hidden" name="action" value="login">
    <label>Pilih Peran Pengguna</label>
    <div class="role-tabs">
     <label><input type="radio" name="peran" value="peminjam" checked><span>Peminjam (Mahasiswa)</span></label>
     <label><input type="radio" name="peran" value="admin"><span>Admin Ruangan BAUSP</span></label>
    </div>
    <label>NIM / NIDN *</label><input class="mono" name="nim" required placeholder="A12.2023.07105">
    <label>Kata Sandi *</label><input type="password" name="password" required placeholder="Masukkan kata sandi">
    <br><button class="btn" style="width:100%;padding:12px">Masuk ke SIPERU</button>
   </form>
   <p class="muted small" style="text-align:center">atau masuk dengan SSO UDINUS (@dinus.ac.id) - rancangan bersyarat</p>
   <div class="notice small"><b>Akun Data Uji Prototipe.</b> Peminjam A12.2023.07105 / udinus2026. Admin Ruangan 0612048901 / bausp2026. Data contoh adalah data uji.</div>
   <p class="muted small"><?=e($settings['catatanSsoSiakad'])?></p>
  </div>
 </main>
</div>
<?php else:
$isAdmin=$user['peran']==='admin';
$unread=$isAdmin?0:$app->unreadCount($user);
$nav=$isAdmin
 ?[['admin-dasbor','Dasbor'],['admin-persetujuan','Persetujuan'],['admin-ruangan','Kelola Ruangan'],['admin-jadwal','Jadwal Kuliah'],['admin-laporan','Laporan & Rekap'],['admin-helpdesk','Tiket Helpdesk Masuk'],['admin-pengaturan','Pengaturan Sistem']]
 :[['indeks','Beranda / Indeks Ruangan'],['kalender','Kalender Ketersediaan'],['ajukan','Ajukan Peminjaman'],['pengajuan-saya','Pengajuan Saya'],['helpdesk','Helpdesk BAUSP']];
$activeMap=['detail-ruangan'=>'indeks','draf'=>'ajukan','berhasil'=>'ajukan','detail-pengajuan'=>'pengajuan-saya','admin-detail-verifikasi'=>'admin-persetujuan'];
$active=$activeMap[$page]??$page;
?>
<div class="layout">
<aside class="side">
 <div class="brand"><div class="logo">UDN</div><div><b>SIPERU</b><div class="sub"><?=e($isAdmin?'Admin Ruangan BAUSP':'Portal Peminjam UDINUS')?></div></div></div>
 <nav class="main" aria-label="Navigasi Utama">
 <?php foreach($nav as $n):?><a class="nav <?=$active===$n[0]?'active':''?>" href="?page=<?=$n[0]?>"><span><?=e($n[1])?></span><?php if($n[0]==='pengajuan-saya'&&$unread):?><span class="count"><?=$unread?></span><?php endif;?></a><?php endforeach;?>
 <form method="post" style="margin:0"><input type="hidden" name="action" value="logout"><button class="nav logout">Keluar Portal</button></form>
 <?php if($isAdmin):?><a class="nav <?=$page==='admin-sop'?'active':''?>" href="?page=admin-sop"><span>Pusat Bantuan &amp; SOP BAUSP</span></a><?php endif;?>
 </nav>
 <div class="account"><b><?=e($user['nama'])?></b><div class="dim mono"><?=e($user['nim_nidn'])?></div><div class="dim"><?=e($user['unit'])?></div><div class="proto">Prototipe Aktif - Data Uji Lokal</div></div>
</aside>
<div class="content">
<header class="top">
 <div class="crumb"><b>SIPERU UDINUS</b><span>/</span><i><?=e($titles[$page]??'SIPERU')?></i></div>
 <div style="display:flex;gap:10px;align-items:center">
  <?php if(!$isAdmin&&$unread):?><a class="btn2 btn-sm" href="?page=pengajuan-saya" style="background:#fffbeb;border-color:#fde68a;color:#92400e"><?=$unread?> Notifikasi</a><?php endif;?>
  <?php if($isAdmin):?><a class="btn btn-sm" href="?page=admin-persetujuan">Antrean Persetujuan</a><?php else:?><a class="btn btn-sm" href="?page=ajukan">Ajukan Peminjaman</a><?php endif;?>
 </div>
</header>
<div class="banner"><span><b>Penanda Data Uji:</b> Data ruangan, jadwal kuliah, dan akun contoh pada halaman ini berstatus data uji lokal prototipe SIPERU.</span><span class="mono">Hak Akses: <?=e($isAdmin?'Admin Ruangan BAUSP':'Peminjam')?></span></div>
<main>
<?php if($flash):?><div class="notice"><?=e($flash)?></div><?php endif;?>
<?php
// ================= PEMINJAM =================
if($page==='indeks'){
 $f=['q'=>$_GET['q']??'','gedung'=>$_GET['gedung']??'','lantai'=>$_GET['lantai']??'','jenis'=>$_GET['jenis']??'','kapasitasMin'=>$_GET['kap']??'','fasilitas'=>$_GET['fasilitas']??'','aktifOnly'=>!empty($_GET['aktif'])];
 $list=$app->searchRooms($f);
 echo '<h1>Indeks Ruangan</h1><p class="muted">Cari dan saring ruang kelas, studio, seminar, dan auditorium. Data uji prototipe.</p>';
 echo '<form class="filters"><input type="hidden" name="page" value="indeks">';
 echo '<div><label>Cari</label><input name="q" placeholder="Cari kode (H-5-1), nama, proyektor..." value="'.e($f['q']).'"></div>';
 echo '<div><label>Gedung</label><select name="gedung"><option value="">Semua Gedung</option>';foreach(array_unique(array_column($rooms,'gedung')) as $x)echo '<option '.($f['gedung']===$x?'selected':'').'>'.e($x).'</option>';echo '</select></div>';
 echo '<div><label>Lantai</label><select name="lantai"><option value="">Semua Lantai</option>';foreach(array_unique(array_column($rooms,'lantai')) as $x)echo '<option '.((string)$f['lantai']===(string)$x?'selected':'').'>'.e($x).'</option>';echo '</select></div>';
 echo '<div><label>Jenis</label><select name="jenis"><option value="">Semua Jenis</option>';foreach(['Kelas','Studio','Seminar','Auditorium'] as $x)echo '<option '.($f['jenis']===$x?'selected':'').'>'.$x.'</option>';echo '</select></div>';
 echo '<div><label>Kapasitas minimum</label><input name="kap" type="number" min="1" placeholder="Mis. 40" value="'.e($f['kapasitasMin']).'"></div>';
 echo '<div><label>Fasilitas</label><input name="fasilitas" placeholder="Mis. Proyektor" value="'.e($f['fasilitas']).'"></div>';
 echo '<button class="btn">Saring</button></form>';
 echo '<form style="margin:-6px 0 16px"><input type="hidden" name="page" value="indeks"><label style="display:inline;font-weight:500"><input type="checkbox" name="aktif" value="1" style="width:auto" '.($f['aktifOnly']?'checked':'').' onchange="this.form.submit()"> Hanya tampilkan ruangan berstatus Aktif</label> &nbsp; <a href="?page=indeks">Atur Ulang Filter</a> <span class="muted">- '.count($list).' ruangan cocok</span></form>';
 if(!$list) echo '<div class="card">Tidak ada ruangan yang cocok dengan filter Anda. <a href="?page=indeks">Atur Ulang Filter</a></div>';
 echo '<div class="grid">';
 foreach($list as $r){
  echo '<article class="card" style="padding:16px">'.roomImg($r).'<h3 style="margin-top:14px">'.e($r['nama']).'</h3>';
  echo '<p class="muted" style="margin:4px 0">Gedung '.e($r['gedung']).' Lantai '.$r['lantai'].' Nomor '.e($r['nomor']).' - '.e($r['jenis']).'</p>';
  echo '<p style="margin:6px 0">Kapasitas <b>'.$r['kapasitas'].' kursi</b><br><span class="muted small">Fasilitas: '.e(implode(', ',json_decode($r['fasilitas'],true))).'</span></p>';
  echo '<p>'.($r['aktif']?'<span class="badge" style="background:#ecfdf5;border-color:#6ee7b7;color:#065f46">Aktif</span>':'<span class="badge" style="background:#fef2f2;border-color:#fca5a5;color:#991b1b">Nonaktif</span>').'</p>';
  echo '<a class="btn2 btn-sm" href="?page=detail-ruangan&id='.$r['id'].'">Detail Ruangan</a> <a class="btn2 btn-sm" href="?page=kalender&ruangan='.$r['id'].'">Kalender</a> '.($r['aktif']?'<a class="btn btn-sm" href="?page=ajukan&ruangan='.$r['id'].'">Ajukan</a>':'').'</article>';
 }
 echo '</div>';
}
elseif($page==='detail-ruangan'){
 try{$d=$app->roomDetail($_GET['id']??'');}catch(Throwable $ex){echo '<div class="notice err">'.e($ex->getMessage()).'</div>';$d=null;}
 if($d){$r=$d['ruangan'];
  echo '<h1>Detail Ruangan <span class="mono">'.e($r['kode']).'</span></h1><p class="muted">'.e($r['nama']).'</p><div class="card">'.roomImg($r);
  echo '<dl class="kv" style="margin-top:18px"><dt>Gedung</dt><dd>'.e($r['gedung']).'</dd><dt>Lantai &amp; Nomor</dt><dd>Lantai '.$r['lantai'].' Nomor '.e($r['nomor']).'</dd><dt>Jenis Ruangan</dt><dd>'.e($r['jenis']).'</dd><dt>Kapasitas Maksimal</dt><dd>'.$r['kapasitas'].' kursi</dd><dt>Status</dt><dd>'.($r['aktif']?'Aktif (dapat dipinjam)':'Nonaktif').'</dd><dt>Fasilitas Tersedia</dt><dd>'.e(implode(', ',json_decode($r['fasilitas'],true))).'</dd><dt>Deskripsi</dt><dd>'.e($r['deskripsi']).'</dd></dl>';
  echo '<p style="margin-top:18px"><a class="btn2" href="?page=indeks">Kembali ke Indeks Ruangan</a> <a class="btn2" href="?page=kalender&ruangan='.$r['id'].'">Lihat Kalender Ketersediaan</a> '.($r['aktif']?'<a class="btn" href="?page=ajukan&ruangan='.$r['id'].'">Ajukan Peminjaman Ruangan Ini</a>':'').'</p></div>';
  echo '<h2>Jadwal Akademik Aktif (Memblokir Slot)</h2>';
  if(!$d['jadwalAkademik'])echo '<div class="card muted">Tidak ada jadwal kuliah tercatat pada data uji ruangan ini.</div>';
  else{echo '<div class="tw"><table><tr><th>Kegiatan</th><th>Dosen</th><th>Waktu</th><th>Sumber</th></tr>';foreach($d['jadwalAkademik'] as $j)echo '<tr><td>'.e($j['kegiatan']).'<br><span class="muted mono small">'.e($j['kode_matkul']).'</span></td><td>'.e($j['dosen']).'</td><td>'.fmtRange($j['mulai'],$j['selesai']).'</td><td>'.e($j['sumber']).'</td></tr>';echo '</table></div>';}
  echo '<h2>Peminjaman DISETUJUI (Memblokir Slot)</h2>';
  if(!$d['peminjamanDisetujui'])echo '<div class="card muted">Belum ada peminjaman berstatus DISETUJUI untuk ruangan ini.</div>';
  else{echo '<div class="tw"><table><tr><th>Tiket</th><th>Kegiatan</th><th>Unit</th><th>Waktu</th></tr>';foreach($d['peminjamanDisetujui'] as $p)echo '<tr><td class="mono">'.e($p['kode_tiket']).'</td><td>'.e($p['nama_kegiatan']).'</td><td>'.e($p['peminjam_unit']).'</td><td>'.fmtRange($p['mulai'],$p['selesai']).'</td></tr>';echo '</table></div>';}
 }
}
elseif($page==='kalender'){
 $rid=$_GET['ruangan']??$rooms[0]['id'];$r=$roomBy[$rid]??$rooms[0];$rid=$r['id'];
 $mulai=$_GET['tanggalMulai']??date('Y-m-d');$selesai=$_GET['tanggalSelesai']??date('Y-m-d',strtotime($mulai.' +4 days'));
 if($selesai<$mulai)$selesai=$mulai;
 $cal=$app->calendar($rid,$mulai,$selesai);
 echo '<h1>Kalender Ketersediaan Ruangan</h1><p class="muted">Slot ruangan <b class="mono">'.e($r['kode']).'</b>. Jadwal kuliah aktif dan peminjaman DISETUJUI memblokir slot. Antrean MENUNGGU belum mengunci slot secara eksklusif.</p>';
 echo '<form class="filters" style="grid-template-columns:2fr 1fr 1fr auto"><input type="hidden" name="page" value="kalender"><div><label>Pilih Ruangan</label><select name="ruangan">';foreach($rooms as $x)echo '<option value="'.$x['id'].'" '.($x['id']===$rid?'selected':'').'>'.e($x['kode'].' - '.$x['nama']).'</option>';echo '</select></div>';
 echo '<div><label>Rentang Tampilan Mulai</label><input type="date" name="tanggalMulai" value="'.e($mulai).'"></div><div><label>Sampai</label><input type="date" name="tanggalSelesai" value="'.e($selesai).'"></div><button class="btn">Tampilkan</button></form>';
 $days=[];for($t=strtotime($mulai);$t<=strtotime($selesai)&&count($days)<7;$t+=86400)$days[]=date('Y-m-d',$t);
 $slotAt=function($day,$hour)use($cal){
   $s=strtotime($day.'T'.sprintf('%02d:00:00+07:00',$hour));$e=$s+3600;
   foreach($cal['jadwalAkademik'] as $j)if($s<strtotime($j['selesai'])&&$e>strtotime($j['mulai']))return['busy','Terpakai - Jadwal Akademik Aktif<br>'.e($j['kegiatan'])];
   foreach($cal['peminjamanDisetujui'] as $p)if($s<strtotime($p['selesai'])&&$e>strtotime($p['mulai']))return['approved','Terpakai - Peminjaman DISETUJUI<br>'.e($p['kode_tiket'])];
   foreach($cal['antreanMenunggu'] as $p)if($s<strtotime($p['selesai'])&&$e>strtotime($p['mulai']))return['pending','MENUNGGU - Belum mengunci slot<br>'.e($p['kode_tiket'])];
   return['free','Tersedia - Kosong'];
 };
 echo '<div class="cal" style="grid-template-columns:90px repeat('.count($days).',minmax(150px,1fr))">';
 echo '<div class="cell head">Jam (WIB)</div>';foreach($days as $day)echo '<div class="cell head">'.date('D, d M',strtotime($day)).'</div>';
 for($h=7;$h<=17;$h++){echo '<div class="cell head" style="background:#334155">'.sprintf('%02d.00',$h).'</div>';
  foreach($days as $day){[$cls,$label]=$slotAt($day,$h);
   echo '<div class="cell '.$cls.'">'.$label.($cls==='free'?'<br><a href="?page=ajukan&ruangan='.$rid.'&tanggal='.$day.'&jam_mulai='.sprintf('%02d:00',$h).'&jam_selesai='.sprintf('%02d:00',$h+2).'">Pilih slot</a>':'').'</div>';}}
 echo '</div>';
 echo '<div class="notice small">Aturan bentrok: <span class="mono">mulai_baru &lt; selesai_tercatat DAN selesai_baru &gt; mulai_tercatat</span>'.($cal['jedaWajibMenit']?' dengan jeda wajib '.$cal['jedaWajibMenit'].' menit':'').'. Slot kosong dapat diajukan.</div>';
 echo '<a class="btn" href="?page=ajukan&ruangan='.$rid.'">Ajukan Peminjaman</a>';
}

elseif($page==='ajukan'){
 $step=max(1,min(3,(int)($_GET['step']??1)));
 $edit=null;
 if(!empty($_GET['edit'])){try{$edit=$app->applicationFor($user,$_GET['edit']);if($edit['status']!=='DRAF')$edit=null;}catch(Throwable $ex){$edit=null;}}
 $val=function($k,$def='')use($edit){return $_GET[$k]??($edit[$k]??$def);};
 $rid=$_GET['ruangan']??$_GET['ruangan_id']??($edit['ruangan_id']??$rooms[0]['id']);
 $tanggal=$_GET['tanggal']??($edit?date('Y-m-d',strtotime($edit['mulai'])):date('Y-m-d',strtotime('+2 days')));
 $jamMulai=$_GET['jam_mulai']??($edit?date('H:i',strtotime($edit['mulai'])):'09:00');
 $jamSelesai=$_GET['jam_selesai']??($edit?date('H:i',strtotime($edit['selesai'])):'11:00');
 echo '<h1>Formulir Pengajuan Peminjaman Ruangan</h1><p class="muted">Isi bertahap, simpan draf, lalu tinjau sebelum mengirim. <a href="?page=draf">Lihat Draf Pengajuan</a></p><div class="steps">';
 foreach(['1. Tahap 1 - Data Peminjam','2. Ruangan & Jadwal','3. Keperluan & Lampiran'] as $i=>$s)echo '<div class="step '.($step===$i+1?'on':($step>$i+1?'done':'')).'">'.$s.'</div>';
 echo '</div>';
 $carry=['edit'=>$edit['id']??'','peminjam_nama'=>$val('peminjam_nama',$user['nama']),'peminjam_email'=>$val('peminjam_email',$user['email']),'peminjam_unit'=>$val('peminjam_unit',$user['unit']),'ruangan_id'=>$rid,'tanggal'=>$tanggal,'jam_mulai'=>$jamMulai,'jam_selesai'=>$jamSelesai,'nama_kegiatan'=>$val('nama_kegiatan'),'keperluan'=>$val('keperluan'),'jumlah_peserta'=>$val('jumlah_peserta',30)];
 $hidden=function($except=[])use($carry){foreach($carry as $k=>$v)if($v!==''&&!in_array($k,$except,true))echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';};
 if($step===1){
  echo '<form method="get" class="card"><input type="hidden" name="page" value="ajukan"><input type="hidden" name="step" value="2">';$hidden(['peminjam_nama','peminjam_email','peminjam_unit']);
  echo '<h3>Data Identitas Pemohon</h3><label>Nama Lengkap *</label><input name="peminjam_nama" value="'.e($carry['peminjam_nama']).'" required>';
  echo '<label>NIM / NIDN</label><input class="mono" value="'.e($user['nim_nidn']).'" disabled>';
  echo '<label>Email</label><input type="email" name="peminjam_email" value="'.e($carry['peminjam_email']).'">';
  echo '<label>Organisasi / Unit *</label><input name="peminjam_unit" placeholder="Mis. HMPS Sistem Informasi - FIK" value="'.e($carry['peminjam_unit']).'" required>';
  echo '<br><button class="btn">Lanjut Tahap 2</button></form>';
 } elseif($step===2){
  echo '<form method="get" class="card"><input type="hidden" name="page" value="ajukan"><input type="hidden" name="step" value="2"><input type="hidden" name="cek" value="1">';$hidden(['ruangan_id','tanggal','jam_mulai','jam_selesai']);
  echo '<h3>Pemilihan Ruangan dan Waktu Penggunaan</h3><label>Ruangan *</label><select name="ruangan_id">';
  foreach($rooms as $r)echo '<option value="'.$r['id'].'" '.($r['id']===$rid?'selected':'').' '.($r['aktif']?'':'disabled').'>'.e($r['kode'].' - '.$r['nama'].' ('.$r['kapasitas'].' kursi)'.($r['aktif']?'':' - Nonaktif')).'</option>';
  echo '</select><label>Tanggal *</label><input type="date" name="tanggal" value="'.e($tanggal).'" required>';
  echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px"><div><label>Jam Mulai *</label><input type="time" name="jam_mulai" value="'.e($jamMulai).'" required></div><div><label>Jam Selesai *</label><input type="time" name="jam_selesai" value="'.e($jamSelesai).'" required></div></div>';
  echo '<label>Jumlah Peserta (untuk cek kapasitas)</label><input type="number" name="jumlah_peserta" min="1" value="'.e($carry['jumlah_peserta']).'">';
  echo '<br><button class="btn2">Periksa Kapasitas dan Bentrok Jadwal</button></form>';
  if(!empty($_GET['cek'])){
    $cek=$app->checkConflict($rid,$tanggal.'T'.$jamMulai.':00+07:00',$tanggal.'T'.$jamSelesai.':00+07:00',(int)$carry['jumlah_peserta'],$edit['id']??null);
    if($cek['tersedia'])echo '<div class="notice ok"><b>Tersedia.</b> Kapasitas cukup dan tidak ada bentrok jadwal akademik aktif maupun peminjaman DISETUJUI.'.($cek['antreanMenungguJumlah']?' Ada '.$cek['antreanMenungguJumlah'].' antrean MENUNGGU bersamaan, tetapi belum mengunci slot.':'').'</div>';
    else{echo '<div class="notice err"><b>Belum tersedia.</b> '.e($cek['pesan']??$cek['pesanKapasitas']??'Slot bentrok.');
      foreach($cek['konflik'] as $k)echo '<br>'.e($k['tipe']==='JADWAL_AKADEMIK'?'Jadwal Akademik':'Peminjaman DISETUJUI').': '.e($k['label']).' ('.fmtRange($k['mulai'],$k['selesai']).')';
      echo '</div>';}
  }
  echo '<form method="get" style="margin-top:16px"><input type="hidden" name="page" value="ajukan"><input type="hidden" name="step" value="3">';$hidden();
  echo '<a class="btn2" href="?page=ajukan&step=1&'.http_build_query(array_filter($carry)).'">Tahap Sebelumnya</a> <button class="btn">Lanjut Tahap 3</button></form>';
 } else {
  $room=$roomBy[$rid]??$rooms[0];
  echo '<form method="post" enctype="multipart/form-data" class="card"><input type="hidden" name="action" value="ajukan"><input type="hidden" name="id" value="'.e($edit['id']??'').'">';
  foreach(['peminjam_nama','peminjam_email','peminjam_unit','ruangan_id','tanggal','jam_mulai','jam_selesai'] as $k)echo '<input type="hidden" name="'.$k.'" value="'.e($carry[$k]).'">';
  echo '<h3>Detail Keperluan dan Lampiran Surat</h3>';
  echo '<label>Nama Kegiatan *</label><input name="nama_kegiatan" placeholder="Mis. Seminar Nasional Sistem Informasi 2026" value="'.e($carry['nama_kegiatan']).'" required>';
  echo '<label>Keperluan *</label><textarea name="keperluan" rows="4" placeholder="Jelaskan tujuan pemakaian ruangan, kebutuhan perangkat, dan penanggung jawab lapangan..." required>'.e($carry['keperluan']).'</textarea>';
  echo '<label>Jumlah Peserta *</label><input type="number" name="jumlah_peserta" min="1" value="'.e($carry['jumlah_peserta']).'" required>';
  echo '<label>Dokumen Pendukung (PDF/JPG/PNG/DOCX, maks '.$settings['maksLampiranMb'].' MB) *</label><input type="file" name="lampiran" accept=".pdf,.jpg,.jpeg,.png,.docx">';
  if($edit&&$edit['dokumen']){
    echo '<div class="notice small"><b>Pratinjau Metadata Lampiran</b><br>Nama Berkas: '.e($edit['dokumen']).'<br>Tipe MIME: '.e($edit['dokumen_mime']?:'-').'<br>Ukuran: '.kb($edit['dokumen_ukuran']).($edit['dokumen_ringkasan']?'<br>'.e($edit['dokumen_ringkasan']):'').'<br><label style="display:inline;font-weight:500"><input type="checkbox" name="hapus_lampiran" value="1" style="width:auto"> Hapus Lampiran</label></div>';
  }
  echo '<label style="font-weight:500"><input type="checkbox" name="contoh_surat" value="1" style="width:auto"> Gunakan Contoh Surat Data Uji</label>';
  echo '<div class="notice"><b>Tinjauan Ringkas Sebelum Dikirim</b><dl class="kv" style="margin-top:10px"><dt>Pemohon</dt><dd>'.e($carry['peminjam_nama']).'</dd><dt>Unit</dt><dd>'.e($carry['peminjam_unit']).'</dd><dt>Ruangan</dt><dd><span class="mono">'.e($room['kode']).'</span> - '.e($room['nama']).'</dd><dt>Jadwal Penggunaan</dt><dd>'.fmtRange($tanggal.'T'.$jamMulai.':00+07:00',$tanggal.'T'.$jamSelesai.':00+07:00').'</dd><dt>Status Awal Setelah Kirim</dt><dd>'.badge('MENUNGGU').'</dd></dl></div>';
  echo '<a class="btn2" href="?page=ajukan&step=2&'.http_build_query(array_filter($carry)).'">Tahap Sebelumnya</a> <button class="btn2" name="mode" value="draf">Simpan Draf</button> <button class="btn" name="mode" value="kirim">Kirim Pengajuan</button></form>';
 }
}
elseif($page==='draf'){
 $list=$app->listApplications($user,'DRAF');
 echo '<h1>Draf Pengajuan</h1><p class="muted">Draf yang siap dilanjutkan. Draf belum dikirim ke antrean BAUSP.</p>';
 if(!$list)echo '<div class="card">Belum ada draf pengajuan tersimpan.<br><br><a class="btn" href="?page=ajukan">Buat Pengajuan Baru</a></div>';
 else{echo '<div class="tw"><table><tr><th>No. Tiket</th><th>Ruangan</th><th>Jadwal</th><th>Agenda</th><th>Status</th><th>Aksi</th></tr>';
  foreach($list as $p)echo '<tr><td class="mono"><b>'.e($p['kode_tiket']).'</b></td><td>'.e($roomBy[$p['ruangan_id']]['kode']??'-').'</td><td>'.fmtRange($p['mulai'],$p['selesai']).'</td><td>'.e($p['nama_kegiatan']?:'(belum diisi)').'</td><td>'.badge($p['status']).'</td><td><a class="btn2 btn-sm" href="?page=ajukan&edit='.$p['id'].'">Lanjutkan Edit</a> <a class="btn2 btn-sm" href="?page=detail-pengajuan&id='.$p['id'].'">Detail</a> <form method="post" style="display:inline"><input type="hidden" name="action" value="hapus-draf"><input type="hidden" name="id" value="'.$p['id'].'"><button class="danger btn-sm">Hapus Draf</button></form></td></tr>';
  echo '</table></div><br><a class="btn2" href="?page=ajukan">Kembali ke Formulir Ajukan Peminjaman</a>';}
}
elseif($page==='pengajuan-saya'){
 $status=$_GET['status']??'SEMUA';
 $list=$app->listApplications($user,$status);
 echo '<h1>Pengajuan Saya</h1><p class="muted">Pantau status verifikasi dan persetujuan BAUSP. Hak pakai baru ada setelah DISETUJUI.</p>';
 $notifs=$app->notifications($user);
 echo '<div class="card" style="margin-bottom:18px"><div style="display:flex;justify-content:space-between;align-items:center"><h3 style="margin:0">Notifikasi Keputusan</h3>';
 if($unread)echo '<form method="post"><input type="hidden" name="action" value="notif-baca-semua"><button class="btn2 btn-sm">Tandai semua dibaca</button></form>';
 echo '</div>';
 if(!$notifs)echo '<p class="muted">Belum ada notifikasi keputusan.</p>';
 foreach(array_slice($notifs,0,6) as $n){
   echo '<div class="notice '.($n['dibaca']?'':'warn').'" style="margin:10px 0"><b>'.e($n['judul']).'</b>'.($n['dibaca']?'':' <span class="badge" style="background:#fef3c7;border-color:#fcd34d;color:#92400e">[Baru]</span>').'<br>'.e($n['pesan']).'<br><span class="muted small">'.fmt($n['waktu']).'</span>';
   if(!$n['dibaca'])echo ' <form method="post" style="display:inline"><input type="hidden" name="action" value="notif-baca"><input type="hidden" name="id" value="'.$n['id'].'"><button class="btn2 btn-sm">Tandai dibaca</button></form>';
   echo '</div>';
 }
 echo '</div><div class="tabs">';
 foreach(['SEMUA','DRAF','MENUNGGU','DISETUJUI','DITOLAK','DIBATALKAN'] as $s)echo '<a class="tab '.($status===$s?'on':'').'" href="?page=pengajuan-saya&status='.$s.'">'.$s.'</a>';
 echo '</div>';
 if(!$list)echo '<div class="card muted">Tidak ada pengajuan berstatus '.e($status).'.</div>';
 else{echo '<div class="tw"><table><tr><th>Tiket &amp; Kegiatan</th><th>Ruangan</th><th>Jadwal Penggunaan</th><th>Peserta</th><th>Status</th><th>Aksi</th></tr>';
  foreach($list as $p){
   echo '<tr><td class="mono"><b>'.e($p['kode_tiket']).'</b><br><span style="font-family:inherit">'.e($p['nama_kegiatan']).'</span></td><td>'.e($roomBy[$p['ruangan_id']]['kode']??'-').'</td><td>'.fmtRange($p['mulai'],$p['selesai']).'</td><td>'.$p['jumlah_peserta'].'</td><td>'.badge($p['status']).'</td><td>';
   echo '<a class="btn2 btn-sm" href="?page=detail-pengajuan&id='.$p['id'].'">Detail</a> ';
   if($p['status']==='DRAF')echo '<a class="btn2 btn-sm" href="?page=ajukan&edit='.$p['id'].'">Edit Draf</a> ';
   if(in_array($p['status'],['DRAF','MENUNGGU','DISETUJUI'],true))
     echo '<details style="display:inline-block;vertical-align:top"><summary class="danger btn-sm" style="display:inline-block">Batalkan</summary><form method="post" style="margin-top:8px;min-width:260px"><input type="hidden" name="action" value="batal"><input type="hidden" name="id" value="'.$p['id'].'"><input name="alasan" placeholder="Mis. Jadwal kegiatan dipindahkan ke minggu depan..."><br><button class="danger btn-sm">Konfirmasi Batalkan</button></form></details>';
   echo '</td></tr>';
  }
  echo '</table></div>';}
 echo '<br><a class="btn" href="?page=ajukan">Ajukan Peminjaman Baru</a>';
}
elseif($page==='berhasil'){
 try{$p=$app->applicationFor($user,$_GET['id']??'');}catch(Throwable $ex){$p=null;echo '<div class="notice err">'.e($ex->getMessage()).'</div>';}
 if($p){$r=$roomBy[$p['ruangan_id']];
  echo '<h1>Pengajuan Berhasil Terkirim</h1><div class="card" style="text-align:center;padding:36px"><div style="font-size:46px;color:#059669">&#10003;</div><h2 class="mono">'.e($p['kode_tiket']).'</h2>';
  echo '<dl class="kv" style="text-align:left;max-width:560px;margin:18px auto"><dt>Nama Kegiatan</dt><dd>'.e($p['nama_kegiatan']).'</dd><dt>Ruangan</dt><dd><span class="mono">'.e($r['kode']).'</span> - '.e($r['nama']).'</dd><dt>Waktu Penggunaan</dt><dd>'.fmtRange($p['mulai'],$p['selesai']).'</dd><dt>Jumlah Peserta</dt><dd>'.$p['jumlah_peserta'].'</dd><dt>Lampiran Dokumen</dt><dd>'.e($p['dokumen']?:'-').'</dd><dt>Status Saat Ini</dt><dd>'.badge($p['status']).'</dd></dl>';
  echo '<div class="notice warn" style="text-align:left"><b>Ketentuan Status MENUNGGU:</b> permohonan diterima sistem dan belum mengunci slot secara eksklusif. Hak pakai ruangan baru berlaku setelah status berubah menjadi DISETUJUI oleh Admin BAUSP.</div>';
  echo '<a class="btn2" href="?page=indeks">Kembali ke Indeks Ruangan</a> <a class="btn2" href="?page=detail-pengajuan&id='.$p['id'].'">Buka Detail Pengajuan</a> <a class="btn" href="?page=pengajuan-saya">Lihat Pengajuan Saya</a></div>';
 }
}
elseif($page==='detail-pengajuan'||$page==='admin-detail-verifikasi'){
 try{$p=$app->applicationFor($user,$_GET['id']??'');}catch(Throwable $ex){$p=null;echo '<div class="notice err">'.e($ex->getMessage()).'</div>';}
 if($p){$r=$roomBy[$p['ruangan_id']];$isVerif=$page==='admin-detail-verifikasi';
  echo '<h1>'.($isVerif?'Detail Verifikasi ':'Detail Pengajuan ').'<span class="mono">'.e($p['kode_tiket']).'</span></h1><p>'.badge($p['status']).'</p>';
  echo '<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(330px,1fr))"><div class="card"><h3>Data Peminjam</h3><dl class="kv"><dt>Pemohon</dt><dd>'.e($p['peminjam_nama']).'</dd><dt>NIM / NIDN</dt><dd class="mono">'.e($p['peminjam_nim']).'</dd><dt>Email</dt><dd>'.e($p['peminjam_email']).'</dd><dt>Unit</dt><dd>'.e($p['peminjam_unit']).'</dd></dl>';
  echo '<h3 style="margin-top:20px">Ruangan Dipilih</h3><dl class="kv"><dt>Ruangan</dt><dd><span class="mono">'.e($r['kode']).'</span> - '.e($r['nama']).'</dd><dt>Kapasitas</dt><dd>'.$r['kapasitas'].' kursi</dd><dt>Waktu Penggunaan</dt><dd>'.fmtRange($p['mulai'],$p['selesai']).'</dd><dt>Jumlah Peserta</dt><dd>'.$p['jumlah_peserta'].'</dd><dt>Kegiatan</dt><dd>'.e($p['nama_kegiatan']).'</dd><dt>Deskripsi Keperluan</dt><dd>'.e($p['keperluan']).'</dd></dl></div>';
  echo '<div class="card"><h3>'.($isVerif?'Verifikasi Dokumen Lampiran':'Lampiran Surat Permohonan').'</h3>';
  if($p['dokumen'])echo '<p><b>'.e($p['dokumen']).'</b><br><span class="muted small">'.e($p['dokumen_mime']?:'application/pdf').' - '.kb($p['dokumen_ukuran']).($p['dokumen_diunggah']?' - diunggah '.fmt($p['dokumen_diunggah']):'').'</span></p>'.($p['dokumen_ringkasan']?'<p class="muted small">'.e($p['dokumen_ringkasan']).'</p>':'').'<a class="btn2 btn-sm" href="?page=unduh-lampiran&id='.$p['id'].'" target="_blank">'.($isVerif?'Unduh / Periksa':'Unduh Berkas').'</a>';
  else echo '<p class="muted">Belum ada lampiran diunggah.</p>';
  $cek=$app->checkConflict($p['ruangan_id'],$p['mulai'],$p['selesai'],(int)$p['jumlah_peserta'],$p['id']);
  echo '<h3 style="margin-top:22px">Hasil Cek Konflik &amp; Kelayakan</h3>';
  if($cek['tersedia'])echo '<div class="notice ok">Tidak ada bentrok jadwal akademik aktif maupun peminjaman DISETUJUI. Kapasitas ruangan mencukupi.</div>';
  else{echo '<div class="notice err">'.e($cek['pesan']??$cek['pesanKapasitas']??'Ditemukan bentrok jadwal.');
    foreach($cek['konflik'] as $k)echo '<br>'.e($k['label']).' ('.fmtRange($k['mulai'],$k['selesai']).')';
    echo '</div>';}
  if($cek['antreanMenungguJumlah'])echo '<p class="muted small">Ada '.$cek['antreanMenungguJumlah'].' antrean MENUNGGU bersamaan pada slot ini.</p>';
  $sameDay=$app->calendar($p['ruangan_id'],date('Y-m-d',strtotime($p['mulai'])),date('Y-m-d',strtotime($p['mulai'])));
  echo '<h3 style="margin-top:22px">Jadwal Pemblokir Hari yang Sama</h3>';
  if(!$sameDay['jadwalAkademik']&&!$sameDay['peminjamanDisetujui'])echo '<p class="muted">Tidak ada jadwal pemblokir lain pada tanggal ini.</p>';
  foreach($sameDay['jadwalAkademik'] as $j)echo '<p class="small">Akademik: '.e($j['kegiatan']).' - '.fmtRange($j['mulai'],$j['selesai']).'</p>';
  foreach($sameDay['peminjamanDisetujui'] as $o)if($o['id']!==$p['id'])echo '<p class="small">DISETUJUI: '.e($o['kode_tiket'].' '.$o['nama_kegiatan']).' - '.fmtRange($o['mulai'],$o['selesai']).'</p>';
  echo '</div></div>';
  echo '<div class="card" style="margin-top:18px"><h3>Riwayat Keputusan &amp; Catatan Audit</h3>';
  $ks=$app->all('SELECT * FROM keputusan WHERE pengajuan_id=? ORDER BY waktu',[$p['id']]);
  if(!$ks)echo '<p class="muted">Belum ada keputusan tercatat.</p>';
  foreach($ks as $k)echo '<p>'.badge($k['hasil']).' <b>'.e($k['admin_nama']).'</b> - '.fmt($k['waktu']).'<br>'.e($k['alasan']).'</p>';
  echo '</div>';
  if($isVerif){
    if($p['status']==='MENUNGGU')echo '<div class="card" style="margin-top:18px"><h3>Panel Keputusan Admin BAUSP</h3><form method="post"><input type="hidden" name="id" value="'.$p['id'].'"><input type="hidden" name="kembali" value="admin-persetujuan"><label>Catatan Audit Keputusan</label><textarea name="alasan" rows="3" placeholder="Wajib diisi saat menolak; opsional sebagai catatan persetujuan..."></textarea><br><button class="btn" name="action" value="setujui">Setujui</button> <button class="danger" name="action" value="tolak">Tolak</button></form></div>';
    echo '<br><a class="btn2" href="?page=admin-persetujuan">Kembali ke Antrean Persetujuan</a>';
  } else {
    echo '<br><a class="btn2" href="?page=pengajuan-saya">Kembali ke Pengajuan Saya</a> ';
    if($p['status']==='DRAF')echo '<a class="btn" href="?page=ajukan&edit='.$p['id'].'">Lanjutkan Edit Draf</a>';
  }
 }
}
elseif($page==='helpdesk'){
 echo '<h1>Helpdesk BAUSP UDINUS</h1><p class="muted">Bantuan teknis dan sarana prasarana.</p>';
 echo '<div class="grid"><div class="card"><h3>Kontak Layanan</h3><dl class="kv"><dt>Surel Layanan Sarana Prasarana</dt><dd>bausp.siperu@dinus.ac.id</dd><dt>Ekstensi Layanan Kampus</dt><dd>(024) 3517261 - Ext. 104</dd><dt>Jam Layanan Verifikasi BAUSP</dt><dd>Senin - Jumat, 08.00 - 16.00 WIB</dd><dt>Alamat</dt><dd>Kantor BAUSP Gedung A Lantai 1 UDINUS (Data Uji)</dd></dl>';
 echo '<h3 style="margin-top:20px">Panduan 5 Status Pengajuan SIPERU</h3><p class="small">1. DRAF - belum dikirim.<br>2. MENUNGGU - diterima sistem, belum mengunci slot.<br>3. DISETUJUI - hak pakai berlaku.<br>4. DITOLAK - pengajuan ditolak dengan alasan audit.<br>5. DIBATALKAN - dibatalkan peminjam.</p>';
 echo '<h3>Prosedur Peminjaman</h3><p class="small">Ajukan lewat formulir 3 tahap, unggah surat permohonan, tunggu verifikasi BAUSP, lalu ambil kunci dengan bukti DISETUJUI.</p><h3>Prosedur Lampiran Surat</h3><p class="small">Lampiran PDF/JPG/PNG/DOCX maks '.$settings['maksLampiranMb'].' MB, ditandatangani pembina atau pimpinan unit.</p><h3>Konflik Jadwal &amp; Pembatalan</h3><p class="small">Jadwal akademik aktif dan peminjaman DISETUJUI memblokir slot. Pembatalan DISETUJUI mengikuti kebijakan BAUSP.</p><h3>Fasilitas Ruangan</h3><p class="small">Kendala perangkat ruang dilaporkan lewat tiket kategori Fasilitas Ruangan.</p></div>';
 echo '<div class="card"><h3>Kirim Pertanyaan ke Helpdesk BAUSP</h3><form method="post"><input type="hidden" name="action" value="helpdesk"><label>Kategori</label><select name="kategori">';
 foreach(['Pertanyaan Umum','Prosedur Lampiran Surat','Konflik Jadwal & Pembatalan','Fasilitas Ruangan','Bantuan darurat teknis perangkat ruang'] as $k)echo '<option>'.e($k).'</option>';
 echo '</select><label>Subjek</label><input name="subjek" placeholder="Ringkasan kendala atau pertanyaan Anda" required><label>Pesan</label><textarea name="pesan" rows="5" placeholder="Tuliskan kode tiket atau kode ruangan jika terkait pengajuan tertentu..." required></textarea><br><button class="btn">Kirim ke Helpdesk BAUSP</button></form></div></div>';
 echo '<h2>Riwayat Tiket Bantuan Anda</h2>';
 $tickets=$app->all('SELECT * FROM tiket_helpdesk WHERE pengguna_id=? ORDER BY dibuat_pada DESC',[$user['id']]);
 if(!$tickets)echo '<div class="card muted">Belum ada pertanyaan yang dikirim ke Helpdesk BAUSP.</div>';
 foreach($tickets as $t){
   echo '<div class="card" style="margin-bottom:12px"><b>'.e($t['subjek']).'</b> '.badge($t['status']).'<p class="muted small">'.e($t['kategori']).' - '.fmt($t['dibuat_pada']).'</p><p>'.e($t['pesan']).'</p>';
   foreach($app->all('SELECT * FROM balasan_helpdesk WHERE tiket_id=? ORDER BY waktu',[$t['id']]) as $b)echo '<div class="notice ok"><b>Tanggapan BAUSP:</b> '.e($b['pesan']).'<br><span class="muted small">'.e($b['admin_nama']).' - '.fmt($b['waktu']).'</span></div>';
   echo '</div>';
 }
}

// ================= ADMIN =================
elseif($page==='admin-dasbor'){
 $d=$app->dashboard();
 echo '<h1>Dasbor Admin BAUSP</h1><p class="muted">Ringkasan manajemen sarana prasarana. Data uji prototipe.</p><div class="stats">';
 foreach([['Antrean MENUNGGU',$d['menunggu'],'Perlu verifikasi BAUSP'],['Peminjaman DISETUJUI',$d['disetujui'],'Slot terkunci aktif'],['DITOLAK',$d['ditolak'],''],['DIBATALKAN',$d['dibatalkan'],''],['DRAF',$d['draf'],''],['Ruangan Aktif / Total',$d['ruanganAktif'].' / '.$d['totalRuangan'],'Katalog ruangan terkelola'],['Jadwal Akademik Aktif',$d['jadwalAkademikAktif'],'Slot terkunci aktif'],['Tiket Helpdesk Baru',$d['tiketBaru'],'']] as $s)
   echo '<div class="card"><div class="muted small">'.e($s[0]).'</div><div class="stat-num">'.e($s[1]).'</div><div class="muted small">'.e($s[2]).'</div></div>';
 echo '</div><h2>Antrean Persetujuan MENUNGGU</h2>';
 if(!$d['antreanTerbaru'])echo '<div class="card muted">Tidak ada antrean MENUNGGU.</div>';
 else{echo '<div class="tw"><table><tr><th>Tiket &amp; Kegiatan</th><th>Pemohon</th><th>Ruangan &amp; Jadwal</th><th>Cek Konflik</th><th>Aksi</th></tr>';
  foreach($d['antreanTerbaru'] as $p){$conf=$app->conflicts($p['ruangan_id'],$p['mulai'],$p['selesai'],$p['id']);
   echo '<tr><td class="mono"><b>'.e($p['kode_tiket']).'</b><br>'.e($p['nama_kegiatan']).'</td><td>'.e($p['peminjam_nama']).'</td><td>'.e($roomBy[$p['ruangan_id']]['kode']).'<br>'.fmtRange($p['mulai'],$p['selesai']).'</td><td>'.($conf?'<span class="badge" style="background:#fef2f2;border-color:#fca5a5;color:#991b1b">Bentrok</span>':'<span class="badge" style="background:#ecfdf5;border-color:#6ee7b7;color:#065f46">Aman / Tidak Bentrok</span>').'</td><td><a class="btn2 btn-sm" href="?page=admin-detail-verifikasi&id='.$p['id'].'">Detail Verifikasi</a></td></tr>';}
  echo '</table></div>';}
 echo '<h2>Log Keputusan Tercatat</h2>';
 if(!$d['keputusanTerbaru'])echo '<div class="card muted">Belum ada riwayat keputusan.</div>';
 else{echo '<div class="tw"><table><tr><th>Tiket</th><th>Hasil</th><th>Admin</th><th>Alasan</th><th>Waktu</th></tr>';
  foreach($d['keputusanTerbaru'] as $k)echo '<tr><td class="mono">'.e($k['kode_tiket']).'<br><span class="muted small">'.e($k['ruangan_kode']).'</span></td><td>'.badge($k['hasil']).'</td><td>'.e($k['admin_nama']).'</td><td>'.e($k['alasan']).'</td><td>'.fmt($k['waktu']).'</td></tr>';
  echo '</table></div>';}
 echo '<br><a class="btn" href="?page=admin-laporan">Lihat Laporan &amp; Rekap Lengkap</a>';
}
elseif($page==='admin-persetujuan'){
 $status=$_GET['status']??'SEMUA';
 $list=$app->listApplications($user,$status);
 echo '<h1>Persetujuan Peminjaman Ruangan</h1><p class="muted">Verifikasi permohonan reservasi ruangan civitas akademika UDINUS. Persetujuan memeriksa ulang konflik secara atomik, bila bentrok status tetap MENUNGGU.</p><div class="tabs">';
 foreach(['SEMUA','MENUNGGU','DISETUJUI','DITOLAK','DIBATALKAN','DRAF'] as $s)echo '<a class="tab '.($status===$s?'on':'').'" href="?page=admin-persetujuan&status='.$s.'">'.$s.'</a>';
 echo '</div>';
 if(!$list)echo '<div class="card muted">Tidak ada pengajuan berstatus '.e($status).'.</div>';
 else{echo '<div class="tw"><table><tr><th>Tiket &amp; Kegiatan</th><th>Pemohon</th><th>Ruangan &amp; Waktu</th><th>Cek Konflik</th><th>Status</th><th>Keputusan</th></tr>';
  foreach($list as $p){$conf=$p['status']==='MENUNGGU'?$app->conflicts($p['ruangan_id'],$p['mulai'],$p['selesai'],$p['id']):[];
   echo '<tr><td class="mono"><b>'.e($p['kode_tiket']).'</b><br>'.e($p['nama_kegiatan']).'</td><td>'.e($p['peminjam_nama']).'<br><span class="muted small">'.e($p['peminjam_unit']).'</span></td><td>'.e($roomBy[$p['ruangan_id']]['kode']??'-').'<br>'.fmtRange($p['mulai'],$p['selesai']).'</td>';
   echo '<td>'.($p['status']!=='MENUNGGU'?'<span class="muted">-</span>':($conf?'<span class="badge" style="background:#fef2f2;border-color:#fca5a5;color:#991b1b">Bentrok</span>':'<span class="badge" style="background:#ecfdf5;border-color:#6ee7b7;color:#065f46">Aman / Tidak Bentrok</span>')).'</td><td>'.badge($p['status']).'</td><td>';
   echo '<a class="btn2 btn-sm" href="?page=admin-detail-verifikasi&id='.$p['id'].'">Detail Verifikasi</a>';
   if($p['status']==='MENUNGGU')echo '<form method="post" style="margin-top:8px;min-width:230px"><input type="hidden" name="id" value="'.$p['id'].'"><input name="alasan" placeholder="Catatan Audit Keputusan"><div style="margin-top:6px"><button class="btn btn-sm" name="action" value="setujui">Setujui</button> <button class="danger btn-sm" name="action" value="tolak">Tolak</button></div></form>';
   echo '</td></tr>';}
  echo '</table></div>';}
}
elseif($page==='admin-helpdesk'){
 echo '<h1>Tiket Helpdesk Masuk</h1><p class="muted">Pertanyaan peminjam dari Helpdesk BAUSP. Balasan admin tampil kembali ke peminjam.</p>';
 $tickets=$app->all('SELECT * FROM tiket_helpdesk ORDER BY dibuat_pada DESC');
 if(!$tickets)echo '<div class="card muted">Belum ada tiket helpdesk masuk.</div>';
 foreach($tickets as $t){
  echo '<div class="card" style="margin-bottom:14px"><b>'.e($t['subjek']).'</b> '.badge($t['status']).'<p class="muted small">'.e($t['pengguna_nama']).' - '.e($t['kategori']).' - '.fmt($t['dibuat_pada']).'</p><p>'.e($t['pesan']).'</p>';
  foreach($app->all('SELECT * FROM balasan_helpdesk WHERE tiket_id=? ORDER BY waktu',[$t['id']]) as $b)echo '<div class="notice ok"><b>Balasan '.e($b['admin_nama']).':</b> '.e($b['pesan']).'<br><span class="muted small">'.fmt($b['waktu']).'</span></div>';
  echo '<form method="post"><input type="hidden" name="action" value="balas-helpdesk"><input type="hidden" name="id" value="'.$t['id'].'"><label>Balas tiket</label><textarea name="pesan" rows="3" required></textarea><br><button class="btn">Kirim Balasan</button></form></div>';
 }
}
elseif($page==='admin-ruangan'){
 $edit=isset($_GET['edit'])?($roomBy[$_GET['edit']]??null):null;
 echo '<h1>Kelola Data Ruangan</h1><p class="muted">Tambah, ubah, dan nonaktifkan data ruangan. Format wajib: Gedung-Lantai-Nomor (mis. H-5-1). Kode ganda ditolak.</p>';
 echo '<div class="tw"><table><tr><th>Kode</th><th>Nama Ruangan</th><th>Lokasi</th><th>Jenis</th><th>Kapasitas</th><th>Fasilitas</th><th>Status</th><th>Aksi</th></tr>';
 foreach($rooms as $r)echo '<tr><td class="mono"><b>'.e($r['kode']).'</b></td><td>'.e($r['nama']).'</td><td>Gedung '.e($r['gedung']).' Lt. '.$r['lantai'].' No. '.e($r['nomor']).'</td><td>'.e($r['jenis']).'</td><td>'.$r['kapasitas'].'</td><td class="small">'.e(implode(', ',json_decode($r['fasilitas'],true))).'</td><td>'.($r['aktif']?'<span class="badge" style="background:#ecfdf5;border-color:#6ee7b7;color:#065f46">Aktif</span>':'<span class="badge" style="background:#fef2f2;border-color:#fca5a5;color:#991b1b">Nonaktif</span>').'</td><td><a class="btn2 btn-sm" href="?page=admin-ruangan&edit='.$r['id'].'">Ubah</a> <form method="post" style="display:inline"><input type="hidden" name="action" value="ruangan-toggle"><input type="hidden" name="id" value="'.$r['id'].'"><button class="danger btn-sm">'.($r['aktif']?'Nonaktifkan':'Aktifkan').'</button></form></td></tr>';
 echo '</table></div><div class="card" style="margin-top:18px"><h3>'.($edit?'Ubah Ruangan':'Tambah Ruangan').'</h3><form method="post"><input type="hidden" name="action" value="ruangan-simpan"><input type="hidden" name="id" value="'.e($edit['id']??'').'">';
 echo '<div style="display:grid;grid-template-columns:1fr 2fr;gap:14px"><div><label>Kode</label><input class="mono" name="kode" value="'.e($edit['kode']??'').'" placeholder="Contoh: H-5-1" required></div><div><label>Nama Ruangan</label><input name="nama" value="'.e($edit['nama']??'').'" placeholder="Mis. Ruang Kelas Pintar H-4-2" required></div></div>';
 echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px"><div><label>Jenis</label><select name="jenis">';foreach(['Kelas','Studio','Seminar','Auditorium'] as $j)echo '<option '.(($edit['jenis']??'')===$j?'selected':'').'>'.$j.'</option>';echo '</select></div><div><label>Kapasitas</label><input type="number" name="kapasitas" min="1" max="2000" value="'.e($edit['kapasitas']??30).'" required></div></div>';
 echo '<label>Fasilitas, pisahkan koma</label><input name="fasilitas" value="'.e($edit?implode(', ',json_decode($edit['fasilitas'],true)):'Proyektor LCD, AC Sentral').'">';
 echo '<label>Deskripsi</label><textarea name="deskripsi">'.e($edit['deskripsi']??'').'</textarea>';
 echo '<label style="font-weight:500"><input type="checkbox" name="aktif" style="width:auto" '.((!$edit||$edit['aktif'])?'checked':'').'> Ruangan berstatus Aktif (dapat dipinjam)</label><br><button class="btn">Simpan Ruangan</button></form></div>';
}
elseif($page==='admin-jadwal'){
 $filterRoom=$_GET['ruangan']??'';
 $edit=isset($_GET['edit'])?$app->one('SELECT * FROM jadwal_akademik WHERE id=?',[$_GET['edit']]):null;
 echo '<h1>Jadwal Kuliah &amp; Akademik</h1><p class="muted">Jadwal akademik aktif memblokir slot peminjaman.</p>';
 echo '<div class="notice"><b>Catatan Integrasi SIAKAD Bersyarat:</b> '.e($settings['catatanSsoSiakad']).' Entri lokal tidak mengubah data induk SIAKAD.</div>';
 echo '<form class="filters" style="grid-template-columns:2fr auto"><input type="hidden" name="page" value="admin-jadwal"><div><label>Saring Ruangan</label><select name="ruangan"><option value="">Semua Ruangan</option>';
 foreach($rooms as $x)echo '<option value="'.$x['id'].'" '.($filterRoom===$x['id']?'selected':'').'>'.e($x['kode'].' - '.$x['nama']).'</option>';
 echo '</select></div><button class="btn">Saring</button></form>';
 $list=$filterRoom?$app->all('SELECT * FROM jadwal_akademik WHERE ruangan_id=? ORDER BY mulai',[$filterRoom]):$app->all('SELECT * FROM jadwal_akademik ORDER BY mulai');
 echo '<div class="tw"><table><tr><th>Mata Kuliah / Kegiatan</th><th>Ruangan</th><th>Dosen</th><th>Waktu (WIB)</th><th>Sumber</th><th>Status</th><th>Aksi</th></tr>';
 foreach($list as $j)echo '<tr><td>'.e($j['kegiatan']).'<br><span class="muted mono small">'.e($j['kode_matkul']).'</span></td><td class="mono">'.e($roomBy[$j['ruangan_id']]['kode']??'-').'</td><td>'.e($j['dosen']).'</td><td>'.fmtRange($j['mulai'],$j['selesai']).'</td><td>'.e($j['sumber']).'</td><td>'.($j['aktif']?badge('DISETUJUI'):'<span class="badge" style="background:#f1f5f9;border-color:#cbd5e1;color:#334155">Nonaktif</span>').'</td><td><a class="btn2 btn-sm" href="?page=admin-jadwal&edit='.$j['id'].'">Ubah</a> <form method="post" style="display:inline"><input type="hidden" name="action" value="jadwal-toggle"><input type="hidden" name="id" value="'.$j['id'].'"><button class="btn2 btn-sm">'.($j['aktif']?'Nonaktifkan':'Aktifkan').'</button></form> <form method="post" style="display:inline"><input type="hidden" name="action" value="jadwal-hapus"><input type="hidden" name="id" value="'.$j['id'].'"><button class="danger btn-sm">Hapus</button></form></td></tr>';
 echo '</table></div>';
 echo '<div class="card" style="margin-top:18px"><h3>'.($edit?'Ubah Jadwal Akademik':'Tambah Jadwal Akademik Pemblokir Slot (Lokal)').'</h3><form method="post"><input type="hidden" name="action" value="jadwal-simpan"><input type="hidden" name="id" value="'.e($edit['id']??'').'">';
 echo '<label>Ruangan</label><select name="ruangan_id">';foreach($rooms as $x)echo '<option value="'.$x['id'].'" '.(($edit['ruangan_id']??'')===$x['id']?'selected':'').'>'.e($x['kode'].' - '.$x['nama']).'</option>';echo '</select>';
 echo '<div style="display:grid;grid-template-columns:1fr 2fr;gap:14px"><div><label>Kode Mata Kuliah</label><input class="mono" name="kode_matkul" placeholder="A12.76706" value="'.e($edit['kode_matkul']??'').'" required></div><div><label>Kegiatan</label><input name="kegiatan" placeholder="Mis. Pemrograman Web (A12.6401)" value="'.e($edit['kegiatan']??'').'" required></div></div>';
 echo '<label>Dosen</label><input name="dosen" placeholder="Nama dosen" value="'.e($edit['dosen']??'').'">';
 echo '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px"><div><label>Tanggal</label><input type="date" name="tanggal" value="'.e($edit?date('Y-m-d',strtotime($edit['mulai'])):date('Y-m-d')).'" required></div><div><label>Jam Mulai</label><input type="time" name="jam_mulai" value="'.e($edit?date('H:i',strtotime($edit['mulai'])):'09:00').'" required></div><div><label>Jam Selesai</label><input type="time" name="jam_selesai" value="'.e($edit?date('H:i',strtotime($edit['selesai'])):'11:00').'" required></div></div>';
 echo '<br><button class="btn">Simpan Jadwal</button></form></div>';
 echo '<h2>Log Sinkronisasi SIAKAD (Rancangan Bersyarat)</h2><form method="post" style="margin-bottom:12px"><input type="hidden" name="action" value="simulasi-siakad"><button class="btn2">Uji Status Adaptor SIAKAD</button></form>';
 echo '<div class="tw"><table><tr><th>Sumber</th><th>Status</th><th>Pesan</th><th>Waktu</th></tr>';
 foreach($app->all('SELECT * FROM log_sinkronisasi ORDER BY waktu DESC') as $l)echo '<tr><td>'.e($l['sumber']).'</td><td>'.e($l['status']).'</td><td>'.e($l['pesan']).'</td><td>'.fmt($l['waktu']).'</td></tr>';
 echo '</table></div>';
}
elseif($page==='admin-laporan'){
 $f=['gedung'=>$_GET['gedung']??'','lantai'=>$_GET['lantai']??'','tanggalMulai'=>$_GET['tanggalMulai']??'','tanggalSelesai'=>$_GET['tanggalSelesai']??''];
 $rep=$app->report($f);
 echo '<h1>Laporan &amp; Rekap Penggunaan</h1><p class="muted">Penggunaan ruangan per gedung, lantai, dan periode. Data uji prototipe.</p>';
 echo '<form class="filters" style="grid-template-columns:1fr 1fr 1fr 1fr auto"><input type="hidden" name="page" value="admin-laporan">';
 echo '<div><label>Gedung</label><select name="gedung"><option value="">Semua Gedung</option>';foreach(array_unique(array_column($rooms,'gedung')) as $x)echo '<option '.($f['gedung']===$x?'selected':'').'>'.e($x).'</option>';echo '</select></div>';
 echo '<div><label>Lantai</label><select name="lantai"><option value="">Semua Lantai</option>';foreach(array_unique(array_column($rooms,'lantai')) as $x)echo '<option '.((string)$f['lantai']===(string)$x?'selected':'').'>'.e($x).'</option>';echo '</select></div>';
 echo '<div><label>Periode Mulai</label><input type="date" name="tanggalMulai" value="'.e($f['tanggalMulai']).'"></div><div><label>Periode Selesai</label><input type="date" name="tanggalSelesai" value="'.e($f['tanggalSelesai']).'"></div>';
 echo '<button class="btn">Terapkan</button></form>';
 echo '<div class="stats"><div class="card"><div class="muted small">Total Pengajuan</div><div class="stat-num">'.$rep['totalPengajuan'].'</div></div>';
 foreach($rep['ringkasanStatus'] as $s=>$n)echo '<div class="card"><div class="muted small">'.$s.'</div><div class="stat-num">'.$n.'</div></div>';
 echo '</div><h2>Rekap Penggunaan Per Ruangan</h2>';
 echo '<p><a class="btn" href="?page=admin-laporan-csv&'.http_build_query($f).'">Unduh Rekap CSV</a></p>';
 echo '<div class="tw"><table><tr><th>Kode</th><th>Ruangan</th><th>Gedung / Lt</th><th>Total</th><th>Disetujui</th><th>Menunggu</th><th>Ditolak</th><th>Dibatalkan</th><th>Akademik</th><th>Jam Disetujui</th></tr>';
 foreach($rep['rekapRuangan'] as $r)echo '<tr><td class="mono"><b>'.e($r['kode']).'</b></td><td>'.e($r['nama']).'<br><span class="muted small">'.e($r['jenis']).' - '.$r['kapasitas'].' kursi</span></td><td>'.e($r['gedung']).' / '.$r['lantai'].'</td><td>'.$r['totalPengajuan'].'</td><td>'.$r['disetujui'].'</td><td>'.$r['menunggu'].'</td><td>'.$r['ditolak'].'</td><td>'.$r['dibatalkan'].'</td><td>'.$r['jadwalAkademikAktif'].'</td><td>'.$r['totalJamDisetujui'].'</td></tr>';
 echo '</table></div>';
}
elseif($page==='admin-pengaturan'){
 echo '<h1>Pengaturan Sistem SIPERU</h1><p class="muted">Pengaturan tersimpan dan langsung berpengaruh pada jeda bentrok, pembatalan DISETUJUI, dan batas lampiran.</p><div class="card"><form method="post"><input type="hidden" name="action" value="pengaturan">';
 echo '<label>Tahun Akademik Aktif</label><input name="tahunAkademikAktif" value="'.e($settings['tahunAkademikAktif']).'">';
 echo '<label>Jeda Wajib Antar Peminjaman (menit, 0-120)</label><input type="number" name="jedaWajibMenit" min="0" max="120" value="'.e($settings['jedaWajibMenit']).'">';
 echo '<label style="font-weight:500"><input type="checkbox" name="izinkanBatalDisetujui" value="1" style="width:auto" '.($settings['izinkanBatalDisetujui']?'checked':'').'> Izinkan pembatalan mandiri pengajuan DISETUJUI</label>';
 echo '<label>Batas Batal Disetujui (jam sebelum mulai, 1-168)</label><input type="number" name="batasBatalDisetujuiJam" min="1" max="168" value="'.e($settings['batasBatalDisetujuiJam']).'">';
 echo '<label>Maks Lampiran (MB, 1-10)</label><input type="number" name="maksLampiranMb" min="1" max="10" value="'.e($settings['maksLampiranMb']).'"><p class="muted small">Rentang 1 hingga 10 MB untuk berkas PDF/JPG/PNG/DOCX.</p>';
 echo '<label>Status Integrasi SSO &amp; SIAKAD</label><textarea name="catatanSsoSiakad" rows="4">'.e($settings['catatanSsoSiakad']).'</textarea>';
 echo '<br><button class="btn">Simpan Pengaturan</button></form>';
 echo '<div class="notice">Prototipe Aktif - Data Uji Lokal. Basis data SQLite lokal, catatan migrasi MySQL ada di README.</div></div>';
}
elseif($page==='admin-sop'){
 echo '<h1>SOP Verifikasi &amp; Keputusan Admin Ruangan BAUSP</h1><p class="muted">Panduan verifikasi peminjaman ruang.</p>';
 echo '<div class="grid">';
 foreach([['Pemeriksaan Kelengkapan Berkas','Periksa tanda tangan pembina atau pimpinan unit dan cap resmi pada lampiran surat permohonan sebelum menyetujui.'],
          ['Verifikasi Kapasitas Ruangan','Jumlah peserta tidak boleh melebihi kapasitas maksimal ruangan. Persetujuan yang melampaui kapasitas dibatalkan dan status tetap MENUNGGU.'],
          ['Pemeriksaan Ulang Konflik Jadwal (Transaksi Atomik)','Saat menyetujui, sistem memeriksa ulang bentrok dengan aturan mulai_baru &lt; selesai_tercatat DAN selesai_baru &gt; mulai_tercatat di dalam transaksi.'],
          ['Penanganan Kegagalan Konflik','Bila ditemukan bentrok, transaksi dibatalkan, status tetap MENUNGGU, dan admin memberi catatan agar pemohon memilih waktu lain.'],
          ['Pencatatan Audit Keputusan','Setiap keputusan DISETUJUI, DITOLAK, dan DIBATALKAN dicatat beserta admin, waktu, dan alasan. Penolakan wajib beralasan minimal 5 karakter.'],
          ['Tiket dan Akses Kunci','Kunci diambil di loket BAUSP dengan menunjukkan bukti pengajuan DISETUJUI. Tiket helpdesk peminjam dibalas dari menu Tiket Helpdesk Masuk.'],
          ['Aturan Penomoran Kode Ruangan & Pengelolaan Jadwal','Format Kode Ruangan wajib mengikuti pola Gedung-Lantai-Nomor dengan hyphen biasa (contoh: H-5-1, D-2-1, G-1-1). Jadwal akademik lokal tidak mengubah data induk SIAKAD.'],
          ['Batasan Ruang Lingkup Sistem','SSO dan sinkronisasi SIAKAD bersifat rancangan bersyarat mengikuti izin resmi. Data pada prototipe adalah data uji lokal.']] as $c)
   echo '<div class="card"><h3>'.e($c[0]).'</h3><p class="small">'.e($c[1]).'</p></div>';
 echo '</div><h2>Matriks Status Peminjaman SIPERU</h2><div class="tw"><table><tr><th>Status</th><th>Hak Pakai Ruangan</th><th>Mengunci Slot?</th><th>Transisi Berikutnya</th></tr>';
 foreach([['DRAF','Belum ada','Tidak','MENUNGGU (dikirim) / DIBATALKAN / Dihapus'],['MENUNGGU','Belum ada (diterima sistem)','Belum eksklusif','DISETUJUI / DITOLAK / DIBATALKAN'],['DISETUJUI','Berlaku sesuai jadwal','Ya (Memblokir)','DIBATALKAN (sesuai batas jam kebijakan)'],['DITOLAK','Tidak ada','Tidak (Slot dilepas)','Status akhir'],['DIBATALKAN','Tidak ada','Tidak (Slot dilepas)','Status akhir']] as $row)
   echo '<tr><td>'.badge($row[0]).'</td><td>'.e($row[1]).'</td><td>'.e($row[2]).'</td><td>'.e($row[3]).'</td></tr>';
 echo '</table></div>';
}
else echo '<h1>Halaman tidak ditemukan</h1>';
?>
</main>
</div>
</div>
<?php endif; ?></body></html>
