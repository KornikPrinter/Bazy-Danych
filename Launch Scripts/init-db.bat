@echo off
setlocal

set "DEV=%~dp0"
set "PG_BIN=%DEV%postgresql\bin"
set "PG_DATA=%DEV%postgresql\data"

echo Initializing PostgreSQL...
echo Data directory: "%PG_DATA%"
echo.

if not exist "%PG_BIN%\initdb.exe" (
    echo ERROR: initdb.exe was not found.
    pause
    exit /b 1
)

if not exist "%PG_DATA%\" (
    mkdir "%PG_DATA%"
)

if exist "%PG_DATA%\PG_VERSION" (
    echo The data directory is already initialized.
    pause
    exit /b 1
)

"%PG_BIN%\initdb.exe" -D "%PG_DATA%" -U postgres -E UTF8 -A trust

if errorlevel 1 (
    echo.
    echo ERROR: PostgreSQL initialization failed.
    pause
    exit /b 1
)

echo.
echo PostgreSQL initialization completed successfully!
pause
endlocal
