<?php
/**
 * ============================================================================
 *  tools/test_activation.php — Licence du module : TOLÉRANCE et verdict
 * ============================================================================
 *
 * Exerce le vrai code de production (`lib/SmarterMailActivation.php`) : seuls le
 * transport HTTP et le K/V `mod_sm_settings` sont simulés en mémoire.
 *
 * CE QUI EST VÉRIFIÉ EN PRIORITÉ : qu'il soit IMPOSSIBLE de bloquer le module.
 * Le verrou commercial est le `download-grant` du serveur d'activation ; ce
 * client n'est qu'un afficheur. Un afficheur qui casserait l'espace client d'un
 * hébergeur parce qu'un serveur d'activation est en panne serait bien plus
 * coûteux que la licence qu'il affiche. D'où le §1 : toutes les pannes
 * imaginables, et aucune exception.
 *
 * Le §3 couvre l'autre risque, symétrique : un client à jour à qui l'on
 * annoncerait une mise à jour qu'il ne peut pas télécharger (ticket inutile),
 * ou un client hors fenêtre à qui l'on cacherait qu'il doit renouveler
 * (renouvellement perdu).
 *
 * USAGE : php tools/test_activation.php   (sortie 0 = tout vert)
 */
declare(strict_types=1);

if (!defined('WHMCS')) {
    define('WHMCS', true);
}

// ── K/V simulé : remplace _sm_getGlobalSetting/_sm_setGlobalSetting ─────────
// Déclarés AVANT l'inclusion du client, qui les consomme.
$GLOBALS['SM_KV'] = [];

function _sm_getGlobalSetting(string $key, $default = null)
{
    // Par défaut, lecture directe : les tests observent chaque écriture.
    //
    // Avec $GLOBALS['SM_KV_STATIC_CACHE'] = true, on reproduit FIDÈLEMENT la
    // production : _sm_getGlobalSetting() y garde un cache statique par clé que
    // _sm_setGlobalSetting() n'invalide pas. Une clé lue une fois ne change
    // donc plus de la requête, même après écriture. C'est ce piège qui a
    // produit, le 2026-12-09, « Module activé » au-dessus d'un badge
    // « Non activé » — et un heartcheck qui se sautait.
    if (!empty($GLOBALS['SM_KV_STATIC_CACHE'])) {
        if (!array_key_exists($key, $GLOBALS['SM_KV_FROZEN'])) {
            $GLOBALS['SM_KV_FROZEN'][$key] = array_key_exists($key, $GLOBALS['SM_KV'])
                ? $GLOBALS['SM_KV'][$key] : null;
        }

        return $GLOBALS['SM_KV_FROZEN'][$key] ?? $default;
    }

    return array_key_exists($key, $GLOBALS['SM_KV']) ? $GLOBALS['SM_KV'][$key] : $default;
}

function _sm_setGlobalSetting(string $key, $value): bool
{
    // json_encode/decode pour reproduire fidèlement l'aller-retour JSON réel
    // (les objets deviennent des tableaux, les entiers restent des entiers).
    $GLOBALS['SM_KV'][$key] = json_decode((string) json_encode($value), true);

    return true;
}

/** Version du module annoncée aux tests. */
$GLOBALS['SM_FAKE_VERSION'] = '1.27.10';

function smartermail_MetaData(): array
{
    return ['MODVersion' => $GLOBALS['SM_FAKE_VERSION']];
}

require __DIR__ . '/../modules/servers/smartermail/lib/SmarterMailActivation.php';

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

/** Transport simulé : on injecte les réponses, on observe les requêtes. */
class FakeActivation extends SmarterMailActivation
{
    public array $queue = [];

    public array $calls = [];

    /** @var callable|null Lancé à la place de la réponse (panne brutale). */
    public $thrower = null;

    protected function http(string $method, string $path, array $body, ?string $token): array
    {
        $this->calls[] = ['method' => $method, 'path' => $path, 'body' => $body, 'token' => $token];

        if ($this->thrower !== null) {
            ($this->thrower)();
        }

        return array_shift($this->queue)
            ?? ['ok' => false, 'code' => 0, 'data' => null, 'error' => 'file vide'];
    }
}

function freshClient(array ...$responses): FakeActivation
{
    $GLOBALS['SM_KV'] = [];
    $GLOBALS['SM_KV_FROZEN'] = [];   // sinon le cache figé fuiterait d'un test à l'autre
    $c = new FakeActivation('https://activation.test');
    $c->queue = $responses;

    return $c;
}

function enrollOk(string $supportEnd): array
{
    return ['ok' => true, 'code' => 200, 'data' => [
        'token'       => 'at_' . str_repeat('x', 48),
        'license_id'  => 'lic-1',
        'license_key' => ['status' => 'active', 'support_expires_at' => $supportEnd],
    ], 'error' => null];
}

function beatOk(?string $supportEnd, ?string $latest, ?string $max): array
{
    return ['ok' => true, 'code' => 200, 'data' => [
        'license_id' => 'lic-1',
        'support'    => ['whmcs-smartermail' => [
            'support_expires_at' => $supportEnd,
            'latest_version'     => $latest,
            'max_version'        => $max,
            'update_covered'     => $latest === $max,
        ]],
    ], 'error' => null];
}

$KEY = 'SMWM-AB3CD-EF4GH-JK5MN-PQ6RS';

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 1. TOLÉRANCE — rien ne doit pouvoir bloquer le module ===\n";

// Panne la plus brutale : le transport lève une exception.
$c = freshClient();
$c->thrower = static function () { throw new RuntimeException('boom'); };
$threw = false;
try {
    $c->activate($KEY);
    $c->heartbeat(true);
    $c->status();
} catch (\Throwable $e) {
    $threw = true;
}
ok('transport qui LÈVE → aucune exception ne sort', $threw === false);

// Les helpers publics sont la vraie frontière : eux aussi doivent tout avaler.
ok('_sm_activationStatus() survit à tout', is_array(_sm_activationStatus()));
ok('_sm_activationActivate() survit à tout', is_array(_sm_activationActivate('')) );
ok('_sm_activationHeartbeat() survit à tout', is_array(_sm_activationHeartbeat(true)));

// Réponses hostiles : le statut reste exploitable, jamais d'erreur fatale.
foreach ([
    'réseau coupé'      => ['ok' => false, 'code' => 0, 'data' => null, 'error' => 'réseau'],
    'HTTP 500'          => ['ok' => false, 'code' => 500, 'data' => null, 'error' => 'HTTP 500'],
    'JSON illisible'    => ['ok' => true, 'code' => 200, 'data' => null, 'error' => null],
    'corps vide'        => ['ok' => true, 'code' => 200, 'data' => [], 'error' => null],
    'support absent'    => ['ok' => true, 'code' => 200, 'data' => ['license_id' => 'x'], 'error' => null],
    'types inattendus'  => ['ok' => true, 'code' => 200, 'data' => ['support' => 'pas-un-tableau'], 'error' => null],
] as $label => $resp) {
    $c = freshClient(enrollOk('2027-12-01'), $resp);
    $c->activate($KEY);
    $r = $c->heartbeat(true);
    $st = $c->status();
    ok("$label → verdict exploitable", is_string($st['license']) && is_string($st['update']));
    ok("$label → jamais 'activated' perdu à tort", $c->state()['activated'] === true);
}

// K/V corrompu (JSON d'un autre type) : on repart d'un état sain.
$GLOBALS['SM_KV'] = [SmarterMailActivation::STATE_KEY => 'chaîne-au-lieu-du-tableau'];
$c = new FakeActivation('https://activation.test');
ok('K/V corrompu → état « jamais activé »', $c->state()['activated'] === false
    && $c->status()['license'] === 'not_activated');

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 2. Activation ===\n";

$c = freshClient(enrollOk('2027-12-01'));
$r = $c->activate($KEY);
ok('activation réussie',                    $r['ok'] === true);
ok('token persisté',                        str_starts_with((string) $c->state()['token'], 'at_'));
ok('clé conservée (réactivation autonome)', $c->state()['key'] === $KEY);
ok('fin de support retenue',                $c->state()['support_expires_at'] === '2027-12-01');
ok('endpoint /enroll appelé',               $c->calls[0]['path'] === '/api/v1/enroll');
ok('clé transmise au serveur',              $c->calls[0]['body']['license_key'] === $KEY);
ok('produit transmis',                      $c->calls[0]['body']['product'] === 'whmcs-smartermail');
ok('version installée transmise',           $c->calls[0]['body']['meta']['versions']['whmcs-smartermail'] === '1.27.10');
ok('aucun jeton envoyé à l\'enrôlement',    $c->calls[0]['token'] === null);

// La casse et les espaces d'un copier-coller de courriel ne doivent pas nuire.
$c = freshClient(enrollOk('2027-12-01'));
$c->activate("  smwm-ab3cd-ef4gh-jk5mn-pq6rs\n");
ok('clé normalisée (casse + espaces)',      $c->state()['key'] === $KEY);

$c = freshClient();
$r = $c->activate('   ');
ok('clé vide refusée sans appel réseau',    $r['ok'] === false && $c->calls === []);

$c = freshClient(['ok' => false, 'code' => 404, 'data' => ['error' => ['code' => 'unknown_key']], 'error' => 'unknown_key']);
$r = $c->activate($KEY);
ok('clé inconnue → échec explicite',        $r['ok'] === false && $r['error'] === 'unknown_key');
ok('échec d\'activation ne crée pas de token', $c->state()['activated'] === false);

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 3. Verdict de mise à jour (la règle commerciale) ===\n";

// installé 1.27.10 ; max = dernière COUVERTE ; latest = dernière existante.
$cases = [
    // [max, latest, update attendu, cible attendue]
    ['1.27.10', '1.27.10', 'up_to_date',       null,      'à jour, rien de neuf'],
    ['1.28.0',  '1.28.0',  'update_available', '1.28.0',  'MAJ couverte disponible'],
    ['1.27.10', '1.29.0',  'update_blocked',   null,      'du neuf existe mais hors fenêtre'],
    ['1.28.0',  '1.29.0',  'update_available', '1.28.0',  'MAJ partielle : 1.28 couverte, 1.29 non'],
    ['1.27.9',  '1.27.9',  'up_to_date',       null,      'serveur en retard sur l\'installé'],
];
foreach ($cases as [$max, $latest, $expected, $target, $label]) {
    $c = freshClient(enrollOk('2027-12-01'), beatOk('2027-12-01', $latest, $max));
    $c->activate($KEY);
    $c->heartbeat(true);
    $st = $c->status();
    ok("$label → $expected",            $st['update'] === $expected);
    ok("$label → cible " . ($target ?? 'aucune'), $st['target'] === $target);
}

// Le cas qui justifie `update_blocked` : il faut que le client SACHE renouveler.
$c = freshClient(enrollOk('2026-01-01'), beatOk('2026-01-01', '1.29.0', '1.27.10'));
$c->activate($KEY);
$c->heartbeat(true);
$st = $c->status();
ok('hors fenêtre → la version refusée est nommée', $st['latest'] === '1.29.0');
ok('hors fenêtre → licence TOUJOURS active',       $st['license'] === 'active');

// Comparaison sémantique, pas alphabétique (1.27.9 < 1.27.10).
$GLOBALS['SM_FAKE_VERSION'] = '1.27.9';
$c = freshClient(enrollOk('2027-12-01'), beatOk('2027-12-01', '1.27.10', '1.27.10'));
$c->activate($KEY);
$c->heartbeat(true);
ok('1.27.10 > 1.27.9 (sémantique)', $c->status()['update'] === 'update_available');
$GLOBALS['SM_FAKE_VERSION'] = '1.27.10';

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 4. Grâce hors ligne (14 jours) ===\n";

$c = freshClient(enrollOk('2027-12-01'), beatOk('2027-12-01', '1.28.0', '1.28.0'));
$c->activate($KEY);
$c->heartbeat(true);
ok('état frais → licence active', $c->status()['license'] === 'active');

// 13 jours sans contact : on conserve le dernier état connu.
$kv = $GLOBALS['SM_KV'][SmarterMailActivation::STATE_KEY];
$kv['last_ok_at'] = time() - (13 * 86400);
$GLOBALS['SM_KV'][SmarterMailActivation::STATE_KEY] = $kv;
$st = (new FakeActivation('https://activation.test'))->status();
ok('J+13 → encore active (grâce)',   $st['license'] === 'active' && $st['stale'] === false);
ok('J+13 → verdict MAJ conservé',    $st['update'] === 'update_available');

// 15 jours : on cesse de prétendre savoir — sans rien bloquer pour autant.
$kv['last_ok_at'] = time() - (15 * 86400);
$GLOBALS['SM_KV'][SmarterMailActivation::STATE_KEY] = $kv;
$st = (new FakeActivation('https://activation.test'))->status();
ok('J+15 → état « inconnu »',        $st['license'] === 'unknown' && $st['stale'] === true);
ok('J+15 → aucune MAJ annoncée',     $st['update'] === 'unknown');

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 5. Jeton rejeté (clé réactivée ailleurs) ===\n";

$un401 = ['ok' => false, 'code' => 401, 'data' => null, 'error' => 'token rejected'];

// Cas favorable : la clé nous appartient encore → réactivation silencieuse.
$c = freshClient(
    enrollOk('2027-12-01'),                       // activation initiale
    $un401,                                        // heartbeat refusé
    enrollOk('2027-12-01'),                        // ré-enrôlement automatique
    beatOk('2027-12-01', '1.28.0', '1.28.0')       // heartbeat qui réussit
);
$c->activate($KEY);
$r = $c->heartbeat(true);
ok('401 → réactivation automatique réussie', $r['ok'] === true);
ok('licence de nouveau active',              $c->status()['license'] === 'active');
ok('4 appels (beat, enroll, beat)',          count($c->calls) === 4);

// Cas défavorable : la clé a été prise par un autre serveur.
$c = freshClient(
    enrollOk('2027-12-01'),
    $un401,
    ['ok' => false, 'code' => 409, 'data' => null, 'error' => 'key_rebind_cooldown']
);
$c->activate($KEY);
$r = $c->heartbeat(true);
ok('401 + réactivation refusée → révoqué', $r['ok'] === false && $c->state()['status'] === 'revoked');
ok('token effacé',                         $c->state()['token'] === null);
ok('statut affiché = revoked',             $c->status()['license'] === 'revoked');
ok('MAJ non annoncée si révoqué',          $c->status()['update'] === 'unknown');

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 6. Heartbeat : garde-fous d'appel ===\n";

$c = freshClient();
$r = $c->heartbeat(true);
ok('non activé → aucun appel réseau', $r['skipped'] === true && $c->calls === []);

$c = freshClient(enrollOk('2027-12-01'), beatOk('2027-12-01', '1.28.0', '1.28.0'));
$c->activate($KEY);
$c->heartbeat(true);
$before = count($c->calls);
$r = $c->heartbeat();      // sans force, juste après : doit être ignoré
ok('intervalle minimal respecté',      $r['skipped'] === true && count($c->calls) === $before);
ok('ignoré ≠ échec (pas d\'alerte)',   $r['ok'] === true);

$c = freshClient(enrollOk('2027-12-01'), beatOk('2027-12-01', '1.28.0', '1.28.0'));
$c->activate($KEY);
$c->heartbeat(true);
ok('jeton Bearer envoyé au heartbeat', str_starts_with((string) $c->calls[1]['token'], 'at_'));
ok('endpoint /heartbeat appelé',       $c->calls[1]['path'] === '/api/v1/heartbeat');

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 6b. RÉGRESSION — état périmé après écriture (constaté en prod) ===\n";
// Le K/V de production possède un cache STATIQUE par clé que l'écriture
// n'invalide pas. Symptômes observés le 2026-12-09, après une activation
// réussie : la page affichait « Module activé » ET le badge « Non activé », et
// surtout le heartbeat immédiat se croyait non activé — donc se sautait, et la
// fenêtre de mises à jour n'était jamais récupérée.
//
// On REPRODUIT ce cache ici : une fois lue, la clé ne change plus côté K/V.
// Sans la mémoire d'instance, ce bloc échoue.
$GLOBALS['SM_KV'] = [];
$GLOBALS['SM_KV_FROZEN'] = [];
$GLOBALS['SM_KV_STATIC_CACHE'] = true;   // ← le cache de production

$c = new FakeActivation('https://activation.test');
$c->queue = [enrollOk('2027-12-01'), beatOk('2027-12-01', '1.29.0', '1.29.0')];

$r = $c->activate($KEY);
ok('activation réussie',                       $r['ok'] === true);
// LE test : juste après l'écriture, l'état relu doit être le NOUVEAU.
ok('état relu = activé (pas le cache périmé)', $c->state()['activated'] === true);
ok('clé relue correctement',                   $c->state()['key'] === $KEY);

// Conséquence directe du bogue : le heartbeat enchaîné se sautait.
$h = $c->heartbeat(true);
ok('heartbeat enchaîné NON sauté',             $h['skipped'] === false);
ok('heartbeat enchaîné réussi',                $h['ok'] === true);
ok('fenêtre de MAJ récupérée',                 $c->state()['latest_version'] === '1.29.0');
ok('le badge voit la MAJ',                     $c->status()['update'] === 'update_available');

// Une révocation doit faire retomber `activated`, malgré la mémoire d'instance.
$c2 = freshClient(enrollOk('2027-12-01'), ['ok' => false, 'code' => 401, 'data' => null, 'error' => 'rejected'],
    ['ok' => false, 'code' => 409, 'data' => null, 'error' => 'key_rebind_cooldown']);
$c2->activate($KEY);
$c2->heartbeat(true);
ok('révocation → activated repasse à faux',    $c2->state()['activated'] === false);

$GLOBALS['SM_KV_STATIC_CACHE'] = false;  // retour au K/V direct

echo "\n=== 6c. RÉGRESSION — ne pas affirmer « à jour » sans avoir vérifié ===\n";
// Activé mais aucun heartbeat : latest_version est null. L'ancienne logique
// retombait sur « up_to_date » — une affirmation tirée du vide, servie à un
// client qui vient tout juste d'activer.
$c = freshClient(enrollOk('2027-12-01'));
$c->activate($KEY);
$st = $c->status();
ok('licence active',                           $st['license'] === 'active');
ok('verdict = not_checked, pas up_to_date',    $st['update'] === 'not_checked');
ok('aucune version annoncée',                  $st['latest'] === null && $st['target'] === null);
ok('échéance tout de même connue',             $st['support_expires_at'] === '2027-12-01');

// Après un vrai heartbeat qui confirme l'égalité, « à jour » devient légitime.
$c = freshClient(enrollOk('2027-12-01'), beatOk('2027-12-01', '1.27.10', '1.27.10'));
$c->activate($KEY);
$c->heartbeat(true);
ok('après vérification → up_to_date',          $c->status()['update'] === 'up_to_date');

echo "\n=== 7. Version installée lue dans le source (contexte addon / cron) ===\n";
// ENJEU : ce lib est chargé par l'addon ET par le hook DailyCronJob, qui
// n'incluent PAS smartermail.php. Sans ce repli, la version rapportée serait
// 0.0.0 et le module annoncerait une mise à jour en permanence, à tous ses
// clients. On vérifie donc la lecture du VRAI fichier de production.
$realModule = __DIR__ . '/../modules/servers/smartermail/smartermail.php';
$fromSource = SmarterMailActivation::versionFromSource($realModule);
ok('MODVersion lue dans smartermail.php', is_string($fromSource) && $fromSource !== '');
ok('format de version plausible',         (bool) preg_match('/^\d+\.\d+/', (string) $fromSource));

// Et elle doit correspondre à ce que la métadonnée déclare réellement.
$declared = null;
if (preg_match("/'MODVersion'\s*=>\s*'([^']+)'/", (string) file_get_contents($realModule), $m)) {
    $declared = $m[1];
}
ok('identique à la métadonnée du module',  $fromSource === $declared);

ok('fichier absent → null',    SmarterMailActivation::versionFromSource(__DIR__ . '/_inexistant_.php') === null);
ok('répertoire → null',        SmarterMailActivation::versionFromSource(__DIR__) === null);

$tmp = sys_get_temp_dir() . '/sm_noversion_' . getmypid() . '.php';
file_put_contents($tmp, "<?php // aucun MODVersion ici\n");
ok('source sans MODVersion → null', SmarterMailActivation::versionFromSource($tmp) === null);
@unlink($tmp);

echo "\n=== 8. Empreinte stable + clé masquée ===\n";

$a = new FakeActivation('https://activation.test');
$b = new FakeActivation('https://activation.test');
ok('machine_id stable entre instances', $a->machineId() === $b->machineId());
ok('machine_id = hash (pas de chemin)', (bool) preg_match('/^[0-9a-f]{64}$/', $a->machineId()));

ok('clé masquée pour l\'affichage', SmarterMailActivation::maskKey($KEY) === 'SMWM-AB3CD-…-PQ6RS');
ok('clé absente → null',            SmarterMailActivation::maskKey(null) === null);
ok('clé vide → null',               SmarterMailActivation::maskKey('') === null);
ok('clé non conforme → tronquée',   SmarterMailActivation::maskKey('ABCDEFGH') === 'ABCD…');
$masked = (string) SmarterMailActivation::maskKey($KEY);
ok('aucun segment central divulgué', !str_contains($masked, 'EF4GH') && !str_contains($masked, 'JK5MN'));

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== 9. Dernière vérification (« Last checked », vérification manuelle 2.0.1) ===\n";

$c = freshClient();
ok('jamais activé → last_checked_at null', $c->status()['last_checked_at'] === null);

$c = freshClient(enrollOk('2027-12-01'), beatOk('2027-12-01', '1.28.0', '1.28.0'));
$c->activate($KEY);
$c->heartbeat(true);
$lc = $c->status()['last_checked_at'];
ok('après un heartbeat réussi → horodatage récent', is_int($lc) && abs(time() - $lc) < 5);

$c->queue = [['ok' => false, 'code' => 0, 'data' => null, 'error' => 'réseau']];
$c->heartbeat(true);
ok('un échec ne remplace PAS la dernière vérification réussie', $c->status()['last_checked_at'] === $lc);
ok('helper en panne → clé last_checked_at présente (null)',
    array_key_exists('last_checked_at', _sm_activationStatus()));

echo "\n" . str_repeat('─', 60) . "\n";
printf("%d assertions — %d OK, %d ÉCHEC%s\n", $pass + $fail, $pass, $fail, $fail === 1 ? '' : 'S');
exit($fail === 0 ? 0 : 1);
