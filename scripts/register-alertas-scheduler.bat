@echo off
REM Wrapper para registrar la tarea del Programador de Windows.
REM Ejecutar como Administrador recomendado.
setlocal
cd /d "%~dp0"
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0register-alertas-scheduler.ps1" %*
exit /b %ERRORLEVEL%
