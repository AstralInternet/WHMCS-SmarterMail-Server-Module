<?php
/**
 * build/test-encoded.php — charge le module ENCODÉ sous l'ionCube Loader.
 *
 *   php -n -d zend_extension=<loader.dll> build/test-encoded.php <racine extraite> <version>
 *
 * Appelé par build/package.ps1 (-RuntimeTests) sur l'archive qu'il vient de
 * produire, extraite. Hors WHMCS : seuls les points de contact du chargement
 * sont simulés (constante WHMCS, add_hook, interfaces de métriques,
 * autoloader par namespace). Aucune fonction du module n'est EXÉCUTÉE au-delà
 * des métadonnées : le but est de prouver que chaque fichier encodé se charge
 * sur ce PHP, avec ce Loader — l'échec que ni le lint ni l'encodeur ne voient
 * (un encodage 8.1 seul refuse de tourner sur PHP 8.2+, par exemple).
 *
 * Code de sortie : 0 tout passe · 1 un contrôle échoue · autre : PHP ou le
 * Loader a refusé le fichier (le message est sur la sortie).
 */

namespace WHMCS\UsageBilling\Contracts\Metrics {
    interface ProviderInterface {}
    interface MetricInterface {}
}

namespace {
    if ($argc < 3) {
        fwrite(STDERR, "usage : php test-encoded.php <racine extraite> <version>\n");
        exit(2);
    }
    define('WHMCS', true);
    [, $root, $expected] = $argv;
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $GLOBALS['hooks'] = [];
    $GLOBALS['fail'] = 0;

    function add_hook($point, $priority, $fn) { $GLOBALS['hooks'][] = $point; }
    function check(bool $ok, string $label): void
    {
        echo $ok ? '    ok    ' : '    ÉCHEC ', $label, "\n";
        if (!$ok) { $GLOBALS['fail']++; }
    }

    // Autoloader par namespace, comme celui de WHMCS pour les modules serveur.
    spl_autoload_register(function ($cls) use ($root) {
        $p = 'WHMCS\\Module\\Server\\Smartermail\\';
        if (strncmp($cls, $p, strlen($p)) === 0) {
            $f = $root . '/modules/servers/smartermail/lib/' . substr($cls, strlen($p)) . '.php';
            if (is_file($f)) { require $f; }
        }
    });

    if (!function_exists('ioncube_loader_version')) {
        echo "    ÉCHEC ionCube Loader non chargé\n";
        exit(1);
    }
    echo '    PHP ', PHP_VERSION, ' (', PHP_INT_SIZE * 8, ' bits) · ionCube Loader ', ioncube_loader_version(), "\n";

    $main = $root . '/modules/servers/smartermail/smartermail.php';
    check(strncmp((string) file_get_contents($main, false, null, 0, 12), '<?php //ICB0', 12) === 0,
        'smartermail.php est encodé');

    require $main;
    check(function_exists('smartermail_MetaData'), 'smartermail.php et ses lib/ se chargent');
    $meta = smartermail_MetaData();
    check(($meta['MODVersion'] ?? null) === $expected, 'MetaData() → MODVersion ' . var_export($meta['MODVersion'] ?? null, true));

    $missing = array_filter(['smartermail_ConfigOptions', 'smartermail_CreateAccount', 'smartermail_SuspendAccount',
        'smartermail_UnsuspendAccount', 'smartermail_TerminateAccount', 'smartermail_ChangePassword',
        'smartermail_ChangePackage', 'smartermail_UsageUpdate', 'smartermail_ClientArea',
        'smartermail_TestConnection', 'smartermail_MetricProvider'], fn ($f) => !function_exists($f));
    check($missing === [], 'points d\'entrée WHMCS présents' . ($missing ? ' — absents : ' . implode(', ', $missing) : ''));

    $v = SmarterMailActivation::versionFromSource($main);
    check($v === $expected, 'versionFromSource() sur le fichier encodé → ' . var_export($v, true) . ' (cron, addon)');

    require $root . '/modules/servers/smartermail/hooks.php';
    $hooks = $GLOBALS['hooks'];
    sort($hooks);
    check($hooks === ['ClientAreaHeadOutput', 'ClientAreaPrimarySidebar', 'DailyCronJob', 'InvoiceCancelled', 'InvoiceCreation'],
        'hooks.php enregistre ses hooks (' . implode(', ', $hooks) . ')');

    check(class_exists('WHMCS\\Module\\Server\\Smartermail\\SmarterMailMetricsProvider'),
        'SmarterMailMetricsProvider trouvé par namespace');

    require $root . '/modules/addons/smartermail_billing/smartermail_billing.php';
    check(function_exists('smartermail_billing_config') && function_exists('smartermail_billing_output'),
        'addon smartermail_billing se charge');
    check(class_exists('SmarterMailUpdater') && function_exists('_sm_updaterRun'),
        'mise à jour en un clic (lib/SmarterMailUpdater.php) chargée par l\'addon');

    // Signature : vérifiée par le code ENCODÉ du module, sur l'archive extraite
    // — exactement ce que fera une installation qui reçoit cette mise à jour.
    if (is_file($root . '/manifest.json')) {
        if (!function_exists('openssl_verify')) {
            echo "    ---   signature non vérifiée ici (extension openssl absente de ce PHP)\n";
        } else {
            $entries = [];
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $entries[substr(str_replace('\\', '/', $f->getPathname()), strlen($root) + 1)] = (string) file_get_contents($f->getPathname());
                }
            }
            $why = '';
            try {
                SmarterMailUpdater::verifySignedEntries($entries, $expected, SmarterMailUpdater::SIGNING_KEYS);
            } catch (\Throwable $e) {
                $why = ' — ' . $e->getMessage();
            }
            check($why === '', 'signature vérifiée par le module encodé (' . count($entries) . ' fichiers)' . $why);
        }
    }

    $lang = glob($root . '/modules/servers/smartermail/lang/*.php') ?: [];
    $clear = array_filter($lang, fn ($f) => strpos((string) file_get_contents($f, false, null, 0, 20), 'ICB0') === false);
    check($lang !== [] && count($clear) === count($lang), 'lang/*.php restés en clair (' . count($lang) . ')');

    exit($GLOBALS['fail'] === 0 ? 0 : 1);
}
