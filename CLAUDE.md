# FieryVoid

## Rules
- Never run any git commands. I manage branches and commits myself in GitHub Desktop.
- Do not touch the database or run DB scripts. I apply DB updates myself in MySQL Workbench.
- Do not delete files. If a file should go, tell me and I will remove it.
- Never edit source/autoload.php by hand; phpab regenerates it during the build.
- Ask before changing more than the files needed for the task at hand.

## Layout
- PHP server code: source/server/model/ (weapons in source/server/model/weapons/).
- Client JS: source/public/client/ (weapon classes in source/public/client/model/weapon/).
- Every PHP system class needs a matching JS class.
- Hex-target colours: modeMap and modeColorMap in
  source/public/client/renderer/icon/BallisticIconContainer.js, keyed by firing-mode name.

## Build and debugging
- Shell is PowerShell on Windows. Use real values in commands, never angle-bracket placeholders.
- Build: .\scripts\fvbuild.ps1  (use -Server for PHP-only changes)
- PHP container: fieryvoid-php-1. Repo is mounted at /usr/src/fieryvoid; static ship
  generation runs in /usr/src/current.
- Syntax check a PHP file:
  docker exec fieryvoid-php-1 php -l /usr/src/fieryvoid/source/server/model/weapons/customNexus.php
- If the build fails silently, get the real error with:
  docker exec -w /usr/src/current fieryvoid-php-1 php -d log_errors=1 -d error_log=/dev/stderr -d error_reporting=E_ALL generateStaticShipFile.php
