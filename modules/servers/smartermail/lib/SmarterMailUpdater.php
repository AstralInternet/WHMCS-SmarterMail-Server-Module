<?php
/**
 * ============================================================================
 *  SmarterMailUpdater.php — Mise à jour du module depuis WHMCS
 * ============================================================================
 *
 *  Déclenchée À LA MAIN par un administrateur, depuis l'onglet « Licence » de
 *  l'addon (bouton + fenêtre de confirmation). Jamais par un cron, jamais par
 *  un chemin de facturation ou de provisionnement.
 *
 *  ── LE FLUX ────────────────────────────────────────────────────────────────
 *
 *    1. heartbeat forcé → la version proposée est-elle TOUJOURS couverte ?
 *       (et est-ce bien celle que l'admin a confirmée ?)
 *    2. `download-grant` → URL signée, liée à l'IP de ce serveur, ~120 s
 *    3. téléchargement HTTPS dans un dossier de travail privé (0700)
 *    4. contrôle de l'archive AVANT d'écrire quoi que ce soit : chemins sûrs,
 *       fichiers indispensables présents, MODVersion = version demandée
 *    5. contrôle des droits d'écriture sur CHAQUE fichier à remplacer
 *    6. copie de l'installation actuelle (zip) — pas de copie, pas de MAJ
 *    7. écriture fichier par fichier (remplacement atomique), points d'entrée
 *       en dernier ; à la moindre erreur, tout ce qui a été écrit est restauré
 *    8. OPcache invalidé, version relue sur le disque
 *
 *  ── CE QUE CE FICHIER NE FAIT PAS ──────────────────────────────────────────
 *
 *  • Il ne touche PAS à la base de données. Les tables du module se mettent à
 *    niveau d'elles-mêmes au chargement suivant (`_sm_ensure*Table()`), avec
 *    le nouveau code. D'où la sauvegarde de la base exigée par la fenêtre de
 *    confirmation : c'est le seul état que la copie des fichiers ne couvre pas.
 *  • Il ne supprime AUCUN fichier : un fichier retiré d'une version reste en
 *    place, inerte. Supprimer dans une arborescence WHMCS sur la foi d'une
 *    liste téléchargée serait un risque sans bénéfice.
 *  • Il ne décide pas du droit : le `download-grant` accorde ou refuse. Ce
 *    fichier ne fait que transporter et poser des octets.
 *
 *  ── POURQUOI LE NOUVEAU CODE NE TOURNE PAS DANS CETTE REQUÊTE ──────────────
 *
 *  PHP a déjà compilé l'addon et ses `lib/` quand la mise à jour démarre :
 *  remplacer les fichiers ne change rien à la requête en cours, qui se termine
 *  avec l'ancien code. C'est voulu — et c'est pourquoi l'interface recharge la
 *  page ensuite : c'est ce rechargement qui exécute la nouvelle version.
 * ============================================================================
 */

if (!defined('WHMCS')) {
    die('Accès direct interdit.');
}

require_once __DIR__ . '/SmarterMailActivation.php';

/**
 * Échec d'une étape, porteur d'un code stable (pour l'UI et les tests) et d'un
 * message destiné à l'administrateur — en français, actionnable.
 */
class SmarterMailUpdateException extends \RuntimeException
{
    public string $reason;

    public function __construct(string $reason, string $message)
    {
        parent::__construct($message);
        $this->reason = $reason;
    }
}

class SmarterMailUpdater
{
    /** Seules ces arborescences sont écrites — tout le reste de l'archive est ignoré. */
    public const INSTALL_PREFIXES = [
        'modules/servers/smartermail/',
        'modules/addons/smartermail_billing/',
    ];

    /**
     * Sans eux le module ne se charge pas : une archive qui en manque un est
     * refusée. Écrits EN DERNIER, dans cet ordre — `hooks.php` est chargé par
     * chaque page de WHMCS : l'écrire avant ses `lib/` ouvrirait une fenêtre où
     * il appelle du code qui n'existe pas encore.
     */
    public const ENTRY_POINTS = [
        'modules/servers/smartermail/smartermail.php',
        'modules/addons/smartermail_billing/smartermail_billing.php',
        'modules/servers/smartermail/hooks.php',
    ];

    /** Porte MODVersion, lisible même encodé (cf. build/package.ps1). */
    public const MAIN_ENTRY = 'modules/servers/smartermail/smartermail.php';

    /** L'archive fait ~1 Mo : ces plafonds n'arrêtent qu'une réponse aberrante. */
    public const MAX_ARCHIVE_BYTES = 50 * 1024 * 1024;

    public const MAX_EXTRACTED_BYTES = 150 * 1024 * 1024;

    public const MAX_ENTRIES = 2000;

    public const DOWNLOAD_TIMEOUT = 180;

    /** Copies de l'installation conservées (les plus récentes). */
    public const KEEP_BACKUPS = 3;

    /** Réglage global (mod_sm_settings) : trace de la dernière mise à jour. */
    public const LAST_KEY = 'update_last';

    private SmarterMailActivation $activation;

    /** Racine WHMCS, en barres obliques. */
    private string $root;

    private ?string $workBase;

    /** OPcache a refusé une invalidation (opcache.restrict_api). */
    private bool $opcacheRefused = false;

    /**
     * @param SmarterMailActivation|null $activation Client de licence (injectable pour les tests)
     * @param string|null                $root       Racine WHMCS ; défaut : celle qui contient CE fichier
     * @param string|null                $workBase   Dossier de travail ; défaut : dossier temporaire du système
     */
    public function __construct(
        ?SmarterMailActivation $activation = null,
        ?string $root = null,
        ?string $workBase = null
    ) {
        $this->activation = $activation ?? _sm_activation();
        // La racine est déduite de l'emplacement de ce fichier, pas de ROOTDIR :
        // ce sont CES fichiers-là qu'on remplace, où qu'ils soient.
        $this->root = rtrim(str_replace('\\', '/', $root ?? dirname(__DIR__, 4)), '/');
        $this->workBase = $workBase !== null ? rtrim(str_replace('\\', '/', $workBase), '/') : null;
    }

    /**
     * Extension PHP manquante pour la mise à jour automatique, ou null.
     * Public : l'onglet Licence ne propose pas un bouton voué à l'échec.
     */
    public static function missingRequirement(): ?string
    {
        if (!class_exists('ZipArchive')) {
            return 'l\'extension PHP « zip » est absente';
        }
        if (!function_exists('curl_init')) {
            return 'l\'extension PHP « curl » est absente';
        }

        return null;
    }

    /** Version installée, lue sur le disque de la racine mise à jour. */
    public function installedVersion(): string
    {
        return SmarterMailActivation::versionFromSource($this->root . '/' . self::MAIN_ENTRY)
            ?? $this->activation->installedVersion();
    }

    // =========================================================================
    //  POINT D'ENTRÉE
    // =========================================================================

    /**
     * Met le module à jour vers la version couverte la plus récente.
     *
     * Ne lève jamais : toute erreur revient dans le tableau, avec un message
     * prêt à afficher.
     *
     * @param  string $expectedVersion Version que l'admin a confirmée dans la
     *                                 fenêtre. Si le serveur propose autre chose
     *                                 entre-temps, on refuse plutôt que
     *                                 d'installer une version non confirmée.
     * @return array{ok:bool, code:string, message:string, from:string, to:?string,
     *               backup:?string, files:int, opcache_refused:bool}
     */
    public function run(string $expectedVersion): array
    {
        $from = '0.0.0';
        $result = [
            'ok' => false, 'code' => 'internal', 'message' => '', 'from' => $from, 'to' => null,
            'backup' => null, 'files' => 0, 'opcache_refused' => false,
        ];

        $lock = null;
        $runDir = null;

        try {
            $from = $this->installedVersion();
            $result['from'] = $from;

            $missing = self::missingRequirement();
            if ($missing !== null) {
                throw new SmarterMailUpdateException('requirements',
                    'Mise à jour automatique impossible : ' . $missing . '. Installez-la, ou mettez à jour '
                    . 'à la main depuis votre espace client.');
            }

            // Le travail ne doit pas être coupé à mi-écriture parce que l'admin
            // a fermé l'onglet, ni par max_execution_time sur un lien lent.
            @set_time_limit(300);
            @ignore_user_abort(true);

            $lock = $this->acquireLock();

            $target = $this->confirmTarget($expectedVersion, $from);
            $result['to'] = $target;

            $grant = $this->activation->downloadGrant($target);
            if (!$grant['ok']) {
                throw new SmarterMailUpdateException('grant', self::grantMessage($grant, $target));
            }

            $runDir = $this->makeRunDir();
            $zipPath = $runDir . '/' . $grant['file'];
            $this->download((string) $grant['url'], $zipPath);

            if ($grant['sha256'] !== null && !hash_equals($grant['sha256'], (string) hash_file('sha256', $zipPath))) {
                throw new SmarterMailUpdateException('checksum',
                    'L\'archive téléchargée ne correspond pas à l\'empreinte publiée : elle a été '
                    . 'altérée ou tronquée en route. Rien n\'a été modifié ; réessayez.');
            }

            $files = $this->readArchive($zipPath, $target);
            $this->preflight($files);

            $backup = $this->backup($from);
            $result['backup'] = $backup;

            $written = $this->install($files, $backup);

            // Relire sur le DISQUE, pas la variable : c'est ce que verra la
            // prochaine requête.
            clearstatcache(true);
            $now = SmarterMailActivation::versionFromSource($this->root . '/' . self::MAIN_ENTRY);
            if ($now !== $target) {
                $failed = $this->rollback($written);
                throw new SmarterMailUpdateException('verify',
                    'Après écriture, la version lue sur le disque est ' . ($now ?? 'illisible')
                    . ' au lieu de ' . $target . '. '
                    . ($failed === []
                        ? 'Les fichiers d\'origine ont été restaurés.'
                        : 'Restauration incomplète — restaurez depuis la copie : ' . $backup));
            }

            $this->record($from, $target, $backup, count($written));

            return array_merge($result, [
                'ok'              => true,
                'code'            => 'updated',
                'message'         => 'Module mis à jour : ' . $from . ' → ' . $target . '.',
                'files'           => count($written),
                'opcache_refused' => $this->opcacheRefused,
            ]);
        } catch (SmarterMailUpdateException $e) {
            $this->log('SmarterMail : mise à jour ' . $from . ' → ' . ($result['to'] ?? '?')
                . ' refusée (' . $e->reason . ') : ' . $e->getMessage());

            return array_merge($result, ['code' => $e->reason, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->log('SmarterMail : mise à jour — erreur inattendue : ' . $e->getMessage()
                . ' @ ' . $e->getFile() . ':' . $e->getLine());

            return array_merge($result, [
                'code'    => 'internal',
                'message' => 'Erreur inattendue pendant la mise à jour : ' . $e->getMessage(),
            ]);
        } finally {
            if ($runDir !== null) {
                $this->removeTree($runDir);
            }
            if (is_resource($lock)) {
                @flock($lock, LOCK_UN);
                @fclose($lock);
            }
        }
    }

    // =========================================================================
    //  ÉTAPES
    // =========================================================================

    /**
     * Revérifie auprès du serveur que la mise à jour est toujours accordée, et
     * que c'est bien la version que l'admin a confirmée.
     */
    private function confirmTarget(string $expectedVersion, string $from): string
    {
        // Forcé : l'état local peut dater du cron de la nuit. Un échec réseau ici
        // n'arrête rien — le `download-grant` tranchera de toute façon.
        $this->activation->heartbeat(true);
        $st = $this->activation->status();

        switch ($st['license']) {
            case 'active':
                break;
            case 'not_activated':
                throw new SmarterMailUpdateException('license',
                    'Le module n\'est pas activé. Saisissez votre clé dans cet onglet pour recevoir les mises à jour.');
            case 'revoked':
                throw new SmarterMailUpdateException('license',
                    'Cette clé a été activée sur un autre serveur : cette installation ne reçoit plus de mises à jour. '
                    . 'Réactivez la clé dans cet onglet si elle doit servir ici.');
            default:
                throw new SmarterMailUpdateException('unknown',
                    'Impossible de vérifier la licence : le serveur d\'activation n\'a pas répondu. '
                    . 'Réessayez dans quelques minutes.');
        }

        switch ($st['update']) {
            case 'update_available':
                break;
            case 'up_to_date':
                throw new SmarterMailUpdateException('up_to_date',
                    'Le module est déjà à jour (version ' . $st['installed'] . ').');
            case 'update_blocked':
                throw new SmarterMailUpdateException('not_covered',
                    'La version ' . $st['latest'] . ' est parue après la fin de votre fenêtre de mises à jour'
                    . ($st['support_expires_at'] ? ' (' . $st['support_expires_at'] . ')' : '')
                    . '. Renouvelez pour y accéder.');
            default:
                throw new SmarterMailUpdateException('unknown',
                    'Impossible de confirmer qu\'une mise à jour est disponible : le serveur d\'activation '
                    . 'n\'a pas répondu. Réessayez dans quelques minutes.');
        }

        $target = (string) $st['target'];

        if ($expectedVersion !== '' && $expectedVersion !== $target) {
            throw new SmarterMailUpdateException('target_changed',
                'La version proposée est maintenant la ' . $target . ' (vous aviez confirmé la '
                . $expectedVersion . '). Rechargez la page pour confirmer cette version.');
        }

        if (!version_compare($target, $from, '>')) {
            throw new SmarterMailUpdateException('up_to_date',
                'La version installée (' . $from . ') n\'est pas plus ancienne que la ' . $target . '.');
        }

        return $target;
    }

    /**
     * Télécharge l'URL signée vers $dest.
     *
     * `protected` : point d'injection des tests (aucun réseau en test).
     */
    protected function download(string $url, string $dest): void
    {
        $fh = @fopen($dest, 'wb');
        if ($fh === false) {
            throw new SmarterMailUpdateException('io', 'Impossible d\'écrire l\'archive dans ' . $dest . '.');
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE           => $fh,
            // Le CDN sert le fichier lui-même (X-Accel-Redirect interne) : une
            // redirection HTTP n'est pas attendue, on ne la suit pas.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => self::DOWNLOAD_TIMEOUT,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_NOPROGRESS     => false,
            CURLOPT_PROGRESSFUNCTION => static function ($c, $total, $now): int {
                return ($total > self::MAX_ARCHIVE_BYTES || $now > self::MAX_ARCHIVE_BYTES) ? 1 : 0;
            },
        ]);

        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        // Pas de curl_close() : sans effet depuis PHP 8.0, déprécié en 8.5.
        unset($ch);
        fclose($fh);

        if ($ok === false) {
            throw new SmarterMailUpdateException('download', 'Téléchargement interrompu : ' . $err . '. Rien n\'a été modifié.');
        }
        if ($code !== 200) {
            $why = match ($code) {
                403 => 'le serveur de fichiers refuse l\'autorisation (HTTP 403). Elle est liée à l\'adresse IP '
                     . 'qui l\'a demandée et expire en deux minutes : si ce serveur sort sur Internet par plusieurs '
                     . 'adresses IP, la mise à jour automatique ne peut pas aboutir — mettez à jour à la main.',
                404 => 'l\'archive est introuvable sur le serveur de fichiers (HTTP 404). Contactez votre fournisseur.',
                default => 'réponse HTTP ' . $code . ' du serveur de fichiers.',
            };
            throw new SmarterMailUpdateException('download', 'Téléchargement impossible : ' . $why . ' Rien n\'a été modifié.');
        }
    }

    /**
     * Lit et contrôle l'archive EN MÉMOIRE. Rien n'est écrit tant que ce
     * contrôle n'a pas entièrement réussi.
     *
     * @return array<string,string> chemin relatif => contenu, fichiers installables seulement
     */
    public function readArchive(string $zipPath, string $target): array
    {
        $zip = new \ZipArchive();
        $rc = $zip->open($zipPath);
        if ($rc !== true) {
            throw new SmarterMailUpdateException('archive',
                'L\'archive téléchargée est illisible (code ZipArchive ' . var_export($rc, true) . '). Rien n\'a été modifié.');
        }

        $files = [];
        try {
            $n = $zip->numFiles;
            if ($n <= 0 || $n > self::MAX_ENTRIES) {
                throw new SmarterMailUpdateException('archive', 'Archive refusée : ' . $n . ' entrées.');
            }

            $total = 0;
            for ($i = 0; $i < $n; $i++) {
                $stat = $zip->statIndex($i);
                $name = is_array($stat) ? (string) $stat['name'] : '';

                // Un SEUL chemin douteux et toute l'archive est refusée : elle ne
                // vient pas de notre chaîne de construction.
                if (!self::isSafeEntryName($name)) {
                    throw new SmarterMailUpdateException('archive',
                        'Archive refusée : chemin interdit « ' . $name . ' ». Rien n\'a été modifié.');
                }
                if (substr($name, -1) === '/' || !self::isInstallable($name)) {
                    continue; // dossier, README.md, …
                }

                $total += (int) $stat['size'];
                if ($total > self::MAX_EXTRACTED_BYTES) {
                    throw new SmarterMailUpdateException('archive', 'Archive refusée : contenu décompressé trop volumineux.');
                }

                $data = $zip->getFromIndex($i);
                if (!is_string($data) || strlen($data) !== (int) $stat['size']) {
                    throw new SmarterMailUpdateException('archive',
                        'Archive endommagée : « ' . $name . ' » est illisible. Rien n\'a été modifié.');
                }
                $files[$name] = $data;
            }
        } finally {
            $zip->close();
        }

        $missing = array_diff(self::ENTRY_POINTS, array_keys($files));
        if ($missing !== []) {
            throw new SmarterMailUpdateException('archive',
                'Archive incomplète, il manque : ' . implode(', ', $missing) . '. Rien n\'a été modifié.');
        }

        $v = SmarterMailActivation::versionFromString($files[self::MAIN_ENTRY]);
        if ($v !== $target) {
            throw new SmarterMailUpdateException('archive',
                'L\'archive contient la version ' . ($v ?? 'inconnue') . ' au lieu de la ' . $target
                . '. Rien n\'a été modifié.');
        }

        return $files;
    }

    /**
     * Chemin d'entrée ZIP acceptable : relatif, en barres obliques, sans
     * remontée ni lecteur Windows. Le ZIP de `package.ps1` n'en produit pas
     * d'autres (il refuse lui-même les antislashs).
     */
    public static function isSafeEntryName(string $name): bool
    {
        if ($name === '' || strlen($name) > 400 || $name[0] === '/') {
            return false;
        }
        if (strpbrk($name, "\\\0:") !== false) {
            return false;
        }
        foreach (explode('/', rtrim($name, '/')) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') {
                return false;
            }
        }

        return true;
    }

    /** L'entrée appartient-elle au module (et pas à la racine de l'archive) ? */
    public static function isInstallable(string $name): bool
    {
        foreach (self::INSTALL_PREFIXES as $prefix) {
            if (strncmp($name, $prefix, strlen($prefix)) === 0 && strlen($name) > strlen($prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tous les fichiers à écrire sont-ils inscriptibles ? Vérifié AVANT la
     * moindre écriture : un échec de droits à mi-parcours laisserait un module
     * mélangé (même restauré, c'est une frayeur inutile).
     *
     * @param array<string,string> $files
     */
    private function preflight(array $files): void
    {
        $denied = [];
        foreach (array_keys($files) as $rel) {
            $dest = $this->root . '/' . $rel;
            if (is_dir($dest)) {
                $denied[] = $rel . ' (un dossier porte ce nom)';
                continue;
            }
            if (file_exists($dest)) {
                if (!is_writable($dest)) {
                    $denied[] = $rel;
                }
                continue;
            }
            // Nouveau fichier : le premier dossier existant doit être inscriptible.
            $dir = dirname($dest);
            while (!is_dir($dir) && dirname($dir) !== $dir) {
                $dir = dirname($dir);
            }
            if (!is_writable($dir)) {
                $denied[] = $rel;
            }
        }

        if ($denied !== []) {
            $who = self::phpUser();
            throw new SmarterMailUpdateException('permissions',
                'PHP' . ($who !== null ? ' (utilisateur « ' . $who . ' »)' : '') . ' ne peut pas écrire '
                . count($denied) . ' fichier(s) du module, dont : ' . implode(', ', array_slice($denied, 0, 4))
                . '. Donnez-lui les droits d\'écriture sur modules/servers/smartermail et '
                . 'modules/addons/smartermail_billing, ou mettez à jour à la main. Rien n\'a été modifié.');
        }
    }

    /**
     * Copie (zip) des deux arborescences du module telles qu'elles sont.
     * Pas de copie, pas de mise à jour : c'est le filet si la nouvelle version
     * déplaît une fois en service.
     *
     * @return string Chemin de la copie
     */
    private function backup(string $from): string
    {
        $dir = $this->workBase() . '/backups';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new SmarterMailUpdateException('backup', 'Impossible de créer le dossier de copie ' . $dir . '. Rien n\'a été modifié.');
        }

        $path = $dir . '/smartermail-' . $from . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::EXCL) !== true) {
            throw new SmarterMailUpdateException('backup', 'Impossible de créer la copie ' . $path . '. Rien n\'a été modifié.');
        }

        $count = 0;
        foreach (self::INSTALL_PREFIXES as $prefix) {
            $base = $this->root . '/' . rtrim($prefix, '/');
            if (!is_dir($base)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $f) {
                if (!$f->isFile()) {
                    continue;
                }
                $abs = str_replace('\\', '/', $f->getPathname());
                $rel = substr($abs, strlen($this->root) + 1);
                if (!$zip->addFile($abs, $rel)) {
                    $zip->close();
                    @unlink($path);
                    throw new SmarterMailUpdateException('backup', 'Copie impossible de ' . $rel . '. Rien n\'a été modifié.');
                }
                $count++;
            }
        }

        // addFile() est paresseux : c'est close() qui lit réellement les fichiers.
        if ($count === 0 || !$zip->close() || !is_file($path)) {
            @unlink($path);
            throw new SmarterMailUpdateException('backup',
                'La copie de l\'installation actuelle a échoué. Rien n\'a été modifié.');
        }

        @chmod($path, 0600);
        $this->pruneBackups($dir);

        return $path;
    }

    /**
     * Écrit les fichiers ; à la moindre erreur, restaure tout ce qui a été
     * écrit avant de rendre la main.
     *
     * @param  array<string,string> $files
     * @return array<string,?string> Journal : chemin relatif => ancien contenu (null = nouveau fichier)
     */
    private function install(array $files, string $backup): array
    {
        // Points d'entrée en dernier (cf. ENTRY_POINTS).
        $order = array_values(array_diff(array_keys($files), self::ENTRY_POINTS));
        foreach (self::ENTRY_POINTS as $entry) {
            $order[] = $entry;
        }

        $journal = [];
        try {
            foreach ($order as $rel) {
                $dest = $this->root . '/' . $rel;
                $old = null;
                if (is_file($dest)) {
                    $old = @file_get_contents($dest);
                    if ($old === false) {
                        throw new \RuntimeException('lecture impossible : ' . $rel);
                    }
                    if ($old === $files[$rel]) {
                        continue; // identique : rien à écrire (lang/, templates/ inchangés…)
                    }
                }
                // Journalisé AVANT d'écrire : une écriture à moitié faite se restaure aussi.
                $journal[$rel] = $old;
                $this->writeFile($dest, $files[$rel]);
            }
        } catch (\Throwable $e) {
            $failed = $this->rollback($journal);
            throw new SmarterMailUpdateException('install',
                'Échec de l\'écriture (' . $e->getMessage() . '). '
                . ($failed === []
                    ? 'Les fichiers d\'origine ont été restaurés : le module est inchangé.'
                    : 'Restauration INCOMPLÈTE (' . implode(', ', array_slice($failed, 0, 4)) . ') — '
                      . 'restaurez depuis la copie : ' . $backup));
        }

        $this->invalidate(array_keys($journal));

        return $journal;
    }

    /**
     * Remet chaque fichier journalisé dans son état d'avant.
     *
     * @param  array<string,?string> $journal
     * @return string[] Chemins qu'on n'a pas pu restaurer
     */
    private function rollback(array $journal): array
    {
        $failed = [];
        foreach (array_reverse($journal, true) as $rel => $old) {
            $dest = $this->root . '/' . $rel;
            try {
                if ($old === null) {
                    if (is_file($dest) && !@unlink($dest)) {
                        $failed[] = $rel;
                    }
                } else {
                    $this->writeFile($dest, $old);
                }
            } catch (\Throwable $e) {
                $failed[] = $rel;
            }
        }
        $this->invalidate(array_keys($journal));

        return $failed;
    }

    /**
     * Écrit un fichier.
     *
     * Fichier voisin puis rename() : remplacement ATOMIQUE. Une page WHMCS qui
     * charge hooks.php pendant la mise à jour voit l'ancien ou le nouveau,
     * jamais un fichier à moitié écrit. Repli sur une réécriture en place quand
     * le dossier n'est pas inscriptible mais le fichier l'est.
     *
     * `protected` : point d'injection des tests (panne d'écriture simulée).
     */
    protected function writeFile(string $dest, string $data): void
    {
        $dir = dirname($dest);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('dossier impossible à créer : ' . $dir);
        }

        $len = strlen($data);
        $tmp = $dir . '/.' . basename($dest) . '.smupd-' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $data) === $len) {
            if (is_file($dest)) {
                $perm = @fileperms($dest);
                if ($perm !== false) {
                    @chmod($tmp, $perm & 0777);
                }
            }
            if (@rename($tmp, $dest)) {
                return;
            }
        }
        @unlink($tmp);

        if (@file_put_contents($dest, $data, LOCK_EX) !== $len) {
            throw new \RuntimeException('écriture impossible : ' . $dest);
        }
    }

    /**
     * Sans invalidation, OPcache peut servir l'ANCIEN code compilé jusqu'à son
     * prochain contrôle d'horodatage — voire jamais (validate_timestamps=0).
     *
     * @param string[] $rels
     */
    private function invalidate(array $rels): void
    {
        clearstatcache(true);
        if (!function_exists('opcache_invalidate')) {
            return;
        }
        foreach ($rels as $rel) {
            if (substr($rel, -4) !== '.php') {
                continue;
            }
            // opcache.restrict_api peut l'interdire : avertissement étouffé, signalé à l'admin.
            if (@opcache_invalidate($this->root . '/' . $rel, true) === false && self::opcacheEnabled()) {
                $this->opcacheRefused = true;
            }
        }
    }

    // =========================================================================
    //  DOSSIER DE TRAVAIL, VERROU, TRACE
    // =========================================================================

    /**
     * Dossier privé (0700) hors de l'arborescence web.
     *
     * JAMAIS sous la racine WHMCS : une copie du module téléchargeable depuis le
     * web, c'est le produit offert — il s'exécute sans licence (c'est
     * contractuel), seules les mises à jour sont gardées.
     */
    private function workBase(): string
    {
        if ($this->workBase !== null) {
            if (!is_dir($this->workBase) && !@mkdir($this->workBase, 0700, true) && !is_dir($this->workBase)) {
                throw new SmarterMailUpdateException('workdir', 'Dossier de travail impossible à créer : ' . $this->workBase);
            }

            return $this->workBase;
        }

        // Un dossier par installation WHMCS : deux WHMCS sur la même machine ne
        // partagent ni verrou ni copies.
        $suffix = '/smartermail-update-' . substr(hash('sha256', $this->root), 0, 12);
        foreach ([sys_get_temp_dir(), (string) ini_get('upload_tmp_dir')] as $tmp) {
            if ($tmp === '') {
                continue;
            }
            $dir = rtrim(str_replace('\\', '/', $tmp), '/') . $suffix;
            if ((is_dir($dir) || @mkdir($dir, 0700, true)) && is_writable($dir)) {
                return $this->workBase = $dir;
            }
        }

        throw new SmarterMailUpdateException('workdir',
            'Aucun dossier temporaire inscriptible (sys_get_temp_dir() = ' . sys_get_temp_dir() . '). '
            . 'Vérifiez open_basedir et upload_tmp_dir dans la configuration PHP.');
    }

    private function makeRunDir(): string
    {
        $dir = $this->workBase() . '/run-' . bin2hex(random_bytes(6));
        if (!@mkdir($dir, 0700, true)) {
            throw new SmarterMailUpdateException('workdir', 'Dossier de travail impossible à créer : ' . $dir);
        }

        return $dir;
    }

    /**
     * Deux administrateurs (ou deux onglets) ne doivent jamais écrire en même
     * temps dans le module.
     *
     * @return resource
     */
    private function acquireLock()
    {
        $path = $this->workBase() . '/update.lock';
        $fh = @fopen($path, 'c');
        if ($fh === false) {
            throw new SmarterMailUpdateException('workdir', 'Verrou impossible à créer : ' . $path);
        }
        if (!flock($fh, LOCK_EX | LOCK_NB)) {
            fclose($fh);
            throw new SmarterMailUpdateException('busy',
                'Une mise à jour est déjà en cours (autre onglet ou autre administrateur). '
                . 'Attendez qu\'elle se termine, puis rechargez la page.');
        }

        return $fh;
    }

    /** Ne garde que les KEEP_BACKUPS copies les plus récentes. */
    private function pruneBackups(string $dir): void
    {
        $all = glob($dir . '/smartermail-*.zip') ?: [];
        usort($all, static fn ($a, $b) => (int) @filemtime($b) <=> (int) @filemtime($a));
        foreach (array_slice($all, self::KEEP_BACKUPS) as $old) {
            @unlink($old);
        }
    }

    private function removeTree(string $dir): void
    {
        foreach (@scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $p = $dir . '/' . $entry;
            if (is_dir($p) && !is_link($p)) {
                $this->removeTree($p);
            } else {
                @unlink($p);
            }
        }
        @rmdir($dir);
    }

    /** Trace pour l'onglet Licence et le journal d'activité de WHMCS. */
    private function record(string $from, string $to, string $backup, int $files): void
    {
        if (function_exists('_sm_setGlobalSetting')) {
            try {
                _sm_setGlobalSetting(self::LAST_KEY, [
                    'from' => $from, 'to' => $to, 'at' => time(), 'backup' => $backup, 'files' => $files,
                ]);
            } catch (\Throwable $e) {
                // La mise à jour est faite ; la trace n'est qu'un confort.
            }
        }
        $this->log('SmarterMail : module mis à jour ' . $from . ' → ' . $to . ' (' . $files
            . ' fichier(s) ; copie de l\'installation précédente : ' . $backup . ')');
    }

    private function log(string $msg): void
    {
        if (function_exists('logActivity')) {
            try {
                logActivity($msg);
            } catch (\Throwable $e) {
                // Journal indisponible : sans conséquence.
            }
        }
    }

    // =========================================================================
    //  MESSAGES
    // =========================================================================

    /** Codes du `download-grant` traduits en gestes concrets. */
    public static function grantMessage(array $grant, string $version): string
    {
        $meta = is_array($grant['meta'] ?? null) ? $grant['meta'] : [];
        $code = (string) ($grant['error'] ?? '');

        switch (true) {
            case $code === 'update_not_covered':
                return 'La version ' . $version . ' n\'est pas couverte par votre licence'
                    . (!empty($meta['support_expires_at']) ? ' (mises à jour jusqu\'au ' . $meta['support_expires_at'] . ')' : '')
                    . '. Renouvelez pour y accéder.';
            case $code === 'unknown_version':
                return 'La version ' . $version . ' n\'est pas publiée sur votre canal de mises à jour. '
                    . 'Rechargez la page : la version proposée sera recalculée.';
            case ($grant['code'] ?? 0) === 401:
                return 'Le serveur d\'activation ne reconnaît plus cette installation : la clé a probablement '
                    . 'été activée sur un autre serveur. Réactivez-la dans cet onglet.';
            case $code === 'forbidden':
                return 'Le serveur d\'activation refuse le téléchargement : aucune licence active pour ce produit '
                    . 'sur cette installation. Contactez votre fournisseur.';
            case $code === 'non activé':
                return 'Le module n\'est pas activé. Saisissez votre clé dans cet onglet.';
            case ($grant['code'] ?? 0) === 0 && $code !== 'version invalide':
                return 'Serveur d\'activation injoignable (' . $code . '). Rien n\'a été modifié ; '
                    . 'réessayez dans quelques minutes.';
            default:
                return 'Téléchargement refusé par le serveur d\'activation (' . ($code !== '' ? $code : 'raison inconnue')
                    . '). Rien n\'a été modifié. Contactez votre fournisseur si cela persiste.';
        }
    }

    private static function opcacheEnabled(): bool
    {
        return function_exists('opcache_get_status') && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN);
    }

    private static function phpUser(): ?string
    {
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $pw = @posix_getpwuid(posix_geteuid());
            if (is_array($pw) && !empty($pw['name'])) {
                return (string) $pw['name'];
            }
        }

        return null;
    }
}


// ============================================================================
//  HELPERS — surface consommée par l'addon (jamais d'exception)
// ============================================================================

/**
 * Lance la mise à jour. Ne lève jamais.
 *
 * @return array Voir SmarterMailUpdater::run().
 */
function _sm_updaterRun(string $expectedVersion): array
{
    try {
        return (new SmarterMailUpdater())->run($expectedVersion);
    } catch (\Throwable $e) {
        return [
            'ok' => false, 'code' => 'internal', 'message' => 'Erreur inattendue : ' . $e->getMessage(),
            'from' => '', 'to' => null, 'backup' => null, 'files' => 0, 'opcache_refused' => false,
        ];
    }
}

/**
 * Dernière mise à jour réussie, ou null.
 *
 * @return array{from:string, to:string, at:int, backup:string, files:int}|null
 */
function _sm_updaterLast(): ?array
{
    try {
        $v = function_exists('_sm_getGlobalSetting') ? _sm_getGlobalSetting(SmarterMailUpdater::LAST_KEY, null) : null;
        if (!is_array($v) || empty($v['to']) || !is_string($v['to'])) {
            return null;
        }

        return [
            'from'   => (string) ($v['from'] ?? ''),
            'to'     => $v['to'],
            'at'     => (int) ($v['at'] ?? 0),
            'backup' => (string) ($v['backup'] ?? ''),
            'files'  => (int) ($v['files'] ?? 0),
        ];
    } catch (\Throwable $e) {
        return null;
    }
}
