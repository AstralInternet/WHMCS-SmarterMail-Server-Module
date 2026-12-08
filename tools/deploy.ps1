<#
.SYNOPSIS
    Publication du module SmarterMail : construire -> téléverser -> déclarer.

.DESCRIPTION
    Appelé par tools\deploy.bat. Orchestre la chaîne complète :

        secret -> mot de passe FTP -> connexion FTPS testée EN PREMIER
             │
        build\package.ps1  (encodage ionCube, liste blanche, lint, fuites)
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
    • publier un canal depuis la mauvaise branche git ;
    • publier avec un dépôt sale, sans tag v<version>, ou depuis un commit ou
      un tag qui n'est pas poussé (traçabilité) ;
    • écraser une archive déjà en ligne sans --force ;
    • laisser en place une archive dont la relecture diffère de l'original.

.NOTES
    Arguments (analysés à la main, voir param) :
      [stable|dev|edge|current]  canal (défaut stable)
      --dry-run   tout sauf l'envoi et la déclaration (FTPS testé si possible)
      --offline   encodage + construction + contrôles, sans secret ni réseau
      --check     connexion FTPS + état en ligne
      --init      une fois : crée le sel, affiche le mot de passe FTP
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
        '^--?force$' { $Force = $true; continue }
        '^--?config(=.*)?$' {
            if ($a -match '=') { $ConfigPath = ($a -split '=', 2)[1] }
            elseif ($i + 1 -lt $Arguments.Count) { $i++; $ConfigPath = $Arguments[$i] }
            continue
        }
        '^-' {
            Write-Host "Option inconnue : $a" -ForegroundColor Red
            Write-Host 'Attendu : [stable|dev|edge|current] [--dry-run|--offline] [--check] [--init] [--force] [--config <chemin>]'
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

function Resolve-Template([string] $Tpl, [string] $Ch, [string] $File) {
    return $Tpl.Replace('{product}', $product).Replace('{channel}', $Ch).Replace('{file}', $File)
}
$remoteDir = (Resolve-Template $ftpPathTpl $Channel '').Trim('/')

# ════════════════════════════════════════════════════════════════════════════
#  SECRET -> MOT DE PASSE FTP
# ════════════════════════════════════════════════════════════════════════════
function Read-DeploySecret([string] $Prompt) {
    if (-not [string]::IsNullOrEmpty($env:SMARTERMAIL_DEPLOY_SECRET)) { return $env:SMARTERMAIL_DEPLOY_SECRET }
    if ([Console]::IsInputRedirected) { return '' }
    try { $ss = Read-Host -AsSecureString -Prompt "  $Prompt" } catch { return '' }
    $b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($ss)
    try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($b) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) }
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
    $hmac = [System.Security.Cryptography.HMACSHA256]::new($utf8.GetBytes([string] $env:ASTRAL_API_SECRET))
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
    if ([string]::IsNullOrEmpty($env:ASTRAL_API_SECRET)) {
        Note 'ASTRAL_API_SECRET non définie — non vérifié.'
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

Push-Location $RepoRoot
try {
    $branch = (& git rev-parse --abbrev-ref HEAD 2>$null).Trim()
    $dirty = (& git status --porcelain 2>$null | Out-String).Trim()
    $commit = (& git rev-parse --short HEAD 2>$null).Trim()
} finally { Pop-Location }

$expected = $null
if ($cfg.git -and $cfg.git.branches) { $expected = [string] $cfg.git.branches.$Channel }

if (-not [string]::IsNullOrWhiteSpace($expected)) {
    if ($branch -ne $expected) {
        Die "Le canal « $Channel » se publie depuis « $expected », or vous êtes sur « $branch »."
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

if ($cfg.git.require_tag) {
    Push-Location $RepoRoot
    try { $tags = (& git tag --points-at HEAD 2>$null | Out-String) } finally { Pop-Location }
    if ($tags -notmatch "(?m)^v$([regex]::Escape($version))$") {
        Write-Host ''
        Write-Host "  Le commit $commit ne porte pas le tag « v$version »." -ForegroundColor Red
        Write-Host '  Ce tag est ce qui permettra, dans un an, de régénérer EXACTEMENT la'
        Write-Host '  version à laquelle un client hors fenêtre a encore droit.'
        Write-Host ''
        Write-Host "    git tag -a v$version -m `"SmarterMail $version`""
        exit 1
    }
    Ok "tag v$version présent"
}

# Un commit ou un tag qui n'existe que sur ce poste ne garantit rien : la
# traçabilité promise par le tag disparaît avec le disque. Le serveur de
# build doit publier ce qui est sur GitHub, pas une variante locale.
if ($cfg.git.require_pushed) {
    $remote = [string] (Get-Cfg $cfg.git.remote 'origin')
    $env:GIT_TERMINAL_PROMPT = '0'
    $f = Invoke-Native -FilePath 'git' -ArgumentList @('-C', $RepoRoot, 'fetch', '--quiet', $remote, $branch)
    if ($f.ExitCode -ne 0) {
        $why = (($f.Out + ' ' + $f.Err) -replace '\s+', ' ').Trim()
        if ($DryRun) { Warn2 "git fetch $remote impossible ($why) — « poussé » non vérifié." }
        else { Die "git fetch $remote impossible : $why" }
    } else {
        $anc = Invoke-Native -FilePath 'git' -ArgumentList @('-C', $RepoRoot, 'merge-base', '--is-ancestor', 'HEAD', "$remote/$branch")
        if ($anc.ExitCode -ne 0) { Die "le commit $commit n'est pas sur $remote/$branch : git push $remote $branch" }
        Ok "commit $commit présent sur $remote/$branch"
        if ($cfg.git.require_tag) {
            $lr = Invoke-Native -FilePath 'git' -ArgumentList @('-C', $RepoRoot, 'ls-remote', '--tags', $remote, "refs/tags/v$version")
            if ($lr.ExitCode -ne 0 -or $lr.Out.Trim() -eq '') { Die "le tag v$version n'est pas sur $remote : git push $remote v$version" }
            Ok "tag v$version présent sur $remote"
        }
    }
}

# ════════════════════════════════════════════════════════════════════════════
#  CONSTRUCTION
# ════════════════════════════════════════════════════════════════════════════
Say 'Construction'

$encoder = [string] (Get-Cfg $cfg.ioncube.encoder '')
$generation = [string] (Get-Cfg $cfg.ioncube.generation 'legacy')
$phpTarget = [string] (Get-Cfg $cfg.ioncube.php_target '8.1')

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

& $pkg @pkgArgs
if ($LASTEXITCODE -ne 0) { Die 'La construction a échoué — rien n''a été publié.' }

# Retrouver l'archive produite : package.ps1 nomme selon l'encodage.
$suffix = $(if ([string]::IsNullOrWhiteSpace($encoder)) { '-SOURCE' } else { "-php$($phpTarget -replace '\.','')" })
$zipName = "smartermail-$version$suffix.zip"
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

# ════════════════════════════════════════════════════════════════════════════
#  DÉJÀ EN LIGNE ?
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

if ($DryRun) {
    Say $(if ($Offline) { 'Arrêt (--offline)' } else { 'Arrêt (--dry-run)' })
    Note "aurait téléversé  : ftps://${ftpHost}/$remoteDir/$zipName"
    Note "aurait déclaré    : $product $version (canal $Channel)"
    if (-not $ftpReady -and -not $Offline) { Warn2 'connexion FTPS NON testée lors de cet essai.' }
    exit 0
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

if ([string]::IsNullOrWhiteSpace($env:ASTRAL_API_SECRET)) {
    Warn2 'ASTRAL_API_SECRET non définie — release NON déclarée.'
    Warn2 'Le fichier est en ligne mais invisible des modules tant que la version n''est pas déclarée.'
    Write-Host ''
    Write-Host '  $env:ASTRAL_API_SECRET = ''<secret HMAC>'''
    Write-Host "  puis relancer : tools\deploy.bat $Channel --force   (ou déclarer à la main :"
    Write-Host "  POST /api/v1/admin/releases { product: $product, channel: $Channel, version: $version })"
    exit 2
}

$api = Invoke-AdminApi 'POST' '/api/v1/admin/releases' ([ordered]@{ product = $product; channel = $Channel; version = $version })
if ($api.Code -notmatch '^2') {
    if ($api.Body -ne '') { Write-Host "  $($api.Body)" }
    Die "déclaration refusée (HTTP $($api.Code)) — le fichier, lui, est en ligne. 401 : secret, key_id, horloge (±300 s) ou IP hors allowlist."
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
Write-Host "  $product $version · canal $Channel · commit $commit" -ForegroundColor Green
Write-Host ''
Write-Host '  Les installations activées le verront à leur prochain heartbeat' -ForegroundColor DarkGray
Write-Host '  (quotidien), dans la limite de leur fenêtre de mises à jour.' -ForegroundColor DarkGray
if (-not $publicOk) { exit 1 }
exit 0
