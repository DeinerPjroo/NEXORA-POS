@echo off
setlocal
cd /d "%~dp0..\backend"
set "FRONTEND_URL=http://127.0.0.1:5174"
set "NEXORA_PHP=php"
if exist "%~dp0..\..\..\php\php.exe" set "NEXORA_PHP=%~dp0..\..\..\php\php.exe"
powershell.exe -NoProfile -File "%~dp0nexora-database.ps1" start
if errorlevel 1 exit /b 1
"%NEXORA_PHP%" "%~dp0nexora-database.php" status
if errorlevel 1 exit /b 1
node "%~dp0check-backend-server.mjs"
set "NEXORA_BACKEND_CHECK=%ERRORLEVEL%"
if "%NEXORA_BACKEND_CHECK%"=="2" goto start_backend
if not "%NEXORA_BACKEND_CHECK%"=="0" exit /b 1
exit /b 0
:start_backend
"%NEXORA_PHP%" artisan serve --host=127.0.0.1 --port=8001
