# Hook PostFileSave: ejecuta las pruebas de la API al guardar un controlador API o routes/api.php.
# Recibe por stdin el JSON de la sesión; de ahí se toma la ruta del archivo guardado (solo para el registro).
# Siempre sale con código 0: informa del resultado sin bloquear el editor.
# Cada disparo queda anotado en storage/logs/kiro-hooks.log (ignorado por git) con el resumen de PHPUnit.
$ErrorActionPreference = 'Continue'
$marca = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
$entrada = [Console]::In.ReadToEnd()
$ruta = $null
if ($entrada -match '"(?:file_path|filePath|path)"\s*:\s*"((?:[^"\\]|\\.)+)"') {
    $ruta = $Matches[1] -replace '\\\\', '\'
}
Set-Location (Join-Path $PSScriptRoot '..\..')
Write-Output "[$marca] php artisan test --filter=Api (archivo guardado: $ruta)"
$salida = & php artisan test --compact --filter=Api 2>&1 | Out-String
Write-Output $salida
$lineas = $salida.Trim() -split "`r?`n"
$resumen = $lineas | Where-Object { $_ -match '"result"|Tests:' } | Select-Object -Last 1
if (-not $resumen) {
    $resumen = $lineas | Select-Object -Last 1
}
if ($resumen.Length -gt 400) {
    $resumen = $resumen.Substring(0, 400) + '...'
}
Add-Content -LiteralPath 'storage\logs\kiro-hooks.log' -Encoding utf8 -Value "[$marca] tests-api-al-guardar archivo=$ruta $resumen"
exit 0
