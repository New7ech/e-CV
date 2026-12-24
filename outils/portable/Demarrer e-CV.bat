@echo off
setlocal
title e-CV
set "RACINE=%~dp0"
set "PHP=%RACINE%php\php.exe"
set "PHPRC=%RACINE%php"
set "PHP_INI_SCAN_DIR="
set "DONNEES=%RACINE%donnees"
set "PORT=8010"

if not exist "%PHP%" (
  echo Fichiers manquants. Extrayez TOUT le fichier zip dans un dossier, par exemple C:\e-CV,
  echo puis relancez "Demarrer e-CV" depuis ce dossier.
  pause
  exit /b 1
)

rem Deja demarre ? On ouvre seulement la page.
curl.exe -s -o nul --max-time 3 http://127.0.0.1:%PORT%/up && goto ouvrir

for %%D in (app\public app\private fonts logs framework\views framework\sessions framework\cache\data) do if not exist "%DONNEES%\storage\%%D" mkdir "%DONNEES%\storage\%%D"
if not exist "%DONNEES%\ecv.sqlite" type nul > "%DONNEES%\ecv.sqlite"
if not exist "%DONNEES%\cle.txt" "%PHP%" -r "file_put_contents($argv[1], 'base64:'.base64_encode(random_bytes(32)));" "%DONNEES%\cle.txt"
set /p APP_KEY=<"%DONNEES%\cle.txt"
set "DB_DATABASE=%DONNEES%\ecv.sqlite"
set "LARAVEL_STORAGE_PATH=%DONNEES%\storage"

rem Les photos : public\storage mene a donnees\storage\app\public.
if exist "%RACINE%app\public\storage" rmdir "%RACINE%app\public\storage"
mklink /J "%RACINE%app\public\storage" "%DONNEES%\storage\app\public" >nul

cd /d "%RACINE%app"
echo Preparation de e-CV...
"%PHP%" artisan migrate --force > "%DONNEES%\demarrage.txt" 2>&1
if errorlevel 1 (
  echo e-CV n'a pas pu demarrer. Envoyez cette fenetre et le fichier donnees\demarrage.txt a Techne.
  type "%DONNEES%\demarrage.txt"
  pause
  exit /b 1
)

if not exist "%DONNEES%\admin.txt" (
  echo.
  echo Premier demarrage : creez le compte administrateur.
  echo Le mot de passe ne s'affiche pas pendant la frappe, c'est normal.
  "%PHP%" artisan ecv:admin
  if errorlevel 1 (
    echo Le compte n'a pas ete cree. Relancez "Demarrer e-CV".
    pause
    exit /b 1
  )
  echo fait> "%DONNEES%\admin.txt"
)

cd /d "%RACINE%app\public"
start "e-CV - ne pas fermer" /min "%PHP%" -S 127.0.0.1:%PORT% -t . ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
for /l %%i in (1,1,20) do (
  curl.exe -s -o nul --max-time 3 http://127.0.0.1:%PORT%/up && goto ouvrir
  ping -n 2 127.0.0.1 >nul
)
echo e-CV ne repond pas. Fermez la fenetre "e-CV - ne pas fermer" et recommencez.
pause
exit /b 1

:ouvrir
if not defined ECV_SANS_NAVIGATEUR start "" http://127.0.0.1:%PORT%/connexion
exit /b 0
