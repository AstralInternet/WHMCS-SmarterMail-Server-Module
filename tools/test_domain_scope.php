<?php
/**
 * ============================================================================
 *  tools/test_domain_scope.php — Garde-fou CONTEXTE DE TOKEN (ticket virtu-ose.ca)
 * ============================================================================
 *
 * Prouve la sonde `SmarterMailApi::domainScopeOf()` ET la table de vérité de la
 * décision prise dans `_sm_initDomainAdmin()`, avec le VRAI code de production :
 * seul le transport HTTP (`get()`) est simulé.
 *
 * CE QUI EST EN JEU
 *   `authenticate-user` renvoie un `accessToken` même quand ce token ne permet
 *   RIEN. SmarterMail gère l'authentification comme une machine à états : si le
 *   compte doit d'abord renouveler son mot de passe (politique du serveur) ou
 *   compléter une 2FA, le jeton délivré ne sert qu'à cette étape et tout autre
 *   endpoint répond 403 « AuthStep not allowed for this endpoint ».
 *   `getUsers()` traduisait l'échec en `[]` : espace client VIDE, aucune erreur,
 *   aucune trace.
 *
 *   CAUSE RÉELLE du ticket virtu-ose.ca : mot de passe jugé trop faible par
 *   SmarterMail ⇒ changement imposé ⇒ module bloqué. Le remplacer a tout réglé.
 *
 * DEUX RISQUES OPPOSÉS, VÉRIFIÉS ICI
 *   - trop laxiste → on affiche le vide (le bug) ou, pire, les boîtes d'un AUTRE
 *     client (repli « username seul ») ;
 *   - trop strict  → on casse des services qui fonctionnaient. D'où le §4 :
 *     succès dont le nom de domaine est illisible ⇒ token ACCEPTÉ. On ne rejette
 *     que sur preuve positive d'échec.
 *
 * USAGE : php tools/test_domain_scope.php   (sortie 0 = tout vert)
 */
declare(strict_types=1);

if (!defined('WHMCS')) {
    define('WHMCS', true);
}
require __DIR__ . '/../modules/servers/smartermail/lib/SmarterMailApi.php';

$pass = 0; $fail = 0;
function ok(string $what, bool $cond) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  OK   $what\n"; }
    else       { $fail++; echo "  FAIL $what\n"; }
}

/** Faux transport : on injecte la réponse de la sonde. */
class FakeApi extends SmarterMailApi
{
    public array $queue = [];
    public int $calls = 0;
    public array $endpoints = [];
    public function get(string $endpoint, string $token): array
    {
        $this->calls++;
        $this->endpoints[] = $endpoint;
        return array_shift($this->queue) ?? ['success' => false, 'code' => 0, 'error' => 'file vide'];
    }
}

function api(array ...$responses): FakeApi {
    $a = new FakeApi('mail.example.com', true, 443);
    $a->queue = $responses;
    return $a;
}

/** Réplique EXACTE de la décision prise dans _sm_initDomainAdmin(). */
function scopeOk(array $scope, string $domain): bool {
    return $scope['ok']
        && ($scope['domain'] === null || $scope['domain'] === strtolower(trim($domain)));
}

echo "\n=== 1. Token de domaine valide (cas nominal) ===\n";
$a = api(['success' => true, 'code' => 200, 'data' => ['domainData' => ['name' => 'virtu-ose.ca']]]);
$s = $a->domainScopeOf('tok-da');
ok('ok = true',                      $s['ok'] === true);
ok('domaine lu = virtu-ose.ca',      $s['domain'] === 'virtu-ose.ca');
ok('ACCEPTÉ pour virtu-ose.ca',      scopeOk($s, 'virtu-ose.ca') === true);
ok('ACCEPTÉ malgré la casse WHMCS',  scopeOk($s, ' Virtu-Ose.CA ') === true);

echo "\n=== 2. Jeton d'étape — LE bug du ticket (mot de passe à renouveler) ===\n";
$a = api(['success' => false, 'code' => 403, 'error' => 'AuthStep not allowed for this endpoint']);
$s = $a->domainScopeOf('tok-step');
ok('ok = false',                     $s['ok'] === false);
ok('code 403 remonté',               $s['code'] === 403);
ok('message API conservé',           str_contains((string) $s['error'], 'AuthStep'));
ok('REJETÉ (plus de liste vide)',    scopeOk($s, 'virtu-ose.ca') === false);
ok('authStep signalé → message actionnable', $s['authStep'] === true);

echo "\n=== 2b. Détecteur de jeton d'étape (isAuthStepRefusal) ===\n";
// Doit reconnaître le cas réel ET résister aux reformulations entre builds.
foreach ([
    'message exact'              => [403, 'AuthStep not allowed for this endpoint'],
    'casse différente'           => [403, 'authstep NOT ALLOWED'],
    'espaces insérés'            => [403, 'Auth Step not allowed for this endpoint'],
    'noyé dans une phrase'       => [403, 'Request rejected: authStep pending for this account'],
] as $label => [$c, $e]) {
    ok("reconnu — $label",           SmarterMailApi::isAuthStepRefusal($c, $e) === true);
}
// Ne doit PAS confondre avec un simple manque de droits ni un autre code HTTP.
foreach ([
    'droits manquants (403)'     => [403, 'NO_PERMISSIONS'],
    'non autorisé (401)'         => [401, 'Unauthorized'],
    'même message mais 400'      => [400, 'AuthStep not allowed for this endpoint'],
    'message vide'               => [403, ''],
] as $label => [$c, $e]) {
    ok("écarté — $label",            SmarterMailApi::isAuthStepRefusal($c, $e) === false);
}

echo "\n=== 2c. Un refus ORDINAIRE ne déclenche pas le message « action requise » ===\n";
$a = api(['success' => false, 'code' => 403, 'error' => 'NO_PERMISSIONS']);
$s = $a->domainScopeOf('tok-noperm');
ok('REJETÉ',                         scopeOk($s, 'virtu-ose.ca') === false);
ok('authStep = false → repli SA',    $s['authStep'] === false);

echo "\n=== 2d. Résumé de la réponse auth : diagnostic sans fuite de secret ===\n";
$diag = (function () {
    // describeAuthResponse() est privée : on l'atteint par réflexion, car c'est
    // précisément son comportement de NON-divulgation qu'il faut garantir.
    $m = new ReflectionMethod(SmarterMailApi::class, 'describeAuthResponse');
    $m->setAccessible(true);
    return $m->invoke(null, [
        'accessToken'            => 'eyJhbGciOiJIUzI1NiJ9.secret.payload',
        'refreshToken'           => 'rt-abcdef',
        'password'               => 'MotDePasseEnClair!',
        'apiKey'                 => 'ak-123',
        'requiresPasswordChange' => true,
        'isSysAdmin'             => false,
        'isDomainAdmin'          => true,
        'emailAddress'           => 'admin@virtu-ose.ca',
        'resultCode'             => 200,
        'nullField'              => null,
        'nested'                 => ['a' => 1],
    ]);
})();
$dump = json_encode($diag, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
ok('AUCUN secret en clair',          !str_contains($dump, 'secret.payload')
                                  && !str_contains($dump, 'MotDePasseEnClair')
                                  && !str_contains($dump, 'rt-abcdef')
                                  && !str_contains($dump, 'ak-123'));
ok('accessToken masqué mais signalé', str_contains((string) $diag['accessToken'], 'present'));
ok('password masqué',                 str_contains((string) $diag['password'], 'present'));
ok('apiKey masquée (motif « key »)',  str_contains((string) $diag['apiKey'], 'present'));
ok('LE champ décisif est conservé',   $diag['requiresPasswordChange'] === true);
ok('drapeaux de rôle conservés',      $diag['isDomainAdmin'] === true && $diag['isSysAdmin'] === false);
ok('champ non scalaire résumé',       $diag['nested'] === '(array)');
ok('null rendu lisible',              $diag['nullField'] === '(null)');
ok('réponse non-tableau tolérée',     (function () {
    $m = new ReflectionMethod(SmarterMailApi::class, 'describeAuthResponse');
    $m->setAccessible(true);
    return $m->invoke(null, null) === [];
})());

echo "\n=== 3. Token d'un AUTRE domaine (repli « username seul ») ===\n";
$a = api(['success' => true, 'code' => 200, 'data' => ['domainData' => ['name' => 'autre-client.com']]]);
$s = $a->domainScopeOf('tok-autre');
ok('domaine lu = autre-client.com',  $s['domain'] === 'autre-client.com');
ok('REJETÉ (pas de fuite inter-client)', scopeOk($s, 'virtu-ose.ca') === false);

echo "\n=== 4. Prudence : succès mais nom illisible → ACCEPTÉ ===\n";
foreach ([
    'domainData absent'   => ['success' => true, 'code' => 200, 'data' => []],
    'domainData vide'     => ['success' => true, 'code' => 200, 'data' => ['domainData' => []]],
    'nom vide'            => ['success' => true, 'code' => 200, 'data' => ['domainData' => ['name' => '']]],
    'nom non-chaine'      => ['success' => true, 'code' => 200, 'data' => ['domainData' => ['name' => 42]]],
    'data absent'         => ['success' => true, 'code' => 200],
] as $label => $resp) {
    $a = api($resp);
    $s = $a->domainScopeOf('tok-' . md5($label));
    ok("$label → domain = null",      $s['domain'] === null);
    ok("$label → ACCEPTÉ",            scopeOk($s, 'virtu-ose.ca') === true);
}

echo "\n=== 5. Clés alternatives du nom de domaine ===\n";
foreach (['name', 'domain', 'domainName'] as $i => $key) {
    $a = api(['success' => true, 'code' => 200, 'data' => ['domainData' => [$key => 'VIRTU-OSE.CA']]]);
    $s = $a->domainScopeOf('tok-key-' . $i);
    ok("clé « $key » lue et normalisée", $s['domain'] === 'virtu-ose.ca');
    ok("clé « $key » → ACCEPTÉ",         scopeOk($s, 'virtu-ose.ca') === true);
}

echo "\n=== 6. Panne réseau / serveur injoignable → REJETÉ (repli SA) ===\n";
foreach ([0 => 'réseau', 401 => 'token expiré', 500 => 'erreur serveur'] as $code => $label) {
    $a = api(['success' => false, 'code' => $code, 'error' => $label]);
    $s = $a->domainScopeOf('tok-err-' . $code);
    ok("HTTP $code ($label) → REJETÉ", scopeOk($s, 'virtu-ose.ca') === false);
}

echo "\n=== 7. Endpoint sondé + cache (coût API) ===\n";
$a = api(
    ['success' => true, 'code' => 200, 'data' => ['domainData' => ['name' => 'virtu-ose.ca']]],
    ['success' => false, 'code' => 500, 'error' => 'ne doit JAMAIS être consommé']
);
$first  = $a->domainScopeOf('tok-cache');
$second = $a->domainScopeOf('tok-cache');
ok('endpoint = api/v1/settings/domain/data', $a->endpoints[0] === 'api/v1/settings/domain/data');
ok('2e appel servi par le cache (1 appel HTTP)', $a->calls === 1);
ok('résultat identique',                     $first === $second);
$third = $a->domainScopeOf('tok-different');
ok('token différent → nouvel appel',         $a->calls === 2);
ok('cache cloisonné par token',              $third['ok'] === false);

echo "\n" . str_repeat('─', 58) . "\n";
printf("%d assertions — %d OK, %d ÉCHEC%s\n", $pass + $fail, $pass, $fail, $fail === 1 ? '' : 'S');
exit($fail === 0 ? 0 : 1);
