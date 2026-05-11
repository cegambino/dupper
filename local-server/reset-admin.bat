@echo off
setlocal EnableExtensions
cd /d "%~dp0.."

where php >nul 2>&1
if errorlevel 1 (
  echo [Fehler] PHP wurde nicht gefunden. Bitte PHP installieren und in den PATH aufnehmen.
  pause
  exit /b 1
)

php scripts/reset-admin-auth.php
if errorlevel 1 pause
endlocal
