@echo off
REM ===========================================================================
REM  Hotel Booking - automatic backup (database + guest photos -> zip)
REM  Uploads to Google Drive with rclone when the internet is up.
REM  Scheduled every 2 hours by Windows Task Scheduler - see docs\BACKUP.md
REM ===========================================================================
setlocal

REM Folder of the app (this script lives in <app>\scripts)
set "APP_DIR=%~dp0.."

REM Task Scheduler does not see Laragon's PATH, so find Laragon's php.exe ourselves.
REM Picks the last (newest) php-* folder. Set PHP_EXE by hand if you need a specific one.
set "PHP_EXE="
for /d %%D in ("C:\laragon\bin\php\php-*") do set "PHP_EXE=%%D\php.exe"
if not defined PHP_EXE set "PHP_EXE=php"

cd /d "%APP_DIR%" || exit /b 1
echo ==== %DATE% %TIME% ==== >> "storage\logs\backup.log"
"%PHP_EXE%" artisan backup:run >> "storage\logs\backup.log" 2>&1
exit /b %ERRORLEVEL%
