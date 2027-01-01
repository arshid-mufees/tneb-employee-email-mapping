@echo off
setlocal
set "PHP=C:\xampp\php\php.exe"
if not exist "%PHP%" (
 echo PHP was not found at C:\xampp\php\php.exe. Install XAMPP or edit this path.
 pause
 exit /b 1
)
cd /d "%~dp0"
"%PHP%" tools\install.php
pause
