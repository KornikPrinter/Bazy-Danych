@echo off
setlocal

title PHP Development Server

REM Development root directory
set "DEV=%~dp0"

REM PHP and website paths
set "PHP_EXE=%DEV%php\php.exe"
set "WEB_ROOT=%DEV%website"
set "HOST=0.0.0.0"
set "PORT=8000"

echo ========================================
echo     Starting PHP Development Server
echo ========================================
echo.

REM Check PHP executable
if not exist "%PHP_EXE%" (
    echo ERROR: php.exe was not found:
    echo "%PHP_EXE%"
    pause
    exit /b 1
)

echo Website path: "%WEB_ROOT%"
echo URL: http://%HOST%:%PORT%
echo.
echo Press Ctrl+C to stop the server.
echo.

REM Start PHP with the correct document root
cd /d "%WEB_ROOT%"
"%PHP_EXE%" -S %HOST%:%PORT% -t "%WEB_ROOT%"

echo.
echo PHP server stopped.
pause

endlocal
