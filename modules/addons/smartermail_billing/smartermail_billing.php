<?php
/**
 * ============================================================================
 *  smartermail_billing — Addon WHMCS : Gestionnaire de FORFAITS SmarterMail
 * ============================================================================
 *
 *  Interface d'administration moderne (en-tête + onglets de vue, éditeur en
 *  ACCORDÉON, cartes arrondies) pour :
 *    • créer / modifier / supprimer des FORFAITS réutilisables (mod_sm_packages) ;
 *    • éditer les RÉGLAGES GLOBAUX du revendeur (mod_sm_settings) ;
 *    • conserver l'édition « héritée » par produit (mod_sm_product_settings).
 *
 *  Un produit référence un forfait via l'option de configuration « Forfait »
 *  (configoption24). Sans forfait, il conserve son comportement historique.
 *
 *  Présentation : styles scopés `.smx-*` + Inter (CDN) + FontAwesome (fourni par
 *  WHMCS). Accordéon piloté par un petit JS vanilla (smxToggle / smxAll).
 *  Cette page N'ÉCRIT QUE dans les tables du module (jamais les tables WHMCS cœur).
 */

if (!defined('WHMCS')) {
    die('Accès direct interdit.');
}

use WHMCS\Database\Capsule;

// Bibliothèques partagées avec le module serveur (helpers + constantes).
require_once __DIR__ . '/../../servers/smartermail/lib/SmarterMailProductSettings.php';
require_once __DIR__ . '/../../servers/smartermail/lib/SmarterMailPackages.php';
// Licence du module : badge d'en-tête + onglet d'activation. Purement
// informatif — aucune fonctionnalité de cette page n'en dépend.
require_once __DIR__ . '/../../servers/smartermail/lib/SmarterMailActivation.php';
// Mise à jour en un clic (onglet Licence), déclenchée par un administrateur.
require_once __DIR__ . '/../../servers/smartermail/lib/SmarterMailUpdater.php';


/**
 * Métadonnées de l'addon (liste des modules complémentaires).
 */
function smartermail_billing_config()
{
    return [
        'name'        => 'SmarterMail — Plans',
        'description' => 'Creates and manages SmarterMail plans (protocols, password, DNS, '
            . 'disk & billing) in a modern interface, plus the global settings '
            . 'and the per-product billing settings (legacy).',
        'version'     => '2.2',
        'author'      => 'Astral Internet',
        'fields'      => [],
    ];
}

/**
 * Activation : s'assurer que les tables du module existent.
 */
function smartermail_billing_activate()
{
    try {
        _sm_ensureProductSettingsTable();
        _sm_ensurePackagesTable();
        _sm_ensureSettingsTable();
        return ['status' => 'success', 'description' => 'Module activated — tables ready (plans, global settings, product settings).'];
    } catch (\Throwable $e) {
        return ['status' => 'error', 'description' => 'Activation error: ' . $e->getMessage()];
    }
}

/**
 * Désactivation : on NE supprime AUCUNE table (préservation des données).
 */
function smartermail_billing_deactivate()
{
    return ['status' => 'success', 'description' => 'Module deactivated — the data (plans, settings) is kept.'];
}


// ============================================================================
//  ASSETS (styles + JS accordéon) — injectés une fois par page
// ============================================================================

function _sm_billing_assets(): string
{
    return <<<'HTML'
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
.smx,.smx *{box-sizing:border-box;}
.smx{max-width:920px;margin:0 auto;font-family:'Inter',system-ui,-apple-system,'Segoe UI',sans-serif;color:#0f172a;padding:8px 0 40px;}
.smx a{text-decoration:none;}
.smx-head{display:flex;align-items:center;gap:12px;margin-bottom:16px;}
.smx-logo{width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#2563eb,#1e40af);display:flex;align-items:center;justify-content:center;color:#fff;font-size:18px;box-shadow:0 4px 12px rgba(37,99,235,.28);}
.smx-eyebrow{font-size:12px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:#64748b;}
.smx-title{font-size:22px;font-weight:700;line-height:1.1;color:#0f172a;}
.smx-tabs{display:flex;gap:4px;border-bottom:1px solid #dbe2ec;margin-bottom:20px;flex-wrap:wrap;}
.smx-tab{padding:10px 16px;font-size:14px;font-weight:500;color:#64748b;}
.smx-tab:hover{color:#2563eb;}
.smx-tab.active{color:#2563eb;font-weight:600;border-bottom:2px solid #2563eb;margin-bottom:-1px;}
.smx-back{display:inline-flex;align-items:center;gap:7px;font-size:13px;font-weight:500;color:#475569;margin-bottom:16px;}
.smx-back:hover{color:#2563eb;}
.smx-card{background:#fff;border:1px solid #e2e8f0;border-radius:18px;box-shadow:0 1px 3px rgba(15,23,42,.06),0 12px 32px -18px rgba(15,23,42,.22);overflow:hidden;margin-bottom:16px;}
.smx-card-head{padding:24px 26px;border-bottom:1px solid #eef2f7;background:linear-gradient(180deg,#fbfcfe,#fff);}
.smx-card-body{padding:22px 26px;}
.smx-chip{font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#2563eb;background:#eff4ff;padding:4px 9px;border-radius:6px;}
.smx-acc-body-outer{padding:20px 26px;background:#f8fafc;}
.smx-acc{border:1px solid #e2e8f0;border-radius:14px;background:#fff;margin-bottom:14px;overflow:hidden;}
.smx-acc-head{display:flex;align-items:center;gap:14px;padding:18px 20px;cursor:pointer;user-select:none;}
.smx-acc-icon{width:38px;height:38px;flex:0 0 38px;border-radius:10px;background:#eff4ff;color:#2563eb;display:flex;align-items:center;justify-content:center;font-size:16px;}
.smx-acc-title{font-size:15px;font-weight:700;color:#0f172a;}
.smx-acc-sub{font-size:12.5px;color:#64748b;margin-top:1px;}
.smx-acc-chev{color:#94a3b8;font-size:14px;transition:transform .2s ease;}
.smx-acc-body{padding:8px 20px 22px;border-top:1px solid #eef2f7;}
.smx-fg{margin-bottom:16px;}
.smx-lbl{display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:6px;}
.smx-unit{font-weight:400;color:#94a3b8;font-size:11.5px;}
.smx-inp{width:100%;padding:9px 12px;border:1px solid #d0d7e2;border-radius:9px;font-size:14px;color:#0f172a;background:#fff;outline:none;}
.smx-inp:focus{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.15);}
textarea.smx-inp{resize:vertical;min-height:70px;}
.smx-hint{margin:6px 0 0;font-size:12px;color:#64748b;line-height:1.4;}
.smx-name{width:100%;max-width:420px;padding:11px 14px;border:1px solid #d0d7e2;border-radius:10px;font-size:15px;font-weight:500;color:#0f172a;outline:none;}
.smx-name:focus{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.15);}
.smx-chk{display:flex;align-items:center;gap:11px;padding:12px 14px;border:1px solid #e2e8f0;border-radius:11px;background:#f8fafc;cursor:pointer;font-size:14px;}
.smx-chk input{width:18px;height:18px;accent-color:#2563eb;flex:0 0 18px;}
.smx-chk.danger{border-color:#fee2e2;background:#fef5f5;}
.smx-chk.danger input{accent-color:#dc2626;}
.smx-g2{display:grid;grid-template-columns:1fr 1fr;gap:16px;}
.smx-g3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;}
.smx-g21{display:grid;grid-template-columns:2fr 1fr;gap:16px;}
.smx-stack{display:flex;flex-direction:column;gap:10px;}
.smx-money{display:flex;align-items:stretch;border:1px solid #d0d7e2;border-radius:9px;overflow:hidden;background:#fff;}
.smx-money:focus-within{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.15);}
.smx-money-adorn{display:flex;align-items:center;padding:0 11px;background:#f1f5f9;color:#64748b;font-size:14px;font-weight:600;border-right:1px solid #e2e8f0;}
.smx-money input{flex:1;min-width:0;padding:9px 12px;border:none;font-size:14px;color:#0f172a;outline:none;background:transparent;}
.smx-actionbar{position:sticky;bottom:0;display:flex;align-items:center;gap:12px;padding:16px 26px;background:rgba(255,255,255,.92);backdrop-filter:blur(8px);border-top:1px solid #e2e8f0;}
.smx-btn{display:inline-flex;align-items:center;gap:8px;padding:11px 22px;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer;border:1px solid transparent;line-height:1.2;}
.smx-btn.sm{padding:8px 14px;font-size:13px;}
.smx-btn-primary{background:#2563eb;color:#fff;box-shadow:0 4px 12px rgba(37,99,235,.28);}
.smx-btn-primary:hover{background:#1d4ed8;color:#fff;}
.smx-btn-ghost{background:#fff;color:#475569;border-color:#d0d7e2;}
.smx-btn-ghost:hover{background:#f8fafc;color:#334155;}
.smx-btn-danger{background:#fff;color:#dc2626;border-color:#fecaca;}
.smx-btn-danger:hover{background:#fef2f2;color:#b91c1c;}
.smx-toollink{font-size:12.5px;font-weight:600;color:#2563eb;cursor:pointer;}
.smx-toollink.mut{color:#64748b;}
.smx-lead{font-size:14px;color:#475569;line-height:1.5;margin:0 0 16px;}
.smx-table{width:100%;border-collapse:collapse;font-size:14px;}
.smx-table th{text-align:left;font-size:11.5px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:#94a3b8;padding:0 14px 10px;border-bottom:1px solid #eef2f7;}
.smx-table td{padding:14px;border-bottom:1px solid #f1f5f9;vertical-align:middle;}
.smx-table tr:last-child td{border-bottom:none;}
.smx-pill{display:inline-block;font-size:12px;font-weight:600;padding:3px 10px;border-radius:20px;background:#eff4ff;color:#2563eb;}
.smx-pill.mut{background:#f1f5f9;color:#94a3b8;}
.smx-tag{display:inline-block;font-size:12px;font-weight:500;color:#475569;background:#f1f5f9;padding:3px 9px;border-radius:6px;}
.smx-alert{border-radius:12px;padding:13px 16px;font-size:14px;margin-bottom:16px;border:1px solid transparent;}
.smx-empty{text-align:center;padding:40px 20px;color:#64748b;}
.smx-sub{font-size:12.5px;color:#94a3b8;font-weight:400;}
.smx-head-right{margin-left:auto;}
.smx-badge{display:inline-flex;align-items:center;gap:7px;font-size:12.5px;font-weight:600;padding:7px 13px;border-radius:20px;border:1px solid transparent;white-space:nowrap;}
.smx-badge-ok{color:#065f46;background:#ecfdf5;border-color:#a7f3d0;}
.smx-badge-ok:hover{color:#065f46;background:#d9f7ec;}
.smx-badge-warn{color:#92400e;background:#fffbeb;border-color:#fde68a;}
.smx-badge-warn:hover{color:#92400e;background:#fff5db;}
.smx-badge-mute{color:#475569;background:#f1f5f9;border-color:#e2e8f0;}
.smx-badge-mute:hover{color:#334155;background:#e9eff5;}
.smx-kv{display:grid;grid-template-columns:auto 1fr;gap:10px 18px;font-size:14px;align-items:baseline;}
.smx-kv dt{color:#64748b;font-size:12.5px;font-weight:600;}
.smx-kv dd{margin:0;color:#0f172a;font-weight:500;}
.smx-key{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.04em;}
.smx [hidden]{display:none!important;}
.smx-upd-cta{display:flex;align-items:center;gap:16px;margin-top:20px;padding:16px 18px;border:1px solid #bfdbfe;border-radius:14px;background:linear-gradient(180deg,#f5f9ff,#eef4ff);}
.smx-upd-cta-txt{flex:1;font-size:14px;color:#1e3a8a;line-height:1.45;}
.smx-upd-cta-txt strong{display:block;font-size:15px;color:#1e40af;}
.smx-modal{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(15,23,42,.55);backdrop-filter:blur(3px);}
.smx-modal-box{width:100%;max-width:520px;background:#fff;border-radius:18px;box-shadow:0 24px 64px -12px rgba(15,23,42,.45);overflow:hidden;animation:smxPop .16s ease-out;}
@keyframes smxPop{from{opacity:0;transform:translateY(8px) scale(.98);}to{opacity:1;transform:none;}}
.smx-modal-head{display:flex;align-items:center;gap:14px;padding:22px 24px 6px;}
.smx-modal-icon{width:42px;height:42px;flex:0 0 42px;border-radius:12px;background:#eff4ff;color:#2563eb;display:flex;align-items:center;justify-content:center;font-size:18px;}
.smx-modal-title{font-size:17px;font-weight:700;color:#0f172a;}
.smx-modal-sub{font-size:13px;color:#64748b;margin-top:2px;}
.smx-modal-body{padding:16px 24px 6px;font-size:14px;color:#334155;line-height:1.5;}
.smx-modal-warn{display:flex;gap:12px;padding:14px 16px;margin-bottom:14px;border:1px solid #fde68a;border-radius:12px;background:#fffbeb;color:#78350f;}
.smx-modal-warn i{color:#d97706;font-size:17px;margin-top:2px;}
.smx-modal-warn p{margin:6px 0 0;}
.smx-modal-state{display:flex;align-items:center;gap:14px;padding:18px 4px;}
.smx-modal-state i{font-size:26px;}
.smx-modal-err{padding:14px 16px;border:1px solid #fecaca;border-radius:12px;background:#fef2f2;color:#991b1b;white-space:pre-line;}
.smx-modal-foot{display:flex;justify-content:flex-end;gap:10px;padding:16px 24px 22px;}
.smx-btn[disabled]{opacity:.45;cursor:not-allowed;box-shadow:none;}
@media(max-width:640px){.smx-g2,.smx-g3,.smx-g21{grid-template-columns:1fr;}
.smx-head{flex-wrap:wrap;}.smx-head-right{margin-left:0;width:100%;}}
</style>
<script>
function smxToggle(id){
  var b=document.getElementById('smx-b-'+id),c=document.getElementById('smx-c-'+id);
  if(!b)return;var open=b.style.display!=='none';
  b.style.display=open?'none':'block';
  if(c)c.style.transform=open?'rotate(0deg)':'rotate(180deg)';
}
function smxAll(open){
  ['quota','proto','dns','server'].forEach(function(id){
    var b=document.getElementById('smx-b-'+id),c=document.getElementById('smx-c-'+id);
    if(b)b.style.display=open?'block':'none';
    if(c)c.style.transform=open?'rotate(180deg)':'rotate(0deg)';
  });
}
function smxPlan(v){
  var w=document.getElementById('smx-tierwrap');
  if(w)w.style.display=(v==='usage')?'block':'none';
}
/* ── Mise à jour du module (onglet Licence) ──────────────────────────────
   La requête de mise à jour tourne avec l'ANCIEN code (déjà compilé) : seul
   un rechargement exécute la nouvelle version. D'où location.replace() à la
   fin — replace, pas assign : « Précédent » ne doit pas ramener ici. */
var smxUpdBusy=false;
function smxUpdEl(id){return document.getElementById(id);}
function smxUpdStep(s){
  var m=smxUpdEl('smx-upd');if(!m)return;
  var st=m.querySelectorAll('[data-step]');
  for(var i=0;i<st.length;i++){st[i].hidden=(st[i].getAttribute('data-step')!==s);}
  smxUpdEl('smx-upd-go').hidden=(s!=='confirm');
  var c=smxUpdEl('smx-upd-cancel');
  c.hidden=(s==='busy'||s==='done');
  c.textContent=(s==='error')?'Close':'Cancel';
}
function smxUpdOpen(){
  var m=smxUpdEl('smx-upd');if(!m)return;
  var a=smxUpdEl('smx-upd-ack');a.checked=false;
  smxUpdEl('smx-upd-go').disabled=true;
  smxUpdStep('confirm');m.hidden=false;
  document.body.style.overflow='hidden';
  setTimeout(function(){a.focus();},30);
}
function smxUpdClose(){
  if(smxUpdBusy)return;
  var m=smxUpdEl('smx-upd');if(m)m.hidden=true;
  document.body.style.overflow='';
}
function smxUpdLeave(e){e.preventDefault();e.returnValue='';return '';}
function smxUpdFail(msg){smxUpdEl('smx-upd-err').textContent=msg;smxUpdStep('error');}
function smxUpdRun(){
  var m=smxUpdEl('smx-upd');
  if(!m||smxUpdBusy||!smxUpdEl('smx-upd-ack').checked)return;
  smxUpdBusy=true;smxUpdStep('busy');
  window.addEventListener('beforeunload',smxUpdLeave);
  var fd=new FormData();
  fd.append('csrf',m.getAttribute('data-csrf'));
  fd.append('action','runupdate');
  fd.append('version',m.getAttribute('data-version'));
  var end=function(){smxUpdBusy=false;window.removeEventListener('beforeunload',smxUpdLeave);};
  fetch(m.getAttribute('data-url'),{method:'POST',body:fd,credentials:'same-origin',
    headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}})
  .then(function(r){return r.text();})
  .then(function(t){
    var j=null;try{j=JSON.parse(t);}catch(e){}
    end();
    if(j&&j.ok){
      smxUpdStep('done');
      setTimeout(function(){
        window.location.replace(m.getAttribute('data-reload')+'&updated='+encodeURIComponent(j.to)
          +(j.opcache_refused?'&opc=1':''));
      },1200);
    }else{
      smxUpdFail(j&&j.message?j.message:'Unexpected response from WHMCS (session expired?). '
        +'The update may have been interrupted: reload the page to check the installed version.');
    }
  })
  .catch(function(){
    end();
    smxUpdFail('The connection to WHMCS was interrupted. Reload the page to check the installed version.');
  });
}
document.addEventListener('keydown',function(e){if(e.key==='Escape')smxUpdClose();});
document.addEventListener('change',function(e){
  if(e.target&&e.target.id==='smx-upd-ack'){smxUpdEl('smx-upd-go').disabled=!e.target.checked;}
});
</script>
HTML;
}


// ============================================================================
//  HELPERS UI
// ============================================================================

/** Échappement HTML (attributs + contenu). */
function _sm_billing_h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/**
 * Répond en JSON et TERMINE la requête.
 *
 * WHMCS capte la sortie de `_output()` dans un tampon pour l'insérer dans sa
 * page d'administration : on vide ces tampons, sinon la réponse serait du HTML
 * enveloppant notre JSON.
 */
function _sm_billing_json(array $payload): void
{
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Alerte moderne (success / danger / warning / info). */
function _sm_billing_alert(string $type, string $msg): string
{
    $c = [
        'success' => ['#065f46', '#ecfdf5', '#a7f3d0'],
        'danger'  => ['#991b1b', '#fef2f2', '#fecaca'],
        'warning' => ['#92400e', '#fffbeb', '#fde68a'],
        'info'    => ['#1e40af', '#eff6ff', '#bfdbfe'],
    ][$type] ?? ['#1e40af', '#eff6ff', '#bfdbfe'];
    return '<div class="smx-alert" style="color:' . $c[0] . ';background:' . $c[1] . ';border-color:' . $c[2] . ';">'
        . _sm_billing_h($msg) . '</div>';
}

/**
 * Libellé, couleur et infobulle du badge de licence.
 *
 * Deux pièges à éviter dans la formulation :
 *   • ne JAMAIS laisser croire que le module va s'arrêter — l'exécution est
 *     perpétuelle, et un hébergeur inquiet pour son courriel ouvre un ticket ;
 *   • ne jamais dire « réessayez plus tard » sur un état qui ne se règle pas
 *     tout seul (licence échue) : le renouvellement serait perdu.
 *
 * @return array{0:string,1:string,2:string} [libellé, classe, infobulle]
 */
function _sm_billing_licenseBadge(array $st): array
{
    $until = $st['support_expires_at'] ? ' · updates until ' . $st['support_expires_at'] : '';

    if ($st['license'] === 'not_activated') {
        return ['Not activated', 'warn',
            'The module works normally. Activate it to receive updates.'];
    }

    if ($st['license'] === 'revoked') {
        return ['Licence used elsewhere', 'warn',
            'This key has been activated on another server. The module keeps working, '
            . 'but no longer receives updates.'];
    }

    // LISTE BLANCHE, pas une cascade : tout ce qui n'est pas explicitement
    // « active » est traité comme inconnu. Sans ça, une valeur inattendue
    // (champ renommé côté serveur, état corrompu) retombait sur le vert
    // « Actif » — un client cesserait de renouveler en toute bonne foi.
    // Défaut attrapé par tools/test_activation_ui.php avant mise en ligne.
    if ($st['license'] !== 'active') {
        return ['Status unknown', 'mute',
            'Activation server unreachable for more than '
            . SmarterMailActivation::OFFLINE_GRACE_DAYS . ' days, or status unreadable. '
            . 'No impact on how the module works.'];
    }

    if ($st['update'] === 'update_blocked') {
        return ['Out of support' . $until, 'warn',
            'Version ' . $st['latest'] . ' exists but falls outside your update window. '
            . 'Renew to get it. The module keeps working without limitation.'];
    }

    if ($st['update'] === 'not_checked') {
        return ['Active' . $until, 'ok',
            'Version ' . $st['installed'] . '. The update check has not run yet '
            . '— it runs once a day with the WHMCS cron.'];
    }

    if ($st['update'] === 'update_available') {
        return ['Update ' . $st['target'] . ' available', 'ok',
            'You are using version ' . $st['installed'] . '. Version ' . $st['target']
            . ' is covered by your licence' . ($st['support_expires_at']
                ? ' (until ' . $st['support_expires_at'] . ')' : '') . '. '
            . 'Install it from the Licence tab.'];
    }

    return ['Active' . $until, 'ok',
        'Version ' . $st['installed'] . ' — up to date.'];
}

/** En-tête de page (logo + titre + badge de licence) + barre d'onglets de vue. */
function _sm_billing_header(string $active): string
{
    $base = 'addonmodules.php?module=smartermail_billing';
    $tabs = [
        'packages' => 'Plans',
        'global'   => 'Global settings',
        'products' => 'Product settings <span class="smx-sub">(legacy)</span>',
        'license'  => 'Licence',
    ];

    // Le badge ne doit jamais empêcher la page de s'afficher : _sm_activationStatus()
    // n'élève rien, mais on reste défensif — cet en-tête est sur TOUTES les vues.
    $badge = '';
    try {
        [$label, $tone, $hint] = _sm_billing_licenseBadge(_sm_activationStatus());
        $badge = '<a class="smx-badge smx-badge-' . $tone . '" href="' . $base . '&view=license"'
            . ' title="' . _sm_billing_h($hint) . '">'
            . '<i class="fas fa-' . ($tone === 'ok' ? 'circle-check' : ($tone === 'warn' ? 'circle-exclamation' : 'circle-question')) . '"></i> '
            . _sm_billing_h($label) . '</a>';
    } catch (\Throwable $e) {
        // Pas de badge, page intacte.
    }

    $h  = '<div class="smx-head">'
        . '<div class="smx-logo"><i class="fas fa-envelope"></i></div>'
        . '<div><div class="smx-eyebrow">SmarterMail</div><div class="smx-title">Plans</div></div>'
        . '<div class="smx-head-right">' . $badge . '</div>'
        . '</div>';
    $h .= '<div class="smx-tabs">';
    foreach ($tabs as $key => $label) {
        $cls = 'smx-tab' . ($active === $key ? ' active' : '');
        $h  .= '<a class="' . $cls . '" href="' . $base . '&view=' . $key . '">' . $label . '</a>';
    }
    return $h . '</div>';
}


// ============================================================================
//  VUE — Licence du module
// ============================================================================

/**
 * Onglet « Licence » : état détaillé + activation par clé.
 *
 * Deux règles de rédaction tiennent toute cette page :
 *
 *   1. **Rassurer sur l'exécution.** Aucun état ne menace le fonctionnement du
 *      module — c'est contractuel (exécution perpétuelle). Un hébergeur qui
 *      croit son courriel en péril ouvre un ticket, ou pire, cherche à se
 *      « protéger » en désinstallant.
 *   2. **Ne jamais dire d'attendre** quand une action est requise. « Réessayez
 *      plus tard » sur une licence échue, c'est un renouvellement perdu.
 */
function _sm_billing_licenseForm(string $csrf): string
{
    $st = _sm_activationStatus();
    [$label, $tone, $hint] = _sm_billing_licenseBadge($st);
    $modal = '';

    $h = '<div class="smx-card">'
        . '<div class="smx-card-head">'
        . '<span class="smx-chip">Licence</span>'
        . '<div class="smx-title" style="font-size:18px;margin-top:10px;">Licence status</div>'
        . '<p class="smx-lead" style="margin:8px 0 0;">'
        . 'An active licence gives access to <strong>updates</strong>. '
        . 'The module runs with no time limit: an expired or missing licence '
        . 'restricts <strong>no</strong> feature and affects neither your plans '
        . 'nor your billing.'
        . '</p>'
        . '</div>'
        . '<div class="smx-card-body">';

    $h .= '<p style="margin:0 0 18px;"><span class="smx-badge smx-badge-' . $tone . '">'
        . _sm_billing_h($label) . '</span></p>';

    $h .= '<dl class="smx-kv">';
    $h .= '<dt>Installed version</dt><dd>' . _sm_billing_h($st['installed']) . '</dd>';

    if ($st['key_masked'] !== null) {
        $h .= '<dt>Key</dt><dd class="smx-key">' . _sm_billing_h($st['key_masked']) . '</dd>';
    }
    if ($st['support_expires_at'] !== null) {
        $h .= '<dt>Updates until</dt><dd>' . _sm_billing_h($st['support_expires_at']) . '</dd>';
    }

    // On nomme toujours la version concernée : « une mise à jour est
    // disponible » sans numéro n'aide ni à décider, ni à renouveler.
    $updateText = match ($st['update']) {
        'up_to_date'       => 'Up to date — no newer version is available.',
        // Activé mais jamais interrogé : ne RIEN affirmer. La vérification a
        // lieu une fois par jour avec le cron de WHMCS.
        'not_checked'      => 'Not checked yet — the update check runs once a day.',
        'update_available' => 'Version <strong>' . _sm_billing_h((string) $st['target'])
                              . '</strong> is available and covered by your licence.',
        'update_blocked'   => 'Version <strong>' . _sm_billing_h((string) $st['latest'])
                              . '</strong> exists, but it was released after the end of your '
                              . 'update window. <strong>Renew</strong> to get it.',
        default            => 'Undetermined — licence status unknown.',
    };
    $h .= '<dt>Updates</dt><dd style="font-weight:400;">' . $updateText . '</dd>';

    // Trace de la dernière mise à jour faite d'ici, et où retrouver la copie
    // de la version précédente — le premier réflexe si la nouvelle déplaît.
    $last = _sm_updaterLast();
    if ($last !== null) {
        $h .= '<dt>Last update</dt><dd style="font-weight:400;">'
            . _sm_billing_h($last['from']) . ' → <strong>' . _sm_billing_h($last['to']) . '</strong>'
            . ($last['at'] > 0 ? ', on ' . _sm_billing_h(date('Y-m-d H:i', $last['at'])) : '');
        if ($last['backup'] !== '') {
            $h .= is_file($last['backup'])
                ? '<p class="smx-hint">Copy of the previous version\'s files: <code>'
                    . _sm_billing_h($last['backup']) . '</code></p>'
                : '<p class="smx-hint">The copy of the previous version no longer exists '
                    . '(the server\'s temporary directory was cleaned up).</p>';
        }
        $h .= '</dd>';
    }
    $h .= '</dl>';

    // ── Mise à jour en un clic ──────────────────────────────────────────────
    // Proposée seulement quand la licence est active ET qu'une version plus
    // récente est couverte : le serveur refuserait l'archive dans tout autre
    // cas, inutile d'offrir un bouton voué à l'échec.
    if ($st['license'] === 'active' && $st['update'] === 'update_available' && $st['target'] !== null) {
        $missing = SmarterMailUpdater::missingRequirement();
        if ($missing !== null) {
            $h .= '<div style="margin-top:18px;">' . _sm_billing_alert('info',
                'Automatic update unavailable: ' . $missing . ' on this server. '
                . 'Download version ' . $st['target'] . ' from your client area and '
                . 'extract it into the WHMCS root directory.') . '</div>';
        } else {
            $h .= '<div class="smx-upd-cta">'
                . '<div class="smx-upd-cta-txt"><strong>Version ' . _sm_billing_h($st['target']) . ' available</strong>'
                . 'Direct installation from WHMCS — download, verification and file replacement.</div>'
                . '<button type="button" class="smx-btn smx-btn-primary" onclick="smxUpdOpen()">'
                . '<i class="fas fa-download"></i> Update</button>'
                . '</div>';
            // Rendue HORS de la carte (overflow:hidden), en fin de vue.
            $modal = _sm_billing_updateModal($csrf, (string) $st['installed'], (string) $st['target']);
        }
    }

    if ($st['stale'] && $st['license'] !== 'not_activated') {
        $h .= '<div style="margin-top:18px;">' . _sm_billing_alert(
            'info',
            'The activation server has been unreachable for more than '
            . SmarterMailActivation::OFFLINE_GRACE_DAYS . ' days, so the status shown is no longer '
            . 'current. The module works normally; the check will resume on its own.'
        ) . '</div>';
    }

    if ($st['last_error'] !== null) {
        $h .= '<p class="smx-hint" style="margin-top:14px;">Last technical issue: '
            . _sm_billing_h($st['last_error']) . '</p>';
    }

    $h .= '</div></div>';

    // ── Activation / réactivation ───────────────────────────────────────────
    $isActivated = $st['key_masked'] !== null;

    $h .= '<div class="smx-card">'
        . '<div class="smx-card-head">'
        . '<div class="smx-title" style="font-size:18px;">'
        . ($isActivated ? 'Replace the key' : 'Activate the module') . '</div>'
        . '<p class="smx-lead" style="margin:8px 0 0;">'
        . ($isActivated
            ? 'Enter another key to link this installation to a new licence.'
            : 'Enter the key you received with your purchase. It links this installation to your licence.')
        . '</p>'
        . '</div>'
        . '<div class="smx-card-body">'
        . '<form method="post">'
        . '<input type="hidden" name="csrf" value="' . _sm_billing_h($csrf) . '">'
        . '<input type="hidden" name="action" value="activatelicense">'
        . '<div class="smx-fg">'
        . '<label class="smx-lbl" for="smx-lickey">Activation key</label>'
        . '<input class="smx-name smx-key" id="smx-lickey" name="license_key" type="text"'
        . ' placeholder="SMWM-XXXXX-XXXXX-XXXXX-XXXXX" autocomplete="off" spellcheck="false">'
        . '<p class="smx-hint">Case and spaces do not matter.</p>'
        . '</div>'
        . '<button type="submit" class="smx-btn smx-btn-primary">'
        . '<i class="fas fa-key"></i> ' . ($isActivated ? 'Replace the key' : 'Activate')
        . '</button>'
        . '</form>'
        . '</div></div>';

    return $h . $modal;
}

/**
 * Fenêtre de confirmation de la mise à jour (maison : aucune dépendance au
 * Bootstrap de WHMCS, dont la version change d'une version de WHMCS à l'autre).
 *
 * La sauvegarde de la BASE est demandée par PRÉCAUTION seulement (décision du
 * propriétaire, 2026-12-10) : la mise à jour ne remplace que des fichiers et
 * n'écrit jamais en base. La case à cocher reste obligatoire.
 */
function _sm_billing_updateModal(string $csrf, string $installed, string $target): string
{
    $base = 'addonmodules.php?module=smartermail_billing';

    return '<div class="smx-modal" id="smx-upd" hidden role="dialog" aria-modal="true" aria-labelledby="smx-upd-title"'
        . ' data-url="' . _sm_billing_h($base) . '"'
        . ' data-reload="' . _sm_billing_h($base . '&view=license') . '"'
        . ' data-csrf="' . _sm_billing_h($csrf) . '"'
        . ' data-version="' . _sm_billing_h($target) . '"'
        . ' onclick="if(event.target===this)smxUpdClose();">'
        . '<div class="smx-modal-box">'
        . '<div class="smx-modal-head">'
        . '<div class="smx-modal-icon"><i class="fas fa-download"></i></div>'
        . '<div><div class="smx-modal-title" id="smx-upd-title">Update to version '
        . _sm_billing_h($target) . '</div>'
        . '<div class="smx-modal-sub">Installed version: ' . _sm_billing_h($installed) . '</div></div>'
        . '</div>'
        . '<div class="smx-modal-body">'

        // ── Étape 1 : confirmation ──
        . '<div data-step="confirm">'
        . '<div class="smx-modal-warn"><i class="fas fa-database"></i><div>'
        . '<strong>As a precaution, back up your WHMCS database before continuing.</strong>'
        . '<p>The update only replaces the module\'s files — it does not modify the database. '
        . 'A copy of the current files is kept automatically.</p>'
        . '</div></div>'
        . '<label class="smx-chk"><input type="checkbox" id="smx-upd-ack"> '
        . 'I have backed up the WHMCS database.</label>'
        . '</div>'

        // ── Étape 2 : en cours ──
        . '<div data-step="busy" hidden><div class="smx-modal-state">'
        . '<i class="fas fa-spinner fa-spin" style="color:#2563eb;"></i>'
        . '<div><strong>Update in progress…</strong><br>'
        . 'Downloading, checking the archive and replacing the files. Do not close this page.</div>'
        . '</div></div>'

        // ── Étape 3 : terminé ──
        . '<div data-step="done" hidden><div class="smx-modal-state">'
        . '<i class="fas fa-check-circle" style="color:#059669;"></i>'
        . '<div><strong>Update complete.</strong><br>Reloading the page to activate the new version…</div>'
        . '</div></div>'

        // ── Échec ──
        . '<div data-step="error" hidden><div class="smx-modal-err" id="smx-upd-err"></div></div>'

        . '</div>'
        . '<div class="smx-modal-foot">'
        . '<button type="button" class="smx-btn smx-btn-ghost" id="smx-upd-cancel" onclick="smxUpdClose()">Cancel</button>'
        . '<button type="button" class="smx-btn smx-btn-primary" id="smx-upd-go" onclick="smxUpdRun()" disabled>'
        . '<i class="fas fa-download"></i> Update</button>'
        . '</div>'
        . '</div></div>';
}


// ============================================================================
//  VUE — Liste des forfaits
// ============================================================================

function _sm_billing_packagesList(string $csrf): string
{
    $base     = 'addonmodules.php?module=smartermail_billing&view=packages';
    $packages = _sm_listPackages();

    // Nombre de produits liés à chaque forfait (via configoption24 parsé).
    $tally = [];
    try {
        $prods = Capsule::table('tblproducts')->where('servertype', 'smartermail')->get(['configoption24']);
        foreach ($prods as $pr) {
            $pkgId = _sm_parsePackageId((string) ($pr->configoption24 ?? ''));
            if ($pkgId > 0) {
                $tally[$pkgId] = ($tally[$pkgId] ?? 0) + 1;
            }
        }
    } catch (\Throwable $e) {
        // best-effort
    }

    $h  = '<p class="smx-lead">Create reusable plans. A product references one through the '
        . '<strong>"Plan"</strong> option in its module settings. With no plan selected, the product '
        . 'keeps its original behaviour.</p>';
    $h .= '<p style="margin:0 0 16px;"><a class="smx-btn smx-btn-primary" href="' . $base . '&create=1">'
        . '<i class="fas fa-plus"></i> Create a plan</a></p>';

    $h .= '<div class="smx-card"><div class="smx-card-body">';
    if (empty($packages)) {
        $h .= '<div class="smx-empty"><div style="font-size:34px;color:#cbd5e1;margin-bottom:10px;">'
            . '<i class="fas fa-box-open"></i></div>No plans yet. Click "Create a plan" to get started.</div>';
        return $h . '</div></div>';
    }

    $h .= '<table class="smx-table"><thead><tr>'
        . '<th>#</th><th>Name</th><th>Type</th><th>Quota</th><th>Max mailbox</th><th>Linked products</th><th></th>'
        . '</tr></thead><tbody>';
    foreach ($packages as $p) {
        $type = (($p->billing_model ?? 'tiers') === 'flat') ? 'Flat' : 'Usage-based';
        $quota = ((int) $p->quota_gb > 0) ? ((int) $p->quota_gb . ' GB') : 'unlimited';
        $mbox  = ((int) $p->max_mailbox_size_gb > 0) ? ((int) $p->max_mailbox_size_gb . ' GB') : 'unlimited';
        $used  = (int) ($tally[(int) $p->id] ?? 0);
        // Sans apostrophe : ce texte finit dans un confirm('…') JS.
        $confirm = $used > 0
            ? 'This plan is used by ' . $used . ' product(s), which will fall back to their individual options. Delete anyway?'
            : 'Delete this plan?';

        $h .= '<tr>';
        $h .= '<td style="color:#94a3b8;">' . (int) $p->id . '</td>';
        $h .= '<td><strong style="font-weight:600;">' . _sm_billing_h($p->name) . '</strong></td>';
        $h .= '<td><span class="smx-tag">' . _sm_billing_h($type) . '</span></td>';
        $h .= '<td>' . _sm_billing_h($quota) . '</td>';
        $h .= '<td>' . _sm_billing_h($mbox) . '</td>';
        $h .= '<td>' . ($used > 0 ? '<span class="smx-pill">' . $used . '</span>' : '<span class="smx-pill mut">0</span>') . '</td>';
        $h .= '<td style="text-align:right;white-space:nowrap;">';
        $h .= '<a class="smx-btn smx-btn-ghost sm" href="' . $base . '&edit=' . (int) $p->id . '"><i class="fas fa-edit"></i> Edit</a> ';
        $h .= '<form method="post" action="addonmodules.php?module=smartermail_billing" style="display:inline;" '
            . 'onsubmit="return confirm(\'' . _sm_billing_h($confirm) . '\');">';
        $h .= '<input type="hidden" name="csrf" value="' . _sm_billing_h($csrf) . '">';
        $h .= '<input type="hidden" name="action" value="deletepackage">';
        $h .= '<input type="hidden" name="id" value="' . (int) $p->id . '">';
        $h .= '<button type="submit" class="smx-btn smx-btn-danger sm" title="Delete"><i class="fas fa-trash"></i></button>';
        $h .= '</form></td></tr>';
    }
    return $h . '</tbody></table></div></div>';
}


// ============================================================================
//  VUE — Éditeur de forfait (accordéon)
// ============================================================================

function _sm_billing_packageEditor(?object $row, string $csrf, bool $easMapiAvailable): string
{
    $isEdit = ($row !== null);
    $id     = $isEdit ? (int) $row->id : 0;
    $base   = 'addonmodules.php?module=smartermail_billing&view=packages';

    $v = function (string $k, $def = '') use ($row) {
        return _sm_billing_h($row->$k ?? $def);
    };
    $ck = function (string $k, int $def = 1) use ($row) {
        $val = isset($row->$k) ? (int) $row->$k : $def;
        return $val ? ' checked' : '';
    };
    // Ligne de champ standard.
    $fg = function (string $label, string $control, string $hint = '') {
        $h = '<div class="smx-fg"><label class="smx-lbl">' . $label . '</label>' . $control;
        if ($hint !== '') {
            $h .= '<p class="smx-hint">' . $hint . '</p>';
        }
        return $h . '</div>';
    };
    // Champ monétaire (adornement $).
    $money = function (string $name, string $val) {
        return '<div class="smx-money"><span class="smx-money-adorn">$</span>'
            . '<input type="number" step="0.01" min="0" name="' . $name . '" value="' . $val . '"></div>';
    };
    // Case à cocher « carte » pleine largeur.
    $chkCard = function (string $name, string $label, string $checked, bool $danger = false) {
        return '<label class="smx-chk' . ($danger ? ' danger' : '') . '">'
            . '<input type="checkbox" name="' . $name . '" value="1"' . $checked . '><span>' . $label . '</span></label>';
    };
    // Section accordéon.
    $section = function (string $key, string $icon, string $title, string $sub, string $inner, bool $open) {
        $bodyStyle = $open ? '' : ' style="display:none;"';
        $chev      = $open ? ' style="transform:rotate(180deg);"' : '';
        return '<div class="smx-acc">'
            . '<div class="smx-acc-head" onclick="smxToggle(\'' . $key . '\')">'
            . '<div class="smx-acc-icon"><i class="fas ' . $icon . '"></i></div>'
            . '<div style="flex:1;"><div class="smx-acc-title">' . $title . '</div><div class="smx-acc-sub">' . $sub . '</div></div>'
            . '<i class="fas fa-chevron-down smx-acc-chev" id="smx-c-' . $key . '"' . $chev . '></i></div>'
            . '<div class="smx-acc-body" id="smx-b-' . $key . '"' . $bodyStyle . '>' . $inner . '</div></div>';
    };

    // ── Projections d'affichage ──────────────────────────────────────────────
    $bm       = $row->billing_model ?? 'tiers';
    $planType = ($bm === 'flat') ? 'fixe' : 'usage';
    $ptOpt = function (string $val, string $label) use ($planType) {
        return '<option value="' . $val . '"' . ($planType === $val ? ' selected' : '') . '>' . _sm_billing_h($label) . '</option>';
    };
    $pol    = $row->dmarc_policy ?? 'none';
    $polOpt = function (string $val) use ($pol) {
        return '<option value="' . $val . '"' . ($pol === $val ? ' selected' : '') . '>' . $val . '</option>';
    };

    // ── Section : Protocoles & tarifs ────────────────────────────────────────
    if ($easMapiAvailable) {
        $proto = '<div class="smx-stack" style="margin:14px 0 18px;">'
            . $chkCard('offer_eas', 'Offer <strong>ActiveSync (EAS)</strong> to clients', $ck('offer_eas', 1))
            . $chkCard('offer_mapi', 'Offer <strong>MAPI/Exchange</strong> to clients', $ck('offer_mapi', 1))
            . '</div>';
        $proto .= '<div class="smx-g3">'
            . '<div>' . $fg('EAS price <span class="smx-unit">/ mailbox / month</span>', $money('price_eas', $v('price_eas', '0.00'))) . '</div>'
            . '<div>' . $fg('MAPI price <span class="smx-unit">/ mailbox / month</span>', $money('price_mapi', $v('price_mapi', '0.00'))) . '</div>'
            . '<div>' . $fg('Combined EAS+MAPI <span class="smx-unit">/ month</span>', $money('price_bundle', $v('price_bundle', '0.00')),
                'Promo rate when a mailbox has both EAS AND MAPI. 0 = add up both prices.') . '</div>'
            . '</div>';
        $proto .= '<div style="max-width:320px;margin-top:2px;">'
            . $fg('Billing threshold (days)',
                '<input type="number" min="0" name="billing_threshold_days" value="' . $v('billing_threshold_days', '0') . '" class="smx-inp">',
                'Delay before a protocol is billed (trial period). 0 = bill immediately (live mode).')
            . '</div>';
    } else {
        // EAS/MAPI désactivé globalement : section entièrement masquée, valeurs préservées.
        $proto = '<input type="hidden" name="offer_eas" value="' . (isset($row->offer_eas) ? (int) $row->offer_eas : 1) . '">'
            . '<input type="hidden" name="offer_mapi" value="' . (isset($row->offer_mapi) ? (int) $row->offer_mapi : 1) . '">'
            . '<input type="hidden" name="price_eas" value="' . $v('price_eas', '0') . '">'
            . '<input type="hidden" name="price_mapi" value="' . $v('price_mapi', '0') . '">'
            . '<input type="hidden" name="price_bundle" value="' . $v('price_bundle', '0') . '">'
            . '<input type="hidden" name="billing_threshold_days" value="' . $v('billing_threshold_days', '0') . '">';
    }

    // ── Section : Serveur (placée en bas) ────────────────────────────────────
    // Nombre de boîtes / alias déplacés vers « Quota et limitation ».
    $server = '<div style="margin:14px 0 0;">'
        . $fg('Domains path',
            '<input type="text" name="domain_path" value="' . $v('domain_path', 'C:\\SmarterMail\\Domains\\') . '" class="smx-inp">',
            'The domain name is appended at the end. E.g. C:\\SmarterMail\\Domains\\')
        . $fg('Outbound IP',
            '<input type="text" name="outbound_ip" value="' . $v('outbound_ip', 'default') . '" class="smx-inp">',
            '"default" = the server\'s default IP (otherwise a dedicated IP).')
        . '<div style="margin-top:2px;">' . $chkCard('delete_on_terminate', 'Delete the SmarterMail account on termination', $ck('delete_on_terminate', 1), true) . '</div>'
        . '</div>';

    // (Section « Mot de passe » déplacée vers les Réglages globaux : politique UNIQUE
    //  pour tout le serveur, plus par forfait.)

    // ── Section : DNS ────────────────────────────────────────────────────────
    $dns = '<div style="margin:14px 0 0;">'
        . $fg('Primary SPF mechanism',
            '<input type="text" name="spf_primary" value="' . $v('spf_primary') . '" placeholder="include:mail.example.com" class="smx-inp">')
        . $fg('Secondary SPF mechanisms',
            '<input type="text" name="spf_secondary" value="' . $v('spf_secondary') . '" placeholder="include:…, ip4:…" class="smx-inp">',
            'Accepted in addition to the primary one (validation). Comma-separated.')
        . '<div class="smx-g2">'
        . '<div>' . $fg('Autodiscover host', '<input type="text" name="autodiscover_host" value="' . $v('autodiscover_host') . '" class="smx-inp">', 'Empty = the server\'s hostname.') . '</div>'
        . '<div>' . $fg('Autodiscover SRV target', '<input type="text" name="srv_target" value="' . $v('srv_target') . '" class="smx-inp">', 'Empty = the server\'s hostname.') . '</div>'
        . '</div>'
        . '<div style="margin-bottom:16px;">' . $chkCard('dmarc_check', 'Check / suggest DMARC', $ck('dmarc_check', 1)) . '</div>'
        . '<input type="hidden" name="dmarc_rua" value="' . $v('dmarc_rua') . '">'
        . $fg('Suggested DMARC policy',
            '<select name="dmarc_policy" class="smx-inp">' . $polOpt('none') . $polOpt('quarantine') . $polOpt('reject') . '</select>')
        . '</div>';

    // ── Section : Quota et limitation ────────────────────────────────────────
    // « Tranche de facturation » n'apparaît qu'en mode « À l'usage » (JS smxPlan()).
    $tierStyle = 'max-width:340px;margin-bottom:14px;' . ($planType === 'usage' ? '' : 'display:none;');
    $quota = '<div style="margin:14px 0 0;">'
        . $fg('Billing type',
            '<select name="plan_type" class="smx-inp" onchange="smxPlan(this.value)">'
            . $ptOpt('fixe',  'Flat — maximum space enforced (the server refuses anything beyond)')
            . $ptOpt('usage', 'Usage-based — bill actual usage (capped at the maximum space)')
            . '</select>')
        . '<div id="smx-tierwrap" style="' . $tierStyle . '">'
        . $fg('Billing tranche (GB)',
            '<input type="number" min="1" name="gb_per_tier" value="' . $v('gb_per_tier', '10') . '" class="smx-inp">',
            'Increment billed in usage-based mode (e.g. 10 GB). The price of one tranche = the product\'s price in WHMCS.')
        . '</div>'
        . '<div class="smx-g2">'
        . '<div>' . $fg('Maximum disk space (GB)', '<input type="number" min="0" name="quota_gb" value="' . $v('quota_gb', '0') . '" class="smx-inp">',
            '0 = unlimited. Pushed to SmarterMail as a limit; in "usage-based" mode, it also caps billing (never beyond).') . '</div>'
        . '<div>' . $fg('Max disk space per mailbox (GB)', '<input type="number" min="0" name="max_mailbox_size_gb" value="' . $v('max_mailbox_size_gb', '0') . '" class="smx-inp">', '0 = unlimited.') . '</div>'
        . '<div>' . $fg('Number of email accounts', '<input type="number" min="0" name="max_users" value="' . $v('max_users', '0') . '" class="smx-inp">', '0 = unlimited.') . '</div>'
        . '<div>' . $fg('Number of domain aliases', '<input type="number" min="0" name="max_domain_aliases" value="' . $v('max_domain_aliases', '0') . '" class="smx-inp">', '0 = feature disabled.') . '</div>'
        . '</div>'
        . '<input type="hidden" name="notify_threshold_pct" value="' . $v('notify_threshold_pct', '90') . '">'
        . '</div>';

    // ── Assemblage ───────────────────────────────────────────────────────────
    $chipLabel = $isEdit ? 'Edit' : 'New';
    $chipRef   = $isEdit ? ('Plan #' . $id) : 'New plan';

    $h  = '<a class="smx-back" href="' . $base . '"><i class="fas fa-arrow-left"></i> Back to the list</a>';
    $h .= '<form method="post" action="addonmodules.php?module=smartermail_billing">';
    $h .= '<input type="hidden" name="csrf" value="' . _sm_billing_h($csrf) . '">';
    $h .= '<input type="hidden" name="action" value="savepackage">';
    $h .= '<input type="hidden" name="id" value="' . $id . '">';
    $h .= '<div class="smx-card">';
    $h .= '<div class="smx-card-head">'
        . '<div style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">'
        . '<span class="smx-chip">' . $chipLabel . '</span>'
        . '<span style="font-size:15px;font-weight:600;color:#334155;">' . _sm_billing_h($chipRef) . '</span></div>'
        . '<label class="smx-lbl">Plan name</label>'
        . '<input type="text" name="name" required value="' . $v('name') . '" placeholder="E.g. Silver, Gold, Business…" class="smx-name">'
        . '</div>';
    $h .= '<div class="smx-acc-body-outer">';
    $h .= '<div style="display:flex;justify-content:flex-end;gap:14px;margin-bottom:14px;">'
        . '<span class="smx-toollink" onclick="smxAll(true)">Expand all</span>'
        . '<span style="color:#cbd5e1;">·</span>'
        . '<span class="smx-toollink mut" onclick="smxAll(false)">Collapse all</span></div>';
    $h .= $section('quota', 'fa-hdd', 'Quota and limits', 'Billing type, disk space, accounts and aliases', $quota, true);
    if ($easMapiAvailable) {
        $h .= $section('proto', 'fa-envelope-open-text', 'MAPI and EAS protocols', 'ActiveSync (EAS), MAPI/Exchange and their pricing', $proto, false);
    } else {
        $h .= $proto; // EAS/MAPI désactivé globalement : uniquement les champs cachés, pas de section visible
    }
    $h .= $section('dns', 'fa-globe', 'DNS', 'SPF, Autodiscover and DMARC suggestions', $dns, false);
    $h .= $section('server', 'fa-server', 'Server', 'Paths, outbound IP, termination', $server, false);
    $h .= '</div>'; // acc-body-outer
    $h .= '<div class="smx-actionbar">'
        . '<button type="submit" class="smx-btn smx-btn-primary"><i class="fas fa-save"></i> ' . ($isEdit ? 'Save' : 'Create the plan') . '</button>'
        . '<a class="smx-btn smx-btn-ghost" href="' . $base . '">Cancel</a></div>';
    $h .= '</div></form>';
    return $h;
}


// ============================================================================
//  VUE — Réglages globaux
// ============================================================================

function _sm_billing_globalForm(string $csrf): string
{
    $easMapi = (bool) _sm_getGlobalSetting('eas_mapi_available', true);
    $pw      = _sm_globalPasswordPolicy();
    $ns      = _sm_getGlobalSetting('provider_nameservers', _sm_defaultNameservers());
    if (!is_array($ns)) {
        $ns = _sm_defaultNameservers();
    }
    $nsText = function (string $tab) use ($ns) {
        $list = $ns[$tab] ?? [];
        return _sm_billing_h(is_array($list) ? implode("\n", $list) : '');
    };

    $h  = '<form method="post" action="addonmodules.php?module=smartermail_billing">';
    $h .= '<input type="hidden" name="csrf" value="' . _sm_billing_h($csrf) . '">';
    $h .= '<input type="hidden" name="action" value="saveglobal">';
    $h .= '<div class="smx-card"><div class="smx-card-body">';

    $h .= '<div style="margin-bottom:20px;"><label class="smx-chk"><input type="checkbox" name="eas_mapi_available" value="1"'
        . ($easMapi ? ' checked' : '') . '><span>The SmarterMail server offers <strong>EAS / MAPI</strong></span></label>'
        . '<p class="smx-hint">Untick if your SmarterMail licence does not include ActiveSync/MAPI: the EAS/MAPI section will be hidden '
        . 'in plans and in the client area.</p></div>';

    // ── Politique de mot de passe (GLOBALE — déplacée hors des forfaits) ──────
    $h .= '<div style="font-size:15px;font-weight:700;margin:4px 0 4px;">Password policy (all mailboxes)</div>';
    $h .= '<p class="smx-hint" style="margin:0 0 12px;">Rules applied when a mailbox password is created or changed, for <strong>all plans</strong>. '
        . 'Must match the policy configured in SmarterMail.</p>';
    $h .= '<div style="max-width:320px;margin-bottom:12px;"><label class="smx-lbl">Minimum length</label>'
        . '<input type="number" min="1" name="pwd_min_len" value="' . (int) $pw['pwd_min_len'] . '" class="smx-inp"></div>';
    $h .= '<div class="smx-g2" style="margin-bottom:22px;">'
        . '<label class="smx-chk"><input type="checkbox" name="pwd_require_upper" value="1"' . ($pw['pwd_require_upper'] ? ' checked' : '') . '><span>Require an uppercase letter</span></label>'
        . '<label class="smx-chk"><input type="checkbox" name="pwd_require_lower" value="1"' . ($pw['pwd_require_lower'] ? ' checked' : '') . '><span>Require a lowercase letter</span></label>'
        . '<label class="smx-chk"><input type="checkbox" name="pwd_require_digit" value="1"' . ($pw['pwd_require_digit'] ? ' checked' : '') . '><span>Require a digit</span></label>'
        . '<label class="smx-chk"><input type="checkbox" name="pwd_require_special" value="1"' . ($pw['pwd_require_special'] ? ' checked' : '') . '><span>Require a special character</span></label>'
        . '</div>';

    $h .= '<div style="font-size:15px;font-weight:700;margin:4px 0 4px;">Nameservers (pre-selects the DNS guide tab)</div>';
    $h .= '<p class="smx-hint" style="margin:0 0 16px;">One nameserver per line. Only used to pre-select the right '
        . 'DNS guide tab based on the NS records of the client\'s domain (no functional effect). Clear a field to fall back to the default values.</p>';
    $h .= '<div class="smx-g3">';
    foreach (['cpanel' => 'cPanel', 'plesk' => 'Plesk', 'clientspace' => 'ClientSpace'] as $key => $label) {
        $h .= '<div><label class="smx-lbl">' . $label . '</label>'
            . '<textarea name="ns_' . $key . '" rows="4" class="smx-inp">' . $nsText($key) . '</textarea></div>';
    }
    $h .= '</div>';

    $h .= '</div><div class="smx-actionbar"><button type="submit" class="smx-btn smx-btn-primary">'
        . '<i class="fas fa-save"></i> Save global settings</button></div>';
    $h .= '</div></form>';
    return $h;
}


// ============================================================================
//  VUE — Réglages produits (hérité : mod_sm_product_settings)
// ============================================================================

/**
 * Applique la limite disque (maxSize) au serveur SmarterMail pour TOUS les
 * services actifs d'un produit (parc déjà provisionné avant l'activation d'un quota).
 *
 * @param  int   $productId
 * @return array ['ok'=>int, 'fail'=>int, 'total'=>int]
 */
function _sm_billing_applyLimits(int $productId): array
{
    require_once __DIR__ . '/../../servers/smartermail/lib/SmarterMailApi.php';

    $settings     = _sm_getProductSettings($productId);
    $maxSizeBytes = _sm_quotaMaxSizeBytes($settings);

    $services = Capsule::table('tblhosting')
        ->join('tblservers', 'tblhosting.server', '=', 'tblservers.id')
        ->where('tblhosting.packageid', $productId)
        ->where('tblhosting.domainstatus', 'Active')
        ->get([
            'tblhosting.domain',
            'tblservers.hostname', 'tblservers.secure', 'tblservers.port',
            'tblservers.username as sa_user', 'tblservers.password as sa_pass',
        ]);

    $ok = 0;
    $fail = 0;
    foreach ($services as $svc) {
        $domain = strtolower(trim((string) $svc->domain));
        if ($domain === '' || empty($svc->hostname)) {
            $fail++;
            continue;
        }
        try {
            $api = new SmarterMailApi(
                (string) $svc->hostname,
                (bool) $svc->secure,
                (int) ($svc->port ?: ($svc->secure ? 443 : 80))
            );
            $pwd     = html_entity_decode((string) decrypt($svc->sa_pass), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $saToken = $api->loginSysAdmin((string) $svc->sa_user, $pwd);
            if (!$saToken) {
                $fail++;
                continue;
            }
            $resp = $api->setDomainSettings($domain, ['maxSize' => $maxSizeBytes], $saToken);
            if ($resp['success'] ?? false) {
                $ok++;
            } else {
                $fail++;
            }
        } catch (\Throwable $e) {
            $fail++;
        }
    }

    logActivity(sprintf(
        'SmarterMail [billing-addon] maxSize applied to product #%d: %d OK, %d failed / %d active.',
        $productId, $ok, $fail, count($services)
    ));
    return ['ok' => $ok, 'fail' => $fail, 'total' => count($services)];
}

/** Carte d'un produit (réglages hérités mod_sm_product_settings + actions). */
function _sm_billing_productForm($product, array $s, int $activeCount, string $csrf): string
{
    $pid  = (int) $product->id;
    $name = _sm_billing_h((string) $product->name);
    $e    = fn($k) => _sm_billing_h((string) ($s[$k] ?? ''));

    $modelOpt = function (string $val, string $label) use ($s): string {
        $sel = (($s['billing_model'] ?? 'tiers') === $val) ? ' selected' : '';
        return '<option value="' . $val . '"' . $sel . '>' . _sm_billing_h($label) . '</option>';
    };
    $modeOpt = function (string $val, string $label) use ($s): string {
        $sel = (($s['overage_mode'] ?? 'notify') === $val) ? ' selected' : '';
        return '<option value="' . $val . '"' . $sel . '>' . _sm_billing_h($label) . '</option>';
    };

    $h  = '<div class="smx-card"><div class="smx-card-head" style="display:flex;align-items:center;gap:10px;">'
        . '<span style="font-size:15px;font-weight:700;">' . $name . '</span>'
        . '<span class="smx-tag">#' . $pid . '</span>'
        . '<span class="smx-sub" style="margin-left:auto;">' . $activeCount . ' active service(s)</span></div>';
    $h .= '<div class="smx-card-body">';
    $h .= '<form method="post" action="addonmodules.php?module=smartermail_billing">';
    $h .= '<input type="hidden" name="csrf" value="' . _sm_billing_h($csrf) . '">';
    $h .= '<input type="hidden" name="action" value="savesettings">';
    $h .= '<input type="hidden" name="product_id" value="' . $pid . '">';
    $h .= '<input type="hidden" name="per_mailbox_price" value="' . $e('per_mailbox_price') . '">';
    $h .= '<input type="hidden" name="included_gb" value="' . $e('included_gb') . '">';
    $h .= '<input type="hidden" name="included_mailboxes" value="' . $e('included_mailboxes') . '">';

    $h .= '<div class="smx-g3">';
    $h .= '<div><label class="smx-lbl">Billing model</label><select name="billing_model" class="smx-inp">'
        . $modelOpt('tiers', 'Disk tranches (original)') . $modelOpt('flat', 'Flat rate') . '</select></div>';
    $h .= '<div><label class="smx-lbl">Disk quota (GB)</label><input type="number" min="0" step="1" name="quota_gb" value="'
        . $e('quota_gb') . '" class="smx-inp"><p class="smx-hint">0 = unlimited.</p></div>';
    $h .= '<div><label class="smx-lbl">Overage mode</label><select name="overage_mode" class="smx-inp">'
        . $modeOpt('block', 'Block (server maxSize)') . $modeOpt('bill', 'Bill the overage') . $modeOpt('notify', 'Alert only')
        . '</select></div>';
    $h .= '</div>';
    $h .= '<div class="smx-g2" style="margin-top:14px;">';
    $h .= '<div><label class="smx-lbl">Overage tranche price ($)</label><input type="number" min="0" step="0.01" name="overage_price" value="'
        . $e('overage_price') . '" class="smx-inp"><p class="smx-hint">"Bill" mode only.</p></div>';
    $h .= '<div><label class="smx-lbl">Alert threshold (%)</label><input type="number" min="1" max="100" step="1" name="notify_threshold_pct" value="'
        . $e('notify_threshold_pct') . '" class="smx-inp"></div>';
    $h .= '</div>';
    $h .= '<div style="margin-top:16px;"><button type="submit" class="smx-btn smx-btn-primary"><i class="fas fa-save"></i> Save</button></div>';
    $h .= '</form>';

    // Actions annexes : appliquer au parc + convertir en forfait.
    $h .= '<div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:16px;padding-top:16px;border-top:1px solid #eef2f7;">';
    $h .= '<form method="post" action="addonmodules.php?module=smartermail_billing" '
        . 'onsubmit="return confirm(\'Apply the disk limit of this product to its ' . $activeCount . ' active service(s)?\');" style="display:inline;">';
    $h .= '<input type="hidden" name="csrf" value="' . _sm_billing_h($csrf) . '">';
    $h .= '<input type="hidden" name="action" value="applylimits">';
    $h .= '<input type="hidden" name="product_id" value="' . $pid . '">';
    $h .= '<button type="submit" class="smx-btn smx-btn-ghost sm"' . ($activeCount > 0 ? '' : ' disabled')
        . '><i class="fas fa-server"></i> Apply to active services</button></form>';
    $h .= '<form method="post" action="addonmodules.php?module=smartermail_billing" '
        . 'onsubmit="return confirm(\'Create a plan from the current configuration of this product, and link it if no plan is selected yet?\');" style="display:inline;">';
    $h .= '<input type="hidden" name="csrf" value="' . _sm_billing_h($csrf) . '">';
    $h .= '<input type="hidden" name="action" value="convertproduct">';
    $h .= '<input type="hidden" name="product_id" value="' . $pid . '">';
    $h .= '<button type="submit" class="smx-btn smx-btn-ghost sm"><i class="fas fa-magic"></i> Convert to plan</button></form>';
    $h .= '<span class="smx-hint" style="margin:0;">"Apply" pushes <code>maxSize</code> (block mode). "Convert" creates a plan that reflects these options.</span>';
    $h .= '</div>';

    return $h . '</div></div>';
}

/** Vue « Réglages produits (hérité) » : une carte par produit smartermail. */
function _sm_billing_productsView(string $csrf): string
{
    $products = Capsule::table('tblproducts')
        ->where('servertype', 'smartermail')
        ->orderBy('name')
        ->get(['id', 'name']);

    $html = '<p class="smx-lead">Per-product billing settings ("legacy" model, table <code>mod_sm_product_settings</code>) — '
        . 'used for products <strong>without a plan</strong>. Without settings, a product keeps its original behaviour.</p>';

    if (count($products) === 0) {
        return $html . _sm_billing_alert('info', 'No product with the "smartermail" server type was found.');
    }

    foreach ($products as $p) {
        $s           = _sm_getProductSettings((int) $p->id);
        $activeCount = (int) Capsule::table('tblhosting')
            ->where('packageid', $p->id)
            ->where('domainstatus', 'Active')
            ->count();
        $html .= _sm_billing_productForm($p, $s, $activeCount, $csrf);
    }
    return $html;
}


// ============================================================================
//  SORTIE — routeur + traitement des POST
// ============================================================================

function smartermail_billing_output($vars)
{
  try {
    // CSRF : jeton auto-géré en session (l'accès admin est déjà restreint).
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    if (empty($_SESSION['sm_billing_csrf'])) {
        $_SESSION['sm_billing_csrf'] = bin2hex(random_bytes(16));
    }
    $csrf   = (string) $_SESSION['sm_billing_csrf'];
    $notice = '';

    // ── Mise à jour du module : appel AJAX de la fenêtre de confirmation ────
    // Traité AVANT tout rendu, et répond en JSON (la fonction ne revient pas).
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'runupdate') {
        if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
            _sm_billing_json(['ok' => false, 'code' => 'csrf',
                'message' => 'Invalid security token. Reload the page and try again.']);
        }
        // La version CONFIRMÉE par l'admin : le serveur peut en proposer une
        // autre entre l'affichage et le clic, on refuse alors plutôt que
        // d'installer une version que personne n'a validée.
        $confirmed = (string) ($_POST['version'] ?? '');
        if (preg_match('/^[0-9]+(\.[0-9]+)*$/', $confirmed) !== 1) {
            _sm_billing_json(['ok' => false, 'code' => 'version',
                'message' => 'Version to install is missing. Reload the page and try again.']);
        }
        _sm_billing_json(_sm_updaterRun($confirmed));
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
            $notice = _sm_billing_alert('danger', 'Invalid security token. Reload the page and try again.');
        } else {
            $action = (string) ($_POST['action'] ?? '');

            if ($action === 'savepackage') {
                $pid   = (int) ($_POST['id'] ?? 0);
                $newId = _sm_savePackage($pid ?: null, $_POST);
                $notice = $newId > 0
                    ? _sm_billing_alert('success', 'Plan saved (#' . $newId . ').')
                    : _sm_billing_alert('danger', 'Save failed (missing name? See the activity log).');

            } elseif ($action === 'deletepackage') {
                $notice = _sm_deletePackage((int) ($_POST['id'] ?? 0))
                    ? _sm_billing_alert('success', 'Plan deleted.')
                    : _sm_billing_alert('danger', 'Deletion failed (see the activity log).');

            } elseif ($action === 'saveglobal') {
                $ns = [];
                foreach (['cpanel', 'plesk', 'clientspace'] as $key) {
                    $lines    = preg_split('/[\r\n,]+/', (string) ($_POST['ns_' . $key] ?? ''));
                    $ns[$key] = array_values(array_filter(
                        array_map(fn($x) => strtolower(trim($x)), $lines),
                        fn($x) => $x !== ''
                    ));
                }
                _sm_setGlobalSetting('eas_mapi_available', !empty($_POST['eas_mapi_available']));
                _sm_setGlobalSetting('provider_nameservers', $ns);
                _sm_setGlobalSetting('password_policy', [
                    'pwd_min_len'         => max(1, (int) ($_POST['pwd_min_len'] ?? 8)),
                    'pwd_require_upper'   => !empty($_POST['pwd_require_upper']),
                    'pwd_require_lower'   => !empty($_POST['pwd_require_lower']),
                    'pwd_require_digit'   => !empty($_POST['pwd_require_digit']),
                    'pwd_require_special' => !empty($_POST['pwd_require_special']),
                ]);
                $notice = _sm_billing_alert('success', 'Global settings saved.');

            } elseif ($action === 'savesettings') {
                $pid = (int) ($_POST['product_id'] ?? 0);
                $notice = ($pid > 0 && _sm_saveProductSettings($pid, $_POST))
                    ? _sm_billing_alert('success', 'Settings for product #' . $pid . ' saved.')
                    : _sm_billing_alert('danger', 'Save failed (see the activity log).');

            } elseif ($action === 'applylimits') {
                $pid = (int) ($_POST['product_id'] ?? 0);
                if ($pid > 0) {
                    $r = _sm_billing_applyLimits($pid);
                    $notice = _sm_billing_alert(
                        $r['fail'] > 0 ? 'warning' : 'success',
                        sprintf('Limits applied: %d OK, %d failed, out of %d active service(s).', $r['ok'], $r['fail'], $r['total'])
                    );
                }

            } elseif ($action === 'activatelicense') {
                $r = _sm_activationActivate((string) ($_POST['license_key'] ?? ''));
                if ($r['ok']) {
                    // Un heartbeat immédiat : sans lui, la fenêtre de mises à
                    // jour resterait vide jusqu'au prochain cron et l'admin
                    // croirait l'activation incomplète.
                    _sm_activationHeartbeat(true);
                    $notice = _sm_billing_alert('success', 'Module activated. Updates are now available.');
                } else {
                    // Les codes du serveur d'activation traduits en gestes concrets.
                    $msg = match ($r['error']) {
                        'unknown_key'           => 'Unknown key. Check what you entered, or contact your provider.',
                        'key_product_mismatch'  => 'This key belongs to another product.',
                        'key_suspended'         => 'This key is suspended. Contact your provider.',
                        'key_revoked'           => 'This key has been revoked. Contact your provider.',
                        'key_rebind_cooldown'   => 'This key is still bound to another server. '
                                                   . 'Wait for the rebind delay to end, or ask your '
                                                   . 'provider to reset the server binding.',
                        'empty key'             => 'Enter an activation key.',
                        default                 => 'Activation failed: ' . (string) ($r['error'] ?? 'unknown reason'),
                    };
                    // Rappel systématique : rien n'est cassé pour autant.
                    $notice = _sm_billing_alert('warning', $msg
                        . ' The module keeps working normally, without updates.');
                }

            } elseif ($action === 'convertproduct') {
                $pid   = (int) ($_POST['product_id'] ?? 0);
                $newId = _sm_billing_convertProduct($pid);
                $notice = $newId > 0
                    ? _sm_billing_alert('success', 'Product #' . $pid . ' converted to plan #' . $newId
                        . ' (linked to the product if no plan was selected). Review it in the "Plans" tab.')
                    : _sm_billing_alert('danger', 'Conversion failed (see the activity log).');
            }
        }
    }

    // Routage des vues.
    $view = (string) ($_GET['view'] ?? 'packages');
    if (!in_array($view, ['packages', 'global', 'products', 'license'], true)) {
        $view = 'packages';
    }

    // Après une activation réussie, on montre le résultat plutôt que de laisser
    // l'admin chercher où vérifier que ça a marché.
    if (($_POST['action'] ?? '') === 'activatelicense') {
        $view = 'license';
    }

    // Retour de la mise à jour : CETTE requête est la première à exécuter le
    // nouveau code. On confirme ce qu'elle voit réellement, plutôt que de
    // répéter ce que la requête précédente (l'ancien code) a annoncé.
    if ($view === 'license' && isset($_GET['updated'])
        && preg_match('/^[0-9]+(\.[0-9]+)*$/', (string) $_GET['updated']) === 1) {
        $wanted = (string) $_GET['updated'];
        $now    = (string) (_sm_activationStatus()['installed'] ?? '');
        $notice .= $now === $wanted
            ? _sm_billing_alert('success', 'Update complete: version ' . $wanted . ' is installed and active.')
            : _sm_billing_alert('warning', 'The files of version ' . $wanted . ' have been installed, but '
                . 'the running version is still ' . $now . '. Reload the page in a few seconds; '
                . 'if nothing changes, clear the OPcache (restart PHP-FPM).');
        if (!empty($_GET['opc']) && $now === $wanted) {
            $notice .= _sm_billing_alert('info', 'The module could not clear OPcache (opcache.restrict_api). '
                . 'If behaviour from the old version persists, restart PHP-FPM.');
        }
    }

    $body = $notice;
    if ($view === 'global') {
        $body .= _sm_billing_globalForm($csrf);

    } elseif ($view === 'products') {
        $body .= _sm_billing_productsView($csrf);

    } elseif ($view === 'license') {
        $body .= _sm_billing_licenseForm($csrf);

    } else { // packages
        $easMapiAvailable = (bool) _sm_getGlobalSetting('eas_mapi_available', true);
        if (isset($_GET['create'])) {
            $body .= _sm_billing_packageEditor(null, $csrf, $easMapiAvailable);
        } elseif (isset($_GET['edit'])) {
            $row = null;
            try {
                $row = Capsule::table('mod_sm_packages')
                    ->where('id', (int) $_GET['edit'])
                    ->where('is_deleted', 0)
                    ->first();
            } catch (\Throwable $e) {
                // repli liste ci-dessous
            }
            $body .= $row
                ? _sm_billing_packageEditor($row, $csrf, $easMapiAvailable)
                : (_sm_billing_alert('warning', 'Plan not found.') . _sm_billing_packagesList($csrf));
        } else {
            $body .= _sm_billing_packagesList($csrf);
        }
    }

    echo _sm_billing_assets()
        . '<div class="smx">'
        . _sm_billing_header($view)
        . $body
        . '</div>';

  } catch (\Throwable $e) {
      logActivity('SmarterMail [billing-addon] output EXCEPTION: ' . $e->getMessage()
          . ' @ ' . $e->getFile() . ':' . $e->getLine());
      echo '<div class="alert alert-danger"><strong>SmarterMail — Plans module error:</strong> '
          . htmlspecialchars($e->getMessage()) . '</div>';
  }
}


// ============================================================================
//  CONVERSION produit → forfait (config héritée → nouveau forfait + liaison)
// ============================================================================

/**
 * Convertit un produit (config héritée : configoptions + mod_sm_product_settings)
 * en un FORFAIT réutilisable, puis lie le produit au nouveau forfait (via
 * configoption24) UNIQUEMENT s'il n'en a pas déjà un — ne jamais écraser un choix.
 *
 * Les offres EAS/MAPI sont enregistrées à leur valeur BRUTE (co14/co15), sans le
 * repli de disponibilité globale (le forfait garde l'intention du produit).
 *
 * @param  int $productId
 * @return int Id du nouveau forfait (>0) ou 0 en cas d'échec.
 */
function _sm_billing_convertProduct(int $productId): int
{
    if ($productId <= 0) {
        return 0;
    }
    try {
        $p = Capsule::table('tblproducts')
            ->where('id', $productId)
            ->where('servertype', 'smartermail')
            ->first();
        if (!$p) {
            return 0;
        }

        $co = [];
        for ($i = 1; $i <= 24; $i++) {
            $k = 'configoption' . $i;
            $co[$k] = $p->$k ?? null;
        }

        // Config normalisée (champs non-offre + sous-forme disque via product_settings).
        $norm = _sm_legacyConfigToPackage($co, ['pid' => $productId]);
        // Les produits hérités sont TOUJOURS à l'usage (billing_model 'tiers') → 'usage'.
        $plan = 'usage';

        $data = [
            'name'                   => mb_substr('Converted — ' . (string) $p->name, 0, 190),
            'offer_eas'              => (($co['configoption14'] ?? 'on') === 'on') ? 1 : 0,
            'offer_mapi'             => (($co['configoption15'] ?? 'on') === 'on') ? 1 : 0,
            'price_eas'              => $norm['price_eas'],
            'price_mapi'             => $norm['price_mapi'],
            'price_bundle'           => $norm['price_bundle'],
            'billing_threshold_days' => (int) ($co['configoption16'] ?? 0),
            'gb_per_tier'            => max(1, (int) ($co['configoption1'] ?? 10)),
            'domain_path'            => $norm['domain_path'],
            'outbound_ip'            => $norm['outbound_ip'],
            'max_users'              => $norm['max_users'],
            'max_domain_aliases'     => $norm['max_domain_aliases'],
            'delete_on_terminate'    => $norm['delete_on_terminate'] ? 1 : 0,
            'pwd_min_len'            => $norm['pwd_min_len'],
            'pwd_require_upper'      => $norm['pwd_require_upper'] ? 1 : 0,
            'pwd_require_lower'      => 0,
            'pwd_require_digit'      => $norm['pwd_require_digit'] ? 1 : 0,
            'pwd_require_special'    => $norm['pwd_require_special'] ? 1 : 0,
            'spf_primary'            => $norm['spf_primary'],
            'spf_secondary'          => $norm['spf_secondary'],
            'autodiscover_host'      => $norm['autodiscover_host'],
            'srv_target'             => $norm['srv_target'],
            'dmarc_check'            => $norm['dmarc_check'] ? 1 : 0,
            'dmarc_rua'              => $norm['dmarc_rua'],
            'dmarc_policy'           => $norm['dmarc_policy'],
            'plan_type'              => $plan,
            'quota_gb'               => $norm['quota_gb'],
            'max_mailbox_size_gb'    => 0,
            'overage_price'          => $norm['overage_price'],
            'notify_threshold_pct'   => $norm['notify_threshold_pct'],
        ];

        $newId = _sm_savePackage(null, $data);
        if ($newId <= 0) {
            return 0;
        }

        // Lier le produit au forfait SEULEMENT s'il n'en référence pas déjà un.
        if (_sm_parsePackageId((string) ($co['configoption24'] ?? '')) <= 0) {
            Capsule::table('tblproducts')->where('id', $productId)->update(['configoption24' => (string) $newId]);
        }
        logActivity('SmarterMail [plans] Product #' . $productId . ' converted to plan #' . $newId . '.');
        return $newId;
    } catch (\Throwable $e) {
        logActivity('SmarterMail [plans] conversion of product #' . $productId . ' failed: ' . $e->getMessage());
        return 0;
    }
}
