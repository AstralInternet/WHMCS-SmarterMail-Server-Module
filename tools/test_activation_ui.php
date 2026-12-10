<?php
/**
 * ============================================================================
 *  tools/test_activation_ui.php — Badge de licence : état et FORMULATION
 * ============================================================================
 *
 * Exerce `_sm_billing_licenseBadge()` de l'addon, avec le vrai code : la
 * fonction est pure (état → libellé/ton/infobulle), aucune base n'est touchée.
 * Seule la classe Capsule est simulée pour que les `lib/` se chargent.
 *
 * DEUX INVARIANTS, tous deux liés au revenu :
 *
 *   1. **Aucun état ne doit laisser croire que le module s'arrête.** L'exécution
 *      est perpétuelle, c'est contractuel. Un hébergeur qui croit son courriel
 *      en péril ouvre un ticket — ou se « protège » en désinstallant. Chaque
 *      état non nominal doit donc porter une réassurance explicite.
 *
 *   2. **Un état non payé ne doit jamais s'afficher en vert.** Si « licence
 *      révoquée » ou « hors support » passait pour « Actif », le client
 *      cesserait de renouveler en toute bonne foi.
 *
 * USAGE : php tools/test_activation_ui.php   (sortie 0 = tout vert)
 */
declare(strict_types=1);

// Capsule simulé : jamais interrogé ici (la fonction testée est pure), mais la
// classe doit exister pour que les bibliothèques du module se chargent.
// PHP exige qu'une déclaration de namespace soit la première instruction : tout
// le harnais vit donc dans des blocs `namespace`.
namespace WHMCS\Database {
    class Capsule
    {
        public static function schema() { throw new \RuntimeException('DB not available in test'); }
        public static function table($t) { throw new \RuntimeException('DB not available in test'); }
    }
}

namespace {
    if (!defined('WHMCS')) {
        define('WHMCS', true);
    }

    if (!function_exists('logActivity')) {
        function logActivity($msg) { /* silencieux en test */ }
    }

    require __DIR__ . '/../modules/addons/smartermail_billing/smartermail_billing.php';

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

    /** Construit un état comme le renvoie SmarterMailActivation::status(). */
    function st(array $over = []): array
    {
        return array_merge([
            'license'            => 'active',
            'update'             => 'up_to_date',
            'installed'          => '1.28.0',
            'target'             => null,
            'latest'             => null,
            'support_expires_at' => '2027-12-01',
            'stale'              => false,
            'last_error'         => null,
            'key_masked'         => 'SMWM-AB3CD-…-PQ6RS',
        ], $over);
    }

    /** Tous les états atteignables, avec le ton attendu. */
    $states = [
        'never activated'  => [st(['license' => 'not_activated', 'update' => 'unknown', 'key_masked' => null, 'support_expires_at' => null]), 'warn'],
        'revoked'          => [st(['license' => 'revoked', 'update' => 'unknown']), 'warn'],
        'status unknown'   => [st(['license' => 'unknown', 'update' => 'unknown', 'stale' => true]), 'mute'],
        'out of support'   => [st(['update' => 'update_blocked', 'latest' => '1.29.0', 'support_expires_at' => '2026-01-01']), 'warn'],
        'update available' => [st(['update' => 'update_available', 'target' => '1.29.0', 'latest' => '1.29.0']), 'ok'],
        'up to date'       => [st(), 'ok'],
    ];

    echo "\n=== 1. Correct tone for each state (an unpaid state is NEVER green) ===\n";
    foreach ($states as $label => [$state, $expectedTone]) {
        [$text, $tone, $hint] = _sm_billing_licenseBadge($state);
        ok("$label → tone \"$expectedTone\"", $tone === $expectedTone);
        ok("$label → non-empty label",       is_string($text) && trim($text) !== '');
        ok("$label → non-empty tooltip",     is_string($hint) && trim($hint) !== '');
    }

    echo "\n=== 2. No non-nominal state threatens operation ===\n";
    // Réassurance obligatoire dès que le ton n'est pas « ok » : le client doit
    // lire NOIR SUR BLANC que son service de courriel n'est pas en jeu.
    $reassurances = ['keeps working', 'works normally', 'no impact', 'without limitation'];
    foreach ($states as $label => [$state, $expectedTone]) {
        [$text, $tone, $hint] = _sm_billing_licenseBadge($state);
        if ($tone === 'ok') {
            continue;
        }
        $lower = mb_strtolower($hint);
        $found = false;
        foreach ($reassurances as $r) {
            if (str_contains($lower, $r)) {
                $found = true;
                break;
            }
        }
        ok("$label → carries an explicit reassurance", $found);
    }

    echo "\n=== 3. An action is named when one is required ===\n";
    // « Hors support » et « révoqué » ne se règlent pas en attendant : dire
    // d'attendre coûterait le renouvellement.
    [, , $hintBlocked] = _sm_billing_licenseBadge($states['out of support'][0]);
    ok('out of support → asks to renew',        stripos($hintBlocked, 'renew') !== false);
    ok('out of support → does not say to wait', stripos($hintBlocked, 'later') === false);

    [, , $hintRevoked] = _sm_billing_licenseBadge($states['revoked'][0]);
    ok('revoked → explains the cause',          stripos($hintRevoked, 'another server') !== false);

    [, , $hintNew] = _sm_billing_licenseBadge($states['never activated'][0]);
    ok('never activated → asks to activate',    stripos($hintNew, 'activate it') !== false);

    echo "\n=== 4. The versions involved are named ===\n";
    // « Une mise à jour est disponible » sans numéro n'aide ni à décider, ni à
    // renouveler.
    [$textAvail, , $hintAvail] = _sm_billing_licenseBadge($states['update available'][0]);
    ok('update available → version in the label',     str_contains($textAvail, '1.29.0'));
    ok('update available → installed version quoted', str_contains($hintAvail, '1.28.0'));

    [$textBlocked] = _sm_billing_licenseBadge($states['out of support'][0]);
    ok('out of support → refused version quoted',     str_contains($hintBlocked, '1.29.0'));
    ok('out of support → end date in the label',      str_contains($textBlocked, '2026-01-01'));

    [$textOk] = _sm_billing_licenseBadge($states['up to date'][0]);
    ok('up to date → end date visible',               str_contains($textOk, '2027-12-01'));

    echo "\n=== 5. No full key leaks into the display ===\n";
    $full = 'SMWM-AB3CD-EF4GH-JK5MN-PQ6RS';
    foreach ($states as $label => [$state, $tone]) {
        $state['key_masked'] = \SmarterMailActivation::maskKey($full);
        [$text, , $hint] = _sm_billing_licenseBadge($state);
        ok("$label → key absent from the badge", !str_contains($text . $hint, 'EF4GH'));
    }

    echo "\n=== 6. Robustness: incomplete or unexpected state ===\n";
    // Le badge est rendu sur TOUTES les vues de l'addon : il ne doit jamais
    // casser la page, même alimenté par un état dégradé.
    $threw = false;
    try {
        foreach ([
            ['license' => 'active', 'update' => 'update_available', 'installed' => '1.28.0',
             'target' => null, 'latest' => null, 'support_expires_at' => null,
             'stale' => false, 'last_error' => null, 'key_masked' => null],
            ['license' => 'unexpected', 'update' => 'unexpected', 'installed' => '',
             'target' => null, 'latest' => null, 'support_expires_at' => null,
             'stale' => true, 'last_error' => null, 'key_masked' => null],
        ] as $weird) {
            [$t, $tn, $hn] = _sm_billing_licenseBadge($weird);
            if (!is_string($t) || !is_string($tn) || !is_string($hn)) {
                throw new \RuntimeException('invalid return type');
            }
        }
    } catch (\Throwable $e) {
        $threw = true;
    }
    ok('degraded state → no exception, valid triplet', $threw === false);

    // Un statut inconnu ne doit surtout pas passer pour « actif ».
    [, $toneWeird] = _sm_billing_licenseBadge([
        'license' => 'unexpected', 'update' => 'unexpected', 'installed' => '1.28.0',
        'target' => null, 'latest' => null, 'support_expires_at' => null,
        'stale' => false, 'last_error' => null, 'key_masked' => null,
    ]);
    ok('licence with an unknown value → not green', $toneWeird !== 'ok');

    echo "\n" . str_repeat('─', 60) . "\n";
    printf("%d assertions — %d OK, %d failure%s\n", $pass + $fail, $pass, $fail, $fail === 1 ? '' : 's');
    exit($fail === 0 ? 0 : 1);
}
