@echo off
setlocal
title POS (Pay Overview for Sales) - dev server
cd /d "%~dp0"

where php >nul 2>nul
if errorlevel 1 (
    if exist "F:\xampp\php\php.exe" (
        set "PATH=F:\xampp\php;%PATH%"
    ) else (
        echo [x] PHP was not found. Install PHP 8.2+ or XAMPP first.
        pause
        exit /b 1
    )
)

php -r "try { new PDO('mysql:host=127.0.0.1;port=3306', 'root', ''); exit(0); } catch (Throwable $e) { exit(1); }"
if errorlevel 1 (
    echo [!] MySQL is not running on 127.0.0.1:3306. Trying to start XAMPP MySQL...
    if exist "F:\xampp\mysql_start.bat" (
        start "XAMPP MySQL" /min cmd /c "F:\xampp\mysql_start.bat"
        timeout /t 8 /nobreak >nul
    )
)

if not exist "vendor\autoload.php" call composer install --no-interaction
if not exist "node_modules" call npm install
if not exist "public\build\manifest.json" call npm run build

php artisan migrate --force
php artisan db:seed --force

echo.
echo  Portal:  http://127.0.0.1:8110/login
echo  Admin:   http://127.0.0.1:8110/ADMIN_PATH  (see ADMIN_PATH in .env)
echo.
start "" "http://127.0.0.1:8110/login"
php artisan serve --host=127.0.0.1 --port=8110
