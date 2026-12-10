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

    Documentation : PAS livrée. Un README.md court, à la racine de l'archive,
    renvoie à https://docs.astral360.com/whmcs-smartermail/ (en, fr).

.PARAMETER PhpTarget
    Version PHP MINIMALE supportée (défaut 8.1). Les encodages en découlent
    (voir $EncodingsFor) : 8.1 → bundle 8.1 + 8.2, soit PHP 8.1 à 8.4 dans
    une seule archive.

.PARAMETER Encoder
    DOSSIER d'installation de l'encodeur ionCube (celui qui contient
    ioncube_encoder81.exe, legacy\ et obsolete\). Vide : le plus récent de
    « Program Files (x86)\ionCube PHP Encoder * » est retenu.

.PARAMETER EncoderGeneration
    current | legacy (défaut) | obsolete — les trois générations livrées avec
    l'encodeur (15, 14, 13 pour l'encodeur 15). « legacy » est le choix de
    Toolbox : des fichiers lisibles par des Loaders moins récents, chez des
    clients qui ne mettent pas leur Loader à jour au rythme d'ionCube.

.PARAMETER RuntimeTests
    Couples « php.exe|ioncube_loader.dll ». Pour chacun, l'archive produite est
    extraite et build\test-encoded.php la CHARGE sous ce PHP et ce Loader.
    Bloquant : une archive qui ne se charge pas est supprimée. Seul contrôle
    qui prouve que le bundle tourne réellement — le lint voit le source,
    l'encodeur sa propre sortie, aucun des deux un Loader.

.PARAMETER SkipEncode
    Empaquette SANS encoder. Sert à valider la chaîne (liste blanche, lint,
    analyse de fuites, archive, manifeste) sur un poste sans encodeur.
    ⚠️ L'archive produite contient le SOURCE EN CLAIR : jamais pour la vente.
    Le nom du fichier porte « -SOURCE » pour rendre la confusion impossible.

.PARAMETER Strict
    Transforme les avertissements de fuite en erreurs.

.PARAMETER SigningKeyPem
    Clé PRIVÉE de signature (PEM), en mémoire — jamais un chemin : deploy.ps1
    la déchiffre de deploy.json et la passe ici, elle ne touche jamais le
    disque. L'archive reçoit à sa racine manifest.json (sha256 de chaque
    fichier) et manifest.json.sig (RSA-SHA256), puis elle est vérifiée par le
    code même du module (build\signing.php verify) avec les clés publiques
    épinglées dans lib\SmarterMailUpdater.php. Échec = archive supprimée.

.PARAMETER SigningKeyId
    key_id de cette clé, tel qu'épinglé dans SmarterMailUpdater::SIGNING_KEYS.

.PARAMETER RequireSignature
    Refuse de construire sans clé de signature (publication réelle).

.EXAMPLE
    .\build\package.ps1 -SkipEncode
    .\build\package.ps1
    .\build\package.ps1 -Encoder 'C:\Program Files (x86)\ionCube PHP Encoder 15.0.1' -EncoderGeneration legacy
#>
[CmdletBinding()]
param(
    [string] $PhpTarget = '8.1',
    [string] $Channel = 'stable',
    [string] $OutDir = 'dist',
    [string] $Encoder = '',
    [ValidateSet('current', 'legacy', 'obsolete')]
    [string] $EncoderGeneration = 'legacy',
    [string] $Php = '',
    [string[]] $RuntimeTests = @(),
    [switch] $SkipEncode,
    [switch] $Strict,
    [string] $SigningKeyPem = '',
    [string] $SigningKeyId = '',
    [switch] $RequireSignature
)

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'Invoke-Native.ps1')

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

    # ── Lisez-moi : renvoie à la documentation en ligne, rien de plus ──
    # La documentation elle-même n'est PAS livrée (voir $MustNotShip) : elle
    # vit sur docs.astral360.com, toujours à jour — une copie dans l'archive
    # vieillirait chez le client dès la version suivante.
    @{ Dir = '.';                                          Filter = 'README.md';                Mode = 'clear';  Required = $true }
)

# Fichiers dont l'ABSENCE de l'archive est vérifiée explicitement : ce sont les
# pièges connus. Les nommer ici documente l'intention et empêche qu'un
# remaniement de la liste blanche les réintroduise en silence.
$MustNotShip = @(
    'CHANGELOG.md',                    # contient des domaines de clients réels
    'AUDIT_COMPLET_smartermail.md',    # audit interne
    'CHECKLIST_TEST_bac_a_sable.md',   # procédures internes
    'FEATURE_REQUEST.md',              # feuille de route interne
    'documentation',                   # source de docs.astral360.com : en ligne seulement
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
#        noms d'hôtes n'ont rien à faire dans des fichiers lisibles.
#        (docs.astral360.com, la documentation publique, n'en fait pas partie.)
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

# ── Encodages ionCube à produire, depuis la version PHP minimale ───────────
# Guide de l'encodeur 15, §1.4.5 et §2.1 : un encodage 8.1 ne tourne QUE sur
# PHP 8.1 ; un encodage 8.2 tourne sur 8.2, 8.3 et 8.4. D'où, pour « PHP 8.1 et
# plus », un BUNDLE 8.1 + 8.2 dans chaque fichier. L'erreur naturelle —
# encoder en 8.1 seul « parce que c'est le minimum » — livrerait un module qui
# refuse de se charger sur tout WHMCS en PHP 8.2 ou plus.
$EncodingsFor = @{
    '8.1' = @('8.1', '8.2')
    '8.2' = @('8.2')
    '8.3' = @('8.3')
    '8.4' = @('8.4')
}
if (-not $EncodingsFor.ContainsKey($PhpTarget)) {
    Fail "PhpTarget « $PhpTarget » non pris en charge (attendu : $(($EncodingsFor.Keys | Sort-Object) -join ', '))."
}
$Encodings = $EncodingsFor[$PhpTarget]

# Le serveur d'activation EXIGE que le nom du fichier porte la version : son
# download-grant refuse « file_version_mismatch » sinon. C'est ce qui empêche de
# déclarer une version couverte et d'en télécharger une autre.
# Le suffixe « -php81 » désigne la version MINIMALE (« PHP 8.1 et plus ») ;
# le manifeste détaille les encodages réellement embarqués.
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
        # C:\php\<version>\php.exe, la plus récente d'abord. Les dossiers
        # s'appellent « 8.4 » sur ce poste, « 84 » ailleurs : on lit la version
        # dans le nom plutôt que de deviner l'écriture.
        $phpDirs = @(Get-ChildItem -Path 'C:\php' -Directory -ErrorAction SilentlyContinue |
            Where-Object { Test-Path (Join-Path $_.FullName 'php.exe') } |
            Sort-Object -Descending { [int] (($_.Name -replace '[^0-9]', '') + '000').Substring(0, 3) })
        if ($phpDirs.Count -gt 0) { $phpExe = Join-Path $phpDirs[0].FullName 'php.exe' }
        elseif (Test-Path 'C:\php\php.exe') { $phpExe = 'C:\php\php.exe' }
    }
}

if ([string]::IsNullOrWhiteSpace($phpExe)) {
    Fail 'Aucun php.exe trouvé. Passez -Php <chemin>. Un fichier encodé ne peut plus être vérifié : le lint doit avoir lieu ici.'
}

Write-Host "  php : $phpExe"
$lintFailed = @()

# Par Invoke-Native, jamais « & php 2>&1 » : sous Windows PowerShell, la
# sortie d'erreur d'un .exe devient un ErrorRecord, et avec 'Stop' la première
# erreur de syntaxe PHP faisait échouer le script par exception — trace
# illisible — au lieu du rapport « N fichiers PHP invalides » ci-dessous. Or
# c'est précisément le cas où l'opérateur a besoin d'un message clair.
foreach ($f in @($files | Where-Object { $_.Rel -like '*.php' })) {
    $r = Invoke-Native -FilePath $phpExe -ArgumentList @('-n', '-l', $f.Full)
    if ($r.ExitCode -ne 0) {
        $lintFailed += "$($f.Rel) : $((($r.Out + ' ' + $r.Err) -replace '\s+', ' ').Trim())"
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
    Write-Step "Encodage IonCube (PHP $PhpTarget et plus : encodage(s) $($Encodings -join ' + '), génération $EncoderGeneration)"

    # ── Localiser l'encodeur ───────────────────────────────────────────────
    # Il n'existe pas de « ioncube_encoder.exe » sous Windows : un exécutable
    # par langage PHP (ioncube_encoder81.exe, …82.exe), et une copie par
    # génération (racine = courante, legacy\, obsolete\).
    $encRoot = $Encoder
    if ([string]::IsNullOrWhiteSpace($encRoot)) {
        $installs = @(Get-ChildItem -Path @(${env:ProgramFiles(x86)}, $env:ProgramFiles) -Directory `
                -Filter 'ionCube PHP Encoder*' -ErrorAction SilentlyContinue |
            Sort-Object -Descending {
                $m = [regex]::Match($_.Name, '\d+(\.\d+)*')
                if (-not $m.Success) { [version] '0.0' }
                elseif ($m.Value -match '\.') { [version] $m.Value }
                else { [version] ($m.Value + '.0') }
            })
        if ($installs.Count -gt 0) { $encRoot = $installs[0].FullName }
    }
    if ([string]::IsNullOrWhiteSpace($encRoot) -or -not (Test-Path $encRoot -PathType Container)) {
        Write-Host ''
        Write-Host '  L''encodeur ionCube est introuvable.' -ForegroundColor Red
        Write-Host '  Indiquez son DOSSIER d''installation avec'
        Write-Host '    -Encoder "C:\Program Files (x86)\ionCube PHP Encoder 15.0.1"'
        Write-Host '  ou validez la chaîne sans encoder avec -SkipEncode.'
        Fail 'Encodage impossible.'
    }
    $genDir = switch ($EncoderGeneration) {
        'current' { $encRoot }
        'legacy' { Join-Path $encRoot 'legacy' }
        'obsolete' { Join-Path $encRoot 'obsolete' }
    }
    $passes = @()
    foreach ($v in $Encodings) {
        $exe = Join-Path $genDir ('ioncube_encoder{0}.exe' -f ($v -replace '\.', ''))
        if (-not (Test-Path $exe)) {
            Fail "Encodeur PHP $v absent de la génération « $EncoderGeneration » : $exe"
        }
        $passes += [pscustomobject]@{ Php = $v; Exe = $exe }
    }
    Write-Host "  encodeur : $genDir"

    # ── Arborescences dédiées ──────────────────────────────────────────────
    # La source de l'encodeur ne contient QUE les fichiers « encode » de la
    # liste blanche : lang\*.php, eux aussi des .php, doivent rester en clair,
    # et aucun motif --copy/--ignore n'a à redire ce que la liste blanche dit
    # déjà. Les chemins relatifs sont préservés — indispensable pour
    # SmarterMailMetricsProvider.php, autoloadé par namespace.
    $encSrc = "$stage-src"
    $encOut = "$stage-enc"
    $toEncode = @($files | Where-Object { $_.Mode -eq 'encode' })
    foreach ($f in $toEncode) {
        $dest = Join-Path $encSrc $f.Rel
        $destDir = Split-Path -Parent $dest
        if (-not (Test-Path $destDir)) { New-Item -ItemType Directory -Path $destDir -Force | Out-Null }
        Copy-Item -LiteralPath $f.Full -Destination $dest -Force
    }

    # ── Commentaires d'en-tête : la version, LISIBLE dans le fichier encodé ─
    # SmarterMailActivation::versionFromSource() lit MODVersion dans le SOURCE
    # de smartermail.php quand le module n'est pas chargé (cron DailyCronJob,
    # addon de facturation). Une fois encodé, ce source n'existe plus : sans
    # cette ligne, la version lue serait « 0.0.0 » et le module annoncerait une
    # mise à jour en permanence, chez tous les clients. L'en-tête d'un fichier
    # ionCube reste en clair : la même expression régulière l'y retrouve —
    # vérifié plus bas, sur le fichier réellement produit.
    $header = @('--add-comment', "SmarterMail for WHMCS $Version", '--add-comment', "'MODVersion' => '$Version'")

    # ── Passes d'encodage, avec reprise ────────────────────────────────────
    # Toolbox a mesuré qu'un encodeur ionCube meurt parfois sur une corruption
    # de son propre tas (0xC0000374, 0xC0000005), au hasard d'un fichier qui
    # s'encode sans problème au passage suivant. Toute erreur reprend donc
    # depuis une cible VIDE ; une vraie erreur (syntaxe hors du langage PHP
    # visé, par exemple) échoue à chaque essai et reste bloquante.
    $maxTries = 3
    for ($try = 1; ; $try++) {
        if (Test-Path $encOut) { Remove-Item -LiteralPath $encOut -Recurse -Force }
        $why = $null
        for ($i = 0; $i -lt $passes.Count; $i++) {
            $a = @()
            if ($passes.Count -gt 1) { $a += $(if ($i -eq 0) { '--bundle' } else { '--add-to-bundle' }) }
            $a += '--no-doc-comments'
            if ($i -eq 0) { $a += $header }
            $a += @($encSrc, '-o', $encOut)

            $r = Invoke-Native -FilePath $passes[$i].Exe -ArgumentList $a
            if ($r.ExitCode -ne 0) {
                $why = "PHP $($passes[$i].Php), code $($r.ExitCode) : $((($r.Out + ' ' + $r.Err) -replace '\s+', ' ').Trim())"
                break
            }
        }
        if ($null -eq $why) { break }
        if ($try -ge $maxTries) { Fail "L'encodeur a échoué à chacun des $try essais. Dernier : $why" }
        Write-Warn2 "Encodeur en échec ($why) — nouvel essai depuis une cible vide ($($try + 1)/$maxTries)"
    }
    Write-Ok "$($toEncode.Count) fichiers encodés en $($passes.Count) passe(s)"

    # ── Contrôle 1 : chaque fichier encodé porte TOUS les encodages ─────────
    # L'en-tête « <?php //ICB0 81:… 82:… » liste les langages du bundle. Un
    # fichier en clair (option mal passée) ou à qui il manque un encodage ne
    # se chargerait pas sur une partie des serveurs clients.
    function Read-Head([string] $Path, [int] $Bytes) {
        $fs = [System.IO.File]::OpenRead($Path)
        try {
            $buf = New-Object byte[] $Bytes
            $len = $fs.Read($buf, 0, $Bytes)
        } finally { $fs.Dispose() }
        return [System.Text.Encoding]::ASCII.GetString($buf, 0, $len)
    }

    $want = (@($Encodings | ForEach-Object { $_ -replace '\.', '' }) | Sort-Object) -join ' '
    $bad = @()
    foreach ($f in $toEncode) {
        $p = Join-Path $encOut $f.Rel
        if (-not (Test-Path $p)) { $bad += "$($f.Rel) : absent de la sortie de l'encodeur"; continue }
        $head = Read-Head $p 600
        if ($head -notmatch '^<\?php //ICB0 ([0-9a-f: ]+)') { $bad += "$($f.Rel) : EN CLAIR"; continue }
        $got = (@([regex]::Matches($Matches[1], '(\d+):[0-9a-f]+') | ForEach-Object { $_.Groups[1].Value }) | Sort-Object) -join ' '
        if ($got -ne $want) { $bad += "$($f.Rel) : encodages « $got », attendus « $want »" }
    }
    $produced = @(Get-ChildItem -Path $encOut -Recurse -File).Count
    if ($produced -ne $toEncode.Count) {
        $bad += "l'encodeur a produit $produced fichiers pour $($toEncode.Count) attendus"
    }
    if ($bad.Count -gt 0) {
        $bad | ForEach-Object { Write-Host "  ENCODAGE $_" -ForegroundColor Red }
        Fail 'Sortie de l''encodeur non conforme — rien ne sera archivé.'
    }
    Write-Ok "Chaque fichier encodé porte le bundle complet (PHP $($Encodings -join ' + '))"

    # Les versions encodées remplacent les sources dans l'arborescence livrée.
    foreach ($f in $toEncode) {
        Copy-Item -LiteralPath (Join-Path $encOut $f.Rel) -Destination (Join-Path $stage $f.Rel) -Force
    }
    Remove-Item -LiteralPath $encSrc, $encOut -Recurse -Force -ErrorAction SilentlyContinue

    # ── Contrôle 2 : la version reste lisible sans exécuter le module ───────
    # Même lecture que SmarterMailActivation::versionFromSource() : 40 000
    # premiers octets, même expression régulière.
    $mainEncoded = Join-Path $stage 'modules/servers/smartermail/smartermail.php'
    if ((Read-Head $mainEncoded 40000) -notmatch "'MODVersion'\s*=>\s*'([0-9][0-9.]*)'" -or $Matches[1] -ne $Version) {
        Fail 'MODVersion illisible dans smartermail.php encodé : le module rapporterait « 0.0.0 » depuis le cron et l''addon.'
    }
    Write-Ok "MODVersion $Version lisible dans smartermail.php encodé (repli versionFromSource)"
}

# ════════════════════════════════════════════════════════════════════════════
#  7 bis. SIGNATURE — sur l'arborescence FINALE (fichiers encodés)
# ════════════════════════════════════════════════════════════════════════════
# Le manifeste porte le sha256 de chaque fichier tel qu'il partira dans le zip :
# il est donc calculé APRÈS l'encodage. Le module installé refuse toute archive
# non signée, signée par une clé inconnue, ou dont un fichier diffère.
$signer = Join-Path $PSScriptRoot 'signing.php'
# php -n ne charge aucune extension : openssl (signer) et zip (vérifier) sont
# chargées explicitement depuis le dossier ext\ du PHP retenu pour le lint.
$phpExtArgs = @('-n', '-d', "extension_dir=$(Join-Path (Split-Path -Parent $phpExe) 'ext')",
    '-d', 'extension=openssl', '-d', 'extension=zip')
$signed = $false

if ($SigningKeyPem -ne '') {
    Write-Step "Signature (RSA-SHA256, key_id $SigningKeyId)"
    if ($SigningKeyId -eq '') { Fail 'SigningKeyId requis avec SigningKeyPem.' }
    # Clé privée sur l'ENTRÉE STANDARD : ni ligne de commande, ni disque.
    $r = Invoke-Native -FilePath $phpExe -ArgumentList ($phpExtArgs + @($signer, 'sign', $stage, $Version, $SigningKeyId)) -StandardInput $SigningKeyPem
    if ($r.ExitCode -ne 0) { Fail "signature impossible : $((($r.Out + ' ' + $r.Err) -replace '\s+', ' ').Trim())" }
    Write-Ok $r.Out.Trim()
    foreach ($sigFile in @('manifest.json', 'manifest.json.sig')) {
        $files += [pscustomobject]@{ Rel = $sigFile; Full = (Join-Path $stage $sigFile); Mode = 'signature' }
    }
    $signed = $true
} elseif ($RequireSignature) {
    Fail 'Clé de signature requise : une archive non signée serait refusée par tous les modules (tools\deploy.bat --init-signing).'
} else {
    Write-Step 'Signature IGNORÉE (aucune clé fournie)'
    Write-Warn2 'Archive NON SIGNÉE : tout module 1.31.0 ou plus récent la refusera. Ne pas la publier.'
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

# ── L'archive passe-t-elle la vérification du MODULE ? ──────────────────────
# Même code que le parc (SmarterMailUpdater::readArchive), mêmes clés
# publiques épinglées. Une clé non épinglée, une signature qui ne couvre pas
# le zip réel : refus ici, plutôt qu'une mise à jour refusée chez chaque client.
if ($signed) {
    $r = Invoke-Native -FilePath $phpExe -ArgumentList ($phpExtArgs + @($signer, 'verify', $zipPath, $Version))
    if ($r.ExitCode -ne 0) {
        Remove-Item -LiteralPath $zipPath -Force -ErrorAction SilentlyContinue
        Fail "le module REFUSERAIT cette archive — supprimée. $((($r.Out + ' ' + $r.Err) -replace '\s+', ' ').Trim())"
    }
    Write-Ok "vérifiée comme le module la vérifiera : $($r.Out.Trim())"
}

# ════════════════════════════════════════════════════════════════════════════
#  8 bis. EXÉCUTION SOUS IONCUBE LOADER — l'archive elle-même, extraite
# ════════════════════════════════════════════════════════════════════════════
$runtimeTested = @()
if (-not $SkipEncode) {
    Write-Step 'Exécution sous ionCube Loader'
    if ($RuntimeTests.Count -eq 0) {
        Write-Warn2 'Aucun couple PHP/Loader configuré : chargement réel NON vérifié (ioncube.runtime_tests).'
    } else {
        $probe = Join-Path $PSScriptRoot 'test-encoded.php'
        $unz = "$stage-unzip"
        [System.IO.Compression.ZipFile]::ExtractToDirectory($zipPath, $unz)
        $rtFailed = @()
        try {
            foreach ($pair in $RuntimeTests) {
                $tPhp, $tLoader = $pair -split '\|', 2
                if (-not (Test-Path $tPhp) -or -not (Test-Path $tLoader)) {
                    $rtFailed += "introuvable : $pair"
                    continue
                }
                Write-Host "  $tPhp"
                $rtArgs = @('-n', '-d', "zend_extension=$tLoader")
                # openssl, si ce PHP l'a : test-encoded.php vérifie alors la
                # signature avec le code ENCODÉ du module (sinon il le signale).
                $tExt = Join-Path (Split-Path -Parent $tPhp) 'ext'
                if (Test-Path (Join-Path $tExt 'php_openssl.dll')) {
                    $rtArgs += @('-d', "extension_dir=$tExt", '-d', 'extension=openssl')
                }
                $r = Invoke-Native -FilePath $tPhp -ArgumentList ($rtArgs + @($probe, $unz, $Version))
                $out = ($r.Out + $r.Err).TrimEnd()
                if ($out -ne '') { $out -split "`r?`n" | ForEach-Object { Write-Host $_ } }
                if ($r.ExitCode -ne 0) {
                    $rtFailed += "$tPhp (code $($r.ExitCode))"
                } elseif ($r.Out -match 'PHP (\S+) .*ionCube Loader (\S+)') {
                    $runtimeTested += "PHP $($Matches[1]) / Loader $($Matches[2])"
                }
            }
        } finally {
            Remove-Item -LiteralPath $unz -Recurse -Force -ErrorAction SilentlyContinue
        }
        if ($rtFailed.Count -gt 0) {
            # Pas d'archive non prouvée qui traîne dans dist\ : elle finirait
            # téléversée à la main.
            Remove-Item -LiteralPath $zipPath -Force -ErrorAction SilentlyContinue
            $rtFailed | ForEach-Object { Write-Host "  ÉCHEC $_" -ForegroundColor Red }
            Fail 'Le module encodé ne se charge pas partout — archive supprimée.'
        }
        Write-Ok "Chargé et vérifié sous : $($runtimeTested -join ' · ')"
    }
}

$zipInfo = Get-Item $zipPath
$sha = (Get-FileHash -Algorithm SHA256 -LiteralPath $zipPath).Hash.ToLower()

Write-Ok "$ZipName — $([math]::Round($zipInfo.Length / 1KB, 1)) Ko"
Write-Ok "sha256 = $sha"

$manifest = [ordered]@{
    product     = $ProductSlug
    channel     = $Channel
    version     = $Version
    php_target  = $(if ($SkipEncode) { $null } else { $PhpTarget })
    php_encodings = $(if ($SkipEncode) { @() } else { @($Encodings) })
    encoder     = $(if ($SkipEncode) { $null } else { "$(Split-Path -Leaf $encRoot) / $EncoderGeneration" })
    encoded     = (-not $SkipEncode.IsPresent)
    runtime_tested = @($runtimeTested)
    signed      = $signed
    signing_key_id = $(if ($signed) { $SigningKeyId } else { $null })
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
