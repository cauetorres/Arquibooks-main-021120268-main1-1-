@echo off
chcp 65001 >nul
title ArquiBooks
cd /d "%~dp0"

rem ---- 1) acha o PHP (do XAMPP ou do PATH) ----
set "PHP="
for %%P in ("C:\xampp\php\php.exe" "D:\xampp\php\php.exe" "E:\xampp\php\php.exe") do if not defined PHP if exist %%P set "PHP=%%~P"
if not defined PHP (
  where php >nul 2>nul
  if not errorlevel 1 set "PHP=php"
)
if not defined PHP (
  echo PHP nao encontrado. Instale o XAMPP ^(C:\xampp^) ou coloque o php.exe no PATH e execute de novo.
  pause
  exit /b 1
)

rem ---- 2) compila o site na primeira vez ^(precisa do Node.js so nessa etapa^) ----
if not exist "dist\index.html" (
  where node >nul 2>nul
  if errorlevel 1 (
    echo O site ainda nao foi compilado e o Node.js nao foi encontrado. Instale em https://nodejs.org e execute de novo.
    pause
    exit /b 1
  )
  if not exist node_modules (
    echo Instalando dependencias ^(so na primeira vez^)...
    call npm install
    if errorlevel 1 (
      echo Falha ao instalar as dependencias.
      pause
      exit /b 1
    )
  )
  echo Compilando o site ^(so na primeira vez^)...
  call npm run build
  if errorlevel 1 (
    echo Falha ao compilar o site.
    pause
    exit /b 1
  )
)

echo.
echo ArquiBooks em http://localhost:8000  ^(ligue o MySQL no XAMPP antes; feche esta janela para parar^)
start "" http://localhost:8000
"%PHP%" -S localhost:8000 -t dist server\router.php
pause
