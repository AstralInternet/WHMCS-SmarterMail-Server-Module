<?php
/**
 * ============================================================================
 *  build/signing.php — Signature des archives du module (RSA-SHA256)
 * ============================================================================
 *
 *  Appelé par tools/deploy.ps1 et build/package.ps1. Jamais livré au client
 *  (build/ est hors de la liste blanche de package.ps1).
 *
 *    php signing.php genkey <key_id>                       → JSON {key_id, private_pem, public_pem}
 *    php signing.php pin <SmarterMailUpdater.php> <key_id> ← PEM PUBLIC sur stdin
 *    php signing.php public                                ← PEM PRIVÉ sur stdin → PEM public
 *    php signing.php check <SmarterMailUpdater.php> <key_id> ← PEM PRIVÉ sur stdin
 *    php signing.php sign <dossier> <version> <key_id>     ← PEM PRIVÉ sur stdin
 *    php signing.php verify <archive.zip> <version> [<SmarterMailUpdater.php>]
 *
 *  La clé PRIVÉE n'arrive que par l'ENTRÉE STANDARD : jamais sur la ligne de
 *  commande (visible dans la liste des processus), jamais sur le disque.
 *  deploy.ps1 la déchiffre de deploy.json en mémoire et la passe ici.
 *
 *  `verify` n'a pas sa propre logique : il charge SmarterMailUpdater.php et
 *  appelle readArchive(), exactement ce que fera le module installé. Ce que le
 *  build accepte, le parc l'accepte ; ce que le parc refuserait, le build le
 *  refuse avant téléversement.
 *
 *  Requiert les extensions openssl (et zip pour verify) :
 *    php -n -d extension_dir=<php>\ext -d extension=openssl -d extension=zip build\signing.php …
 *
 *  Codes de sortie : 0 succès · 1 refus/échec (message sur stderr) · 2 usage.
 * ============================================================================
 */

declare(strict_types=1);

const SM_PRODUCT = 'whmcs-smartermail';
const SM_MANIFEST = 'manifest.json';
const SM_SIGNATURE = 'manifest.json.sig';
const SM_KEYS_BEGIN = '// @signing-keys-begin';
const SM_KEYS_END = '// @signing-keys-end';

function fail(string $msg, int $code = 1): void
{
    fwrite(STDERR, $msg . "\n");
    exit($code);
}

function stdinPem(string $what): string
{
    $pem = trim((string) stream_get_contents(STDIN));
    if ($pem === '' || strpos($pem, '-----BEGIN') !== 0) {
        fail("$what attendue sur l'entrée standard (PEM).");
    }

    return $pem . "\n";
}

function validKeyId(string $id): string
{
    if (preg_match('/^[a-z0-9][a-z0-9._-]{1,62}$/', $id) !== 1) {
        fail("key_id invalide « $id » (minuscules, chiffres, . _ -).");
    }

    return $id;
}

/**
 * openssl.cnf : indispensable à openssl_pkey_new() sous Windows, où PHP ne le
 * trouve pas seul. PHP pour Windows en livre un dans extras\ssl.
 */
function opensslConfig(): array
{
    foreach ([getenv('OPENSSL_CONF') ?: '', dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf'] as $c) {
        if ($c !== '' && is_file($c)) {
            return ['config' => $c];
        }
    }

    return [];
}

/** Clés épinglées dans un SmarterMailUpdater.php SOURCE, sans l'exécuter. */
function pinnedKeys(string $updaterFile): array
{
    $src = @file_get_contents($updaterFile);
    if (!is_string($src)) {
        fail("illisible : $updaterFile");
    }
    $a = strpos($src, SM_KEYS_BEGIN);
    $b = strpos($src, SM_KEYS_END);
    if ($a === false || $b === false || $b < $a) {
        fail("marqueurs @signing-keys introuvables dans $updaterFile");
    }
    $block = substr($src, $a, $b - $a);
    preg_match_all('/\'([a-z0-9._-]+)\'\s*=>\s*"(-----BEGIN PUBLIC KEY-----[^"]+-----END PUBLIC KEY-----\\\\n)"/', $block, $m, PREG_SET_ORDER);
    $keys = [];
    foreach ($m as $hit) {
        $keys[$hit[1]] = str_replace('\n', "\n", $hit[2]);
    }

    return $keys;
}

function publicOf(string $privatePem): string
{
    $k = openssl_pkey_get_private($privatePem);
    if ($k === false) {
        fail('clé privée illisible : ' . (string) openssl_error_string());
    }
    $d = openssl_pkey_get_details($k);
    if (!is_array($d) || ($d['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || ($d['bits'] ?? 0) < 2048) {
        fail('clé privée inattendue (RSA 2048 bits minimum attendue).');
    }

    return (string) $d['key'];
}

function samePem(string $a, string $b): bool
{
    $norm = static fn (string $p): string => preg_replace('/\s+/', '', $p);

    return hash_equals($norm($a), $norm($b));
}

if (!function_exists('openssl_sign')) {
    fail('extension openssl absente : php -n -d extension_dir=<php>\\ext -d extension=openssl …');
}

$cmd = $argv[1] ?? '';

switch ($cmd) {
    // ── Nouvelle paire de clés ──────────────────────────────────────────────
    case 'genkey':
        $keyId = validKeyId($argv[2] ?? '');
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + opensslConfig());
        if ($k === false || !openssl_pkey_export($k, $priv, null, opensslConfig())) {
            fail('génération impossible : ' . (string) openssl_error_string());
        }
        echo json_encode(['key_id' => $keyId, 'private_pem' => $priv, 'public_pem' => publicOf($priv)]), "\n";
        exit(0);

    // ── Épingler une clé publique dans le source du module ──────────────────
    case 'pin':
        [$file, $keyId] = [$argv[2] ?? '', validKeyId($argv[3] ?? '')];
        $pub = stdinPem('Clé publique');
        if (@openssl_pkey_get_public($pub) === false) {
            fail('clé publique illisible.');
        }
        $keys = pinnedKeys($file);
        if (isset($keys[$keyId])) {
            if (samePem($keys[$keyId], $pub)) {
                echo "déjà épinglée : $keyId\n";
                exit(0);
            }
            fail("le key_id « $keyId » est déjà épinglé avec une AUTRE clé — refusé.");
        }
        // Une ligne PHP : 'key_id' => "-----BEGIN PUBLIC KEY-----\n…\n-----END PUBLIC KEY-----\n",
        $line = '        ' . var_export($keyId, true) . ' => "' . str_replace("\n", '\n', trim($pub) . "\n") . '",';
        $src = (string) file_get_contents($file);
        $eol = strpos($src, "\r\n") !== false ? "\r\n" : "\n";
        // Insérée en tête de la ligne « ]; » qui ferme SIGNING_KEYS (la dernière
        // avant le marqueur de fin) : les clés déjà épinglées sont conservées.
        $close = strrpos(substr($src, 0, (int) strpos($src, SM_KEYS_END)), '];');
        if ($close === false) {
            fail('structure SIGNING_KEYS inattendue.');
        }
        $nl = strrpos(substr($src, 0, $close), "\n");
        $lineStart = $nl === false ? 0 : $nl + 1;
        $src = substr($src, 0, $lineStart) . $line . $eol . substr($src, $lineStart);
        file_put_contents($file, $src);
        if (!isset(pinnedKeys($file)[$keyId])) {
            fail('épinglage non relu — fichier à vérifier.');
        }
        echo "épinglée : $keyId → $file\n";
        exit(0);

    // ── Clé publique d'une clé privée (ré-épinglage d'une clé existante) ────
    case 'public':
        echo publicOf(stdinPem('Clé privée'));
        exit(0);

    // ── La clé privée correspond-elle à une clé épinglée ? ──────────────────
    case 'check':
        [$file, $keyId] = [$argv[2] ?? '', validKeyId($argv[3] ?? '')];
        $pub = publicOf(stdinPem('Clé privée'));
        $keys = pinnedKeys($file);
        if (!isset($keys[$keyId])) {
            fail("key_id « $keyId » non épinglé dans $file (tools\\deploy.bat --init-signing l'y écrit).");
        }
        if (!samePem($keys[$keyId], $pub)) {
            fail("la clé privée de deploy.json ne correspond PAS à la clé publique épinglée « $keyId ».");
        }
        echo "ok : clé privée ↔ clé publique épinglée « $keyId »\n";
        exit(0);

    // ── Signer un dossier (l'arborescence exacte de l'archive) ──────────────
    case 'sign':
        [$dir, $version, $keyId] = [rtrim(str_replace('\\', '/', $argv[2] ?? ''), '/'), $argv[3] ?? '', validKeyId($argv[4] ?? '')];
        if (!is_dir($dir) || preg_match('/^[0-9]+(\.[0-9]+)*$/', $version) !== 1) {
            fail('usage : sign <dossier> <version> <key_id>', 2);
        }
        $priv = stdinPem('Clé privée');
        $pub = publicOf($priv);

        $files = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen($dir) + 1);
            if ($rel === SM_MANIFEST || $rel === SM_SIGNATURE) {
                continue;
            }
            $files[$rel] = hash_file('sha256', $f->getPathname());
        }
        if ($files === []) {
            fail("aucun fichier dans $dir");
        }
        ksort($files, SORT_STRING);

        $manifest = json_encode([
            'schema'    => 1,
            'product'   => SM_PRODUCT,
            'version'   => $version,
            'key_id'    => $keyId,
            'built_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'files'     => $files,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

        if (!openssl_sign($manifest, $sig, $priv, OPENSSL_ALGO_SHA256)) {
            fail('signature impossible : ' . (string) openssl_error_string());
        }
        if (openssl_verify($manifest, $sig, $pub, OPENSSL_ALGO_SHA256) !== 1) {
            fail('auto-vérification de la signature échouée.');
        }
        file_put_contents("$dir/" . SM_MANIFEST, $manifest);
        file_put_contents("$dir/" . SM_SIGNATURE, base64_encode($sig) . "\n");
        echo 'signé : ' . count($files) . " fichiers · key_id $keyId\n";
        exit(0);

    // ── Vérifier une archive comme le fera le module ────────────────────────
    case 'verify':
        [$zip, $version] = [$argv[2] ?? '', $argv[3] ?? ''];
        $updater = $argv[4] ?? (dirname(__DIR__) . '/modules/servers/smartermail/lib/SmarterMailUpdater.php');
        if (!is_file($zip) || $version === '') {
            fail('usage : verify <archive.zip> <version> [<SmarterMailUpdater.php>]', 2);
        }
        if (!class_exists('ZipArchive')) {
            fail('extension zip absente : -d extension=zip');
        }
        define('WHMCS', true);
        require $updater;
        try {
            $u = new SmarterMailUpdater(new SmarterMailActivation('https://activation.invalid'), sys_get_temp_dir());
            $files = $u->readArchive($zip, $version);
        } catch (SmarterMailUpdateException $e) {
            fail('REFUSÉE (' . $e->reason . ') : ' . $e->getMessage());
        }
        echo 'ok : signature valide, ' . count($files) . " fichiers installables, version $version\n";
        exit(0);

    default:
        fail('usage : genkey | pin | check | sign | verify (voir l\'en-tête)', 2);
}
