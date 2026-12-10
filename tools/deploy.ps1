<#
.SYNOPSIS
    Publication du module SmarterMail : construire -> téléverser -> déclarer.

.DESCRIPTION
    Appelé par tools\deploy.bat. Orchestre la chaîne complète :

        git fetch + avance rapide de la branche du canal (git.auto_pull)
        branche du canal extraite au besoin (release/prod pour stable) ;
        retour sur la branche de départ à la fin (git.auto_switch)
             │
        secret -> mot de passe FTP -> connexion FTPS testée EN PREMIER
             │
        contrôles git (branche, dépôt propre, tag, état de GitHub)
        API Admin : secret présent, signature acceptée (lecture seule)
             │
        build\package.ps1  (encodage ionCube, liste blanche, lint, fuites)
             │
             ├─ git tag -a v<version>  +  git push --atomic (branche + tag)
             │           échec du push : PAUSE, le temps de pousser à la main
             │
             ├─ FTPS  →  <compte FTP>/<remote_path>/<archive>
             │           envoi sous un nom temporaire → relecture → sha256
             │           comparé → renommage à son nom définitif
             │
             ├─ POST /api/v1/admin/releases   (la version devient officielle)
             │
             └─ vérification : l'archive n'est PAS téléchargeable publiquement

    ─── POURQUOI L'EMPAQUETAGE N'EST PAS REFAIT ICI ────────────────────────
    build\package.ps1 porte déjà les contrôles bloquants (liste blanche, noms
    internes, require_once, lint, fuites de données clients, bundle ionCube
    complet, version lisible, séparateurs d'archive). Le dupliquer ici
    garantirait qu'un jour les deux divergent — et une divergence sur ces
    contrôles, c'est soit du code client qui fuit, soit un module amputé chez
    un acheteur.

    ─── TRANSPORT : UN COMPTE FTP DÉDIÉ, PAS LA CLÉ SSH DU COMPTE ──────────
    La clé SSH ouvre TOUT le compte d'hébergement (courriels, autres
    domaines). Le compte FTP sm_whmcs-deploy@ est confiné au dossier des
    archives : volé, il ne permet que d'y déposer des fichiers — qu'aucun
    client ne recevra sans une release déclarée par l'API Admin.

    Son mot de passe n'est écrit NULLE PART : il est dérivé à chaque
    publication (PBKDF2-SHA256, 600 000 itérations) d'un secret saisi et d'un
    sel rangé dans deploy.json — la méthode de Toolbox et de WSA. Il passe à
    curl par son entrée standard (« -K - »), jamais sur une ligne de commande.

    ─── CE QUE CE SCRIPT REFUSE ────────────────────────────────────────────
    • publier une archive « -SOURCE » (non encodée) — elle contient le code
      en clair ; la vendre reviendrait à offrir le produit ;
    • publier un canal depuis la mauvaise branche git (sans git.auto_switch),
      ou changer de branche avec des modifications non commitées ;
    • publier quand ce poste et GitHub ont divergé sur la branche du canal
      (en retard seulement : le script la met à jour lui-même) ;
    • publier avec un dépôt sale, ou une version dont le tag v<version>
      désigne déjà un autre commit (ici ou sur GitHub) ;
    • téléverser avant que commit ET tag soient sur GitHub (traçabilité) ;
      le script les crée et les pousse lui-même (git.auto_tag, auto_push) ;
    • commencer sans clé API Admin utilisable : la release ne serait pas
      déclarée ;
    • écraser une archive déjà en ligne sans --force ;
    • laisser en place une archive dont la relecture diffère de l'original.

.NOTES
    Arguments (analysés à la main, voir param) :
      [stable|dev|edge|current]  canal (défaut stable)
      --dry-run   tout sauf l'envoi et la déclaration (FTPS testé si possible)
      --offline   encodage + construction + contrôles, sans secret ni réseau
      --check     connexion FTPS + état en ligne
      --init      une fois : crée le sel, affiche le mot de passe FTP
      --init-api  une fois : enregistre la clé API Admin dans deploy.json,
                  chiffrée par le secret de déploiement
      --init-signing  une fois : crée la clé de signature des archives (RSA),
                  la range CHIFFRÉE dans deploy.json et épingle sa clé
                  publique dans lib\SmarterMailUpdater.php (à commiter)
      --force     écrasement d'une archive en ligne / remplacement du sel
      --config <chemin>
#>
param(
    # Les arguments sont analysés à la main plutôt que déclarés en paramètres
    # nommés : deploy.bat les transmet tels quels, et la convention maison
    # (Toolbox, WSA) est « --dry-run », que PowerShell ne reconnaîtrait pas
    # comme un commutateur. Les deux écritures sont acceptées.
    [Parameter(ValueFromRemainingArguments = $true)]
    [string[]] $Arguments = @()
)

$ErrorActionPreference = 'Stop'

$Channel = 'stable'
$DryRun = $false
$Offline = $false
$Check = $false
$Init = $false
$InitApi = $false
$InitSigning = $false
$Force = $false
$ConfigPath = ''

$channels = @('stable', 'dev', 'edge', 'current')
for ($i = 0; $i -lt $Arguments.Count; $i++) {
    $a = $Arguments[$i]
    switch -Regex ($a) {
        '^--?dry-?run$' { $DryRun = $true; continue }
        '^--?offline$' { $Offline = $true; continue }
        '^--?check$' { $Check = $true; continue }
        '^--?init$' { $Init = $true; continue }
        '^--?init-?api$' { $InitApi = $true; continue }
        '^--?init-?signing$' { $InitSigning = $true; continue }
        '^--?force$' { $Force = $true; continue }
        '^--?config(=.*)?$' {
            if ($a -match '=') { $ConfigPath = ($a -split '=', 2)[1] }
            elseif ($i + 1 -lt $Arguments.Count) { $i++; $ConfigPath = $Arguments[$i] }
            continue
        }
        '^-' {
            Write-Host "Option inconnue : $a" -ForegroundColor Red
            Write-Host 'Attendu : [stable|dev|edge|current] [--dry-run|--offline] [--check] [--init] [--init-api] [--init-signing] [--force] [--config <chemin>]'
            exit 1
        }
        default {
            if ($channels -contains $a.ToLower()) {
                $Channel = $a.ToLower()
            } else {
                Write-Host "Canal inconnu : $a (attendu : $($channels -join ', '))" -ForegroundColor Red
                exit 1
            }
        }
    }
}
# --offline : rien ne quitte le poste, donc rien n'est publié non plus.
if ($Offline) { $DryRun = $true }

$RepoRoot = Split-Path -Parent $PSScriptRoot
. (Join-Path $RepoRoot 'build\Invoke-Native.ps1')

function Say([string] $t) { Write-Host "`n=== $t" -ForegroundColor Cyan }
function Ok([string] $t) { Write-Host "  OK   $t" -ForegroundColor Green }
function Note([string] $t) { Write-Host "  ---  $t" -ForegroundColor DarkGray }
function Warn2([string] $t) { Write-Host "  AVIS $t" -ForegroundColor Yellow }
function Die([string] $t) { Write-Host "  ÉCHEC $t" -ForegroundColor Red; exit 1 }

# ════════════════════════════════════════════════════════════════════════════
#  CONFIGURATION — hors du dépôt
# ════════════════════════════════════════════════════════════════════════════
Say 'Configuration'

if ([string]::IsNullOrWhiteSpace($ConfigPath)) {
    $ConfigPath = Join-Path (Split-Path -Parent $RepoRoot) `
        ((Split-Path -Leaf $RepoRoot) + '-private\deploy.json')
}

if (-not (Test-Path $ConfigPath)) {
    Write-Host "  Configuration absente : $ConfigPath" -ForegroundColor Red
    Write-Host ''
    Write-Host '  Copiez tools\deploy.example.json vers ce chemin et remplissez-le.'
    Write-Host '  Il reste HORS du dépôt : il porte le sel du mot de passe FTP.'
    exit 1
}

try { $cfg = Get-Content -Raw -Encoding UTF8 $ConfigPath | ConvertFrom-Json }
catch { Die "deploy.json illisible : $($_.Exception.Message)" }

function Get-Cfg($Value, $Default) {
    if ($null -eq $Value -or ([string] $Value) -eq '') { return $Default }
    return $Value
}

$product = [string] (Get-Cfg $cfg.product 'whmcs-smartermail')
$ftpHost = [string] (Get-Cfg $cfg.ftp.host '')
$ftpPort = [int] (Get-Cfg $cfg.ftp.port 21)
$ftpUser = [string] (Get-Cfg $cfg.ftp.user '')
$ftpPathTpl = [string] (Get-Cfg $cfg.ftp.remote_path '{channel}')
$ftpCacert = [string] (Get-Cfg $cfg.ftp.cacert '')
$probeTpl = [string] (Get-Cfg $cfg.cdn.probe_url '')

# curl de Windows (Schannel : le certificat du serveur FTP est vérifié contre
# le magasin de Windows). Pas celui de Git : sa version de ce poste est une
# compilation « Debug-enabled » qui l'écrit sur chaque appel.
$Curl = [string] (Get-Cfg $cfg.curl '')
if ($Curl -eq '') {
    $sys = Join-Path $env:SystemRoot 'System32\curl.exe'
    $Curl = $(if (Test-Path $sys) { $sys } else { 'curl.exe' })
}

Ok "config : $ConfigPath"
Ok "produit : $product · canal : $Channel"
if ($env:SMARTERMAIL_DEPLOY_SWITCHED) {
    Note "branche du canal extraite automatiquement — retour sur « $env:SMARTERMAIL_DEPLOY_SWITCHED » à la fin"
}

# ─── git ──────────────────────────────────────────────────────────────────
# Jamais d'invite de mot de passe dans la console : un git qui attend une
# saisie derrière une entrée redirigée bloquerait le script. git échoue alors
# franchement, et c'est la pause « poussez vous-même » qui prend le relais.
# (Le gestionnaire d'identifiants de Windows peut encore ouvrir sa fenêtre.)
$env:GIT_TERMINAL_PROMPT = '0'
function Invoke-Git([string[]] $GitArgs) {
    return Invoke-Native -FilePath 'git' -ArgumentList (@('-C', $RepoRoot) + $GitArgs)
}
function Get-GitWhy($r) { return (($r.Out + ' ' + $r.Err) -replace '\s+', ' ').Trim() }

$gitRemote = [string] (Get-Cfg $cfg.git.remote 'origin')
$switchTo = ''
if ($cfg.git -and $cfg.git.branches) { $switchTo = [string] $cfg.git.branches.$Channel }
$gitTaskOnly = $Check -or $Init -or $InitApi -or $InitSigning   # aucune construction : git n'a rien à faire

# ════════════════════════════════════════════════════════════════════════════
#  MISE À JOUR — la branche du canal rattrape GitHub (git.auto_pull)
# ════════════════════════════════════════════════════════════════════════════
# Avant de lire la version et de la comparer à ce qui est en ligne : un poste
# en retard sur GitHub construirait une version périmée — ou la croirait déjà
# publiée. D'où git fetch, puis AVANCE RAPIDE de la branche du canal, jamais
# une fusion : si ce poste et GitHub ont divergé, c'est à vous de trancher.
#
# Branche du canal non extraite (lancé depuis main) : sa référence avance sans
# toucher à l'arbre de travail, puis la bascule ci-dessous l'extrait à jour.
# Branche extraite : git merge --ff-only, puis le script se RELANCE — son
# deploy.ps1 vient peut-être de changer, et l'outil doit venir du même commit
# que ce qu'il publie. Toujours avant le secret : il n'est demandé qu'une fois.
$autoPull = [bool] (Get-Cfg $cfg.git.auto_pull $true)
$pullBranch = $switchTo
if ($pullBranch -eq '') {
    $pullBranch = (Invoke-Git @('rev-parse', '--abbrev-ref', 'HEAD')).Out.Trim()
    if ($pullBranch -eq 'HEAD') { $pullBranch = '' }   # HEAD détachée : rien à mettre à jour
}
$pullDone = $false
if ($autoPull -and $pullBranch -ne '' -and -not $gitTaskOnly -and -not $env:SMARTERMAIL_DEPLOY_PULLED) {
    $pullDone = $true
    Say "Mise à jour depuis $gitRemote · $pullBranch"
    if ($Offline) {
        Note "hors ligne : $gitRemote non consulté — « $pullBranch » construite telle qu'elle est sur ce poste."
    } else {
        $f = Invoke-Git @('fetch', '--quiet', $gitRemote, "+refs/heads/${pullBranch}:refs/remotes/$gitRemote/$pullBranch")
        # Échec : branche jamais poussée (rien à récupérer), ou vraie panne ?
        $absent = $f.ExitCode -ne 0 -and (Invoke-Git @('ls-remote', '--exit-code', $gitRemote, "refs/heads/$pullBranch")).ExitCode -eq 2
        if ($absent) {
            Note "« $pullBranch » absente de $gitRemote — rien à récupérer (elle y sera poussée)"
        } elseif ($f.ExitCode -ne 0) {
            $why = "git fetch $gitRemote $pullBranch impossible : $(Get-GitWhy $f)"
            if (-not $DryRun) { Die "$why — rien n'a été construit." }
            Warn2 "$why — « $pullBranch » non mise à jour."
        } else {
            $remoteSha = (Invoke-Git @('rev-parse', '-q', '--verify', "refs/remotes/$gitRemote/$pullBranch^{commit}")).Out.Trim()
            $localSha = (Invoke-Git @('rev-parse', '-q', '--verify', "refs/heads/$pullBranch^{commit}")).Out.Trim()
            $here = (Invoke-Git @('rev-parse', '--abbrev-ref', 'HEAD')).Out.Trim()
            $behind = 0; $ahead = 0
            if ($localSha -ne '') {
                $lr = (Invoke-Git @('rev-list', '--left-right', '--count', "$localSha...$remoteSha")).Out.Trim() -split '\s+'
                if ($lr.Count -eq 2) { $ahead = [int] $lr[0]; $behind = [int] $lr[1] }
            }
            $remoteShort = $remoteSha.Substring(0, 7)

            if ($localSha -eq '') {
                Ok "« $pullBranch » absente de ce poste — créée depuis $gitRemote/$pullBranch ($remoteShort)"
            } elseif ($behind -eq 0 -and $ahead -eq 0) {
                Ok "« $pullBranch » à jour ($remoteShort, comme $gitRemote)"
            } elseif ($behind -eq 0) {
                Ok "« $pullBranch » en avance de $ahead commit(s) sur $gitRemote — rien à récupérer"
            } elseif ($ahead -gt 0) {
                Write-Host ''
                Write-Host "  « $pullBranch » et $gitRemote/$pullBranch ont divergé : $ahead commit(s) seulement ici, $behind seulement sur $gitRemote." -ForegroundColor Red
                Write-Host '  deploy ne fusionne pas à votre place. Réconciliez, puis relancez :'
                Write-Host ''
                Write-Host "    git checkout $pullBranch"
                Write-Host "    git pull $gitRemote $pullBranch"
                Write-Host ''
                Write-Host "  Rien n'a été construit." -ForegroundColor DarkGray
                exit 1
            } else {
                $localShort = $localSha.Substring(0, 7)
                if ($here -eq $pullBranch) {
                    $dirtyNow = (Invoke-Git @('status', '--porcelain')).Out.Trim()
                    if ($dirtyNow -ne '') {
                        Write-Host $dirtyNow
                        Die "« $pullBranch » a $behind commit(s) de retard sur $gitRemote, et des modifications non commitées empêchent de la mettre à jour."
                    }
                    $m = Invoke-Git @('merge', '--ff-only', '--quiet', "refs/remotes/$gitRemote/$pullBranch")
                    if ($m.ExitCode -ne 0) { Die "avance rapide de « $pullBranch » impossible : $(Get-GitWhy $m)" }
                } else {
                    # Ancienne valeur exigée : si la branche a bougé entre-temps, refus.
                    $u = Invoke-Git @('update-ref', "refs/heads/$pullBranch", $remoteSha, $localSha)
                    if ($u.ExitCode -ne 0) { Die "mise à jour de « $pullBranch » impossible : $(Get-GitWhy $u)" }
                }
                Ok "« $pullBranch » avancée de $behind commit(s) : $localShort → $remoteShort ($gitRemote/$pullBranch)"

                if ($here -eq $pullBranch) {
                    Ok 'deploy.ps1 relancé depuis la version à jour'
                    $rc = 1
                    try {
                        $env:SMARTERMAIL_DEPLOY_PULLED = '1'
                        & (Get-Process -Id $PID).Path -NoProfile -ExecutionPolicy Bypass -File $PSCommandPath @Arguments
                        $rc = $LASTEXITCODE
                    } finally {
                        Remove-Item Env:SMARTERMAIL_DEPLOY_PULLED -ErrorAction SilentlyContinue
                    }
                    exit $rc
                }
            }
        }
    }
}

# ════════════════════════════════════════════════════════════════════════════
#  BRANCHE DU CANAL — bascule automatique (git.auto_switch), comme Toolbox
# ════════════════════════════════════════════════════════════════════════════
# Lancé depuis une autre branche (main), deploy extrait la branche du canal
# (stable ← release/prod), relance LE deploy.ps1 DE CETTE BRANCHE — l'outil
# et ce qu'il publie viennent ainsi du même commit — puis revient sur la
# branche de départ, que la publication réussisse ou non. Avant le secret :
# il n'est demandé qu'une fois, par le script relancé.
$autoSwitch = [bool] (Get-Cfg $cfg.git.auto_switch $true)
if ($switchTo -ne '' -and $autoSwitch -and -not ($Check -or $Init -or $InitApi -or $InitSigning) -and -not $env:SMARTERMAIL_DEPLOY_SWITCHED) {
    $startBranch = (Invoke-Git @('rev-parse', '--abbrev-ref', 'HEAD')).Out.Trim()
    if ($startBranch -ne '' -and $startBranch -ne $switchTo) {
        Say "Branche du canal · $switchTo"
        $restore = $startBranch
        if ($startBranch -eq 'HEAD') { $restore = (Invoke-Git @('rev-parse', 'HEAD')).Out.Trim() }   # HEAD détachée

        $dirtyNow = (Invoke-Git @('status', '--porcelain')).Out.Trim()
        if ($dirtyNow -ne '') {
            Write-Host $dirtyNow
            Die "modifications non commitées sur « $startBranch » : commitez-les ou rangez-les avant que deploy bascule sur « $switchTo »."
        }
        # Ce qui est sur la branche de départ sans être dans celle du canal ne
        # part PAS : le dire, plutôt que de laisser croire que c'est publié.
        if ($startBranch -ne 'HEAD' -and (Invoke-Git @('rev-parse', '-q', '--verify', "refs/heads/$switchTo")).ExitCode -eq 0) {
            $n = (Invoke-Git @('rev-list', '--count', "$switchTo..$startBranch")).Out.Trim()
            if ($n -match '^\d+$' -and [int] $n -gt 0) {
                Warn2 "« $startBranch » a $n commit(s) absent(s) de « $switchTo » : ils ne seront PAS publiés (les fusionner d'abord s'ils doivent partir)."
            }
        }

        $co = Invoke-Git @('checkout', '-q', $switchTo)
        if ($co.ExitCode -ne 0) { Die "bascule sur « $switchTo » impossible : $(Get-GitWhy $co)" }
        Ok "« $switchTo » extraite (depuis « $startBranch ») — son deploy.ps1 prend la suite"

        $rc = 1
        try {
            $env:SMARTERMAIL_DEPLOY_SWITCHED = $startBranch
            # Branche déjà mise à jour ci-dessus : pas de second fetch.
            if ($pullDone) { $env:SMARTERMAIL_DEPLOY_PULLED = '1' }
            # Même PowerShell, même console : saisies masquées et pause du
            # push fonctionnent dans le script relancé.
            & (Get-Process -Id $PID).Path -NoProfile -ExecutionPolicy Bypass -File $PSCommandPath @Arguments
            $rc = $LASTEXITCODE
        } finally {
            Remove-Item Env:SMARTERMAIL_DEPLOY_SWITCHED -ErrorAction SilentlyContinue
            Remove-Item Env:SMARTERMAIL_DEPLOY_PULLED -ErrorAction SilentlyContinue
            Say "Retour sur « $startBranch »"
            $back = Invoke-Git @('checkout', '-q', $restore)
            if ($back.ExitCode -eq 0) { Ok "« $startBranch » extraite de nouveau" }
            else { Warn2 "retour impossible : $(Get-GitWhy $back) — à faire à la main : git checkout $startBranch" }
        }
        exit $rc
    }
}

function Resolve-Template([string] $Tpl, [string] $Ch, [string] $File) {
    return $Tpl.Replace('{product}', $product).Replace('{channel}', $Ch).Replace('{file}', $File)
}
$remoteDir = (Resolve-Template $ftpPathTpl $Channel '').Trim('/')

# ════════════════════════════════════════════════════════════════════════════
#  SECRET -> MOT DE PASSE FTP
# ════════════════════════════════════════════════════════════════════════════
# Saisie masquée ; '' sans console (entrée redirigée) plutôt qu'une attente.
function Read-Masked([string] $Prompt) {
    if ([Console]::IsInputRedirected) { return '' }
    try { $ss = Read-Host -AsSecureString -Prompt "  $Prompt" } catch { return '' }
    $b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($ss)
    try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($b) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) }
}

function Read-DeploySecret([string] $Prompt) {
    if (-not [string]::IsNullOrEmpty($env:SMARTERMAIL_DEPLOY_SECRET)) { return $env:SMARTERMAIL_DEPLOY_SECRET }
    return Read-Masked $Prompt
}

# Même dérivation que Toolbox (tools/deploy.php, derive_password) :
# PBKDF2(secret, sel) → 32 octets → base64url sans « = » → 43 caractères
# [A-Za-z0-9_-], acceptés partout par cPanel.
function Get-FtpPassword([string] $Secret) {
    $algo = [string] (Get-Cfg $cfg.auth.algo 'sha256')
    if ($algo -ne 'sha256') { Die "auth.algo « $algo » non pris en charge (sha256 seulement)." }
    try { $salt = [Convert]::FromBase64String([string] $cfg.auth.salt) } catch { Die 'auth.salt invalide (base64 attendu).' }
    if ($salt.Length -lt 16) { Die 'auth.salt trop court.' }
    $iter = [int] (Get-Cfg $cfg.auth.iterations 600000)
    $kdf = [System.Security.Cryptography.Rfc2898DeriveBytes]::new(
        [System.Text.Encoding]::UTF8.GetBytes($Secret), $salt, $iter,
        [System.Security.Cryptography.HashAlgorithmName]::SHA256)
    try { $raw = $kdf.GetBytes(32) } finally { $kdf.Dispose() }
    return [Convert]::ToBase64String($raw).TrimEnd('=').Replace('+', '-').Replace('/', '_')
}

# ════════════════════════════════════════════════════════════════════════════
#  CLÉ API ADMIN — rangée dans deploy.json, CHIFFRÉE par le secret de déploiement
# ════════════════════════════════════════════════════════════════════════════
# Le secret d'une clé API (sk_…) est un aléa émis par le serveur d'activation :
# il ne peut pas se DÉRIVER comme le mot de passe FTP. Il doit survivre à un
# redémarrage, donc il est écrit dans deploy.json (activation.secret_enc) —
# mais chiffré par une clé tirée du secret de déploiement, celui qui est déjà
# saisi à chaque publication et stocké nulle part. deploy.json volé, dossier
# -private copié, sauvegarde égarée : rien d'utilisable sans ce secret.
#
#   PBKDF2-SHA256(secret, sel propre, auth.iterations) → clé maîtresse
#   HMAC(maîtresse, « … enc ») → AES-256-CBC    HMAC(maîtresse, « … mac ») → HMAC-SHA256
#   format : v1:<sel>:<iv>:<chiffré>:<mac>   (base64 ; chiffrer puis authentifier)
#
# Sel distinct de celui du FTP : le mot de passe FTP, qui transite jusqu'au
# serveur FTP, ne permet pas de déchiffrer la clé API.
#
# $Purpose sépare les usages (« api-secret », « signing-key ») : des clés de
# chiffrement différentes pour la clé API et pour la clé de signature, même
# sous le même secret de déploiement. Défaut inchangé : les secret_enc déjà
# enregistrés se déchiffrent comme avant.
function Get-ApiKeys([string] $Secret, [byte[]] $Salt, [string] $Purpose = 'api-secret') {
    $iter = [int] (Get-Cfg $cfg.auth.iterations 600000)
    $kdf = [System.Security.Cryptography.Rfc2898DeriveBytes]::new(
        [System.Text.Encoding]::UTF8.GetBytes($Secret), $Salt, $iter,
        [System.Security.Cryptography.HashAlgorithmName]::SHA256)
    try { $master = $kdf.GetBytes(32) } finally { $kdf.Dispose() }
    $h = [System.Security.Cryptography.HMACSHA256]::new($master)
    try {
        return @{
            Enc = $h.ComputeHash([System.Text.Encoding]::ASCII.GetBytes("smartermail-deploy $Purpose enc"))
            Mac = $h.ComputeHash([System.Text.Encoding]::ASCII.GetBytes("smartermail-deploy $Purpose mac"))
        }
    } finally { $h.Dispose() }
}

function Get-ApiMac([byte[]] $Key, [byte[]] $Salt, [byte[]] $Iv, [byte[]] $Ct) {
    $h = [System.Security.Cryptography.HMACSHA256]::new($Key)
    try { return , $h.ComputeHash([byte[]] (@([System.Text.Encoding]::ASCII.GetBytes('v1')) + $Salt + $Iv + $Ct)) }
    finally { $h.Dispose() }
}

function Protect-ApiSecret([string] $Plain, [string] $Secret, [string] $Purpose = 'api-secret') {
    $salt = New-Object byte[] 16
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($salt) } finally { $rng.Dispose() }
    $k = Get-ApiKeys $Secret $salt $Purpose
    $aes = [System.Security.Cryptography.Aes]::Create()
    try {
        $aes.Mode = 'CBC'; $aes.Padding = 'PKCS7'; $aes.Key = $k.Enc; $aes.GenerateIV()
        $iv = $aes.IV
        $pt = [System.Text.Encoding]::UTF8.GetBytes($Plain)
        $e = $aes.CreateEncryptor()
        try { $ct = $e.TransformFinalBlock($pt, 0, $pt.Length) } finally { $e.Dispose() }
    } finally { $aes.Dispose() }
    $mac = Get-ApiMac $k.Mac $salt $iv $ct
    $parts = foreach ($b in @($salt, $iv, $ct, $mac)) { [Convert]::ToBase64String($b) }
    return 'v1:' + ($parts -join ':')
}

# $null si le format est mauvais ou si le secret n'est pas celui du chiffrement.
function Unprotect-ApiSecret([string] $Blob, [string] $Secret, [string] $Purpose = 'api-secret') {
    $p = $Blob.Split(':')
    if ($p.Count -ne 5 -or $p[0] -ne 'v1') { return $null }
    try {
        $salt = [Convert]::FromBase64String($p[1]); $iv = [Convert]::FromBase64String($p[2])
        $ct = [Convert]::FromBase64String($p[3]); $mac = [Convert]::FromBase64String($p[4])
    } catch { return $null }
    $k = Get-ApiKeys $Secret $salt $Purpose
    $want = Get-ApiMac $k.Mac $salt $iv $ct
    if ($want.Length -ne $mac.Length) { return $null }
    $diff = 0
    for ($i = 0; $i -lt $mac.Length; $i++) { $diff = $diff -bor ($want[$i] -bxor $mac[$i]) }
    if ($diff -ne 0) { return $null }
    $aes = [System.Security.Cryptography.Aes]::Create()
    try {
        $aes.Mode = 'CBC'; $aes.Padding = 'PKCS7'; $aes.Key = $k.Enc; $aes.IV = $iv
        $d = $aes.CreateDecryptor()
        try { $pt = $d.TransformFinalBlock($ct, 0, $ct.Length) } finally { $d.Dispose() }
    } catch { return $null } finally { $aes.Dispose() }
    return [System.Text.Encoding]::UTF8.GetString($pt)
}

# ════════════════════════════════════════════════════════════════════════════
#  FTPS PAR CURL
# ════════════════════════════════════════════════════════════════════════════
$script:FtpPassword = ''

# Identifiants sur l'ENTRÉE STANDARD de curl (« -K - ») : ni ligne de
# commande, ni disque, ni journal. « -q » d'abord : ignore tout .curlrc.
# « --ssl-reqd » sur ftp:// = FTPS explicite, TLS EXIGÉ sur les canaux de
# contrôle ET de données : aucun repli en clair possible.
function Invoke-Ftp([string[]] $CurlArgs) {
    $cred = ($ftpUser + ':' + $script:FtpPassword).Replace('\', '\\').Replace('"', '\"')
    $a = @('-q', '-K', '-', '--ssl-reqd', '-sS', '--connect-timeout', '30')
    if ($ftpCacert -ne '') { $a += @('--cacert', $ftpCacert) }
    return Invoke-Native -FilePath $Curl -ArgumentList ($a + $CurlArgs) -StandardInput ("user = `"$cred`"`n")
}

function Get-FtpUrl([string] $Dir, [string] $File) {
    $segs = @($Dir.Split('/') | Where-Object { $_ -ne '' } | ForEach-Object { [uri]::EscapeDataString($_) })
    $path = $(if ($segs.Count -gt 0) { ($segs -join '/') + '/' } else { '' })
    return "ftp://${ftpHost}:$ftpPort/$path$([uri]::EscapeDataString($File))"
}

function Get-CurlHint($r) {
    $hint = @{
        6  = 'hôte introuvable (DNS)'
        7  = 'connexion refusée ou bloquée (pare-feu, port)'
        9  = 'dossier refusé ou inexistant (vérifier le répertoire du compte FTP et ftp.remote_path)'
        28 = 'délai dépassé (pare-feu ? mode passif ?)'
        35 = 'échec de la négociation TLS'
        60 = 'certificat du serveur refusé — utiliser le nom d''hôte couvert par le certificat FTP (ftp.host)'
        64 = 'le serveur refuse le FTPS (TLS requis)'
        67 = 'identifiants refusés — secret incorrect, ou mot de passe du compte différent de celui affiché par --init'
    }
    $t = "curl code $($r.ExitCode)"
    if ($hint.ContainsKey($r.ExitCode)) { $t += ' : ' + $hint[$r.ExitCode] }
    $e = ($r.Err -replace '\s+', ' ').Trim()
    if ($e -ne '') { $t += " ($e)" }
    return $t
}

# Noms des fichiers d'un dossier distant ; vide si le dossier n'existe pas
# encore (premier envoi sur un canal : --ftp-create-dirs le créera).
function Get-FtpNames([string] $Dir) {
    $r = Invoke-Ftp @('--list-only', (Get-FtpUrl $Dir ''))
    if ($r.ExitCode -eq 0) {
        # Le serveur de web17 inclut « . » et « .. » dans un NLST.
        return @($r.Out -split "`r?`n" | ForEach-Object { ($_.Trim() -split '/')[-1] } |
            Where-Object { $_ -ne '' -and $_ -ne '.' -and $_ -ne '..' })
    }
    if (@(9, 19, 78) -contains $r.ExitCode) { return @() }
    Die "listage de « $Dir » impossible — $(Get-CurlHint $r)"
}

# Commandes FTP brutes, SANS transfert : -I sur le dossier de connexion, les
# commandes en « quote » avant transfert. Un préfixe « * » tolère l'échec.
function Invoke-FtpCommands([string[]] $Commands) {
    $a = @('-I', (Get-FtpUrl '' ''))
    foreach ($c in $Commands) { $a += @('-Q', $c) }
    return Invoke-Ftp $a
}

function Get-Sha256([string] $Path) {
    return (Get-FileHash -Algorithm SHA256 -LiteralPath $Path).Hash.ToLower()
}

# ════════════════════════════════════════════════════════════════════════════
#  --init : sel + mot de passe à saisir UNE FOIS dans cPanel
# ════════════════════════════════════════════════════════════════════════════
if ($Init) {
    Say 'Initialisation du compte FTP de déploiement'
    if ($ftpUser -eq '' -or $ftpHost -eq '') { Die 'ftp.user et ftp.host doivent être renseignés dans deploy.json.' }
    if (-not [string]::IsNullOrEmpty([string] $cfg.auth.salt) -and -not $Force) {
        Die "un sel existe déjà dans $ConfigPath. Le remplacer CHANGE le mot de passe FTP (à refaire dans cPanel) : --init --force."
    }
    $raw = [System.IO.File]::ReadAllText($ConfigPath, [System.Text.Encoding]::UTF8)
    if ($raw -notmatch '"salt"\s*:\s*"[^"]*"') { Die 'clé auth.salt absente de deploy.json (voir tools\deploy.example.json).' }

    Write-Host '  Choisissez un secret (12 caractères ou plus) : il ne sera stocké nulle part.'
    $a1 = Read-DeploySecret 'Secret'
    $a2 = Read-DeploySecret 'Secret (confirmation)'
    if ($a1 -ne $a2) { Die 'les deux saisies diffèrent.' }
    if ($a1.Length -lt 8) { Die 'secret trop court (8 caractères minimum).' }
    if ($a1.Length -lt 12) { Warn2 '12 caractères aléatoires ou plus sont recommandés.' }

    $buf = New-Object byte[] 32
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($buf) } finally { $rng.Dispose() }
    $salt = [Convert]::ToBase64String($buf)

    # Remplacement ciblé dans le texte, pas un aller-retour ConvertTo-Json :
    # celui de PowerShell 5.1 réindente tout le fichier et échappe les accents.
    $raw = [regex]::Replace($raw, '("salt"\s*:\s*)"[^"]*"', { param($m) $m.Groups[1].Value + '"' + $salt + '"' })
    [System.IO.File]::WriteAllText($ConfigPath, $raw, (New-Object System.Text.UTF8Encoding($false)))
    $cfg.auth.salt = $salt

    $pass = Get-FtpPassword $a1
    Ok "sel enregistré dans $ConfigPath"
    Write-Host ''
    Write-Host "  Mot de passe FTP à saisir UNE FOIS dans cPanel (compte $ftpUser) :"
    Write-Host ''
    Write-Host "      $pass" -ForegroundColor White
    Write-Host ''
    Write-Host '  Il n''est enregistré nulle part : il se recalcule à chaque publication'
    Write-Host '  à partir de votre secret. Ensuite : tools\deploy.bat --check'
    exit 0
}

# ════════════════════════════════════════════════════════════════════════════
#  CONNEXION FTPS — avant tout encodage : une faute de frappe coûte une
#  seconde, pas une construction complète
# ════════════════════════════════════════════════════════════════════════════
$ftpReady = $false
$secret = ''
if ($Offline) {
    Note 'hors ligne : ni secret, ni FTPS, ni API — construction et contrôles seulement.'
} elseif ([string]::IsNullOrEmpty([string] $cfg.auth.salt)) {
    if ($DryRun -and -not $Check) {
        Warn2 'compte FTP non initialisé (auth.salt vide) — contrôles FTPS sautés. Une fois : tools\deploy.bat --init'
    } else {
        Die 'compte FTP non initialisé (auth.salt vide). Une fois : tools\deploy.bat --init'
    }
} else {
    if ($ftpUser -eq '' -or $ftpHost -eq '') { Die 'ftp.user et ftp.host doivent être renseignés dans deploy.json.' }
    $secret = Read-DeploySecret 'Secret de déploiement'
    if ($secret -eq '') {
        if ($DryRun -and -not $Check) { Warn2 'aucun secret saisi — contrôles FTPS sautés.' }
        else { Die 'secret requis (saisie masquée, ou variable SMARTERMAIL_DEPLOY_SECRET).' }
    } else {
        $script:FtpPassword = Get-FtpPassword $secret
        Say "Connexion FTPS · $ftpUser @ ${ftpHost}:$ftpPort"
        $r = Invoke-Ftp @('--list-only', (Get-FtpUrl '' ''))
        if ($r.ExitCode -ne 0) { Die "connexion FTPS impossible — $(Get-CurlHint $r)" }
        Ok 'connecté (TLS exigé, certificat du serveur vérifié)'

        # ─── Où le compte a-t-il été enraciné ? ──────────────────────────────
        # Constaté au premier --check réel : un compte créé sur le dossier du
        # SOUS-DOMAINE CDN (config.php, public/, release/) au lieu du dossier
        # des archives. Avec remote_path = {channel}, la publication aurait
        # déposé l'archive HORS de files_root — 404 pour tout client muni d'un
        # grant valide — et le compte peut réécrire la configuration du CDN.
        $rootNames = @($r.Out -split "`r?`n" | ForEach-Object { ($_.Trim() -split '/')[-1] })

        # Pire cas : la racine est le WEBROOT du CDN (public/, où vit d.php).
        # Son .htaccess ne réécrit que /d/… : tout autre fichier y est servi
        # tel quel par Apache. Une archive déposée là serait téléchargeable
        # par n'importe qui, sans grant — le produit offert — et d.php, le
        # vérificateur de grants, serait modifiable par ce compte.
        if ($rootNames -contains 'd.php') {
            Write-Host ''
            Write-Host '  La racine de ce compte FTP est le WEBROOT du CDN (d.php) : tout fichier' -ForegroundColor Red
            Write-Host '  déposé ici est téléchargeable publiquement, SANS grant, et ce compte peut' -ForegroundColor Red
            Write-Host '  réécrire le vérificateur de grants.' -ForegroundColor Red
            Write-Host ''
            Write-Host '  Recréer le compte avec pour répertoire'
            Write-Host "    whmcs-smartermail.cdn.astral360.com/release/$product"
            Die 'compte FTP enraciné dans le webroot du CDN — refusé, rien n''a été écrit.'
        }

        if ($rootNames -contains 'config.php' -and $rootNames -contains 'public') {
            if ($remoteDir -notlike 'release/*') {
                Write-Host ''
                Write-Host '  La racine de ce compte FTP est le dossier du SOUS-DOMAINE CDN' -ForegroundColor Red
                Write-Host '  (config.php, public/), pas celui des archives. Avec ftp.remote_path'
                Write-Host "  « $ftpPathTpl », les archives iraient dans /$remoteDir, hors du files_root"
                Write-Host '  du CDN : aucun client ne pourrait les télécharger.'
                Write-Host ''
                Write-Host '  Au choix :'
                Write-Host '    - recréer le compte avec pour répertoire'
                Write-Host "      whmcs-smartermail.cdn.astral360.com/release/$product  (recommandé)"
                Write-Host '    - ou mettre ftp.remote_path à  release/{product}/{channel}'
                Die 'répertoire du compte FTP incompatible avec ftp.remote_path — rien n''a été écrit.'
            }
            Warn2 'la racine du compte est le dossier du sous-domaine CDN : ce compte peut réécrire config.php et public/.'
            Warn2 "Un compte confiné à release/$product serait plus sûr (voir tools\DEPLOY.md)."
        }
        $ftpReady = $true
    }
}

# ════════════════════════════════════════════════════════════════════════════
#  API ADMIN — signature HMAC, sans dépendre d'un autre dépôt
# ════════════════════════════════════════════════════════════════════════════
# signing_string = timestamp \n METHOD \n chemin(+requête) \n sha256(corps brut)
# — exactement ce que vérifie VerifyHmacSignature côté serveur d'activation.
function Invoke-AdminApi([string] $Method, [string] $Path, $Body) {
    $base = ([string] (Get-Cfg $cfg.activation.base_url '')).TrimEnd('/')
    $keyId = [string] (Get-Cfg $cfg.activation.key_id '')
    if ($base -eq '' -or $keyId -eq '') { Die 'activation.base_url et activation.key_id requis dans deploy.json.' }

    $utf8 = New-Object System.Text.UTF8Encoding($false)
    $json = $(if ($null -ne $Body) { $Body | ConvertTo-Json -Compress } else { '' })
    $bytes = $utf8.GetBytes($json)
    $sha = [System.Security.Cryptography.SHA256]::Create()
    try { $bodyHash = -join ($sha.ComputeHash($bytes) | ForEach-Object { $_.ToString('x2') }) } finally { $sha.Dispose() }

    $ts = [string] [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
    $signing = "$ts`n$($Method.ToUpper())`n$Path`n$bodyHash"
    $hmac = [System.Security.Cryptography.HMACSHA256]::new($utf8.GetBytes([string] $script:ApiSecret))
    try { $sig = -join ($hmac.ComputeHash($utf8.GetBytes($signing)) | ForEach-Object { $_.ToString('x2') }) } finally { $hmac.Dispose() }

    $a = @('-q', '-sS', '--max-time', '30', '-X', $Method.ToUpper(),
        '-H', 'Accept: application/json', '-H', "X-Astral-Key: $keyId",
        '-H', "X-Astral-Timestamp: $ts", '-H', "X-Astral-Signature: $sig",
        '-w', '\n%{http_code}')
    $tmp = $null
    if ($json -ne '') {
        # Le corps part tel qu'il a été haché : depuis un fichier, octet pour octet.
        $tmp = [System.IO.Path]::GetTempFileName()
        [System.IO.File]::WriteAllBytes($tmp, $bytes)
        $a += @('-H', 'Content-Type: application/json', '--data-binary', "@$tmp")
    }
    try { $r = Invoke-Native -FilePath $Curl -ArgumentList ($a + @($base + $Path)) }
    finally { if ($tmp) { Remove-Item -LiteralPath $tmp -Force -ErrorAction SilentlyContinue } }

    $lines = @($r.Out.TrimEnd() -split "`n")
    $code = $(if ($r.ExitCode -eq 0) { $lines[-1].Trim() } else { "curl $($r.ExitCode)" })
    $text = $(if ($lines.Count -gt 1) { ($lines[0..($lines.Count - 2)] -join "`n").Trim() } else { ($r.Err).Trim() })
    return [pscustomobject]@{ Code = $code; Body = $text }
}

# Code HTTP d'une URL publique, sans identifiants : sert à prouver qu'une
# archive n'est PAS téléchargeable sans grant.
function Get-PublicStatus([string] $Url) {
    $r = Invoke-Native -FilePath $Curl -ArgumentList @('-q', '-s', '-o', 'NUL', '-w', '%{http_code}', '--max-time', '20', $Url)
    return $r.Out.Trim()
}

function Test-NotPublic([string] $Ch, [string] $File) {
    if ($probeTpl -eq '') { Note 'cdn.probe_url vide — exposition publique non vérifiée.'; return $true }
    $url = Resolve-Template $probeTpl $Ch $File
    $code = Get-PublicStatus $url
    if ($code -match '^2') {
        Write-Host "  ÉCHEC $url répond $code : l'archive est téléchargeable SANS grant." -ForegroundColor Red
        Write-Host '         Le Document Root du sous-domaine CDN doit pointer sur son dossier public/.'
        return $false
    }
    Ok "non téléchargeable publiquement ($code) : $url"
    return $true
}

# ─── Secret de la clé API : variable d'environnement, sinon deploy.json ──
# ASTRAL_API_SECRET, si elle est définie, l'emporte (CI, clé de remplacement
# essayée avant de l'enregistrer). Sinon, activation.secret_enc est déchiffré
# avec le secret de déploiement que la connexion FTPS vient de valider.
$script:ApiSecret = [string] $env:ASTRAL_API_SECRET
$apiEnc = [string] $cfg.activation.secret_enc
if ($script:ApiSecret -eq '' -and $apiEnc -ne '' -and $secret -ne '' -and -not $InitApi) {
    $plain = Unprotect-ApiSecret $apiEnc $secret
    if ($null -ne $plain) {
        $script:ApiSecret = $plain
    } else {
        $m = 'activation.secret_enc ne se déchiffre pas avec ce secret de déploiement (secret changé, ou valeur altérée). Réenregistrer la clé : tools\deploy.bat --init-api'
        if (-not $DryRun -and -not $Check) { Die $m }
        Warn2 $m
    }
}
function Get-ApiSecretHint {
    if ($apiEnc -ne '' -and $secret -eq '') { return 'clé API enregistrée, mais le secret de déploiement n''a pas été saisi' }
    return 'aucune clé API — une fois : tools\deploy.bat --init-api (ou variable ASTRAL_API_SECRET)'
}

# Cause précise d'un refus 401/403, d'après la réponse de VerifyHmacSignature
# (chaque cas a son message), plutôt que la liste de toutes les possibilités.
function Get-ApiDenyReason($Api) {
    $keyId = [string] (Get-Cfg $cfg.activation.key_id '')
    $code = ''; $msg = ''
    try { $e = ($Api.Body | ConvertFrom-Json).error; $code = [string] $e.code; $msg = [string] $e.message } catch { }
    if ($code -eq 'ip_not_allowed') { return "l'IP publique de ce poste n'est pas dans l'allowlist de la clé « $keyId » (backend → Clés API)" }
    switch ($msg) {
        'Unknown key.' { return "key_id « $keyId » inconnu du serveur, ou révoqué : vérifier activation.key_id dans deploy.json" }
        'Signature mismatch.' { return "secret incorrect pour la clé « $keyId » (copier-coller incomplet ? autre clé ?)" }
        'Stale or invalid timestamp.' { return "horloge de ce poste décalée de plus de 5 minutes : la resynchroniser (w32tm /resync)" }
    }
    $t = "HTTP $($Api.Code)"
    if ($msg -ne '') { $t += " : $msg" } elseif ($Api.Body -ne '') { $t += " : $($Api.Body)" }
    return "$t — key_id « $keyId », secret, horloge (±300 s) ou IP hors allowlist"
}

# ════════════════════════════════════════════════════════════════════════════
#  --init-api : enregistrer la clé API Admin, chiffrée
# ════════════════════════════════════════════════════════════════════════════
if ($InitApi) {
    Say 'Clé API Admin — enregistrement chiffré dans deploy.json'
    if (-not $ftpReady) { Die 'le secret de déploiement doit d''abord être validé par la connexion FTPS (compte initialisé par --init).' }
    $keyId = [string] (Get-Cfg $cfg.activation.key_id '')
    if ($keyId -eq '') { Die 'activation.key_id est vide dans deploy.json : y mettre le key_id de la clé créée dans le backend.' }
    Ok "key_id : $keyId"
    if ($apiEnc -ne '') { Warn2 'une clé est déjà enregistrée : elle sera remplacée.' }

    $plain = [string] $env:ASTRAL_API_SECRET
    if ($plain -ne '') {
        Note 'secret lu dans la variable ASTRAL_API_SECRET'
    } else {
        Write-Host "  Collez le secret de la clé « $keyId » (sk_…, affiché une seule fois par le backend)."
        Write-Host '  Saisie masquée — clic droit pour coller, puis Entrée.' -ForegroundColor DarkGray
        $plain = Read-Masked 'Secret de la clé API'
    }
    $plain = $plain.Trim()
    if ($plain -eq '') { Die 'aucun secret saisi — rien n''a été enregistré.' }
    if ($plain -notmatch '^sk_[A-Za-z0-9]{20,}$') { Warn2 'format inattendu (attendu : « sk_ » suivi de 40 caractères) — vérifiez le copier-coller.' }

    # Prouver la clé AVANT de l'enregistrer (lecture seule).
    $script:ApiSecret = $plain
    $api = Invoke-AdminApi 'GET' "/api/v1/admin/releases?product=$product" $null
    if ($api.Code -match '^2') {
        Ok "clé acceptée par le serveur d'activation (HTTP $($api.Code))"
    } elseif ($api.Code -match '^(401|403)$') {
        Die "clé refusée (HTTP $($api.Code)) — $(Get-ApiDenyReason $api). Rien n'a été enregistré."
    } else {
        Warn2 "contrôle non concluant (GET releases : $($api.Code)) — clé enregistrée sans preuve qu'elle est acceptée."
    }

    $blob = Protect-ApiSecret $plain $secret
    if ((Unprotect-ApiSecret $blob $secret) -ne $plain) { Die 'contrôle du chiffrement échoué — rien n''a été enregistré.' }

    # Remplacement ciblé dans le texte (même raison que --init : pas de
    # ConvertTo-Json, qui réécrirait tout le fichier).
    $raw = [System.IO.File]::ReadAllText($ConfigPath, [System.Text.Encoding]::UTF8)
    if ($raw -match '"secret_enc"\s*:\s*"[^"]*"') {
        $raw = [regex]::Replace($raw, '("secret_enc"\s*:\s*)"[^"]*"', { param($m) $m.Groups[1].Value + '"' + $blob + '"' })
    } elseif ($raw -match '"key_id"\s*:\s*"[^"]*"') {
        $raw = ([regex] '("key_id"\s*:\s*"[^"]*")').Replace($raw,
            [System.Text.RegularExpressions.MatchEvaluator] { param($m) $m.Groups[1].Value + ",`n        `"secret_enc`": `"$blob`"" }, 1)
    } else {
        Die 'clé activation.key_id introuvable dans deploy.json (voir tools\deploy.example.json).'
    }
    try { $null = $raw | ConvertFrom-Json } catch { Die 'deploy.json deviendrait illisible — rien n''a été enregistré.' }
    [System.IO.File]::WriteAllText($ConfigPath, $raw, (New-Object System.Text.UTF8Encoding($false)))
    Ok "clé chiffrée enregistrée : $ConfigPath (activation.secret_enc)"
    Write-Host ''
    Write-Host '  Elle sera déchiffrée à chaque publication par le secret de déploiement :'
    Write-Host '  rien d''autre à saisir. Si ce secret change (--init --force), refaire --init-api.'
    exit 0
}

# ════════════════════════════════════════════════════════════════════════════
#  SIGNATURE DES ARCHIVES — clé RSA rangée CHIFFRÉE dans deploy.json
# ════════════════════════════════════════════════════════════════════════════
# Même modèle que Toolbox et WSA (manifeste signé, clé publique épinglée dans
# le client), mais la clé privée n'est pas un fichier en clair : elle est
# chiffrée par le secret de déploiement (même schéma que la clé API, usage
# « signing-key » séparé), et ne vit que dans deploy.json, sur ce poste.
# Déchiffrée en mémoire à chaque publication, elle passe à build\signing.php
# par l'ENTRÉE STANDARD : jamais sur une ligne de commande, jamais sur disque.
$sigKeyId = [string] (Get-Cfg $cfg.signing.key_id 'smartermail-a')
$sigEnc = [string] $cfg.signing.key_enc
$updaterSrc = Join-Path $RepoRoot 'modules\servers\smartermail\lib\SmarterMailUpdater.php'

# PHP pour build\signing.php : même choix que package.ps1 (deploy.json « php »,
# sinon celui du PATH, sinon le plus récent de C:\php\*), avec openssl et zip.
function Get-SignerPhp {
    $exe = [string] (Get-Cfg $cfg.php '')
    if ($exe -eq '') {
        $cmd = Get-Command php -ErrorAction SilentlyContinue
        if ($cmd) { $exe = $cmd.Source }
        else {
            $dirs = @(Get-ChildItem -Path 'C:\php' -Directory -ErrorAction SilentlyContinue |
                Where-Object { Test-Path (Join-Path $_.FullName 'php.exe') } |
                Sort-Object -Descending { [int] (($_.Name -replace '[^0-9]', '') + '000').Substring(0, 3) })
            if ($dirs.Count -gt 0) { $exe = Join-Path $dirs[0].FullName 'php.exe' }
        }
    }
    if ($exe -eq '' -or -not (Test-Path $exe)) { Die 'aucun php.exe pour build\signing.php (renseigner « php » dans deploy.json).' }
    return $exe
}

function Invoke-Signer([string[]] $SignerArgs, [string] $Stdin = '') {
    $exe = Get-SignerPhp
    $a = @('-n', '-d', "extension_dir=$(Join-Path (Split-Path -Parent $exe) 'ext')",
        '-d', 'extension=openssl', '-d', 'extension=zip', (Join-Path $RepoRoot 'build\signing.php')) + $SignerArgs
    return Invoke-Native -FilePath $exe -ArgumentList $a -StandardInput $Stdin
}

function Get-SignerWhy($r) { return (($r.Out + ' ' + $r.Err) -replace '\s+', ' ').Trim() }

# ════════════════════════════════════════════════════════════════════════════
#  --init-signing : créer (ou ré-épingler) la clé de signature
# ════════════════════════════════════════════════════════════════════════════
# Rejouable sans risque : si une clé est déjà enregistrée, elle n'est PAS
# remplacée — seule sa clé publique est (ré)épinglée dans le module. Changer de
# clé ferait refuser la mise à jour suivante par tout le parc : c'est une
# rotation, à faire à la main (tools\DEPLOY.md).
if ($InitSigning) {
    Say 'Clé de signature des archives'
    if (-not $ftpReady) { Die 'le secret de déploiement doit d''abord être validé par la connexion FTPS (compte initialisé par --init).' }

    if ($sigEnc -ne '') {
        $priv = Unprotect-ApiSecret $sigEnc $secret 'signing-key'
        if ($null -eq $priv) { Die 'signing.key_enc ne se déchiffre pas avec ce secret de déploiement — rien n''a été modifié.' }
        Ok "clé existante conservée : $sigKeyId (rien n'est régénéré)"
        $pub = Invoke-Signer @('public') $priv
        if ($pub.ExitCode -ne 0) { Die "clé enregistrée illisible : $(Get-SignerWhy $pub)" }
        $pubPem = $pub.Out
    } else {
        $g = Invoke-Signer @('genkey', $sigKeyId)
        if ($g.ExitCode -ne 0) { Die "génération impossible : $(Get-SignerWhy $g)" }
        try { $kp = $g.Out | ConvertFrom-Json } catch { Die 'réponse de build\signing.php illisible — rien n''a été enregistré.' }
        $priv = [string] $kp.private_pem
        $pubPem = [string] $kp.public_pem
        $blob = Protect-ApiSecret $priv $secret 'signing-key'
        if ((Unprotect-ApiSecret $blob $secret 'signing-key') -ne $priv) { Die 'contrôle du chiffrement échoué — rien n''a été enregistré.' }

        # deploy.json D'ABORD : une clé épinglée dont la partie privée serait
        # perdue ne servirait à rien ; l'inverse se répare en relançant.
        $raw = [System.IO.File]::ReadAllText($ConfigPath, [System.Text.Encoding]::UTF8)
        $block = "`"signing`": {`n        `"key_id`": `"$sigKeyId`",`n        `"key_enc`": `"$blob`"`n    }"
        if ($raw -match '"signing"\s*:\s*\{[^{}]*\}') {
            $raw = [regex]::Replace($raw, '"signing"\s*:\s*\{[^{}]*\}', { param($m) $block })
        } else {
            $end = $raw.LastIndexOf('}')
            if ($end -lt 0) { Die 'deploy.json inattendu — rien n''a été enregistré.' }
            $raw = $raw.Substring(0, $end).TrimEnd() + ",`n    $block`n}`n"
        }
        try { $chk = $raw | ConvertFrom-Json } catch { Die 'deploy.json deviendrait illisible — rien n''a été enregistré.' }
        if ([string] $chk.signing.key_enc -ne $blob) { Die 'contrôle de deploy.json échoué — rien n''a été enregistré.' }
        [System.IO.File]::WriteAllText($ConfigPath, $raw, (New-Object System.Text.UTF8Encoding($false)))
        Ok "clé privée CHIFFRÉE enregistrée : $ConfigPath (signing.key_enc)"
    }

    $p = Invoke-Signer @('pin', $updaterSrc, $sigKeyId) $pubPem
    if ($p.ExitCode -ne 0) { Die "épinglage impossible : $(Get-SignerWhy $p)" }
    Ok $p.Out.Trim()
    $c = Invoke-Signer @('check', $updaterSrc, $sigKeyId) $priv
    if ($c.ExitCode -ne 0) { Die "contrôle croisé échoué : $(Get-SignerWhy $c)" }
    Ok $c.Out.Trim()

    Write-Host ''
    Write-Host '  À faire maintenant :'
    Write-Host '    1. Commiter modules\servers\smartermail\lib\SmarterMailUpdater.php (clé PUBLIQUE).'
    Write-Host '       Les installations ne vérifient qu''avec les clés de LEUR version : la première'
    Write-Host '       mise à jour vérifiée sera celle qui part DEPUIS une version contenant cette clé.'
    Write-Host '    2. Sauvegarder deploy.json en lieu sûr : c''est la SEULE copie de la clé privée'
    Write-Host '       (chiffrée — inutilisable sans le secret de déploiement). Perdue, il faudrait'
    Write-Host '       une nouvelle clé, donc une rotation.'
    exit 0
}

# ════════════════════════════════════════════════════════════════════════════
#  ÉTAT EN LIGNE  (--check)
# ════════════════════════════════════════════════════════════════════════════
if ($Check) {
    Say 'Racine du compte FTP'
    $r = Invoke-Ftp @((Get-FtpUrl '' ''))
    if ($r.ExitCode -ne 0) { Die "listage impossible — $(Get-CurlHint $r)" }
    $root = $r.Out.TrimEnd()
    if ($root -eq '') { Note '(vide)' } else { $root -split "`r?`n" | ForEach-Object { Write-Host "  $_" } }

    # Sonde d'écriture : EXACTEMENT les opérations d'une publication (envoi
    # sous .part, renommage, relecture, suppression), sur un fichier jetable.
    # Prouve les permissions du compte sans toucher aux archives ni rien
    # déclarer : la première vraie publication ne découvre plus rien.
    Say "Sonde d'écriture · /$remoteDir"
    $probeName = '.deploy-probe-' + [guid]::NewGuid().ToString('N').Substring(0, 8)
    $pp = $(if ($remoteDir -eq '') { '' } else { "$remoteDir/" })
    $probeLocal = [System.IO.Path]::GetTempFileName()
    $probeBack = [System.IO.Path]::GetTempFileName()
    [System.IO.File]::WriteAllText($probeLocal, "sonde tools/deploy.ps1 $([DateTime]::UtcNow.ToString('o'))`n")
    $r = Invoke-Ftp @('--ftp-create-dirs', '-T', $probeLocal, (Get-FtpUrl $remoteDir "$probeName.part"))
    if ($r.ExitCode -ne 0) { Die "écriture refusée — $(Get-CurlHint $r)" }
    $r = Invoke-FtpCommands @("RNFR $pp$probeName.part", "RNTO $pp$probeName")
    if ($r.ExitCode -ne 0) {
        Invoke-FtpCommands @("*DELE $pp$probeName.part") | Out-Null
        Die "renommage refusé — $(Get-CurlHint $r)"
    }
    $r = Invoke-Ftp @('-o', $probeBack, (Get-FtpUrl $remoteDir $probeName))
    $same = ($r.ExitCode -eq 0 -and (Get-Sha256 $probeBack) -eq (Get-Sha256 $probeLocal))
    $d = Invoke-FtpCommands @("DELE $pp$probeName")
    Remove-Item -LiteralPath $probeLocal, $probeBack -Force -ErrorAction SilentlyContinue
    if (-not $same) { Die "relecture de la sonde impossible ou différente — $(Get-CurlHint $r)" }
    if ($d.ExitCode -ne 0) { Die "suppression refusée — $(Get-CurlHint $d) (fichier $probeName laissé sur le serveur)" }
    Ok 'envoi, renommage, relecture et suppression autorisés'

    $checkChannels = @($channels | Where-Object { $_ -eq $Channel -or -not [string]::IsNullOrEmpty([string] $cfg.git.branches.$_) })
    $exposed = $false
    foreach ($ch in $checkChannels) {
        $dir = (Resolve-Template $ftpPathTpl $ch '').Trim('/')
        Say "Canal $ch · /$dir"
        $names = @(Get-FtpNames $dir)
        if ($names.Count -eq 0) { Note '(aucun fichier)'; continue }
        $r = Invoke-Ftp @((Get-FtpUrl $dir ''))
        if ($r.ExitCode -eq 0) { $r.Out.TrimEnd() -split "`r?`n" | ForEach-Object { Write-Host "  $_" } }
        foreach ($n in $names) {
            if ($n -like '*.part') { Warn2 "$n : envoi interrompu, à supprimer" }
            elseif ($n -notlike 'smartermail-*.zip') { Warn2 "$n : fichier étranger aux archives" }
        }
        $zips = @($names | Where-Object { $_ -like 'smartermail-*.zip' })
        if ($zips.Count -gt 0 -and -not (Test-NotPublic $ch $zips[0])) { $exposed = $true }
    }

    Say 'Versions déclarées au serveur d''activation'
    if ($script:ApiSecret -eq '') {
        Note "$(Get-ApiSecretHint) — non vérifié."
    } else {
        $api = Invoke-AdminApi 'GET' "/api/v1/admin/releases?product=$product" $null
        Write-Host "  HTTP $($api.Code)"
        if ($api.Body -ne '') { Write-Host "  $($api.Body)" }
    }
    if ($exposed) { exit 1 }
    exit 0
}

# ════════════════════════════════════════════════════════════════════════════
#  GARDES GIT — avant de construire quoi que ce soit
# ════════════════════════════════════════════════════════════════════════════
Say 'Contrôles git'

$headSha = (Invoke-Git @('rev-parse', 'HEAD')).Out.Trim()
if ($headSha -notmatch '^[0-9a-f]{40}$') { Die "$RepoRoot n'est pas un dépôt git utilisable (git introuvable ?)." }
$branch = (Invoke-Git @('rev-parse', '--abbrev-ref', 'HEAD')).Out.Trim()
$commit = (Invoke-Git @('rev-parse', '--short', 'HEAD')).Out.Trim()
$dirty = (Invoke-Git @('status', '--porcelain')).Out.Trim()

$expected = $null
if ($cfg.git -and $cfg.git.branches) { $expected = [string] $cfg.git.branches.$Channel }

if (-not [string]::IsNullOrWhiteSpace($expected)) {
    if ($branch -ne $expected) {
        Die "Le canal « $Channel » se publie depuis « $expected », or vous êtes sur « $branch » (git.auto_switch désactivé : git checkout $expected)."
    }
    Ok "branche $branch (attendue pour $Channel)"
} else {
    Warn2 "Aucune branche imposée pour « $Channel » — publication depuis « $branch »."
}

if ($dirty -ne '') {
    if ($cfg.git.require_clean) {
        Write-Host $dirty
        Die 'Dépôt sale. Un artefact publié depuis des modifications non commitées est introuvable ensuite.'
    }
    Warn2 "dépôt NON propre (git.require_clean = false) · commit $commit"
} else {
    Ok "dépôt propre · commit $commit"
}

# ════════════════════════════════════════════════════════════════════════════
#  VERSION, TAG, ET CE QUI EST POUSSÉ
# ════════════════════════════════════════════════════════════════════════════
$main = Join-Path $RepoRoot 'modules\servers\smartermail\smartermail.php'
$src = Get-Content -Raw -Encoding UTF8 $main
if ($src -notmatch "'MODVersion'\s*=>\s*'([0-9][0-9.]*)'") { Die 'MODVersion illisible.' }
$version = $Matches[1]
Ok "version $version"

# ─── Tag v<version> et dépôt distant ─────────────────────────────────────
# Le tag est ce qui permettra, dans un an, de régénérer EXACTEMENT la version
# à laquelle un client hors fenêtre a encore droit. Un commit ou un tag qui
# n'existe que sur ce poste ne garantit rien : la traçabilité disparaît avec
# le disque. D'où : tag créé ICI (git.auto_tag) et poussé ICI (git.auto_push)
# — après une construction réussie, avant tout téléversement : un échec de
# construction ne laisse aucun tag désignant une version jamais publiée, et
# aucune archive ne devient téléchargeable sans que son source soit sur GitHub.
$autoTag = [bool] (Get-Cfg $cfg.git.auto_tag $true)
$autoPush = [bool] (Get-Cfg $cfg.git.auto_push $true)
$wantTag = $autoTag -or [bool] $cfg.git.require_tag
$wantPushed = $autoPush -or [bool] $cfg.git.require_pushed
$tagName = "v$version"

if ($wantPushed -and $branch -eq 'HEAD') { Die 'HEAD détachée : aucune branche à pousser. Placez-vous sur la branche du canal.' }

# État du dépôt distant en UN aller-retour (branche + tag, tag annoté
# « déroulé » par ^{}), puis fetch seulement si la branche distante désigne
# un commit inconnu ici.
function Get-RemoteState {
    $s = [pscustomobject]@{ Error = ''; Branch = ''; HeadPushed = $false; FastForward = $false; Tag = '' }
    $lr = Invoke-Git @('ls-remote', $gitRemote, "refs/heads/$branch", "refs/tags/$tagName", "refs/tags/$tagName^{}")
    if ($lr.ExitCode -ne 0) { $s.Error = "git ls-remote $gitRemote impossible : $(Get-GitWhy $lr)"; return $s }
    $plain = ''; $peeled = ''
    foreach ($l in ($lr.Out -split "`r?`n")) {
        $p = @($l.Trim() -split '\s+')
        if ($p.Count -lt 2) { continue }
        if ($p[1] -eq "refs/heads/$branch") { $s.Branch = $p[0] }
        elseif ($p[1] -eq "refs/tags/$tagName") { $plain = $p[0] }
        elseif ($p[1] -eq "refs/tags/$tagName^{}") { $peeled = $p[0] }
    }
    $s.Tag = $(if ($peeled -ne '') { $peeled } else { $plain })
    if ($s.Branch -eq '') { $s.FastForward = $true; return $s }   # branche encore absente du distant
    if ($s.Branch -eq $headSha) { $s.HeadPushed = $true; $s.FastForward = $true; return $s }
    $f = Invoke-Git @('fetch', '--quiet', $gitRemote, $branch)
    if ($f.ExitCode -ne 0) { $s.Error = "git fetch $gitRemote $branch impossible : $(Get-GitWhy $f)"; return $s }
    $s.HeadPushed = (Invoke-Git @('merge-base', '--is-ancestor', $headSha, $s.Branch)).ExitCode -eq 0
    $s.FastForward = $s.HeadPushed -or (Invoke-Git @('merge-base', '--is-ancestor', $s.Branch, $headSha)).ExitCode -eq 0
    return $s
}

# Références qu'il reste à pousser, d'après un état distant.
function Get-PushRefs($s) {
    $refs = @()
    if (-not $s.HeadPushed) { $refs += "HEAD:refs/heads/$branch" }
    if ($wantTag -and $s.Tag -ne $headSha) { $refs += "refs/tags/$tagName" }
    return $refs
}

function Stop-TagElsewhere([string] $Sha, [string] $Where, [string] $Hint = '') {
    Write-Host ''
    Write-Host "  Le tag $tagName existe déjà $Where, sur le commit $($Sha.Substring(0, 7)) — pas sur $commit." -ForegroundColor Red
    Write-Host '  Une version ne se republie pas depuis un autre commit : augmentez'
    Write-Host '  MODVersion (modules\servers\smartermail\smartermail.php), commitez, relancez.'
    if ($Hint -ne '') { Write-Host "  $Hint" -ForegroundColor DarkGray }
    exit 1
}

# 1. Tag local
$tagLocal = (Invoke-Git @('rev-parse', '-q', '--verify', "refs/tags/$tagName^{commit}")).Out.Trim()

# 2. Dépôt distant
$remoteState = $null
if (-not $wantPushed) {
    Note 'git.auto_push et git.require_pushed désactivés : dépôt distant non consulté.'
} elseif ($Offline) {
    Note "hors ligne : $gitRemote non consulté."
} else {
    $remoteState = Get-RemoteState
    if ($remoteState.Error -ne '') {
        if (-not $DryRun) { Die $remoteState.Error }
        Warn2 "$($remoteState.Error) — état distant non vérifié."
        $remoteState = $null
    }
}
if ($remoteState -and $remoteState.Tag -ne '' -and $remoteState.Tag -ne $headSha) {
    Stop-TagElsewhere $remoteState.Tag "sur $gitRemote"
}
if ($tagLocal -ne '' -and $tagLocal -ne $headSha) {
    Stop-TagElsewhere $tagLocal 'sur ce poste' "(Tag resté local d'un essai abandonné, jamais publié ? Le retirer : git tag -d $tagName)"
}
# Tag poussé d'ailleurs (autre poste, interface GitHub) : on le récupère
# plutôt que d'en créer un second, différent, que le distant refuserait.
if ($remoteState -and $tagLocal -eq '' -and $remoteState.Tag -eq $headSha) {
    $tf = Invoke-Git @('fetch', '--quiet', $gitRemote, "refs/tags/${tagName}:refs/tags/$tagName")
    if ($tf.ExitCode -ne 0) { Die "récupération du tag $tagName depuis $gitRemote impossible : $(Get-GitWhy $tf)" }
    $tagLocal = $headSha
}

# 3. Ce qui est fait, ce qui reste à faire
if ($tagLocal -ne '') {
    Ok "tag $tagName sur $commit"
} elseif ($autoTag) {
    if ($dirty -ne '') {
        if (-not $DryRun) { Die "git.auto_tag : le tag désignerait $commit, qui ne correspond pas à une archive construite depuis un dépôt sale." }
        Warn2 'dépôt sale : en publication réelle, le tag ne serait pas créé (refus).'
    }
    Note "tag $tagName absent — créé sur $commit une fois l'archive construite"
} elseif ($cfg.git.require_tag) {
    Write-Host ''
    Write-Host "  Le commit $commit ne porte pas le tag « $tagName »." -ForegroundColor Red
    Write-Host '  (git.auto_tag = false : le créer vous-même, ou activer git.auto_tag.)'
    Write-Host ''
    Write-Host "    git tag -a $tagName -m `"SmarterMail $version`""
    exit 1
}

if ($remoteState) {
    $how = $(if ($autoPush) { 'poussé automatiquement avant le téléversement' } else { 'à pousser : le script attendra avant le téléversement' })
    # En RETARD sur le distant (le commit y est, mais d'autres l'ont suivi) :
    # ce serait une version périmée. Ne survient qu'avec git.auto_pull
    # désactivé, ou si GitHub a bougé depuis la mise à jour du début.
    $late = 0
    if ($remoteState.HeadPushed -and $remoteState.Branch -ne $headSha) {
        $n = (Invoke-Git @('rev-list', '--count', "$headSha..$($remoteState.Branch)")).Out.Trim()
        if ($n -match '^\d+$') { $late = [int] $n }
    }
    if ($late -gt 0) {
        $why = "$gitRemote/$branch a $late commit(s) de plus que ce poste : la version construite serait PÉRIMÉE"
        if (-not $DryRun) { Die "$why. Mettez la branche à jour (git pull, ou git.auto_pull = true), puis relancez. Rien n'a été construit." }
        Warn2 "$why — en publication réelle : refus."
    } elseif ($remoteState.HeadPushed) {
        Ok "commit $commit présent sur $gitRemote/$branch"
    } elseif (-not $remoteState.FastForward) {
        Die "$gitRemote/$branch contient des commits absents de ce poste : récupérez-les (git pull), puis relancez. Rien n'a été construit."
    } else {
        Note "commit $commit absent de $gitRemote/$branch — $how"
    }
    if ($wantTag) {
        if ($remoteState.Tag -eq $headSha) { Ok "tag $tagName présent sur $gitRemote" }
        else { Note "tag $tagName absent de $gitRemote — $how" }
    }
}

# ════════════════════════════════════════════════════════════════════════════
#  API ADMIN — prête AVANT de construire, taguer, pousser ou téléverser
# ════════════════════════════════════════════════════════════════════════════
# Sans elle, la publication s'arrêterait APRÈS le push du tag et l'envoi de
# l'archive : une version taguée, en ligne, mais invisible des modules.
if (-not $Offline) {
    Say 'Serveur d''activation'
    if ($script:ApiSecret -eq '') {
        if (-not $DryRun) {
            Write-Host "  $(Get-ApiSecretHint) : la release ne pourrait pas être déclarée." -ForegroundColor Red
            Die 'rien n''a été construit, tagué, poussé ni téléversé.'
        }
        Note "$(Get-ApiSecretHint) — obligatoire pour la publication réelle."
    } else {
        $src = $(if ($env:ASTRAL_API_SECRET) { 'variable ASTRAL_API_SECRET' } else { 'deploy.json, déchiffrée' })
        Ok "clé API « $([string] $cfg.activation.key_id) » ($src)"
        # Lecture seule : prouve secret, key_id, horloge et allowlist IP.
        $api = Invoke-AdminApi 'GET' "/api/v1/admin/releases?product=$product" $null
        if ($api.Code -match '^2') {
            Ok "API Admin joignable et signature acceptée (HTTP $($api.Code))"
        } elseif ($api.Code -match '^(401|403)$') {
            $m = "API Admin : refus (HTTP $($api.Code)) — $(Get-ApiDenyReason $api)."
            if (-not $DryRun) { Die "$m Rien n'a été publié." }
            Warn2 $m
        } else {
            # Route de LECTURE absente ou en panne : la déclaration (POST)
            # peut tout de même exister — on n'en fait pas un refus.
            Warn2 "API Admin : GET releases répond $($api.Code) — la déclaration n'est pas pré-vérifiée."
        }
    }
}

$encoder = [string] (Get-Cfg $cfg.ioncube.encoder '')
$generation = [string] (Get-Cfg $cfg.ioncube.generation 'legacy')
$phpTarget = [string] (Get-Cfg $cfg.ioncube.php_target '8.1')

# Nom que package.ps1 donnera à l'archive : il ne dépend que de la version
# et de l'encodage, donc connu AVANT de construire.
$suffix = $(if ([string]::IsNullOrWhiteSpace($encoder)) { '-SOURCE' } else { "-php$($phpTarget -replace '\.','')" })
$zipName = "smartermail-$version$suffix.zip"

# ════════════════════════════════════════════════════════════════════════════
#  DÉJÀ EN LIGNE ? — avant de construire : un refus coûte une seconde
# ════════════════════════════════════════════════════════════════════════════
$online = @()
if ($ftpReady) {
    Say "Cible FTPS · /$remoteDir"
    $online = @(Get-FtpNames $remoteDir)
    if ($online -contains $zipName) {
        if (-not $Force) {
            Die "« $zipName » est déjà en ligne. Un artefact publié ne doit pas changer sous les clients qui l'ont déjà. Bumpez la version, ou --force si vous savez ce que vous faites."
        }
        Warn2 "« $zipName » est déjà en ligne : il sera REMPLACÉ (--force)."
    } else {
        Ok "« $zipName » absent du canal : publication possible ($($online.Count) fichier(s) déjà présent(s))"
    }
}

# ════════════════════════════════════════════════════════════════════════════
#  SIGNATURE — avant de construire : une clé absente ou inconnue du parc
#  coûte une seconde, pas un encodage
# ════════════════════════════════════════════════════════════════════════════
# En publication réelle, chaque défaut est BLOQUANT : une archive non signée,
# ou signée par une clé que le parc ne connaît pas, serait refusée par toutes
# les installations. En essai (--dry-run), il n'est qu'un avis.
$script:SigningPem = ''
function Stop-Signing([string] $Why) {
    if (-not $DryRun) { Die $Why }
    Warn2 "$Why — essai seulement : archive NON signée."
}

if ($Offline) {
    Note 'hors ligne : aucun secret saisi, archive NON signée (essai seulement).'
} else {
    Say "Signature des archives · key_id $sigKeyId"
    if ($sigEnc -eq '') {
        Stop-Signing 'aucune clé de signature — une fois : tools\deploy.bat --init-signing'
    } elseif ($secret -eq '') {
        Stop-Signing 'clé de signature enregistrée, mais le secret de déploiement n''a pas été saisi'
    } else {
        $pem = Unprotect-ApiSecret $sigEnc $secret 'signing-key'
        if ($null -eq $pem) {
            Stop-Signing 'signing.key_enc ne se déchiffre pas avec ce secret de déploiement (secret changé, ou valeur altérée)'
        } else {
            # 1. La clé est-elle épinglée dans le module qu'on s'apprête à construire ?
            $c = Invoke-Signer @('check', $updaterSrc, $sigKeyId) $pem
            if ($c.ExitCode -ne 0) {
                Stop-Signing "clé non épinglée dans ce module : $(Get-SignerWhy $c)"
            } else {
                Ok 'clé déchiffrée en mémoire, épinglée dans le module construit'

                # 2. Les installations EXISTANTES la connaissent-elles ? Elles
                #    vérifient avec les clés de LEUR version : celle de la
                #    release précédente (plus haut tag v* inférieur à celle-ci).
                $prev = $null
                foreach ($t in @((Invoke-Git @('tag', '--list', 'v*')).Out -split "`r?`n")) {
                    $t = $t.Trim()
                    if ($t -notmatch '^v(\d+\.\d+(\.\d+)*)$') { continue }
                    $tv = [version] $Matches[1]
                    if ($tv -lt [version] $version -and ($null -eq $prev -or $tv -gt $prev.V)) { $prev = @{ T = $t; V = $tv } }
                }
                $known = $true
                if ($null -ne $prev) {
                    $old = Invoke-Git @('show', "$($prev.T):modules/servers/smartermail/lib/SmarterMailUpdater.php")
                    if ($old.ExitCode -ne 0 -or $old.Out -notmatch '@signing-keys-begin') {
                        Note "$($prev.T) ne vérifie pas les signatures : la mise à jour depuis $($prev.T) ne sera pas vérifiée (vérification à partir de la suivante)."
                    } elseif ($old.Out -match ("'" + [regex]::Escape($sigKeyId) + "'\s*=>")) {
                        Ok "les installations en $($prev.T) connaissent cette clé : elles vérifieront l'archive"
                    } else {
                        $known = $false
                        Stop-Signing "les installations en $($prev.T) ne connaissent PAS la clé « $sigKeyId » : elles refuseraient cette mise à jour"
                    }
                }
                if ($known) { $script:SigningPem = $pem }
            }
        }
    }
}

# ════════════════════════════════════════════════════════════════════════════
#  CONSTRUCTION
# ════════════════════════════════════════════════════════════════════════════
Say 'Construction'

if (@('current', 'legacy', 'obsolete') -notcontains $generation) {
    Die "ioncube.generation « $generation » inconnue (current | legacy | obsolete)."
}

if ([string]::IsNullOrWhiteSpace($encoder)) {
    Write-Host '  Aucun encodeur ionCube dans deploy.json (ioncube.encoder).' -ForegroundColor Red
    Write-Host '  Sans encodage, package.ps1 produit une archive « -SOURCE » qui contient'
    Write-Host '  le code EN CLAIR. La publier reviendrait à donner le produit.'
    if (-not $DryRun) { exit 1 }
    Warn2 'Mode --dry-run : construction NON ENCODÉE, rien ne sera téléversé.'
}

$pkg = Join-Path $RepoRoot 'build\package.ps1'

# Splatting par TABLE DE HACHAGE, jamais par tableau : un tableau est passé en
# arguments POSITIONNELS, et package.ps1 déclare $PhpTarget en position 0 —
# « -Channel » s'y retrouvait comme valeur de version PHP, produisant une
# archive « smartermail-1.28.0-php-Channel.zip ». Attrapé au premier essai réel.
$pkgArgs = @{ Channel = $Channel }
if ([string]::IsNullOrWhiteSpace($encoder)) {
    $pkgArgs['SkipEncode'] = $true
} else {
    $pkgArgs['PhpTarget'] = $phpTarget
    $pkgArgs['Encoder'] = $encoder
    $pkgArgs['EncoderGeneration'] = $generation
    # Couples PHP/Loader sous lesquels l'archive doit se CHARGER (bloquant).
    $rt = @($cfg.ioncube.runtime_tests | Where-Object { $_ -and $_.php -and $_.loader } |
        ForEach-Object { "$($_.php)|$($_.loader)" })
    if ($rt.Count -gt 0) { $pkgArgs['RuntimeTests'] = $rt }
}
$php = [string] (Get-Cfg $cfg.php '')
if ($php -ne '') { $pkgArgs['Php'] = $php }
# Clé privée EN MÉMOIRE (paramètre d'un script du même processus) : jamais
# écrite, jamais visible dans la liste des processus.
if ($script:SigningPem -ne '') {
    $pkgArgs['SigningKeyPem'] = $script:SigningPem
    $pkgArgs['SigningKeyId'] = $sigKeyId
}
if (-not $DryRun) { $pkgArgs['RequireSignature'] = $true }

& $pkg @pkgArgs
if ($LASTEXITCODE -ne 0) { Die 'La construction a échoué — rien n''a été publié.' }

$zipPath = Join-Path $RepoRoot "dist\$zipName"
if (-not (Test-Path $zipPath)) { Die "Archive attendue introuvable : $zipPath" }
Ok "archive : $zipName"

# ════════════════════════════════════════════════════════════════════════════
#  REFUS DE PUBLIER UNE ARCHIVE NON ENCODÉE
# ════════════════════════════════════════════════════════════════════════════
if ($zipName -like '*-SOURCE*') {
    if (-not $DryRun) {
        Die 'Archive NON ENCODÉE : publication refusée. Renseignez ioncube.encoder.'
    }
    Warn2 'Archive non encodée — en --dry-run, donc sans conséquence.'
}

if ($DryRun) {
    Say $(if ($Offline) { 'Arrêt (--offline)' } else { 'Arrêt (--dry-run)' })
    if ($tagLocal -eq '' -and $autoTag) { Note "aurait créé le tag : $tagName sur $commit" }
    if ($remoteState) {
        $refs = @(Get-PushRefs $remoteState)
        if ($refs.Count -gt 0) {
            $verb = $(if ($autoPush) { 'aurait poussé    ' } else { 'aurait attendu   ' })
            Note "$verb : $gitRemote $($refs -join ' ')"
        }
    }
    Note "aurait téléversé  : ftps://${ftpHost}/$remoteDir/$zipName"
    Note "aurait déclaré    : $product $version (canal $Channel)"
    if (-not $ftpReady -and -not $Offline) { Warn2 'connexion FTPS NON testée lors de cet essai.' }
    exit 0
}

# ════════════════════════════════════════════════════════════════════════════
#  TAG ET PUSH — après une construction réussie, avant tout téléversement
# ════════════════════════════════════════════════════════════════════════════
if ($tagLocal -eq '' -and $autoTag) {
    Say "Tag $tagName"
    $t = Invoke-Git @('tag', '-a', $tagName, '-m', "SmarterMail $version", $headSha)
    if ($t.ExitCode -ne 0) { Die "création du tag impossible : $(Get-GitWhy $t)" }
    $tagLocal = $headSha
    Ok "tag annoté $tagName créé sur $commit"
}

# Attend que le commit et le tag soient sur le dépôt distant : vérifie, et
# sinon fait une PAUSE (Entrée = revérifier) le temps de pousser à la main.
function Wait-Pushed {
    while ($true) {
        # Un commit pendant la pause : l'archive construite ne correspondrait
        # plus au commit poussé et tagué.
        if ((Invoke-Git @('rev-parse', 'HEAD')).Out.Trim() -ne $headSha) {
            Die "HEAD a changé pendant l'attente : l'archive construite ne correspond plus. Relancer — rien n'a été téléversé."
        }
        $s = Get-RemoteState
        if ($s.Error -eq '') {
            if ($s.Tag -ne '' -and $s.Tag -ne $headSha) { Stop-TagElsewhere $s.Tag "sur $gitRemote" }
            $refs = @(Get-PushRefs $s)
            if ($refs.Count -eq 0) {
                Ok "commit $commit$(if ($wantTag) { " et tag $tagName" }) présents sur $gitRemote"
                return
            }
            if (-not $s.FastForward) { Die "$gitRemote/$branch a reçu des commits absents d'ici : récupérez-les (git pull), puis relancez. Rien n'a été téléversé." }
            $todo = @()
            if (-not $s.HeadPushed) { $todo += $branch }
            if ($wantTag -and $s.Tag -ne $headSha) { $todo += $tagName }
            $why = "manque sur $gitRemote : $($todo -join ', ')"
        } else {
            $why = $s.Error
            $todo = @($branch)
            if ($wantTag) { $todo += $tagName }
        }
        if ([Console]::IsInputRedirected) { Die "$why — pas de console pour attendre un push manuel. Rien n'a été téléversé." }
        Write-Host ''
        Write-Host "  En attente du push — $why" -ForegroundColor Yellow
        Write-Host '  Dans un autre terminal (ou votre client git) :'
        Write-Host ''
        Write-Host "    git push $gitRemote $($todo -join ' ')" -ForegroundColor White
        Write-Host ''
        $ans = Read-Host '  Entrée : vérifier de nouveau  ·  A : abandonner'
        if ($null -eq $ans -or $ans.Trim() -match '^[aAqQ]') {
            Die "abandon — rien n'a été téléversé. Le tag local $tagName reste : relancer reprendra au push."
        }
    }
}

if ($wantPushed) {
    Say "Push vers $gitRemote"
    $s = Get-RemoteState
    $refs = $(if ($s.Error -eq '') { @(Get-PushRefs $s) } else { @() })
    if ($s.Error -eq '' -and $refs.Count -gt 0 -and $autoPush) {
        # --atomic : branche ET tag, ou rien — jamais un tag publié sans son
        # commit, ni l'inverse.
        $p = Invoke-Git (@('push', '--atomic', '--porcelain', $gitRemote) + $refs)
        if ($p.ExitCode -eq 0) { Ok "poussé : $($refs -join ' ')" }
        else { Warn2 "git push refusé : $(Get-GitWhy $p)" }
    } elseif ($s.Error -ne '') {
        Warn2 $s.Error
    }
    Wait-Pushed
}

# ════════════════════════════════════════════════════════════════════════════
#  TÉLÉVERSEMENT : nom temporaire → relecture → renommage
# ════════════════════════════════════════════════════════════════════════════
Say 'Téléversement FTPS'

# Envoyée sous « .part », l'archive ne porte son vrai nom qu'une fois PROUVÉE
# identique : un transfert tronqué ne peut jamais être servi à un client
# payant sous le nom d'une version officielle.
$part = "$zipName.part"
$prefix = $(if ($remoteDir -eq '') { '' } else { "$remoteDir/" })

$r = Invoke-Ftp @('--ftp-create-dirs', '--max-time', '900', '-T', $zipPath, (Get-FtpUrl $remoteDir $part))
if ($r.ExitCode -ne 0) { Die "envoi impossible — $(Get-CurlHint $r)" }
Ok "envoyé sous $part"

# Relecture complète. Code 56 (canal de données TLS fermé sèchement, lu ainsi
# par Schannel) : on relit — l'empreinte tranchera, jamais l'optimisme.
$localSha = Get-Sha256 $zipPath
$back = [System.IO.Path]::GetTempFileName()
try {
    for ($try = 1; ; $try++) {
        $r = Invoke-Ftp @('--max-time', '900', '-o', $back, (Get-FtpUrl $remoteDir $part))
        if ($r.ExitCode -eq 0 -and (Get-Sha256 $back) -eq $localSha) { break }
        if ($try -ge 3) {
            Invoke-FtpCommands @("*DELE $prefix$part") | Out-Null
            if ($r.ExitCode -ne 0) { Die "relecture impossible — $(Get-CurlHint $r) ; copie distante supprimée." }
            Die "la copie distante diffère de l'original (sha256) ; elle a été supprimée."
        }
    }
} finally { Remove-Item -LiteralPath $back -Force -ErrorAction SilentlyContinue }
Ok "relu et identique · sha256 $($localSha.Substring(0, 16))…"

# Renommage. Là où le serveur refuse d'écraser par un renommage, --force
# supprime d'abord l'ancienne archive.
$r = Invoke-FtpCommands @("RNFR $prefix$part", "RNTO $prefix$zipName")
if ($r.ExitCode -ne 0 -and $Force) {
    $r = Invoke-FtpCommands @("*DELE $prefix$zipName", "RNFR $prefix$part", "RNTO $prefix$zipName")
}
if ($r.ExitCode -ne 0) { Die "renommage de $part en $zipName impossible — $(Get-CurlHint $r)" }
if (@(Get-FtpNames $remoteDir) -notcontains $zipName) { Die "$zipName introuvable après renommage." }
Ok "en ligne : /$remoteDir/$zipName"

# ════════════════════════════════════════════════════════════════════════════
#  DÉCLARATION DE LA RELEASE
# ════════════════════════════════════════════════════════════════════════════
Say 'Déclaration au serveur d''activation'

# Clé API : exigée dès le début (section « Serveur d'activation »).
#
# L'ARTEFACT est déclaré avec la version : nom de fichier, taille et empreinte.
# Sans lui, le serveur sait qu'une version existe mais pas quel fichier la
# représente — le bouton « Télécharger le module » de l'espace client répond
# alors « no_artifact » plutôt que de servir un lien. Les trois valeurs sont
# celles qui viennent d'être vérifiées après l'envoi FTPS, pas des valeurs
# recalculées : on déclare exactement ce qui est en ligne.
$api = Invoke-AdminApi 'POST' '/api/v1/admin/releases' ([ordered]@{
        product = $product
        channel = $Channel
        version = $version
        file    = $zipName
        size    = (Get-Item $zipPath).Length
        sha256  = $localSha
    })
if ($api.Code -notmatch '^2') {
    if ($api.Code -match '^(401|403)$') { Write-Host "  $(Get-ApiDenyReason $api)" }
    elseif ($api.Body -ne '') { Write-Host "  $($api.Body)" }
    Die "déclaration refusée (HTTP $($api.Code)) — le fichier, lui, est en ligne (aucun module ne le voit encore). Une fois corrigé : tools\deploy.bat $Channel --force (tag et push déjà faits, la relance les reconnaît)."
}
Ok "version $version déclarée sur le canal $Channel (HTTP $($api.Code))"

# ════════════════════════════════════════════════════════════════════════════
#  VÉRIFICATIONS APRÈS PUBLICATION
# ════════════════════════════════════════════════════════════════════════════
Say 'Vérifications'

$publicOk = Test-NotPublic $Channel $zipName

# Facultatif : prouver la chaîne complète (signature → CDN → files_root →
# livraison) en forgeant un grant sur l'hôte. Demande un accès SSH, que le
# compte FTP dédié n'a volontairement pas : configuré seulement sur un poste
# qui détient la clé (bloc verify_ssh de deploy.json).
$vs = $cfg.verify_ssh
if ($vs -and -not [string]::IsNullOrEmpty([string] $vs.host) -and (Test-Path ([string] $vs.key))) {
    $actDir = [string] (Get-Cfg $vs.activation_dir '~/activation.astral360.com')
    $cmd = "cd $actDir 2>/dev/null || exit 9`n" +
    'IP=$(curl -s --max-time 10 https://api.ipify.org)' + "`n" +
    "URL=`$(php artisan grant:make $product/$Channel/$zipName --ip=`$IP --ttl=120 2>/dev/null | grep -oE 'https://[^ ]+' | head -1)`n" +
    '[ -z "$URL" ] && echo GRANT_ECHEC && exit 1' + "`n" +
    'curl -s -o /dev/null -w "HTTP %{http_code} %{size_download}\n" --max-time 60 "$URL"'
    $sshArgs = @('-i', [string] $vs.key, '-p', [string] (Get-Cfg $vs.port 22), '-o', 'BatchMode=yes',
        '-o', 'ConnectTimeout=20', "$($vs.user)@$($vs.host)", $cmd)
    $v = Invoke-Native -FilePath 'ssh' -ArgumentList $sshArgs
    $local = (Get-Item $zipPath).Length
    if ($v.Out -match 'HTTP 200\s+(\d+)' -and [int64] $Matches[1] -eq $local) {
        Ok "le CDN sert l'archive complète via un grant signé ($local octets)"
    } else {
        Warn2 "vérification par grant non concluante : $((($v.Out + ' ' + $v.Err) -replace '\s+', ' ').Trim())"
    }
} else {
    Note 'téléchargement par grant non vérifié (verify_ssh non configuré) — à faire depuis un WHMCS activé.'
}

Say 'Publié'
$tagInfo = $(if ($tagLocal -ne '') { " · tag $tagName" } else { '' })
Write-Host "  $product $version · canal $Channel · commit $commit$tagInfo" -ForegroundColor Green
Write-Host ''
Write-Host '  Les installations activées le verront à leur prochain heartbeat' -ForegroundColor DarkGray
Write-Host '  (quotidien), dans la limite de leur fenêtre de mises à jour.' -ForegroundColor DarkGray
if (-not $publicOk) { exit 1 }
exit 0
