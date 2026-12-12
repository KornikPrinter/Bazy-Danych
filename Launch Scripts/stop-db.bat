@echo off
setlocal

set "DEV=%~dp0"
set "PG_BIN=%DEV%postgresql\bin"
set "PG_DATA=%DEV%postgresql\data"

echo Stopping PostgreSQL...

"%PG_BIN%\pg_ctl.exe" -D "%PG_DATA%" stop

if errorlevel 1 (
    echo.
    echo WARNING: PostgreSQL could not be stopped or is not running.
    pause
    exit /b 1
)

echo.
echo PostgreSQL stopped successfully.
pause
endlocal
