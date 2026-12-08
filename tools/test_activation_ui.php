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
        public static function schema() { throw new \RuntimeException('BD non disponible en test'); }
        public static function table($t) { throw new \RuntimeException('BD non disponible en test'); }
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
        'jamais activé'    => [st(['license' => 'not_activated', 'update' => 'unknown', 'key_masked' => null, 'support_expires_at' => null]), 'warn'],
        'révoqué'          => [st(['license' => 'revoked', 'update' => 'unknown']), 'warn'],
        'statut inconnu'   => [st(['license' => 'unknown', 'update' => 'unknown', 'stale' => true]), 'mute'],
        'hors support'     => [st(['update' => 'update_blocked', 'latest' => '1.29.0', 'support_expires_at' => '2026-01-01']), 'warn'],
        'MAJ disponible'   => [st(['update' => 'update_available', 'target' => '1.29.0', 'latest' => '1.29.0']), 'ok'],
        'à jour'           => [st(), 'ok'],
    ];

    echo "\n=== 1. Ton correct pour chaque état (un impayé n'est JAMAIS vert) ===\n";
    foreach ($states as $label => [$state, $expectedTone]) {
        [$text, $tone, $hint] = _sm_billing_licenseBadge($state);
        ok("$label → ton « $expectedTone »", $tone === $expectedTone);
        ok("$label → libellé non vide",      is_string($text) && trim($text) !== '');
        ok("$label → infobulle non vide",    is_string($hint) && trim($hint) !== '');
    }

    echo "\n=== 2. Aucun état non nominal ne menace le fonctionnement ===\n";
    // Réassurance obligatoire dès que le ton n'est pas « ok » : le client doit
    // lire NOIR SUR BLANC que son service de courriel n'est pas en jeu.
    $reassurances = ['continue de fonctionner', 'fonctionne normalement', 'aucun impact', 'sans limitation'];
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
        ok("$label → porte une réassurance explicite", $found);
    }

    echo "\n=== 3. Un geste est nommé quand une action est requise ===\n";
    // « Hors support » et « révoqué » ne se règlent pas en attendant : dire
    // d'attendre coûterait le renouvellement.
    [, , $hintBlocked] = _sm_billing_licenseBadge($states['hors support'][0]);
    ok('hors support → invite à renouveler',  stripos($hintBlocked, 'renouvel') !== false);
    ok('hors support → ne dit pas d\'attendre', stripos($hintBlocked, 'plus tard') === false);

    [, , $hintRevoked] = _sm_billing_licenseBadge($states['révoqué'][0]);
    ok('révoqué → explique la cause',          stripos($hintRevoked, 'autre serveur') !== false);

    [, , $hintNew] = _sm_billing_licenseBadge($states['jamais activé'][0]);
    ok('jamais activé → invite à activer',     stripos($hintNew, 'activez') !== false);

    echo "\n=== 4. Les versions concernées sont nommées ===\n";
    // « Une mise à jour est disponible » sans numéro n'aide ni à décider, ni à
    // renouveler.
    [$textAvail, , $hintAvail] = _sm_billing_licenseBadge($states['MAJ disponible'][0]);
    ok('MAJ disponible → version dans le libellé', str_contains($textAvail, '1.29.0'));
    ok('MAJ disponible → version installée citée', str_contains($hintAvail, '1.28.0'));

    [$textBlocked] = _sm_billing_licenseBadge($states['hors support'][0]);
    ok('hors support → version refusée citée',     str_contains($hintBlocked, '1.29.0'));
    ok('hors support → échéance dans le libellé',  str_contains($textBlocked, '2026-01-01'));

    [$textOk] = _sm_billing_licenseBadge($states['à jour'][0]);
    ok('à jour → échéance visible',                str_contains($textOk, '2027-12-01'));

    echo "\n=== 5. Aucune clé complète ne fuite dans l'affichage ===\n";
    $full = 'SMWM-AB3CD-EF4GH-JK5MN-PQ6RS';
    foreach ($states as $label => [$state, $tone]) {
        $state['key_masked'] = \SmarterMailActivation::maskKey($full);
        [$text, , $hint] = _sm_billing_licenseBadge($state);
        ok("$label → clé absente du badge", !str_contains($text . $hint, 'EF4GH'));
    }

    echo "\n=== 6. Robustesse : état incomplet ou inattendu ===\n";
    // Le badge est rendu sur TOUTES les vues de l'addon : il ne doit jamais
    // casser la page, même alimenté par un état dégradé.
    $threw = false;
    try {
        foreach ([
            ['license' => 'active', 'update' => 'update_available', 'installed' => '1.28.0',
             'target' => null, 'latest' => null, 'support_expires_at' => null,
             'stale' => false, 'last_error' => null, 'key_masked' => null],
            ['license' => 'inattendu', 'update' => 'inattendu', 'installed' => '',
             'target' => null, 'latest' => null, 'support_expires_at' => null,
             'stale' => true, 'last_error' => null, 'key_masked' => null],
        ] as $weird) {
            [$t, $tn, $hn] = _sm_billing_licenseBadge($weird);
            if (!is_string($t) || !is_string($tn) || !is_string($hn)) {
                throw new \RuntimeException('type de retour invalide');
            }
        }
    } catch (\Throwable $e) {
        $threw = true;
    }
    ok('état dégradé → aucune exception, triplet valide', $threw === false);

    // Un statut inconnu ne doit surtout pas passer pour « actif ».
    [, $toneWeird] = _sm_billing_licenseBadge([
        'license' => 'inattendu', 'update' => 'inattendu', 'installed' => '1.28.0',
        'target' => null, 'latest' => null, 'support_expires_at' => null,
        'stale' => false, 'last_error' => null, 'key_masked' => null,
    ]);
    ok('licence de valeur inconnue → pas vert', $toneWeird !== 'ok');

    echo "\n" . str_repeat('─', 60) . "\n";
    printf("%d assertions — %d OK, %d ÉCHEC%s\n", $pass + $fail, $pass, $fail, $fail === 1 ? '' : 'S');
    exit($fail === 0 ? 0 : 1);
}
