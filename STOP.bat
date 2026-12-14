@echo off
title Stopping InstaReach Email Automation Engine (Port 9003)...
color 0c

echo ========================================================
echo        STOPPING INSTAREACH EMAIL AUTOMATION ENGINE
echo ========================================================
echo.

echo [1/2] Closing Background CMD Windows...
taskkill /FI "WINDOWTITLE eq InstaReach Engine - Auto Sender & Sync*" /F >nul 2>&1
taskkill /FI "WINDOWTITLE eq InstaReach Queue Worker*" /F >nul 2>&1
taskkill /FI "WINDOWTITLE eq InstaReach Web Server*" /F >nul 2>&1

echo [2/2] Terminating PHP execution processes safely...
wmic process where "name='php.exe' and CommandLine like '%%9003%%'" call terminate >nul 2>&1
wmic process where "name='php.exe' and CommandLine like '%%schedule:work%%'" call terminate >nul 2>&1
wmic process where "name='php.exe' and CommandLine like '%%queue:work%%'" call terminate >nul 2>&1

echo.
echo ========================================================
echo   ALL ENGINES, QUEUES & WEB SERVERS ARE NOW STOPPED!
echo ========================================================
echo.
pause
exit
