<#
.SYNOPSIS
    Publication du module SmarterMail : construire -> téléverser -> déclarer.

.DESCRIPTION
    Appelé par tools\deploy.bat. Orchestre la chaîne complète :

        build\package.ps1  (encodage ionCube, liste blanche, lint, fuites)
             │
             ├─ scp  →  <remote_root>/<produit>/<canal>/<archive>
             │
             ├─ POST /api/v1/admin/releases   (la version devient officielle)
             │
             └─ vérification : grant forgé sur l'hôte → téléchargement réel

    ─── POURQUOI L'EMPAQUETAGE N'EST PAS REFAIT ICI ────────────────────────
    build\package.ps1 porte déjà les sept contrôles bloquants (liste blanche,
    noms internes, require_once, lint, fuites de données clients, signature
    ionCube, séparateurs d'archive). Le dupliquer ici garantirait qu'un jour
    les deux divergent — et une divergence sur ces contrôles, c'est soit du
    code client qui fuit, soit un module amputé chez un acheteur.

    ─── CE QUE CE SCRIPT REFUSE ────────────────────────────────────────────
    • publier une archive « -SOURCE » (non encodée) — elle contient le code
      en clair ; la vendre reviendrait à offrir le produit ;
    • publier un canal depuis la mauvaise branche git ;
    • publier avec un dépôt sale, ou sans tag v<version> (traçabilité) ;
    • écraser une archive déjà en ligne sans --force.

.PARAMETER Channel     stable (défaut) | dev | edge | current
.PARAMETER DryRun      tout sauf le téléversement et la déclaration
.PARAMETER Check       état en ligne : versions déclarées, fichiers présents
.PARAMETER Force       autorise l'écrasement d'une archive déjà en ligne
.PARAMETER ConfigPath  chemin du deploy.json (défaut : dossier voisin « -private »)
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
$Check = $false
$Force = $false
$ConfigPath = ''

$channels = @('stable', 'dev', 'edge', 'current')
for ($i = 0; $i -lt $Arguments.Count; $i++) {
    $a = $Arguments[$i]
    switch -Regex ($a) {
        '^--?dry-?run$' { $DryRun = $true; continue }
        '^--?check$' { $Check = $true; continue }
        '^--?force$' { $Force = $true; continue }
        '^--?config(=.*)?$' {
            if ($a -match '=') { $ConfigPath = ($a -split '=', 2)[1] }
            elseif ($i + 1 -lt $Arguments.Count) { $i++; $ConfigPath = $Arguments[$i] }
            continue
        }
        '^-' {
            Write-Host "Option inconnue : $a" -ForegroundColor Red
            Write-Host 'Attendu : [stable|dev|edge|current] [--dry-run] [--check] [--force] [--config <chemin>]'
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
$RepoRoot = Split-Path -Parent $PSScriptRoot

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
    Write-Host '  Il reste HORS du dépôt : il désigne une clé SSH et l''encodeur.'
    exit 1
}

try { $cfg = Get-Content -Raw -Encoding UTF8 $ConfigPath | ConvertFrom-Json }
catch { Die "deploy.json illisible : $($_.Exception.Message)" }

$product = if ($cfg.product) { [string] $cfg.product } else { 'whmcs-smartermail' }
Ok "config : $ConfigPath"
Ok "produit : $product · canal : $Channel"

# ════════════════════════════════════════════════════════════════════════════
#  ÉTAT EN LIGNE  (--check)
# ════════════════════════════════════════════════════════════════════════════
function Invoke-Ssh([string] $cmd) {
    $a = @('-i', $cfg.ssh.key, '-p', [string] $cfg.ssh.port, '-o', 'BatchMode=yes',
        '-o', 'ConnectTimeout=20', "$($cfg.ssh.user)@$($cfg.ssh.host)", $cmd)
    $prev = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $out = (& ssh @a 2>&1 | Out-String)
    $ErrorActionPreference = $prev

    return $out.TrimEnd()
}

if ($Check) {
    Say 'Artefacts en ligne'
    $remote = "$($cfg.ssh.remote_root)/$product"
    Invoke-Ssh "ls -la $remote/*/ 2>/dev/null || echo '(aucun artefact)'"

    Say 'Versions déclarées au serveur d''activation'
    $api = Join-Path $RepoRoot '..\Activation-Server\tools\admin-api.ps1'
    if (Test-Path $api) {
        Note 'via Activation-Server\tools\admin-api.ps1'
        & $api GET "/api/v1/admin/releases?product=$product" `
            -KeyId $cfg.activation.key_id -BaseUrl $cfg.activation.base_url
    } else {
        Warn2 "admin-api.ps1 introuvable ($api) — déclaration des releases non vérifiable."
    }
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

if ($cfg.git.require_clean -and $dirty -ne '') {
    Write-Host $dirty
    Die 'Dépôt sale. Un artefact publié depuis des modifications non commitées est introuvable ensuite.'
}
Ok "dépôt propre · commit $commit"

# ════════════════════════════════════════════════════════════════════════════
#  VERSION ET TAG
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

# ════════════════════════════════════════════════════════════════════════════
#  CONSTRUCTION
# ════════════════════════════════════════════════════════════════════════════
Say 'Construction'

$encoder = [string] $cfg.ioncube.encoder
$phpTarget = if ($cfg.ioncube.php_target) { [string] $cfg.ioncube.php_target } else { '8.1' }

if ([string]::IsNullOrWhiteSpace($encoder)) {
    Write-Host '  Aucun encodeur ionCube dans deploy.json (ioncube.encoder).' -ForegroundColor Red
    Write-Host '  Sans encodage, package.ps1 produit une archive « -SOURCE » qui contient'
    Write-Host '  le code EN CLAIR. La publier reviendrait à donner le produit.'
    Write-Host ''
    Write-Host '  Pour seulement valider la chaîne sans rien publier :'
    Write-Host "    tools\deploy.bat $Channel --dry-run"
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
}

& $pkg @pkgArgs
if ($LASTEXITCODE -ne 0) { Die 'La construction a échoué — rien n''a été publié.' }

# Retrouver l'archive produite : package.ps1 nomme selon l'encodage.
$suffix = if ([string]::IsNullOrWhiteSpace($encoder)) { '-SOURCE' } else { "-php$($phpTarget -replace '\.','')" }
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

if ($DryRun) {
    Say 'Arrêt (--dry-run)'
    Note "aurait téléversé  : $($cfg.ssh.remote_root)/$product/$Channel/$zipName"
    Note "aurait déclaré    : $product $version (canal $Channel)"
    exit 0
}

# ════════════════════════════════════════════════════════════════════════════
#  TÉLÉVERSEMENT
# ════════════════════════════════════════════════════════════════════════════
Say 'Téléversement'

$remoteDir = "$($cfg.ssh.remote_root)/$product/$Channel"
$remoteFile = "$remoteDir/$zipName"

$exists = Invoke-Ssh "test -f $remoteFile && echo PRESENT || echo ABSENT"
if ($exists -match 'PRESENT' -and -not $Force) {
    Die "« $zipName » est déjà en ligne. Un artefact publié ne doit pas changer sous les clients qui l'ont déjà. Bumpez la version, ou --force si vous savez ce que vous faites."
}

Invoke-Ssh "mkdir -p $remoteDir" | Out-Null

$scpArgs = @('-i', $cfg.ssh.key, '-P', [string] $cfg.ssh.port, '-o', 'BatchMode=yes',
    $zipPath, "$($cfg.ssh.user)@$($cfg.ssh.host):$remoteDir/")
& scp @scpArgs
if ($LASTEXITCODE -ne 0) { Die 'Téléversement échoué.' }

# Intégrité : comparer les empreintes des deux côtés. Un transfert tronqué
# donnerait une archive corrompue servie à des clients payants.
$localSha = (Get-FileHash -Algorithm SHA256 -LiteralPath $zipPath).Hash.ToLower()
$remoteSha = (Invoke-Ssh "sha256sum $remoteFile 2>/dev/null | cut -d' ' -f1").Trim()

if ($remoteSha -ne $localSha) {
    Die "Empreintes différentes après transfert.`n  local  : $localSha`n  distant: $remoteSha"
}
Ok "transféré et vérifié · sha256 $($localSha.Substring(0,16))…"

# ════════════════════════════════════════════════════════════════════════════
#  DÉCLARATION DE LA RELEASE
# ════════════════════════════════════════════════════════════════════════════
Say 'Déclaration au serveur d''activation'

if ([string]::IsNullOrWhiteSpace($env:ASTRAL_API_SECRET)) {
    Warn2 'ASTRAL_API_SECRET non définie — release NON déclarée.'
    Warn2 'Le fichier est en ligne mais invisible des modules tant que la version n''est pas déclarée.'
    Write-Host ''
    Write-Host '  $env:ASTRAL_API_SECRET = ''<secret HMAC>'''
    Write-Host "  ..\Activation-Server\tools\admin-api.ps1 POST /api/v1/admin/releases @{ product='$product'; channel='$Channel'; version='$version' }"
    exit 2
}

$api = Join-Path $RepoRoot '..\Activation-Server\tools\admin-api.ps1'
if (-not (Test-Path $api)) { Die "admin-api.ps1 introuvable : $api" }

& $api POST '/api/v1/admin/releases' `
    @{ product = $product; channel = $Channel; version = $version } `
    -KeyId $cfg.activation.key_id -BaseUrl $cfg.activation.base_url
if ($LASTEXITCODE -ne 0) { Die 'Déclaration de la release échouée (le fichier, lui, est en ligne).' }
Ok "version $version déclarée sur le canal $Channel"

# ════════════════════════════════════════════════════════════════════════════
#  VÉRIFICATION DE BOUT EN BOUT
# ════════════════════════════════════════════════════════════════════════════
Say 'Vérification : téléchargement réel via un grant signé'

# Le grant est lié à l'IP qui télécharge : on le forge pour l'hôte lui-même,
# puis on télécharge depuis l'hôte. C'est la seule façon de prouver la chaîne
# complète (signature → CDN → files_root → livraison) sans licence ni clé.
$verify = Invoke-Ssh @"
cd ~/activation.astral360.com 2>/dev/null || exit 9
IP=`$(curl -s --max-time 10 https://api.ipify.org)
URL=`$(php artisan grant:make $product/$Channel/$zipName --ip=`$IP --ttl=120 2>/dev/null | grep -oE 'https://[^ ]+' | head -1)
[ -z "`$URL" ] && echo 'GRANT_ECHEC' && exit 1
curl -s -o /dev/null -w 'HTTP %{http_code} %{size_download}\n' --max-time 60 "`$URL"
"@

if ($verify -match 'HTTP 200\s+(\d+)') {
    $served = [int] $Matches[1]
    $local = (Get-Item $zipPath).Length
    if ($served -eq $local) {
        Ok "le CDN sert l'archive complète ($served octets)"
    } else {
        Warn2 "Le CDN répond 200 mais sert $served octets au lieu de $local."
    }
} else {
    Warn2 "Vérification non concluante : $verify"
    Warn2 'Le fichier est en ligne et déclaré ; contrôlez le CDN à la main.'
}

Say 'Publié'
Write-Host "  $product $version · canal $Channel · commit $commit" -ForegroundColor Green
Write-Host ''
Write-Host '  Les installations activées le verront à leur prochain heartbeat' -ForegroundColor DarkGray
Write-Host '  (quotidien), dans la limite de leur fenêtre de mises à jour.' -ForegroundColor DarkGray
exit 0
