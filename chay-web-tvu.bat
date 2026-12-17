@echo off
cd /d "%~dp0"
if not exist "src\assets" mkdir "src\assets"

echo [1/4] Copying TVU logo and campus images into src\assets\...
if exist "C:\Users\84393\.gemini\antigravity\brain\046d8a16-4e80-4c54-96ae-dec3a40e5b62\.user_uploaded\media_1796483463800_62d5989a.jpg" (
    copy /Y "C:\Users\84393\.gemini\antigravity\brain\046d8a16-4e80-4c54-96ae-dec3a40e5b62\.user_uploaded\media_1796483463800_62d5989a.jpg" "src\assets\tvu-logo.jpg" >nul
)
if exist "C:\Users\84393\.gemini\antigravity\brain\046d8a16-4e80-4c54-96ae-dec3a40e5b62\tvu_campus_hero_1796482655587.jpg" (
    copy /Y "C:\Users\84393\.gemini\antigravity\brain\046d8a16-4e80-4c54-96ae-dec3a40e5b62\tvu_campus_hero_1796482655587.jpg" "src\assets\tvu-campus-hero.jpg" >nul
)
if exist "C:\Users\84393\.gemini\antigravity\brain\046d8a16-4e80-4c54-96ae-dec3a40e5b62\tvu_green_walkway_1796482667070.jpg" (
    copy /Y "C:\Users\84393\.gemini\antigravity\brain\046d8a16-4e80-4c54-96ae-dec3a40e5b62\tvu_green_walkway_1796482667070.jpg" "src\assets\tvu-green-walkway.jpg" >nul
)

echo [2/4] Removing old Docker containers and image...
docker compose down --rmi local --remove-orphans

echo [3/4] Rebuilding Docker image cleanly (no cache)...
set "DOCKER_BUILDKIT=0"
docker compose build --no-cache
if %ERRORLEVEL% EQU 0 (
    docker compose up -d --force-recreate
)
if %ERRORLEVEL% EQU 0 (
    echo [4/4] Docker is running! Opening http://localhost:8081/login.php ...
    start "" "http://localhost:8081/login.php"
    echo Done! Press Ctrl+F5 in browser if cached.
    exit /b 0
)

echo.
echo [!] Docker build/start failed. Trying XAMPP PHP built-in server on port 8088...
if exist "C:\xampp\php\php.exe" (
    echo Opening http://127.0.0.1:8088/login.php ...
    start "" "http://127.0.0.1:8088/login.php"
    "C:\xampp\php\php.exe" -S 127.0.0.1:8088 -t src
    pause
    exit /b 0
)

echo [!] Neither Docker nor C:\xampp\php\php.exe succeeded.
echo Please check the error above and screenshot this window.
pause
