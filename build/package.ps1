<#
.SYNOPSIS
    Construit l'archive distribuable du module WHMCS SmarterMail (IonCube).

.DESCRIPTION
    Produit « dist/smartermail-<version>[-php<cible>].zip », prêt pour le CDN et
    pour POST /api/v1/admin/releases.

    ─── POURQUOI UNE LISTE BLANCHE, PAS UNE LISTE D'EXCLUSIONS ───────────────
    Une liste d'exclusions laisse passer tout fichier NOUVEAU : un jour,
    quelqu'un ajoute un fichier de notes, de credentials ou de diagnostic, et il
    part chez le client sans que personne ne le remarque. Ici, rien ne part qui
    ne soit nommé explicitement — et si un fichier attendu manque, la
    construction ÉCHOUE au lieu de livrer un module amputé.

    Constat qui a motivé ce choix : CHANGELOG.md contient les domaines de
    VRAIS clients d'Astral (tickets). Le module se vend à des hébergeurs, donc
    à des concurrents. Ce fichier ne doit jamais sortir.

    ─── CE QUI EST ENCODÉ, CE QUI RESTE EN CLAIR ─────────────────────────────
    Encodé : la logique (smartermail.php, hooks.php, lib/*.php, l'addon).
    En clair : lang/*.php, templates/*.tpl, *.css, *.js — le revendeur DOIT
    pouvoir traduire et adapter sa présentation. Ce sont aussi les fichiers
    qu'un client peut lire : d'où l'analyse de fuites ci-dessous.

.PARAMETER PhpTarget
    Version PHP cible de l'encodage (défaut 8.1). Un binaire encodé est lié à
    une plage de versions : livrer plusieurs cibles = plusieurs archives.

.PARAMETER SkipEncode
    Empaquette SANS encoder. Sert à valider la chaîne (liste blanche, lint,
    analyse de fuites, archive, manifeste) sur un poste sans encodeur.
    ⚠️ L'archive produite contient le SOURCE EN CLAIR : jamais pour la vente.
    Le nom du fichier porte « -SOURCE » pour rendre la confusion impossible.

.PARAMETER Strict
    Transforme les avertissements de fuite en erreurs.

.EXAMPLE
    .\build\package.ps1 -SkipEncode
    .\build\package.ps1 -PhpTarget 8.2
#>
[CmdletBinding()]
param(
    [string] $PhpTarget = '8.1',
    [string] $Channel = 'stable',
    [string] $OutDir = 'dist',
    [string] $Encoder = '',
    [string] $Php = '',
    [switch] $SkipEncode,
    [switch] $Strict
)

$ErrorActionPreference = 'Stop'

# ── Constantes du produit ───────────────────────────────────────────────────
# Le slug est FIGÉ : le module l'envoie en dur (SmarterMailActivation::PRODUCT)
# et il forme le chemin CDN. Le changer casserait toute installation activée.
$ProductSlug = 'whmcs-smartermail'

$RepoRoot = Split-Path -Parent $PSScriptRoot
$ModuleMain = Join-Path $RepoRoot 'modules/servers/smartermail/smartermail.php'

function Write-Step([string] $Text) { Write-Host "`n=== $Text" -ForegroundColor Cyan }
function Write-Ok([string] $Text) { Write-Host "  OK   $Text" -ForegroundColor Green }
function Write-Warn2([string] $Text) { Write-Host "  AVIS $Text" -ForegroundColor Yellow }
function Fail([string] $Text) { Write-Host "  ÉCHEC $Text" -ForegroundColor Red; exit 1 }

# ════════════════════════════════════════════════════════════════════════════
#  1. LISTE BLANCHE — la seule définition de ce qui est livré
# ════════════════════════════════════════════════════════════════════════════
#
# Mode 'encode' : passé à l'encodeur IonCube.
# Mode 'clear'  : copié tel quel (le revendeur doit pouvoir l'adapter).
#
# ⚠️ lib/SmarterMailMetricsProvider.php est autoloadé PAR NAMESPACE : son chemin
#    et son namespace doivent rester identiques. La liste blanche préserve les
#    chemins relatifs, donc ne jamais le renommer ni le déplacer ici.
$Shipped = @(
    # ── Logique : encodée ──
    @{ Dir = 'modules/servers/smartermail';                Filter = 'smartermail.php';          Mode = 'encode'; Required = $true }
    @{ Dir = 'modules/servers/smartermail';                Filter = 'hooks.php';                Mode = 'encode'; Required = $true }
    @{ Dir = 'modules/servers/smartermail/lib';            Filter = '*.php';                    Mode = 'encode'; Required = $true }
    @{ Dir = 'modules/addons/smartermail_billing';         Filter = 'smartermail_billing.php';  Mode = 'encode'; Required = $true }

    # ── Adaptable par le revendeur : en clair ──
    @{ Dir = 'modules/servers/smartermail/lang';           Filter = '*.php';                    Mode = 'clear';  Required = $true }
    @{ Dir = 'modules/servers/smartermail/templates';      Filter = '*.tpl';                    Mode = 'clear';  Required = $true }
    @{ Dir = 'modules/servers/smartermail/templates';      Filter = '*.css';                    Mode = 'clear';  Required = $true }
    @{ Dir = 'modules/servers/smartermail/templates';      Filter = '*.js';                     Mode = 'clear';  Required = $true }

    # ── Documentation client ──
    @{ Dir = 'documentation';                              Filter = 'module.json';              Mode = 'clear';  Required = $false }
    @{ Dir = 'documentation/fr';                           Filter = '*';                        Mode = 'clear';  Required = $false }
    @{ Dir = 'documentation/en';                           Filter = '*';                        Mode = 'clear';  Required = $false }
)

# Fichiers dont l'ABSENCE de l'archive est vérifiée explicitement : ce sont les
# pièges connus. Les nommer ici documente l'intention et empêche qu'un
# remaniement de la liste blanche les réintroduise en silence.
$MustNotShip = @(
    'CHANGELOG.md',                    # contient des domaines de clients réels
    'AUDIT_COMPLET_smartermail.md',    # audit interne
    'CHECKLIST_TEST_bac_a_sable.md',   # procédures internes
    'FEATURE_REQUEST.md',              # feuille de route interne
    'tools',                           # diagnostics et bancs d'essai internes
    '.claude',
    '.git',
    'build'
)

# ── Analyse de fuites, sur les fichiers livrés EN CLAIR ────────────────────
# ERREUR : domaines de clients vus dans des tickets. Cette liste doit être
#          complétée au fil des tickets — c'est sa limite, assumée. La vraie
#          protection reste la liste blanche.
$LeakFatal = @('virtu-ose', 'prisme2s', 'lsyc', 'harbour\.master')
# AVIS : l'infrastructure d'Astral. Le module se vend à des concurrents : ses
#        noms d'hôtes n'ont rien à faire dans des fichiers lisibles. Toléré
#        dans la documentation (exemples assumés), signalé ailleurs.
$LeakWarn = @('astralinternet\.com', 'hosting-management\.com', 'mail2\.')

# ════════════════════════════════════════════════════════════════════════════
#  2. VERSION — source de vérité unique
# ════════════════════════════════════════════════════════════════════════════
Write-Step 'Version du module'

if (-not (Test-Path $ModuleMain)) { Fail "smartermail.php introuvable : $ModuleMain" }

$mainSource = Get-Content -Raw -Encoding UTF8 $ModuleMain
if ($mainSource -notmatch "'MODVersion'\s*=>\s*'([0-9][0-9.]*)'") {
    Fail "MODVersion illisible dans smartermail.php"
}
$Version = $Matches[1]
Write-Ok "MODVersion = $Version (lue dans smartermail.php)"

# Le serveur d'activation EXIGE que le nom du fichier porte la version : son
# download-grant refuse « file_version_mismatch » sinon. C'est ce qui empêche de
# déclarer une version couverte et d'en télécharger une autre.
$suffix = ''
if ($SkipEncode) { $suffix = '-SOURCE' } else { $suffix = "-php$($PhpTarget -replace '\.', '')" }
$ZipName = "smartermail-$Version$suffix.zip"

if ($ZipName -notmatch [regex]::Escape($Version)) {
    Fail "Le nom « $ZipName » ne contient pas la version : le download-grant le refuserait."
}
Write-Ok "Archive cible : $ZipName"

# ════════════════════════════════════════════════════════════════════════════
#  3. COLLECTE — et échec si un fichier attendu manque
# ════════════════════════════════════════════════════════════════════════════
Write-Step 'Collecte des fichiers livrés'

$files = @()
foreach ($rule in $Shipped) {
    $dir = Join-Path $RepoRoot $rule.Dir
    if (-not (Test-Path $dir)) {
        if ($rule.Required) { Fail "Répertoire attendu absent : $($rule.Dir)" }
        Write-Warn2 "Répertoire optionnel absent : $($rule.Dir)"
        continue
    }

    $found = @(Get-ChildItem -Path $dir -Filter $rule.Filter -File -ErrorAction SilentlyContinue)
    if ($found.Count -eq 0 -and $rule.Required) {
        Fail "Aucun fichier « $($rule.Filter) » dans $($rule.Dir) — archive incomplète refusée."
    }

    foreach ($f in $found) {
        $rel = $f.FullName.Substring($RepoRoot.Length + 1).Replace('\', '/')
        $files += [pscustomobject]@{ Rel = $rel; Full = $f.FullName; Mode = $rule.Mode }
    }
}

$encodeCount = @($files | Where-Object { $_.Mode -eq 'encode' }).Count
$clearCount = @($files | Where-Object { $_.Mode -eq 'clear' }).Count
Write-Ok "$($files.Count) fichiers : $encodeCount à encoder, $clearCount en clair"

# ── Garde-fou A : un .php de logique hors liste blanche ────────────────────
# Les répertoires à la règle NOMMÉE (smartermail.php, hooks.php, l'addon) ne
# ramassent pas un fichier nouveau : s'il contient de la logique requise, le
# module arriverait amputé chez le client. On refuse donc de livrer sans
# décision explicite.
foreach ($watch in @('modules/servers/smartermail', 'modules/servers/smartermail/lib', 'modules/addons/smartermail_billing')) {
    $onDisk = @(Get-ChildItem -Path (Join-Path $RepoRoot $watch) -Filter '*.php' -File -ErrorAction SilentlyContinue)
    foreach ($f in $onDisk) {
        $rel = $f.FullName.Substring($RepoRoot.Length + 1).Replace('\', '/')
        if (-not ($files | Where-Object { $_.Rel -eq $rel })) {
            Fail "« $rel » existe mais n'est PAS dans la liste blanche. Ajoutez-le (ou excluez-le sciemment) avant de livrer."
        }
    }
}
Write-Ok 'Aucun .php hors liste blanche dans les répertoires livrés'

# ── Garde-fou B : noms de fichiers manifestement internes ──────────────────
# Contrepartie du glob « lib/*.php », qui embarque tout nouveau fichier : c'est
# voulu (un lib oublié casserait le module), mais ça laisserait aussi passer un
# brouillon. On refuse les noms qui n'ont rien à faire chez un client.
$SuspectNames = @('*test*', '*diag*', '*notes*', '*scratch*', '*tmp*', '*.bak', '*_old*', '*todo*', '*backup*')
$suspect = @()
foreach ($f in $files) {
    $leaf = Split-Path -Leaf $f.Rel
    foreach ($pat in $SuspectNames) {
        if ($leaf -like $pat) { $suspect += "$($f.Rel) (motif « $pat »)"; break }
    }
}
if ($suspect.Count -gt 0) {
    $suspect | ForEach-Object { Write-Host "  SUSPECT $_" -ForegroundColor Red }
    Fail 'Fichiers au nom manifestement interne — à exclure ou à renommer avant de livrer.'
}
Write-Ok 'Aucun nom de fichier interne'

# ── Garde-fou C : les require_once du module sont tous satisfaits ──────────
# LE contrôle d'intégrité qui compte : si un fichier requis manque de
# l'archive, le module meurt au chargement chez le client — une panne totale,
# et chez quelqu'un qui vient de payer.
#
# Comparaison sur le NOM de fichier : les require utilisent des formes
# hétérogènes (__DIR__, SM_MODULE_LIB, chemins relatifs « ../../ »), que l'on ne
# peut pas résoudre de façon fiable sans exécuter le code.
$shippedLeaves = @($files | ForEach-Object { Split-Path -Leaf $_.Rel })
$missingReq = @()
foreach ($f in @($files | Where-Object { $_.Rel -like '*.php' })) {
    $src = Get-Content -Raw -Encoding UTF8 $f.Full
    foreach ($m in [regex]::Matches($src, "require(?:_once)?\s+[^;]*?'([^']*?([A-Za-z0-9_]+\.php))'")) {
        $leaf = $m.Groups[2].Value
        if ($shippedLeaves -notcontains $leaf) {
            $missingReq += "$($f.Rel) requiert « $leaf », absent de l'archive"
        }
    }
}
if ($missingReq.Count -gt 0) {
    $missingReq | Sort-Object -Unique | ForEach-Object { Write-Host "  MANQUE $_" -ForegroundColor Red }
    Fail 'Le module ne pourrait pas se charger : des fichiers requis ne sont pas livrés.'
}
Write-Ok 'Tous les require_once du module sont satisfaits par l''archive'

# ════════════════════════════════════════════════════════════════════════════
#  4. LINT — avant l'encodage, seul moment où c'est possible
# ════════════════════════════════════════════════════════════════════════════
Write-Step 'Vérification syntaxique PHP'

$phpExe = $Php
if ([string]::IsNullOrWhiteSpace($phpExe)) {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) {
        $phpExe = $cmd.Source
    } else {
        foreach ($cand in @('C:\php\84\php.exe', 'C:\php\83\php.exe', 'C:\php\82\php.exe', 'C:\php\81\php.exe')) {
            if (Test-Path $cand) { $phpExe = $cand; break }
        }
    }
}

if ([string]::IsNullOrWhiteSpace($phpExe)) {
    Fail 'Aucun php.exe trouvé. Passez -Php <chemin>. Un fichier encodé ne peut plus être vérifié : le lint doit avoir lieu ici.'
}

Write-Host "  php : $phpExe"
$lintFailed = @()

# ErrorActionPreference abaissé AUTOUR des appels natifs seulement.
#
# POURQUOI : sous Windows PowerShell, rediriger la sortie d'erreur d'un .exe
# (`2>&1`) enveloppe chaque ligne dans un ErrorRecord. Avec 'Stop', la première
# erreur de syntaxe PHP faisait donc remonter une exception NativeCommandError
# — c'est-à-dire une trace PowerShell illisible — au lieu du message clair
# « N fichiers PHP invalides » que ce script est censé produire. Or c'est
# précisément le cas où l'opérateur a besoin d'un message clair.
# Fusion des flux par CMD, et non par le pipeline PowerShell.
#
# POURQUOI : sous Windows PowerShell, la sortie d'erreur d'un .exe devient un
# ErrorRecord. Avec `2>&1` dans le pipeline, le message de PHP arrivait donc
# habillé de la mise en forme PowerShell (« Au caractère … + CategoryInfo … »),
# illisible — et avec 'Stop', il faisait carrément échouer le script par
# exception au lieu de produire le rapport ci-dessous. En laissant `cmd` fusionner
# les flux, PowerShell ne reçoit que de la sortie standard : rien à habiller.
foreach ($f in @($files | Where-Object { $_.Rel -like '*.php' })) {
    $cmdLine = '"' + $phpExe + '" -l "' + $f.Full + '" 2>&1'
    $out = (& cmd.exe /c $cmdLine | Out-String).Trim()
    if ($LASTEXITCODE -ne 0) {
        $lintFailed += "$($f.Rel) : $(($out -replace '\s+', ' ').Trim())"
    }
}
if ($lintFailed.Count -gt 0) {
    $lintFailed | ForEach-Object { Write-Host "  $_" -ForegroundColor Red }
    Fail "$($lintFailed.Count) fichier(s) PHP invalide(s) — construction interrompue."
}
Write-Ok "$(@($files | Where-Object { $_.Rel -like '*.php' }).Count) fichiers PHP valides"

# ════════════════════════════════════════════════════════════════════════════
#  5. ANALYSE DE FUITES — sur ce que le client pourra lire
# ════════════════════════════════════════════════════════════════════════════
Write-Step 'Analyse de fuites (fichiers livrés en clair)'

$fatal = @()
$warn = @()
foreach ($f in @($files | Where-Object { $_.Mode -eq 'clear' })) {
    $text = ''
    try { $text = Get-Content -Raw -Encoding UTF8 $f.Full } catch { continue }
    if ([string]::IsNullOrEmpty($text)) { continue }

    foreach ($p in $LeakFatal) {
        if ($text -match $p) { $fatal += "$($f.Rel) contient « $p »" }
    }
    foreach ($p in $LeakWarn) {
        if ($text -match $p) { $warn += "$($f.Rel) contient « $p »" }
    }
}

if ($fatal.Count -gt 0) {
    $fatal | ForEach-Object { Write-Host "  FUITE $_" -ForegroundColor Red }
    Fail 'Des données de clients partiraient en clair. Corrigez les fichiers avant de livrer.'
}

if ($warn.Count -gt 0) {
    $warn | ForEach-Object { Write-Warn2 $_ }
    Write-Warn2 'Noms d''hôtes d''Astral dans des fichiers lisibles par le client (acheteur = concurrent).'
    if ($Strict) { Fail 'Mode -Strict : avertissements traités comme des erreurs.' }
} else {
    Write-Ok 'Aucune donnée interne dans les fichiers en clair'
}

# ════════════════════════════════════════════════════════════════════════════
#  6. MISE EN SCÈNE
# ════════════════════════════════════════════════════════════════════════════
Write-Step 'Préparation de l''arborescence'

$stage = Join-Path ([System.IO.Path]::GetTempPath()) ("sm-pkg-" + [guid]::NewGuid().ToString('N').Substring(0, 8))
New-Item -ItemType Directory -Path $stage -Force | Out-Null

foreach ($f in $files) {
    $dest = Join-Path $stage $f.Rel
    $destDir = Split-Path -Parent $dest
    if (-not (Test-Path $destDir)) { New-Item -ItemType Directory -Path $destDir -Force | Out-Null }
    Copy-Item -LiteralPath $f.Full -Destination $dest -Force
}
Write-Ok "Arborescence en place : $stage"

foreach ($forbidden in $MustNotShip) {
    if (Test-Path (Join-Path $stage $forbidden)) {
        Fail "« $forbidden » s'est retrouvé dans l'archive — à ne JAMAIS livrer."
    }
}
Write-Ok "Aucun des $($MustNotShip.Count) éléments interdits n'est présent"

# ════════════════════════════════════════════════════════════════════════════
#  7. ENCODAGE IONCUBE
# ════════════════════════════════════════════════════════════════════════════
if ($SkipEncode) {
    Write-Step 'Encodage IGNORÉ (-SkipEncode)'
    Write-Warn2 'Cette archive contient le SOURCE EN CLAIR. Ne jamais la vendre ni la publier.'
    Write-Warn2 'Son nom porte « -SOURCE » pour éviter toute confusion.'
} else {
    Write-Step "Encodage IonCube (cible PHP $PhpTarget)"

    $enc = $Encoder
    if ([string]::IsNullOrWhiteSpace($enc)) {
        $cmd = Get-Command 'ioncube_encoder' -ErrorAction SilentlyContinue
        if ($cmd) { $enc = $cmd.Source }
    }
    if ([string]::IsNullOrWhiteSpace($enc) -or -not (Test-Path $enc)) {
        Write-Host ''
        Write-Host '  L''encodeur ionCube est introuvable.' -ForegroundColor Red
        Write-Host '  Indiquez-le avec -Encoder "C:\chemin\ioncube_encoder.exe",'
        Write-Host '  ou validez la chaîne sans encoder avec -SkipEncode.'
        Fail 'Encodage impossible.'
    }

    # L'encodeur travaille en place sur l'arborescence de mise en scène : il
    # remplace chaque fichier ciblé par sa version encodée, en préservant les
    # chemins — indispensable pour SmarterMailMetricsProvider.php, autoloadé
    # par namespace.
    foreach ($f in @($files | Where-Object { $_.Mode -eq 'encode' })) {
        $target = Join-Path $stage $f.Rel
        & $enc $target -o $target --replace-target --php-target $PhpTarget --no-doc-comments | Out-Null
        if ($LASTEXITCODE -ne 0) { Fail "Encodage échoué : $($f.Rel)" }
    }
    Write-Ok "$encodeCount fichiers encodés"

    # Vérification : un fichier encodé NE DOIT PLUS contenir son source. Sans
    # ce contrôle, une option d'encodeur mal passée livrerait le code en clair
    # sous un nom rassurant.
    $notEncoded = @()
    foreach ($f in @($files | Where-Object { $_.Mode -eq 'encode' })) {
        $head = Get-Content -Raw -Encoding UTF8 (Join-Path $stage $f.Rel)
        if ($head -notmatch 'ionCube') { $notEncoded += $f.Rel }
    }
    if ($notEncoded.Count -gt 0) {
        $notEncoded | ForEach-Object { Write-Host "  CLAIR $_" -ForegroundColor Red }
        Fail 'Des fichiers censés être encodés sont restés en clair.'
    }
    Write-Ok 'Tous les fichiers ciblés portent la signature ionCube'
}

# ════════════════════════════════════════════════════════════════════════════
#  8. ARCHIVE + MANIFESTE
# ════════════════════════════════════════════════════════════════════════════
Write-Step 'Archive'

$outPath = Join-Path $RepoRoot $OutDir
if (-not (Test-Path $outPath)) { New-Item -ItemType Directory -Path $outPath -Force | Out-Null }

$zipPath = Join-Path $outPath $ZipName
if (Test-Path $zipPath) { Remove-Item -LiteralPath $zipPath -Force }

# Deux assemblys : ZipArchive/ZipArchiveMode vivent dans System.IO.Compression,
# ZipFile/ZipFileExtensions dans System.IO.Compression.FileSystem.
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

# Archive construite entrée par entrée, et NON avec CreateFromDirectory.
#
# POURQUOI : sur .NET Framework (Windows PowerShell), CreateFromDirectory écrit
# les chemins avec le séparateur de l'OS, donc des ANTISLASHS. La spécification
# ZIP exige « / ». Un unzip sous Linux — et le client déballe sur un WHMCS
# Linux — crée alors un unique fichier nommé « modules\servers\…\hooks.php »
# au lieu de l'arborescence : installation silencieusement cassée.
$archive = [System.IO.Compression.ZipFile]::Open(
    $zipPath, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    foreach ($f in ($files | Sort-Object Rel)) {
        # $f.Rel porte déjà des « / » (normalisé à la collecte).
        [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $archive, (Join-Path $stage $f.Rel), $f.Rel,
            [System.IO.Compression.CompressionLevel]::Optimal) | Out-Null
    }
} finally {
    $archive.Dispose()
}

# Contrôle : aucune entrée ne doit porter d'antislash. Le genre de défaut qui
# ne se voit pas sous Windows et ne casse que chez le client.
$verify = [System.IO.Compression.ZipFile]::OpenRead($zipPath)
try {
    $bad = @($verify.Entries | Where-Object { $_.FullName -like '*\*' })
    $count = $verify.Entries.Count
} finally {
    $verify.Dispose()
}
if ($bad.Count -gt 0) {
    $bad | ForEach-Object { Write-Host "  SÉPARATEUR $($_.FullName)" -ForegroundColor Red }
    Fail 'Des entrées portent des antislashs : l''archive serait inutilisable sous Linux.'
}
if ($count -ne $files.Count) {
    Fail "L'archive contient $count entrées pour $($files.Count) fichiers attendus."
}
Write-Ok "$count entrées, toutes en « / » (déballage Linux correct)"

$zipInfo = Get-Item $zipPath
$sha = (Get-FileHash -Algorithm SHA256 -LiteralPath $zipPath).Hash.ToLower()

Write-Ok "$ZipName — $([math]::Round($zipInfo.Length / 1KB, 1)) Ko"
Write-Ok "sha256 = $sha"

$manifest = [ordered]@{
    product     = $ProductSlug
    channel     = $Channel
    version     = $Version
    php_target  = $(if ($SkipEncode) { $null } else { $PhpTarget })
    encoded     = (-not $SkipEncode.IsPresent)
    file        = $ZipName
    sha256      = $sha
    size_bytes  = $zipInfo.Length
    file_count  = $files.Count
    built_at    = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
    files       = @($files | ForEach-Object { [ordered]@{ path = $_.Rel; mode = $_.Mode } })
}
$manifestPath = Join-Path $outPath ($ZipName -replace '\.zip$', '.manifest.json')
$manifest | ConvertTo-Json -Depth 5 | Set-Content -Encoding utf8 -Path $manifestPath
Write-Ok "Manifeste : $(Split-Path -Leaf $manifestPath)"

Remove-Item -LiteralPath $stage -Recurse -Force -ErrorAction SilentlyContinue

# ════════════════════════════════════════════════════════════════════════════
#  9. SUITE
# ════════════════════════════════════════════════════════════════════════════
Write-Host ''
if ($SkipEncode) {
    Write-Host 'Chaîne validée. Archive NON ENCODÉE — ne pas publier.' -ForegroundColor Yellow
    exit 0
}

Write-Host 'Étapes suivantes :' -ForegroundColor Cyan
Write-Host "  1. Déposer sur le CDN sous  $ProductSlug/$Channel/$ZipName"
Write-Host '  2. Déclarer la release (API Admin HMAC) :'
Write-Host "     POST /api/v1/admin/releases"
Write-Host "     { ""product"": ""$ProductSlug"", ""channel"": ""$Channel"", ""version"": ""$Version"" }"
Write-Host ''
Write-Host '  La date de publication (released_at, défaut aujourd''hui) décide de la' -ForegroundColor DarkGray
Write-Host '  couverture : une clé dont le support expire AVANT ne pourra pas' -ForegroundColor DarkGray
Write-Host '  télécharger cette version.' -ForegroundColor DarkGray
exit 0
