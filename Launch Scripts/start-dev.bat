@echo off
setlocal

title Development Environment

REM Development root directory - the location of this script
set "DEV=%~dp0"

REM PostgreSQL paths
set "PG_BIN=%DEV%postgresql\bin"
set "PG_DATA=%DEV%postgresql\data"
set "PG_LOG=%DEV%postgresql\postgresql.log"

echo ========================================
echo     Starting Development Environment
echo ========================================
echo.
echo Development directory: "%DEV%"
echo.

REM Check required files
if not exist "%PG_BIN%\pg_ctl.exe" (
    echo ERROR: pg_ctl.exe was not found.
    echo Please check the postgresql\bin directory.
    pause
    exit /b 1
)

if not exist "%PG_BIN%\psql.exe" (
    echo ERROR: psql.exe was not found.
    pause
    exit /b 1
)

if not exist "%PG_DATA%\PG_VERSION" (
    echo ERROR: The PostgreSQL data directory has not been initialized.
    echo Please run the initialization script first.
    pause
    exit /b 1
)

REM Check whether PostgreSQL is already running
"%PG_BIN%\pg_ctl.exe" -D "%PG_DATA%" status >nul 2>&1

if errorlevel 1 (
    echo Starting PostgreSQL...
    "%PG_BIN%\pg_ctl.exe" -D "%PG_DATA%" -l "%PG_LOG%" start

    if errorlevel 1 (
        echo.
        echo ERROR: Failed to start PostgreSQL.
        echo Check the postgresql.log file for details.
        pause
        exit /b 1
    )
) else (
    echo PostgreSQL is already running.
)

echo.
echo Connecting to the database...
echo.

REM Use UTF-8 console encoding -- was 65001 before 1250
chcp 1250 >nul
REM Use English messages
REM set "LC_MESSAGES=C"
REM set "PGCLIENTENCODING=UTF8"

REM Connect to the local database
"%PG_BIN%\psql.exe" -h localhost -p 5432 -U postgres -d postgres

echo.
echo Database session ended.
pause

endlocal
