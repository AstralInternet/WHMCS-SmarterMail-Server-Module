{* SmarterMail — Tableau de bord client *}

{if $domainNotReady}

<div style="max-width:560px;margin:30px auto;background:#fff;border:1px solid #e0e0e0;border-radius:8px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.06);">
  <div style="background:linear-gradient(135deg,#2c3e50 0%,#3d5166 100%);padding:18px 22px;display:flex;align-items:center;gap:12px;">
    <i class="fa fa-envelope-o fa-lg" style="color:rgba(255,255,255,.7);"></i>
    <span style="color:#fff;font-size:15px;font-weight:700;">{$lang.domain_not_ready_title}</span>
  </div>
  <div style="padding:24px 28px;">
    <p style="font-size:13px;color:#555;margin:0 0 14px;line-height:1.7;">
      {*
       * Pas de modificateur |escape ici — Smarty 3 n'échappe pas par défaut,
       * donc <strong> et <br> dans la valeur de langue s'affichent correctement.
       * |escape:'html':false encodait les balises (affichage littéral) et
       * |nofilter n'est pas disponible dans cette version de Smarty/WHMCS.
       *}
      {$lang.domain_not_ready_msg|replace:'{$domain}':$domain}
    </p>
    <div style="background:#e8eaf6;border-radius:6px;padding:14px 16px;display:flex;align-items:flex-start;gap:12px;">
      <i class="fa fa-ticket fa-lg" style="color:#3949ab;margin-top:2px;flex-shrink:0;"></i>
      <div>
        <strong style="font-size:13px;color:#3949ab;">{$lang.domain_not_ready_cta}</strong><br>
        <span style="font-size:12px;color:#555;">{$lang.domain_not_ready_sub}</span>
      </div>
    </div>
  </div>
</div>

{elseif $error}
<div class="alert alert-danger">
  <i class="fa fa-exclamation-triangle"></i> <strong>{$lang.err_label}</strong> {$error|escape}
</div>
{else}

{*
 * ── Fonction Smarty réutilisable : smCopyField ───────────────────────────────
 *
 * Génère un champ DNS copiable (input texte ou textarea) avec un bouton "Copier".
 * Utilisé 16 fois dans le guide DNS — défini ici en une seule fois pour éviter
 * la duplication de code et les problèmes de chemin d'include Smarty.
 *
 * POURQUOI une {function} plutôt qu'un {include} ?
 *   {include file='...'} résout le chemin depuis le répertoire du thème WHMCS,
 *   pas depuis le module. Le chemin '../smartermail/templates/...' est invalide
 *   dans ce contexte et lève une erreur Smarty au rendu.
 *   Une {function} est définie et résolue dans le même fichier — aucun chemin
 *   externe n'est impliqué.
 *
 * Paramètres (passés via {call name="smCopyField" ...}) :
 *   fieldId    {string} — ID HTML unique de l'élément (ex: 'cp-dkim-host').
 *                         Doit être unique dans la page car smCopy() cible par ID.
 *                         Chaque onglet utilise son propre préfixe (cp/pl/cl/ge).
 *   fieldValue {string} — Valeur à afficher et à copier.
 *                         Smarty applique |escape automatiquement sur les attributs.
 *   isTextarea {bool}   — true → <textarea rows="3"> (pour les longues valeurs DKIM)
 *                         false (défaut) → <input type="text"> (host, mécanisme SPF)
 *
 * SÉCURITÉ : fieldValue est échappé via |escape dans chaque attribut value= et
 *            dans le contenu du textarea pour prévenir toute injection XSS,
 *            même si la valeur provient d'une source externe (API SmarterMail).
 *}
{function name="smCopyField" fieldId="" fieldValue="" isTextarea=false}
<div class="sm-dns-copy-wrap">
  {if $isTextarea}
    {* Textarea pour les valeurs longues — ex: clé publique DKIM (v=DKIM1; k=rsa; p=...) *}
    <textarea id="{$fieldId|escape}"
              rows="3"
              readonly
              aria-label="{$fieldId|escape}">{$fieldValue|escape}</textarea>
  {else}
    {* Input texte pour les valeurs courtes — ex: hôte DKIM, mécanisme SPF *}
    <input type="text"
           id="{$fieldId|escape}"
           readonly
           value="{$fieldValue|escape}"
           aria-label="{$fieldId|escape}">
  {/if}
  {*
   * Bouton copier — type="button" obligatoire pour ne pas soumettre le formulaire
   * parent (toggle DKIM) si ce champ se trouve à l'intérieur d'un <form>.
   * smCopy() change temporairement l'icône en ✓ après la copie.
  *}
  <button type="button"
          class="sm-copy-btn"
          onclick="smCopy('{$fieldId|escape}', this)"
          title="{$lang.btn_copy|escape}">
    <i class="fa fa-copy"></i>
  </button>
</div>
{/function}

<style>
{literal}
.sm-card{background:#fff;border:1px solid #e0e0e0;border-radius:6px;margin-bottom:18px;overflow:hidden;text-align:left;align-self:stretch;width:100%}
/* Force l'alignement à gauche dans toutes les cartes ".sm-card" du
   tableau de bord (Statistiques + Information du service).
   Le thème WHMCS parent enveloppe nos cartes dans un conteneur
   flex (col-md-* en flex-column) qui, par défaut, peut pousser les
   éléments vers la fin (flex-end) selon le thème actif. text-align ne
   suffit pas pour réaligner des éléments flex enfants : il faut
   explicitement leur donner justify-content:flex-start ET align-items:
   flex-start pour neutraliser tout flex-end hérité.
   Scope limité aux deux cartes de la première rangée (Stats/Info) en
   passant par les sélecteurs internes — les autres cartes du tableau
   de bord (DNS, comptes courriel) ne sont pas affectées. */
.sm-card-header{background:#f7f8fa;border-bottom:1px solid #e0e0e0;padding:10px 16px;font-weight:600;font-size:13px;color:#444;display:flex;align-items:center;gap:8px;justify-content:flex-start;text-align:left}
.sm-card-body{padding:14px 16px;text-align:left}
/* Rangées Stats : flex avec label à gauche + valeur qui remplit le reste */
.sm-stat-row{justify-content:flex-start}
.sm-stat-value{justify-content:flex-start}
/* Rangées Info : même contrainte, mais .sm-info-value n'est pas flex
   à l'origine — on le force pour pouvoir y appliquer flex-start. */
.sm-info-row{justify-content:flex-start}
.sm-info-value{display:flex;justify-content:flex-start;align-items:flex-start;flex-wrap:wrap}
.sm-domain-header{background:linear-gradient(135deg,#2c3e50 0%,#3d5166 100%);color:#fff;border-radius:6px;padding:14px 18px;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px}
.sm-domain-name{font-size:18px;font-weight:700;letter-spacing:.3px}
.sm-domain-name i{margin-right:8px;opacity:.8}
.sm-stat-row{display:flex;align-items:center;padding:6px 0;border-bottom:1px solid #f2f2f2;font-size:13px}
.sm-stat-row:last-child{border-bottom:none}
.sm-stat-label{color:#777;width:170px;flex-shrink:0;display:flex;align-items:center;gap:7px}
.sm-stat-label i{width:14px;text-align:center;color:#aaa}
.sm-stat-value{color:#222;font-weight:500;flex:1;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
/* (Étape 4) Jauge de quota disque */
.sm-quota{margin:2px 0 14px}
.sm-quota-head{display:flex;justify-content:space-between;align-items:baseline;font-size:12px;color:#777;margin-bottom:4px;gap:8px}
.sm-quota-nums{font-weight:600;color:#444;white-space:nowrap}
.sm-quota-bar{height:8px;background:#eee;border-radius:4px;overflow:hidden}
.sm-quota-fill{height:100%;border-radius:4px;transition:width .3s}
.sm-quota-fill.ok{background:#27ae60}
.sm-quota-fill.warn{background:#f39c12}
.sm-quota-fill.over{background:#e74c3c}
.sm-quota-msg{margin-top:6px;font-size:12px;padding:6px 10px;border-radius:4px;line-height:1.4}
.sm-quota-msg.sm-quota-warn{background:#fff8e1;color:#8a6d3b;border:1px solid #f5e0a3}
.sm-quota-msg.sm-quota-over{background:#fdecea;color:#a94442;border:1px solid #f5c6c2}
.sm-info-row{display:flex;align-items:flex-start;padding:5px 0;border-bottom:1px solid #f2f2f2;font-size:13px}
.sm-info-row:last-child{border-bottom:none}
.sm-info-label{color:#888;width:150px;flex-shrink:0;font-size:12px}
.sm-info-value{color:#222;font-weight:500;flex:1}
.sm-badge{display:inline-block;padding:2px 10px;border-radius:10px;font-size:12px;font-weight:600}
.sm-badge.success{background:#e8f5e9;color:#2e7d32}.sm-badge.warning{background:#fff8e1;color:#f57f17}
.sm-badge.danger{background:#fce4ec;color:#c62828}.sm-badge.info{background:#e3f2fd;color:#1565c0}
.sm-badge.default{background:#f5f5f5;color:#555}

/* ── DNS status indicators ─────────────────────────────────────────── */
.sm-dns-ok{color:#2e7d32;font-weight:600;display:inline-flex;align-items:center;gap:5px}
.sm-dns-err{color:#c62828;font-weight:600;display:inline-flex;align-items:center;gap:5px}
.sm-dns-standby{color:#e65100;font-weight:600;display:inline-flex;align-items:center;gap:5px}
.sm-dns-na{color:#aaa;display:inline-flex;align-items:center;gap:5px}
.sm-dns-btn{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border:1px solid #ccc;border-radius:3px;font-size:11px;font-weight:600;cursor:pointer;background:#fff;color:#555;transition:background .12s;margin-left:2px}
.sm-dns-btn:hover{background:#f5f5f5;color:#333}
.sm-dns-btn.ok{color:#2e7d32;border-color:#a5d6a7}.sm-dns-btn.ok:hover{background:#e8f5e9}
.sm-dns-btn.err{color:#c62828;border-color:#ef9a9a}.sm-dns-btn.err:hover{background:#fce4e4}
.sm-dns-btn.standby{color:#e65100;border-color:#ffcc80}.sm-dns-btn.standby:hover{background:#fff3e0}

/* ── Table liste comptes ────────────────────────────────────────────── */
.sm-table-wrap{border:1px solid #e0e0e0;border-radius:4px;overflow:hidden}
/* flex-wrap:nowrap + align-items:stretch : toutes les cellules ont la même hauteur */
.sm-list-header,.sm-user-row{display:flex;flex-wrap:nowrap;align-items:stretch;border-bottom:1px solid #f0f0f0}
.sm-list-header{background:#f7f8fa;border-bottom:2px solid #e0e0e0}
.sm-user-row:last-child{border-bottom:none}
.sm-user-row:hover{background:#fafafa}
/* Padding uniforme 8px sur toutes les cellules de données */
/* Colonne type : icône boîte courriel ou redirection — largeur fixe compacte */
.sm-col-type{flex:0 0 36px;padding:8px 8px;display:flex;align-items:center;justify-content:center}
.sm-col-email{flex:3;min-width:0;padding:8px 12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:flex;align-items:center}
.sm-col-alias{flex:2;min-width:0;padding:8px 12px;display:flex;align-items:center;flex-wrap:wrap;gap:3px}
.sm-col-fwd{flex:2;min-width:0;padding:8px 12px;display:flex;align-items:center;flex-wrap:wrap}
.sm-col-size{flex:0 0 80px;padding:8px 12px;display:flex;align-items:center;justify-content:flex-end;font-size:12px;color:#555;font-variant-numeric:tabular-nums}
.sm-col-proto{flex:0 0 110px;padding:8px 10px;display:flex;align-items:center;gap:4px;flex-wrap:wrap}
.sm-col-action{flex:0 0 88px;padding:8px 10px;display:flex;align-items:center;justify-content:flex-end}
/* En-tête : padding:0 sur la cellule, le bouton apporte son propre padding */
.sm-list-header .sm-col-email,
.sm-list-header .sm-col-alias,
.sm-list-header .sm-col-fwd,
.sm-list-header .sm-col-size,
.sm-list-header .sm-col-action{padding:0}
/* Proto header : texte statique, on garde le padding de la cellule */
.sm-list-header .sm-col-proto{font-size:11px;font-weight:600;color:#555}
.sm-proto-badge{display:inline-flex;align-items:center;gap:3px;padding:1px 6px;border-radius:3px;font-size:10px;font-weight:700;line-height:1.6}
.sm-proto-badge.eas{background:#e8f5e9;color:#2e7d32}
.sm-proto-badge.mapi{background:#e8eaf6;color:#3949ab}
/* Bouton de tri : prend toute la hauteur de la cellule header */
.sm-sort-btn{background:none;border:none;padding:8px 12px;cursor:pointer;font-size:12px;font-weight:600;color:#555;display:flex;align-items:center;gap:3px;width:100%;height:100%;text-align:left}
.sm-sort-btn:hover{color:#222;background:#eff0f1}
.sm-sort-icon{font-size:10px;color:#bbb}
.sm-sort-btn.active{color:#3949ab}
.sm-sort-btn.active .sm-sort-icon{color:#3949ab}
/* Bouton taille : aligné à droite */
#sort-size{justify-content:flex-end}
.sm-tag{display:inline-block;background:#e8eaf6;color:#3949ab;border-radius:3px;padding:1px 7px;font-size:11px;margin:1px 2px 1px 0}
.sm-tag-fwd{background:#e8f5e9;color:#2e7d32}
.sm-empty{color:#ddd}
.sm-no-results{text-align:center;padding:30px;color:#aaa}
.sm-toolbar{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px;align-items:center;justify-content:space-between}
.sm-toolbar-search{flex:0 0 auto;display:flex;align-items:center;gap:6px}
.sm-toolbar-search label{font-size:12px;color:#888;white-space:nowrap}
.sm-toolbar-search input{width:200px;padding:5px 10px;border:1px solid #ddd;border-radius:4px;font-size:13px}
.sm-toolbar-right{flex:0 0 auto;display:flex;align-items:center;gap:6px}
.sm-toolbar-right label{font-size:12px;color:#888;white-space:nowrap}
.sm-toolbar-right select{padding:5px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;background:#fff}

/* (Casse mobile) Générateur DMARC — grilles en CLASSES surchargeable par media
   query (les styles inline ne le sont pas) : empilées en 1 colonne sous 600 px. */
.sm-dmarc-row{display:grid;gap:12px}
.sm-dmarc-row.g2{grid-template-columns:1fr 1fr}
.sm-dmarc-row.g3{grid-template-columns:1fr 1fr 1fr}
@media(max-width:600px){
  .sm-dmarc-row.g2,.sm-dmarc-row.g3{grid-template-columns:1fr}
  /* Barre d'outils : chaque groupe pleine largeur + champ recherche extensible */
  .sm-toolbar-search,.sm-toolbar-right{flex:1 1 100%;justify-content:space-between}
  .sm-toolbar-search input{flex:1;width:auto}
}
.sm-pagination{display:flex;gap:3px;align-items:center;justify-content:center;padding:10px 0 4px;flex-wrap:wrap}
.sm-page-btn{min-width:30px;height:26px;padding:0 7px;border:1px solid #ddd;border-radius:4px;background:#fff;font-size:12px;cursor:pointer;line-height:1}
.sm-page-btn:hover:not([disabled]):not(.active){background:#f5f5f5}
.sm-page-btn.active{background:#3949ab;color:#fff;border-color:#3949ab;font-weight:600}
.sm-page-btn[disabled]{opacity:.4;cursor:default}
.sm-page-ellipsis{font-size:12px;color:#aaa;padding:0 3px}

/* ── Boutons standardisés du module ──────────────────────────────────── */
/* Définis ici pour être disponibles dans les modales de clientarea.tpl.  */
/* Les mêmes classes sont utilisées dans adduser, edituser, etc.         */
.sm-btn-add{display:inline-flex;align-items:center;gap:5px;background:#fff;border:1px dashed #3949ab;color:#3949ab;border-radius:4px;padding:5px 12px;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s}
.sm-btn-add:hover{background:#3949ab;color:#fff;border-style:solid}
.sm-btn-cancel{background:#fff;color:#555;border:1px solid #ddd;padding:8px 16px;border-radius:4px;font-size:13px;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
.sm-btn-cancel:hover{background:#f5f5f5;color:#333}
.sm-btn-create{color:#fff;border:none;padding:8px 20px;border-radius:4px;font-size:13px;cursor:pointer;display:inline-flex;align-items:center;gap:6px;background:#aaa;transition:background .2s}
.sm-btn-create.ready{background:#27ae60}
.sm-btn-create.ready:hover{background:#219a52}
.sm-btn-del{background:#fff;color:#e74c3c;border:1px solid #e74c3c;padding:8px 16px;border-radius:4px;font-size:13px;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
.sm-btn-del:hover{background:#fce4e4}

/* ── Kit modale centralisé dans _sm_styles.css (hook). Surcharges locales ci-dessous. ── */
.sm-mbox{background:#fff;border-radius:8px;width:100%;max-width:680px;margin:16px;box-shadow:0 8px 32px rgba(0,0,0,.2);animation:smFadeIn .18s ease;overflow:hidden}
.sm-mbox.sm-mbox-sm{max-width:460px}
.sm-mhead.dark{background:#2c3e50;border-bottom:none}
.sm-mhead.dark h4,.sm-mhead.dark .sm-mclose{color:#fff}
.sm-mhead.green{background:#1b5e20;border-bottom:none}
.sm-mhead.green h4,.sm-mhead.green .sm-mclose{color:#fff}
.sm-mhead.red{background:#b71c1c;border-bottom:none}
.sm-mhead.red h4,.sm-mhead.red .sm-mclose{color:#fff}
.sm-mhead.orange{background:#e65100;border-bottom:none}
.sm-mhead.orange h4,.sm-mhead.orange .sm-mclose{color:#fff}
.sm-mfg{margin-bottom:14px}
.sm-mfg:last-child{margin-bottom:0}
.sm-record-wrap{display:flex;gap:0}
.sm-record-wrap textarea,.sm-record-wrap input[type="text"]{flex:1;font-family:monospace;font-size:12px;background:#f7f8fa;border:1px solid #ddd;border-right:none;border-radius:4px 0 0 4px;padding:8px 10px;resize:none}
.sm-record-wrap .sm-copy-btn{padding:0 12px;border:1px solid #ddd;border-radius:0 4px 4px 0;background:#f7f8fa;cursor:pointer;font-size:13px;color:#555;display:flex;align-items:center}
.sm-record-wrap .sm-copy-btn:hover{background:#eee}
.sm-info-alert{background:#e3f2fd;border:1px solid #90caf9;border-radius:4px;padding:8px 12px;font-size:12px;color:#1565c0;margin-top:12px}
.sm-warn-alert{background:#fff8e1;border:1px solid #ffe082;border-radius:4px;padding:8px 12px;font-size:12px;color:#f57f17;margin-top:12px}

@media(max-width:600px){
  .sm-list-header .sm-col-alias,.sm-list-header .sm-col-fwd,
  .sm-list-header .sm-col-size,.sm-list-header .sm-col-proto,.sm-list-header .sm-col-action{display:none}
  .sm-col-alias,.sm-col-fwd,.sm-col-size,.sm-col-proto{display:none}
  /* sm-col-type reste visible sur mobile — l'icône est utile même en petit écran */
  .sm-list-header .sm-col-email{flex:1}
}
@media(max-width:767px){
  .sm-domain-header{flex-direction:column;align-items:flex-start}
  .sm-stat-label,.sm-info-label{width:130px;font-size:12px}
}

/* ── Bouton bascule DKIM (toggle switch) ──────────────────────────────── */
/* Le toggle est un bouton stylisé en interrupteur on/off.                 */
/* Il contient un "knob" (pastille) qui se déplace selon l'état.           */
.sm-toggle-btn{
  display:inline-flex;align-items:center;position:relative;
  width:40px;height:22px;border-radius:11px;border:none;cursor:pointer;
  background:#ccc;transition:background .2s;padding:0;vertical-align:middle;
  flex-shrink:0;
}
/* État actif (DKIM activé) : fond vert */
.sm-toggle-btn.active{background:#2e7d32}
/* Pastille blanche du toggle */
.sm-toggle-knob{
  display:block;width:18px;height:18px;border-radius:50%;
  background:#fff;position:absolute;left:2px;top:2px;
  transition:transform .2s;box-shadow:0 1px 3px rgba(0,0,0,.3);
}
/* Déplacement de la pastille quand actif */
.sm-toggle-btn.active .sm-toggle-knob{transform:translateX(18px)}

/* ── Guide DNS — Onglets ────────────────────────────────────────────────── */
/* Barre d'onglets horizontale au-dessus du contenu */
.sm-dns-tabs{
  display:flex;border-bottom:2px solid #e0e0e0;
  background:#f7f8fa;flex-wrap:wrap;
}
/* Bouton d'onglet individuel */
.sm-dns-tab-btn{
  background:none;border:none;border-bottom:2px solid transparent;
  padding:10px 16px;font-size:13px;font-weight:600;color:#888;
  cursor:pointer;margin-bottom:-2px;transition:color .15s,border-color .15s;
  display:flex;align-items:center;gap:6px;
}
.sm-dns-tab-btn:hover{color:#3949ab}
/* Onglet actif : soulignement bleu */
.sm-dns-tab-btn.active{color:#3949ab;border-bottom-color:#3949ab}

/* Panneau de contenu d'un onglet — caché par défaut */
.sm-dns-tab-pane{display:none}
/* Panneau actif — visible */
.sm-dns-tab-pane.active{display:block}

/* Corps du guide : marges internes confortables */
.sm-dns-guide-body{padding:20px 22px 10px}

/* Titre principal du guide (h3) */
.sm-dns-guide-title{
  font-size:14px;font-weight:700;color:#2c3e50;
  margin:0 0 14px;padding-bottom:8px;border-bottom:1px solid #f0f0f0;
}

/* Section DKIM ou SPF à l'intérieur d'un onglet */
.sm-dns-section{
  margin-top:16px;padding-top:14px;border-top:1px solid #f0f0f0;
}
/* Titre de section (h4) */
.sm-dns-section-title{
  font-size:13px;font-weight:700;color:#3949ab;margin:0 0 10px;
}

/* Listes numérotées / à puces du guide */
.sm-dns-steps{
  font-size:13px;color:#444;line-height:1.8;
  padding-left:22px;margin:6px 0 10px;
}
.sm-dns-steps li{margin-bottom:4px}

/* Bloc conditionnel (✅ existe / ❌ n'existe pas) */
.sm-dns-cond-block{
  border-radius:6px;padding:12px 14px;margin:10px 0;font-size:13px;
}
.sm-dns-cond-block.ok{background:#e8f5e9;border:1px solid #c8e6c9}
.sm-dns-cond-block.err{background:#fff8e1;border:1px solid #ffe082}
/* Libellé en gras du bloc conditionnel */
.sm-dns-cond-label{
  display:block;font-size:12px;font-weight:700;margin-bottom:8px;
}

/* Champ copiable (input ou textarea + bouton copier) */
.sm-dns-copy-wrap{
  display:flex;margin-top:6px;margin-bottom:4px;gap:0;
}
.sm-dns-copy-wrap input,.sm-dns-copy-wrap textarea{
  flex:1;font-family:monospace;font-size:12px;
  background:#f7f8fa;border:1px solid #ddd;
  border-right:none;border-radius:4px 0 0 4px;
  padding:6px 10px;resize:none;color:#333;
}
.sm-dns-copy-wrap .sm-copy-btn{
  padding:0 12px;border:1px solid #ddd;border-radius:0 4px 4px 0;
  background:#f7f8fa;cursor:pointer;font-size:13px;color:#555;
  display:flex;align-items:center;white-space:nowrap;
}
.sm-dns-copy-wrap .sm-copy-btn:hover{background:#eee}

/* Pied de page du guide — avertissement propagation DNS */
.sm-dns-guide-footer{
  background:#fff3e0;border-top:1px solid #ffe0b2;
  padding:10px 18px;font-size:12px;color:#e65100;
  flex-shrink:0;  /* reste toujours visible en bas de la modale */
}

/* ── Bouton-lien "Comment configurer vos DNS" ──────────────────────────── */
/* Aspect discret de lien, mais accessibilité d'un bouton (pas de navigation) */
.sm-dns-card-header{
  display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;
  padding:10px 16px;cursor:pointer;user-select:none;
  background:#f7f8fa;border-bottom:1px solid #e0e0e0;
  border-radius:6px 6px 0 0;
}
.sm-dns-card-header:hover{background:#f0f1f3}
.sm-dns-card-left{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.sm-dns-card-pills{display:flex;gap:5px}
.sm-dns-card-right{display:flex;align-items:center;gap:10px;font-size:13px;font-weight:600;color:#444}
.sm-dns-pill{display:inline-flex;align-items:center;gap:3px;padding:2px 8px;border-radius:20px;font-size:10px;font-weight:700;letter-spacing:.3px;text-transform:uppercase;transition:opacity .2s}
.sm-dns-pill.ok{background:#e8f5e9;color:#2e7d32}
.sm-dns-pill.warn{background:#fff8e1;color:#f57f17}
.sm-dns-pill.err{background:#fce4e4;color:#c62828}
.sm-dns-pill.na{background:#f5f5f5;color:#9e9e9e}
.sm-dns-pill.loading{background:#e3f2fd;color:#1565c0;animation:smPulse 1.2s ease-in-out infinite}
@keyframes smPulse{0%,100%{opacity:1}50%{opacity:.5}}
/* Bouton "Actualiser" — placé dans la barre de titre de la carte DNS */
.sm-dns-refresh-btn{
  background:#fff;border:1px solid #ddd;color:#555;
  padding:3px 10px 3px 8px;border-radius:4px;font-size:11px;font-weight:600;
  cursor:pointer;display:inline-flex;align-items:center;gap:4px;
  transition:all .15s;
}
.sm-dns-refresh-btn:hover{background:#f5f5f5;color:#333;border-color:#ccc}
.sm-dns-refresh-btn[disabled]{opacity:.6;cursor:wait}
.sm-dns-refresh-btn.spinning .fa-refresh{animation:smSpin 1s linear infinite}
@keyframes smSpin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}
.sm-dns-card-toggle{color:#aaa;font-size:14px;transition:transform .2s;flex-shrink:0}
.sm-dns-card-toggle.open{transform:rotate(180deg)}
.sm-dns-card-body{overflow:hidden;transition:max-height .3s ease}
.sm-dns-card-body.collapsed{max-height:0 !important}
/* Texte explicatif global au-dessus de la grille */
.sm-dns-explain{
  padding:10px 16px;background:#f9fafb;border-bottom:1px solid #f0f0f0;
  font-size:12px;color:#666;line-height:1.5;
}
.sm-dns-explain i{color:#3949ab;margin-right:4px}
.sm-dns-checked-at{display:block;margin-top:4px;font-size:11px;color:#aaa}
/* Grille 2×2 des mini-cartes — responsive : passe en 1 colonne sous 600px */
.sm-dns-grid{
  display:grid;grid-template-columns:1fr 1fr;gap:0;
  padding:12px;
}
@media(max-width:600px){.sm-dns-grid{grid-template-columns:1fr}}
/* Mini-carte d'enregistrement DNS individuelle */
.sm-dns-mini{
  border:1px solid #e8e8e8;border-radius:5px;padding:10px 12px;
  background:#fff;display:flex;flex-direction:column;gap:6px;
  margin:4px;border-left-width:3px;transition:border-color .2s;
}
.sm-dns-mini.sm-dns-mini-ok      {border-left-color:#2e7d32}
.sm-dns-mini.sm-dns-mini-warn    {border-left-color:#f57f17}
.sm-dns-mini.sm-dns-mini-err     {border-left-color:#c62828}
.sm-dns-mini.sm-dns-mini-na      {border-left-color:#bdbdbd}
/* Note : pas de classe .sm-dns-mini-loading. Pendant la vérification AJAX,
   seule la pill du haut affiche l'animation pulse — les 4 mini-cartes
   restent en état neutre (border-left grise via .sm-dns-mini-na) avec un
   simple texte "Vérification…" en bleu italique pour indiquer l'attente.
   Évite la cacophonie visuelle de 4 tuiles + 4 pills qui pulsent en même
   temps au premier chargement. */
.sm-dns-mini-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.sm-dns-mini-title{font-size:12px;font-weight:700;color:#333;display:inline-flex;align-items:center;gap:6px}
.sm-dns-mini-title i{color:#888}
.sm-dns-mini-status{font-size:11px;font-weight:600;color:#666}
.sm-dns-mini-ok      .sm-dns-mini-status{color:#2e7d32}
.sm-dns-mini-warn    .sm-dns-mini-status{color:#f57f17}
.sm-dns-mini-err     .sm-dns-mini-status{color:#c62828}
.sm-dns-mini-na      .sm-dns-mini-status{color:#9e9e9e}
.sm-dns-mini-body{font-size:12px;color:#555;line-height:1.6;flex:1}
.sm-dns-mini-line{display:flex;align-items:center;gap:6px}
.sm-dns-mini-line code{font-size:11px;background:#f7f8fa;padding:1px 6px;border-radius:3px}
.sm-dns-mini-note{font-size:11px;color:#888;font-style:italic;margin-top:2px}
.sm-dns-mini-actions{display:flex;align-items:center;gap:6px;margin-top:4px;flex-wrap:wrap}

/* ── Panneau DNS unifié : sections (1 par enregistrement) dans une modale ──── */
.sm-dns-records-scroll{max-height:70vh;overflow-y:auto}
.sm-dns-rec-section{border-bottom:1px solid #eee}
.sm-dns-rec-section:last-child{border-bottom:none}
.sm-dns-rec-title{margin:0;padding:14px 18px 0;font-size:14px;font-weight:700;color:#2c3e50;display:flex;align-items:center;gap:8px;scroll-margin-top:6px}
/* Surbrillance brève de la section ciblée quand on ouvre le panneau via une mini-carte */
.sm-dns-rec-flash{animation:smDnsRecFlash 1.3s ease}
@keyframes smDnsRecFlash{0%,100%{background:transparent}18%{background:#fff8e1}}
/* Petites icônes de sous-statut (Autodiscover : CNAME présent / SRV présent) */
.sm-dns-sub-icon{display:inline-flex;align-items:center;font-size:11px}
.sm-dns-sub-icon.ok i{color:#2e7d32}
.sm-dns-sub-icon.err i{color:#c62828}
/* Bulle d'aide (i) — placée à droite d'un label pour expliquer un champ
   sans prendre de hauteur sous le champ. Le texte d'aide est servi via
   l'attribut title (tooltip natif du navigateur — accessible et sans JS). */
.sm-help-i{
  display:inline-flex;align-items:center;justify-content:center;
  width:14px;height:14px;border-radius:50%;
  background:#e8eaf6;color:#3949ab;
  font-size:10px;font-weight:700;font-style:normal;
  margin-left:5px;cursor:help;flex-shrink:0;
  vertical-align:middle;
}
.sm-help-i:hover{background:#3949ab;color:#fff}
/* Variante "dark" pour les en-têtes de modale en .sm-mhead.dark
   (texte blanc sur fond bleu foncé) */
.sm-help-i.dark{background:rgba(255,255,255,.2);color:#fff}
.sm-help-i.dark:hover{background:rgba(255,255,255,.4);color:#fff}

/* Carte d'enregistrement DNS dans une modale — sépare visuellement les
   blocs (CNAME, SRV, etc.) avec une bordure et un en-tête coloré subtil. */
.sm-record-card{
  border:1px solid #e0e0e0;border-radius:6px;overflow:hidden;
  margin-bottom:14px;background:#fff;
}
.sm-record-card:last-child{margin-bottom:0}
.sm-record-card-head{
  background:#f7f8fa;border-bottom:1px solid #e8e8e8;
  padding:8px 12px;display:flex;align-items:center;justify-content:space-between;
  font-size:12px;font-weight:700;color:#444;
}
.sm-record-card-head .sm-rc-state{
  font-size:11px;font-weight:600;display:inline-flex;align-items:center;gap:4px;
}
.sm-record-card-head .sm-rc-state.ok{color:#2e7d32}
.sm-record-card-head .sm-rc-state.err{color:#c62828}
.sm-record-card-body{padding:10px 12px}

/* Grille SRV : Priorité 20% — Poids 20% — Port 20% — Cible 40%
   La cible étant la valeur la plus longue, elle reçoit la plus large
   colonne (2fr = 40%). Les 3 valeurs numériques courtes (1fr chacune
   = 20%) tiennent confortablement à gauche. */
.sm-srv-grid{
  display:grid;grid-template-columns:1fr 1fr 1fr 2fr;gap:8px;
}
/* Sur écran étroit, repli en 2x2 pour garder les inputs lisibles
   (les valeurs SRV peuvent dépasser dans des colonnes très étroites). */
@media(max-width:560px){
  .sm-srv-grid{grid-template-columns:1fr 1fr}
}
.sm-billing-detail-btn{
  background:none;border:none;padding:0 4px;cursor:pointer;
  color:#3949ab;font-size:14px;vertical-align:middle;line-height:1;
}
.sm-billing-detail-btn:hover{color:#1a237e;}
.sm-billing-detail-line{display:flex;justify-content:space-between;align-items:baseline;padding:3px 0;font-size:13px}
.sm-billing-detail-line .sm-bd-email{color:#333;flex:1}
.sm-billing-detail-line .sm-bd-range{font-size:11px;color:#888;margin:0 8px;font-style:italic}
.sm-billing-detail-line .sm-bd-price{font-weight:600;color:#2c3e50;white-space:nowrap}
.sm-billing-detail-section{margin-top:14px}
.sm-billing-detail-section h5{font-size:12px;font-weight:700;color:#666;text-transform:uppercase;letter-spacing:.5px;margin:0 0 6px;padding-bottom:4px;border-bottom:1px solid #f0f0f0}
.sm-bd-deleted{color:#aaa;font-style:italic;text-decoration:line-through}
.sm-bd-grace{color:#f39c12}
.sm-billing-detail-total{margin-top:14px;padding-top:10px;border-top:2px solid #e0e0e0;display:flex;justify-content:space-between;font-weight:700;font-size:14px}
.sm-billing-period{font-size:11px;color:#aaa;margin-bottom:14px}
/* ── Légende de la liste des adresses ─────────────────────────────────── */
.sm-list-legend{display:flex;gap:16px;padding:8px 14px;border-top:1px solid #f0f0f0;font-size:11px;color:#888;flex-wrap:wrap}
.sm-list-legend-item{display:inline-flex;align-items:center;gap:5px}
/* Icône boîte courriel — bleu discret */
.sm-icon-mailbox{color:#3949ab;font-size:13px}
/* Lien webmail : enveloppe l'icône fa-inbox dans un <a> cliquable.
   Hérite la couleur de l'icône, ajoute un effet hover subtil.
   Le curseur pointer signale l'interaction au client. */
.sm-webmail-link{color:inherit;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;transition:opacity .15s}
.sm-webmail-link:hover{opacity:.7}
.sm-webmail-link:hover .sm-icon-mailbox{color:#1a237e}
/* Icône redirection autonome — vert discret */
.sm-icon-redirect{color:#2e7d32;font-size:13px}
.sm-dns-guide-link{
  background:none;border:none;padding:0;cursor:pointer;
  font-size:12px;color:#3949ab;display:inline-flex;align-items:center;gap:5px;
  text-underline-offset:2px;
}
.sm-dns-guide-link:hover{color:#1a237e;}

/* ── Modale guide DNS — hauteur max 80% écran ──────────────────────────── */
/* sm-mbox-guide surcharge sm-mbox pour un max-width plus large et la gestion */
/* du défilement interne. La modale est flex pour fixer header/footer.        */
.sm-mbox-guide{
  max-width:720px;
  display:flex;
  flex-direction:column;
  max-height:80vh;  /* jamais plus de 80% de la hauteur de l'écran */
}
/* Zone défilable entre l'en-tête et le pied de page */
.sm-dns-guide-scroll{
  overflow-y:auto;
  flex:1;          /* prend tout l'espace disponible entre header et footer */
  min-height:0;    /* nécessaire pour que flex+overflow fonctionne dans certains navigateurs */
}
/* Barre d'onglets sticky dans la zone défilable — reste visible en scrollant */
.sm-dns-guide-scroll .sm-dns-tabs{
  position:sticky;
  top:0;
  z-index:10;
  background:#f7f8fa;
  border-bottom:2px solid #e0e0e0;
}

@media(max-width:600px){
  .sm-dns-tab-btn{padding:8px 10px;font-size:12px}
  .sm-dns-guide-body{padding:14px 14px 8px}
  .sm-mbox-guide{max-height:90vh}  /* plus d'espace sur mobile */
}

/* ── Alias de domaine — Styles spécifiques ───────────────────────────── */
/* La carte utilise .sm-card / .sm-card-header / .sm-card-body existants. */
/* Seuls les éléments propres aux alias de domaine ont des styles dédiés. */

/* Conteneur des pills + bouton ajout */
.sm-da-pills{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
/* Pill individuel — accent indigo #3949ab cohérent avec le module */
.sm-da-pill{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#e8eaf6;color:#3949ab;transition:background .12s}
.sm-da-pill:hover{background:#c5cae9}
/* Bouton × dans le pill */
.sm-da-pill-x{display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:50%;background:transparent;border:none;color:#c62828;font-size:13px;font-weight:700;cursor:pointer;line-height:1;padding:0;transition:background .12s}
.sm-da-pill-x:hover{background:rgba(198,40,40,.12)}
/* Message état vide */
.sm-da-empty{color:#aaa;font-size:12px;font-style:italic;margin:0}
/* Nom de l'alias mis en évidence dans la modale de suppression */
.sm-da-del-name{font-weight:700;color:#c62828;font-size:14px;margin:8px 0}
/* Avertissement de suppression */
.sm-da-del-warn{font-size:12px;color:#e65100;margin-top:6px;display:flex;align-items:center;gap:5px}

/* ── Tooltip cliquable [i] — réutilisable ───────────────────────────── */
.sm-tooltip-wrap{position:relative;display:inline-flex;align-items:center}
.sm-tooltip-bubble{display:none;position:absolute;top:calc(100% + 6px);left:50%;transform:translateX(-50%);width:280px;padding:10px 12px;background:#263238;color:#eceff1;font-size:11px;font-weight:400;line-height:1.5;border-radius:6px;box-shadow:0 4px 16px rgba(0,0,0,.25);z-index:100;pointer-events:auto}
.sm-tooltip-bubble::before{content:'';position:absolute;top:-5px;left:50%;transform:translateX(-50%);border-left:5px solid transparent;border-right:5px solid transparent;border-bottom:5px solid #263238}
.sm-tooltip-bubble.visible{display:block}
.sm-tooltip-trigger{color:#90a4ae;cursor:pointer;font-size:12px;transition:color .12s}
.sm-tooltip-trigger:hover{color:#546e7a}

{/literal}
{*
 * Le mode sombre Lagom + le fix <code> sont injectés dans <head> via
 * le hook ClientAreaHeadOutput (voir hooks.php → _sm_injectDarkModeCss).
 * Source unique : templates/_sm_dark_mode.css. Aucune duplication par
 * template, aucun chemin Smarty fragile.
 *}
</style>

{* Bannière de succès (flash PRG) — affichée après une action réussie. *}
{if $flashSuccess}
  <div class="sm-flash-success" role="status">
    <i class="fa fa-check-circle"></i> {$flashSuccess|escape}
  </div>
{/if}

{* ── En-tête domaine ─────────────────────────────────────────────────── *}
<div class="sm-domain-header">
  <div class="sm-domain-name"><i class="fa fa-envelope"></i>{$domain|escape}</div>
  <span class="sm-badge {$svcStatusClass|escape}">{$svcStatusLabel|escape}</span>
</div>

{* ── Section 1 : Stats + Infos service ──────────────────────────────── *}
<div class="row">

  {* ── Statistiques ──────────────────────────────────────────────────── *}
  <div class="col-md-7 col-sm-12">
    <div class="sm-card">
      <div class="sm-card-header"><i class="fa fa-hdd-o"></i> {$lang.dash_stats_title}</div>
      <div class="sm-card-body">

        {* Usage stockage *}
        <div style="margin-bottom:12px;">
          <span style="font-size:22px;font-weight:700;color:#2c3e50;">{$usageGB|number_format:3}</span>
          <span style="font-size:13px;color:#999;margin-left:4px;">{$lang.dash_storage_go} {$lang.dash_storage_used}</span>
          {if $basePrice > 0}
          <span style="display:inline-block;margin-left:12px;font-size:13px;color:#555;">
            <strong style="color:#222;">{$currencySymbol}{$estimatedPrice|number_format:2}</strong>
            <span style="color:#aaa;font-size:11px;"> ({$tiers} {$lang.dash_storage_tiers}{if $tiers > 1}s{/if} {$lang.dash_storage_of} {$gbPerTier} {$lang.dash_storage_go} × {$currencySymbol}{$basePrice|number_format:2})</span>
          </span>
          {/if}
        </div>

        {* ── (Étape 4) Jauge de quota disque ────────────────────────────────
           Affichée uniquement si un quota produit est défini ($quotaGb > 0).
           Couleur : vert < seuil d'alerte, orange ≥ seuil, rouge ≥ 100 %.
           Message contextuel selon le mode (block/bill/notify) au dépassement. *}
        {if $quotaGb > 0}
          {if $quotaUsagePct >= 100}{assign var="qCls" value="over"}
          {elseif $quotaUsagePct >= $notifyThresholdPct}{assign var="qCls" value="warn"}
          {else}{assign var="qCls" value="ok"}{/if}
          <div class="sm-quota">
            <div class="sm-quota-head">
              <span>{$lang.quota_label}</span>
              <span class="sm-quota-nums">{$usageGB|number_format:2} / {$quotaGb} {$lang.dash_storage_go} ({$quotaUsagePct|number_format:1}%)</span>
            </div>
            <div class="sm-quota-bar">
              <div class="sm-quota-fill {$qCls}" style="width:{if $quotaUsagePct > 100}100{else}{$quotaUsagePct|number_format:1}{/if}%;"></div>
            </div>
            {if $qCls == 'over'}
              <div class="sm-quota-msg sm-quota-over">
                {if $quotaMode == 'block'}{$lang.quota_over_block}
                {elseif $quotaMode == 'bill'}{$lang.quota_over_bill}
                {else}{$lang.quota_over_notify}{/if}
              </div>
            {elseif $qCls == 'warn'}
              <div class="sm-quota-msg sm-quota-warn">{$lang.quota_near}</div>
            {/if}
          </div>
        {/if}

        <div class="sm-stat-row">
          <div class="sm-stat-label"><i class="fa fa-inbox"></i> {$lang.stat_email_accounts}</div>
          <div class="sm-stat-value">{$userCount}</div>
        </div>
        <div class="sm-stat-row">
          <div class="sm-stat-label"><i class="fa fa-at"></i> {$lang.stat_aliases}</div>
          <div class="sm-stat-value">{$aliasCount}</div>
        </div>

        {* EAS seul *}
        {if $easEnabled && $easOnlyCount > 0}
        <div class="sm-stat-row">
          <div class="sm-stat-label"><i class="fa fa-mobile"></i> {$lang.stat_eas}</div>
          <div class="sm-stat-value">
            {$easOnlyCount}
            {if $easPrice > 0}
              <small style="color:#aaa;font-weight:400;">
                &mdash; {$currencySymbol}{$easOnlyCost|number_format:2}{$lang.per_month}
                <span style="color:#ccc;">({$currencySymbol}{$easPrice|number_format:2} × {$easOnlyCount})</span>
              </small>
            {/if}
          </div>
        </div>
        {/if}

        {* MAPI seul *}
        {if $mapiEnabled && $mapiOnlyCount > 0}
        <div class="sm-stat-row">
          <div class="sm-stat-label"><i class="fa fa-windows"></i> {$lang.stat_mapi}</div>
          <div class="sm-stat-value">
            {$mapiOnlyCount}
            {if $mapiPrice > 0}
              <small style="color:#aaa;font-weight:400;">
                &mdash; {$currencySymbol}{$mapiOnlyCost|number_format:2}{$lang.per_month}
                <span style="color:#ccc;">({$currencySymbol}{$mapiPrice|number_format:2} × {$mapiOnlyCount})</span>
              </small>
            {/if}
          </div>
        </div>
        {/if}

        {* EAS + MAPI combiné *}
        {if $easEnabled && $mapiEnabled && $combinedCount > 0}
        <div class="sm-stat-row">
          <div class="sm-stat-label"><i class="fa fa-link"></i> {$lang.stat_combined}</div>
          <div class="sm-stat-value">
            {$combinedCount}
            {if $effectiveBundlePrice > 0}
              <small style="color:#aaa;font-weight:400;">
                &mdash; {$currencySymbol}{$combinedCost|number_format:2}{$lang.per_month}
                <span style="color:#ccc;">({$currencySymbol}{$effectiveBundlePrice|number_format:2} × {$combinedCount})</span>
              </small>
            {/if}
          </div>
        </div>
        {/if}

        {* Total protocoles si > 0 *}
        {if $totalProtoCost > 0}
        <div class="sm-stat-row" style="border-top:1px solid #eee;margin-top:4px;padding-top:4px;">
          <div class="sm-stat-label" style="color:#555;font-weight:600;"><i class="fa fa-calculator"></i> {$lang.stat_total_proto}</div>
          <div class="sm-stat-value" style="font-weight:600;">{$currencySymbol}{$totalProtoCost|number_format:2}{$lang.per_month}</div>
        </div>
        {/if}

      </div>
    </div>

  </div>

  {* ── Informations du service ────────────────────────────────────────── *}
  <div class="col-md-5 col-sm-12">
    <div class="sm-card">
      <div class="sm-card-header"><i class="fa fa-info-circle"></i> {$lang.dash_service_title}</div>
      <div class="sm-card-body">
        <div class="sm-info-row">
          <div class="sm-info-label">{$lang.svc_status}</div>
          <div class="sm-info-value"><span class="sm-badge {$svcStatusClass|escape}">{$svcStatusLabel|escape}</span></div>
        </div>
        <div class="sm-info-row">
          <div class="sm-info-label">{$lang.svc_reg_date}</div>
          <div class="sm-info-value">{$regDate|default:$lang.na}</div>
        </div>
        <div class="sm-info-row">
          <div class="sm-info-label">{$lang.svc_amount}</div>
          <div class="sm-info-value">
            {if $totalEstimated > 0}
              <strong>{$currencySymbol}{$totalEstimated|number_format:2}{$lang.per_month}</strong>
              {* Bouton (i) — ouvre le popup de détail de facturation *}
              <button type="button"
                      class="sm-billing-detail-btn"
                      onclick="smOpen('sm-billing-detail-modal')"
                      title="{$lang.proto_billing_detail_title}">
                <i class="fa fa-info-circle"></i>
              </button>
              {if $totalProtoCost > 0}
              <div style="font-size:11px;color:#aaa;margin-top:2px;line-height:1.5;">
                {capture assign=smAmtStorage}{$currencySymbol}{$estimatedPrice|number_format:2}{/capture}
                {capture assign=smAmtProto}{$currencySymbol}{$totalProtoCost|number_format:2}{/capture}
                {$lang.amount_breakdown|replace:'{storage}':$smAmtStorage|replace:'{protocols}':$smAmtProto}
              </div>
              {/if}
            {elseif $svcAmount > 0}
              {$currencySymbol}{$svcAmount|number_format:2}{$lang.per_month}
            {else}
              {$lang.na}
            {/if}
          </div>
        </div>
        <div class="sm-info-row">
          <div class="sm-info-label">{$lang.svc_cycle}</div>
          <div class="sm-info-value">{$billingCycle|default:$lang.na}</div>
        </div>
        <div class="sm-info-row">
          <div class="sm-info-label">{$lang.svc_due_date}</div>
          <div class="sm-info-value">{if $nextDueDate}{$nextDueDate}{else}{$lang.na}{/if}</div>
        </div>
        <div class="sm-info-row">
          <div class="sm-info-label">{$lang.svc_payment}</div>
          <div class="sm-info-value">{$paymentMethod|default:$lang.na}</div>
        </div>
      </div>
    </div>
  </div>

</div>

{* ══ Enregistrements DNS ═════════════════════════════════════════════════════ *}
{*
  Le bloc "Enregistrements DNS" est toujours affiché dès qu'un mécanisme SPF
  est configuré OU que SmarterMail peut gérer le DKIM du domaine.
  — La section SPF s'affiche seulement si $spfMechanism est défini.
  — La section DKIM est TOUJOURS présente (même sans clé générée) : le client
    peut activer la génération DKIM via le toggle même si aucune clé n'existe.
  — Un lien discret en pied de rangée ouvre le guide DNS dans une modale.
*}
{if $spfMechanism || true}{* DKIM toujours présent, SPF conditionnel *}
{*
  ── Carte DNS rétractable ──────────────────────────────────────────────────
  Ouverte automatiquement si SPF ou DKIM a un problème.
  Fermée automatiquement si les deux sont valides (tout est bon, pas besoin
  d'attirer l'attention).
  Les pills SPF / DKIM dans la barre de titre donnent l'état au premier coup
  d'œil même quand la carte est repliée.
*}
{*
  ── Carte DNS rétractable (refonte 2×2) ────────────────────────────────────
  Affiche 4 mini-cartes : SPF / DKIM / Autodiscover / DMARC.
  Les statuts sont fournis par $dnsStatus (cf. _sm_collectDnsStatus en PHP)
  et peuvent être rafraîchis dynamiquement via un appel AJAX au bouton
  "Actualiser" — voir smRefreshDns() plus bas.

  Statuts possibles par carte :
    'ok'   → vert     (configuration correcte)
    'warn' → jaune    (Autodiscover : un seul des deux records)
    'err'  → rouge    (manquant ou invalide)
    'na'   → gris     (vérification désactivée par configoption)

  Le DKIM combine deux notions :
    - statut côté SmarterMail ($dkim.status) — active/standby/disabled
    - statut côté DNS public ($dnsStatus.dkim_dns.dnsValid)
  La pill DKIM reflète l'état SM (comme avant), mais la mini-carte montre
  les deux niveaux pour éviter la confusion.
*}
{* Pré-calcul des classes de pill — Smarty 3 ne fait pas de fonction inline.
   Les statuts possibles sont : ok, warn, err, na, loading.
   Quand le cache DNS est vide pour une vérification, son status est 'loading'
   et la pill prend la classe .sm-dns-pill.loading (animation pulse bleue).
   La page reste affichée immédiatement, et le JS déclenche un checkdns AJAX
   au DOMContentLoaded pour remplir le cache et mettre à jour les pills. *}
{assign var="pillSpf"  value=$dnsStatus.spf.status|default:'na'}
{assign var="pillDkim" value=
  ($dnsStatus.dkim_dns.loading) ? 'loading' :
  (($dkim.status eq 'active') ? 'ok' :
  (($dkim.status eq 'standby') ? 'warn' :
  (($dkim) ? 'err' : 'na')))}
{assign var="pillAuto" value=$dnsStatus.autodiscover.status|default:'na'}
{assign var="pillDmarc" value=$dnsStatus.dmarc.status|default:'na'}

{* Variantes "mini" pour les tuiles de la grille DNS : on ne propage PAS
   l'état 'loading' aux mini-cartes pour éviter une animation trop voyante
   sur les 4 tuiles simultanément (seul le pill du haut suffit à signaler
   la vérification en cours). 'loading' est rétrogradé en 'na' (bordure
   grise neutre) — le texte de statut interne reste "Vérification…". *}
{assign var="miniSpf"   value=($pillSpf  eq 'loading') ? 'na' : $pillSpf}
{assign var="miniDkim"  value=($pillDkim eq 'loading') ? 'na' : $pillDkim}
{assign var="miniAuto"  value=($pillAuto eq 'loading') ? 'na' : $pillAuto}
{assign var="miniDmarc" value=($pillDmarc eq 'loading') ? 'na' : $pillDmarc}
{* La carte est ouverte par défaut si l'une des 4 cartes est en err/warn *}
{assign var="dnsAllOk" value=
  ($pillSpf eq 'ok' || $pillSpf eq 'na')
  && ($pillDkim eq 'ok' || $pillDkim eq 'na')
  && ($pillAuto eq 'ok' || $pillAuto eq 'na')
  && ($pillDmarc eq 'ok' || $pillDmarc eq 'na')}

<div class="sm-card">
  <div class="sm-dns-card-header" id="sm-dns-card-hdr">

    {* ── Gauche : icône + 4 pills (cliquable pour replier) ─────────────── *}
    <div class="sm-dns-card-left" onclick="smToggleDnsCard()" style="cursor:pointer;">
      <i class="fa fa-globe" style="color:#666;"></i>
      <div class="sm-dns-card-pills" id="sm-dns-pills">
        {*
          Pour chaque pill : icône fa adaptée au statut.
          - ok       : check
          - warn     : exclamation
          - err      : times
          - loading  : circle-o-notch en animation (vérification en cours)
          - na       : minus (par défaut, vérification désactivée)
        *}
        <span class="sm-dns-pill {$pillSpf|escape}" data-key="spf">
          <i class="fa fa-{if $pillSpf eq 'ok'}check{elseif $pillSpf eq 'warn'}exclamation{elseif $pillSpf eq 'err'}times{elseif $pillSpf eq 'loading'}circle-o-notch fa-spin{else}minus{/if}"></i> SPF
        </span>
        <span class="sm-dns-pill {$pillDkim|escape}" data-key="dkim">
          <i class="fa fa-{if $pillDkim eq 'ok'}check{elseif $pillDkim eq 'warn'}clock-o{elseif $pillDkim eq 'err'}times{elseif $pillDkim eq 'loading'}circle-o-notch fa-spin{else}minus{/if}"></i> DKIM
        </span>
        <span class="sm-dns-pill {$pillAuto|escape}" data-key="autodiscover">
          <i class="fa fa-{if $pillAuto eq 'ok'}check{elseif $pillAuto eq 'warn'}exclamation{elseif $pillAuto eq 'err'}times{elseif $pillAuto eq 'loading'}circle-o-notch fa-spin{else}minus{/if}"></i> Autodiscover
        </span>
        <span class="sm-dns-pill {$pillDmarc|escape}" data-key="dmarc">
          <i class="fa fa-{if $pillDmarc eq 'ok'}check{elseif $pillDmarc eq 'err'}times{elseif $pillDmarc eq 'loading'}circle-o-notch fa-spin{else}minus{/if}"></i> DMARC
        </span>
      </div>
    </div>

    {* ── Droite : titre + bouton Refresh + chevron toggle ──────────────── *}
    <div class="sm-dns-card-right">
      <span style="margin-right:6px;">{$lang.dash_dns_title}</span>
      {*
        Bouton Refresh — déclenche un appel POST AJAX vers customAction=refreshdns
        avec jeton CSRF. Le bouton se met en état "spinner" pendant la requête,
        puis met à jour les pills + mini-cartes en place sans recharger la page.
      *}
      <button type="button"
              id="sm-dns-refresh-btn"
              class="sm-dns-refresh-btn"
              onclick="event.stopPropagation(); smRefreshDns();"
              title="{$lang.dns_refresh_title|escape}">
        <i class="fa fa-refresh" id="sm-dns-refresh-icon"></i>
        <span id="sm-dns-refresh-label">{$lang.dns_refresh_btn}</span>
      </button>
      <i class="fa fa-chevron-down sm-dns-card-toggle{if !$dnsAllOk} open{/if}"
         id="sm-dns-toggle-icon"
         onclick="smToggleDnsCard()"
         style="cursor:pointer;"></i>
    </div>

  </div>

  <div class="sm-dns-card-body{if $dnsAllOk} collapsed{/if}"
       id="sm-dns-card-body"
       style="max-height:{if $dnsAllOk}0{else}9999px{/if};">

    {* ── Texte explicatif global (court, rassurant) ─────────────────────── *}
    <div class="sm-dns-explain">
      <i class="fa fa-info-circle"></i> {$lang.dns_explain}
      <span class="sm-dns-checked-at" id="sm-dns-checked-at"></span>
    </div>

    {* ── Grille 2×2 des mini-cartes ────────────────────────────────────── *}
    <div class="sm-dns-grid" id="sm-dns-grid">

      {* ── Mini-carte SPF ──────────────────────────────────────────────── *}
      <div class="sm-dns-mini sm-dns-mini-{$miniSpf|escape}" data-key="spf">
        <div class="sm-dns-mini-head">
          <span class="sm-dns-mini-title"><i class="fa fa-shield"></i> SPF</span>
          <span class="sm-dns-mini-status" data-status-text="spf">
            {if $pillSpf eq 'ok'}{$lang.dns_card_status_ok}
            {elseif $pillSpf eq 'err'}{$lang.dns_card_status_err}
            {elseif $pillSpf eq 'loading'}{$lang.dns_loading}
            {else}{$lang.dns_card_status_na}{/if}
          </span>
        </div>
        {if $spfMechanism}
        <div class="sm-dns-mini-body">
          <div class="sm-dns-mini-line">
            {$lang.spf_mechanism_label} : <code>{$spfMechanism|escape}</code>
          </div>
        </div>
        {/if}
        <div class="sm-dns-mini-actions">
          <button type="button" class="sm-dns-btn" onclick="smDnsRecords('spf')">
            <i class="fa fa-eye"></i> {$lang.dns_card_view}
          </button>
        </div>
      </div>

      {* ── Mini-carte DKIM ─────────────────────────────────────────────── *}
      <div class="sm-dns-mini sm-dns-mini-{$miniDkim|escape}" data-key="dkim">
        <div class="sm-dns-mini-head">
          <span class="sm-dns-mini-title"><i class="fa fa-key"></i> DKIM</span>
          <span class="sm-dns-mini-status" data-status-text="dkim">
            {if $pillDkim eq 'ok'}{$lang.dkim_status_active}
            {elseif $pillDkim eq 'warn'}{$lang.dkim_status_standby}
            {elseif $pillDkim eq 'err'}{$lang.dkim_status_disabled}
            {elseif $pillDkim eq 'loading'}{$lang.dns_loading}
            {else}{$lang.dkim_toggle_disabled_badge}{/if}
          </span>
        </div>
        {if $dkim}
        <div class="sm-dns-mini-body">
          <div class="sm-dns-mini-line">
            {$lang.dkim_selector_label} : <code>{$dkim.selector|escape}</code>
          </div>
          {if $pillDkim eq 'warn'}
          <div class="sm-dns-mini-note">
            {$lang.dkim_status_standby_desc}
          </div>
          {/if}
        </div>
        {/if}
        <div class="sm-dns-mini-actions">
          {* Toggle DKIM — conserve la fonctionnalité existante avec CSRF *}
          <form method="post"
                action="clientarea.php?action=productdetails&id={$serviceid|intval}&customAction=toggledkim"
                style="display:inline-flex;align-items:center;gap:6px;margin-right:8px;"
                onsubmit="return smConfirmDkim(this)">
            <input type="hidden" name="token" value="{$csrfToken|escape}">
            <input type="hidden" name="dkim_action"
                   value="{if $dkim && $dkim.enabled}disable{else}enable{/if}">
            <button type="submit"
                    class="sm-toggle-btn{if $dkim && $dkim.enabled} active{/if}"
                    data-confirm="{if $dkim && $dkim.enabled}{$lang.dkim_toggle_confirm_disable|escape}{else}{$lang.dkim_toggle_confirm_enable|escape}{/if}"
                    title="{if $dkim && $dkim.enabled}{$lang.dkim_toggle_disable|escape}{else}{$lang.dkim_toggle_enable|escape}{/if}">
              <span class="sm-toggle-knob"></span>
            </button>
          </form>
          <button type="button" class="sm-dns-btn" onclick="smDnsRecords('dkim')">
            <i class="fa fa-eye"></i> {$lang.dns_card_view}
          </button>
        </div>
      </div>

      {* ── Mini-carte Autodiscover ─────────────────────────────────────── *}
      <div class="sm-dns-mini sm-dns-mini-{$miniAuto|escape}" data-key="autodiscover">
        <div class="sm-dns-mini-head">
          <span class="sm-dns-mini-title"><i class="fa fa-magic"></i> {$lang.autodiscover_title}</span>
          <span class="sm-dns-mini-status" data-status-text="autodiscover">
            {if $pillAuto eq 'ok'}{$lang.autodiscover_status_ok}
            {elseif $pillAuto eq 'warn'}{$lang.autodiscover_status_warn}
            {elseif $pillAuto eq 'loading'}{$lang.dns_loading}
            {else}{$lang.autodiscover_status_err}{/if}
          </span>
        </div>
        <div class="sm-dns-mini-body">
          <div class="sm-dns-mini-line">
            <span class="sm-dns-sub-icon{if $dnsStatus.autodiscover.has_a_or_cname} ok{else} err{/if}"
                  data-sub-icon="autodiscover-cname">
              <i class="fa fa-{if $dnsStatus.autodiscover.has_a_or_cname}check-circle{else}times-circle{/if}"></i>
            </span>
            {$lang.autodiscover_cname_label}
          </div>
          <div class="sm-dns-mini-line">
            <span class="sm-dns-sub-icon{if $dnsStatus.autodiscover.has_srv} ok{else} err{/if}"
                  data-sub-icon="autodiscover-srv">
              <i class="fa fa-{if $dnsStatus.autodiscover.has_srv}check-circle{else}times-circle{/if}"></i>
            </span>
            {$lang.autodiscover_srv_label}
          </div>
        </div>
        <div class="sm-dns-mini-actions">
          <button type="button" class="sm-dns-btn" onclick="smDnsRecords('autodiscover')">
            <i class="fa fa-eye"></i> {$lang.dns_card_view}
          </button>
        </div>
      </div>

      {* ── Mini-carte DMARC ────────────────────────────────────────────── *}
      <div class="sm-dns-mini sm-dns-mini-{$miniDmarc|escape}" data-key="dmarc">
        <div class="sm-dns-mini-head">
          <span class="sm-dns-mini-title"><i class="fa fa-envelope-o"></i> {$lang.dmarc_title}</span>
          <span class="sm-dns-mini-status" data-status-text="dmarc">
            {if $pillDmarc eq 'ok'}{$lang.dmarc_status_ok}
            {elseif $pillDmarc eq 'err'}{$lang.dmarc_status_err}
            {elseif $pillDmarc eq 'loading'}{$lang.dns_loading}
            {else}{$lang.dns_card_status_na}{/if}
          </span>
        </div>
        <div class="sm-dns-mini-body">
          <div class="sm-dns-mini-line" style="font-size:11px;color:#888;">
            {$lang.dmarc_subtitle}
          </div>
        </div>
        <div class="sm-dns-mini-actions">
          <button type="button" class="sm-dns-btn" onclick="smDnsRecords('dmarc')">
            <i class="fa fa-eye"></i> {$lang.dns_card_view}
          </button>
        </div>
      </div>

    </div>{* /grille 2x2 *}

    {* ── Lien vers le guide de configuration DNS (par registrar) ───────── *}
    <div style="padding:8px 16px 10px;border-top:1px solid #f5f5f5;">
      <button type="button"
              class="sm-dns-guide-link"
              onclick="smOpen('sm-dns-guide-modal')">
        <i class="fa fa-book"></i>
        {$lang.dns_guide_card_title}
        <i class="fa fa-angle-right" style="margin-left:4px;font-size:11px;"></i>
      </button>
    </div>

  </div>{* /sm-dns-card-body *}
</div>
{/if}

{* La carte "Alias de domaine" a été déplacée plus bas, sous "Comptes courriel".
   Voir la section marquée "══ Section : Alias de domaine" après le bloc
   <div class="sm-card"> de la table des comptes courriel.
   Les modales associées (ajout/suppression) restent ici car elles sont
   injectées en fin de body via overlay — leur position dans le DOM n'a
   pas d'incidence visuelle. *}

{* ── Modales d'alias de domaine ─────────────────────────────────────────
   Ces modales (ajout + suppression) sont rendues conditionnellement avec
   le même garde {if $domainAliasMax > 0} que la carte plus bas, pour ne
   pas alourdir le DOM quand la fonctionnalité est désactivée. Elles sont
   ici (et non collées à la carte) car elles forment des overlays
   plein-écran indépendants de la position de leur déclencheur. *}
{if $domainAliasMax > 0}

{* ── Modale : Ajouter un alias de domaine ──────────────────────────────── *}
{*
  SÉCURITÉ :
    - L'action POST est dans la whitelist $allowedActions
    - Le serviceid est celui de la session WHMCS authentifiée
    - La validation côté JS est un confort UX (la vraie validation est côté PHP)
*}
<div class="sm-overlay" id="sm-da-add-modal" onclick="smBg(event,'sm-da-add-modal')">
  <div class="sm-mbox sm-mbox-sm">
    {* En-tête — .sm-mhead.dark cohérent avec le guide DNS et la modale SPF *}
    <div class="sm-mhead dark">
      <h4><i class="fa fa-plus-circle"></i> {$lang.domain_alias_add_title}</h4>
      <button type="button" class="sm-mclose" onclick="smClose('sm-da-add-modal')">&times;</button>
    </div>

    {* Formulaire d'ajout *}
    <form method="post"
          action="clientarea.php?action=productdetails&id={$serviceid|intval}&customAction=adddomainalias"
          onsubmit="return smDaValidateAdd(this)"
          id="sm-da-add-form">

      {* Jeton CSRF — validé par _sm_checkCsrf() avant adddomainalias. *}
      <input type="hidden" name="token" value="{$csrfToken|escape}">

      <div class="sm-mbody">
        <div class="sm-mfg">
          {* Label du champ — réutilise .sm-mlabel *}
          <label class="sm-mlabel" for="sm-da-add-input">{$lang.domain_alias_add_label}</label>

          {* Champ de saisie — style cohérent avec les inputs du module *}
          <input type="text"
                 name="domain_alias_name"
                 id="sm-da-add-input"
                 style="width:100%;padding:8px 10px;border:1px solid #ddd;border-radius:4px;font-size:13px;box-sizing:border-box;"
                 placeholder="{$lang.domain_alias_add_placeholder|escape}"
                 maxlength="253"
                 autocomplete="off"
                 required>

          {* Texte d'aide sous le champ *}
          <div style="font-size:11px;color:#888;margin-top:4px;">{$lang.domain_alias_add_help}</div>
        </div>
      </div>

      {* Pied de modale — réutilise .sm-mfoot et .sm-btn-cancel *}
      <div class="sm-mfoot">
        <button type="button" class="sm-btn-cancel" onclick="smClose('sm-da-add-modal')">{$lang.btn_cancel}</button>
        <button type="submit" class="sm-btn-create ready">{$lang.domain_alias_add_submit}</button>
      </div>
    </form>
  </div>
</div>

{* ── Modale : Confirmation de suppression d'un alias de domaine ────────── *}
{*
  SÉCURITÉ :
    - Le nom est échappé en JS avant injection dans le DOM (textContent)
    - Le champ hidden est défini via .value (pas innerHTML)
    - L'action POST est validée côté PHP (existence + appartenance)
*}
<div class="sm-overlay" id="sm-da-del-modal" onclick="smBg(event,'sm-da-del-modal')">
  <div class="sm-mbox sm-mbox-sm">
    {* En-tête — .sm-mhead.red cohérent avec les modales de suppression *}
    <div class="sm-mhead red">
      <h4><i class="fa fa-trash"></i> {$lang.domain_alias_del_title}</h4>
      <button type="button" class="sm-mclose" onclick="smClose('sm-da-del-modal')">&times;</button>
    </div>

    {* Corps de la modale *}
    <div class="sm-mbody">
      <p style="margin:0 0 6px;font-size:13px;">{$lang.domain_alias_del_confirm}</p>

      {* Nom de l'alias mis en évidence — rempli dynamiquement par JS *}
      <div class="sm-da-del-name" id="sm-da-del-name-display"></div>

      {* Avertissement : conséquence de la suppression *}
      <div class="sm-da-del-warn">
        <i class="fa fa-exclamation-triangle"></i>
        {$lang.domain_alias_del_warning}
      </div>
    </div>

    {* Formulaire de suppression *}
    <form method="post"
          action="clientarea.php?action=productdetails&id={$serviceid|intval}&customAction=deletedomainalias"
          id="sm-da-del-form">

      {* Jeton CSRF — validé par _sm_checkCsrf() avant deletedomainalias. *}
      <input type="hidden" name="token" value="{$csrfToken|escape}">
      <input type="hidden" name="domain_alias_name" id="sm-da-del-input" value="">

      {* Pied de modale — réutilise .sm-mfoot, .sm-btn-cancel, .sm-btn-del *}
      <div class="sm-mfoot">
        <button type="button" class="sm-btn-cancel" onclick="smClose('sm-da-del-modal')">{$lang.btn_cancel}</button>
        <button type="submit" class="sm-btn-del"><i class="fa fa-trash"></i> {$lang.domain_alias_del_submit}</button>
      </div>
    </form>
  </div>
</div>
{/if}

{* ══ Modale : Guide de configuration DNS ════════════════════════════════════ *}
{*
  Ouverte par le lien "Comment configurer vos enregistrements DNS".
  Hauteur max : 80% de la hauteur de l'écran — le contenu défile à l'intérieur.
  La barre d'onglets reste fixe en haut, le pied de page reste fixe en bas.
  Fermeture : bouton ×, clic sur l'overlay, ou touche Échap (géré en JS).
*}
{if $dkim || $spfMechanism}
<div class="sm-overlay" id="sm-dns-guide-modal" onclick="smBg(event,'sm-dns-guide-modal')">
  <div class="sm-mbox sm-mbox-guide">

    {* En-tête fixe de la modale *}
    <div class="sm-mhead dark">
      <h4><i class="fa fa-book"></i> {$lang.dns_guide_card_title}</h4>
      <button type="button" class="sm-mclose" onclick="smClose('sm-dns-guide-modal')">&times;</button>
    </div>

    {* Zone scrollable : onglets + contenu *}
    <div class="sm-dns-guide-scroll">

      {* ── Barre d'onglets — fixe (sticky) dans le scroll ──────────────── *}
      {*
        L'onglet actif par défaut est déterminé côté PHP ($domainNsDefault)
        en interrogeant les NS du domaine. Valeurs possibles :
          cpanel | plesk | clientspace | generic
      *}
      <div class="sm-dns-tabs" role="tablist">
        <button type="button"
                class="sm-dns-tab-btn{if $domainNsDefault eq 'cpanel'} active{/if}"
                id="sm-tab-btn-cpanel"
                onclick="smDnsTab('cpanel')"
                role="tab"
                aria-selected="{if $domainNsDefault eq 'cpanel'}true{else}false{/if}"
                aria-controls="sm-tab-cpanel">
          <i class="fa fa-server"></i> {$lang.dns_guide_tab_cpanel}
        </button>
        <button type="button"
                class="sm-dns-tab-btn{if $domainNsDefault eq 'plesk'} active{/if}"
                id="sm-tab-btn-plesk"
                onclick="smDnsTab('plesk')"
                role="tab"
                aria-selected="{if $domainNsDefault eq 'plesk'}true{else}false{/if}"
                aria-controls="sm-tab-plesk">
          <i class="fa fa-server"></i> {$lang.dns_guide_tab_plesk}
        </button>
        <button type="button"
                class="sm-dns-tab-btn{if $domainNsDefault eq 'clientspace'} active{/if}"
                id="sm-tab-btn-clientspace"
                onclick="smDnsTab('clientspace')"
                role="tab"
                aria-selected="{if $domainNsDefault eq 'clientspace'}true{else}false{/if}"
                aria-controls="sm-tab-clientspace">
          <i class="fa fa-user"></i> {$lang.dns_guide_tab_client}
        </button>
        <button type="button"
                class="sm-dns-tab-btn{if $domainNsDefault eq 'generic'} active{/if}"
                id="sm-tab-btn-generic"
                onclick="smDnsTab('generic')"
                role="tab"
                aria-selected="{if $domainNsDefault eq 'generic'}true{else}false{/if}"
                aria-controls="sm-tab-generic">
          <i class="fa fa-globe"></i> {$lang.dns_guide_tab_generic}
        </button>
      </div>

      {* ══ ONGLET cPanel ═══════════════════════════════════════════════ *}
      <div class="sm-dns-tab-pane{if $domainNsDefault eq 'cpanel'} active{/if}"
           id="sm-tab-cpanel" role="tabpanel" aria-labelledby="sm-tab-btn-cpanel">
        <div class="sm-dns-guide-body">
          <h3 class="sm-dns-guide-title">{$lang.dns_guide_main_title}</h3>
          <ol class="sm-dns-steps">
            <li>{$lang.dns_cpanel_step1}</li>
            <li>{$lang.dns_cpanel_step2|replace:'{$domain}':$domain}</li>
          </ol>
          {if $dkim && $dkimHost}
          <div class="sm-dns-section">
            <h4 class="sm-dns-section-title"><i class="fa fa-key"></i> {$lang.dns_guide_dkim_section}</h4>
            <ol class="sm-dns-steps" start="3">
              <li>{$lang.dns_cpanel_dkim3}</li>
              <li>{$lang.dns_cpanel_dkim4}</li>
              <li>{$lang.dns_cpanel_dkim5} {smCopyField fieldId='cp-dkim-host' fieldValue=$dkimHost}</li>
              <li>{$lang.dns_cpanel_dkim6} {smCopyField fieldId='cp-dkim-val' fieldValue=$dkimTxtValue isTextarea=true}</li>
              <li>{$lang.dns_cpanel_dkim7}</li>
            </ol>
          </div>
          {/if}
          {if $spfMechanism}
          <div class="sm-dns-section">
            <h4 class="sm-dns-section-title"><i class="fa fa-shield"></i> {$lang.dns_guide_spf_section}</h4>
            <ol class="sm-dns-steps" start="{if $dkim && $dkimHost}8{else}3{/if}">
              <li>{$lang.dns_cpanel_spf8}</li>
            </ol>
            <div class="sm-dns-cond-block ok">
              <strong class="sm-dns-cond-label"><i class="fa fa-check-circle" style="color:#2e7d32;"></i> {$lang.dns_guide_spf_exists}</strong>
              <ul class="sm-dns-steps">
                <li>{$lang.dns_cpanel_spf_e1}</li>
                <li>{$lang.dns_guide_spf_add_before} {smCopyField fieldId='cp-spf-mech' fieldValue=$spfMechanism}</li>
                <li>{$lang.dns_cpanel_spf_e3}</li>
              </ul>
            </div>
            <div class="sm-dns-cond-block err">
              <strong class="sm-dns-cond-label"><i class="fa fa-times-circle" style="color:#c62828;"></i> {$lang.dns_guide_spf_missing}</strong>
              <ul class="sm-dns-steps">
                <li>{$lang.dns_cpanel_spf_n1}</li>
                <li>{$lang.dns_cpanel_spf_n2}</li>
                <li>{$lang.dns_cpanel_spf_n3|replace:'{$domain}':$domain}</li>
                <li>{$lang.dns_cpanel_spf_n4} {smCopyField fieldId='cp-spf-rec' fieldValue=$spfRecommended}</li>
                <li>{$lang.dns_cpanel_spf_n5}</li>
              </ul>
            </div>
          </div>
          {/if}
        </div>
      </div>

      {* ══ ONGLET Plesk ════════════════════════════════════════════════ *}
      <div class="sm-dns-tab-pane{if $domainNsDefault eq 'plesk'} active{/if}"
           id="sm-tab-plesk" role="tabpanel" aria-labelledby="sm-tab-btn-plesk">
        <div class="sm-dns-guide-body">
          <h3 class="sm-dns-guide-title">{$lang.dns_guide_main_title}</h3>
          <ol class="sm-dns-steps">
            <li>{$lang.dns_plesk_step1}</li>
            <li>{$lang.dns_plesk_step2|replace:'{$domain}':$domain}</li>
            <li>{$lang.dns_plesk_step3}</li>
          </ol>
          {if $dkim && $dkimHost}
          <div class="sm-dns-section">
            <h4 class="sm-dns-section-title"><i class="fa fa-key"></i> {$lang.dns_guide_dkim_section}</h4>
            <ol class="sm-dns-steps" start="4">
              <li>{$lang.dns_plesk_dkim4}</li>
              <li>{$lang.dns_plesk_dkim5}</li>
              <li>{$lang.dns_plesk_dkim6} {smCopyField fieldId='pl-dkim-host' fieldValue=$dkimHost}</li>
              <li>{$lang.dns_plesk_dkim7} {smCopyField fieldId='pl-dkim-val' fieldValue=$dkimTxtValue isTextarea=true}</li>
              <li>{$lang.dns_plesk_dkim8}</li>
            </ol>
          </div>
          {/if}
          {if $spfMechanism}
          <div class="sm-dns-section">
            <h4 class="sm-dns-section-title"><i class="fa fa-shield"></i> {$lang.dns_guide_spf_section}</h4>
            <ol class="sm-dns-steps" start="{if $dkim && $dkimHost}9{else}4{/if}">
              <li>{$lang.dns_plesk_spf9}</li>
            </ol>
            <div class="sm-dns-cond-block ok">
              <strong class="sm-dns-cond-label"><i class="fa fa-check-circle" style="color:#2e7d32;"></i> {$lang.dns_guide_spf_exists}</strong>
              <ul class="sm-dns-steps">
                <li>{$lang.dns_plesk_spf_e1}</li>
                <li>{$lang.dns_guide_spf_add_before} {smCopyField fieldId='pl-spf-mech' fieldValue=$spfMechanism}</li>
                <li>{$lang.dns_plesk_spf_e3}</li>
              </ul>
            </div>
            <div class="sm-dns-cond-block err">
              <strong class="sm-dns-cond-label"><i class="fa fa-times-circle" style="color:#c62828;"></i> {$lang.dns_guide_spf_missing}</strong>
              <ul class="sm-dns-steps">
                <li>{$lang.dns_plesk_spf_n1}</li>
                <li>{$lang.dns_plesk_spf_n2}</li>
                <li>{$lang.dns_plesk_spf_n3}</li>
                <li>{$lang.dns_plesk_spf_n4} {smCopyField fieldId='pl-spf-rec' fieldValue=$spfRecommended}</li>
                <li>{$lang.dns_plesk_spf_n5}</li>
              </ul>
            </div>
          </div>
          {/if}
        </div>
      </div>

      {* ══ ONGLET Espace client ════════════════════════════════════════ *}
      <div class="sm-dns-tab-pane{if $domainNsDefault eq 'clientspace'} active{/if}"
           id="sm-tab-clientspace" role="tabpanel" aria-labelledby="sm-tab-btn-clientspace">
        <div class="sm-dns-guide-body">
          <h3 class="sm-dns-guide-title">{$lang.dns_guide_main_title}</h3>
          <ol class="sm-dns-steps">
            <li>{$lang.dns_client_step1}</li>
            <li>{$lang.dns_client_step2|replace:'{$domain}':$domain}</li>
            <li>{$lang.dns_client_step3}</li>
          </ol>
          {if $dkim && $dkimHost}
          <div class="sm-dns-section">
            <h4 class="sm-dns-section-title"><i class="fa fa-key"></i> {$lang.dns_guide_dkim_section}</h4>
            <ol class="sm-dns-steps" start="4">
              <li>{$lang.dns_client_dkim4}</li>
              <li>{$lang.dns_client_dkim5}</li>
              <li>{$lang.dns_client_dkim6} {smCopyField fieldId='cl-dkim-host' fieldValue=$dkimHost}</li>
              <li>{$lang.dns_client_dkim7} {smCopyField fieldId='cl-dkim-val' fieldValue=$dkimTxtValue isTextarea=true}</li>
              <li>{$lang.dns_client_dkim8}</li>
            </ol>
          </div>
          {/if}
          {if $spfMechanism}
          <div class="sm-dns-section">
            <h4 class="sm-dns-section-title"><i class="fa fa-shield"></i> {$lang.dns_guide_spf_section}</h4>
            <ol class="sm-dns-steps" start="{if $dkim && $dkimHost}9{else}4{/if}">
              <li>{$lang.dns_client_spf9}</li>
            </ol>
            <div class="sm-dns-cond-block ok">
              <strong class="sm-dns-cond-label"><i class="fa fa-check-circle" style="color:#2e7d32;"></i> {$lang.dns_guide_spf_exists}</strong>
              <ul class="sm-dns-steps">
                <li>{$lang.dns_client_spf_e1}</li>
                <li>{$lang.dns_guide_spf_add_before} {smCopyField fieldId='cl-spf-mech' fieldValue=$spfMechanism}</li>
                <li>{$lang.dns_client_spf_e3}</li>
              </ul>
            </div>
            <div class="sm-dns-cond-block err">
              <strong class="sm-dns-cond-label"><i class="fa fa-times-circle" style="color:#c62828;"></i> {$lang.dns_guide_spf_missing}</strong>
              <ul class="sm-dns-steps">
                <li>{$lang.dns_client_spf_n1}</li>
                <li>{$lang.dns_client_spf_n2}</li>
                <li>{$lang.dns_client_spf_n3|replace:'{$domain}':$domain}</li>
                <li>{$lang.dns_client_spf_n4} {smCopyField fieldId='cl-spf-rec' fieldValue=$spfRecommended}</li>
                <li>{$lang.dns_client_spf_n5}</li>
              </ul>
            </div>
          </div>
          {/if}
        </div>
      </div>

      {* ══ ONGLET Générique ════════════════════════════════════════════ *}
      <div class="sm-dns-tab-pane{if $domainNsDefault eq 'generic'} active{/if}"
           id="sm-tab-generic" role="tabpanel" aria-labelledby="sm-tab-btn-generic">
        <div class="sm-dns-guide-body">
          <h3 class="sm-dns-guide-title">{$lang.dns_guide_main_title}</h3>
          <ol class="sm-dns-steps">
            <li>{$lang.dns_generic_step1}</li>
            <li>{$lang.dns_generic_step2|replace:'{$domain}':$domain}</li>
          </ol>
          {if $dkim && $dkimHost}
          <div class="sm-dns-section">
            <h4 class="sm-dns-section-title"><i class="fa fa-key"></i> {$lang.dns_guide_dkim_section}</h4>
            <ol class="sm-dns-steps" start="3">
              <li>
                {$lang.dns_generic_dkim3}
                <ul style="margin-top:6px;">
                  <li>{$lang.dns_generic_dkim_host} {smCopyField fieldId='ge-dkim-host' fieldValue=$dkimHost}</li>
                  <li>{$lang.dns_generic_dkim_val} {smCopyField fieldId='ge-dkim-val' fieldValue=$dkimTxtValue isTextarea=true}</li>
                  <li>{$lang.dns_generic_dkim_ttl}</li>
                </ul>
              </li>
              <li>{$lang.dns_generic_dkim4}</li>
            </ol>
          </div>
          {/if}
          {if $spfMechanism}
          <div class="sm-dns-section">
            <h4 class="sm-dns-section-title"><i class="fa fa-shield"></i> {$lang.dns_guide_spf_section}</h4>
            <ol class="sm-dns-steps" start="{if $dkim && $dkimHost}5{else}3{/if}">
              <li>{$lang.dns_generic_spf5}</li>
            </ol>
            <div class="sm-dns-cond-block ok">
              <strong class="sm-dns-cond-label"><i class="fa fa-check-circle" style="color:#2e7d32;"></i> {$lang.dns_guide_spf_exists}</strong>
              <ul class="sm-dns-steps">
                <li>{$lang.dns_generic_spf_e1}</li>
                <li>{$lang.dns_guide_spf_add_before} {smCopyField fieldId='ge-spf-mech' fieldValue=$spfMechanism}</li>
                <li>{$lang.dns_guide_spf_no_dup}</li>
                <li>{$lang.dns_generic_spf_e3}</li>
              </ul>
            </div>
            <div class="sm-dns-cond-block err">
              <strong class="sm-dns-cond-label"><i class="fa fa-times-circle" style="color:#c62828;"></i> {$lang.dns_guide_spf_missing}</strong>
              <ul class="sm-dns-steps">
                <li>
                  {$lang.dns_generic_spf_n1}
                  <ul style="margin-top:6px;">
                    <li>{$lang.dns_generic_spf_n_name|replace:'{$domain}':$domain}</li>
                    <li>{$lang.dns_generic_spf_n_val} {smCopyField fieldId='ge-spf-rec' fieldValue=$spfRecommended}</li>
                    <li>{$lang.dns_generic_spf_n_ttl}</li>
                  </ul>
                </li>
                <li>{$lang.dns_generic_spf_n4}</li>
              </ul>
            </div>
          </div>
          {/if}
          <p style="font-size:12px;color:#888;margin-top:14px;font-style:italic;">{$lang.dns_guide_spf_help}</p>
        </div>
      </div>

    </div>{* /sm-dns-guide-scroll *}

    {* Pied de page fixe — avertissement propagation DNS *}
    <div class="sm-dns-guide-footer">
      {$lang.dns_guide_footer}
    </div>

  </div>{* /sm-mbox *}
</div>{* /sm-overlay #sm-dns-guide-modal *}
{/if}

{* ── Section 2 : Table comptes courriel ─────────────────────────────── *}
<div class="sm-card">
  <div class="sm-card-header">
    <span><i class="fa fa-users"></i> {$lang.list_title} ({$userCount})</span>
    {*
     * Deux boutons d'ajout distincts pour éviter la confusion :
     *   + Courriel    → adduserpage  (boîte courriel complète avec mot de passe)
     *   + Redirection → addredirectpage (alias seul, sans boîte ni mot de passe)
     *
     * SÉCURITÉ : les deux liens utilisent des customAction validés côté PHP
     * dans le tableau $allowedActions — aucune injection possible.
     *}
    <div style="display:flex;gap:6px;">
      <a href="clientarea.php?action=productdetails&id={$serviceid}&customAction=adduserpage"
         class="btn btn-xs btn-success"><i class="fa fa-plus"></i> {$lang.list_add_email_btn}</a>
      <a href="clientarea.php?action=productdetails&id={$serviceid}&customAction=addredirectpage"
         class="btn btn-xs btn-primary" style="background:#2e7d32;border-color:#2e7d32;">
        <i class="fa fa-share"></i> {$lang.list_add_redirect_btn}
      </a>
    </div>
  </div>
  <div class="sm-card-body" style="padding-bottom:6px;">

    {if $users|@count > 0}

    <div class="sm-toolbar">
      <div class="sm-toolbar-search">
        <label for="sm-search">{$lang.list_search_ph}</label>
        <input type="text" id="sm-search" placeholder="…"
               oninput="smSearch(this.value)" autocomplete="off">
      </div>
      <div class="sm-toolbar-right">
        <label for="sm-perpage">{$lang.list_per_page}</label>
        <select id="sm-perpage" onchange="smSetPerPage(+this.value)">
          <option value="10">10</option>
          <option value="25" selected>25</option>
          <option value="50">50</option>
          <option value="100">100</option>
        </select>
      </div>
    </div>

    <div class="sm-table-wrap">
      <div class="sm-list-header">
        {*
         * Colonne type : icône muette indiquant si la ligne est une boîte
         * courriel (fa-inbox) ou une redirection autonome (fa-share).
         * Sans texte — la légende en bas de liste explique les icônes.
         *}
        <div class="sm-col-type" title="{$lang.list_col_type|escape}"></div>
        <div class="sm-col-email">
          <button class="sm-sort-btn" id="sort-email" onclick="smSortBy('email')">
            {$lang.list_col_email} <span class="sm-sort-icon">&#x21C5;</span>
          </button>
        </div>
        <div class="sm-col-alias">
          <button class="sm-sort-btn" id="sort-alias" onclick="smSortBy('alias')">
            {$lang.list_col_alias} <span class="sm-sort-icon">&#x21C5;</span>
          </button>
        </div>
        <div class="sm-col-fwd">
          <button class="sm-sort-btn" id="sort-fwd" onclick="smSortBy('fwd')">
            {$lang.list_col_fwd} <span class="sm-sort-icon">&#x21C5;</span>
          </button>
        </div>
        <div class="sm-col-size">
          <button class="sm-sort-btn" id="sort-size" onclick="smSortBy('size')">
            {$lang.list_col_size} <span class="sm-sort-icon">&#x21C5;</span>
          </button>
        </div>
        <div class="sm-col-proto">
          {$lang.list_col_proto}
        </div>
        <div class="sm-col-action"></div>
      </div>

      <div id="sm-rows">
        {*
         * Boucle sur tous les utilisateurs + redirections autonomes
         * ($users contient les deux types depuis smartermail.php).
         *
         * _isRedirectOnly = true  → ligne de redirection autonome
         *   - icône fa-share (vert) dans sm-col-type
         *   - pas de colonne alias (n/a pour un alias sans boîte)
         *   - colonne fwd affiche les destinations
         *   - colonne taille = — (pas de stockage)
         *   - colonne proto  = — (pas de protocoles EAS/MAPI)
         *   - bouton Gérer → editredirectpage
         *
         * _isRedirectOnly = false (boîte courriel normale)
         *   - icône fa-inbox (bleu) dans sm-col-type
         *   - affichage habituel alias / fwd / taille / proto
         *   - bouton Gérer → edituserpage
         *
         * SÉCURITÉ : toutes les valeurs affichées passent par |escape
         * pour prévenir toute injection XSS, même si la source est l'API.
         *}
        {foreach $users as $user}
        <div class="sm-user-row"
             data-email="{$user.email|escape}"
             data-alias="{$user._aliasStr|escape}"
             data-fwd="{$user._forwardingStr|escape}"
             data-size="{$user._sizeGB}"
             data-search="{$user._searchStr|escape}"
             data-type="{if $user._isRedirectOnly}redirect{else}mailbox{/if}">

          {*
           * Colonne type : icône visuelle distinguant boîte et redirection.
           * - Boîte courriel : l'icône fa-inbox est un LIEN d'AUTO-LOGIN vers le
           *   webmail de CETTE boîte (customAction=webmailsso&ssouser=<local>).
           *   Le module génère un token à usage unique et redirige (302) vers
           *   SmarterMail ; repli gracieux vers la connexion manuelle si échec.
           *   Ouvre dans un nouvel onglet (target=_blank + rel=noopener).
           * - Redirection : icône fa-share simple (pas de lien — pas de boîte).
           *
           * SÉCURITÉ : l'URL ne porte que le serviceid (validé par WHMCS contre
           * la session) et la partie locale du username (re-validée côté serveur) ;
           * le token d'auto-login n'apparaît jamais côté page.
           *}
          <div class="sm-col-type">
            {if $user._isRedirectOnly}
              <i class="fa fa-share sm-icon-redirect"
                 title="{$lang.list_type_redirect|escape}"></i>
            {else}
              {* Auto-login webmail : l'icône de boîte ouvre le webmail de cette boîte *}
              <a href="clientarea.php?action=productdetails&id={$serviceid|intval}&customAction=webmailsso&ssouser={$user.userName|escape:'url'}"
                 target="_blank"
                 rel="noopener noreferrer"
                 class="sm-webmail-link"
                 title="{$lang.list_webmail_link|escape}">
                <i class="fa fa-inbox sm-icon-mailbox"></i>
              </a>
            {/if}
          </div>

          <div class="sm-col-email">
            {$user.email|escape}
            {if $user.fullName && $user.fullName != $user.userName}
              <br><small style="color:#aaa;font-size:11px;">{$user.fullName|escape}</small>
            {/if}
          </div>

          {*
           * Colonne alias : vide pour les redirections autonomes
           * (un alias autonome EST lui-même un alias — afficher ses
           * propres alias serait récursif et sans signification).
           *}
          <div class="sm-col-alias">
            {if $user._isRedirectOnly}
              <span class="sm-empty">—</span>
            {elseif $user._aliases|@count > 0}
              {foreach $user._aliases as $aName}<span class="sm-tag">{$aName|escape}</span>{/foreach}
            {else}<span class="sm-empty">—</span>{/if}
          </div>

          {* Colonne redirection : destinations pour les deux types de lignes *}
          <div class="sm-col-fwd">
            {if $user._forwarding|@count > 0}
              {foreach $user._forwarding as $fwdAddr}
                <span class="sm-tag sm-tag-fwd"><i class="fa fa-share" style="font-size:10px;"></i> {$fwdAddr|escape}</span>
              {/foreach}
            {else}<span class="sm-empty">—</span>{/if}
          </div>

          {* Colonne taille : — pour les redirections (pas de stockage) *}
          <div class="sm-col-size" data-size="{$user._sizeGB}">
            {if $user._isRedirectOnly}
              <span class="sm-empty">—</span>
            {elseif $user._sizeGB >= 1}
              {$user._sizeGB|number_format:2} <span style="color:#bbb;font-size:10px;">{$lang.dash_storage_go}</span>
            {elseif $user._sizeMo > 0}
              {$user._sizeMo|intval} <span style="color:#bbb;font-size:10px;">{$lang.unit_mb}</span>
            {else}
              {$user._sizeKo|intval} <span style="color:#bbb;font-size:10px;">{$lang.unit_kb}</span>
            {/if}
          </div>

          {* Colonne protocoles : — pour les redirections (pas d'EAS/MAPI) *}
          <div class="sm-col-proto">
            {if $user._isRedirectOnly}
              <span class="sm-empty">—</span>
            {else}
              {if $user._hasEas}<span class="sm-proto-badge eas"><i class="fa fa-mobile"></i> EAS</span>{/if}
              {if $user._hasMapi}<span class="sm-proto-badge mapi"><i class="fa fa-windows"></i> {$lang.stat_mapi}</span>{/if}
              {if !$user._hasEas && !$user._hasMapi}<span class="sm-empty">—</span>{/if}
            {/if}
          </div>

          {*
           * Bouton action : pointe vers editredirectpage pour les redirections,
           * vers edituserpage pour les boîtes courriel.
           * SÉCURITÉ : les paramètres GET sont encodés via |escape:'url'
           *}
          <div class="sm-col-action">
            {if $user._isRedirectOnly}
              <a href="clientarea.php?action=productdetails&id={$serviceid}&customAction=editredirectpage&aliasname={$user.userName|escape:'url'}"
                 class="btn btn-xs btn-default">
                <i class="fa fa-pencil"></i> {$lang.btn_manage}
              </a>
            {else}
              <a href="clientarea.php?action=productdetails&id={$serviceid}&customAction=edituserpage&username={$user.userName|escape:'url'}"
                 class="btn btn-xs btn-default">
                <i class="fa fa-pencil"></i> {$lang.btn_manage}
              </a>
            {/if}
          </div>

        </div>
        {/foreach}
      </div>

      <div id="sm-no-results" class="sm-no-results" style="display:none;">
        <i class="fa fa-search" style="font-size:20px;margin-bottom:8px;display:block;"></i>
        {$lang.list_no_results}
      </div>
    </div>

    <div id="sm-pagination" class="sm-pagination"></div>

    {*
     * Légende de la liste : explique la signification des deux icônes de type.
     * Affichée seulement si la liste contient au moins un élément.
     * Positionnée en bas de liste pour ne pas surcharger visuellement le haut.
     *}
    <div class="sm-list-legend">
      <span class="sm-list-legend-item">
        <i class="fa fa-inbox sm-icon-mailbox"></i> {$lang.list_type_mailbox}
      </span>
      <span class="sm-list-legend-item">
        <i class="fa fa-share sm-icon-redirect"></i> {$lang.list_type_redirect}
      </span>
    </div>

    {else}
    <div style="text-align:center;padding:30px;color:#aaa;">
      <i class="fa fa-inbox fa-2x" style="margin-bottom:10px;display:block;"></i>
      {$lang.list_empty}<br>
      <a href="clientarea.php?action=productdetails&id={$serviceid}&customAction=adduserpage"
         class="btn btn-sm btn-primary" style="margin-top:12px;">
        <i class="fa fa-plus"></i> {$lang.list_create_first}
      </a>
    </div>
    {/if}

  </div>
</div>


{* ══ Section : Alias de domaine ═════════════════════════════════════════════ *}
{*
  Affichée UNIQUEMENT si max_domain_aliases du forfait > 0 (fonctionnalité activée).
  Positionnée sous le bloc "Comptes courriel" (anciennement sous DNS) — l'idée
  étant que les alias de domaine sont une extension de la gestion des comptes
  plutôt qu'une vérification DNS, donc plus naturellement à proximité.

  CLASSES RÉUTILISÉES DU MODULE :
    - .sm-card / .sm-card-header / .sm-card-body  → structure carte
    - .sm-mbox / .sm-mhead.dark / .sm-mbody / .sm-mfoot → structure modale
    - .sm-mlabel → label de champ
    - .sm-btn-cancel → bouton annuler
    - .sm-btn-add → bouton d'ajout (style dashed indigo)
    - .sm-btn-del → bouton de suppression (style outline rouge)

  SÉCURITÉ :
    - Les noms d'alias sont échappés via |escape pour prévenir les XSS.
    - Les formulaires utilisent POST avec le serviceid lié à la session.
    - La limite est aussi vérifiée côté PHP (pas seulement en JS/template).
    - Les modales de confirmation empêchent les clics accidentels.
*}
{if $domainAliasMax > 0}
<div class="sm-card" style="margin-top:14px;">

  {* ── En-tête : titre + [i] tooltip + compteur ────────────────────────── *}
  <div class="sm-card-header">
    <span style="display:flex;align-items:center;gap:8px;">
      <i class="fa fa-globe"></i>
      {$lang.domain_alias_title}
      {* ── Icône [i] avec tooltip cliquable ─────────────────────────────── *}
      {*
        SÉCURITÉ : Le texte du tooltip est échappé par |escape dans le template.
        Le contenu est injecté statiquement (pas de JS innerHTML dynamique).
      *}
      <span class="sm-tooltip-wrap" id="sm-da-tooltip-wrap">
        <i class="fa fa-info-circle sm-tooltip-trigger"
           onclick="smDaToggleTooltip(event)"
           aria-label="{$lang.domain_alias_title|escape}"></i>
        <span class="sm-tooltip-bubble" id="sm-da-tooltip-bubble">
          {$lang.domain_alias_tooltip}
        </span>
      </span>
    </span>
    {* Compteur : nombre actuel / limite maximale *}
    <span style="font-size:11px;color:#888;">
      {$domainAliases|@count} / {$domainAliasMax}
    </span>
  </div>

  {* ── Corps : pills des alias + bouton d'ajout ───────────────────────── *}
  <div class="sm-card-body">

    {if $domainAliases|@count > 0}
      {* ── Liste des alias sous forme de pills ──────────────────────────── *}
      {*
        SÉCURITÉ : |escape appliqué sur le nom pour prévenir les XSS.
        Le onclick utilise des guillemets échappés correctement.
      *}
      <div class="sm-da-pills">
        {foreach from=$domainAliases item=da}
          <span class="sm-da-pill">
            {$da.name|escape}
            <button type="button"
                    class="sm-da-pill-x"
                    title="{$lang.btn_delete|escape}"
                    onclick="smDaConfirmDelete('{$da.name|escape:'javascript'}')">&times;</button>
          </span>
        {/foreach}

        {* ── Bouton + Alias de domaine — style .sm-btn-add (dashed indigo) ── *}
        {*
          SÉCURITÉ : la limite est vérifiée côté PHP à la soumission du formulaire.
        *}
        {if $domainAliases|@count >= $domainAliasMax}
          <button type="button"
                  class="sm-btn-add"
                  style="opacity:.5;cursor:not-allowed;"
                  title="{$lang.domain_alias_limit_reached|escape}"
                  disabled><i class="fa fa-plus"></i> {$lang.domain_alias_add_btn}</button>
        {else}
          <button type="button"
                  class="sm-btn-add"
                  onclick="smOpen('sm-da-add-modal')"><i class="fa fa-plus"></i> {$lang.domain_alias_add_btn}</button>
        {/if}
      </div>

    {else}
      {* ── État vide : aucun alias configuré ─────────────────────────────── *}
      <p class="sm-da-empty">{$lang.domain_alias_empty}</p>

      {* Bouton d'ajout même quand la liste est vide *}
      <div style="margin-top:8px;">
        <button type="button"
                class="sm-btn-add"
                onclick="smOpen('sm-da-add-modal')"><i class="fa fa-plus"></i> {$lang.domain_alias_add_btn}</button>
      </div>
    {/if}

  </div>
</div>
{/if}


{* ════════ MODALE DÉTAIL DE FACTURATION ══════════════════════════════ *}
{*
  Ouverte par le bouton (i) à côté du montant dans "Information du service".
  Affiche le détail de facturation de la période courante :
    - Stockage (tranches × Go × prix)
    - EAS + MAPI combiné : liste par adresse
    - MAPI seul : liste par adresse
    - EAS seul  : liste par adresse
  Les adresses supprimées mais facturables montrent la plage d'utilisation.
*}
<div class="sm-overlay" id="sm-billing-detail-modal" onclick="smBg(event,'sm-billing-detail-modal')">
  <div class="sm-mbox" style="max-width:540px;">
    <div class="sm-mhead dark">
      <h4><i class="fa fa-calculator"></i> {$lang.proto_billing_detail_title}</h4>
      <button type="button" class="sm-mclose" onclick="smClose('sm-billing-detail-modal')">&times;</button>
    </div>
    <div class="sm-mbody">

      {* Période de facturation *}
      {if $billingPeriod.start && $billingPeriod.end}
      <div class="sm-billing-period">
        <i class="fa fa-calendar"></i>
        {$lang.proto_billing_period}
        {$billingPeriod.start|date_format:'%d %b %Y'} → {$billingPeriod.end|date_format:'%d %b %Y'}
      </div>
      {/if}

      {* ── Ligne stockage ────────────────────────────────────────────── *}
      {if $basePrice > 0}
      <div class="sm-billing-detail-section">
        <h5>{$lang.proto_billing_storage}</h5>
        <div class="sm-billing-detail-line">
          <span class="sm-bd-email">
            {$tiers} {$lang.dash_storage_tiers}{if $tiers > 1}s{/if}
            {$lang.dash_storage_of} {$gbPerTier} {$lang.dash_storage_go}
            × {$currencySymbol}{$basePrice|number_format:2}
          </span>
          <span class="sm-bd-price">{$currencySymbol}{$estimatedPrice|number_format:2}{$lang.per_month}</span>
        </div>
      </div>
      {/if}

      {*
       * ── Lignes protocoles — pré-groupées en PHP ──────────────────────────────
       *
       * CORRECTION BUG : Smarty 3 ne supporte pas la syntaxe {$array[] = $value}
       * pour ajouter des éléments à un tableau dans un template. La tentative de
       * groupement ici causait un bug silencieux : les lignes protocoles n'étaient
       * jamais ajoutées aux groupes → la section restait vide même avec des données.
       *
       * Solution : le groupement est maintenant effectué en PHP (smartermail.php)
       * et les variables pré-groupées sont injectées directement dans le template :
       *   $billingCombinedLines — adresses avec EAS + MAPI tous les deux
       *   $billingMapiLines     — adresses avec MAPI seulement
       *   $billingEasLines      — adresses avec EAS seulement
       *}
      {if ($billingCombinedLines|@count > 0) || ($billingMapiLines|@count > 0) || ($billingEasLines|@count > 0)}

        {* EAS + MAPI combiné *}
        {if $billingCombinedLines|@count > 0}
        <div class="sm-billing-detail-section">
          <h5>{$lang.stat_combined}</h5>
          {* Chaque ligne : adresse | statut grace/deleted | prix *}
        {foreach $billingCombinedLines as $line}
          <div class="sm-billing-detail-line">
            <span class="sm-bd-email{if $line.status eq 'deleted'} sm-bd-deleted{/if}">
              {$line.email|escape}
            </span>
            {if $line.status eq 'grace'}
              <span class="sm-bd-range sm-bd-grace">
                <i class="fa fa-clock-o"></i> {$lang.proto_status_grace}
              </span>
            {elseif $line.status eq 'deleted' && $line.deleted_at}
              <span class="sm-bd-range">
                {$lang.proto_billing_deleted_on}
                {$line.deleted_at|date_format:'%d %b %y'}
              </span>
            {/if}
            <span class="sm-bd-price">{$currencySymbol}{$line.price|number_format:2}</span>
          </div>
          {/foreach}
        </div>
        {/if}

        {* MAPI seul *}
        {if $billingMapiLines|@count > 0}
        <div class="sm-billing-detail-section">
          <h5>{$lang.stat_mapi}</h5>
          {foreach $billingMapiLines as $line}
          <div class="sm-billing-detail-line">
            <span class="sm-bd-email{if $line.status eq 'deleted'} sm-bd-deleted{/if}">
              {$line.email|escape}
            </span>
            {if $line.status eq 'grace'}
              <span class="sm-bd-range sm-bd-grace">
                <i class="fa fa-clock-o"></i> {$lang.proto_status_grace}
              </span>
            {elseif $line.status eq 'deleted' && $line.deleted_at}
              <span class="sm-bd-range">
                {$lang.proto_billing_deleted_on}
                {$line.deleted_at|date_format:'%d %b %y'}
              </span>
            {/if}
            <span class="sm-bd-price">{$currencySymbol}{$line.price|number_format:2}</span>
          </div>
          {/foreach}
        </div>
        {/if}

        {* EAS seul *}
        {if $billingEasLines|@count > 0}
        <div class="sm-billing-detail-section">
          <h5>{$lang.stat_eas}</h5>
          {foreach $billingEasLines as $line}
          <div class="sm-billing-detail-line">
            <span class="sm-bd-email{if $line.status eq 'deleted'} sm-bd-deleted{/if}">
              {$line.email|escape}
            </span>
            {if $line.status eq 'grace'}
              <span class="sm-bd-range sm-bd-grace">
                <i class="fa fa-clock-o"></i> {$lang.proto_status_grace}
              </span>
            {elseif $line.status eq 'deleted' && $line.deleted_at}
              <span class="sm-bd-range">
                {$lang.proto_billing_deleted_on}
                {$line.deleted_at|date_format:'%d %b %y'}
              </span>
            {/if}
            <span class="sm-bd-price">{$currencySymbol}{$line.price|number_format:2}</span>
          </div>
          {/foreach}
        </div>
        {/if}

      {elseif $easEnabled || $mapiEnabled}
        {* Protocoles actifs mais suivi pas encore en place (période initiale) *}
        <p style="font-size:12px;color:#aaa;margin-top:12px;font-style:italic;">
          {$lang.proto_billing_live_note}
        </p>
      {/if}

      {* ── Total ──────────────────────────────────────────────────────── *}
      {if $totalEstimated > 0}
      <div class="sm-billing-detail-total">
        <span>{$lang.proto_billing_total}</span>
        <span>{$currencySymbol}{$totalEstimated|number_format:2}{$lang.per_month}</span>
      </div>
      {/if}

      {* Note seuil de facturation *}
      {if $lockDays >= 1}
      <p style="font-size:11px;color:#bbb;margin-top:12px;margin-bottom:0;line-height:1.5;">
        <i class="fa fa-info-circle"></i>
        {$lang.proto_billing_threshold_note|replace:'{days}':$lockDays}
      </p>
      {/if}

    </div>
    <div class="sm-mfoot">
      <button type="button" class="btn btn-default btn-sm" onclick="smClose('sm-billing-detail-modal')">{$lang.btn_close}</button>
    </div>
  </div>
</div>

{* ════════ PANNEAU DNS UNIFIÉ — 1 modale, 1 section par enregistrement ═══════
   Fusion des anciennes modales SPF / DKIM / DMARC / Autodiscover. Les
   mini-cartes l'ouvrent via smDnsRecords('<clé>') (défile jusqu'à la section
   voulue). Le guide à onglets et le générateur DMARC restent des modales
   distinctes (usages différents). *}
<div class="sm-overlay" id="sm-dns-records-modal" onclick="smBg(event,'sm-dns-records-modal')">
  <div class="sm-mbox sm-mbox-guide">
    <div class="sm-mhead dark">
      <h4><i class="fa fa-list-alt"></i> {$lang.dns_records_title} — {$domain}</h4>
      <button type="button" class="sm-mclose" onclick="smClose('sm-dns-records-modal')">&times;</button>
    </div>
    <div class="sm-dns-records-scroll">

      {* ── DKIM ─────────────────────────────────────────────────────────── *}
      {if $dkim}
      <section id="sm-dns-rec-dkim" class="sm-dns-rec-section">
        <h4 class="sm-dns-rec-title"><i class="fa fa-key"></i> {$lang.dkim_modal_title}</h4>
        <div class="sm-mbody">

      {* ── Message de statut — seulement si pertinent (pas en état actif) *}
      {* L'état actif est déjà communiqué par l'en-tête vert — pas besoin  *}
      {* d'un bandeau supplémentaire. L'état standby mérite une explication *}
      {* car le client doit agir (ajouter le record DNS).                   *}
      {if $dkim.status eq 'standby'}
      <p style="font-size:13px;color:#555;margin-bottom:14px;">
        {$lang.dkim_status_standby_desc}
      </p>
      {elseif $dkim.status eq 'disabled'}
      <p style="font-size:13px;color:#555;margin-bottom:14px;">
        {$lang.dkim_modal_desc_add}
      </p>
      {/if}

      {* ── Enregistrement hôte (Host / Name) ──────────────────────────── *}
      {if $dkim.selector}
      <div class="sm-mfg">
        <label class="sm-mlabel" for="dkim-host">{$lang.dkim_lbl_host}</label>
        <div class="sm-record-wrap">
          <input type="text" id="dkim-host" readonly
                 value="{$dkim.selector|escape}._domainkey.{$domain|escape}">
          <button type="button" class="sm-copy-btn" onclick="smCopy('dkim-host',this)" title="{$lang.btn_copy}">
            <i class="fa fa-copy"></i>
          </button>
        </div>
      </div>
      {/if}

      {* ── Valeur TXT (clé publique DKIM) ─────────────────────────────── *}
      <div class="sm-mfg">
        <label class="sm-mlabel" for="dkim-value">{$lang.dkim_lbl_value}</label>
        <div class="sm-record-wrap">
          <textarea id="dkim-value" readonly rows="4">{if $dkim.txtRecord}{$dkim.txtRecord|escape}{elseif $dkim.publicKey}v=DKIM1; k=rsa; p={$dkim.publicKey|escape}{/if}</textarea>
          <button type="button" class="sm-copy-btn" onclick="smCopy('dkim-value',this)" title="{$lang.btn_copy}">
            <i class="fa fa-copy"></i>
          </button>
        </div>
      </div>

      {* ── Note d'information (Type TXT, TTL, propagation) ────────────── *}
      {* Affichée seulement quand la clé est en place — inutile si désactivé *}
      {if $dkim.status eq 'active' || $dkim.status eq 'standby'}
      <div class="sm-info-alert">
        <i class="fa fa-info-circle"></i>
        {$lang.dkim_info}
      </div>
      {/if}

    </div>
      </section>
      {/if}

      {* ── SPF ──────────────────────────────────────────────────────────── *}
      {if $spfMechanism}
      <section id="sm-dns-rec-spf" class="sm-dns-rec-section">
        <h4 class="sm-dns-rec-title"><i class="fa fa-shield"></i> {$lang.spf_modal_title}</h4>
        <div class="sm-mbody">

      {if $spfValid}
        {* ── SPF configuré : afficher le record actuel ───────────────── *}
        <p style="font-size:13px;color:#555;margin-bottom:14px;">
          {$lang.spf_valid_desc}
        </p>
        <div class="sm-mfg">
          <label class="sm-mlabel" for="spf-found">{$lang.spf_current_label}</label>
          <div class="sm-record-wrap">
            <input type="text" id="spf-found" readonly value="{$spfFound|escape}">
            <button type="button" class="sm-copy-btn" onclick="smCopy('spf-found',this)" title="{$lang.btn_copy}">
              <i class="fa fa-copy"></i>
            </button>
          </div>
        </div>

      {else}
        {* ── SPF manquant ou incomplet : afficher le record à ajouter ── *}
        <p style="font-size:13px;color:#555;margin-bottom:14px;">
          {$lang.spf_add_desc}
        </p>
        <div class="sm-mfg">
          <label class="sm-mlabel" for="spf-recommended">{$lang.spf_txt_label}</label>
          <div class="sm-record-wrap">
            <input type="text" id="spf-recommended" readonly value="{$spfRecommended|escape}">
            <button type="button" class="sm-copy-btn" onclick="smCopy('spf-recommended',this)" title="{$lang.btn_copy}">
              <i class="fa fa-copy"></i>
            </button>
          </div>
        </div>
        {* Avertissement : afficher le record existant seulement si présent *}
        {if $spfFound}
        <div class="sm-warn-alert">
          <i class="fa fa-exclamation-triangle"></i>
          {$lang.spf_existing_warn}
          <br><code style="font-size:11px;display:block;margin-top:4px;">{$spfFound|escape}</code>
        </div>
        {/if}
      {/if}

      {* ── Note de propagation DNS (toujours visible) ──────────────────── *}
      <div class="sm-info-alert" style="margin-top:12px;">
        <i class="fa fa-info-circle"></i>
        {$lang.spf_propagation}
      </div>

    </div>
      </section>
      {/if}

      {* ── Autodiscover ─────────────────────────────────────────────────── *}
      <section id="sm-dns-rec-autodiscover" class="sm-dns-rec-section">
        <h4 class="sm-dns-rec-title"><i class="fa fa-magic"></i> {$lang.autodiscover_title}
          <i class="sm-help-i" title="{$lang.autodiscover_explain|escape}">i</i></h4>
        <div class="sm-mbody" style="padding:14px 18px;">

      {*
        ── Carte 1 : CNAME / A ─────────────────────────────────────────────
        Encadrée pour séparation visuelle nette du second bloc SRV.
        Le statut (Présent / Manquant) est affiché à droite de l'en-tête.
      *}
      <div class="sm-record-card">
        <div class="sm-record-card-head">
          <span><i class="fa fa-link" style="color:#888;margin-right:4px;"></i>{$lang.autodiscover_record_cname}</span>
          <span id="sm-ad-cname-state" class="sm-rc-state {if $dnsStatus.autodiscover.has_a_or_cname}ok{else}err{/if}">
            <i class="fa fa-{if $dnsStatus.autodiscover.has_a_or_cname}check-circle{else}times-circle{/if}"></i>
            <span>{if $dnsStatus.autodiscover.has_a_or_cname}{$lang.autodiscover_present}{else}{$lang.autodiscover_missing}{/if}</span>
          </span>
        </div>
        <div class="sm-record-card-body">
          {* Hôte + Cible sur deux lignes compactes (la cible est copiable) *}
          <div style="display:grid;grid-template-columns:auto 1fr;gap:8px 10px;align-items:center;font-size:12px;">
            <div style="color:#888;">{$lang.autodiscover_host_label}</div>
            <code id="sm-ad-cname-host" style="background:#f7f8fa;padding:4px 8px;border-radius:3px;">autodiscover.{$domain|escape}</code>
            <div style="color:#888;">{$lang.autodiscover_target_label}</div>
            <div class="sm-record-wrap" style="margin:0;">
              <input type="text"
                     id="sm-ad-cname-target"
                     readonly
                     value="{$dnsStatus.autodiscover.recommended_cname|escape}">
              <button type="button" class="sm-copy-btn"
                      onclick="smCopy('sm-ad-cname-target', this)"
                      title="{$lang.btn_copy}">
                <i class="fa fa-copy"></i>
              </button>
            </div>
          </div>
        </div>
      </div>

      {*
        ── Carte 2 : SRV ───────────────────────────────────────────────────
        Les 4 champs (Priorité, Poids, Port, Cible) sont sur une seule ligne
        en proportions 20%-20%-20%-40% pour faire tenir tout sur une rangée.
        Sur écran étroit (<560px) le layout retombe en grille 2x2 via media-query.
      *}
      <div class="sm-record-card">
        <div class="sm-record-card-head">
          <span><i class="fa fa-server" style="color:#888;margin-right:4px;"></i>{$lang.autodiscover_record_srv}</span>
          <span id="sm-ad-srv-state" class="sm-rc-state {if $dnsStatus.autodiscover.has_srv}ok{else}err{/if}">
            <i class="fa fa-{if $dnsStatus.autodiscover.has_srv}check-circle{else}times-circle{/if}"></i>
            <span>{if $dnsStatus.autodiscover.has_srv}{$lang.autodiscover_present}{else}{$lang.autodiscover_missing}{/if}</span>
          </span>
        </div>
        <div class="sm-record-card-body">
          <div style="display:grid;grid-template-columns:auto 1fr;gap:8px 10px;align-items:center;font-size:12px;margin-bottom:10px;">
            <div style="color:#888;">{$lang.autodiscover_host_label}</div>
            <code style="background:#f7f8fa;padding:4px 8px;border-radius:3px;">_autodiscover._tcp.{$domain|escape}</code>
          </div>
          {*
            Grille 4 colonnes : 20% - 20% - 20% - 40%
            grid-template-columns: 1fr 1fr 1fr 2fr  (équivalent à 20-20-20-40)
            En mobile (<560px), retombe en 2 colonnes pour rester lisible.
          *}
          <div class="sm-srv-grid">
            <div>
              <div style="font-size:11px;color:#888;margin-bottom:2px;">{$lang.autodiscover_priority_label}</div>
              <input type="text" readonly value="{$dnsStatus.autodiscover.recommended_srv_priority}"
                     style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:3px;font-family:monospace;font-size:12px;background:#f7f8fa;">
            </div>
            <div>
              <div style="font-size:11px;color:#888;margin-bottom:2px;">{$lang.autodiscover_weight_label}</div>
              <input type="text" readonly value="{$dnsStatus.autodiscover.recommended_srv_weight}"
                     style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:3px;font-family:monospace;font-size:12px;background:#f7f8fa;">
            </div>
            <div>
              <div style="font-size:11px;color:#888;margin-bottom:2px;">{$lang.autodiscover_port_label}</div>
              <input type="text" readonly value="{$dnsStatus.autodiscover.recommended_srv_port}"
                     style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:3px;font-family:monospace;font-size:12px;background:#f7f8fa;">
            </div>
            <div>
              <div style="font-size:11px;color:#888;margin-bottom:2px;">{$lang.autodiscover_target_label}</div>
              <div class="sm-record-wrap" style="margin:0;">
                <input type="text" id="sm-ad-srv-target" readonly
                       value="{$dnsStatus.autodiscover.recommended_srv_target|escape}"
                       style="font-family:monospace;font-size:12px;">
                <button type="button" class="sm-copy-btn"
                        onclick="smCopy('sm-ad-srv-target', this)"
                        title="{$lang.btn_copy}">
                  <i class="fa fa-copy"></i>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="sm-info-alert" style="margin-top:10px;font-size:11px;padding:6px 10px;">
        <i class="fa fa-info-circle"></i>
        {$lang.spf_propagation}
      </div>

    </div>
      </section>

      {* ── DMARC ────────────────────────────────────────────────────────── *}
      <section id="sm-dns-rec-dmarc" class="sm-dns-rec-section">
        <h4 class="sm-dns-rec-title"><i class="fa fa-envelope-o"></i> {$lang.dmarc_title}
          <i class="sm-help-i" title="{$lang.dmarc_explain|escape}">i</i></h4>
        <div class="sm-mbody" style="padding:14px 18px;">

      {* ── Record actuel — Hôte + valeur en 2 colonnes ─────────────────── *}
      <div style="display:grid;grid-template-columns:auto 1fr;gap:8px 10px;align-items:center;font-size:12px;">
        <div style="color:#888;">{$lang.autodiscover_host_label}</div>
        <code style="background:#f7f8fa;padding:4px 8px;border-radius:3px;">_dmarc.{$domain|escape}</code>
        <div style="color:#888;">{$lang.dmarc_current_record}</div>
        <div>
        {if $dnsStatus.dmarc.found}
          <div class="sm-record-wrap" style="margin:0;">
            <input type="text" id="sm-dmarc-found" readonly
                   value="{$dnsStatus.dmarc.found|escape}">
            <button type="button" class="sm-copy-btn"
                    onclick="smCopy('sm-dmarc-found', this)"
                    title="{$lang.btn_copy}">
              <i class="fa fa-copy"></i>
            </button>
          </div>
        {else}
          <div class="sm-warn-alert" style="margin:0;font-size:11px;padding:6px 10px;">
            <i class="fa fa-info-circle"></i>
            {$lang.dmarc_no_record_yet}
          </div>
        {/if}
        </div>
      </div>

      <div class="sm-info-alert" style="margin-top:10px;font-size:11px;padding:6px 10px;">
        <i class="fa fa-info-circle"></i>
        {$lang.spf_propagation}
      </div>

    </div>
        <div style="padding:0 18px 14px;text-align:right;">
          <button type="button" class="sm-btn-create ready"
                  onclick="smClose('sm-dns-records-modal'); smOpen('sm-dmarc-builder-modal'); smDmarcUpdatePreview();">
            <i class="fa fa-magic"></i> {$lang.dmarc_open_builder}
          </button>
        </div>
      </section>

    </div>
    <div class="sm-mfoot">
      <button type="button" class="btn btn-default btn-sm" onclick="smClose('sm-dns-records-modal')">{$lang.btn_close}</button>
    </div>
  </div>
</div>

{* ══ Modale : Générateur DMARC ═════════════════════════════════════════════ *}
{*
  Formulaire de construction d'un record TXT DMARC. L'aperçu se met à jour
  en direct à chaque changement (smDmarcUpdatePreview). Le record final est
  construit côté JS pour réactivité ; la même logique est dispo côté PHP
  via _sm_buildDmarcRecord() pour cohérence si besoin de validation back-end.

  Pré-remplissage :
    - Politique  : dmarc_policy du forfait (passé par $dmarcDefaults.policy)
    - RUA        : dmarc_rua du forfait (passé par $dmarcDefaults.rua)
    - Autres     : valeurs par défaut RFC 7489
*}
<div class="sm-overlay" id="sm-dmarc-builder-modal" onclick="smBg(event,'sm-dmarc-builder-modal')">
  <div class="sm-mbox" style="max-width:760px;">
    <div class="sm-mhead dark">
      <h4>
        <i class="fa fa-magic"></i>
        {$lang.dmarc_builder_title}
      </h4>
      <button type="button" class="sm-mclose" onclick="smClose('sm-dmarc-builder-modal')">&times;</button>
    </div>
    <div class="sm-mbody" style="padding:14px 18px;">
      <p style="font-size:12px;color:#666;margin:0 0 12px;">
        {$lang.dmarc_builder_intro}
      </p>

      {*
        Le formulaire ne soumet rien — tout se passe en JS.

        COMPACITÉ :
          - Les textes d'aide (autrefois sous chaque champ) sont déplacés
            dans une bulle (i) à droite du label — tooltip natif via title.
          - Le bloc "Aperçu" est affiché en 2 colonnes (Hôte | Enregistrement)
            avec un input de hauteur normale au lieu d'un textarea multi-lignes.
      *}
      <form onsubmit="event.preventDefault();return false;" id="sm-dmarc-form">

        {* ── Rangée 1 : Politique + Politique sous-domaines ───────────── *}
        <div class="sm-dmarc-row g2">
          <div>
            <label class="sm-mlabel" for="dmarc-policy">
              {$lang.dmarc_builder_policy}
              <i class="sm-help-i" title="{$lang.dmarc_builder_policy_help|escape}">i</i>
            </label>
            <select id="dmarc-policy" onchange="smDmarcUpdatePreview()"
                    style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;">
              <option value="none"      {if $dmarcDefaults.policy eq 'none'}selected{/if}>{$lang.dmarc_builder_policy_none}</option>
              <option value="quarantine"{if $dmarcDefaults.policy eq 'quarantine'}selected{/if}>{$lang.dmarc_builder_policy_quarantine}</option>
              <option value="reject"    {if $dmarcDefaults.policy eq 'reject'}selected{/if}>{$lang.dmarc_builder_policy_reject}</option>
            </select>
          </div>
          <div>
            <label class="sm-mlabel" for="dmarc-subpolicy">
              {$lang.dmarc_builder_subpolicy}
              <i class="sm-help-i" title="{$lang.dmarc_builder_subpolicy_help|escape}">i</i>
            </label>
            <select id="dmarc-subpolicy" onchange="smDmarcUpdatePreview()"
                    style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;">
              <option value="">{$lang.dmarc_builder_subpolicy_inherit}</option>
              <option value="none">{$lang.dmarc_builder_policy_none}</option>
              <option value="quarantine">{$lang.dmarc_builder_policy_quarantine}</option>
              <option value="reject">{$lang.dmarc_builder_policy_reject}</option>
            </select>
          </div>
        </div>

        {* ── Rangée 2 : Alignement DKIM + Alignement SPF ──────────────── *}
        <div class="sm-dmarc-row g2" style="margin-top:10px;">
          <div>
            <label class="sm-mlabel" for="dmarc-adkim">{$lang.dmarc_builder_adkim}</label>
            <select id="dmarc-adkim" onchange="smDmarcUpdatePreview()"
                    style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;">
              <option value="r" selected>{$lang.dmarc_builder_align_relaxed}</option>
              <option value="s">{$lang.dmarc_builder_align_strict}</option>
            </select>
          </div>
          <div>
            <label class="sm-mlabel" for="dmarc-aspf">{$lang.dmarc_builder_aspf}</label>
            <select id="dmarc-aspf" onchange="smDmarcUpdatePreview()"
                    style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;">
              <option value="r" selected>{$lang.dmarc_builder_align_relaxed}</option>
              <option value="s">{$lang.dmarc_builder_align_strict}</option>
            </select>
          </div>
        </div>

        {* ── Rangée 3 : Pourcentage + Format + Intervalle ─────────────── *}
        <div class="sm-dmarc-row g3" style="margin-top:10px;">
          <div>
            <label class="sm-mlabel" for="dmarc-pct">
              {$lang.dmarc_builder_pct}
              <i class="sm-help-i" title="{$lang.dmarc_builder_pct_help|escape}">i</i>
            </label>
            <input type="number" id="dmarc-pct" min="0" max="100" value="100"
                   oninput="smDmarcUpdatePreview()"
                   style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;">
          </div>
          <div>
            <label class="sm-mlabel" for="dmarc-rf">{$lang.dmarc_builder_rf}</label>
            <select id="dmarc-rf" onchange="smDmarcUpdatePreview()"
                    style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;">
              <option value="afrf" selected>AFRF</option>
              <option value="iodef">IODEF</option>
            </select>
          </div>
          <div>
            <label class="sm-mlabel" for="dmarc-ri">
              {$lang.dmarc_builder_ri}
              <i class="sm-help-i" title="{$lang.dmarc_builder_ri_help|escape}">i</i>
            </label>
            <input type="number" id="dmarc-ri" min="60" max="604800" value="86400"
                   oninput="smDmarcUpdatePreview()"
                   style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;">
          </div>
        </div>

        {* ── Rangée 4 : RUA + RUF ─────────────────────────────────────── *}
        <div class="sm-dmarc-row g2" style="margin-top:10px;">
          <div>
            <label class="sm-mlabel" for="dmarc-rua">
              {$lang.dmarc_builder_rua}
              <i class="sm-help-i" title="{$lang.dmarc_builder_rua_help|escape}">i</i>
            </label>
            <input type="text" id="dmarc-rua"
                   value="{$dmarcDefaults.rua|escape}"
                   oninput="smDmarcUpdatePreview()"
                   placeholder="dmarc@example.com"
                   style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;">
          </div>
          <div>
            <label class="sm-mlabel" for="dmarc-ruf">
              {$lang.dmarc_builder_ruf}
              <i class="sm-help-i" title="{$lang.dmarc_builder_ruf_help|escape}">i</i>
            </label>
            <input type="text" id="dmarc-ruf" value=""
                   oninput="smDmarcUpdatePreview()"
                   placeholder="dmarc-failures@example.com"
                   style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;">
          </div>
        </div>

        {* ── Aperçu : 2 colonnes (Hôte | Enregistrement) ──────────────── *}
        {*
          Layout 2 colonnes pour économiser de la verticalité :
            - Colonne 1 (étroite, auto) : libellé "Hôte" + valeur _dmarc.{domaine}
            - Colonne 2 (1fr)            : libellé "Enregistrement" + input + bouton copier
          Le textarea est remplacé par un input single-line (overflow-x scroll
          si le record dépasse la largeur — généralement court de toute façon).
        *}
        <div style="margin-top:14px;border-top:1px solid #eee;padding-top:10px;">
          <div style="display:grid;grid-template-columns:auto 1fr;gap:14px;align-items:start;">
            <div>
              <label class="sm-mlabel" style="margin-bottom:2px;">{$lang.autodiscover_host_label}</label>
              <code style="display:inline-block;font-size:12px;background:#f7f8fa;padding:6px 8px;border:1px solid #eee;border-radius:4px;white-space:nowrap;">_dmarc.{$domain|escape}</code>
            </div>
            <div>
              <label class="sm-mlabel" for="dmarc-preview" style="margin-bottom:2px;">{$lang.dmarc_builder_preview}</label>
              <div class="sm-record-wrap">
                <input type="text" id="dmarc-preview" readonly
                       style="font-family:monospace;font-size:12px;">
                <button type="button" class="sm-copy-btn"
                        onclick="smCopy('dmarc-preview', this)"
                        title="{$lang.btn_copy}">
                  <i class="fa fa-copy"></i>
                </button>
              </div>
            </div>
          </div>
        </div>
      </form>

    </div>
    <div class="sm-mfoot">
      <button type="button" class="btn btn-default btn-sm"
              onclick="smClose('sm-dmarc-builder-modal')">
        {$lang.dmarc_builder_close}
      </button>
    </div>
  </div>
</div>


<script>
{literal}
// ── Liste / pagination ────────────────────────────────────────────────
var smAllRows=[], smPage=1, smPerPage=25, smSortField='email', smSortDir=1, smQuery='';

function smInit(){
  smAllRows=Array.from(document.querySelectorAll('#sm-rows .sm-user-row'));
  smUpdate();
}

function smSearch(q){ smQuery=q.toLowerCase().trim(); smPage=1; smUpdate(); }
function smSetPerPage(n){ smPerPage=n; smPage=1; smUpdate(); }
function smSortBy(f){ if(smSortField===f){smSortDir*=-1;}else{smSortField=f;smSortDir=1;} smUpdate(); }
function smGoPage(p){ smPage=p; smUpdate(); }

function smUpdate(){
  var container=document.getElementById('sm-rows');
  if(!container)return;

  var filtered=smAllRows.filter(function(r){
    return !smQuery||(r.dataset.search||'').indexOf(smQuery)!==-1;
  });

  filtered.sort(function(a,b){
    // Tri numérique pour la colonne taille (data-size est en Go)
    if (smSortField === 'size') {
      var na = parseFloat(a.dataset.size || '0');
      var nb = parseFloat(b.dataset.size || '0');
      return (na - nb) * smSortDir;
    }
    var va=(a.dataset[smSortField]||'').toLowerCase();
    var vb=(b.dataset[smSortField]||'').toLowerCase();
    return va<vb?-smSortDir:va>vb?smSortDir:0;
  });

  filtered.forEach(function(r){container.appendChild(r);});

  var total=filtered.length;
  var pages=Math.max(1,Math.ceil(total/smPerPage));
  smPage=Math.min(Math.max(1,smPage),pages);
  var start=(smPage-1)*smPerPage, end=start+smPerPage;

  smAllRows.forEach(function(r){r.style.display='none';});
  filtered.forEach(function(r,i){r.style.display=(i>=start&&i<end)?'':'none';});

  var nr=document.getElementById('sm-no-results');
  if(nr)nr.style.display=total===0?'block':'none';

  ['email','alias','fwd','size'].forEach(function(f){
    var btn=document.getElementById('sort-'+f);
    if(!btn)return;
    var icon=btn.querySelector('.sm-sort-icon');
    btn.classList.toggle('active',f===smSortField);
    icon.innerHTML=f===smSortField?(smSortDir===1?'&#x25B2;':'&#x25BC;'):'&#x21C5;';
  });

  var pagEl=document.getElementById('sm-pagination');
  if(!pagEl)return;
  if(pages<=1){pagEl.innerHTML='';return;}
  var h='';
  h+='<button class="sm-page-btn" onclick="smGoPage('+(smPage-1)+')"'+(smPage===1?' disabled':'')+'>&#x2039;</button>';
  for(var i=1;i<=pages;i++){
    if(i===1||i===pages||Math.abs(i-smPage)<=2){
      h+='<button class="sm-page-btn'+(i===smPage?' active':'')+'\" onclick="smGoPage('+i+')">'+i+'</button>';
    }else if(Math.abs(i-smPage)===3){
      h+='<span class="sm-page-ellipsis">&#x2026;</span>';
    }
  }
  h+='<button class="sm-page-btn" onclick="smGoPage('+(smPage+1)+')"'+(smPage===pages?' disabled':'')+'>&#x203A;</button>';
  pagEl.innerHTML=h;
}

document.addEventListener('DOMContentLoaded', smInit);

// ── Panneau DNS unifié — ouvre la modale et défile jusqu'à la section voulue ──
function smDnsRecords(key){
  smOpen('sm-dns-records-modal');
  var el = document.getElementById('sm-dns-rec-' + key);
  if (!el) return;
  // Laisser la modale s'afficher avant de défiler + surligner brièvement.
  setTimeout(function(){
    try { el.scrollIntoView({block:'start', behavior:'smooth'}); } catch(e){ el.scrollIntoView(); }
    el.classList.remove('sm-dns-rec-flash');
    void el.offsetWidth;                 // redémarre l'animation même si déjà appliquée
    el.classList.add('sm-dns-rec-flash');
  }, 80);
}

// ── Carte DNS rétractable ──────────────────────────────────────────────
function smToggleDnsCard(){
  var body = document.getElementById('sm-dns-card-body');
  var icon = document.getElementById('sm-dns-toggle-icon');
  if (!body) return;
  var isOpen = !body.classList.contains('collapsed');
  if (isOpen) {
    body.classList.add('collapsed');
    body.style.maxHeight = '0';
    if (icon) icon.classList.remove('open');
  } else {
    body.classList.remove('collapsed');
    body.style.maxHeight = '9999px';
    if (icon) icon.classList.add('open');
  }
}

// ── Modales ───────────────────────────────────────────────────────────
// smOpen / smClose / smBg + fermeture Échap : voir _sm_common.js (injecté dans
// le <head> par le hook ClientAreaHeadOutput). Le smOpen partagé ajoute le focus
// du premier champ éditable — bénéfique pour la modale d'alias de domaine.

// ── Copie ─────────────────────────────────────────────────────────────
function smCopy(id,btn){
  var el=document.getElementById(id);
  el.select(); el.setSelectionRange(0,99999);
  try{
    document.execCommand('copy');
    var o=btn.innerHTML;
    btn.innerHTML='<i class="fa fa-check"></i>';
    btn.style.background='#e8f5e9';
    setTimeout(function(){btn.innerHTML=o;btn.style.background='';},1500);
  }catch(e){}
}

// ── Guide DNS — Changement d'onglet ───────────────────────────────────
// Active l'onglet sélectionné et cache les autres.
// Appelé par onclick="smDnsTab('cpanel')" etc.
function smDnsTab(name){
  // Retirer la classe active de tous les boutons et panneaux
  var allBtns  = document.querySelectorAll('.sm-dns-tab-btn');
  var allPanes = document.querySelectorAll('.sm-dns-tab-pane');
  allBtns.forEach(function(b){
    b.classList.remove('active');
    b.setAttribute('aria-selected','false');
  });
  allPanes.forEach(function(p){p.classList.remove('active');});

  // Activer le bouton et le panneau cibles
  var btn  = document.getElementById('sm-tab-btn-'  + name);
  var pane = document.getElementById('sm-tab-' + name);
  if(btn)  { btn.classList.add('active');  btn.setAttribute('aria-selected','true'); }
  if(pane) { pane.classList.add('active'); }
}

// ── DKIM Toggle — Confirmation avant soumission ───────────────────────
// Évite les clics accidentels en demandant une confirmation.
// Le texte de confirmation est porté par data-confirm sur le bouton.
function smConfirmDkim(form){
  var btn = form.querySelector('button[data-confirm]');
  var msg = btn ? btn.getAttribute('data-confirm') : '';
  // Si le navigateur ne supporte pas confirm() (mode test), on laisse passer
  if(!msg) return true;
  return window.confirm(msg);
}

// ═══════════════════════════════════════════════════════════════════════════
//  ALIAS DE DOMAINE — Fonctions JavaScript
// ═══════════════════════════════════════════════════════════════════════════
//
//  smDaValidateAdd(form) :
//    Validation côté client du formulaire d'ajout d'un alias de domaine.
//    Vérifie le format du nom de domaine (regex basique) avant soumission.
//    NOTE : Cette validation est un confort UX — la vraie validation
//    (regex stricte, limite, doublon, identique au primaire) est côté PHP.
//
//  smDaConfirmDelete(name) :
//    Ouvre la modale de confirmation de suppression en remplissant
//    dynamiquement le nom de l'alias dans le texte et le champ hidden.
//    Utilise textContent (pas innerHTML) pour prévenir les injections XSS.
//
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Valide le formulaire d'ajout d'un alias de domaine avant soumission.
 *
 * SÉCURITÉ : Cette validation est purement côté client (confort UX).
 * La vraie validation (regex stricte, limite, doublon, etc.) se fait
 * côté PHP dans smartermail_adddomainalias(). Un utilisateur malveillant
 * peut contourner cette validation JS — le serveur la bloquera.
 *
 * @param {HTMLFormElement} form Le formulaire à valider
 * @return {boolean} true pour soumettre, false pour bloquer
 */
function smDaValidateAdd(form){
  // Récupérer la valeur du champ, nettoyer et normaliser en minuscules
  var input = form.querySelector('input[name="domain_alias_name"]');
  var val   = (input.value || '').trim().toLowerCase();

  // Réécrire la valeur nettoyée dans le champ (le serveur recevra la version propre)
  input.value = val;

  // Regex de validation basique côté client :
  //   - Au moins un point (domaine.tld)
  //   - Lettres, chiffres, tirets et points uniquement
  //   - Pas de double point
  //   - Longueur minimale de 4 caractères (a.bc)
  // Note : La regex côté PHP est plus stricte (vérifie aussi les labels individuels)
  if(val.length < 4 || val.length > 253 || !/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+$/.test(val)){
    // Mettre le focus sur le champ et marquer visuellement l'erreur
    input.style.borderColor = '#c62828';
    input.focus();
    return false;
  }

  // Réinitialiser la bordure si la validation passe
  input.style.borderColor = '';
  return true;
}

/**
 * Ouvre la modale de confirmation de suppression d'un alias de domaine.
 *
 * Remplit dynamiquement :
 *   - Le nom affiché dans la modale (#sm-da-del-name-display)
 *   - Le champ hidden du formulaire (#sm-da-del-input)
 *
 * SÉCURITÉ :
 *   - textContent est utilisé (pas innerHTML) pour empêcher l'injection XSS.
 *   - .value est utilisé pour le champ hidden (pas d'injection DOM).
 *   - Le nom est déjà échappé par Smarty dans le onclick du pill,
 *     mais on utilise quand même textContent par défense en profondeur.
 *
 * @param {string} name Nom de l'alias de domaine à supprimer
 */
function smDaConfirmDelete(name){
  // Remplir le nom dans le texte de confirmation — textContent = XSS-safe
  var display = document.getElementById('sm-da-del-name-display');
  if(display) display.textContent = name;

  // Remplir le champ hidden du formulaire de suppression
  var input = document.getElementById('sm-da-del-input');
  if(input) input.value = name;

  // Ouvrir la modale de confirmation
  smOpen('sm-da-del-modal');
}

/**
 * Bascule l'affichage du tooltip [i] des alias de domaine.
 *
 * Appelé au clic sur l'icône fa-info-circle. Le tooltip s'affiche
 * au premier clic et se masque au deuxième ou au clic ailleurs.
 *
 * SÉCURITÉ : Aucune donnée utilisateur n'est injectée — le contenu
 * du tooltip est statique (rendu par Smarty côté serveur).
 *
 * @param {Event} e Événement clic — stopPropagation empêche la
 *                   fermeture immédiate par le handler document.click
 */
function smDaToggleTooltip(e){
  // Empêcher le clic de se propager au document (sinon le handler
  // de fermeture ci-dessous le fermerait immédiatement)
  e.stopPropagation();

  var bubble = document.getElementById('sm-da-tooltip-bubble');
  if(!bubble) return;

  // Basculer la visibilité
  bubble.classList.toggle('visible');
}

// ── Fermeture du tooltip au clic ailleurs sur la page ─────────────────
// Quand l'utilisateur clique n'importe où en dehors du tooltip ou de
// l'icône, on masque la bulle. Cela évite que le tooltip reste ouvert
// indéfiniment après un clic sur mobile.
document.addEventListener('click', function(e){
  var bubble = document.getElementById('sm-da-tooltip-bubble');
  var wrap   = document.getElementById('sm-da-tooltip-wrap');
  if(!bubble || !wrap) return;

  // Si le clic est à l'extérieur du conteneur tooltip, fermer
  if(!wrap.contains(e.target)){
    bubble.classList.remove('visible');
  }
});
{/literal}
</script>

{*
  ── Pont PHP → JS ─────────────────────────────────────────────────────────
  On expose quelques valeurs serveur au JS via un objet SM_DNS_CTX :
    - serviceid    : pour construire l'URL des endpoints AJAX
    - csrfToken    : pour valider le POST refreshdns côté serveur
    - checkedAtIso : timestamp ISO de la dernière vérification (rendu PHP)
    - labels       : libellés localisés réutilisés par le JS de refresh

  Tout est échappé via |escape:'javascript' pour éviter toute injection si
  une valeur serveur contiendrait un caractère spécial.
*}
<script>
window.SM_DNS_CTX = {
  serviceid:    {$serviceid|intval},
  csrfToken:    "{$csrfToken|escape:'javascript'}",
  // true = au moins une vérification DNS n'a pas pu lire le cache au render :
  //        le JS déclenche automatiquement un appel checkdns au DOMContentLoaded
  //        pour remplir le cache et mettre à jour les pills + mini-cartes.
  needsLoad:    {if $dnsNeedsLoad}true{else}false{/if},
  checkedAtIso: "{$dnsStatus.checked_at|date_format:'%Y-%m-%d %H:%M:%S'|escape:'javascript'}",
  labels: {
    refresh:    "{$lang.dns_refresh_btn|escape:'javascript'}",
    busy:       "{$lang.dns_refresh_busy|escape:'javascript'}",
    checkedAt:  "{$lang.dns_checked_at|escape:'javascript'}",
    statusOk:   "{$lang.dns_card_status_ok|escape:'javascript'}",
    statusWarn: "{$lang.dns_card_status_warn|escape:'javascript'}",
    statusErr:  "{$lang.dns_card_status_err|escape:'javascript'}",
    statusNa:   "{$lang.dns_card_status_na|escape:'javascript'}",
    spfOk:      "{$lang.dash_spf_ok|escape:'javascript'}",
    spfErr:     "{$lang.dash_spf_err|escape:'javascript'}",
    dkimActive: "{$lang.dkim_status_active|escape:'javascript'}",
    dkimStandby:"{$lang.dkim_status_standby|escape:'javascript'}",
    dkimDisabled:"{$lang.dkim_status_disabled|escape:'javascript'}",
    autoOk:     "{$lang.autodiscover_status_ok|escape:'javascript'}",
    autoWarn:   "{$lang.autodiscover_status_warn|escape:'javascript'}",
    autoErr:    "{$lang.autodiscover_status_err|escape:'javascript'}",
    dmarcOk:    "{$lang.dmarc_status_ok|escape:'javascript'}",
    dmarcErr:   "{$lang.dmarc_status_err|escape:'javascript'}",
    copied:     "{$lang.dmarc_builder_copied|escape:'javascript'}"
  }
};
{literal}

// ── Rafraîchissement DNS via AJAX ─────────────────────────────────────────
//
// Déclenché par le bouton "Actualiser" dans l'en-tête de la carte DNS.
// POST customAction=refreshdns + token CSRF → réponse JSON contenant l'état
// frais des 4 vérifications. Met à jour les pills, mini-cartes et indicateurs.
//
// Pendant la requête :
//   - Le bouton est désactivé et passe en mode spinner
//   - Les pills passent en classe "loading" (animation pulse bleue)
//
// En cas d'erreur réseau ou CSRF, on remet le bouton dans son état initial
// sans modifier les pills (l'utilisateur garde l'état affiché précédemment).
function smRefreshDns(){
  var ctx = window.SM_DNS_CTX;
  if(!ctx) return;

  var btn   = document.getElementById('sm-dns-refresh-btn');
  var label = document.getElementById('sm-dns-refresh-label');
  var pills = document.querySelectorAll('#sm-dns-pills .sm-dns-pill');

  // UI : passer en mode "vérification"
  if(btn){
    btn.disabled = true;
    btn.classList.add('spinning');
  }
  if(label){ label.textContent = ctx.labels.busy; }
  pills.forEach(function(p){
    p.classList.remove('ok','warn','err','na');
    p.classList.add('loading');
  });

  var url = 'clientarea.php?action=productdetails&id=' + ctx.serviceid;
  var body = 'customAction=refreshdns&token=' + encodeURIComponent(ctx.csrfToken);

  // (P1.3) Garde-fou : abandonner la requête si le serveur ne répond pas dans
  // les 20 s (résolveur DNS lent ou en panne côté serveur) au lieu de laisser le
  // bouton figé en « vérification… » indéfiniment.
  var ctrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
  var to   = ctrl ? setTimeout(function(){ ctrl.abort(); }, 20000) : null;

  fetch(url, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'X-Requested-With': 'XMLHttpRequest'
    },
    body: body,
    credentials: 'same-origin',
    signal: ctrl ? ctrl.signal : undefined
  })
  .then(function(r){ return r.json().catch(function(){ return {ok:false,error:'parse'}; }); })
  .then(function(json){
    if(json && json.ok && json.data){
      smApplyDnsStatus(json.data);
      if(json.checked_at_iso){
        smUpdateCheckedAt(json.checked_at_iso);
      }
    } else {
      // Erreur serveur (CSRF, exception) : on ne change pas les pills.
      // Restaurer leur état précédent serait idéal, mais on s'en remet à
      // un rechargement complet de la page si le souci persiste.
      console.warn('[SM] refresh DNS échoué:', json && json.error);
    }
  })
  .catch(function(err){
    if(err && err.name === 'AbortError'){
      console.warn('[SM] refresh DNS : délai dépassé (20s)');
    } else {
      console.warn('[SM] refresh DNS erreur réseau:', err);
    }
  })
  .finally(function(){
    if(to){ clearTimeout(to); }
    if(btn){
      btn.disabled = false;
      btn.classList.remove('spinning');
    }
    if(label){ label.textContent = ctx.labels.refresh; }
  });
}

// ── Application du résultat AJAX dans le DOM ─────────────────────────────
//
// Reçoit l'objet data complet retourné par l'endpoint et met à jour :
//   - les 4 pills (couleur + icône)
//   - les 4 mini-cartes (bordure gauche + texte de statut)
//   - les sous-icônes Autodiscover (CNAME / SRV)
function smApplyDnsStatus(data){
  var ctx = window.SM_DNS_CTX;

  // ─── SPF ───
  var spfStatus = (data.spf && data.spf.status) || 'na';
  smSetPill('spf', spfStatus);
  smSetMini('spf', spfStatus,
    spfStatus === 'ok'  ? ctx.labels.spfOk :
    spfStatus === 'err' ? ctx.labels.spfErr : ctx.labels.statusNa);

  // ─── DKIM ───
  // Le statut DKIM côté DNS public est dans data.dkim_dns.dnsValid.
  // Le statut SM (active/standby/disabled) n'est pas refait par le refresh
  // pour rester rapide — donc on combine simplement avec dnsValid.
  // Si DNS OK ET status SM était 'active' → 'ok'
  // Si DNS KO mais clé existe → on garde l'état précédent (info manquante)
  // Pour simplifier : on traite uniquement le cas dnsValid → vert,
  // sinon on laisse le statut courant (sera réactualisé au prochain rendu).
  if(data.dkim_dns){
    var dkimStatus = data.dkim_dns.dnsValid ? 'ok' : 'err';
    smSetPill('dkim', dkimStatus);
    smSetMini('dkim', dkimStatus,
      dkimStatus === 'ok' ? ctx.labels.dkimActive : ctx.labels.dkimDisabled);
  }

  // ─── Autodiscover ───
  var autoStatus = (data.autodiscover && data.autodiscover.status) || 'na';
  smSetPill('autodiscover', autoStatus);
  smSetMini('autodiscover', autoStatus,
    autoStatus === 'ok'   ? ctx.labels.autoOk  :
    autoStatus === 'warn' ? ctx.labels.autoWarn:
    autoStatus === 'err'  ? ctx.labels.autoErr : ctx.labels.statusNa);
  // Sous-icônes CNAME / SRV
  if(data.autodiscover){
    smSetSubIcon('autodiscover-cname', !!data.autodiscover.has_a_or_cname);
    smSetSubIcon('autodiscover-srv',   !!data.autodiscover.has_srv);
  }

  // ─── DMARC ───
  var dmarcStatus = (data.dmarc && data.dmarc.status) || 'na';
  smSetPill('dmarc', dmarcStatus);
  smSetMini('dmarc', dmarcStatus,
    dmarcStatus === 'ok'  ? ctx.labels.dmarcOk  :
    dmarcStatus === 'err' ? ctx.labels.dmarcErr : ctx.labels.statusNa);
}

// Met à jour une pill (classe + icône) en fonction du statut
function smSetPill(key, status){
  var pill = document.querySelector('#sm-dns-pills .sm-dns-pill[data-key="'+key+'"]');
  if(!pill) return;
  pill.classList.remove('ok','warn','err','na','loading');
  pill.classList.add(status);
  // Choix icône selon statut
  var icon = pill.querySelector('i');
  if(icon){
    icon.className = 'fa fa-' + (
      status === 'ok'   ? 'check' :
      status === 'warn' ? 'exclamation' :
      status === 'err'  ? 'times' : 'minus');
  }
}

// Met à jour une mini-carte (classe de bordure + texte de statut)
function smSetMini(key, status, statusText){
  var mini = document.querySelector('.sm-dns-mini[data-key="'+key+'"]');
  if(!mini) return;
  // Les mini-cartes n'ont pas d'état 'loading' (par choix UX — voir le
  // commentaire CSS du même fichier). Si le caller passe 'loading', on
  // rétrograde en 'na' pour la classe de bordure ; le texte interne reste
  // celui passé par le caller (typiquement "Vérification…").
  var miniStatus = (status === 'loading') ? 'na' : status;
  mini.classList.remove('sm-dns-mini-ok','sm-dns-mini-warn','sm-dns-mini-err','sm-dns-mini-na');
  mini.classList.add('sm-dns-mini-' + miniStatus);
  var span = mini.querySelector('[data-status-text="'+key+'"]');
  if(span){ span.textContent = statusText; }
}

// Met à jour une sous-icône (CNAME / SRV dans la mini-carte Autodiscover)
function smSetSubIcon(key, ok){
  var el = document.querySelector('[data-sub-icon="'+key+'"]');
  if(!el) return;
  el.classList.remove('ok','err');
  el.classList.add(ok ? 'ok' : 'err');
  var icon = el.querySelector('i');
  if(icon){ icon.className = 'fa fa-' + (ok ? 'check-circle' : 'times-circle'); }
}

// Met à jour l'horodatage "Dernière vérification" sous le texte explicatif
function smUpdateCheckedAt(iso){
  var el = document.getElementById('sm-dns-checked-at');
  if(!el) return;
  var ctx = window.SM_DNS_CTX;
  el.textContent = (ctx ? ctx.labels.checkedAt : 'Last check:') + ' ' + iso;
}

// ── Vérification DNS automatique (lazy-load au premier chargement) ───────
//
// Si le cache était vide au moment du render PHP, certaines pills sont en
// statut 'loading' (animation spinner). On déclenche ici un appel checkdns
// AJAX pour remplir le cache et mettre à jour l'UI sans bloquer la page.
//
// Différence avec smRefreshDns :
//   - utilise customAction=checkdns (GET, pas de CSRF requis)
//   - ne touche PAS l'icône du bouton "Actualiser" (l'utilisateur n'a pas
//     cliqué — la page se met à jour silencieusement)
//   - n'affiche pas le label "Vérification…" sur le bouton
function smCheckDnsLazy(){
  var ctx = window.SM_DNS_CTX;
  if(!ctx) return;

  var url = 'clientarea.php?action=productdetails&id=' + ctx.serviceid
          + '&customAction=checkdns';

  // (P1.3) Même garde-fou que smRefreshDns : abandonner après 20 s pour ne pas
  // laisser des pills en 'loading' indéfiniment si le serveur ne répond pas.
  var ctrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
  var to   = ctrl ? setTimeout(function(){ ctrl.abort(); }, 20000) : null;

  fetch(url, {
    method: 'GET',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    credentials: 'same-origin',
    signal: ctrl ? ctrl.signal : undefined
  })
  .then(function(r){ return r.json().catch(function(){ return {ok:false}; }); })
  .then(function(json){
    if(json && json.ok && json.data){
      smApplyDnsStatus(json.data);
      if(json.checked_at_iso){ smUpdateCheckedAt(json.checked_at_iso); }
    }
    // En cas d'erreur, on laisse les pills en 'loading' — un clic sur
    // "Actualiser" donnera au client une autre tentative explicite.
  })
  .catch(function(err){
    if(err && err.name === 'AbortError'){
      console.warn('[SM] checkdns lazy : délai dépassé (20s)');
    } else {
      console.warn('[SM] checkdns lazy erreur:', err);
    }
  })
  .finally(function(){
    if(to){ clearTimeout(to); }
  });
}

// Initialisation au chargement
document.addEventListener('DOMContentLoaded', function(){
  if(!window.SM_DNS_CTX) return;
  // Toujours mettre à jour l'horodatage initial s'il est connu
  if(window.SM_DNS_CTX.checkedAtIso){
    smUpdateCheckedAt(window.SM_DNS_CTX.checkedAtIso);
  }
  // Si le render PHP a indiqué un cache miss, déclencher la vérif live
  if(window.SM_DNS_CTX.needsLoad){
    smCheckDnsLazy();
  }
});

// ── Générateur DMARC : aperçu en direct ──────────────────────────────────
//
// Reproduit la logique de _sm_buildDmarcRecord() côté JS pour que le client
// voie le résultat instantanément sans aller-retour serveur. Les valeurs
// invalides sont silencieusement omises (jamais d'enregistrement cassé).
function smDmarcUpdatePreview(){
  var get = function(id){ var el = document.getElementById(id); return el ? el.value : ''; };
  var policy   = (get('dmarc-policy')    || 'none').toLowerCase();
  var subPol   = (get('dmarc-subpolicy') || '').toLowerCase();
  var adkim    = (get('dmarc-adkim')     || 'r').toLowerCase();
  var aspf     = (get('dmarc-aspf')      || 'r').toLowerCase();
  var pct      = parseInt(get('dmarc-pct') || '100', 10);
  var rf       = (get('dmarc-rf')        || 'afrf').toLowerCase();
  var ri       = parseInt(get('dmarc-ri') || '86400', 10);
  var ruaRaw   = get('dmarc-rua') || '';
  var rufRaw   = get('dmarc-ruf') || '';

  // Whitelists et bornes — identique au PHP
  var allowed = ['none','quarantine','reject'];
  if(allowed.indexOf(policy) < 0) policy = 'none';
  if(subPol !== '' && allowed.indexOf(subPol) < 0) subPol = '';
  if(['r','s'].indexOf(adkim) < 0) adkim = 'r';
  if(['r','s'].indexOf(aspf)  < 0) aspf  = 'r';
  if(isNaN(pct) || pct < 0)   pct = 0;   if(pct > 100) pct = 100;
  if(['afrf','iodef'].indexOf(rf) < 0) rf = 'afrf';
  if(isNaN(ri) || ri < 60) ri = 60;       if(ri > 604800) ri = 604800;

  var tags = ['v=DMARC1', 'p=' + policy];
  if(subPol !== '' && subPol !== policy) tags.push('sp=' + subPol);
  if(adkim !== 'r') tags.push('adkim=' + adkim);
  if(aspf  !== 'r') tags.push('aspf='  + aspf);
  if(pct  !== 100)  tags.push('pct='   + pct);
  if(rf   !== 'afrf') tags.push('rf='  + rf);
  if(ri   !== 86400) tags.push('ri='   + ri);

  // Validation simple des emails RUA/RUF (regex permissive — la vraie
  // validation se fait côté serveur via _sm_buildDmarcRecord si besoin).
  var emailRe = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  ['rua', 'ruf'].forEach(function(tag){
    var raw = (tag === 'rua' ? ruaRaw : rufRaw);
    if(!raw) return;
    var uris = raw.split(',').map(function(s){
      return s.trim().replace(/^mailto:/i, '');
    }).filter(function(s){ return emailRe.test(s); }).map(function(s){ return 'mailto:' + s; });
    if(uris.length){ tags.push(tag + '=' + uris.join(',')); }
  });

  var preview = document.getElementById('dmarc-preview');
  if(preview){ preview.value = tags.join('; '); }
}

// Init du preview à l'ouverture pour que le record soit visible immédiatement
document.addEventListener('DOMContentLoaded', smDmarcUpdatePreview);
{/literal}
</script>

{/if}
