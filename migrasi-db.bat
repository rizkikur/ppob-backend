@echo off
setlocal
cd /d "%~dp0"

echo ========================================
echo   FillBill - Migrasi Database Laravel
echo ========================================
echo.

echo Membersihkan cache konfigurasi...
C:\Users\R\scoop\shims\php.exe artisan config:clear
echo.

if "%~1"=="" (
    echo Menjalankan semua migrasi yang tertunda...
    C:\Users\R\scoop\shims\php.exe artisan migrate
) else (
    echo Menjalankan migrasi dengan argumen: %*
    C:\Users\R\scoop\shims\php.exe artisan migrate %*
)

echo.
if %ERRORLEVEL% NEQ 0 (
    echo [GAGAL] Migrasi berhenti dengan kode error %ERRORLEVEL%.
) else (
    echo [SELESAI] Migrasi berhasil dijalankan.
)
pause
