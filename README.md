# SIPERU PHP

Versi PHP murni terstruktur dari SIPERU UDINUS, setara tampilan dan perilaku dengan ZIP Google AI Studio kemarin (React/TypeScript), hanya bahasanya diganti PHP. Ini bukan Laravel. Stack final tim tetap PHP Laravel dengan MySQL atau MariaDB.

Tambahan yang disetujui dari celah kemarin: menu Tiket Helpdesk Masuk di admin. Tiket dari Helpdesk BAUSP peminjam tampil di admin, bisa dibalas, dan balasan tampil kembali ke peminjam.

## Menjalankan di Windows VS Code

Syarat: PHP 8.2 atau lebih baru dengan ekstensi PDO SQLite aktif. Cek dengan `php -v` dan `php -m`.

Cara paling gampang: ekstrak ZIP, lalu klik dua kali `jalankan-siperu.bat` di folder SIPERU_PHP. File itu mengecek PHP dan pdo_sqlite, membuka http://localhost:8000, lalu menjalankan servernya. Jendela hitamnya jangan ditutup selama aplikasi dipakai. Bila PHP belum terpasang atau belum masuk PATH, file itu berhenti dan menampilkan petunjuknya, bukan error mentah.

Cara manual lewat VS Code:

1. Ekstrak ZIP, buka folder SIPERU_PHP di VS Code.
2. Buka terminal VS Code di folder itu.
3. Jalankan server bawaan PHP:

   php -S localhost:8000 -t public

4. Buka http://localhost:8000 di browser.
5. Terminal jangan ditutup selama aplikasi dipakai.

Basis data SQLite dibuat otomatis di data/siperu.sqlite dari data/seed.json, yaitu data uji yang sama dengan data/siperu-db.json versi Google AI Studio. Hapus file data/siperu.sqlite bila ingin mengulang dari data awal.

## Akun uji

- Peminjam: A12.2023.07105 / udinus2026 (Muhammad Zaydan Har A)
- Peminjam: A11.2023.14890 / udinus2026 (Nadia Kusuma Wardani)
- Admin Ruangan: 0612048901 / bausp2026 (Drs. Hendro Wijanarko, M.Kom.)

## Tes

Jalankan tes otomatis PHP:

php tests/run.php

63 tes mencakup login dua peran dan pesan peran salah, filter ruangan gedung/lantai/jenis/kapasitas/fasilitas/aktif, detail ruangan, cek konflik dan kalender antrean MENUNGGU, draf edit/kirim/hapus dan kepemilikan, lampiran wajib beserta validasi format dan batas MB, contoh surat PDF, pengajuan tahap 1-3, setujui/tolak dan audit, notifikasi keputusan dan tandai dibaca, batalkan termasuk DISETUJUI mengikuti kebijakan, pengaturan jeda wajib dan batas lampiran yang berpengaruh, kelola ruangan dan validasi kode, jadwal kuliah tambah/ubah/hapus dan log SIAKAD, dasbor, laporan filter dan CSV, serta tiket helpdesk masuk ke admin dan balasan tampil ke user.

## Struktur

- public/index.php - router dan semua layar peminjam dan admin urut sidebar
- public/assets/ - gambar aset yang sama dengan versi Google AI Studio
- src/Siperu.php - logika inti dan PDO SQLite
- data/seed.json - data uji acuan ZIP kemarin
- data/uploads/ - berkas lampiran yang diunggah dan contoh surat data uji
- tests/run.php - tes otomatis PHP
- jalankan-siperu.bat - launcher Windows sekali klik

## Catatan migrasi MySQL dan Laravel

Skema tabel sudah relasional: pengguna, ruangan, jadwal_akademik, pengajuan, keputusan, notifikasi, tiket_helpdesk, balasan_helpdesk, pengaturan, log_sinkronisasi. Untuk MySQL, ganti DSN PDO di src/Siperu.php menjadi mysql:host=localhost;dbname=siperu;charset=utf8mb4 dan sesuaikan sintaks CREATE TABLE. Untuk Laravel, tabel-tabel ini menjadi migrasi, logika di src/Siperu.php menjadi model dan service, dan layar di public/index.php menjadi Blade dengan Livewire atau Inertia.

## Perbedaan dari versi Google AI Studio

- Bahasa dan runtime: PHP murni server-rendered, bukan React/TypeScript dan Node.js. Interaksi formulir bertahap memakai muat ulang halaman, bukan SPA.
- Basis data: SQLite lokal, bukan file JSON.
- Tambahan: Tiket Helpdesk Masuk di admin beserta balasan, sesuai celah yang dicatat kemarin. Jadwal kuliah di PHP juga bisa dihapus, di AI Studio hanya tambah dan aktif/nonaktif.
- Tampilan mengikuti warna navy UDINUS, sidebar gelap, header breadcrumb, banner data uji, kartu, tabel, dan badge status AI Studio, tetapi ikon Lucide diganti teks dan transisi SPA tidak ada karena muat ulang halaman.
- Selain itu nama layar, urutan sidebar, data uji, akun uji, status, dan aturan bisnis dipertahankan sama.
