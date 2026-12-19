@echo off
title Detener Sistema Hotel (SQLite)
taskkill /IM php.exe /F >nul 2>&1
if %errorlevel%==0 (
    echo Servidor PHP detenido correctamente.
) else (
    echo No habia servidor PHP en ejecucion.
)
pause
