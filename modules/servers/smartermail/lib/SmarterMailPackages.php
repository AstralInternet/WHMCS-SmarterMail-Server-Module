<?php
/**
 * ============================================================================
 *  SmarterMailPackages.php — Forfaits : forme normalisée + resolver
 * ============================================================================
 *
 *  Base du gestionnaire de FORFAITS (packages) — objectif revente. Fournit une
 *  UNIQUE forme normalisée décrivant toute la config d'un produit SmarterMail,
 *  lue dans le FORFAIT (table mod_sm_packages) que le produit sélectionne.
 *
 *  ── LE PRODUIT NE PORTE QU'UN RÉGLAGE : SON FORFAIT (2.0.0) ─────────────────
 *
 *  WHMCS numérote les réglages d'un module par POSITION (le 1er déclaré est
 *  configoption1). Jusqu'en 1.x, 23 réglages « hérités » précédaient le menu
 *  « Plan », rangé en configoption24. En 2.0.0, ces 23 réglages disparaissent :
 *  « Plan » devient le seul réglage, donc configoption1, avec des valeurs
 *  « #<id> » — le « # » les distingue de l'ancien configoption1 (Go par tranche,
 *  un nombre nu). _sm_migratePlanSlot() recopie configoption24 → configoption1 ;
 *  tant qu'un produit n'est pas migré, _sm_planIdFromConfig() lit encore
 *  configoption24. Un produit SANS forfait n'est ni créé (CreateAccount refuse)
 *  ni refacturé (le hook laisse la facture intacte).
 *
 *  ── PRINCIPES DE SÛRETÉ ─────────────────────────────────────────────────────
 *
 *  • JAMAIS d'exception vers l'appelant : sans forfait lisible, _sm_resolvePackage()
 *    renvoie _sm_packageDefaults() marqués « _source = none ». Les appelants qui
 *    agissent (création, changement de produit, facture) testent _sm_hasPlan().
 *
 *  • VALEURS BRUTES pour les champs à PLANCHER DIVERGENT. Deux champs sont lus
 *    différemment selon le site d'appel :
 *       - gb_per_tier            : module `?? 10` vs hook `?: 10`
 *       - billing_threshold_days : module `max(1) … ?? 1` vs hook `max(0) … ?: 0`
 *    On renvoie la valeur BRUTE et CHAQUE site d'appel conserve son expression
 *    complète (défaut + max). Corollaire : ne JAMAIS unifier ces planchers ici.
 *
 *  ── PHP ─────────────────────────────────────────────────────────────────────
 *  Cible PHP 8.0+ (le module utilise str_contains/match). Pas d'enum (8.1) :
 *  constantes de classe + tableaux.
 */

if (!defined('WHMCS')) {
    die('Accès direct interdit.');
}

use WHMCS\Database\Capsule;

// Constantes SM_BILLING_MODELS / SM_OVERAGE_MODES (+ calcul de facturation).
require_once __DIR__ . '/SmarterMailProductSettings.php';

// Valeurs autorisées pour la politique DMARC suggérée (whitelist de lecture).
if (!defined('SM_DMARC_POLICIES')) {
    define('SM_DMARC_POLICIES', ['none', 'quarantine', 'reject']);
}

// Clé du choix « — Select a plan — » du menu « Plan » (2.0.2). JAMAIS '' : WHMCS ne
// conserve pas une clé vide dans un menu à options associatives — il la rend avec
// value="#1", si bien qu'un produit enregistré sans choix recevait en silence le
// forfait #1 (constaté sur WHMCS 9.0). « #0 » suit le format « #<id> » des autres
// options, que WHMCS rend tel quel, et se lit « aucun forfait » (id 0) partout.
if (!defined('SM_PLAN_NONE')) {
    define('SM_PLAN_NONE', '#0');
}


// ============================================================================
//  FORME NORMALISÉE — défauts ultimes (dernier repli si tout échoue)
// ============================================================================

/**
 * Forme normalisée « par défaut » — renvoyée quand le produit n'a AUCUN forfait
 * lisible (_source = 'none'). Les appelants qui agissent refusent ou s'abstiennent
 * (_sm_hasPlan) ; le reste (espace client, DNS) s'affiche avec ces valeurs, qui
 * n'offrent donc rien de facturable : ni EAS/MAPI, ni alias de domaine.
 *
 * @return array
 */
function _sm_packageDefaults(): array
{
    return [
        // ── Général / protocoles ──────────────────────────────────────────────
        'offer_eas'              => false,
        'offer_mapi'             => false,
        'price_eas'              => 0.0,
        'price_mapi'             => 0.0,
        'price_bundle'           => 0.0,
        'billing_threshold_days' => 0,      // BRUT — le site applique max(0)/max(1)
        'gb_per_tier'            => 10,      // BRUT
        'domain_path'            => 'C:\\SmarterMail\\Domains\\',
        'outbound_ip'            => 'default',
        'max_users'              => 0,
        'max_domain_aliases'     => 0,
        'delete_on_terminate'    => false,  // sans forfait : on garde les données
        // ── Mot de passe ──────────────────────────────────────────────────────
        'pwd_min_len'            => 8,
        'pwd_require_upper'      => true,
        'pwd_require_lower'      => false,  // aucune règle historique
        'pwd_require_digit'      => true,
        'pwd_require_special'    => true,
        // ── DNS ───────────────────────────────────────────────────────────────
        'spf_primary'            => '',
        'spf_secondary'          => '',
        'autodiscover_host'      => '',     // vide ⇒ serverhostname (au site)
        'srv_target'             => '',     // vide ⇒ serverhostname (au site)
        'dmarc_check'            => true,
        'dmarc_rua'              => '',
        'dmarc_policy'           => 'none',
        // ── Disque & facturation (sous-forme _sm_computeBaseCharge) ────────────
        'billing_model'          => 'tiers',
        'quota_gb'               => 0,
        'overage_mode'           => 'notify',
        'overage_price'          => 0.0,
        'notify_threshold_pct'   => 90,
        'per_mailbox_price'      => 0.0,
        'included_gb'            => 0,
        'included_mailboxes'     => 0,
        'max_mailbox_size_gb'    => 0,      // 0 = illimité (no-op)
        // ── Meta ──────────────────────────────────────────────────────────────
        '_source'                => 'none',
        '_package_id'            => null,
    ];
}


// ============================================================================
//  TABLES (auto-création, cache statique)
// ============================================================================

/**
 * Crée mod_sm_packages si absente. Cache statique : vérifié une fois par exécution.
 * Non bloquant : en cas d'échec, _sm_getPackage() renverra null → « sans forfait ».
 */
function _sm_ensurePackagesTable(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        if (!Capsule::schema()->hasTable('mod_sm_packages')) {
            Capsule::schema()->create('mod_sm_packages', function ($t) {
                $t->increments('id');
                $t->string('name', 191);
                $t->boolean('is_deleted')->default(0);   // soft-delete (forfait référencé)

                // Général / protocoles
                $t->boolean('offer_eas')->default(1);
                $t->boolean('offer_mapi')->default(1);
                $t->decimal('price_eas', 10, 2)->default(0);
                $t->decimal('price_mapi', 10, 2)->default(0);
                $t->decimal('price_bundle', 10, 2)->default(0);
                $t->integer('billing_threshold_days')->unsigned()->default(0);
                $t->integer('gb_per_tier')->unsigned()->default(10);
                // ⚠️ AUCUN backslash dans ce DEFAULT SQL : MySQL interprète « \ » comme
                // un échappement — un « \ » final échappe le guillemet fermant et casse le
                // CREATE TABLE (SQLSTATE 42000). La valeur réelle est TOUJOURS écrite par
                // _sm_savePackage() ; ce défaut de colonne n'est jamais la valeur effective
                // (le resolver lit la ligne enregistrée).
                $t->string('domain_path', 191)->default('');
                $t->string('outbound_ip', 64)->default('default');
                $t->integer('max_users')->unsigned()->default(0);
                $t->integer('max_domain_aliases')->unsigned()->default(0);
                // Suppression des données à la résiliation : activée par intention.
                $t->boolean('delete_on_terminate')->default(1);

                // Mot de passe
                $t->smallInteger('pwd_min_len')->unsigned()->default(8);
                $t->boolean('pwd_require_upper')->default(1);
                $t->boolean('pwd_require_lower')->default(0);
                $t->boolean('pwd_require_digit')->default(1);
                $t->boolean('pwd_require_special')->default(1);

                // DNS
                $t->string('spf_primary', 191)->default('');
                $t->string('spf_secondary', 191)->default('');
                $t->string('autodiscover_host', 191)->default('');
                $t->string('srv_target', 191)->default('');
                $t->boolean('dmarc_check')->default(1);
                $t->string('dmarc_rua', 191)->default('');
                $t->string('dmarc_policy', 20)->default('none');

                // Disque & facturation
                $t->string('billing_model', 20)->default('tiers');
                $t->integer('quota_gb')->unsigned()->default(0);
                $t->integer('max_mailbox_size_gb')->unsigned()->default(0);
                $t->string('overage_mode', 10)->default('notify');
                $t->decimal('overage_price', 10, 2)->default(0);
                $t->smallInteger('notify_threshold_pct')->unsigned()->default(90);
                $t->decimal('per_mailbox_price', 10, 2)->default(0);
                $t->integer('included_gb')->unsigned()->default(0);
                $t->integer('included_mailboxes')->unsigned()->default(0);

                $t->timestamp('created_at')->nullable();
                $t->timestamp('updated_at')->nullable();
            });
        }
    } catch (\Throwable $e) {
        logActivity('SmarterMail [packages] mod_sm_packages table creation failed: ' . $e->getMessage());
    }
}

/**
 * Crée mod_sm_settings (clé/valeur JSON) si absente — réglages GLOBAUX du
 * revendeur (nameservers, disponibilité EAS/MAPI, exemples de dé-branding).
 */
function _sm_ensureSettingsTable(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        if (!Capsule::schema()->hasTable('mod_sm_settings')) {
            Capsule::schema()->create('mod_sm_settings', function ($t) {
                $t->string('setting_key', 100)->primary();
                $t->longText('setting_value')->nullable();
            });
        }
    } catch (\Throwable $e) {
        logActivity('SmarterMail [packages] mod_sm_settings table creation failed: ' . $e->getMessage());
    }
}


// ============================================================================
//  RÉGLAGES GLOBAUX (clé/valeur JSON) — lecture/écriture tolérantes
// ============================================================================

/**
 * Lit un réglage global (JSON décodé). Repli sur $default en cas d'absence,
 * de JSON invalide ou d'erreur. Ne lève jamais.
 *
 * @param  string $key
 * @param  mixed  $default
 * @return mixed
 */
function _sm_getGlobalSetting(string $key, $default = null)
{
    // Cache statique par clé : la valeur décodée est mémorisée (enveloppée dans
    // ['v'=>…] pour distinguer « absent » d'une valeur false/null réellement stockée).
    // Évite une requête par appel — le resolver lit ce réglage à chaque résolution.
    static $cache = [];
    if (!array_key_exists($key, $cache)) {
        $cache[$key] = null;
        try {
            _sm_ensureSettingsTable();
            $val = Capsule::table('mod_sm_settings')->where('setting_key', $key)->value('setting_value');
            if ($val !== null) {
                $decoded = json_decode((string) $val, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $cache[$key] = ['v' => $decoded];
                }
            }
        } catch (\Throwable $e) {
            $cache[$key] = null;
        }
    }
    return is_array($cache[$key]) ? $cache[$key]['v'] : $default;
}

/**
 * Écrit (upsert) un réglage global en JSON.
 *
 * @param  string $key
 * @param  mixed  $value  Encodé en JSON.
 * @return bool
 */
function _sm_setGlobalSetting(string $key, $value): bool
{
    try {
        _sm_ensureSettingsTable();
        Capsule::table('mod_sm_settings')->updateOrInsert(
            ['setting_key' => $key],
            ['setting_value' => json_encode($value)]
        );
        return true;
    } catch (\Throwable $e) {
        logActivity('SmarterMail [packages] writing global setting "' . $key . '" failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Politique de mot de passe GLOBALE (déplacée hors des forfaits : UNE seule politique
 * pour tout le serveur). Lue depuis le réglage global 'password_policy' ; défauts =
 * politique standard (min 8, majuscule/chiffre/spécial requis, minuscule optionnelle,
 * identiques à _sm_packageDefaults()). Ne lève jamais.
 *
 * @return array ['pwd_min_len'=>int, 'pwd_require_upper'=>bool, 'pwd_require_lower'=>bool,
 *                'pwd_require_digit'=>bool, 'pwd_require_special'=>bool]
 */
function _sm_globalPasswordPolicy(): array
{
    $def = [
        'pwd_min_len'         => 8,
        'pwd_require_upper'   => true,
        'pwd_require_lower'   => false,
        'pwd_require_digit'   => true,
        'pwd_require_special' => true,
    ];
    $stored = _sm_getGlobalSetting('password_policy', null);
    if (!is_array($stored)) {
        return $def;
    }
    return [
        'pwd_min_len'         => max(1, (int) ($stored['pwd_min_len'] ?? $def['pwd_min_len'])),
        'pwd_require_upper'   => (bool) ($stored['pwd_require_upper']   ?? $def['pwd_require_upper']),
        'pwd_require_lower'   => (bool) ($stored['pwd_require_lower']   ?? $def['pwd_require_lower']),
        'pwd_require_digit'   => (bool) ($stored['pwd_require_digit']   ?? $def['pwd_require_digit']),
        'pwd_require_special' => (bool) ($stored['pwd_require_special'] ?? $def['pwd_require_special']),
    ];
}


// ============================================================================
//  LECTURE d'un forfait (mod_sm_packages) → forme normalisée
// ============================================================================

/**
 * Charge et normalise un forfait par id. Cache statique par id. Renvoie null si
 * id invalide, forfait absent/supprimé, ou erreur (→ « sans forfait »).
 *
 * @param  int $id
 * @return array|null
 */
function _sm_getPackage(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    static $cache = [];
    if (array_key_exists($id, $cache)) {
        return $cache[$id];
    }

    try {
        _sm_ensurePackagesTable();
        $row = Capsule::table('mod_sm_packages')
            ->where('id', $id)
            ->where('is_deleted', 0)
            ->first();

        if (!$row) {
            return $cache[$id] = null;
        }

        $model  = (string) ($row->billing_model ?? 'tiers');
        $mode   = (string) ($row->overage_mode ?? 'notify');
        $policy = (string) ($row->dmarc_policy ?? 'none');
        // Disponibilité EAS/MAPI globale (défaut true) — masque l'offre partout si
        // le serveur ne propose pas EAS/MAPI.
        $easMapiOk = (bool) _sm_getGlobalSetting('eas_mapi_available', true);

        return $cache[$id] = [
            'offer_eas'              => ((bool) $row->offer_eas) && $easMapiOk,
            'offer_mapi'             => ((bool) $row->offer_mapi) && $easMapiOk,
            'price_eas'              => max(0.0, (float) $row->price_eas),
            'price_mapi'             => max(0.0, (float) $row->price_mapi),
            'price_bundle'           => max(0.0, (float) $row->price_bundle),
            'billing_threshold_days' => max(0, (int) $row->billing_threshold_days),
            'gb_per_tier'            => max(0, (int) $row->gb_per_tier),
            'domain_path'            => (string) $row->domain_path,
            'outbound_ip'            => (string) $row->outbound_ip,
            'max_users'              => max(0, (int) $row->max_users),
            'max_domain_aliases'     => max(0, (int) $row->max_domain_aliases),
            'delete_on_terminate'    => (bool) $row->delete_on_terminate,
            'pwd_min_len'            => max(0, (int) $row->pwd_min_len),
            'pwd_require_upper'      => (bool) $row->pwd_require_upper,
            'pwd_require_lower'      => (bool) $row->pwd_require_lower,
            'pwd_require_digit'      => (bool) $row->pwd_require_digit,
            'pwd_require_special'    => (bool) $row->pwd_require_special,
            'spf_primary'            => trim((string) $row->spf_primary),
            'spf_secondary'          => trim((string) $row->spf_secondary),
            'autodiscover_host'      => strtolower(trim((string) $row->autodiscover_host)),
            'srv_target'             => strtolower(trim((string) $row->srv_target)),
            'dmarc_check'            => (bool) $row->dmarc_check,
            'dmarc_rua'              => trim((string) $row->dmarc_rua),
            'dmarc_policy'           => in_array($policy, SM_DMARC_POLICIES, true) ? $policy : 'none',
            'billing_model'          => in_array($model, SM_BILLING_MODELS, true) ? $model : 'tiers',
            'quota_gb'               => max(0, (int) $row->quota_gb),
            'overage_mode'           => in_array($mode, SM_OVERAGE_MODES, true) ? $mode : 'notify',
            'overage_price'          => max(0.0, (float) $row->overage_price),
            'notify_threshold_pct'   => min(100, max(1, (int) $row->notify_threshold_pct)),
            'per_mailbox_price'      => max(0.0, (float) $row->per_mailbox_price),
            'included_gb'            => max(0, (int) $row->included_gb),
            'included_mailboxes'     => max(0, (int) $row->included_mailboxes),
            'max_mailbox_size_gb'    => max(0, (int) $row->max_mailbox_size_gb),
            '_source'                => 'package',
            '_package_id'            => $id,
        ];
    } catch (\Throwable $e) {
        logActivity('SmarterMail [packages] reading plan #' . $id . ' failed: ' . $e->getMessage());
        return $cache[$id] = null;
    }
}


// ============================================================================
//  RESOLVER (point d'entrée unique) + adaptateurs de contexte
// ============================================================================

/**
 * Extrait un id de forfait d'une valeur brute. Tolère l'id nu ("3", configoption24
 * en 1.x), la clé du menu 2.0 ("#3") et un libellé ("#3 — Argent").
 *
 * @param  string $raw
 * @return int    0 si aucun.
 */
function _sm_parsePackageId(string $raw): int
{
    $raw = trim($raw);
    if ($raw === '') {
        return 0;
    }
    if (preg_match('/^#?(\d+)/', $raw, $m)) {
        return (int) $m[1];
    }
    return 0;
}

/**
 * Id du forfait choisi par un produit, depuis ses configoptions brutes :
 *
 *   configoption1 = « #<id> »  → ce forfait (menu « Plan », 2.0.0) ;
 *   configoption1 = « #0 »     → aucun forfait (choix « — Select a plan — », 2.0.2) ;
 *   configoption1 = ''         → aucun forfait (produit jamais enregistré, ou
 *                                choix vide d'avant 2.0.2) ;
 *   autre (nombre nu)          → produit 1.x pas encore migré : configoption1 est
 *                                encore l'ancien « Go par tranche » et le forfait
 *                                est en configoption24 (voir _sm_migratePlanSlot).
 *
 * @param  array $co ['configoption1' => ?string, 'configoption24' => ?string]
 * @return int   0 si aucun.
 */
function _sm_planIdFromConfig(array $co): int
{
    $slot1 = trim((string) ($co['configoption1'] ?? ''));
    if ($slot1 === '') {
        return 0;
    }
    if ($slot1[0] === '#') {
        return _sm_parsePackageId($slot1);
    }
    return _sm_parsePackageId((string) ($co['configoption24'] ?? ''));
}

/**
 * Vrai si la config résolue vient d'un forfait, faux pour les défauts « sans
 * forfait ». À tester avant toute action qui en dépend (création, changement de
 * produit, facture).
 *
 * @param  array $pkg  Sortie de _sm_resolvePackage() / des adaptateurs.
 * @return bool
 */
function _sm_hasPlan(array $pkg): bool
{
    return ($pkg['_source'] ?? '') === 'package';
}

/**
 * Chemin de stockage d'un domaine sur le serveur SmarterMail : le « Domains
 * path » du forfait suivi du nom de domaine.
 *
 * Le chemin vit sur le serveur SMARTERMAIL, pas sur celui de WHMCS : on ne peut
 * pas se fier à DIRECTORY_SEPARATOR. Le séparateur se déduit donc du chemin
 * saisi : un chemin Linux absolu commence par « / » (ex.
 * /var/lib/smartermail/domains/) ; tout le reste — lettre de lecteur, partage
 * UNC « \\serveur\… » — est traité en Windows. Les forfaits Windows existants
 * donnent exactement le même résultat qu'avant (« \ » final retiré, puis
 * « \domaine »).
 *
 * @param  string $base    Domains path du forfait (avec ou sans séparateur final)
 * @param  string $domain  Nom du domaine (ex. example.com)
 * @return string          Ex. C:\SmarterMail\Domains\example.com
 *                         ou  /var/lib/smartermail/domains/example.com
 */
function _sm_domainStoragePath(string $base, string $domain): string
{
    $base = trim($base);
    $sep  = str_starts_with($base, '/') ? '/' : '\\';
    return rtrim($base, '/\\') . $sep . $domain;
}

/**
 * POINT D'ENTRÉE. Résout la config normalisée d'un produit depuis ses
 * configoptions. Ne lève JAMAIS : le forfait choisi, sinon _sm_packageDefaults()
 * (« _source = none »).
 *
 * @param  array $co   ['configoption1' => ?string, 'configoption24' => ?string]
 * @param  array $ctx  ['pid'=>int, 'serverhostname'=>string]
 * @return array       Forme normalisée.
 */
function _sm_resolvePackage(array $co, array $ctx = []): array
{
    static $logged = [];
    $resolved = null;
    try {
        $pkgId = _sm_planIdFromConfig($co);
        if ($pkgId > 0) {
            $resolved = _sm_getPackage($pkgId);
            // Forfait référencé mais absent/supprimé : une fois par requête et par produit.
            $key = $pkgId . '/' . (int) ($ctx['pid'] ?? 0);
            if ($resolved === null && !isset($logged[$key])) {
                $logged[$key] = true;
                logActivity('SmarterMail [packages] plan #' . $pkgId . ' selected by product #'
                    . (int) ($ctx['pid'] ?? 0) . ' was not found → the product has no usable plan.');
            }
        }
    } catch (\Throwable $e) {
        logActivity('SmarterMail [packages] resolve EXCEPTION: ' . $e->getMessage());
        $resolved = null;
    }
    if ($resolved === null) {
        $resolved = _sm_packageDefaults();
    }
    // Politique de mot de passe = GLOBALE (déplacée hors des forfaits) : on la superpose
    // à la forme résolue quelle que soit sa source. Ainsi tous les consommateurs
    // ($pkg['pwd_*']) restent inchangés, seule la SOURCE change.
    return array_merge($resolved, _sm_globalPasswordPolicy());
}

/**
 * Adaptateur — contexte MODULE : $params (fusionnés par service) fournis par WHMCS
 * aux fonctions du module serveur.
 *
 * @param  array $params
 * @return array
 */
function _sm_packageFromParams(array $params): array
{
    $co = [
        'configoption1'  => $params['configoption1'] ?? null,
        'configoption24' => $params['configoption24'] ?? null,  // produit pas encore migré
    ];
    $ctx = [
        'pid'            => (int) ($params['pid'] ?? 0),
        'serverhostname' => (string) ($params['serverhostname'] ?? ''),
    ];
    return _sm_resolvePackage($co, $ctx);
}

/**
 * Adaptateur — contexte HOOK : ligne $service issue d'une jointure tblproducts
 * (le hook InvoiceCreation lit $service->configoptionN, pas $params). Le SELECT
 * du hook doit exposer configoption1 + configoption24 + packageid + serverhostname.
 *
 * @param  object $row
 * @return array
 */
function _sm_packageFromServiceRow(object $row): array
{
    $co = [
        'configoption1'  => $row->configoption1 ?? null,
        'configoption24' => $row->configoption24 ?? null,  // produit pas encore migré
    ];
    $ctx = [
        'pid'            => (int) ($row->packageid ?? 0),
        'serverhostname' => (string) ($row->serverhostname ?? ''),
    ];
    return _sm_resolvePackage($co, $ctx);
}

/**
 * Nombre de produits SmarterMail qui choisissent chaque forfait : [id => n].
 *
 * @return array<int,int>|null  null si la lecture échoue (l'appelant décide).
 */
function _sm_productPlanTally(): ?array
{
    try {
        $tally = [];
        $prods = Capsule::table('tblproducts')
            ->where('servertype', 'smartermail')
            ->get(['configoption1', 'configoption24']);
        foreach ($prods as $pr) {
            $id = _sm_planIdFromConfig([
                'configoption1'  => $pr->configoption1 ?? null,
                'configoption24' => $pr->configoption24 ?? null,
            ]);
            if ($id > 0) {
                $tally[$id] = ($tally[$id] ?? 0) + 1;
            }
        }
        return $tally;
    } catch (\Throwable $e) {
        logActivity('SmarterMail [packages] counting products per plan failed: ' . $e->getMessage());
        return null;
    }
}


// ============================================================================
//  MIGRATION 2.0.0 — le menu « Plan » passe de configoption24 à configoption1
// ============================================================================

/**
 * Recopie le forfait de chaque produit SmarterMail de configoption24 vers
 * configoption1, au format « #<id> » (clé du menu « Plan »), pour que la page
 * produit l'affiche sélectionné.
 *
 * Idempotente, sans drapeau : un produit dont configoption1 vaut déjà « #… » ou
 * '' (aucun forfait choisi) n'est jamais touché, ni un produit sans forfait en
 * configoption24. Rien ne dépend de son succès : tant qu'un produit n'est pas
 * migré, _sm_planIdFromConfig() lit configoption24. configoption24 reste intact.
 *
 * Appelée par la page addon (la première page après une mise à jour en un clic),
 * par le menu « Plan » de la page produit et par le cron quotidien.
 */
function _sm_migratePlanSlot(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $rows = Capsule::table('tblproducts')
            ->where('servertype', 'smartermail')
            ->get(['id', 'configoption1', 'configoption24']);
        foreach ($rows as $r) {
            $slot1 = trim((string) ($r->configoption1 ?? ''));
            if ($slot1 === '' || $slot1[0] === '#') {
                continue;  // déjà au format 2.0 (ou « aucun forfait » choisi)
            }
            $pkgId = _sm_parsePackageId((string) ($r->configoption24 ?? ''));
            if ($pkgId <= 0) {
                continue;  // produit 1.x sans forfait : rien à reporter
            }
            Capsule::table('tblproducts')
                ->where('id', (int) $r->id)
                ->update(['configoption1' => '#' . $pkgId]);
            logActivity(sprintf(
                'SmarterMail [plans] Product #%d: plan #%d moved to the "Plan" setting '
                . '(configoption1, previously "%s").',
                (int) $r->id, $pkgId, $slot1
            ));
        }
    } catch (\Throwable $e) {
        logActivity('SmarterMail [plans] moving the plan to configoption1 failed: ' . $e->getMessage());
    }
}


// ============================================================================
//  DROPDOWN WHMCS (configoption1) — choix de forfait
// ============================================================================

/**
 * Choix du menu « Plan » (seul réglage du produit, donc configoption1) :
 *   [SM_PLAN_NONE => '— Select a plan —', '#<id>' => '#<id> — <nom>', …]
 *
 * Le choix « aucun forfait » a la clé « #0 » (SM_PLAN_NONE), pas '' : WHMCS rend une
 * clé vide avec value="#1" (voir SM_PLAN_NONE).
 *
 * Clé « #<id> » STABLE (WHMCS stocke la clé) → survit au renommage d'un forfait,
 * insensible aux virgules dans les noms, et distincte de l'ancien configoption1
 * (un nombre nu). En cas d'absence de table / d'erreur, seul le choix vide est
 * renvoyé → la page produit ne casse jamais.
 *
 * @return array<string,string>
 */
function _sm_configOptionPackageChoices(): array
{
    // La page produit doit afficher le forfait déjà choisi en 1.x.
    _sm_migratePlanSlot();

    $choices = [SM_PLAN_NONE => '— Select a plan —'];
    try {
        _sm_ensurePackagesTable();
        $rows = Capsule::table('mod_sm_packages')
            ->where('is_deleted', 0)
            ->orderBy('name')
            ->get(['id', 'name']);
        foreach ($rows as $r) {
            $choices['#' . $r->id] = '#' . $r->id . ' — ' . $r->name;
        }
    } catch (\Throwable $e) {
        // Table absente / erreur → uniquement le choix vide (aucune casse).
    }
    return $choices;
}


// ============================================================================
//  CRUD forfaits (utilisé par la page addon d'administration)
// ============================================================================

/**
 * Liste les forfaits actifs (non soft-supprimés), triés par nom. Lignes brutes.
 *
 * @return array<int,object>
 */
function _sm_listPackages(): array
{
    try {
        _sm_ensurePackagesTable();
        return Capsule::table('mod_sm_packages')
            ->where('is_deleted', 0)
            ->orderBy('name')
            ->get()
            ->all();
    } catch (\Throwable $e) {
        return [];
    }
}

/**
 * Écrit (insert si $id vide, sinon update) un forfait depuis les données brutes
 * du formulaire addon. Valide/borne toutes les valeurs. Le « type de forfait »
 * (projection UI) est reprojeté sur overage_mode ; billing_model reste 'tiers'.
 *
 * @param  int|null $id    null/0 = création ; >0 = mise à jour.
 * @param  array    $data  Données brutes du formulaire ($_POST).
 * @return int             Id du forfait (>0) ou 0 en cas d'échec (nom manquant / erreur).
 */
function _sm_savePackage(?int $id, array $data): int
{
    $name = trim((string) ($data['name'] ?? ''));
    if ($name === '') {
        return 0; // nom obligatoire
    }

    // Type de facturation → (billing_model, overage_mode). Les DEUX bloquent le disque au
    // quota côté SmarterMail (overage_mode='block' → _sm_quotaMaxSizeBytes pousse maxSize) :
    //   • 'fixe'  : prix fixe du produit (flat) + disque bloqué au quota.
    //   • 'usage' : facturation à l'usage (tiers × prix WHMCS), plafonnée par le disque
    //               bloqué (l'usage ne peut dépasser le quota → jamais facturé au-delà).
    $planType     = (string) ($data['plan_type'] ?? 'usage');
    $billingModel = ($planType === 'fixe') ? 'flat' : 'tiers';
    $overageMode  = 'block';

    $dmarcPolicy = (string) ($data['dmarc_policy'] ?? 'none');

    $row = [
        'name'                   => mb_substr($name, 0, 190),
        // Général / protocoles
        'offer_eas'              => !empty($data['offer_eas']) ? 1 : 0,
        'offer_mapi'             => !empty($data['offer_mapi']) ? 1 : 0,
        'price_eas'              => max(0.0, (float) ($data['price_eas'] ?? 0)),
        'price_mapi'             => max(0.0, (float) ($data['price_mapi'] ?? 0)),
        'price_bundle'           => max(0.0, (float) ($data['price_bundle'] ?? 0)),
        'billing_threshold_days' => max(0, (int) ($data['billing_threshold_days'] ?? 0)),
        'gb_per_tier'            => max(1, (int) ($data['gb_per_tier'] ?? 10)),
        'domain_path'            => mb_substr(trim((string) ($data['domain_path'] ?? 'C:\\SmarterMail\\Domains\\')), 0, 190),
        'outbound_ip'            => mb_substr(trim((string) ($data['outbound_ip'] ?? 'default')), 0, 63),
        'max_users'              => max(0, (int) ($data['max_users'] ?? 0)),
        'max_domain_aliases'     => max(0, (int) ($data['max_domain_aliases'] ?? 0)),
        'delete_on_terminate'    => !empty($data['delete_on_terminate']) ? 1 : 0,
        // Mot de passe
        'pwd_min_len'            => max(1, (int) ($data['pwd_min_len'] ?? 8)),
        'pwd_require_upper'      => !empty($data['pwd_require_upper']) ? 1 : 0,
        'pwd_require_lower'      => !empty($data['pwd_require_lower']) ? 1 : 0,
        'pwd_require_digit'      => !empty($data['pwd_require_digit']) ? 1 : 0,
        'pwd_require_special'    => !empty($data['pwd_require_special']) ? 1 : 0,
        // DNS
        'spf_primary'            => mb_substr(trim((string) ($data['spf_primary'] ?? '')), 0, 190),
        'spf_secondary'          => mb_substr(trim((string) ($data['spf_secondary'] ?? '')), 0, 190),
        'autodiscover_host'      => mb_substr(strtolower(trim((string) ($data['autodiscover_host'] ?? ''))), 0, 190),
        'srv_target'             => mb_substr(strtolower(trim((string) ($data['srv_target'] ?? ''))), 0, 190),
        'dmarc_check'            => !empty($data['dmarc_check']) ? 1 : 0,
        'dmarc_rua'              => mb_substr(trim((string) ($data['dmarc_rua'] ?? '')), 0, 190),
        'dmarc_policy'           => in_array($dmarcPolicy, SM_DMARC_POLICIES, true) ? $dmarcPolicy : 'none',
        // Disque & facturation
        'billing_model'          => $billingModel,
        'quota_gb'               => max(0, (int) ($data['quota_gb'] ?? 0)),
        'max_mailbox_size_gb'    => max(0, (int) ($data['max_mailbox_size_gb'] ?? 0)),
        'overage_mode'           => $overageMode,
        'overage_price'          => max(0.0, (float) ($data['overage_price'] ?? 0)),
        'notify_threshold_pct'   => min(100, max(1, (int) ($data['notify_threshold_pct'] ?? 90))),
    ];

    try {
        _sm_ensurePackagesTable();
        $now = date('Y-m-d H:i:s');
        if ($id && $id > 0) {
            $row['updated_at'] = $now;
            Capsule::table('mod_sm_packages')->where('id', $id)->update($row);
            return $id;
        }
        $row['is_deleted'] = 0;
        $row['created_at'] = $now;
        $row['updated_at'] = $now;
        return (int) Capsule::table('mod_sm_packages')->insertGetId($row);
    } catch (\Throwable $e) {
        logActivity('SmarterMail [packages] saving plan failed: ' . $e->getMessage());
        return 0;
    }
}

/**
 * Soft-delete d'un forfait (is_deleted=1). REFUSÉ tant qu'un produit le choisit :
 * sans forfait, ses services ne seraient plus ni créés ni refacturés. Refusé aussi
 * si ce décompte est illisible (on ne supprime pas à l'aveugle).
 *
 * @param  int $id
 * @return bool
 */
function _sm_deletePackage(int $id): bool
{
    if ($id <= 0) {
        return false;
    }
    $tally = _sm_productPlanTally();
    if ($tally === null || ($tally[$id] ?? 0) > 0) {
        logActivity('SmarterMail [packages] plan #' . $id . ' not deleted: '
            . ($tally === null ? 'could not check which products use it.'
                : 'used by ' . $tally[$id] . ' product(s).'));
        return false;
    }
    try {
        _sm_ensurePackagesTable();
        Capsule::table('mod_sm_packages')->where('id', $id)->update([
            'is_deleted' => 1,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        return true;
    } catch (\Throwable $e) {
        logActivity('SmarterMail [packages] deleting plan #' . $id . ' failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Nameservers par défaut (valeurs historiques Astral) — repli quand aucun réglage
 * global 'provider_nameservers' n'est défini. Un revendeur les surcharge via la
 * page addon (Réglages globaux). N'affecte QUE l'onglet pré-sélectionné du guide
 * DNS (aucune conséquence fonctionnelle).
 *
 * @return array<string,string[]>
 */
function _sm_defaultNameservers(): array
{
    return [
        'cpanel'      => [
            'ns3.astralinternet.com', 'ns4.astralinternet.com',
            'ns3.hosting-management.com', 'ns4.hosting-management.com',
        ],
        'plesk'       => ['ns20.astralinternet.com', 'ns21.astralinternet.com'],
        'clientspace' => ['zone1.astralinternet.com', 'zone2.astralinternet.com', 'zone3.astralinternet.com'],
    ];
}
