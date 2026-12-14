# Registra (o actualiza) una tarea del Programador de Windows que ejecuta
# `php artisan schedule:run` cada minuto. Laravel dispara alertas:notificar
# a la hora configurada (ALERT_SCHEDULE_HOUR, America/Bogota).
#
# Uso (PowerShell como Administrador recomendado):
#   Set-ExecutionPolicy -Scope Process Bypass
#   .\scripts\register-alertas-scheduler.ps1
#   .\scripts\register-alertas-scheduler.ps1 -PhpPath "C:\xampp\php\php.exe"
#   .\scripts\register-alertas-scheduler.ps1 -Unregister

[CmdletBinding()]
param(
    [string]$TaskName = "InventarioInduma-LaravelSchedule",
    [string]$ProjectRoot = "",
    [string]$PhpPath = "",
    [switch]$Unregister
)

$ErrorActionPreference = "Stop"

if ([string]::IsNullOrWhiteSpace($ProjectRoot)) {
    $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot "..")).Path
}

$Artisan = Join-Path $ProjectRoot "artisan"
if (-not (Test-Path -LiteralPath $Artisan)) {
    throw "No se encontro artisan en: $ProjectRoot"
}

if ($Unregister) {
    schtasks /Delete /TN $TaskName /F 2>$null | Out-Null
    Write-Host "Tarea eliminada (si existia): $TaskName"
    exit 0
}

if ([string]::IsNullOrWhiteSpace($PhpPath)) {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) {
        $PhpPath = $cmd.Source
    }
}

if ([string]::IsNullOrWhiteSpace($PhpPath) -or -not (Test-Path -LiteralPath $PhpPath)) {
    $candidates = @(
        "C:\xampp\php\php.exe",
        "C:\php\php.exe",
        "C:\Program Files\PHP\php.exe"
    )
    foreach ($c in $candidates) {
        if (Test-Path -LiteralPath $c) {
            $PhpPath = $c
            break
        }
    }
}

if ([string]::IsNullOrWhiteSpace($PhpPath) -or -not (Test-Path -LiteralPath $PhpPath)) {
    throw "No se encontro php.exe. Pase -PhpPath con la ruta completa."
}

# schtasks requiere comillas escapadas cuando hay espacios (OneDrive - INDUMA).
$tr = "`"$PhpPath`" `"$Artisan`" schedule:run"
$st = "`"$ProjectRoot`""

Write-Host "Proyecto : $ProjectRoot"
Write-Host "PHP      : $PhpPath"
Write-Host "Tarea    : $TaskName"
Write-Host "Comando  : $tr"

schtasks /Create /F /TN $TaskName /SC MINUTE /MO 1 /RL LIMITED /RU "SYSTEM" /TR $tr /ST 00:00

# /ST es obligatorio en algunas ediciones; la repeticion cada minuto cubre el dia.
# Forzar directorio de trabajo no siempre esta disponible en schtasks /Create;
# artisan usa rutas absolutas via base_path(), asi que basta con paths absolutos.

Write-Host ""
Write-Host "OK. Verifique con:"
Write-Host "  schtasks /Query /TN $TaskName /V /FO LIST"
Write-Host "  php artisan schedule:list"
Write-Host "  php artisan alertas:notificar --dry-run"
Write-Host ""
Write-Host "En /alertas (admin) vera la ultima ejecucion exitosa tras el primer schedule:run diario."
