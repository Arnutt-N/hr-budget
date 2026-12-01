@echo off
REM Thin wrapper. Migration order, history and fail-fast live in scripts/apply_migrations.php.
if "%PHP_BIN%"=="" set PHP_BIN=php
"%PHP_BIN%" "%~dp0..\..\scripts\apply_migrations.php" %*
exit /b %ERRORLEVEL%
