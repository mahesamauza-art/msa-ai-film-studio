@echo off
setlocal EnableDelayedExpansion
title MSA AI FILM STUDIO - Instalasi
cd /d "%~dp0"

echo ==========================================
echo   MSA AI FILM STUDIO - Instalasi Windows
echo ==========================================
echo.

where php >nul 2>nul
if errorlevel 1 (
    echo [GAGAL] PHP belum terpasang atau belum ada di PATH.
    echo Pasang dengan perintah:  winget install PHP.PHP.8.3
    echo Lalu tutup dan buka lagi jendela ini. Lihat INSTALLATION.md.
    pause & exit /b 1
)

rem --- Pastikan php.ini ada dan ekstensi penting aktif ---
for /f "delims=" %%i in ('where php') do ( set "PHPEXE=%%i" & goto :gotphp )
:gotphp
for %%i in ("%PHPEXE%") do set "PHPDIR=%%~dpi"
if not exist "%PHPDIR%php.ini" (
    if exist "%PHPDIR%php.ini-development" (
        echo Membuat php.ini dari php.ini-development ...
        copy "%PHPDIR%php.ini-development" "%PHPDIR%php.ini" >nul
    )
)
if exist "%PHPDIR%php.ini" (
    powershell -NoProfile -Command ^
      "$f='%PHPDIR%php.ini'; $c=Get-Content $f -Raw; foreach($e in 'curl','fileinfo','gd','mbstring','openssl','pdo_mysql','zip'){ $c=$c -replace (';extension='+$e+'\r?\n'),('extension='+$e+\"`r`n\") }; $c=$c -replace ';extension_dir = \"ext\"','extension_dir = \"ext\"'; $c=$c -replace 'upload_max_filesize = \d+M','upload_max_filesize = 512M'; $c=$c -replace 'post_max_size = \d+M','post_max_size = 520M'; Set-Content $f $c -NoNewline"
)

php -m | findstr /i "pdo_mysql" >nul
if errorlevel 1 (
    echo [GAGAL] Ekstensi pdo_mysql belum aktif. Buka %PHPDIR%php.ini dan aktifkan baris extension=pdo_mysql
    pause & exit /b 1
)
echo [OK] PHP siap.

php bin\install.php
echo.
echo Catatan: jika file .env baru saja dibuat, isi dulu lalu jalankan install.bat sekali lagi.
echo.
pause
