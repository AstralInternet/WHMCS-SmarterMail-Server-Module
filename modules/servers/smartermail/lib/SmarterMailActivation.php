<?php
/**
 * ============================================================================
 *  SmarterMailActivation.php — Licence du module (clé d'activation + MAJ)
 * ============================================================================
 *
 *  Règle commerciale : l'achat donne un droit d'EXÉCUTION PERPÉTUEL + une
 *  fenêtre de MISES À JOUR d'un an, repoussée par le renouvellement. Passé
 *  l'échéance, le module continue de fonctionner à l'identique ; seules les
 *  mises à jour sont refusées.
 *
 *  ── CE FICHIER NE DÉCIDE DE RIEN ────────────────────────────────────────────
 *
 *  Le verrou réel est le `download-grant` du serveur d'activation : sans
 *  autorisation, aucune URL signée Ed25519 n'est émise, et une telle URL ne se
 *  fabrique pas. Mettre un `if (licenceActive())` ici ne protégerait rien —
 *  IonCube empêche de LIRE le code, pas de corriger un booléen.
 *
 *  Conséquence heureuse : ce client est purement INFORMATIF (badge, « mise à
 *  jour disponible »). Il peut donc être totalement tolérant — et il l'est :
 *
 *    • AUCUNE fonction ne lève d'exception vers l'appelant ;
 *    • serveur d'activation injoignable, réponse illisible, licence échue,
 *      jamais activée → le module fonctionne exactement pareil ;
 *    • grâce hors ligne de 14 jours : on conserve le dernier état connu ;
 *      au-delà, l'état devient « inconnu » — et ne bloque toujours rien.
 *
 *  `downloadGrant()` relaie la demande d'archive de la mise à jour automatique
 *  (lib/SmarterMailUpdater.php), déclenchée à la main par un administrateur :
 *  là encore, c'est le serveur qui accorde ou refuse, jamais ce fichier.
 *
 *  ⚠️ NE JAMAIS appeler ces fonctions depuis un chemin de FACTURATION
 *  (`InvoiceCreation`) ni de PROVISIONNEMENT (`CreateAccount`). Après le travail
 *  de sûreté de facturation du module, il serait absurde qu'un appel réseau de
 *  licence puisse faire rater une facture. Le seul point d'appel périodique est
 *  le hook `DailyCronJob`, sous try/catch.
 *
 *  ── POURQUOI UN CLIENT AUTONOME ─────────────────────────────────────────────
 *
 *  Le serveur d'activation fournit `clients/php/ActivationClient.php`, mais il a
 *  été écrit pour le flux ZÉRO-CLÉ de Toolbox et ne convient pas ici (audit du
 *  2026-12-08) : aucun support de `license_key`, `enroll()` abandonne sans IP
 *  publique valide, et `heartbeat()` jette `support`/`available` — précisément
 *  les champs du badge. Surtout, ce client est DÉJÀ DÉPLOYÉ sur des serveurs
 *  clients : l'étendre ferait porter un risque à Toolbox pour un besoin qui ne
 *  le concerne pas. Ce module part en plus chez des hébergeurs tiers, encodé
 *  IonCube : il doit être self-contained.
 *
 *  @see Activation-Server/docs/SMARTERMAIL-MODULE-LICENSING.md
 * ============================================================================
 */

if (!defined('WHMCS')) {
    die('Accès direct interdit.');
}

/**
 * Client du serveur d'activation d'Astral, pour CE module.
 *
 * Instanciable (et sous-classable : `http()` est le point d'injection des
 * tests), mais l'usage courant passe par les helpers `_sm_act*()` en bas de
 * fichier, qui gèrent le singleton et avalent toute exception.
 */
class SmarterMailActivation
{
    /** Produit tel que déclaré dans le serveur d'activation. */
    public const PRODUCT = 'whmcs-smartermail';

    /** Serveur d'activation d'Astral (surchargeable : réglage global 'activation_url'). */
    public const SERVER_URL = 'https://activation.astral360.com';

    /** Clé du réglage global (table mod_sm_settings) qui porte tout l'état. */
    public const STATE_KEY = 'activation_state';

    /**
     * Grâce hors ligne. Au-delà, l'état affiché devient « inconnu » plutôt que
     * de prétendre que tout va bien — mais rien n'est jamais bloqué.
     */
    public const OFFLINE_GRACE_DAYS = 14;

    /** Intervalle minimal entre deux heartbeats (le cron WHMCS peut être relancé à la main). */
    public const MIN_HEARTBEAT_HOURS = 12;

    /** Délais courts : le cron quotidien ne doit jamais rester pendu. */
    public const CONNECT_TIMEOUT = 5;

    public const HTTP_TIMEOUT = 10;

    /**
     * Nom de l'archive d'une version, tel que `build/package.ps1` le produit et
     * que le `download-grant` l'impose (`file_version_mismatch` sinon).
     *
     * Une seule archive couvre PHP 8.1 à 8.5 (bundle ionCube) : le suffixe
     * `-php81` est la version MINIMALE. Ne jamais le dériver de PHP_VERSION.
     */
    public const ARTIFACT_PATTERN = 'smartermail-%s-php81.zip';

    /** Canaux acceptés par le `download-grant` (cf. DownloadGrantController). */
    public const CHANNELS = ['stable', 'current', 'edge', 'dev'];

    private string $baseUrl;

    /** Version résolue une fois par instance (cf. installedVersion()). */
    private ?string $versionCache = null;

    /** État faisant autorité après une écriture (cf. state() et saveState()). */
    private ?array $stateCache = null;

    public function __construct(?string $baseUrl = null)
    {
        $url = $baseUrl
            ?? (string) (_sm_getGlobalSetting('activation_url', '') ?: self::SERVER_URL);
        $this->baseUrl = rtrim($url, '/');
    }

    // =========================================================================
    //  ÉTAT PERSISTÉ
    // =========================================================================

    /**
     * État courant, toujours sous une forme complète et sûre à consommer.
     *
     * Lecture tolérante : K/V absent, JSON corrompu, type inattendu → on repart
     * d'un état « jamais activé » plutôt que de propager une erreur.
     *
     * @return array{activated:bool, key:?string, token:?string, status:string,
     *               support_expires_at:?string, latest_version:?string,
     *               max_version:?string, channel:?string, last_ok_at:?int,
     *               last_attempt_at:?int, last_error:?string}
     */
    public function state(): array
    {
        // Mémoire d'instance : elle fait AUTORITÉ dès qu'on a écrit.
        //
        // POURQUOI : `_sm_getGlobalSetting()` possède un cache statique par clé
        // que `_sm_setGlobalSetting()` n'invalide pas. Relire après écriture
        // renvoie donc la valeur d'AVANT. Constaté en production le 2026-12-09 :
        // après une activation réussie, la page affichait « Module activé » et,
        // juste en dessous, le badge « Non activé » — et surtout le heartbeat
        // immédiat se croyait non activé, donc se sautait : la fenêtre de mises
        // à jour n'était jamais récupérée.
        if ($this->stateCache !== null) {
            return $this->stateCache;
        }

        $raw = _sm_getGlobalSetting(self::STATE_KEY, null);
        $s = is_array($raw) ? $raw : [];

        $str = static fn ($v): ?string => (is_string($v) && $v !== '') ? $v : null;
        $int = static fn ($v): ?int => (is_int($v) || ctype_digit((string) $v)) && (int) $v > 0 ? (int) $v : null;

        return [
            'key'                => $str($s['key'] ?? null),
            'token'              => $str($s['token'] ?? null),
            'activated'          => $str($s['token'] ?? null) !== null,
            'status'             => $str($s['status'] ?? null) ?? 'not_activated',
            'support_expires_at' => $str($s['support_expires_at'] ?? null),
            'latest_version'     => $str($s['latest_version'] ?? null),
            'max_version'        => $str($s['max_version'] ?? null),
            'channel'            => self::sanitizeChannel($s['channel'] ?? null),
            'last_ok_at'         => $int($s['last_ok_at'] ?? null),
            'last_attempt_at'    => $int($s['last_attempt_at'] ?? null),
            'last_error'         => $str($s['last_error'] ?? null),
        ];
    }

    /**
     * Fusionne des champs dans l'état persisté et renvoie l'état résultant.
     *
     * Met à jour la mémoire d'instance EN MÊME TEMPS que la base : tout ce qui
     * lit l'état après cet appel — dans la même requête — voit la vérité, et
     * non le cache statique périmé de `_sm_getGlobalSetting()`.
     *
     * @param  array<string,mixed> $patch
     * @return array L'état complet après fusion.
     */
    private function saveState(array $patch): array
    {
        $merged = array_merge($this->state(), $patch);

        // `activated` est dérivé du token : on ne le persiste pas.
        $persist = $merged;
        unset($persist['activated']);

        _sm_setGlobalSetting(self::STATE_KEY, $persist);

        // Recalculer `activated` plutôt que de garder la valeur fusionnée : un
        // patch qui efface le token (révocation) doit le faire retomber à faux.
        $merged['activated'] = ($merged['token'] ?? null) !== null && $merged['token'] !== '';

        return $this->stateCache = $merged;
    }

    /** L'état connu est-il trop vieux pour être présenté comme fiable ? */
    public function isStale(?array $state = null): bool
    {
        $state ??= $this->state();
        if ($state['last_ok_at'] === null) {
            return $state['activated']; // activé mais jamais confirmé
        }

        return (time() - $state['last_ok_at']) > (self::OFFLINE_GRACE_DAYS * 86400);
    }

    // =========================================================================
    //  IDENTITÉ DE L'INSTALLATION
    // =========================================================================

    /**
     * Empreinte STABLE de cette installation WHMCS.
     *
     * Doit survivre aux mises à jour du module et de WHMCS, sinon chaque
     * déploiement consommerait une re-liaison de clé (et déclencherait le
     * cooldown de 7 jours côté serveur). On combine donc l'URL du système —
     * l'identité durable d'une installation WHMCS — et le chemin d'installation,
     * qui distingue deux WHMCS hébergés sur la même machine.
     *
     * Le hash évite d'envoyer l'arborescence du client au serveur.
     */
    public function machineId(): string
    {
        $systemUrl = $this->systemUrl();
        $root = defined('ROOTDIR') ? (string) ROOTDIR : dirname(__DIR__, 4);

        return hash('sha256', 'whmcs|' . $systemUrl . '|' . $root);
    }

    /**
     * URL du système WHMCS, par repli successif — aucune de ces sources n'est
     * garantie selon le contexte d'exécution (web, cron, appel API).
     */
    private function systemUrl(): string
    {
        try {
            if (class_exists('\WHMCS\Config\Setting')) {
                $v = (string) \WHMCS\Config\Setting::getValue('SystemURL');
                if ($v !== '') {
                    return rtrim($v, '/');
                }
            }
        } catch (\Throwable $e) {
            // On continue : une source indisponible n'est pas une erreur.
        }

        if (!empty($GLOBALS['CONFIG']['SystemURL'])) {
            return rtrim((string) $GLOBALS['CONFIG']['SystemURL'], '/');
        }

        try {
            $v = \WHMCS\Database\Capsule::table('tblconfiguration')
                ->where('setting', 'SystemURL')->value('value');
            if (is_string($v) && $v !== '') {
                return rtrim($v, '/');
            }
        } catch (\Throwable $e) {
            // Idem.
        }

        // Dernier repli : au moins stable sur une machine donnée.
        return 'host:' . php_uname('n');
    }

    /**
     * Version installée du module — `MODVersion` de smartermail_MetaData().
     *
     * ⚠️ Deux chemins, et le second n'est pas un luxe : ce fichier est consommé
     * depuis des contextes où **smartermail.php n'est pas chargé** — le hook
     * `DailyCronJob` et l'addon de facturation n'incluent que les `lib/`. Sans
     * le repli, la version rapportée serait `0.0.0` et le module annoncerait
     * une mise à jour en permanence, à tous ses clients.
     */
    public function installedVersion(): string
    {
        // Cache par INSTANCE, pas statique : la lecture du source ne doit pas
        // se répéter dans une requête, mais une valeur figée pour tout le
        // processus serait surprenante (et masquait un cas de test légitime).
        if ($this->versionCache !== null) {
            return $this->versionCache;
        }
        $cached = &$this->versionCache;

        // 1. Source d'autorité : la métadonnée, quand le module est chargé.
        try {
            if (function_exists('smartermail_MetaData')) {
                $meta = smartermail_MetaData();
                if (!empty($meta['MODVersion'])) {
                    return $cached = (string) $meta['MODVersion'];
                }
            }
        } catch (\Throwable $e) {
            // Tolérant comme le reste.
        }

        // 2. Repli : lire MODVersion dans le source. Même source de vérité,
        //    donc aucune version à maintenir en double (qui dériverait).
        $fromSource = self::versionFromSource(__DIR__ . '/../smartermail.php');

        return $cached = ($fromSource ?? '0.0.0');
    }

    /**
     * Extrait `MODVersion` d'un smartermail.php, sans l'exécuter.
     *
     * Public et statique pour être vérifiable directement par le banc d'essai :
     * c'est cette valeur qui pilote toute la décision de mise à jour.
     *
     * @param  string $file Chemin de smartermail.php
     * @return string|null  La version, ou null si illisible/introuvable
     */
    public static function versionFromSource(string $file): ?string
    {
        try {
            // is_file() en plus de is_readable() : un RÉPERTOIRE est « readable » et
            // declencherait un Warning PHP dans le journal de WHMCS.
            if (!is_file($file) || !is_readable($file)) {
                return null;
            }
            // Lecture bornée : MODVersion est déclaré dans l'en-tête des
            // métadonnées, inutile de charger ~300 Ko de module.
            return self::versionFromString((string) file_get_contents($file, false, null, 0, 40000));
        } catch (\Throwable $e) {
            // Tolérant comme le reste.
        }

        return null;
    }

    /**
     * Même extraction, sur un contenu déjà en mémoire — l'archive d'une mise à
     * jour, avant qu'elle ne touche le disque. Une seule expression régulière
     * pour les deux chemins : `package.ps1` vérifie que l'en-tête ionCube la
     * satisfait, et c'est cette garantie que l'installeur réutilise.
     */
    public static function versionFromString(string $source): ?string
    {
        $head = substr($source, 0, 40000);
        if (preg_match("/'MODVersion'\s*=>\s*'([0-9][0-9.]*)'/", $head, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    // =========================================================================
    //  APPELS AU SERVEUR
    // =========================================================================

    /**
     * Active cette installation avec une clé `SMWM-…`.
     *
     * Le ré-enrôlement de la MÊME installation est idempotent côté serveur :
     * réactiver n'est jamais punitif. Une clé déjà liée à un AUTRE serveur est
     * refusée avec `key_rebind_cooldown` tant que le délai n'est pas écoulé.
     *
     * @return array{ok:bool, error:?string, state:array}
     */
    public function activate(string $licenseKey): array
    {
        $licenseKey = strtoupper(trim($licenseKey));
        if ($licenseKey === '') {
            return ['ok' => false, 'error' => 'empty key', 'state' => $this->state()];
        }

        $resp = $this->call('POST', '/api/v1/enroll', [
            'product'     => self::PRODUCT,
            'license_key' => $licenseKey,
            'fingerprint' => ['machine_id' => $this->machineId()],
            'meta'        => [
                'hostname' => $this->systemUrl(),
                'versions' => [self::PRODUCT => $this->installedVersion()],
            ],
        ], null);

        $token = is_array($resp['data'] ?? null) ? ($resp['data']['token'] ?? null) : null;

        if (!$resp['ok'] || !is_string($token) || $token === '') {
            return [
                'ok'    => false,
                'error' => $resp['error'] ?? 'response without token',
                'state' => $this->saveState([
                    'last_attempt_at' => time(),
                    'last_error'      => $resp['error'] ?? 'response without token',
                ]),
            ];
        }

        // La clé est conservée : elle permet de se réactiver seul si le token est
        // perdu ou révoqué, sans ticket ni intervention.
        $keyInfo = (array) ($resp['data']['license_key'] ?? []);
        $state = $this->saveState([
            'key'                => $licenseKey,
            'token'              => $token,
            'status'             => 'active',
            'support_expires_at' => is_string($keyInfo['support_expires_at'] ?? null)
                ? $keyInfo['support_expires_at'] : null,
            'last_ok_at'         => time(),
            'last_attempt_at'    => time(),
            'last_error'         => null,
        ]);

        return ['ok' => true, 'error' => null, 'state' => $state];
    }

    /**
     * Rafraîchit l'état (droits + fenêtre de mises à jour).
     *
     * Contrairement au client Toolbox, on CONSERVE les blocs `support` et
     * `available` : ce sont eux qui alimentent le badge et la détection de mise
     * à jour. Sur 401 (token révoqué — typiquement la clé réutilisée sur un
     * autre serveur), on tente une réactivation automatique avec la clé stockée
     * avant de conclure.
     *
     * @param  bool $force Ignore l'intervalle minimal entre deux appels.
     * @return array{ok:bool, error:?string, state:array, skipped:bool}
     */
    public function heartbeat(bool $force = false): array
    {
        $state = $this->state();

        if (!$state['activated']) {
            return ['ok' => false, 'error' => 'not activated', 'state' => $state, 'skipped' => true];
        }

        // Le cron WHMCS peut être relancé manuellement plusieurs fois par jour.
        if (!$force
            && $state['last_attempt_at'] !== null
            && (time() - $state['last_attempt_at']) < (self::MIN_HEARTBEAT_HOURS * 3600)) {
            return ['ok' => true, 'error' => null, 'state' => $state, 'skipped' => true];
        }

        $resp = $this->call('POST', '/api/v1/heartbeat', [
            'meta' => [
                'hostname' => $this->systemUrl(),
                'versions' => [self::PRODUCT => $this->installedVersion()],
            ],
        ], $state['token']);

        // Token rejeté : la clé a probablement été re-liée ailleurs. On tente une
        // réactivation silencieuse — si la clé nous appartient encore, l'incident
        // se résout sans ticket.
        if (($resp['code'] ?? 0) === 401) {
            if ($state['key'] !== null) {
                $retry = $this->activate($state['key']);
                if ($retry['ok']) {
                    return $this->heartbeat(true);
                }
            }

            return [
                'ok'      => false,
                'error'   => 'token rejected (licence probably reactivated on another server)',
                'state'   => $this->saveState([
                    'token'           => null,
                    'status'          => 'revoked',
                    'last_attempt_at' => time(),
                    'last_error'      => 'token rejected by the activation server',
                ]),
                'skipped' => false,
            ];
        }

        if (!$resp['ok'] || !is_array($resp['data'] ?? null)) {
            // Échec réseau/serveur : on garde le dernier état connu (grâce).
            return [
                'ok'      => false,
                'error'   => $resp['error'] ?? 'unreadable response',
                'state'   => $this->saveState([
                    'last_attempt_at' => time(),
                    'last_error'      => $resp['error'] ?? 'unreadable response',
                ]),
                'skipped' => false,
            ];
        }

        $support = (array) ($resp['data']['support'][self::PRODUCT] ?? []);

        // Canal suivi par cette licence : la clé de `available[produit]`. Le
        // serveur calcule `max_version` sur CE canal ; c'est donc lui qu'il faut
        // demander au `download-grant`. Absent (aucune release publiée sur le
        // canal) : on garde le dernier connu plutôt que d'en inventer un.
        $avail = $resp['data']['available'][self::PRODUCT] ?? null;
        $channel = is_array($avail) && $avail !== []
            ? self::sanitizeChannel(array_key_first($avail))
            : null;

        return [
            'ok'      => true,
            'error'   => null,
            'state'   => $this->saveState([
                'channel'            => $channel ?? $state['channel'],
                'status'             => 'active',
                'support_expires_at' => is_string($support['support_expires_at'] ?? null)
                    ? $support['support_expires_at'] : null,
                'latest_version'     => is_string($support['latest_version'] ?? null)
                    ? $support['latest_version'] : null,
                'max_version'        => is_string($support['max_version'] ?? null)
                    ? $support['max_version'] : null,
                'last_ok_at'         => time(),
                'last_attempt_at'    => time(),
                'last_error'         => null,
            ]),
            'skipped' => false,
        ];
    }

    /**
     * Demande une URL de téléchargement signée pour une version du module.
     *
     * C'est le SEUL verrou réel des mises à jour : le serveur refuse
     * (`update_not_covered`) toute version parue après la fin de la fenêtre,
     * quoi qu'affiche le badge. Ce client se contente de relayer la réponse.
     *
     * L'URL est liée à l'IP qui l'a demandée et expire vite (~120 s) : elle
     * doit être consommée immédiatement, par ce même serveur.
     *
     * @return array{ok:bool, error:?string, code:int, url:?string, sha256:?string,
     *               file:string, meta:?array}
     */
    public function downloadGrant(string $version): array
    {
        $file = self::artifactName($version);
        $fail = static fn (string $error, int $code = 0, ?array $meta = null): array => [
            'ok' => false, 'error' => $error, 'code' => $code, 'url' => null,
            'sha256' => null, 'file' => $file, 'meta' => $meta,
        ];

        if (preg_match('/^[0-9]+(\.[0-9]+)*$/', $version) !== 1) {
            return $fail('invalid version');
        }

        $state = $this->state();
        if (!$state['activated']) {
            return $fail('not activated');
        }

        $resp = $this->call('POST', '/api/v1/download-grant', [
            'product' => self::PRODUCT,
            'channel' => $state['channel'] ?? 'stable',
            'file'    => $file,
            'version' => $version,
        ], $state['token']);

        if (!$resp['ok']) {
            $meta = $resp['data']['error']['meta'] ?? null;

            return $fail((string) ($resp['error'] ?? 'refused'), (int) ($resp['code'] ?? 0),
                is_array($meta) ? $meta : null);
        }

        $url = $resp['data']['url'] ?? null;
        // HTTPS obligatoire : l'archive contient du code exécuté par WHMCS.
        if (!is_string($url) || stripos($url, 'https://') !== 0) {
            return $fail('response without an HTTPS URL', (int) $resp['code']);
        }

        // Empreinte facultative : le serveur la connaît (table `releases`) mais ne
        // la publie pas encore dans le grant. Prise en compte dès qu'elle y sera.
        $sha = $resp['data']['sha256'] ?? null;
        $sha = is_string($sha) && preg_match('/^[a-f0-9]{64}$/i', $sha) === 1 ? strtolower($sha) : null;

        return [
            'ok' => true, 'error' => null, 'code' => (int) $resp['code'], 'url' => $url,
            'sha256' => $sha, 'file' => $file, 'meta' => null,
        ];
    }

    /** Nom de l'archive d'une version (cf. ARTIFACT_PATTERN). */
    public static function artifactName(string $version): string
    {
        return sprintf(self::ARTIFACT_PATTERN, $version);
    }

    /** Canal connu, ou null : une valeur inattendue ne doit jamais partir telle quelle. */
    private static function sanitizeChannel($v): ?string
    {
        return is_string($v) && in_array($v, self::CHANNELS, true) ? $v : null;
    }

    // =========================================================================
    //  LECTURE POUR L'INTERFACE
    // =========================================================================

    /**
     * Verdict prêt à afficher : licence + disponibilité d'une mise à jour.
     *
     * La comparaison porte sur `max_version` — la plus récente version COUVERTE,
     * calculée par le serveur — et jamais sur une date évaluée localement :
     * l'horloge du serveur d'un client finira par mentir, et le serveur fait
     * déjà ce calcul.
     *
     * `update` vaut :
     *   - `up_to_date`       : rien de plus récent n'est accessible ;
     *   - `update_available` : une version couverte est plus récente → `target` ;
     *   - `update_blocked`   : une version plus récente existe mais sort de la
     *                          fenêtre → `latest`, à débloquer par renouvellement ;
     *   - `unknown`          : jamais activé, ou état périmé (hors grâce).
     *
     * @return array{license:string, update:string, installed:string, target:?string,
     *               latest:?string, support_expires_at:?string, stale:bool,
     *               last_error:?string, key_masked:?string, last_checked_at:?int}
     */
    public function status(): array
    {
        $state = $this->state();
        $installed = $this->installedVersion();
        $stale = $this->isStale($state);

        $license = 'not_activated';
        if ($state['status'] === 'revoked') {
            $license = 'revoked';
        } elseif ($state['activated']) {
            $license = $stale ? 'unknown' : 'active';
        }

        $max = $state['max_version'];
        $latest = $state['latest_version'];

        $update = 'unknown';
        if ($license === 'active') {
            if ($latest === null) {
                // JAMAIS vérifié : aucune version connue du serveur. Dire « à
                // jour » ici serait une affirmation tirée du vide — c'est ce que
                // faisait la version précédente, et un client fraîchement activé
                // s'entendait répondre qu'il était à jour sans qu'aucune
                // vérification n'ait eu lieu.
                $update = 'not_checked';
            } elseif ($max !== null && version_compare($max, $installed, '>')) {
                // Une version couverte est plus récente : mise à jour autorisée.
                $update = 'update_available';
            } elseif (version_compare($latest, $installed, '>')) {
                // Il existe du neuf, mais hors fenêtre → renouvellement.
                $update = 'update_blocked';
            } else {
                $update = 'up_to_date';
            }
        }

        return [
            'license'            => $license,
            'update'             => $update,
            'installed'          => $installed,
            'target'             => $update === 'update_available' ? $max : null,
            'latest'             => $latest,
            'support_expires_at' => $state['support_expires_at'],
            'stale'              => $stale,
            'last_error'         => $state['last_error'],
            'key_masked'         => self::maskKey($state['key']),
            // Dernière réponse valide du serveur (horodatage Unix) : l'onglet
            // Licence l'affiche à côté de la vérification manuelle.
            'last_checked_at'    => $state['last_ok_at'],
        ];
    }

    /**
     * Masque une clé pour l'affichage : `SMWM-AB3CD-…-PQ6RS`.
     *
     * L'espace client et les journaux ne doivent pas exposer une clé complète —
     * elle vaut une licence et circule par courriel et captures d'écran.
     */
    public static function maskKey(?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        $parts = explode('-', $key);
        if (count($parts) < 3) {
            return substr($key, 0, 4) . '…';
        }

        return $parts[0] . '-' . $parts[1] . '-…-' . $parts[count($parts) - 1];
    }

    // =========================================================================
    //  TRANSPORT
    // =========================================================================

    /**
     * Enveloppe INFRANCHISSABLE autour du transport.
     *
     * Tout le reste de cette classe appelle `call()`, jamais `http()`
     * directement. Raison : `http()` est le point d'injection des tests et peut
     * être remplacé par une sous-classe — et rien ne garantit qu'un transport
     * futur (extension cURL exotique, résolveur DNS qui lève, refonte) tiendra
     * la promesse « ne lève jamais ». La garantie de tolérance du module ne doit
     * pas dépendre de la discipline du transport : on la rend structurelle ici.
     *
     * Défaut attrapé par tools/test_activation.php avant toute mise en ligne :
     * un transport qui lève traversait `activate()` et `heartbeat()`.
     *
     * @return array{ok:bool, code:int, data:?array, error:?string}
     */
    private function call(string $method, string $path, array $body, ?string $token): array
    {
        try {
            return $this->http($method, $path, $body, $token);
        } catch (\Throwable $e) {
            return [
                'ok'    => false,
                'code'  => 0,
                'data'  => null,
                'error' => 'transport: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Un appel JSON au serveur d'activation.
     *
     * `protected` à dessein : c'est LE point d'injection des tests (une
     * sous-classe remplace le transport sans toucher à la logique testée).
     * Les appelants internes passent par `call()`, qui absorbe les exceptions.
     *
     * @return array{ok:bool, code:int, data:?array, error:?string}
     */
    protected function http(string $method, string $path, array $body, ?string $token): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'data' => null, 'error' => 'cURL unavailable'];
        }

        $payload = json_encode($body);
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        if ($token !== null && $token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT        => self::HTTP_TIMEOUT,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'code' => 0, 'data' => null, 'error' => 'network: ' . $curlError];
        }

        $decoded = json_decode((string) $raw, true);
        $data = is_array($decoded) ? $decoded : null;

        if ($code >= 200 && $code < 300) {
            return ['ok' => true, 'code' => $code, 'data' => $data, 'error' => null];
        }

        // Le serveur renvoie ses erreurs sous error.code / error.message.
        $err = $data['error']['code'] ?? ($data['error']['message'] ?? null);
        if (!is_string($err) || $err === '') {
            $err = 'HTTP ' . $code;
        }

        return ['ok' => false, 'code' => $code, 'data' => $data, 'error' => $err];
    }
}


// ============================================================================
//  HELPERS — surface consommée par le module (jamais d'exception)
// ============================================================================

/**
 * Instance partagée.
 *
 * @return SmarterMailActivation
 */
function _sm_activation(): SmarterMailActivation
{
    static $client = null;
    if ($client === null) {
        $client = new SmarterMailActivation();
    }

    return $client;
}

/**
 * Verdict licence + mise à jour, pour l'interface. Ne lève jamais : en cas de
 * problème, renvoie un état « inconnu » qui ne bloque rien.
 *
 * @return array Voir SmarterMailActivation::status().
 */
function _sm_activationStatus(): array
{
    try {
        return _sm_activation()->status();
    } catch (\Throwable $e) {
        return [
            'license'            => 'unknown',
            'update'             => 'unknown',
            'installed'          => '0.0.0',
            'target'             => null,
            'latest'             => null,
            'support_expires_at' => null,
            'stale'              => true,
            'last_error'         => $e->getMessage(),
            'key_masked'         => null,
            'last_checked_at'    => null,
        ];
    }
}

/**
 * Active le module avec une clé. Ne lève jamais.
 *
 * @return array{ok:bool, error:?string, state:array}
 */
function _sm_activationActivate(string $licenseKey): array
{
    try {
        return _sm_activation()->activate($licenseKey);
    } catch (\Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage(), 'state' => []];
    }
}

/**
 * Rafraîchit l'état. Appelé par le hook DailyCronJob — JAMAIS depuis un chemin
 * de facturation ou de provisionnement. Ne lève jamais.
 *
 * @return array{ok:bool, error:?string, state:array, skipped:bool}
 */
function _sm_activationHeartbeat(bool $force = false): array
{
    try {
        return _sm_activation()->heartbeat($force);
    } catch (\Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage(), 'state' => [], 'skipped' => false];
    }
}
