@echo off
rem ====================================================================
rem  tools\deploy.bat - publication du module SmarterMail en une commande
rem  (encodage ionCube -> construction -> verification -> envoi + release)
rem
rem  Usage :
rem    tools\deploy.bat                    publie le canal stable (depuis n'importe
rem                                        quelle branche : met release/prod a jour
rem                                        depuis GitHub, y bascule, puis revient)
rem    tools\deploy.bat stable             idem, explicite
rem    tools\deploy.bat dev                publie le canal dev
rem    tools\deploy.bat stable --dry-run   tout sauf l'envoi et la release
rem    tools\deploy.bat stable --offline   encodage + controles, sans reseau
rem    tools\deploy.bat --check            connexion FTPS + sonde + etat en ligne
rem    tools\deploy.bat --init             une fois : sel + mot de passe FTP
rem    tools\deploy.bat --init-api         une fois : cle API Admin, chiffree
rem    tools\deploy.bat stable --force     autorise l'ecrasement d'une archive
rem
rem  Prerequis :
rem    - deploy.json dans le dossier VOISIN "<depot>-private"
rem      (modele : tools\deploy.example.json)
rem    - curl.exe (inclus dans Windows) : transport FTPS
rem    - pour publier : ioncube.encoder renseigne dans deploy.json
rem    - le secret de deploiement (saisi, ou SMARTERMAIL_DEPLOY_SECRET)
rem    - pour publier : la cle API Admin, enregistree une fois par --init-api
rem      (chiffree par le secret de deploiement) ; sans elle, rien n'est
rem      construit, tague ni pousse
rem
rem  Le script tague v<version> et pousse branche + tag lui-meme, apres
rem  la construction et avant le televersement ; il ne commite jamais.
rem
rem  Codes de sortie : 0 publie  |  1 refus ou echec.
rem
rem  Details : tools\DEPLOY.md
rem ====================================================================
setlocal EnableExtensions

set "SCRIPT_DIR=%~dp0"
set "DEPLOY_PS1=%SCRIPT_DIR%deploy.ps1"
set "RC=1"

if not exist "%DEPLOY_PS1%" (
    echo ERREUR : "%DEPLOY_PS1%" introuvable.
    goto :end
)

rem --- localiser PowerShell -----------------------------------------------
rem pwsh (7+) d'abord s'il est installe, sinon le Windows PowerShell integre.
set "PS_BIN="
for /f "delims=" %%P in ('where pwsh 2^>nul') do if not defined PS_BIN set "PS_BIN=%%P"
if not defined PS_BIN if exist "%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe" (
    set "PS_BIN=%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe"
)
if not defined PS_BIN for /f "delims=" %%P in ('where powershell 2^>nul') do if not defined PS_BIN set "PS_BIN=%%P"

if not defined PS_BIN (
    echo ERREUR : ni pwsh ni powershell.exe n'ont ete trouves.
    goto :end
)

rem --- curl requis (transport FTPS) ------------------------------------------
rem Sans lui, deploy.ps1 echouerait au milieu, APRES l'encodage : autant le
rem dire tout de suite. Inclus dans Windows 10 / Server 2019 et suivants.
if not exist "%SystemRoot%\System32\curl.exe" (
    where curl.exe >nul 2>nul
    if errorlevel 1 (
        echo ERREUR : "curl.exe" introuvable ^(System32 ni PATH^).
        goto :end
    )
)

rem --- console en UTF-8 le temps du deploiement ----------------------------
rem Les messages de deploy.ps1 sont accentues ; on restaure la page de code
rem d'origine en sortant, pour ne pas laisser la console dans un autre etat.
set "OLD_CP="
for /f "tokens=2 delims=:." %%C in ('chcp') do set "OLD_CP=%%C"
chcp 65001 >nul

"%PS_BIN%" -NoProfile -ExecutionPolicy Bypass -File "%DEPLOY_PS1%" %*
set "RC=%ERRORLEVEL%"

if defined OLD_CP chcp %OLD_CP% >nul

:end
rem Pause uniquement en double-clic depuis l'Explorateur, jamais en CI.
echo %cmdcmdline% | find /i "%~nx0" >nul && pause

exit /b %RC%
