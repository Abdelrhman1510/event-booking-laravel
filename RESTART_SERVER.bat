@echo off
REM Clear all Laravel caches
echo Clearing Laravel caches...
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan view:clear

echo.
echo ===================================
echo All caches cleared!
echo ===================================
echo.
echo Now starting the development server...
echo.
echo Visit: http://localhost:8000
echo Press Ctrl+C to stop the server
echo.

php artisan serve
