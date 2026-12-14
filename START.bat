@echo off
title InstaReach - Cold Email Engine (Port 9003)
color 0b

echo ========================================================
echo        STARTING INSTAREACH EMAIL AUTOMATION ENGINE
echo                ALL ENGINES ONE-CLICK LAUNCH
echo ========================================================
echo.

:: 1. Check and Start MySQL if not running
sc query MySQL >nul 2>&1
if %errorlevel% neq 0 (
    echo [1/4] Ensuring XAMPP MySQL is active...
    start "" /B "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini"
    timeout /t 2 /nobreak >nul
) else (
    echo [1/4] MySQL service is already active.
)

:: 2. Start Automation Scheduler (Crons: dispatch, sync, ramp)
echo [2/4] Starting Cron Scheduler Engine (Campaign Dispatch & Reply Sync)...
start "InstaReach Engine - Auto Sender & Sync" cmd /k "cd /d C:\xampp\htdocs\Email Outreach Automation && php artisan schedule:work"

:: 3. Start Background Queue Worker (for queued background jobs)
echo [3/4] Starting Background Queue Worker...
start "InstaReach Queue Worker" cmd /k "cd /d C:\xampp\htdocs\Email Outreach Automation && php artisan queue:work --tries=3"

:: 4. Start Web Server on Port 9003
echo [4/4] Starting Web Server on http://127.0.0.1:9003 ...
start "InstaReach Web Server (Port 9003)" cmd /k "cd /d C:\xampp\htdocs\Email Outreach Automation && php artisan serve --host=127.0.0.1 --port=9003"

:: 5. Open in Default Browser
timeout /t 2 /nobreak >nul
echo.
echo Launching Dashboard in browser...
start http://127.0.0.1:9003

echo.
echo ========================================================
echo   ALL ENGINES ARE LIVE!
echo   1. MySQL Database: Active
echo   2. Cron Scheduler: Dispatching every minute
echo   3. Queue Worker: Processing jobs
echo   4. Web Server: http://127.0.0.1:9003
echo.
echo   To stop everything safely, double-click "STOP.bat"
echo ========================================================
timeout /t 5
exit
