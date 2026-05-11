@echo off
setlocal EnableExtensions
cd /d "%~dp0.."

where php >nul 2>&1
if errorlevel 1 (
  echo [Fehler] PHP wurde nicht gefunden. Bitte PHP installieren und in den PATH aufnehmen.
  echo         Download: https://windows.php.net/download/
  pause
  exit /b 1
)

set "PORT=8080"
set "HOST=127.0.0.1"

echo.
echo  Kristian Dupper — lokaler Server
echo  Document Root: %CD%
echo  URL:           http://%HOST%:%PORT%/
echo  Composer:      %~dp0 (bei Bedarf: cd /d "%~dp0" ^&^& composer install)
echo.
echo  Beenden: Strg+C
echo.

php -S %HOST%:%PORT% -t .

endlocal
