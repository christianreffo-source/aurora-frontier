@echo off
rem Pubblica il redirect aurorafrontier.web.app -> gioco su GitHub Pages
cd /d "%~dp0"
where node >nul 2>nul || (echo Node.js non trovato: installalo da https://nodejs.org ^(versione LTS^) e riprova. & pause & exit /b)
call npx --yes firebase-tools login
call npx --yes firebase-tools deploy --only hosting
echo.
echo Fatto: apri https://aurorafrontier.web.app
pause
