<?php
declare(strict_types=1);

/**
 * SIPERU versi PHP murni terstruktur.
 * Perilaku bisnis mengikuti build Google AI Studio (server.ts + src/shared/siperu.ts).
 * Tambahan di luar AI Studio: Tiket Helpdesk Masuk di admin beserta balasan.
 */
final class Siperu {
    public PDO $db;
    public function __construct() {
        $host=getenv('DB_HOST') ?: '127.0.0.1'; $port=getenv('DB_PORT') ?: '3306'; $name=getenv('DB_DATABASE') ?: 'siperu'; $user=getenv('DB_USERNAME') ?: 'root'; $pass=getenv('DB_PASSWORD') ?: '';
        $this->db = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass);
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->schema();
    }
    private function schema(): void {
        $this->db->exec("CREATE TABLE IF NOT EXISTS pengguna(id VARCHAR(100) PRIMARY KEY,nim_nidn VARCHAR(100) UNIQUE,nama TEXT,email TEXT,unit TEXT,peran TEXT,password_hash TEXT);
        CREATE TABLE IF NOT EXISTS ruangan(id VARCHAR(100) PRIMARY KEY,kode VARCHAR(100) UNIQUE,nama TEXT,gedung TEXT,lantai INTEGER,nomor TEXT,jenis TEXT,kapasitas INTEGER,fasilitas TEXT,deskripsi TEXT,aktif INTEGER);
        CREATE TABLE IF NOT EXISTS jadwal_akademik(id VARCHAR(100) PRIMARY KEY,ruangan_id TEXT,kode_matkul TEXT,kegiatan TEXT,dosen TEXT,mulai TEXT,selesai TEXT,aktif INTEGER,sumber TEXT);
        CREATE TABLE IF NOT EXISTS pengajuan(id VARCHAR(100) PRIMARY KEY,kode_tiket VARCHAR(100) UNIQUE,peminjam_id TEXT,peminjam_nama TEXT,peminjam_nim TEXT,peminjam_email TEXT,peminjam_unit TEXT,ruangan_id TEXT,mulai TEXT,selesai TEXT,nama_kegiatan TEXT,keperluan TEXT,jumlah_peserta INTEGER,status TEXT,dokumen TEXT,dibuat_pada TEXT,diperbarui_pada TEXT);
        CREATE TABLE IF NOT EXISTS keputusan(id VARCHAR(100) PRIMARY KEY,pengajuan_id TEXT,admin_id TEXT,admin_nama TEXT,hasil TEXT,alasan TEXT,waktu TEXT);
        CREATE TABLE IF NOT EXISTS notifikasi(id VARCHAR(100) PRIMARY KEY,pengguna_id TEXT,pengajuan_id TEXT,judul TEXT,pesan TEXT,dibaca INTEGER,waktu TEXT);
        CREATE TABLE IF NOT EXISTS tiket_helpdesk(id VARCHAR(100) PRIMARY KEY,pengguna_id TEXT,pengguna_nama TEXT,kategori TEXT,subjek TEXT,pesan TEXT,status TEXT,dibuat_pada TEXT);
        CREATE TABLE IF NOT EXISTS balasan_helpdesk(id VARCHAR(100) PRIMARY KEY,tiket_id TEXT,admin_id TEXT,admin_nama TEXT,pesan TEXT,waktu TEXT);
        CREATE TABLE IF NOT EXISTS pengaturan(kunci VARCHAR(100) PRIMARY KEY,nilai TEXT);
        CREATE TABLE IF NOT EXISTS log_sinkronisasi(id VARCHAR(100) PRIMARY KEY,sumber TEXT,status TEXT,pesan TEXT,waktu TEXT);");
        $cols = array_column($this->all('SHOW COLUMNS FROM pengajuan'), 'Field');
        foreach (['dokumen_mime'=>'TEXT','dokumen_ukuran'=>'INTEGER','dokumen_tersimpan'=>'TEXT','dokumen_diunggah'=>'TEXT','dokumen_ringkasan'=>'TEXT'] as $c=>$t) {
            if (!in_array($c, $cols, true)) $this->db->exec("ALTER TABLE pengajuan ADD COLUMN $c $t");
        }
    }
    public function seed(string $jsonPath): void {
        if ((int)$this->db->query('SELECT COUNT(*) FROM pengguna')->fetchColumn() > 0) {
            if ((int)$this->db->query('SELECT COUNT(*) FROM log_sinkronisasi')->fetchColumn() === 0) {
                $d = json_decode(file_get_contents($jsonPath), true);
                foreach ($d['logSinkronisasi'] ?? [] as $l) $this->run('INSERT IGNORE INTO log_sinkronisasi VALUES(?,?,?,?,?)',[$l['id'],$l['sumber'],$l['status'],$l['pesan'],$l['waktu']]);
            }
            return;
        }
        $d = json_decode(file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR);
        $passwords = ['usr-peminjam-1'=>'udinus2026','usr-peminjam-2'=>'udinus2026','usr-admin-1'=>'bausp2026'];
        foreach ($d['pengguna'] as $u) $this->run('INSERT INTO pengguna VALUES(?,?,?,?,?,?,?)',[$u['id'],$u['nimNidn'],$u['nama'],$u['email'],$u['unit'],$u['peran'],password_hash($passwords[$u['id']] ?? 'udinus2026', PASSWORD_DEFAULT)]);
        foreach ($d['ruangan'] as $r) $this->run('INSERT INTO ruangan VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$r['id'],$r['kode'],$r['nama'],$r['gedung'],$r['lantai'],$r['nomor'],$r['jenis'],$r['kapasitas'],json_encode($r['fasilitas']),$r['deskripsi'],$r['aktif']?1:0]);
        foreach ($d['jadwalAkademik'] as $j) $this->run('INSERT INTO jadwal_akademik VALUES(?,?,?,?,?,?,?,?,?)',[$j['id'],$j['ruanganId'],$j['kodeMatkul'],$j['kegiatan'],$j['dosen'],$j['mulai'],$j['selesai'],$j['aktif']?1:0,$j['sumber']]);
        foreach ($d['pengajuan'] as $p) {
            $dok = $p['dokumen'] ?? null;
            $this->run('INSERT INTO pengajuan(id,kode_tiket,peminjam_id,peminjam_nama,peminjam_nim,peminjam_email,peminjam_unit,ruangan_id,mulai,selesai,nama_kegiatan,keperluan,jumlah_peserta,status,dokumen,dibuat_pada,diperbarui_pada,dokumen_mime,dokumen_ukuran,dokumen_tersimpan,dokumen_diunggah,dokumen_ringkasan) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$p['id'],$p['kodeTiket'],$p['peminjamId'],$p['peminjamNama'],$p['peminjamNimNidn'],$p['peminjamEmail'],$p['peminjamUnit'],$p['ruanganId'],$p['mulai'],$p['selesai'],$p['namaKegiatan'],$p['keperluan'],$p['jumlahPeserta'],$p['status'],$dok['namaBerkas'] ?? null,$p['dibuatPada'],$p['diperbaruiPada'],$dok['mimeType'] ?? null,$dok['ukuranByte'] ?? null,$dok['namaTersimpan'] ?? null,$dok['diunggahPada'] ?? null,$dok['ringkasanPratinjau'] ?? null]);
            foreach ($p['riwayatKeputusan'] ?? [] as $k) $this->run('INSERT IGNORE INTO keputusan VALUES(?,?,?,?,?,?,?)',[$k['id'],$k['pengajuanId'],$k['adminId'],$k['adminNama'],$k['hasil'],$k['alasan'],$k['waktuKeputusan']]);
        }
        foreach ($d['notifikasi'] as $n) $this->run('INSERT IGNORE INTO notifikasi VALUES(?,?,?,?,?,?,?)',[$n['id'],$n['penggunaId'],$n['pengajuanId'] ?? null,$n['judul'],$n['pesan'],($n['dibaca']??false)?1:0,$n['waktu']]);
        foreach ($d['tiketHelpdesk'] as $t) {
            $status = ($t['status'] ?? '') === 'DITANGGAPI' ? 'DIBALAS' : 'BARU';
            $this->run('INSERT IGNORE INTO tiket_helpdesk VALUES(?,?,?,?,?,?,?,?)',[$t['id'],$t['penggunaId'],$t['penggunaNama'] ?? '',$t['kategori'] ?? 'Umum',$t['subjek'] ?? '',$t['pesan'] ?? '',$status,$t['dibuatPada'] ?? date('c')]);
            if (!empty($t['tanggapan'])) $this->run('INSERT IGNORE INTO balasan_helpdesk VALUES(?,?,?,?,?,?)',['bls-'.$t['id'],$t['id'],'usr-admin-1','Admin BAUSP',$t['tanggapan'],$t['dibuatPada'] ?? date('c')]);
        }
        foreach ($d['logSinkronisasi'] ?? [] as $l) $this->run('INSERT IGNORE INTO log_sinkronisasi VALUES(?,?,?,?,?)',[$l['id'],$l['sumber'],$l['status'],$l['pesan'],$l['waktu']]);
        foreach ($d['pengaturan'] as $k=>$v) $this->run('REPLACE INTO pengaturan VALUES(?,?)',[$k,is_bool($v)?($v?'1':'0'):(string)$v]);
    }
    public function run(string $sql, array $p=[]): PDOStatement { $s=$this->db->prepare($sql); $s->execute($p); return $s; }
    public function all(string $sql, array $p=[]): array { return $this->run($sql,$p)->fetchAll(); }
    public function one(string $sql, array $p=[]): ?array { $r=$this->run($sql,$p)->fetch(); return $r?:null; }

    public function settings(): array {
        $s = ['jedaWajibMenit'=>0,'izinkanBatalDisetujui'=>true,'batasBatalDisetujuiJam'=>24,'maksLampiranMb'=>5,'tahunAkademikAktif'=>'2026/2027 Ganjil','catatanSsoSiakad'=>''];
        foreach ($this->all('SELECT * FROM pengaturan') as $x) $s[$x['kunci']] = $x['nilai'];
        $s['jedaWajibMenit'] = (int)$s['jedaWajibMenit'];
        $s['batasBatalDisetujuiJam'] = (int)$s['batasBatalDisetujuiJam'];
        $s['maksLampiranMb'] = (int)$s['maksLampiranMb'];
        $s['izinkanBatalDisetujui'] = in_array($s['izinkanBatalDisetujui'], [true,1,'1','true'], true);
        return $s;
    }
    public function saveSettings(array $admin, array $in): array {
        $this->requireAdmin($admin);
        $jeda=(int)($in['jedaWajibMenit']??-1); $batas=(int)($in['batasBatalDisetujuiJam']??0); $maks=(int)($in['maksLampiranMb']??0);
        if ($jeda<0||$jeda>120) throw new DomainException('Jeda wajib antar peminjaman harus antara 0 hingga 120 menit.');
        if ($batas<1||$batas>168) throw new DomainException('Batas waktu pembatalan pengajuan DISETUJUI harus antara 1 hingga 168 jam.');
        if ($maks<1||$maks>10) throw new DomainException('Maksimal ukuran lampiran harus antara 1 hingga 10 MB.');
        $cur=$this->settings();
        $vals=['jedaWajibMenit'=>$jeda,'izinkanBatalDisetujui'=>!empty($in['izinkanBatalDisetujui'])?'1':'0','batasBatalDisetujuiJam'=>$batas,'maksLampiranMb'=>$maks,
               'tahunAkademikAktif'=>trim((string)($in['tahunAkademikAktif']??'')) ?: $cur['tahunAkademikAktif'],
               'catatanSsoSiakad'=>(string)($in['catatanSsoSiakad']??$cur['catatanSsoSiakad'])];
        foreach ($vals as $k=>$v) $this->run('REPLACE INTO pengaturan VALUES(?,?)',[$k,(string)$v]);
        return $this->settings();
    }

    public function login(string $nim, string $password, string $peran): ?array {
        $u=$this->one('SELECT * FROM pengguna WHERE LOWER(nim_nidn)=LOWER(?)', [trim($nim)]);
        if (!$u || !password_verify($password,$u['password_hash'])) return null;
        if ($u['peran'] !== $peran) {
            $label = $u['peran']==='admin' ? 'Admin Ruangan' : 'Peminjam';
            throw new DomainException("Akun {$u['nim_nidn']} terdaftar sebagai $label. Silakan pilih peran $label saat masuk.");
        }
        return $u;
    }
    public function requireAdmin(array $user): void {
        if (($user['peran']??'')!=='admin') throw new DomainException('Hanya admin yang dapat melakukan aksi ini.');
    }

    public static function validateRoomCode(string $kode): array {
        $kode=strtoupper(trim($kode));
        if (!preg_match('/^([A-Z]{1,2})-([1-9][0-9]?)-([0-9]{1,3}[A-Z]?)$/',$kode,$m))
            throw new DomainException('Format kode ruangan harus Gedung-Lantai-Nomor (contoh: H-5-1 atau D-2-14). Gunakan hyphen (-), bukan spasi atau tanda lain.');
        return ['kode'=>$kode,'gedung'=>$m[1],'lantai'=>(int)$m[2],'nomor'=>$m[3]];
    }
    public function searchRooms(array $f): array {
        $rooms=$this->all('SELECT * FROM ruangan ORDER BY kode');
        $q=strtolower(trim((string)($f['q']??'')));
        return array_values(array_filter($rooms,function($r)use($f,$q){
            $fas=json_decode($r['fasilitas'],true)?:[];
            if (!empty($f['aktifOnly']) && !$r['aktif']) return false;
            if (!empty($f['gedung']) && strtoupper($r['gedung'])!==strtoupper((string)$f['gedung'])) return false;
            if (!empty($f['lantai']) && (string)$r['lantai']!==(string)$f['lantai']) return false;
            if (!empty($f['jenis']) && $r['jenis']!==$f['jenis']) return false;
            if (!empty($f['kapasitasMin']) && $r['kapasitas']<(int)$f['kapasitasMin']) return false;
            if (!empty($f['fasilitas'])) { $ok=false; foreach($fas as $x) if(str_contains(strtolower($x),strtolower((string)$f['fasilitas']))) $ok=true; if(!$ok) return false; }
            if ($q!=='') { $hay=strtolower($r['kode'].' '.$r['nama'].' '.$r['jenis'].' '.implode(' ',$fas)); if(!str_contains($hay,$q)) return false; }
            return true;
        }));
    }
    public function saveRoom(array $admin, array $in, ?string $id=null): array {
        $this->requireAdmin($admin);
        $p=self::validateRoomCode((string)($in['kode']??''));
        $nama=trim((string)($in['nama']??'')); $jenis=(string)($in['jenis']??'');
        if ($nama===''||!in_array($jenis,['Kelas','Studio','Seminar','Auditorium'],true))
            throw new DomainException('Kode, nama ruangan, dan jenis ruangan (Kelas, Studio, Seminar, Auditorium) wajib diisi.');
        $kap=(int)($in['kapasitas']??0);
        if ($kap<1||$kap>2000) throw new DomainException('Kapasitas ruangan harus berupa angka antara 1 hingga 2000.');
        $dup=$this->one('SELECT * FROM ruangan WHERE UPPER(kode)=? AND id<>?',[$p['kode'],$id??'']);
        if ($dup) throw new DomainException("Kode ruangan {$p['kode']} sudah terdaftar pada \"{$dup['nama']}\". Kode ganda tidak diperbolehkan.");
        $fas=is_array($in['fasilitas']??null)?$in['fasilitas']:array_filter(array_map('trim',explode(',',(string)($in['fasilitas']??''))));
        $vals=[$p['kode'],$nama,$p['gedung'],$p['lantai'],$p['nomor'],$jenis,$kap,json_encode(array_values($fas)),trim((string)($in['deskripsi']??'')),!empty($in['aktif'])?1:0];
        if ($id) {
            if (!$this->one('SELECT id FROM ruangan WHERE id=?',[$id])) throw new DomainException('Ruangan tidak ditemukan.');
            $this->run('UPDATE ruangan SET kode=?,nama=?,gedung=?,lantai=?,nomor=?,jenis=?,kapasitas=?,fasilitas=?,deskripsi=?,aktif=? WHERE id=?',[...$vals,$id]);
        } else {
            $id='rng-'.bin2hex(random_bytes(4));
            $this->run('INSERT INTO ruangan VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$id,...$vals]);
        }
        return $this->one('SELECT * FROM ruangan WHERE id=?',[$id]);
    }
    public function toggleRoom(array $admin,string $id,?bool $aktif=null): array {
        $this->requireAdmin($admin);
        $r=$this->one('SELECT * FROM ruangan WHERE id=?',[$id]);
        if (!$r) throw new DomainException('Ruangan tidak ditemukan.');
        $this->run('UPDATE ruangan SET aktif=? WHERE id=?',[($aktif ?? !$r['aktif'])?1:0,$id]);
        return $this->one('SELECT * FROM ruangan WHERE id=?',[$id]);
    }
    public function roomDetail(string $id): array {
        $r=$this->one('SELECT * FROM ruangan WHERE id=?',[$id]);
        if (!$r) throw new DomainException('Ruangan tidak ditemukan.');
        return ['ruangan'=>$r,
            'jadwalAkademik'=>$this->all('SELECT * FROM jadwal_akademik WHERE ruangan_id=? AND aktif=1 ORDER BY mulai',[$id]),
            'peminjamanDisetujui'=>$this->all("SELECT * FROM pengajuan WHERE ruangan_id=? AND status='DISETUJUI' ORDER BY mulai",[$id])];
    }

    public function conflicts(string $roomId,string $start,string $end,?string $exclude=null): array {
        $jeda=$this->settings()['jedaWajibMenit']*60;
        $s=strtotime($start); $e=strtotime($end); $out=[];
        foreach($this->all('SELECT * FROM jadwal_akademik WHERE ruangan_id=? AND aktif=1',[$roomId]) as $j)
            if($s < strtotime($j['selesai'])+$jeda && $e+$jeda > strtotime($j['mulai']))
                $out[]=['tipe'=>'JADWAL_AKADEMIK','referensiId'=>$j['id'],'label'=>$j['kegiatan'],'mulai'=>$j['mulai'],'selesai'=>$j['selesai']];
        foreach($this->all("SELECT * FROM pengajuan WHERE ruangan_id=? AND status='DISETUJUI'",[$roomId]) as $p)
            if($p['id']!==$exclude && $s < strtotime($p['selesai'])+$jeda && $e+$jeda > strtotime($p['mulai']))
                $out[]=['tipe'=>'PEMINJAMAN_DISETUJUI','referensiId'=>$p['id'],'label'=>$p['kode_tiket'].' '.$p['nama_kegiatan'],'mulai'=>$p['mulai'],'selesai'=>$p['selesai']];
        return $out;
    }
    public function checkConflict(string $roomId,string $start,string $end,?int $peserta=null,?string $exclude=null): array {
        $room=$this->one('SELECT * FROM ruangan WHERE id=?',[$roomId]);
        if (!$room) throw new DomainException('Ruangan tidak ditemukan.');
        if (!$room['aktif']) return ['tersedia'=>false,'pesan'=>"Ruangan {$room['kode']} sedang dinonaktifkan oleh BAUSP.",'konflik'=>[],'antreanMenungguJumlah'=>0,'kapasitasValid'=>true,'pesanKapasitas'=>null];
        if (strtotime($end)<=strtotime($start)) return ['tersedia'=>false,'pesan'=>'Waktu selesai harus lebih besar daripada waktu mulai.','konflik'=>[],'antreanMenungguJumlah'=>0,'kapasitasValid'=>true,'pesanKapasitas'=>null];
        $capValid=true; $capPesan=null;
        if ($peserta!==null) {
            if ($peserta<1) { $capValid=false; $capPesan='Jumlah peserta minimal 1 orang.'; }
            elseif ($peserta>$room['kapasitas']) { $capValid=false; $capPesan="Jumlah peserta ($peserta) melebihi kapasitas maksimal ruangan ({$room['kapasitas']} orang)."; }
        }
        $konflik=$this->conflicts($roomId,$start,$end,$exclude);
        $antre=0;
        foreach($this->all("SELECT * FROM pengajuan WHERE ruangan_id=? AND status='MENUNGGU'",[$roomId]) as $p)
            if($p['id']!==$exclude && strtotime($start)<strtotime($p['selesai']) && strtotime($end)>strtotime($p['mulai'])) $antre++;
        return ['tersedia'=>$capValid&&!$konflik,'kapasitasValid'=>$capValid,'pesanKapasitas'=>$capPesan,'konflik'=>$konflik,'antreanMenungguJumlah'=>$antre,'jedaWajibMenit'=>$this->settings()['jedaWajibMenit']];
    }
    public function calendar(?string $roomId,string $tglMulai,string $tglSelesai): array {
        $rs=strtotime($tglMulai.'T00:00:00+07:00'); $re=strtotime($tglSelesai.'T23:59:00+07:00');
        $in=function($row)use($roomId,$rs,$re){ return (!$roomId||$row['ruangan_id']===$roomId) && $rs<strtotime($row['selesai']) && $re>strtotime($row['mulai']); };
        return [
            'jadwalAkademik'=>array_values(array_filter($this->all('SELECT * FROM jadwal_akademik WHERE aktif=1 ORDER BY mulai'),$in)),
            'peminjamanDisetujui'=>array_values(array_filter($this->all("SELECT * FROM pengajuan WHERE status='DISETUJUI' ORDER BY mulai"),$in)),
            'antreanMenunggu'=>array_values(array_filter($this->all("SELECT * FROM pengajuan WHERE status='MENUNGGU' ORDER BY mulai"),$in)),
            'jedaWajibMenit'=>$this->settings()['jedaWajibMenit']];
    }

    private function nextTicket(): string {
        $num=(int)$this->db->query('SELECT COUNT(*) FROM pengajuan')->fetchColumn()+1;
        $kode=sprintf('SPR-2026-%04d',$num);
        while($this->one('SELECT id FROM pengajuan WHERE kode_tiket=?',[$kode])) $kode=sprintf('SPR-2026-%04d',++$num);
        return $kode;
    }
    public function validateDocument(array $dok): void {
        $maks=$this->settings()['maksLampiranMb'];
        $ext=strtolower(pathinfo($dok['namaBerkas']??'',PATHINFO_EXTENSION));
        if (!in_array($ext,['pdf','jpg','jpeg','png','docx'],true))
            throw new DomainException('Lampiran harus berformat PDF, JPG, PNG, atau DOCX.');
        if (($dok['ukuranByte']??0) > $maks*1024*1024)
            throw new DomainException("Ukuran lampiran melebihi batas maksimal $maks MB.");
    }
    private function insertApplication(array $user,array $in,string $status): array {
        $dok=$in['dokumenMeta']??null; $now=date('c'); $id='pgj-'.bin2hex(random_bytes(4));
        $this->run('INSERT INTO pengajuan(id,kode_tiket,peminjam_id,peminjam_nama,peminjam_nim,peminjam_email,peminjam_unit,ruangan_id,mulai,selesai,nama_kegiatan,keperluan,jumlah_peserta,status,dokumen,dibuat_pada,diperbarui_pada,dokumen_mime,dokumen_ukuran,dokumen_tersimpan,dokumen_diunggah,dokumen_ringkasan) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$id,$this->nextTicket(),$user['id'],$in['peminjam_nama']??$user['nama'],$user['nim_nidn'],$in['peminjam_email']??$user['email'],$in['peminjam_unit']??$user['unit'],$in['ruangan_id'],$in['mulai'],$in['selesai'],$in['nama_kegiatan']??'',$in['keperluan']??'',max(1,(int)($in['jumlah_peserta']??10)),$status,$dok['namaBerkas']??($in['dokumen']??null),$now,$now,$dok['mimeType']??null,$dok['ukuranByte']??null,$dok['namaTersimpan']??null,$dok['diunggahPada']??null,$dok['ringkasanPratinjau']??null]);
        return $this->one('SELECT * FROM pengajuan WHERE id=?',[$id]);
    }
    public function createApplication(array $user,array $in,bool $draft): array {
        if (!empty($in['id'])) return $this->updateApplication($user,(string)$in['id'],$in,$draft);
        $room=$this->one('SELECT * FROM ruangan WHERE id=?',[$in['ruangan_id']??'']);
        if ($draft) {
            if (!empty($in['dokumenMeta'])) $this->validateDocument($in['dokumenMeta']);
            $in['ruangan_id']=$room['id'] ?? ($this->one('SELECT id FROM ruangan WHERE aktif=1 ORDER BY kode')['id'] ?? '');
            $in['mulai']=$in['mulai'] ?? date('c',strtotime('+1 day 09:00'));
            $in['selesai']=$in['selesai'] ?? date('c',strtotime('+1 day 11:00'));
            return $this->insertApplication($user,$in,'DRAF');
        }
        foreach (['peminjam_nama','peminjam_unit','nama_kegiatan','keperluan'] as $k)
            if (trim((string)($in[$k]??''))==='') throw new DomainException('Seluruh data peminjam, ruangan, waktu, nama kegiatan, dan keperluan wajib dilengkapi.');
        if (!$room) throw new DomainException('Ruangan yang dipilih tidak ditemukan.');
        if (!$room['aktif']) throw new DomainException("Ruangan {$room['kode']} sedang dinonaktifkan.");
        $peserta=(int)($in['jumlah_peserta']??0);
        if ($peserta<1) throw new DomainException('Jumlah peserta minimal 1 orang.');
        if ($peserta>(int)$room['kapasitas']) throw new DomainException("Jumlah peserta ($peserta) melebihi kapasitas maksimal ruangan ({$room['kapasitas']} orang).");
        if (strtotime($in['selesai'])<=strtotime($in['mulai'])) throw new DomainException('Waktu selesai harus lebih akhir daripada waktu mulai.');
        if ($this->conflicts($room['id'],$in['mulai'],$in['selesai']))
            throw new DomainException("Slot waktu pada {$room['kode']} bentrok dengan jadwal akademik aktif atau peminjaman DISETUJUI. Silakan pilih waktu lain.");
        if (!empty($in['dokumenMeta'])) $this->validateDocument($in['dokumenMeta']);
        if (empty($in['dokumenMeta']) && empty($in['dokumen'])) throw new DomainException('Lampiran surat permohonan wajib diunggah pada Tahap 3 sebelum mengirim pengajuan.');
        return $this->insertApplication($user,$in,'MENUNGGU');
    }
    public function updateApplication(array $user,string $id,array $in,bool $draft): array {
        $p=$this->one('SELECT * FROM pengajuan WHERE id=?',[$id]);
        if (!$p) throw new DomainException('Draf pengajuan tidak ditemukan.');
        if ($p['peminjam_id']!==$user['id']) throw new DomainException('Anda tidak berhak mengubah draf pengguna lain.');
        if ($p['status']!=='DRAF') throw new DomainException($draft?'Hanya pengajuan berstatus DRAF yang dapat diperbarui sebagai draf.':'Hanya pengajuan berstatus DRAF yang dapat dikirim ke antrean.');
        $merged=array_merge([
            'peminjam_nama'=>$p['peminjam_nama'],'peminjam_email'=>$p['peminjam_email'],'peminjam_unit'=>$p['peminjam_unit'],
            'ruangan_id'=>$p['ruangan_id'],'mulai'=>$p['mulai'],'selesai'=>$p['selesai'],'nama_kegiatan'=>$p['nama_kegiatan'],
            'keperluan'=>$p['keperluan'],'jumlah_peserta'=>$p['jumlah_peserta'],'dokumen'=>$p['dokumen'],
            'dokumenMeta'=>$p['dokumen']?['namaBerkas'=>$p['dokumen'],'mimeType'=>$p['dokumen_mime'],'ukuranByte'=>$p['dokumen_ukuran'],'namaTersimpan'=>$p['dokumen_tersimpan'],'diunggahPada'=>$p['dokumen_diunggah'],'ringkasanPratinjau'=>$p['dokumen_ringkasan']]:null,
        ], array_filter($in, fn($v)=>$v!==null && $v!==''));
        if (!empty($in['hapusLampiran'])) { $merged['dokumen']=null; $merged['dokumenMeta']=null; }
        if (!$draft) {
            $room=$this->one('SELECT * FROM ruangan WHERE id=?',[$merged['ruangan_id']]);
            if (!$room||!$room['aktif']) throw new DomainException('Ruangan tidak ditemukan atau sedang nonaktif.');
            foreach (['peminjam_nama','peminjam_unit','nama_kegiatan','keperluan'] as $k)
                if (trim((string)$merged[$k])==='') throw new DomainException('Seluruh data peminjam, ruangan, waktu, nama kegiatan, dan keperluan wajib dilengkapi.');
            $peserta=(int)$merged['jumlah_peserta'];
            if ($peserta<1) throw new DomainException('Jumlah peserta minimal 1 orang.');
            if ($peserta>(int)$room['kapasitas']) throw new DomainException("Jumlah peserta ($peserta) melebihi kapasitas maksimal ruangan ({$room['kapasitas']} orang).");
            if (strtotime($merged['selesai'])<=strtotime($merged['mulai'])) throw new DomainException('Waktu selesai harus lebih akhir daripada waktu mulai.');
            if ($this->conflicts($room['id'],$merged['mulai'],$merged['selesai'],$id))
                throw new DomainException("Slot waktu pada {$room['kode']} bentrok dengan jadwal akademik aktif atau peminjaman DISETUJUI. Silakan pilih waktu lain.");
            if (empty($merged['dokumenMeta'])&&empty($merged['dokumen'])) throw new DomainException('Lampiran surat permohonan wajib diunggah pada Tahap 3 sebelum mengirim pengajuan.');
        }
        if (!empty($merged['dokumenMeta'])) $this->validateDocument($merged['dokumenMeta']);
        $dok=$merged['dokumenMeta']??null;
        $this->run('UPDATE pengajuan SET peminjam_nama=?,peminjam_email=?,peminjam_unit=?,ruangan_id=?,mulai=?,selesai=?,nama_kegiatan=?,keperluan=?,jumlah_peserta=?,status=?,dokumen=?,dokumen_mime=?,dokumen_ukuran=?,dokumen_tersimpan=?,dokumen_diunggah=?,dokumen_ringkasan=?,diperbarui_pada=? WHERE id=?',
            [$merged['peminjam_nama'],$merged['peminjam_email'],$merged['peminjam_unit'],$merged['ruangan_id'],$merged['mulai'],$merged['selesai'],$merged['nama_kegiatan'],$merged['keperluan'],(int)$merged['jumlah_peserta'],$draft?'DRAF':'MENUNGGU',$dok['namaBerkas']??$merged['dokumen']??null,$dok['mimeType']??null,$dok['ukuranByte']??null,$dok['namaTersimpan']??null,$dok['diunggahPada']??null,$dok['ringkasanPratinjau']??null,date('c'),$id]);
        return $this->one('SELECT * FROM pengajuan WHERE id=?',[$id]);
    }
    public function deleteDraft(array $user,string $id): void {
        $p=$this->one('SELECT * FROM pengajuan WHERE id=?',[$id]);
        if (!$p) throw new DomainException('Pengajuan tidak ditemukan.');
        if ($p['peminjam_id']!==$user['id'] && $user['peran']!=='admin') throw new DomainException('Anda tidak berhak menghapus draf pengguna lain.');
        if ($p['status']!=='DRAF') throw new DomainException('Hanya pengajuan berstatus DRAF yang dapat dihapus.');
        $this->run('DELETE FROM pengajuan WHERE id=?',[$id]);
    }
    public function applicationFor(array $user,string $id): array {
        $p=$this->one('SELECT * FROM pengajuan WHERE id=?',[$id]);
        if (!$p) throw new DomainException('Pengajuan tidak ditemukan.');
        if ($user['peran']==='peminjam' && $p['peminjam_id']!==$user['id'])
            throw new DomainException('Anda tidak memiliki izin melihat detail pengajuan pengguna lain.');
        return $p;
    }
    public function listApplications(array $user,?string $status=null): array {
        $sql='SELECT * FROM pengajuan'; $par=[]; $where=[];
        if ($user['peran']==='peminjam') { $where[]='peminjam_id=?'; $par[]=$user['id']; }
        if ($status && $status!=='SEMUA') { $where[]='status=?'; $par[]=$status; }
        if ($where) $sql.=' WHERE '.implode(' AND ',$where);
        return $this->all($sql.' ORDER BY diperbarui_pada DESC',$par);
    }
    public function decide(array $admin,string $id,string $hasil,string $alasan): array {
        $this->requireAdmin($admin);
        if($hasil==='DITOLAK' && strlen(trim($alasan))<5) throw new DomainException('Alasan penolakan wajib diisi minimal 5 karakter sebagai catatan audit.');
        $this->db->beginTransaction();
        try{
            $p=$this->one('SELECT * FROM pengajuan WHERE id=?',[$id]);
            if(!$p) throw new DomainException('Pengajuan tidak ditemukan.');
            if($p['status']!=='MENUNGGU') throw new DomainException('Pengajuan berstatus '.$p['status'].' tidak dapat '.($hasil==='DISETUJUI'?'disetujui':'ditolak').'.');
            $room=$this->one('SELECT * FROM ruangan WHERE id=?',[$p['ruangan_id']]);
            if($hasil==='DISETUJUI'){
                if(!$room||!$room['aktif']) throw new DomainException('Persetujuan dibatalkan karena ruangan tidak ditemukan atau sedang nonaktif. Status tetap MENUNGGU.');
                if((int)$p['jumlah_peserta']>(int)$room['kapasitas']) throw new DomainException('Persetujuan dibatalkan: peserta melebihi kapasitas. Status tetap MENUNGGU.');
                if($this->conflicts($p['ruangan_id'],$p['mulai'],$p['selesai'],$p['id'])) throw new DomainException("Persetujuan gagal: ditemukan bentrok jadwal pada ruangan {$room['kode']}. Transaksi dibatalkan dan status pengajuan tetap MENUNGGU.");
                if(trim($alasan)==='') $alasan='Memenuhi syarat administrasi, kapasitas ruangan, dan bebas bentrok jadwal.';
            }
            $now=date('c');
            $this->run('UPDATE pengajuan SET status=?,diperbarui_pada=? WHERE id=?',[$hasil,$now,$id]);
            $this->run('INSERT INTO keputusan VALUES(?,?,?,?,?,?,?)',['kep-'.bin2hex(random_bytes(4)),$id,$admin['id'],$admin['nama'],$hasil,$alasan,$now]);
            $pesan=$hasil==='DISETUJUI'
                ? "Peminjaman {$room['kode']} untuk \"{$p['nama_kegiatan']}\" disetujui oleh {$admin['nama']}. Catatan: $alasan"
                : "Pengajuan ruangan {$room['kode']} untuk \"{$p['nama_kegiatan']}\" ditolak oleh {$admin['nama']}. Alasan: $alasan";
            $this->run('INSERT INTO notifikasi VALUES(?,?,?,?,?,?,?)',['ntf-'.bin2hex(random_bytes(4)),$p['peminjam_id'],$id,'Pengajuan '.$p['kode_tiket'].' '.$hasil,$pesan,0,$now]);
            $this->db->commit();
            return $this->one('SELECT * FROM pengajuan WHERE id=?',[$id]);
        }catch(Throwable $e){ if($this->db->inTransaction())$this->db->rollBack(); throw $e; }
    }
    public function cancel(array $user,string $id,string $alasan=''): array {
        $p=$this->one('SELECT * FROM pengajuan WHERE id=?',[$id]);
        if(!$p) throw new DomainException('Pengajuan tidak ditemukan.');
        if($p['peminjam_id']!==$user['id']) throw new DomainException('Anda tidak berhak membatalkan pengajuan pengguna lain.');
        if(!in_array($p['status'],['DRAF','MENUNGGU','DISETUJUI'],true)) throw new DomainException('Pengajuan berstatus '.$p['status'].' tidak dapat dibatalkan lagi.');
        if($p['status']==='DISETUJUI'){
            $s=$this->settings();
            if(!$s['izinkanBatalDisetujui']) throw new DomainException('Kebijakan BAUSP saat ini tidak mengizinkan pembatalan mandiri untuk pengajuan yang sudah DISETUJUI.');
            $sisaJam=(strtotime($p['mulai'])-time())/3600;
            if($sisaJam<$s['batasBatalDisetujuiJam']) throw new DomainException("Pembatalan pengajuan DISETUJUI hanya dapat dilakukan maksimal {$s['batasBatalDisetujuiJam']} jam sebelum waktu mulai.");
        }
        $now=date('c');
        $this->run("UPDATE pengajuan SET status='DIBATALKAN',diperbarui_pada=? WHERE id=?",[$now,$id]);
        $this->run('INSERT INTO keputusan VALUES(?,?,?,?,?,?,?)',['kep-'.bin2hex(random_bytes(4)),$id,$user['id'],$user['nama'].' (Peminjam)','DIBATALKAN',trim($alasan)!==''?trim($alasan):'Dibatalkan oleh peminjam.',$now]);
        return $this->one('SELECT * FROM pengajuan WHERE id=?',[$id]);
    }

    public function notifications(array $user): array {
        return $this->all('SELECT * FROM notifikasi WHERE pengguna_id=? ORDER BY waktu DESC',[$user['id']]);
    }
    public function unreadCount(array $user): int {
        return (int)$this->one('SELECT COUNT(*) c FROM notifikasi WHERE pengguna_id=? AND dibaca=0',[$user['id']])['c'];
    }
    public function markNotificationRead(array $user,string $id): void {
        $n=$this->one('SELECT * FROM notifikasi WHERE id=? AND pengguna_id=?',[$id,$user['id']]);
        if(!$n) throw new DomainException('Notifikasi tidak ditemukan.');
        $this->run('UPDATE notifikasi SET dibaca=1 WHERE id=?',[$id]);
    }
    public function markAllNotificationsRead(array $user): void {
        $this->run('UPDATE notifikasi SET dibaca=1 WHERE pengguna_id=?',[$user['id']]);
    }

    public function createTicket(array $user,string $kategori,string $subjek,string $pesan): array {
        if(trim($subjek)===''||trim($pesan)==='') throw new DomainException('Subjek dan pesan pertanyaan wajib diisi.');
        $id='tkt-'.bin2hex(random_bytes(4));
        $this->run('INSERT INTO tiket_helpdesk VALUES(?,?,?,?,?,?,?,?)',[$id,$user['id'],$user['nama'],trim($kategori)!==''?trim($kategori):'Pertanyaan Umum',trim($subjek),trim($pesan),'BARU',date('c')]);
        return $this->one('SELECT * FROM tiket_helpdesk WHERE id=?',[$id]);
    }
    public function replyTicket(array $admin,string $id,string $pesan): array {
        $this->requireAdmin($admin);
        if(trim($pesan)==='') throw new DomainException('Balasan wajib diisi.');
        $t=$this->one('SELECT * FROM tiket_helpdesk WHERE id=?',[$id]);
        if(!$t) throw new DomainException('Tiket tidak ditemukan.');
        $this->run('INSERT INTO balasan_helpdesk VALUES(?,?,?,?,?,?)',['bls-'.bin2hex(random_bytes(4)),$id,$admin['id'],$admin['nama'],trim($pesan),date('c')]);
        $this->run("UPDATE tiket_helpdesk SET status='DIBALAS' WHERE id=?",[$id]);
        return $this->one('SELECT * FROM tiket_helpdesk WHERE id=?',[$id]);
    }

    public function dashboard(): array {
        $count=fn($sql,$p=[]) => (int)$this->one($sql,$p)['c'];
        return [
            'totalRuangan'=>$count('SELECT COUNT(*) c FROM ruangan'),
            'ruanganAktif'=>$count('SELECT COUNT(*) c FROM ruangan WHERE aktif=1'),
            'menunggu'=>$count("SELECT COUNT(*) c FROM pengajuan WHERE status='MENUNGGU'"),
            'disetujui'=>$count("SELECT COUNT(*) c FROM pengajuan WHERE status='DISETUJUI'"),
            'ditolak'=>$count("SELECT COUNT(*) c FROM pengajuan WHERE status='DITOLAK'"),
            'dibatalkan'=>$count("SELECT COUNT(*) c FROM pengajuan WHERE status='DIBATALKAN'"),
            'draf'=>$count("SELECT COUNT(*) c FROM pengajuan WHERE status='DRAF'"),
            'jadwalAkademikAktif'=>$count('SELECT COUNT(*) c FROM jadwal_akademik WHERE aktif=1'),
            'tiketBaru'=>$count("SELECT COUNT(*) c FROM tiket_helpdesk WHERE status='BARU'"),
            'antreanTerbaru'=>$this->all("SELECT * FROM pengajuan WHERE status='MENUNGGU' ORDER BY mulai"),
            'keputusanTerbaru'=>$this->all('SELECT k.*,p.kode_tiket,p.nama_kegiatan,r.kode ruangan_kode FROM keputusan k JOIN pengajuan p ON p.id=k.pengajuan_id JOIN ruangan r ON r.id=p.ruangan_id ORDER BY k.waktu DESC LIMIT 8'),
        ];
    }
    public function saveSchedule(array $admin,array $in,?string $id=null): array {
        $this->requireAdmin($admin);
        foreach(['ruangan_id','kode_matkul','kegiatan','mulai','selesai'] as $k)
            if(trim((string)($in[$k]??''))==='') throw new DomainException('Ruangan, kode mata kuliah, nama kegiatan, dan waktu mulai-selesai wajib diisi.');
        if(strtotime($in['selesai'])<=strtotime($in['mulai'])) throw new DomainException('Waktu selesai harus lebih besar dari waktu mulai.');
        $room=$this->one('SELECT * FROM ruangan WHERE id=?',[$in['ruangan_id']]);
        if(!$room) throw new DomainException('Ruangan tidak ditemukan.');
        $vals=[$in['ruangan_id'],strtoupper(trim($in['kode_matkul'])),trim($in['kegiatan']),trim((string)($in['dosen']??''))?:'-',$in['mulai'],$in['selesai']];
        if($id){
            if(!$this->one('SELECT id FROM jadwal_akademik WHERE id=?',[$id])) throw new DomainException('Jadwal kuliah tidak ditemukan.');
            $this->run('UPDATE jadwal_akademik SET ruangan_id=?,kode_matkul=?,kegiatan=?,dosen=?,mulai=?,selesai=? WHERE id=?',[...$vals,$id]);
        } else {
            $id='jdw-'.bin2hex(random_bytes(4));
            $this->run('INSERT INTO jadwal_akademik VALUES(?,?,?,?,?,?,?,?,?)',[$id,...$vals,1,'Lokal Data Uji']);
            $this->run('INSERT INTO log_sinkronisasi VALUES(?,?,?,?,?)',['log-'.bin2hex(random_bytes(4)),'Entri Jadwal Lokal BAUSP','BERHASIL',"Jadwal {$vals[1]} pada {$room['kode']} ditambahkan ke jadwal pemblokir lokal (tanpa mengubah data induk SIAKAD).",date('c')]);
        }
        return $this->one('SELECT * FROM jadwal_akademik WHERE id=?',[$id]);
    }
    public function toggleSchedule(array $admin,string $id,?bool $aktif=null): array {
        $this->requireAdmin($admin);
        $j=$this->one('SELECT * FROM jadwal_akademik WHERE id=?',[$id]);
        if(!$j) throw new DomainException('Jadwal kuliah tidak ditemukan.');
        $this->run('UPDATE jadwal_akademik SET aktif=? WHERE id=?',[($aktif ?? !$j['aktif'])?1:0,$id]);
        return $this->one('SELECT * FROM jadwal_akademik WHERE id=?',[$id]);
    }
    public function deleteSchedule(array $admin,string $id): void {
        $this->requireAdmin($admin);
        if(!$this->one('SELECT id FROM jadwal_akademik WHERE id=?',[$id])) throw new DomainException('Jadwal kuliah tidak ditemukan.');
        $this->run('DELETE FROM jadwal_akademik WHERE id=?',[$id]);
    }
    public function simulateSiakad(array $admin): array {
        $this->requireAdmin($admin);
        $this->run('INSERT INTO log_sinkronisasi VALUES(?,?,?,?,?)',['log-'.bin2hex(random_bytes(4)),'SIAKAD UDINUS (Adaptor Bersyarat)','BERSYARAT','Pemeriksaan adaptor SIAKAD selesai: koneksi induk dinonaktifkan sesuai batasan prototipe. Tidak ada data induk SIAKAD yang diubah.',date('c')]);
        return $this->all('SELECT * FROM log_sinkronisasi ORDER BY waktu DESC');
    }
    public function report(array $f): array {
        $rooms=$this->searchRooms(['gedung'=>$f['gedung']??'','lantai'=>$f['lantai']??'']);
        $roomIds=array_column($rooms,'id');
        $start=!empty($f['tanggalMulai'])?strtotime($f['tanggalMulai'].'T00:00:00+07:00'):null;
        $end=!empty($f['tanggalSelesai'])?strtotime($f['tanggalSelesai'].'T23:59:00+07:00'):null;
        $inPeriod=function($row)use($start,$end){ return (!$start||!$end) || ($start<strtotime($row['selesai']) && $end>strtotime($row['mulai'])); };
        $apps=array_values(array_filter($this->all('SELECT * FROM pengajuan'),fn($p)=>in_array($p['ruangan_id'],$roomIds,true)&&$inPeriod($p)));
        $ringkasan=[];
        foreach(['DRAF','MENUNGGU','DISETUJUI','DITOLAK','DIBATALKAN'] as $s) $ringkasan[$s]=count(array_filter($apps,fn($p)=>$p['status']===$s));
        $rekap=[];
        foreach($rooms as $r){
            $list=array_values(array_filter($apps,fn($p)=>$p['ruangan_id']===$r['id']));
            $ok=array_values(array_filter($list,fn($p)=>$p['status']==='DISETUJUI'));
            $jam=0; foreach($ok as $p) $jam+=(strtotime($p['selesai'])-strtotime($p['mulai']))/3600;
            $jadwal=count(array_filter($this->all('SELECT * FROM jadwal_akademik WHERE aktif=1 AND ruangan_id=?',[$r['id']]),$inPeriod));
            $rekap[]=['ruanganId'=>$r['id'],'kode'=>$r['kode'],'nama'=>$r['nama'],'gedung'=>$r['gedung'],'lantai'=>$r['lantai'],'jenis'=>$r['jenis'],'kapasitas'=>$r['kapasitas'],'aktif'=>$r['aktif'],
                'totalPengajuan'=>count($list),'disetujui'=>count($ok),
                'menunggu'=>count(array_filter($list,fn($p)=>$p['status']==='MENUNGGU')),
                'ditolak'=>count(array_filter($list,fn($p)=>$p['status']==='DITOLAK')),
                'dibatalkan'=>count(array_filter($list,fn($p)=>$p['status']==='DIBATALKAN')),
                'jadwalAkademikAktif'=>$jadwal,'totalJamDisetujui'=>round($jam,1)];
        }
        return ['totalPengajuan'=>count($apps),'ringkasanStatus'=>$ringkasan,'rekapRuangan'=>$rekap];
    }
    public function reportCsv(array $f): string {
        $rep=$this->report($f);
        $lines=['Kode,Nama,Gedung,Lantai,Jenis,Kapasitas,Total Pengajuan,Disetujui,Menunggu,Ditolak,Dibatalkan,Jadwal Akademik Aktif,Jam Disetujui'];
        foreach($rep['rekapRuangan'] as $r){
            $row=[$r['kode'],$r['nama'],$r['gedung'],$r['lantai'],$r['jenis'],$r['kapasitas'],$r['totalPengajuan'],$r['disetujui'],$r['menunggu'],$r['ditolak'],$r['dibatalkan'],$r['jadwalAkademikAktif'],$r['totalJamDisetujui']];
            $lines[]=implode(',',array_map(fn($v)=>'"'.str_replace('"','""',(string)$v).'"',$row));
        }
        return implode("\n",$lines)."\n";
    }
    public static function samplePdf(string $judul,string $pemohon,string $ruang): string {
        $safe=fn($s)=>substr(str_replace(['(',')','\\'],'',$s),0,80);
        $lines=['SURAT PERMOHONAN PEMINJAMAN RUANGAN','(Contoh Data Uji Prototipe SIPERU)','','Pemohon: '.$safe($pemohon),'Ruangan: '.$safe($ruang),'Kegiatan: '.$safe($judul),'','Surat ini adalah contoh lampiran data uji dan bukan dokumen resmi.'];
        $stream="BT /F1 13 Tf 56 780 Td 18 TL\n";
        foreach($lines as $l) $stream.='('.$safe($l).") Tj T*\n";
        $stream.="ET";
        $objs=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            "<< /Length ".strlen($stream)." >>\nstream\n$stream\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $pdf="%PDF-1.4\n"; $offsets=[];
        foreach($objs as $i=>$o){ $offsets[]=strlen($pdf); $pdf.=($i+1)." 0 obj\n$o\nendobj\n"; }
        $xref=strlen($pdf); $n=count($objs)+1;
        $pdf.="xref\n0 $n\n0000000000 65535 f \n";
        foreach($offsets as $off) $pdf.=sprintf("%010d 00000 n \n",$off);
        $pdf.="trailer\n<< /Size $n /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }
}
