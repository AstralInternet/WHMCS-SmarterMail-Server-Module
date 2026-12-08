<#
.SYNOPSIS
    Lance un exécutable natif et rapporte { ExitCode, Out, Err }.

.DESCRIPTION
    Partagé par build\package.ps1 (php, encodeur ionCube) et tools\deploy.ps1
    (curl, git), qui le chargent par « . ». Une seule implémentation : les deux
    scripts ont rencontré les mêmes pièges, et deux copies finiraient par
    diverger.

    ─── POURQUOI PAS « & exe args 2>&1 » NI « cmd /c » ─────────────────────
    • Sous Windows PowerShell 5.1, la sortie d'erreur d'un .exe devient un
      ErrorRecord : avec ErrorActionPreference 'Stop', le premier message de
      l'outil lève une exception au lieu d'être rapporté proprement.
    • « cmd /c » casse sur les chemins à espaces ET parenthèses — or
      l'encodeur ionCube vit dans « C:\Program Files (x86)\… ».

    Ici : un Process, des arguments cités selon les règles de
    CommandLineToArgvW, les deux flux lus EN PARALLÈLE (un tampon plein ne peut
    pas bloquer l'outil), et une entrée standard optionnelle. curl y lit ses
    identifiants (« -K - ») : le mot de passe FTP ne passe ainsi jamais sur une
    ligne de commande, visible de tout processus de la machine.
#>

function ConvertTo-NativeArgument([string] $Value) {
    if ($Value -eq '') { return '""' }
    if ($Value -notmatch '[\s"]') { return $Value }
    # Antislashs doublés devant un guillemet échappé et devant le guillemet
    # fermant : sinon « C:\dossier\ » avalerait le guillemet qui le suit.
    $q = $Value -replace '(\\*)"', '$1$1\"'
    $q = $q -replace '(\\+)$', '$1$1'
    return '"' + $q + '"'
}

function Invoke-Native {
    param(
        [Parameter(Mandatory = $true)] [string] $FilePath,
        [string[]] $ArgumentList = @(),
        [string] $StandardInput = '',
        [string] $WorkingDirectory = ''
    )

    $psi = New-Object System.Diagnostics.ProcessStartInfo
    $psi.FileName = $FilePath
    $psi.Arguments = (@($ArgumentList | ForEach-Object { ConvertTo-NativeArgument $_ }) -join ' ')
    $psi.UseShellExecute = $false
    $psi.CreateNoWindow = $true
    $psi.RedirectStandardInput = $true
    $psi.RedirectStandardOutput = $true
    $psi.RedirectStandardError = $true
    $psi.StandardOutputEncoding = [System.Text.Encoding]::UTF8
    $psi.StandardErrorEncoding = [System.Text.Encoding]::UTF8
    if ($WorkingDirectory -ne '') { $psi.WorkingDirectory = $WorkingDirectory }

    $p = New-Object System.Diagnostics.Process
    $p.StartInfo = $psi

    # ─── LE BOM DE « chcp 65001 » ───────────────────────────────────────────
    # .NET Framework crée l'entrée standard redirigée avec l'encodage de la
    # CONSOLE et la vide aussitôt (AutoFlush) : sous « chcp 65001 » — ce que
    # fait deploy.bat —, c'est un UTF-8 qui écrit son BOM dans le tube AVANT
    # toute écriture de notre part. curl lisait alors « ﻿user = … » :
    # option inconnue, code 2, connexion jamais tentée. Hors chcp, aucun BOM :
    # le défaut n'apparaissait qu'en conditions réelles. Le temps du
    # lancement, la console reçoit donc un UTF-8 SANS BOM, puis retrouve le sien.
    $prevIn = $null
    try { $prevIn = [Console]::InputEncoding } catch { }
    $swapped = $false
    if ($null -ne $prevIn -and $prevIn.GetPreamble().Length -gt 0) {
        try { [Console]::InputEncoding = New-Object System.Text.UTF8Encoding($false); $swapped = $true } catch { }
    }
    try {
        [void] $p.Start()
    } catch {
        return [pscustomobject]@{ ExitCode = -1; Out = ''; Err = "impossible de lancer $FilePath : $($_.Exception.Message)" }
    } finally {
        if ($swapped) { try { [Console]::InputEncoding = $prevIn } catch { } }
    }

    try {
        $out = $p.StandardOutput.ReadToEndAsync()
        $err = $p.StandardError.ReadToEndAsync()
        # Octets UTF-8 sans BOM, écrits SOUS le StreamWriter : leur forme ne
        # dépend plus de l'encodage de la console.
        if ($StandardInput -ne '') {
            $bytes = (New-Object System.Text.UTF8Encoding($false)).GetBytes($StandardInput)
            $p.StandardInput.BaseStream.Write($bytes, 0, $bytes.Length)
            $p.StandardInput.BaseStream.Flush()
        }
        $p.StandardInput.Close()
        $p.WaitForExit()

        return [pscustomobject]@{ ExitCode = $p.ExitCode; Out = $out.Result; Err = $err.Result }
    } finally {
        $p.Dispose()
    }
}
