@echo off
REM Menjalankan Pencatat Keuangan secara lokal (butuh PHP di PATH).
REM Backend: http://localhost:8000  -  Frontend: http://localhost:8080
cd /d "%~dp0"
where php >nul 2>nul || (echo PHP tidak ditemukan. Tambahkan folder PHP ke PATH. & pause & exit /b 1)
start "Backend - Pencatat Keuangan" php -S localhost:8000 -t backend
start "Frontend - Pencatat Keuangan" php -S localhost:8080 -t frontend
timeout /t 2 /nobreak >nul
start "" http://localhost:8080
echo Aplikasi berjalan di http://localhost:8080 - tutup kedua jendela server untuk berhenti.
