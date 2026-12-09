# Hook PostFileSave: formatea con Pint el PHP guardado en app/, routes/ o database/.
# Recibe por stdin el JSON de la sesión; de ahí se toma la ruta del archivo guardado.
# Siempre sale con código 0 para no bloquear el editor.

$ErrorActionPreference = 'Continue'
$marca = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
$entrada = [Console]::In.ReadToEnd()

$ruta = $null
if ($entrada -match '"(?:file_path|filePath|path)"\s*:\s*"((?:[^"\\]|\\.)+)"') {
    $ruta = $Matches[1] -replace '\\\\', '\'
}

Set-Location (Join-Path $PSScriptRoot '..\..')

if ($ruta -and (Test-Path -LiteralPath $ruta -PathType Leaf)) {
    Write-Output "[$marca] Pint --dirty sobre: $ruta"
    & vendor\bin\pint.bat --dirty --format agent $ruta
} else {
    Write-Output "[$marca] No se pudo leer la ruta del archivo. Pint --dirty sobre los archivos modificados."
    & vendor\bin\pint.bat --dirty --format agent
}

exit 0
