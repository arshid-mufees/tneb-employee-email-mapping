@echo off
setlocal
set "URL=http://localhost/tneb-email-mapping/"
powershell -NoProfile -Command "try { $r=Invoke-WebRequest '%URL%' -UseBasicParsing -TimeoutSec 5; exit 0 } catch { exit 1 }"
if errorlevel 1 (
  echo Apache or the application is not ready. Open XAMPP Control Panel and start Apache and MySQL.
  echo If needed, run Install-Local.bat first.
  pause
  exit /b 1
)
if exist "%ProgramFiles(x86)%\Microsoft\Edge\Application\msedge.exe" (
 start "" "%ProgramFiles(x86)%\Microsoft\Edge\Application\msedge.exe" --app="%URL%"
) else if exist "%ProgramFiles%\Google\Chrome\Application\chrome.exe" (
 start "" "%ProgramFiles%\Google\Chrome\Application\chrome.exe" --app="%URL%"
) else (
 start "" "%URL%"
)
