@echo off
cd /d %~dp0

if not exist .env (
  copy .env.example .env >nul
)

php artisan key:generate --force >nul

if exist public\hot (
  del /f /q public\hot
)

echo.
echo Starting Docify on http://127.0.0.1:8080
echo Keep this window open while using the website.
echo.
php artisan serve --host=127.0.0.1 --port=8080
