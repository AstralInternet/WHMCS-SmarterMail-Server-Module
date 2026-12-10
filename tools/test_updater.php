<?php
/**
 * ============================================================================
 *  tools/test_updater.php — Mise à jour en un clic : TOUT OU RIEN
 * ============================================================================
 *
 * Exerce le vrai code de production (`lib/SmarterMailUpdater.php` et
 * `lib/SmarterMailActivation.php`) sur une FAUSSE racine WHMCS créée dans le
 * dossier temporaire. Seuls le transport HTTP du serveur d'activation, le
 * téléchargement et le K/V `mod_sm_settings` sont simulés : aucun réseau,
 * aucune base, et jamais la racine du dépôt.
 *
 * L'INVARIANT : un module à moitié mis à jour est pire qu'un module pas mis à
 * jour du tout — `hooks.php` est chargé par chaque page de WHMCS. Donc, pour
 * chaque refus et chaque panne, on vérifie que la racine est restée
 * IDENTIQUE à l'octet près.
 *
 * USAGE : php -d extension=zip -d extension=curl -d extension=openssl tools/test_updater.php
 *         (sortie 0 = tout vert ; curl n'est jamais appelé, mais l'installeur refuse
 *         de démarrer sans lui — comme en production.)
 *
 * Les archives sont SIGNÉES par une clé jetable générée à chaque exécution et
 * épinglée dans la doublure (signingKeys()) : la clé de production n'est
 * jamais nécessaire, et une archive non signée est refusée comme chez un client.
 */
declare(strict_types=1);

if (!defined('WHMCS')) {
    define('WHMCS', true);
}

if (!class_exists('ZipArchive') || !function_exists('openssl_sign')) {
    fwrite(STDERR, "Extensions requises : php -d extension=zip -d extension=curl -d extension=openssl tools/test_updater.php\n");
    exit(2);
}

// ── K/V simulé (déclaré AVANT l'inclusion des lib/, qui le consomment) ──────
$GLOBALS['SM_KV'] = [];

function _sm_getGlobalSetting(string $key, $default = null)
{
    return array_key_exists($key, $GLOBALS['SM_KV']) ? $GLOBALS['SM_KV'][$key] : $default;
}

function _sm_setGlobalSetting(string $key, $value): bool
{
    $GLOBALS['SM_KV'][$key] = json_decode((string) json_encode($value), true);

    return true;
}

/** Version « chargée en mémoire » annoncée au client de licence. */
$GLOBALS['SM_FAKE_VERSION'] = '1.28.1';

function smartermail_MetaData(): array
{
    return ['MODVersion' => $GLOBALS['SM_FAKE_VERSION']];
}

$GLOBALS['SM_LOG'] = [];
function logActivity($msg): void
{
    $GLOBALS['SM_LOG'][] = (string) $msg;
}

require __DIR__ . '/../modules/servers/smartermail/lib/SmarterMailUpdater.php';

$pass = 0;
$fail = 0;
function ok(string $what, bool $cond): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  OK   $what\n";
    } else {
        $fail++;
        echo "  FAIL $what\n";
    }
}

// ════════════════════════════════════════════════════════════════════════════
//  DOUBLURES
// ════════════════════════════════════════════════════════════════════════════

class FakeActivation extends SmarterMailActivation
{
    public array $queue = [];

    public array $calls = [];

    protected function http(string $method, string $path, array $body, ?string $token): array
    {
        $this->calls[] = ['method' => $method, 'path' => $path, 'body' => $body, 'token' => $token];

        return array_shift($this->queue)
            ?? ['ok' => false, 'code' => 0, 'data' => null, 'error' => 'network: empty queue'];
    }

    public function paths(): array
    {
        return array_column($this->calls, 'path');
    }
}

class TestUpdater extends SmarterMailUpdater
{
    /** Archive locale servie à la place du CDN. */
    public ?string $zipSource = null;

    /** Exception à lever au téléchargement (panne CDN). */
    public ?\Throwable $downloadError = null;

    public array $downloadedUrls = [];

    /** Numéro (1-based) de l'écriture qui doit échouer ; 0 = aucune. */
    public int $failOnWrite = 0;

    public int $writes = 0;

    /** Chemins écrits, dans l'ordre (restaurations comprises). */
    public array $seen = [];

    /** Clés épinglées vues par CETTE instance ; null = la clé de test. */
    public ?array $keys = null;

    protected function signingKeys(): array
    {
        return $this->keys ?? $GLOBALS['TEST_KEYS'];
    }

    protected function download(string $url, string $dest): void
    {
        $this->downloadedUrls[] = $url;
        if ($this->downloadError !== null) {
            throw $this->downloadError;
        }
        copy((string) $this->zipSource, $dest);
    }

    protected function writeFile(string $dest, string $data): void
    {
        $this->writes++;
        $this->seen[] = $dest;
        if ($this->failOnWrite > 0 && $this->writes === $this->failOnWrite) {
            // Écriture À MOITIÉ faite, puis panne : le pire cas.
            @file_put_contents($dest, substr($data, 0, 3));
            throw new \RuntimeException('disk full (simulated)');
        }
        parent::writeFile($dest, $data);
    }
}

// ════════════════════════════════════════════════════════════════════════════
//  FIXTURES
// ════════════════════════════════════════════════════════════════════════════

$TMP = str_replace('\\', '/', sys_get_temp_dir()) . '/sm-updater-test-' . bin2hex(random_bytes(4));
@mkdir($TMP, 0700, true);

const MAIN  = 'modules/servers/smartermail/smartermail.php';
const HOOKS = 'modules/servers/smartermail/hooks.php';
const ADDON = 'modules/addons/smartermail_billing/smartermail_billing.php';

function mainSource(string $v): string
{
    return "<?php //ICB0 fake\n// 'MODVersion' => '$v'\n\$m = ['MODVersion' => '$v'];\n";
}

/** Installation 1.28.1 + un fichier WHMCS hors module, qui ne doit JAMAIS bouger. */
function oldTree(): array
{
    return [
        MAIN                                                  => mainSource('1.28.1'),
        HOOKS                                                 => "<?php // hooks 1.28.1\n",
        'modules/servers/smartermail/lib/A.php'               => "<?php // A 1.28.1\n",
        'modules/servers/smartermail/lib/Obsolete.php'        => "<?php // retiré en 1.29.0\n",
        'modules/servers/smartermail/templates/x.tpl'         => "{* identique *}\n",
        ADDON                                                 => "<?php // addon 1.28.1\n",
        'configuration.php'                                   => "<?php \$db_password = 'secret';\n",
    ];
}

/** Contenu de l'archive 1.29.0 (chemins tels que package.ps1 les produit). */
function newEntries(string $version = '1.29.0'): array
{
    return [
        'README.md'                                     => "# SmarterMail $version\n",
        MAIN                                            => mainSource($version),
        HOOKS                                           => "<?php // hooks $version\n",
        'modules/servers/smartermail/lib/A.php'         => "<?php // A $version\n",
        'modules/servers/smartermail/lib/B.php'         => "<?php // B (nouveau)\n",
        'modules/servers/smartermail/lib/sub/C.php'     => "<?php // C (nouveau dossier)\n",
        'modules/servers/smartermail/templates/x.tpl'   => "{* identique *}\n",
        ADDON                                           => "<?php // addon $version\n",
    ];
}

function makeRoot(): string
{
    global $TMP;
    $root = $TMP . '/root-' . bin2hex(random_bytes(3));
    foreach (oldTree() as $rel => $data) {
        @mkdir(dirname($root . '/' . $rel), 0755, true);
        file_put_contents($root . '/' . $rel, $data);
    }

    return $root;
}

// ── Clés jetables : A est « épinglée », B est celle d'un attaquant ──────────
function testKey()
{
    $cnf = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
    $opt = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + (is_file($cnf) ? ['config' => $cnf] : []);
    $k = openssl_pkey_new($opt);
    if ($k === false) {
        fwrite(STDERR, 'openssl_pkey_new : ' . openssl_error_string() . "\n");
        exit(2);
    }

    return $k;
}
$KEY_A = testKey();
$KEY_B = testKey();
$GLOBALS['TEST_KEYS'] = ['sm-test' => openssl_pkey_get_details($KEY_A)['key']];

/**
 * Ajoute manifest.json + manifest.json.sig à des entrées, comme build/signing.php.
 * Les tests altèrent ensuite le résultat pour simuler une archive trafiquée.
 */
function signEntries(array $entries, string $version = '1.29.0', string $keyId = 'sm-test', $key = null,
                     string $product = 'whmcs-smartermail'): array
{
    $files = [];
    foreach ($entries as $name => $data) {
        $files[$name] = hash('sha256', $data);
    }
    ksort($files, SORT_STRING);
    $manifest = json_encode(['schema' => 1, 'product' => $product, 'version' => $version, 'key_id' => $keyId,
        'built_utc' => gmdate('Y-m-d\TH:i:s\Z'), 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    openssl_sign($manifest, $sig, $key ?? $GLOBALS['KEY_A'], OPENSSL_ALGO_SHA256);

    return $entries + [SmarterMailUpdater::MANIFEST_FILE => $manifest,
        SmarterMailUpdater::SIGNATURE_FILE => base64_encode($sig) . "\n"];
}

/** Zip SIGNÉ par la clé épinglée (pour la version $version), sauf $sign = false. */
function makeZip(array $entries, array $dirs = ['modules/', 'modules/servers/'], bool $sign = true,
                 string $version = '1.29.0'): string
{
    global $TMP;
    if ($sign) {
        $entries = signEntries($entries, $version);
    }
    $path = $TMP . '/pkg-' . bin2hex(random_bytes(3)) . '.zip';
    $z = new ZipArchive();
    $z->open($path, ZipArchive::CREATE);
    foreach ($dirs as $d) {
        $z->addEmptyDir(rtrim($d, '/'));
    }
    foreach ($entries as $name => $data) {
        $z->addFromString($name, $data);
    }
    $z->close();

    return $path;
}

/** Toute l'arborescence, chemin relatif => contenu. */
function snapshot(string $root): array
{
    $out = [];
    if (!is_dir($root)) {
        return $out;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $abs = str_replace('\\', '/', $f->getPathname());
        $out[substr($abs, strlen($root) + 1)] = (string) file_get_contents($abs);
    }
    ksort($out);

    return $out;
}

function activatedState(): void
{
    $GLOBALS['SM_KV'] = [SmarterMailActivation::STATE_KEY => [
        'key' => 'SMWM-AB3CD-EF4GH-JK5MN-PQ6RS', 'token' => 'at_' . str_repeat('x', 48),
        'status' => 'active', 'support_expires_at' => '2027-12-01',
        'latest_version' => '1.29.0', 'max_version' => '1.29.0',
        'last_ok_at' => time(), 'last_attempt_at' => time(),
    ]];
    $GLOBALS['SM_LOG'] = [];
}

function beat(?string $latest, ?string $max, array $available = ['stable' => null]): array
{
    $avail = [];
    foreach ($available as $ch => $v) {
        $avail[$ch] = $v ?? $latest;
    }

    return ['ok' => true, 'code' => 200, 'data' => [
        'license_id' => 'lic-1',
        'available'  => ['whmcs-smartermail' => $avail],
        'support'    => ['whmcs-smartermail' => [
            'support_expires_at' => '2027-12-01', 'latest_version' => $latest,
            'max_version' => $max, 'update_covered' => $latest === $max,
        ]],
    ], 'error' => null];
}

function grantOk(?string $sha = null): array
{
    $data = ['url' => 'https://whmcs-smartermail.cdn.test/d/payload.sig', 'expires_at' => '2026-12-10T12:02:00Z'];
    if ($sha !== null) {
        $data['sha256'] = $sha;
    }

    return ['ok' => true, 'code' => 200, 'data' => $data, 'error' => null];
}

/**
 * Un banc complet : racine 1.28.1, client activé, réponses en file.
 *
 * @return array{0:TestUpdater,1:FakeActivation,2:string,3:string} [updater, client, racine, dossier de travail]
 */
function bench(array $responses, ?string $zip = null): array
{
    global $TMP;
    $GLOBALS['SM_FAKE_VERSION'] = '1.28.1';
    activatedState();
    $root = makeRoot();
    $work = $TMP . '/work-' . bin2hex(random_bytes(3));
    $act = new FakeActivation('https://activation.test');
    $act->queue = $responses;
    $u = new TestUpdater($act, $root, $work);
    $u->zipSource = $zip ?? makeZip(newEntries());

    return [$u, $act, $root, $work];
}

function backups(string $work): array
{
    return glob($work . '/backups/*.zip') ?: [];
}

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 1. Chemin nominal : 1.28.1 → 1.29.0 ===\n";

[$u, $act, $root, $work] = bench([beat('1.29.0', '1.29.0'), grantOk()]);
$before = snapshot($root);
$r = $u->run('1.29.0');
$after = snapshot($root);
if (!$r['ok']) {
    echo "       → {$r['code']} : {$r['message']}\n";
}

ok('mise à jour réussie',                         $r['ok'] === true && $r['code'] === 'updated');
ok('from / to rapportés',                         $r['from'] === '1.28.1' && $r['to'] === '1.29.0');
ok('heartbeat forcé PUIS download-grant',         $act->paths() === ['/api/v1/heartbeat', '/api/v1/download-grant']);
$g = $act->calls[1]['body'] ?? [];
ok('grant : produit, canal, fichier, version',    ($g['product'] ?? '') === 'whmcs-smartermail'
    && ($g['channel'] ?? '') === 'stable'
    && ($g['file'] ?? '') === 'smartermail-1.29.0-php81.zip'
    && ($g['version'] ?? '') === '1.29.0');
ok('grant : authentifié par le jeton',            str_starts_with((string) ($act->calls[1]['token'] ?? ''), 'at_'));
ok('l\'URL du grant est celle téléchargée',       $u->downloadedUrls === ['https://whmcs-smartermail.cdn.test/d/payload.sig']);
ok('smartermail.php remplacé (MODVersion lu)',    SmarterMailActivation::versionFromSource($root . '/' . MAIN) === '1.29.0');
ok('hooks.php et addon remplacés',                $after[HOOKS] === "<?php // hooks 1.29.0\n" && $after[ADDON] === "<?php // addon 1.29.0\n");
ok('nouveau fichier créé',                        ($after['modules/servers/smartermail/lib/B.php'] ?? null) === "<?php // B (nouveau)\n");
ok('nouveau dossier créé',                        isset($after['modules/servers/smartermail/lib/sub/C.php']));
ok('fichier retiré de la version : CONSERVÉ',     ($after['modules/servers/smartermail/lib/Obsolete.php'] ?? null) === $before['modules/servers/smartermail/lib/Obsolete.php']);
ok('README.md de l\'archive non déposé à la racine', !isset($after['README.md']));
ok('configuration.php de WHMCS intact',           $after['configuration.php'] === $before['configuration.php']);
ok('aucun fichier temporaire .smupd- laissé',     array_filter(array_keys($after), fn ($k) => str_contains($k, '.smupd-')) === []);
ok('fichiers inchangés non réécrits (6 écrits)',  $r['files'] === 6 && $u->writes === 6);
ok('copie de l\'installation précédente créée',   is_string($r['backup']) && is_file($r['backup']) && count(backups($work)) === 1);

$z = new ZipArchive();
$z->open((string) $r['backup']);
ok('copie : ancienne smartermail.php (1.28.1)',   SmarterMailActivation::versionFromString((string) $z->getFromName(MAIN)) === '1.28.1');
ok('copie : addon et fichier obsolète inclus',    $z->getFromName(ADDON) === "<?php // addon 1.28.1\n"
    && $z->locateName('modules/servers/smartermail/lib/Obsolete.php') !== false);
ok('copie : rien hors du module (configuration.php)', $z->locateName('configuration.php') === false);
$z->close();

ok('dossier de téléchargement nettoyé',           glob($work . '/run-*') === []);
$last = _sm_updaterLast();
ok('dernière mise à jour tracée',                 $last !== null && $last['from'] === '1.28.1' && $last['to'] === '1.29.0'
    && $last['backup'] === $r['backup'] && $last['files'] === 6);
ok('journal d\'activité WHMCS renseigné',         (bool) array_filter($GLOBALS['SM_LOG'], fn ($m) => str_contains($m, '1.28.1 → 1.29.0')));

// Relance : le module se dit maintenant 1.29.0 → plus rien à faire, aucun grant.
$GLOBALS['SM_FAKE_VERSION'] = '1.29.0';
$act2 = new FakeActivation('https://activation.test');
$act2->queue = [beat('1.29.0', '1.29.0')];
$u2 = new TestUpdater($act2, $root, $work);
$r2 = $u2->run('1.29.0');
ok('relance : « déjà à jour », sans grant',       $r2['ok'] === false && $r2['code'] === 'up_to_date'
    && $act2->paths() === ['/api/v1/heartbeat']);

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 2. Canal et version confirmée ===\n";

[$u, $act, $root] = bench([beat('1.29.0', '1.29.0', ['dev' => '1.29.0']), grantOk()]);
$r = $u->run('1.29.0');
ok('canal du heartbeat (dev) transmis au grant',  $r['ok'] && ($act->calls[1]['body']['channel'] ?? '') === 'dev');
ok('canal mémorisé dans l\'état',                 $act->state()['channel'] === 'dev');

[$u, $act, $root] = bench([beat('1.29.1', '1.29.1'), grantOk()], makeZip(newEntries('1.29.1'), ['modules/', 'modules/servers/'], true, '1.29.1'));
$before = snapshot($root);
$r = $u->run('1.29.0');
ok('version proposée ≠ version confirmée → refus', $r['ok'] === false && $r['code'] === 'target_changed');
ok('… sans grant ni téléchargement',              $act->paths() === ['/api/v1/heartbeat'] && $u->downloadedUrls === []);
ok('… racine intacte',                            snapshot($root) === $before);

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 3. Refus AVANT toute écriture — la racine ne bouge pas d'un octet ===\n";

$cases = [
    'licence jamais activée' => [
        'setup'  => function (TestUpdater $u, FakeActivation $a) { $GLOBALS['SM_KV'] = []; },
        'queue'  => [],
        'code'   => 'license',
    ],
    'fenêtre échue (update_blocked)' => [
        'queue'  => [beat('1.29.0', '1.28.1')],
        'code'   => 'not_covered',
    ],
    'grant refusé : update_not_covered' => [
        'queue'  => [beat('1.29.0', '1.29.0'), ['ok' => false, 'code' => 403, 'data' => ['error' => [
            'code' => 'update_not_covered', 'message' => 'x',
            'meta' => ['support_expires_at' => '2026-11-30']]], 'error' => 'update_not_covered']],
        'code'   => 'grant',
        'msg'    => 'Renew',
    ],
    'serveur d\'activation injoignable au grant' => [
        'queue'  => [beat('1.29.0', '1.29.0')],   // le grant tombe sur « file vide » = réseau
        'code'   => 'grant',
        'msg'    => 'unreachable',
    ],
    'grant sans URL HTTPS' => [
        'queue'  => [beat('1.29.0', '1.29.0'), ['ok' => true, 'code' => 200,
            'data' => ['url' => 'http://cdn.test/d/x'], 'error' => null]],
        'code'   => 'grant',
    ],
    'CDN : 403 (IP du grant)' => [
        'setup'  => function (TestUpdater $u) {
            $u->downloadError = new SmarterMailUpdateException('download', 'Download failed: HTTP 403');
        },
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'download',
    ],
    'empreinte sha256 différente' => [
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk(str_repeat('ab', 32))],
        'code'   => 'checksum',
    ],
    'archive : remontée de dossier' => [
        'zip'    => newEntries() + ['modules/servers/smartermail/../../../evil.php' => '<?php // pwn'],
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'archive',
        'msg'    => 'forbidden path',
    ],
    'archive : MODVersion ≠ version demandée' => [
        'zip'    => array_merge(newEntries(), [MAIN => mainSource('1.28.9')]),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'archive',
        'msg'    => '1.28.9',
    ],
    'archive : hooks.php absent' => [
        'zip'    => array_diff_key(newEntries(), [HOOKS => 1]),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'archive',
        'msg'    => 'hooks.php',
    ],
    'archive : pas un zip' => [
        'raw'    => "ceci n'est pas une archive",
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'archive',
    ],

    // ── Signature : quiconque peut écrire sur le CDN ne doit RIEN pouvoir
    //    faire installer. Chaque archive ci-dessous est bien formée, porte la
    //    bonne MODVersion et passerait tous les autres contrôles.
    'signature : archive non signée' => [
        'zipraw' => newEntries(),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
        'msg'    => 'not signed',
    ],
    'signature : clé inconnue du module' => [
        'zipraw' => signEntries(newEntries(), '1.29.0', 'rogue-key', $KEY_B),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
        'msg'    => 'unknown key',
    ],
    'signature : key_id épinglé, mauvaise clé (usurpation)' => [
        'zipraw' => signEntries(newEntries(), '1.29.0', 'sm-test', $KEY_B),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
        'msg'    => 'signature is invalid',
    ],
    'signature : fichier modifié après signature' => [
        'zipraw' => array_merge(signEntries(newEntries()), ['modules/servers/smartermail/lib/A.php' => "<?php // porte dérobée\n"]),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
        'msg'    => 'lib/A.php" differs',
    ],
    'signature : fichier ajouté après signature' => [
        'zipraw' => signEntries(newEntries()) + ['modules/servers/smartermail/lib/Evil.php' => "<?php // ajouté\n"],
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
        'msg'    => 'not part of the signed release',
    ],
    'signature : fichier retiré après signature' => [
        'zipraw' => array_diff_key(signEntries(newEntries()), ['modules/servers/smartermail/lib/B.php' => 1]),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
        'msg'    => 'missing from the archive',
    ],
    'signature : README modifié (non installé, mais signé)' => [
        'zipraw' => array_merge(signEntries(newEntries()), ['README.md' => "# autre\n"]),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
    ],
    'signature : manifeste réécrit (empreinte remplacée)' => [
        'zipraw' => (function () {
            $e = signEntries(newEntries());
            $e['modules/servers/smartermail/lib/A.php'] = "<?php // porte dérobée\n";
            $e[SmarterMailUpdater::MANIFEST_FILE] = str_replace(hash('sha256', newEntries()['modules/servers/smartermail/lib/A.php']),
                hash('sha256', "<?php // porte dérobée\n"), $e[SmarterMailUpdater::MANIFEST_FILE]);
            return $e;
        })(),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
        'msg'    => 'signature is invalid',
    ],
    'signature : signée pour une autre version (rejeu)' => [
        'zipraw' => signEntries(newEntries(), '1.28.9'),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
        'msg'    => 'signed for version 1.28.9',
    ],
    'signature : signée pour un autre produit' => [
        'zipraw' => signEntries(newEntries(), '1.29.0', 'sm-test', null, 'toolbox'),
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
        'msg'    => 'another product',
    ],
    'signature : aucune clé épinglée dans le module' => [
        'setup'  => function (TestUpdater $u) { $u->keys = []; },
        'queue'  => [beat('1.29.0', '1.29.0'), grantOk()],
        'code'   => 'signature',
        'msg'    => 'no signing key is pinned',
    ],
];

foreach ($cases as $label => $c) {
    $zip = null;
    if (isset($c['zip'])) {
        $zip = makeZip($c['zip']);
    } elseif (isset($c['zipraw'])) {
        $zip = makeZip($c['zipraw'], ['modules/', 'modules/servers/'], false);
    } elseif (isset($c['raw'])) {
        $zip = $TMP . '/raw-' . bin2hex(random_bytes(3)) . '.zip';
        file_put_contents($zip, $c['raw']);
    }
    [$u, $act, $root, $work] = bench($c['queue'], $zip);
    if (isset($c['setup'])) {
        ($c['setup'])($u, $act);
    }
    $before = snapshot($root);
    $r = $u->run('1.29.0');
    ok("$label → refus « {$c['code']} »", $r['ok'] === false && $r['code'] === $c['code']);
    if (isset($c['msg'])) {
        ok("$label → message explicite", str_contains($r['message'], $c['msg']));
    }
    ok("$label → racine identique", snapshot($root) === $before);
    ok("$label → aucune copie créée", backups($work) === [] && $u->writes === 0);
}

// Licence jamais activée : pas même un appel réseau.
[$u, $act, $root] = bench([]);
$GLOBALS['SM_KV'] = [];
$u->run('1.29.0');
ok('non activé → heartbeat sauté, aucun grant',   !in_array('/api/v1/download-grant', $act->paths(), true));

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 4. Panne PENDANT l'écriture — tout est restauré ===\n";

foreach ([1, 3, 6] as $n) {
    [$u, $act, $root, $work] = bench([beat('1.29.0', '1.29.0'), grantOk()]);
    $u->failOnWrite = $n;
    $before = snapshot($root);
    $r = $u->run('1.29.0');
    ok("panne à l'écriture n°$n → échec « install »", $r['ok'] === false && $r['code'] === 'install');
    ok("panne n°$n → message : fichiers restaurés",   str_contains($r['message'], 'restored'));
    ok("panne n°$n → racine IDENTIQUE à l'octet près", snapshot($root) === $before);
    ok("panne n°$n → copie conservée malgré tout",    count(backups($work)) === 1);
    ok("panne n°$n → aucune trace « dernière MAJ »",  _sm_updaterLast() === null);
}

// L'ordre d'écriture : points d'entrée en DERNIER (hooks.php tout à la fin).
[$u, $act, $root] = bench([beat('1.29.0', '1.29.0'), grantOk()]);
$u->run('1.29.0');
$seen = array_map(fn ($p) => substr(str_replace('\\', '/', $p), strlen($root) + 1), $u->seen);
ok('lib/ écrites avant les points d\'entrée',     array_slice($seen, -3) === [MAIN, ADDON, HOOKS]);
ok('hooks.php écrit en tout dernier',             end($seen) === HOOKS);

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 5. Droits, verrou, dossier de travail ===\n";

[$u, $act, $root, $work] = bench([beat('1.29.0', '1.29.0'), grantOk()]);
$ro = $root . '/' . HOOKS;
chmod($ro, 0444);
$before = snapshot($root);
$r = $u->run('1.29.0');
chmod($ro, 0644);
ok('fichier non inscriptible → refus « permissions »', $r['ok'] === false && $r['code'] === 'permissions');
ok('… le fichier fautif est nommé',               str_contains($r['message'], 'hooks.php'));
ok('… racine identique, aucune copie',            snapshot($root) === $before && backups($work) === []);

[$u, $act, $root, $work] = bench([beat('1.29.0', '1.29.0'), grantOk()]);
@mkdir($work, 0700, true);
$held = fopen($work . '/update.lock', 'c');
flock($held, LOCK_EX);
$before = snapshot($root);
$r = $u->run('1.29.0');
flock($held, LOCK_UN);
fclose($held);
ok('mise à jour déjà en cours → refus « busy »',  $r['ok'] === false && $r['code'] === 'busy');
ok('… sans appel réseau, racine intacte',         $act->calls === [] && snapshot($root) === $before);

// Rotation des copies : seules les KEEP_BACKUPS plus récentes restent.
[$u, $act, $root, $work] = bench([]);
@mkdir($work . '/backups', 0700, true);
for ($i = 0; $i < 5; $i++) {
    $p = $work . "/backups/smartermail-1.0.$i-old.zip";
    file_put_contents($p, 'x');
    touch($p, time() - 1000 + $i);
}
activatedState();
$act->queue = [beat('1.29.0', '1.29.0'), grantOk()];
$r = $u->run('1.29.0');
$kept = backups($work);
ok('rotation : ' . SmarterMailUpdater::KEEP_BACKUPS . ' copies gardées', count($kept) === SmarterMailUpdater::KEEP_BACKUPS);
ok('rotation : la copie du jour en fait partie',  in_array(str_replace('\\', '/', (string) $r['backup']), array_map(fn ($p) => str_replace('\\', '/', $p), $kept), true));

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 6. Chemins d'archive ===\n";

foreach ([
    'modules/servers/smartermail/lib/A.php'          => true,
    'modules/servers/smartermail/'                   => true,
    'README.md'                                      => true,
    '../evil.php'                                    => false,
    'modules/servers/smartermail/../../x.php'        => false,
    'modules/./servers/x.php'                        => false,
    '/etc/passwd'                                    => false,
    'modules\\servers\\smartermail\\x.php'           => false,
    'C:/Windows/x.php'                               => false,
    'modules//servers/x.php'                         => false,
    "modules/servers/smartermail/x.php\0.txt"        => false,
    ''                                               => false,
] as $name => $expected) {
    ok('isSafeEntryName(' . json_encode($name) . ') = ' . var_export($expected, true),
        SmarterMailUpdater::isSafeEntryName($name) === $expected);
}
ok('isInstallable : README.md ignoré',            SmarterMailUpdater::isInstallable('README.md') === false);
ok('isInstallable : autre module ignoré',         SmarterMailUpdater::isInstallable('modules/servers/autre/x.php') === false);
ok('isInstallable : préfixe voisin ignoré',       SmarterMailUpdater::isInstallable('modules/servers/smartermail_evil/x.php') === false);
ok('isInstallable : addon accepté',               SmarterMailUpdater::isInstallable(ADDON) === true);

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 7. Messages du download-grant ===\n";

ok('401 → réactiver la clé',                      str_contains(SmarterMailUpdater::grantMessage(['ok' => false, 'error' => 'HTTP 401', 'code' => 401], '1.29.0'), 'Reactivate'));
ok('unknown_version → recharger',                 str_contains(SmarterMailUpdater::grantMessage(['ok' => false, 'error' => 'unknown_version', 'code' => 422], '1.29.0'), 'Reload'));
ok('forbidden → fournisseur',                     str_contains(SmarterMailUpdater::grantMessage(['ok' => false, 'error' => 'forbidden', 'code' => 403], '1.29.0'), 'provider'));
ok('code inconnu → message générique, code cité', str_contains(SmarterMailUpdater::grantMessage(['ok' => false, 'error' => 'zzz', 'code' => 418], '1.29.0'), 'zzz'));
ok('artifactName : suffixe -php81 fixe',          SmarterMailActivation::artifactName('1.30.0') === 'smartermail-1.30.0-php81.zip');

// ── Nettoyage ────────────────────────────────────────────────────────────────
function rmTree(string $d): void
{
    foreach (@scandir($d) ?: [] as $e) {
        if ($e === '.' || $e === '..') {
            continue;
        }
        $p = $d . '/' . $e;
        if (is_dir($p)) {
            rmTree($p);
        } else {
            @chmod($p, 0644);
            @unlink($p);
        }
    }
    @rmdir($d);
}
rmTree($TMP);

echo "\n" . str_repeat('─', 60) . "\n";
echo ($pass + $fail) . " assertions — $pass OK, $fail ÉCHECS\n";
exit($fail === 0 ? 0 : 1);
