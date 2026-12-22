<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Siperu.php';
$pass=0;$fail=0;
function ok(bool $cond,string $name):void{global $pass,$fail;if($cond){$pass++;echo "[LULUS] $name\n";}else{$fail++;echo "[GAGAL] $name\n";}}
function throws(callable $fn,string $name):void{try{$fn();ok(false,$name);}catch(Throwable $e){ok(true,$name.' ('.$e->getMessage().')');}}
$app=new Siperu(':memory:');
$app->seed(dirname(__DIR__).'/data/seed.json');
$user=$app->login('A12.2023.07105','udinus2026','peminjam');
ok($user!==null,'Login peminjam');
$admin=$app->login('0612048901','bausp2026','admin');
ok($admin!==null,'Login admin');
ok($app->login('A12.2023.07105','salah','peminjam')===null,'Login kata sandi salah ditolak');
throws(fn()=>$app->login('A12.2023.07105','udinus2026','admin'),'Login peran salah ditolak');
// Alur tahap 1-3 diwakili data formulir lengkap sampai MENUNGGU, plus draf
$draft=$app->createApplication($user,['ruangan_id'=>'rng-d21','mulai'=>'2026-12-20T09:00:00+07:00','selesai'=>'2026-12-20T11:00:00+07:00','nama_kegiatan'=>'Uji Draf PHP','keperluan'=>'Uji simpan draf','jumlah_peserta'=>20,'dokumen'=>'Contoh_Surat_Data_Uji.pdf'],true);
ok($draft['status']==='DRAF','Simpan draf tahap 1-3');
$p=$app->createApplication($user,['ruangan_id'=>'rng-d21','mulai'=>'2026-12-20T09:00:00+07:00','selesai'=>'2026-12-20T11:00:00+07:00','nama_kegiatan'=>'Uji Alur PHP','keperluan'=>'Uji pengajuan sampai disetujui','jumlah_peserta'=>30,'dokumen'=>'Contoh_Surat_Data_Uji.pdf','peminjam_nama'=>'Muhammad Zaydan Har A','peminjam_unit'=>'HMPS Sistem Informasi - FIK'],false);
ok($p['status']==='MENUNGGU','Kirim pengajuan tahap 1-3 sampai MENUNGGU');
$approved=$app->decide($admin,$p['id'],'DISETUJUI','Dokumen lengkap dan bebas bentrok.');
ok($approved['status']==='DISETUJUI','Admin setujui sampai DISETUJUI');
$audit=$app->one('SELECT * FROM keputusan WHERE pengajuan_id=?',[$p['id']]);
ok($audit && $audit['hasil']==='DISETUJUI' && $audit['admin_nama']===$admin['nama'],'Audit keputusan tercatat');
throws(fn()=>$app->decide($admin,$p['id'],'DITOLAK','Alasan penolakan cukup panjang.'),'Tolak pengajuan DISETUJUI ditolak sistem');
ok($app->one('SELECT status FROM pengajuan WHERE id=?',[$p['id']])['status']==='DISETUJUI','Status tetap DISETUJUI setelah tolak gagal');
$p2=$app->createApplication($user,['ruangan_id'=>'rng-h51','mulai'=>'2026-12-21T09:00:00+07:00','selesai'=>'2026-12-21T11:00:00+07:00','nama_kegiatan'=>'Uji Tolak PHP','keperluan'=>'Uji penolakan','jumlah_peserta'=>20,'dokumen'=>'Contoh_Surat_Data_Uji.pdf','peminjam_nama'=>'Muhammad Zaydan Har A','peminjam_unit'=>'HMPS Sistem Informasi - FIK'],false);
throws(fn()=>$app->decide($admin,$p2['id'],'DITOLAK','x'),'Tolak tanpa alasan memadai ditolak sistem');
$rejected=$app->decide($admin,$p2['id'],'DITOLAK','Dokumen belum ditandatangani pembina.');
ok($rejected['status']==='DITOLAK','Tolak pengajuan MENUNGGU sampai DITOLAK');
// Bentrok jadwal akademik jdw-3 H-5-1 2026-12-16 09.00-11.00
throws(fn()=>$app->createApplication($user,['ruangan_id'=>'rng-h51','mulai'=>'2026-12-16T10:00:00+07:00','selesai'=>'2026-12-16T12:00:00+07:00','nama_kegiatan'=>'Bentrok','keperluan'=>'Uji bentrok','jumlah_peserta'=>10,'dokumen'=>'Contoh_Surat_Data_Uji.pdf','peminjam_nama'=>'Muhammad Zaydan Har A','peminjam_unit'=>'HMPS Sistem Informasi - FIK'],false),'Bentrok jadwal akademik ditolak');
// Bentrok peminjaman DISETUJUI yang baru dibuat
throws(fn()=>$app->createApplication($user,['ruangan_id'=>'rng-d21','mulai'=>'2026-12-20T10:00:00+07:00','selesai'=>'2026-12-20T12:00:00+07:00','nama_kegiatan'=>'Bentrok 2','keperluan'=>'Uji bentrok','jumlah_peserta'=>10,'dokumen'=>'Contoh_Surat_Data_Uji.pdf','peminjam_nama'=>'Muhammad Zaydan Har A','peminjam_unit'=>'HMPS Sistem Informasi - FIK'],false),'Bentrok peminjaman DISETUJUI ditolak');
// Tepi jadwal persis selesai tidak bentrok: mulai 11.00 setelah selesai 11.00
$edge=$app->createApplication($user,['ruangan_id'=>'rng-d21','mulai'=>'2026-12-20T11:00:00+07:00','selesai'=>'2026-12-20T12:00:00+07:00','nama_kegiatan'=>'Tepi Jadwal','keperluan'=>'Uji tepi','jumlah_peserta'=>10,'dokumen'=>'Contoh_Surat_Data_Uji.pdf','peminjam_nama'=>'Muhammad Zaydan Har A','peminjam_unit'=>'HMPS Sistem Informasi - FIK'],false);
ok($edge['status']==='MENUNGGU','Jadwal menempel persis tidak bentrok');
throws(fn()=>$app->createApplication($user,['ruangan_id'=>'rng-d43','mulai'=>'2026-12-22T09:00:00+07:00','selesai'=>'2026-12-22T11:00:00+07:00','nama_kegiatan'=>'Kapasitas','keperluan'=>'Uji kapasitas','jumlah_peserta'=>100,'dokumen'=>'Contoh_Surat_Data_Uji.pdf','peminjam_nama'=>'Muhammad Zaydan Har A','peminjam_unit'=>'HMPS Sistem Informasi - FIK'],false),'Kapasitas terlampaui ditolak');
$cancelled=$app->cancel($user,$edge['id']);
ok($cancelled['status']==='DIBATALKAN','Batalkan pengajuan MENUNGGU');
// Helpdesk
$ticket=$app->createTicket($user,'Ruangan','Kunci ruangan H-5-1','Kapan kunci dapat diambil?');
$inbox=$app->all('SELECT * FROM tiket_helpdesk ORDER BY dibuat_pada DESC');
ok(count(array_filter($inbox,fn($t)=>$t['id']===$ticket['id']))===1,'Tiket helpdesk user masuk ke admin');
$replied=$app->replyTicket($admin,$ticket['id'],'Kunci diambil di loket BAUSP dengan bukti DISETUJUI.');
ok($replied['status']==='DIBALAS','Admin membalas tiket helpdesk');
$replies=$app->all('SELECT * FROM balasan_helpdesk WHERE tiket_id=?',[$ticket['id']]);
ok(count($replies)===1 && str_contains($replies[0]['pesan'],'loket BAUSP'),'Balasan admin tampil kembali ke user');

// ===== Fungsi setara AI Studio yang diperbaiki =====
$user2=$app->login('A11.2023.14890','udinus2026','peminjam');
ok($user2!==null,'Login peminjam kedua');
throws(fn()=>$app->login('A12.2023.07105','udinus2026','admin'),'Login peran salah memberi pesan peran terdaftar');
// Filter ruangan lengkap
ok(count($app->searchRooms(['lantai'=>5]))>=1,'Filter lantai ruangan');
ok(count($app->searchRooms(['fasilitas'=>'Proyektor']))>=1,'Filter fasilitas ruangan');
ok(count($app->searchRooms(['q'=>'proyektor']))>=1,'Pencarian ruangan mencakup fasilitas');
ok(count($app->searchRooms(['aktifOnly'=>true]))===count(array_filter($app->searchRooms([]),fn($r)=>$r['aktif'])),'Filter hanya ruangan aktif');
$d=$app->roomDetail('rng-h51');
ok(isset($d['jadwalAkademik'],$d['peminjamanDisetujui']),'Detail ruangan memuat jadwal dan peminjaman DISETUJUI');
// Cek konflik + antrean MENUNGGU
$cek=$app->checkConflict('rng-d21','2026-12-20T13:00:00+07:00','2026-12-20T15:00:00+07:00',10);
ok($cek['tersedia']===true,'Cek konflik slot bebas tersedia');
$cekCap=$app->checkConflict('rng-d21','2026-12-20T13:00:00+07:00','2026-12-20T15:00:00+07:00',9999);
ok($cekCap['kapasitasValid']===false,'Cek konflik kapasitas tidak valid');
// Kalender memuat antrean MENUNGGU
$cal=$app->calendar('rng-d21','2026-12-20','2026-12-20');
ok(isset($cal['jadwalAkademik'],$cal['peminjamanDisetujui'],$cal['antreanMenunggu']),'Kalender memuat akademik, DISETUJUI, dan antrean MENUNGGU');
// Draf: edit, kirim draf, hapus draf, kepemilikan
$dr=$app->createApplication($user,['ruangan_id'=>'rng-h51','mulai'=>'2027-01-10T09:00:00+07:00','selesai'=>'2027-01-10T11:00:00+07:00','nama_kegiatan'=>'Draf Edit','keperluan'=>'Uji edit','jumlah_peserta'=>10],true);
$dr2=$app->updateApplication($user,$dr['id'],['nama_kegiatan'=>'Draf Edit Revisi','dokumen'=>'Surat.pdf'],true);
ok($dr2['nama_kegiatan']==='Draf Edit Revisi' && $dr2['status']==='DRAF','Edit draf tersimpan');
throws(fn()=>$app->updateApplication($user2,$dr['id'],['nama_kegiatan'=>'Bajak'],true),'Edit draf milik pengguna lain ditolak');
$sent=$app->updateApplication($user,$dr['id'],['peminjam_nama'=>'Muhammad Zaydan Har A','peminjam_unit'=>'HMPS Sistem Informasi - FIK'],false);
ok($sent['status']==='MENUNGGU' && $sent['kode_tiket']===$dr['kode_tiket'],'Kirim draf menjadi MENUNGGU tanpa tiket baru');
throws(fn()=>$app->deleteDraft($user,$sent['id']),'Hapus pengajuan bukan DRAF ditolak');
$dr3=$app->createApplication($user,['ruangan_id'=>'rng-h51','mulai'=>'2027-01-11T09:00:00+07:00','selesai'=>'2027-01-11T11:00:00+07:00','nama_kegiatan'=>'Draf Hapus','keperluan'=>'Uji hapus','jumlah_peserta'=>10],true);
$app->deleteDraft($user,$dr3['id']);
ok($app->one('SELECT id FROM pengajuan WHERE id=?',[$dr3['id']])===null,'Hapus draf berhasil');
// Kepemilikan detail dan daftar
throws(fn()=>$app->applicationFor($user2,$sent['id']),'Detail pengajuan pengguna lain ditolak');
ok(count(array_filter($app->listApplications($user2),fn($x)=>$x['id']===$sent['id']))===0,'Daftar peminjam hanya miliknya');
ok(count($app->listApplications($admin,'MENUNGGU'))>=1,'Admin daftar filter status MENUNGGU');
// Lampiran wajib dan validasi
throws(fn()=>$app->createApplication($user,['ruangan_id'=>'rng-h51','mulai'=>'2027-01-12T09:00:00+07:00','selesai'=>'2027-01-12T11:00:00+07:00','nama_kegiatan'=>'Tanpa Lampiran','keperluan'=>'Uji','jumlah_peserta'=>10,'peminjam_nama'=>'Zaydan','peminjam_unit'=>'HMPS'],false),'Kirim tanpa lampiran ditolak');
throws(fn()=>$app->validateDocument(['namaBerkas'=>'surat.exe','ukuranByte'=>100]),'Lampiran format tidak valid ditolak');
throws(fn()=>$app->validateDocument(['namaBerkas'=>'surat.pdf','ukuranByte'=>99*1024*1024]),'Lampiran melebihi batas MB ditolak');
$pdf=Siperu::samplePdf('Seminar Uji','Zaydan','H-5-1');
ok(str_starts_with($pdf,'%PDF'),'Contoh surat data uji menghasilkan PDF');
// Notifikasi keputusan dan tandai dibaca
$before=$app->unreadCount($user);
$app->decide($admin,$sent['id'],'DISETUJUI','Lengkap.');
ok($app->unreadCount($user)===$before+1,'Notifikasi keputusan masuk ke peminjam');
$ntf=$app->notifications($user)[0];
$app->markNotificationRead($user,$ntf['id']);
ok($app->unreadCount($user)===$before,'Tandai notifikasi dibaca');
$app->markAllNotificationsRead($user);
ok($app->unreadCount($user)===0,'Tandai semua notifikasi dibaca');
// Batal DISETUJUI mengikuti kebijakan
$future=$app->createApplication($user,['ruangan_id'=>'rng-h51','mulai'=>date('c',strtotime('+10 days 09:00')),'selesai'=>date('c',strtotime('+10 days 11:00')),'nama_kegiatan'=>'Batal Disetujui','keperluan'=>'Uji','jumlah_peserta'=>10,'dokumen'=>'Surat.pdf','peminjam_nama'=>'Zaydan','peminjam_unit'=>'HMPS'],false);
$app->decide($admin,$future['id'],'DISETUJUI','Lengkap.');
$cancelled2=$app->cancel($user,$future['id'],'Jadwal dipindahkan.');
ok($cancelled2['status']==='DIBATALKAN','Batalkan DISETUJUI di luar batas jam berhasil');
$auditBatal=$app->one("SELECT * FROM keputusan WHERE pengajuan_id=? AND hasil='DIBATALKAN'",[$future['id']]);
ok($auditBatal && str_contains($auditBatal['alasan'],'dipindahkan'),'Audit pembatalan tercatat dengan alasan');
// Pengaturan berpengaruh: jeda wajib membuat slot menempel bentrok
$app->saveSettings($admin,['jedaWajibMenit'=>60,'izinkanBatalDisetujui'=>1,'batasBatalDisetujuiJam'=>24,'maksLampiranMb'=>5,'tahunAkademikAktif'=>'2026/2027 Ganjil']);
$cekJeda=$app->checkConflict('rng-d21','2026-12-20T11:00:00+07:00','2026-12-20T12:00:00+07:00',10);
ok($cekJeda['tersedia']===false,'Jeda wajib pengaturan membuat slot menempel bentrok');
$app->saveSettings($admin,['jedaWajibMenit'=>0,'izinkanBatalDisetujui'=>0,'batasBatalDisetujuiJam'=>24,'maksLampiranMb'=>2,'tahunAkademikAktif'=>'2026/2027 Ganjil']);
throws(fn()=>$app->validateDocument(['namaBerkas'=>'surat.pdf','ukuranByte'=>3*1024*1024]),'Batas lampiran pengaturan berpengaruh');
throws(fn()=>$app->saveSettings($admin,['jedaWajibMenit'=>999,'batasBatalDisetujuiJam'=>24,'maksLampiranMb'=>5]),'Pengaturan di luar rentang ditolak');
throws(fn()=>$app->saveSettings($user,['jedaWajibMenit'=>0,'batasBatalDisetujuiJam'=>24,'maksLampiranMb'=>5]),'Peminjam tidak dapat mengubah pengaturan');
// Kelola ruangan validasi
throws(fn()=>$app->saveRoom($admin,['kode'=>'H51','nama'=>'X','jenis'=>'Kelas','kapasitas'=>10]),'Kode ruangan format salah ditolak');
throws(fn()=>$app->saveRoom($admin,['kode'=>'H-5-1','nama'=>'Duplikat','jenis'=>'Kelas','kapasitas'=>10]),'Kode ruangan ganda ditolak');
$newRoom=$app->saveRoom($admin,['kode'=>'Z-1-1','nama'=>'Ruang Uji Baru','jenis'=>'Seminar','kapasitas'=>25,'fasilitas'=>'Proyektor LCD, AC','aktif'=>1]);
ok($newRoom['gedung']==='Z' && $newRoom['lantai']==1,'Tambah ruangan memecah kode Gedung-Lantai-Nomor');
$app->toggleRoom($admin,$newRoom['id'],false);
ok((int)$app->one('SELECT aktif FROM ruangan WHERE id=?',[$newRoom['id']])['aktif']===0,'Nonaktifkan ruangan');
throws(fn()=>$app->saveRoom($user,['kode'=>'Z-1-2','nama'=>'X','jenis'=>'Kelas','kapasitas'=>10]),'Peminjam tidak dapat kelola ruangan');
// Jadwal kuliah tambah ubah hapus log simulasi
$sch=$app->saveSchedule($admin,['ruangan_id'=>'rng-h51','kode_matkul'=>'A12.76706','kegiatan'=>'Proyek Perangkat Lunak','dosen'=>'Dosen Uji','mulai'=>'2027-01-15T09:00:00+07:00','selesai'=>'2027-01-15T11:00:00+07:00']);
$sch2=$app->saveSchedule($admin,['ruangan_id'=>'rng-h51','kode_matkul'=>'A12.76706','kegiatan'=>'Proyek Perangkat Lunak Revisi','dosen'=>'Dosen Uji','mulai'=>'2027-01-15T13:00:00+07:00','selesai'=>'2027-01-15T15:00:00+07:00'],$sch['id']);
ok($sch2['kegiatan']==='Proyek Perangkat Lunak Revisi','Ubah jadwal kuliah');
$logs=$app->simulateSiakad($admin);
ok(count($logs)>=3,'Simulasi adaptor SIAKAD mencatat log');
$app->deleteSchedule($admin,$sch['id']);
ok($app->one('SELECT id FROM jadwal_akademik WHERE id=?',[$sch['id']])===null,'Hapus jadwal kuliah');
// Dasbor dan laporan filter CSV
$dash=$app->dashboard();
ok(isset($dash['totalRuangan'],$dash['antreanTerbaru'],$dash['keputusanTerbaru']),'Dasbor memuat ringkasan antrean dan keputusan');
$rep=$app->report(['gedung'=>'H','lantai'=>'','tanggalMulai'=>'','tanggalSelesai'=>'']);
ok(count(array_filter($rep['rekapRuangan'],fn($r)=>$r['gedung']!=='H'))===0,'Laporan filter gedung');
$csv=$app->reportCsv([]);
ok(str_contains($csv,'Kode,Nama,Gedung') && str_contains($csv,'Jam Disetujui'),'Unduh rekap CSV terbentuk');
// Helpdesk validasi
throws(fn()=>$app->createTicket($user,'Umum','',''),'Tiket helpdesk kosong ditolak');

echo "\nHasil: $pass lulus, $fail gagal.\n";
exit($fail?1:0);
