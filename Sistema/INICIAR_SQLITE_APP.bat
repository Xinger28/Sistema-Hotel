@echo off
setlocal
title Sistema Hotel (SQLite) - Servidor Portable
cd /d "%~dp0"
set "APP_DIR=%CD%"

:: Crear carpeta temporal de sesiones si no existe (evita depender de D:\XAMPP\tmp)
if not exist "%APP_DIR%\tmp" mkdir "%APP_DIR%\tmp"

:: Buscar php.exe: primero en la carpeta portable \php\, luego XAMPP o PATH
set "USE_PORTABLE_PHP=0"
set "PHP_EXE=%APP_DIR%\php\php.exe"
if exist "%PHP_EXE%" (
    set "USE_PORTABLE_PHP=1"
    goto check_port
)
set "PHP_EXE=D:\XAMPP\php\php.exe"
if exist "%PHP_EXE%" goto check_port
set "PHP_EXE=C:\xampp\php\php.exe"
if exist "%PHP_EXE%" goto check_port
set "PHP_EXE=php"

:check_port
:: Verificar si el puerto 8080 ya esta escuchando
netstat -ano | findstr /R "0\.0\.0\.0:8080 127\.0\.0\.1:8080" | findstr /I "LISTENING" >nul
if %errorlevel%==0 goto open_app

echo Iniciando servidor web integrado PHP + SQLite en puerto 8080...
if "%USE_PORTABLE_PHP%"=="1" (
    powershell -NoProfile -Command "Start-Process -FilePath $env:PHP_EXE -ArgumentList @('-S','0.0.0.0:8080','-d','extension_dir=php\ext','-d','session.save_path=tmp','router.php') -WorkingDirectory $env:APP_DIR -WindowStyle Hidden"
) else (
    powershell -NoProfile -Command "Start-Process -FilePath $env:PHP_EXE -ArgumentList @('-S','0.0.0.0:8080','-d','session.save_path=tmp','router.php') -WorkingDirectory $env:APP_DIR -WindowStyle Hidden"
)

:: Esperar hasta 5 segundos a que el puerto 8080 responda
for /L %%i in (1,1,5) do (
    ping -n 2 127.0.0.1 >nul
    netstat -ano | findstr /R "0\.0\.0\.0:8080 127\.0\.0\.1:8080" | findstr /I "LISTENING" >nul && goto open_app
)

:open_app
:: Abrir en modo App (sin barra de direcciones) si Edge o Chrome estan disponibles
set "EDGE=%ProgramFiles(x86)%\Microsoft\Edge\Application\msedge.exe"
if not exist "%EDGE%" set "EDGE=%ProgramFiles%\Microsoft\Edge\Application\msedge.exe"
set "CHROME=%ProgramFiles%\Google\Chrome\Application\chrome.exe"

if exist "%EDGE%" (
    start "" "%EDGE%" --app=http://localhost:8080/login.php
) else if exist "%CHROME%" (
    start "" "%CHROME%" --app=http://localhost:8080/login.php
) else (
    start "" "http://localhost:8080/login.php"
)

endlocal
