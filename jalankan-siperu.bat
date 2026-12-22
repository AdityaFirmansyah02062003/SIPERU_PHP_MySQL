@echo off
setlocal
cd /d "%~dp0"
title SIPERU PHP - localhost:8000

where php >nul 2>nul
if errorlevel 1 (
  echo PHP belum terpasang atau belum masuk PATH di laptop ini.
  echo.
  echo Pasang PHP 8.2 atau lebih baru dulu, lalu tutup dan buka lagi file ini.
  echo Pilihan paling gampang di Windows: pasang XAMPP, lalu tambahkan folder php XAMPP ke PATH.
  echo Setelah itu cek di terminal: php -v
  echo.
  pause
  exit /b 1
)

php -m | findstr /I /C:"pdo_sqlite" >nul
if errorlevel 1 (
  echo PHP ketemu, tapi ekstensi pdo_sqlite belum aktif.
  echo Aktifkan extension=pdo_sqlite di file php.ini, lalu jalankan file ini lagi.
  echo.
  pause
  exit /b 1
)

echo SIPERU PHP jalan di http://localhost:8000
echo Jendela ini jangan ditutup selama aplikasinya dipakai.
echo Tekan Ctrl+C untuk berhenti.
echo.
start "" http://localhost:8000
php -S localhost:8000 -t public
pause
