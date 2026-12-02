@echo off
title MSA AI FILM STUDIO - Server
cd /d "%~dp0"

where php >nul 2>nul
if errorlevel 1 (
    echo [GAGAL] PHP tidak ditemukan. Jalankan install.bat atau lihat INSTALLATION.md.
    pause & exit /b 1
)
if not exist ".env" (
    echo [GAGAL] File .env belum ada. Jalankan install.bat terlebih dahulu.
    pause & exit /b 1
)

set PORT=8080
echo ==========================================
echo   MSA AI FILM STUDIO berjalan di:
echo   http://127.0.0.1:%PORT%
echo   Tutup jendela ini untuk menghentikan server.
echo ==========================================
start "" http://127.0.0.1:%PORT%
php -d upload_max_filesize=512M -d post_max_size=520M -d max_execution_time=300 -S 127.0.0.1:%PORT% -t public public\index.php
pause
