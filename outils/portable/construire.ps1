# Construit la version portable d'e-CV : dist\e-CV-portable.zip
#   powershell -ExecutionPolicy Bypass -File outils\portable\construire.ps1
param([string]$Php = 'C:\xampp\php')
$ErrorActionPreference = 'Stop'
$projet = (Resolve-Path "$PSScriptRoot\..\..").Path
$cible = "$projet\dist\e-CV"
$zip = "$projet\dist\e-CV-portable.zip"
if (Test-Path $cible) { throw "Le dossier $cible existe. Supprimez-le, puis relancez." }
New-Item -ItemType Directory -Force "$cible\app", "$cible\php\ext" | Out-Null

# Le code, sans .env, base, photos, journaux ni tests : rien de personnel ne part.
foreach ($d in 'app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'vendor') {
    robocopy "$projet\$d" "$cible\app\$d" /E /XJ /MT:16 /NFL /NDL /NJH /NJS /NP /XF *.sqlite hot /XD "$projet\public\storage" "$projet\vendor\laravel\pint" | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Copie de $d impossible" }
}
Copy-Item "$projet\artisan", "$projet\composer.json", "$projet\composer.lock" "$cible\app"
Copy-Item "$PSScriptRoot\env.portable" "$cible\app\.env"

# PHP, ses extensions et les bibliothèques Microsoft dont il a besoin.
Copy-Item "$Php\php.exe", "$Php\*.dll" "$cible\php"
foreach ($e in 'curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'exif', 'opcache', 'openssl', 'pdo_sqlite', 'sqlite3', 'zip') { Copy-Item "$Php\ext\php_$e.dll" "$cible\php\ext" }
foreach ($d in 'vcruntime140', 'vcruntime140_1', 'msvcp140') { Copy-Item "$env:SystemRoot\System32\$d.dll" "$cible\php" }
Copy-Item "$PSScriptRoot\php.ini" "$cible\php"
Copy-Item "$PSScriptRoot\Demarrer e-CV.bat", "$PSScriptRoot\LISEZ-MOI.txt" $cible

& "$env:SystemRoot\System32\tar.exe" -a -c -f $zip -C $cible .
if ($LASTEXITCODE) { throw 'Création du zip impossible' }
Get-Item $zip | Select-Object FullName, @{ n = 'Mo'; e = { [math]::Round($_.Length / 1MB) } }
