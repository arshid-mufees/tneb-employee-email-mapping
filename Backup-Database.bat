@echo off
setlocal
set /p DBNAME=Database name [tneb_mapping]:
if "%DBNAME%"=="" set "DBNAME=tneb_mapping"
set /p DEST=Absolute destination .sql file outside htdocs:
if "%DEST%"=="" exit /b 1
"C:\xampp\mysql\bin\mysqldump.exe" -u root -p --single-transaction --routines --databases "%DBNAME%" --result-file="%DEST%"
if errorlevel 1 (echo Backup failed.) else (echo Backup written. Keep it private.)
pause
