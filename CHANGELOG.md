# Changelog

Toutes les modifications notables de ce module sont documentées dans ce fichier.

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le
versionnement respecte [Semantic Versioning](https://semver.org/lang/fr/) :

- **MAJEUR** — changement incompatible avec la version précédente (refonte DB,
  rupture d'API publique, suppression de fonctionnalité).
- **MINEUR** — nouvelle fonctionnalité rétrocompatible.
- **CORRECTIF** — correction de bug ou de sécurité, sans changement de comportement.

## [2.0.3] - non publiée

### Corrigé — chemin du domaine erroné sur un serveur SmarterMail Linux

*Create* construisait le chemin de stockage du domaine avec un `\` codé en dur. Sur un
SmarterMail Linux, un *Domains path* `/var/lib/smartermail/domains/` donnait
`/var/lib/smartermail/domains/\example.com` : un dossier mal nommé ou un échec de *Create*,
selon le serveur.

- Nouvelle fonction `_sm_domainStoragePath()` (`lib/SmarterMailPackages.php`), appelée par
  *Create* : un *Domains path* qui commence par `/` est un chemin Linux et reçoit `/` ; tout le
  reste (lettre de lecteur, partage UNC `\\serveur\…`) garde `\`. Les forfaits Windows donnent
  exactement le même chemin qu'avant.
- Le chemin vit sur le serveur SmarterMail, pas sur celui de WHMCS : le séparateur se déduit du
  chemin saisi, jamais de `DIRECTORY_SEPARATOR`.
- Sur un serveur Linux, le forfait doit contenir un chemin qui commence par `/`, en général
  `/var/lib/smartermail/domains/`. Un forfait resté en `C:\…` fait toujours échouer *Create*.

### Outils et documentation

- Prérequis fr/en : SmarterMail « sous Windows ou Linux » (README, installation).
- *Domains path* : exemple Linux dans le texte d'aide de l'éditeur de forfait, dans
  `configuration.md` et dans `modules/README.md` ; `troubleshooting.md` signale un forfait resté
  en `C:\…` sur un serveur Linux.
- `tools/test_billing_forfaits.php` : 90 assertions (+8, section F7 : chemins Windows, UNC et
  Linux).

## [2.0.2] - non publiée

### Corrigé — le choix « — Select a plan — » attribuait le forfait #1

Dans *Module Settings* du produit, l'option « — Select a plan — » avait la clé `''`. WHMCS ne
conserve pas une clé vide dans un menu à options associatives : il la rendait avec
`value="#1"` (constaté sur WHMCS 9.0, pour tous les produits). Un produit enregistré sans choix
explicite recevait donc **en silence le forfait #1** ; sur un produit déjà au forfait #1, deux
options étaient marquées `selected`.

- Le choix « aucun forfait » a maintenant la clé **`#0`** (constante `SM_PLAN_NONE`), au format
  `#<id>` des autres options, et c'est la valeur par défaut du réglage. Elle se lit « aucun
  forfait » partout : *Create* refusé avec message, facture laissée au prix du produit,
  migration 1.x et décompte par forfait l'ignorent.
- Un `configoption1` vide (produit jamais enregistré, ou avant 2.0.2) reste « aucun forfait ».
- Les produits enregistrés **avant** 2.0.2 sans choisir de forfait ont pu recevoir le forfait #1
  sans que personne le voie : vérifier le forfait de chaque produit SmarterMail.

### Corrigé — textes français codés en dur dans l'espace client anglais

Un client anglophone voyait encore du français à plusieurs endroits ; tout passe maintenant par
`lang/english.php` et `lang/french.php` (593 clés de chaque côté) :

- **Information du service** : « Stockage : … + Protocoles : … » sous le montant → clé
  `amount_breakdown`.
- **Liste des comptes courriel** : unités `Go` / `Mo` / `Ko` de la colonne d'espace → clés
  `dash_storage_go`, `unit_mb`, `unit_kb`.
- **Gestion d'une boîte** : unités `Mo` de la barre d'utilisation ; infobulles de la barre
  d'outils du répondeur automatique (Gras, Italique… Vue code HTML) et invite du bouton Lien →
  clés `rte_*`. Les deux phrases françaises ajoutées sous les descriptions EAS et MAPI sont
  retirées (la description EAS dit déjà « Ideal for iPhone and Android »), comme dans la
  création d'une boîte.
- **Alias de domaine** : le bouton affichait « + + Domain Alias » (icône + texte) ; le « + »
  est retiré du libellé.

### Outils et documentation

- `tools/test_billing_forfaits.php` : 82 assertions (+4 : aucune clé vide dans le menu,
  « #0 » = aucun forfait, choix vide d'avant 2.0.2, produit « #0 » ni migré ni compté).
- Documentation fr/en réécrite (achat, installation, forfaits avec exemples chiffrés,
  facturation, espace client, administration, nouvelle page Dépannage/FAQ), avec captures.

## [2.0.1] - 2026-12-10

### Ajouté — vérification manuelle des mises à jour

Sur la ligne **Updates** de l'onglet **Licence**, une icône (⟳, « Check for updates now »)
interroge aussitôt le serveur d'activation. Plus besoin de ressaisir la clé ni d'attendre le cron
quotidien pour voir une nouvelle version.

- Action `checkupdates` de l'addon : heartbeat **forcé** (ignore l'intervalle de 12 h), puis
  message selon le résultat — version disponible (le bouton *Update* apparaît aussitôt), hors
  fenêtre (*Renew*), déjà à jour, ou serveur injoignable (le dernier état connu est conservé).
- Proposée dès qu'une clé est enregistrée ; la date de la dernière vérification réussie
  s'affiche dessous (*Last checked*). `SmarterMailActivation::status()` expose
  `last_checked_at`.

> Première mise à jour **vérifiée par signature** : 2.0.0 → 2.0.1 (la 2.0.0 contient la clé
> publique `smartermail-a`).

## [2.0.0] - 2026-12-10

**Version majeure : le forfait devient obligatoire.** Les 23 réglages individuels du produit et
leur repli « hérité » disparaissent : un produit SmarterMail n'a plus qu'un réglage, son
**forfait**. Seul le parc d'Astral utilise le module, et ses deux produits ont déjà un forfait.

> **Avant de mettre à jour :** vérifier sur chaque forfait les deux champs que la 1.x ignorait
> (voir *Corrigé*) — *Delete the mail data on termination* et *Number of domain aliases*. Ils
> s'appliquent dès la 2.0.0.

### Retiré — les 23 réglages « hérités » du produit

- `smartermail_ConfigOptions()` ne déclare plus qu'un réglage, **Plan**. WHMCS numérote les
  réglages par position : il passe donc de `configoption24` à `configoption1`, avec des valeurs
  `#<id>` (le `#` le distingue de l'ancien `configoption1`, « Go par tranche »).
- Supprimés : `_sm_legacyConfigToPackage()` (conversion des anciens réglages), la lecture de
  `mod_sm_product_settings` (`_sm_getProductSettings()`, `_sm_ensureProductSettingsTable()`,
  `_sm_productSettingsDefaults()`) et l'outil `tools/diag_packages.php`. La table reste en base,
  intacte ; plus rien ne la crée ni ne la lit.
- Onglet **Product settings (legacy)** de l'addon, avec ses actions *Save*, *Apply to active
  services* et *Convert to plan*, et `_sm_saveProductSettings()`. Un ancien lien
  `&view=products` affiche l'onglet *Plans*.

### Modifié — produit sans forfait

Un produit sans forfait (aucun choisi, ou forfait introuvable) n'emprunte plus d'anciens réglages :

- **Create** et **ChangePackage** refusent, avec un message (`err_no_plan`, fr/en) et une ligne
  au journal d'activité.
- **Facture** : le hook laisse la ligne au prix du produit, sans détail d'usage ni EAS/MAPI, et
  l'inscrit au journal.
- **Espace client** : rien de facturable n'est proposé (ni EAS/MAPI, ni alias de domaine) ;
  **Terminate** conserve les fichiers.
- Un **forfait utilisé** par un produit ne peut plus être supprimé (bouton désactivé dans la
  liste, refus aussi dans `_sm_deletePackage()`).

### Ajouté — migration automatique du forfait

`_sm_migratePlanSlot()` recopie le forfait de chaque produit SmarterMail de `configoption24` vers
`configoption1` (`#<id>`). Elle tourne à l'ouverture de l'addon (la première page après une mise
à jour en un clic), de la page produit et au cron quotidien. Idempotente : un produit migré, un
produit sans forfait ou un produit dont le choix est vide ne sont pas touchés. Tant qu'un produit
n'est pas migré, le module lit encore son forfait en `configoption24`, que la migration n'efface
pas.

> **Retour en arrière :** une 1.x relit `configoption24`. Un produit réenregistré en 2.0.0 peut
> l'avoir perdu (WHMCS réécrit les réglages du produit) ; la 1.x lirait alors le n° de forfait
> comme une taille de tranche. Restaurer la base plutôt que de revenir en 1.x.

### Corrigé — deux champs du forfait étaient ignorés

- **Résiliation** : `smartermail_TerminateAccount()` lisait l'ancien réglage du produit
  (`configoption8`), même quand le produit avait un forfait. Elle suit maintenant le champ du
  forfait, renommé *Delete the mail data on termination* (le domaine est toujours retiré ; la
  case décide des fichiers).
- **Alias de domaine** : l'espace client, l'ajout et la suppression lisaient `configoption17`. Ils
  suivent maintenant *Number of domain aliases* du forfait.

### Outils et documentation

- `tools/test_billing_forfaits.php` : 78 assertions (83 en mode `masked`) — choix du forfait
  (2.0, 1.x non migré, sans forfait), migration, décompte par forfait, suppression protégée.
- `tools/diag_billing.php` et `tools/diag_proto_usage.php` lisent le forfait (avant : les anciens
  réglages).
- Documentation fr/en : `configuration.md` décrit les champs du forfait ; installation,
  facturation, espace client et administration mis à jour.

## [1.31.0] - jamais publiée seule (incluse dans 2.0.0)

### Ajouté — signature des archives (comme Toolbox et WSA)

HTTPS protégeait le **transport**, pas la **source** : quiconque pouvait écrire sur le CDN
(compte FTP, cPanel) ou contrôlait le serveur d'activation pouvait faire installer n'importe quel
zip bien formé par le bouton de mise à jour. Désormais, seule une archive construite et signée sur
le poste de déploiement est acceptée.

- **Archive** : `manifest.json` (produit, version, `key_id`, sha256 de chaque fichier) +
  `manifest.json.sig` (RSA-SHA256) à la racine du zip, produits par `build/package.ps1` sur
  l'arborescence finale (encodée). CDN, serveur d'activation et `download-grant` inchangés.
- **Module** : `SmarterMailUpdater::verifySignedEntries()`, appelée par `readArchive()` **avant**
  toute écriture. Refus si l'archive n'est pas signée, si la clé n'est pas épinglée
  (`SIGNING_KEYS`), si la signature est fausse, si produit ou version diffèrent (pas de rejeu),
  ou si un seul fichier est modifié, ajouté ou retiré. RSA plutôt qu'Ed25519 : OpenSSL est
  présent sur tout serveur WHMCS. L'extension `openssl` rejoint `zip` et `curl` dans les
  prérequis du bouton.
- **Clé privée** : générée par `tools\deploy.bat --init-signing`, rangée **chiffrée** dans
  `deploy.json` (dossier `-private` du poste de déploiement) par le secret de déploiement, et
  passée à `build/signing.php` par l'entrée standard — jamais en clair sur le disque. La clé
  publique est épinglée dans `lib/SmarterMailUpdater.php`.
- **Build** : l'archive est vérifiée par le code même du module (`signing.php verify`), puis par
  le module **encodé** sous chaque Loader (`build/test-encoded.php`). Échec = archive supprimée.
- **deploy** : en publication réelle, refuse sans clé, avec une clé non épinglée, ou avec une clé
  inconnue de la release précédente (le parc refuserait la mise à jour).
- `tools/test_updater.php` : 155 assertions (dont 11 attaques sur la signature, racine intacte
  à chaque refus).

> Les installations vérifient avec les clés de **leur** version : le passage 1.30.x → 1.31.0
> n'est pas encore vérifié, tous les suivants le sont.

## [1.30.0] - non publiée

### Modifié — l'administration est en anglais

Tout ce que voit un **administrateur** est désormais en anglais international (orthographe
britannique, comme `lang/english.php` et la documentation anglaise). L'**espace client ne
change pas** : français ou anglais selon la langue du client (`lang/` et `templates/` intacts),
factures comprises.

- **Addon** renommé **« SmarterMail — Plans »** ; onglets *Plans*, *Global settings*,
  *Product settings (legacy)*, *Licence* ; badge, messages, fenêtre de mise à jour
  (*Cancel* / *Update*).
- **Module serveur** : nom « SmarterMail (Email Hosting) » ; les 24 réglages du produit
  (libellés identiques à `documentation/en/configuration.md`) — clés, types, valeurs par défaut
  et options des listes **inchangés**, aucun produit existant n'est touché.
- `_sm_lang()` : en contexte **admin** (`ADMINAREA`) ou **cron** (CLI), toujours l'anglais.
  Avant, Create / Suspend / Terminate / ChangePackage / TestConnection répondaient dans la
  langue du client du service.
- **Journal d'activité** : tous les messages du module (≈ 160) en anglais.
- Erreurs techniques de l'API (« HTTP error », « cURL network error »…) et noms des
  **métriques d'usage** WHMCS en anglais : ce sont des chaînes uniques, vues aussi côté client.
- Erreurs internes du client de licence en anglais (`empty key`, `not activated`,
  `invalid version`) ; comparaisons mises à jour.

### Modifié — mise à jour en un clic

- **Une seule** copie de la version précédente est conservée (au lieu de 3), pour ne pas
  encombrer le disque.
- La fenêtre présente la sauvegarde de la base comme une **précaution** : la mise à jour ne
  remplace que des fichiers et ne modifie pas la base de données.

### Documentation

- fr/en : nom de l'addon, libellés et messages de l'onglet Licence ; la doc française cite les
  réglages du produit par leur libellé anglais, tel qu'affiché dans WHMCS.

## [1.29.1] - 2026-12-10

Aucun changement de code : seule `MODVersion` change. Version publiée pour éprouver **en
réel** la mise à jour en un clic de la 1.29.0 (onglet Licence → Mettre à jour, 1.29.0 → 1.29.1),
sur un vrai WHMCS, contre le vrai `download-grant` et le CDN.

## [1.29.0] - 2026-12-10

### Ajouté — mise à jour du module en un clic, depuis WHMCS

Quand la licence est active et qu'une version plus récente est **couverte** par la fenêtre de
mises à jour, l'onglet **Licence** de l'addon propose un bouton **Mettre à jour**.

- **Fenêtre de confirmation maison** (sans dépendance au Bootstrap de WHMCS) : elle demande de
  **sauvegarder la base de données** — case à cocher obligatoire avant d'activer « Mettre à
  jour » — puis affiche la progression. La copie automatique ne couvre que les fichiers ; la
  nouvelle version peut faire évoluer ses tables dès son premier chargement.
- **Rechargement automatique** à la fin : la requête de mise à jour tourne avec l'ancien code
  déjà compilé, c'est le rechargement qui exécute la nouvelle version. La page rechargée
  confirme la version **réellement** en service (avertit si OPcache sert encore l'ancienne).
- `lib/SmarterMailUpdater.php` — **tout ou rien** : heartbeat forcé (la version est-elle
  toujours couverte, et est-ce bien celle que l'admin a confirmée ?), `download-grant`,
  téléchargement HTTPS dans un dossier privé hors de l'arborescence web, contrôle de l'archive
  **avant** toute écriture (chemins sûrs, fichiers indispensables, `MODVersion` = version
  demandée, empreinte sha256 si le serveur la fournit), contrôle des droits d'écriture de chaque
  fichier, **copie zip** de l'installation actuelle (3 conservées), remplacement atomique fichier
  par fichier — `hooks.php` en dernier —, restauration complète à la moindre erreur, invalidation
  d'OPcache, version relue sur le disque. Verrou : jamais deux mises à jour simultanées.
- Rien n'est jamais supprimé, rien d'autre que `modules/servers/smartermail/` et
  `modules/addons/smartermail_billing/` n'est écrit, et la base de données n'est pas touchée.
- `SmarterMailActivation` : `downloadGrant()`, canal suivi mémorisé depuis le heartbeat
  (`available`), `versionFromString()` partagé avec l'installeur.
- `tools/test_updater.php` — 112 assertions sur une fausse racine WHMCS : chemin nominal,
  chaque refus (racine identique à l'octet près), panne d'écriture à mi-parcours (tout est
  restauré), droits, verrou, chemins d'archive hostiles.

> Les installations en 1.28.x se mettent à jour **une dernière fois à la main** vers 1.29.0 :
> le bouton n'existe qu'à partir de cette version.

## [1.28.1] - 2026-12-09

### Corrigé — après une activation, l'état lu était celui d'avant

Constaté en production : la page affichait le bandeau vert « Module activé » et, juste en
dessous, le badge **« Non activé »**.

`_sm_getGlobalSetting()` garde un **cache statique par clé** que `_sm_setGlobalSetting()`
n'invalide pas. Tout ce qui relisait l'état après l'écriture — dans la même requête — recevait
la valeur d'avant. Le piège était documenté dans l'en-tête de `SmarterMailActivation.php` ;
seule `saveState()` s'en protégeait, pas `state()` relu ensuite par le badge et le panneau.

- **Mémoire d'instance** : `saveState()` la met à jour en même temps que la base, `state()` la
  préfère. `activated` est recalculé à chaque écriture, pour qu'une révocation le fasse bien
  retomber à faux.

### Corrigé — le heartbeat d'activation ne tournait jamais

Même cause, conséquence plus coûteuse. L'addon déclenche un heartbeat immédiatement après une
activation réussie ; celui-ci relisait l'état périmé, se croyait **non activé** et se sautait.

Le journal du serveur d'activation le montre sans ambiguïté : `POST /api/v1/enroll → 200`,
puis **plus rien**. `latest_version` et `max_version` restaient donc vides jusqu'au cron du
lendemain.

> Le chemin du cron quotidien, lui, n'a jamais été affecté : il crée une instance neuve et lit
> l'état avant toute écriture.

### Corrigé — « À jour » était affirmé sans aucune vérification

Quand `latest_version` est `null` — activé, mais jamais interrogé — `status()` retombait sur
`up_to_date`. Le module annonçait donc **« À jour — aucune version plus récente n'est
disponible »** à un client qui venait d'activer, sans qu'aucune vérification n'ait eu lieu.
Une affirmation tirée du vide, et la plus trompeuse possible : elle dissuade de chercher plus
loin.

- Nouvel état **`not_checked`** : « Pas encore vérifié — la recherche de mises à jour a lieu
  une fois par jour. » Le badge reste « Actif » mais son infobulle le dit aussi.

### Tests — 13 assertions de régression (86 au total)

`tools/test_activation.php` reproduit désormais **fidèlement** le cache statique de production
(`SM_KV_STATIC_CACHE`) : une clé lue une fois ne change plus, même après écriture. Sans les
correctifs, 7 assertions tombent — vérifié en les neutralisant.

## [1.28.0] - 2026-12-08

### Ajouté — licence du module : clé d'activation + fenêtre de mises à jour

Prépare la vente du module à des tiers. Règle commerciale : l'achat donne un droit
d'**exécution perpétuel** + **un an de mises à jour**, repoussé par le renouvellement. Passé
l'échéance le module **fonctionne à l'identique** ; seules les mises à jour sont refusées.
**Aucun kill-switch, jamais.**

> **Ce fichier ne décide de rien — et c'est voulu.** Le verrou réel est le `download-grant` du
> serveur d'activation (volet A3) : sans autorisation, aucune URL signée Ed25519 n'est émise, et
> une telle URL ne se fabrique pas. Un `if (licenceActive())` ici ne protégerait rien — IonCube
> empêche de *lire* le code, pas de *corriger un booléen*.
>
> Conséquence heureuse : ce client est purement **informatif**, donc totalement tolérant.

- **`lib/SmarterMailActivation.php`** — client autonome : `activate(clé)` → `enroll`,
  `heartbeat()` → fenêtre de mises à jour, `status()` → verdict prêt à afficher. État complet
  (clé, jeton, fenêtre, horodatages) dans le K/V existant `mod_sm_settings` — **aucune table
  créée**.
- **Heartbeat quotidien** dans le hook existant `DailyCronJob`, sous `try/catch`. **Jamais**
  dans `InvoiceCreation` ni `CreateAccount` : un appel réseau de licence ne doit pas pouvoir
  faire rater une facture.
- **Tolérance structurelle** : aucune fonction ne lève vers l'appelant. Serveur injoignable,
  HTTP 500, JSON illisible, `support` absent, types inattendus, K/V corrompu, licence échue,
  jamais activée → le module fonctionne exactement pareil.
- **Grâce hors ligne de 14 jours** : on conserve le dernier état connu. Au-delà, l'état devient
  « inconnu » plutôt que de prétendre savoir — et ne bloque toujours rien.
- **Réactivation autonome** : sur `401` (jeton révoqué, typiquement la clé réactivée ailleurs),
  le client retente un enrôlement avec la clé stockée. Si elle lui appartient encore, l'incident
  se résout **sans ticket**.
- **Serveur d'activation** : `https://activation.astral360.com`, surchargeable par le réglage
  global `activation_url` (essais en sandbox).
- **Empreinte stable** (`sha256(SystemURL + chemin)`) : survit aux mises à jour du module et de
  WHMCS, sinon chaque déploiement consommerait une re-liaison de clé et déclencherait le
  cooldown de 7 jours côté serveur. Hachée, donc l'arborescence du client n'est pas transmise.
- **Clé masquée** à l'affichage et dans les journaux (`SMWM-AB3CD-…-PQ6RS`) : une clé vaut une
  licence et circule par courriel et captures d'écran.
- **Verdict de mise à jour comparé à `max_version`** — la plus récente version *couverte*,
  calculée par le serveur — **jamais à une date évaluée localement** : l'horloge du serveur d'un
  client finira par mentir. Quatre états : `up_to_date`, `update_available` (+ version cible),
  `update_blocked` (du neuf existe hors fenêtre → renouveler, la version refusée est nommée),
  `unknown`.

### Ajouté — `build/package.ps1` : pipeline de distribution IonCube

Produit `dist/smartermail-<version>-php<cible>.zip`, prêt pour le CDN et pour
`POST /admin/releases`. Version lue dans `MODVersion` — source de vérité unique.

**Liste blanche, pas liste d'exclusions.** Une liste d'exclusions laisse passer tout fichier
*nouveau* : un jour quelqu'un ajoute des notes ou un diagnostic, et ça part chez le client sans
que personne ne le voie. Ici rien ne part qui ne soit nommé, et un fichier attendu manquant
**interrompt** la construction au lieu de livrer un module amputé.

> **Ce qui a motivé ce choix** : `CHANGELOG.md` contient les domaines de **vrais clients**
> d'Astral (noms de tickets). Le module se vend à des hébergeurs — donc à des concurrents. Ce
> fichier ne doit jamais sortir. Même constat corrigé dans un commentaire de `SmarterMailApi.php`
> qui nommait un client.

Encodé : `smartermail.php`, `hooks.php`, `lib/*.php`, l'addon. En clair : `lang/*.php`,
`templates/*.tpl`, `*.css`, `*.js` — le revendeur doit pouvoir traduire et adapter sa
présentation.

Sept contrôles, **chacun vérifié en le faisant échouer** :

| Contrôle | Pourquoi |
|---|---|
| `.php` hors liste blanche | un fichier de logique oublié = module cassé chez un client qui vient de payer |
| Noms internes (`*test*`, `*notes*`, `*diag*`…) | contrepartie du glob `lib/*.php`, qui embarque tout nouveau fichier |
| `require_once` tous satisfaits | contrôle d'intégrité : un fichier requis absent tue le module au chargement |
| Lint PHP de tous les fichiers | **avant** l'encodage : après, un fichier n'est plus vérifiable |
| Fuite de données clients (en clair) | erreur fatale sur les domaines de tickets |
| Noms d'hôtes d'Astral (en clair) | avertissement ; `-Strict` les rend fatals |
| Signature ionCube présente | une option d'encodeur mal passée livrerait le code en clair sous un nom rassurant |

- **Nom d'archive contraint par le serveur** : le `download-grant` refuse `file_version_mismatch`
  si le nom ne porte pas la version. Le script le vérifie avant de construire.
- **`-SkipEncode`** valide toute la chaîne sur un poste sans encodeur ; l'archive porte alors
  `-SOURCE` dans son nom, pour rendre impossible de publier le source par erreur.
- **Manifeste JSON** (sha256, taille, liste des fichiers avec leur mode) à côté de l'archive.
- `dist/` ajouté à `.gitignore`.

**Deux défauts de plateforme corrigés pendant l'écriture** :

1. `CreateFromDirectory` écrit les chemins avec le séparateur de l'OS, donc des **antislashs**.
   Le client déballe sur un WHMCS **Linux** : `unzip` aurait créé un unique fichier nommé
   `modules\servers\…\hooks.php` au lieu de l'arborescence — installation silencieusement
   cassée, invisible depuis Windows. L'archive est désormais construite entrée par entrée, et un
   contrôle refuse toute entrée contenant un antislash.
2. Sous Windows PowerShell, la sortie d'erreur d'un `.exe` devient un `ErrorRecord` : la première
   erreur de syntaxe PHP faisait remonter une trace `NativeCommandError` au lieu du rapport
   lisible — précisément quand l'opérateur en a besoin. C'est `cmd` qui fusionne les flux
   maintenant. (Le script est aussi enregistré **avec BOM** : sans lui, PowerShell 5.1 lit
   l'UTF-8 en ANSI et le fichier ne s'analyse même pas.)

### Ajouté — addon : onglet « Licence » + badge d'état

- **Badge dans l'en-tête**, visible sur *toutes* les vues de l'addon, cliquable vers l'onglet :
  *Actif · MAJ jusqu'au JJ-MM-AAAA* · *MAJ X.Y.Z disponible* · *Hors support* · *Non activé* ·
  *Licence réutilisée ailleurs* · *Statut inconnu*. Rendu sous `try/catch` : un badge ne doit
  jamais pouvoir empêcher la page de s'afficher.
- **Onglet « Licence »** : état détaillé (version installée, clé masquée, échéance, verdict de
  mise à jour) + champ d'activation par clé. La casse et les espaces d'un copier-coller de
  courriel sont tolérés.
- **Codes serveur traduits en gestes** : `unknown_key`, `key_product_mismatch`, `key_suspended`,
  `key_revoked`, `key_rebind_cooldown` deviennent des messages qui disent quoi faire — et non
  un code d'erreur.
- **Heartbeat immédiat après activation** : sans lui, la fenêtre de mises à jour resterait vide
  jusqu'au prochain cron et l'admin croirait l'activation incomplète.

Deux règles de rédaction gouvernent toute cette interface, et sont **vérifiées mécaniquement** :

1. **Aucun état ne laisse croire que le module s'arrête.** L'exécution est perpétuelle. Un
   hébergeur qui croit son courriel en péril ouvre un ticket — ou se « protège » en
   désinstallant. Tout état non nominal porte donc une réassurance explicite.
2. **Un état non payé ne s'affiche jamais en vert**, et la version concernée est toujours
   nommée : « une mise à jour est disponible » sans numéro n'aide ni à décider, ni à renouveler.

### Corrigé — version installée illisible hors du module serveur

`installedVersion()` lisait `smartermail_MetaData()`, **absente** du contexte de l'addon et du
hook `DailyCronJob` (qui n'incluent que les `lib/`). La version rapportée aurait été `0.0.0` et
le module aurait annoncé une mise à jour **en permanence, à tous ses clients**. Repli ajouté :
`versionFromSource()` lit `MODVersion` dans le source sans l'exécuter (lecture bornée à 40 Ko),
donc une seule source de vérité, aucune version maintenue en double.

### Ajouté — `tools/test_activation.php` (73 assertions) et `tools/test_activation_ui.php` (39)

Porte d'abord sur ce qui coûterait le plus cher : **qu'il soit impossible de bloquer le module**.
Un afficheur qui casserait l'espace client d'un hébergeur parce qu'un serveur d'activation est en
panne coûterait bien plus que la licence qu'il affiche. Couvre aussi le risque symétrique —
annoncer une mise à jour non téléchargeable (ticket inutile) ou cacher qu'il faut renouveler
(renouvellement perdu).

**Trois défauts attrapés avant toute mise en ligne**, tous dans du code que la relecture
laissait passer :

1. La promesse « aucune exception » ne tenait que pour les helpers `_sm_act*()`, **pas pour la
   classe** — un transport qui lève traversait `activate()` et `heartbeat()`. La garantie est
   désormais **structurelle** : tous les appels internes passent par une enveloppe `call()`, de
   sorte que la tolérance du module ne dépend plus de la discipline du transport.
2. `_sm_billing_licenseBadge()` retombait sur un **vert « Actif »** pour toute valeur de licence
   non reconnue (champ renommé côté serveur, état corrompu) — un client aurait cessé de
   renouveler en toute bonne foi. Remplacé par une **liste blanche** : tout ce qui n'est pas
   explicitement `active` est « inconnu ».
3. `versionFromSource()` déclenchait un `Warning` PHP dans le journal de WHMCS si on lui passait
   un répertoire (`is_readable()` est vrai pour un répertoire) — `is_file()` ajouté. Et son cache
   `static`, partagé par tout le processus, est devenu un cache **par instance**.

## [1.27.10] - 2026-11-12

### Corrigé — jeton d'étape SmarterMail : espace client vide, puis message trompeur

Ticket `virtu-ose.ca` : le service WHMCS contenait les bons identifiants, aucune erreur
n'était affichée, mais **aucune boîte courriel** n'apparaissait — alors qu'elles existaient
bien dans SmarterMail.

**Cause racine** (confirmée en production) : le mot de passe du compte ne respectait plus la
**politique de mots de passe** de SmarterMail. Le serveur imposait donc un changement de mot
de passe, et traitait le compte comme bloqué à une étape d'authentification. Remplacer le mot
de passe a tout réglé.

Le mécanisme, qui n'est **pas documenté publiquement** par SmarterMail :

1. `POST …/auth/authenticate-user` **réussit** et renvoie un `accessToken` — mais ce jeton
   n'est valable que pour **l'étape en cours** (changer le mot de passe, compléter une 2FA).
2. Tout autre endpoint le refuse : `403 — AuthStep not allowed for this endpoint`.
3. `getUsers()` traduisait l'échec en `return []`. Résultat : **liste vide, zéro erreur,
   zéro trace** — le symptôme le plus coûteux à diagnostiquer.

> Conséquence importante : une authentification réussie ne prouve **rien** sur l'utilisabilité
> du jeton. Le module faisait cette hypothèse partout.

- **Sonde de jeton** (`SmarterMailApi::domainScopeOf()`) : après une connexion directe
  réussie, un `GET …/settings/domain/data` vérifie que le jeton permet réellement d'agir,
  **et sur quel domaine**. Attrape le jeton d'étape ci-dessus **et** un second piège : un
  jeton appartenant à un **autre** domaine (possible via le repli « username seul » de
  `loginDomainAdminDirectFull()`), qui afficherait les boîtes d'un autre client. Résultat mis
  en cache par jeton — un seul appel supplémentaire par requête.
- **Prudence volontaire** : si l'appel réussit sans qu'on sache lire le nom du domaine, le
  jeton est accepté (`ok = true`, `domain = null`). On ne rejette que sur **preuve positive
  d'échec** — aucun service fonctionnel ne peut être cassé par la sonde.
- **Message actionnable au lieu d'un mensonge.** Un jeton d'étape n'a rien de temporaire :
  répondre « temporairement indisponible, réessayez plus tard » poussait le client à
  **attendre** au lieu d'ouvrir un ticket — la panne restait donc invisible. Nouvelle clé
  `err_auth_step_required` (FR + EN), et le journal admin nomme directement le geste à faire :
  corriger le mot de passe dans SmarterMail, puis le refléter dans le service WHMCS.
- **Le compte SysAdmin du serveur est couvert aussi** : s'il tombe sous le même blocage, c'est
  **tous** les domaines du serveur qui s'arrêtent d'un coup. Le journal le dit explicitement
  au lieu de laisser croire à une panne réseau.
- **Repli automatique** conservé pour les autres causes (jeton d'un autre domaine, droits
  manquants) : bascule sur l'**impersonification SA**, qui fournit un vrai jeton de domaine.
  L'échec d'authentification (mauvais mot de passe) conserve son comportement : `err_domain_not_ready`.

### Ajouté — diagnostic de la réponse d'authentification, sans divulgation

`loginDomainAdminDirectFull()` jetait toute la réponse d'`authenticate-user` sauf le jeton.
Elle est désormais résumée dans le journal admin — ce qui aurait identifié ce ticket
immédiatement.

Le message `AuthStep` étant absent de la documentation SmarterMail, on ne peut pas savoir
d'avance quel champ porte l'information. La méthode remonte donc **tous** les champs scalaires
et retire les secrets par **motif sur le nom** (`token`, `password`, `secret`, `key`, `totp`…),
si bien qu'un champ sensible introduit par une future version est exclu d'office.

> Le masquage ne s'applique qu'aux **chaînes** : un booléen ne peut pas être un secret. Sans
> cette nuance, `requiresPasswordChange` — le champ le plus utile, qui contient « password » —
> était masqué en « (présent, 1 car.) », supprimant précisément l'information cherchée. Défaut
> attrapé par le banc d'essai avant toute mise en ligne.

### Corrigé — `getUsers()` n'échoue plus en silence

Une liste vide était indistinguable d'un domaine sans aucune boîte. En cas d'échec API, le
code HTTP et le message d'erreur sont désormais journalisés avant le `return []`. Cette classe
entière de bug — « rien ne s'affiche, rien n'est tracé » — devient diagnosticable au premier
coup d'œil dans le journal d'activité.

### Ajouté — `tools/test_domain_scope.php` (54 assertions)

Garde-fou sur les **deux risques opposés** de ce correctif, avec le vrai code de production
(seul le transport HTTP est simulé) : trop laxiste → on affiche le vide, ou les boîtes d'un
**autre** client ; trop strict → on casse des services qui fonctionnaient. Couvre le cas
nominal, le jeton d'étape, le détecteur `isAuthStepRefusal()` (reformulations entre builds
reconnues, `NO_PERMISSIONS` et autres codes écartés), la non-divulgation du résumé
d'authentification, le jeton d'un autre domaine, les cinq formes de réponse au nom de domaine
illisible (toutes **acceptées**), les clés `name`/`domain`/`domainName`, les pannes réseau,
l'endpoint sondé et le cloisonnement du cache par jeton.

## [1.27.9] - 2026-10-22

### Corrigé — impersonification SA→DA : route héritée remplacée par une cascade

`loginDomainAdmin()` n'utilisait que `POST …/sysadmin/manage-domain/{domaine}`. Sur
SmarterMail 9777 cette route répond **`400 — NO_PERMISSIONS` même avec « Allow
impersonation » activé** sur le compte : elle est **dépréciée** côté SmarterMail.

- **Cascade dans un helper partagé** (`impersonateDomain()`), utilisé à la fois par
  `loginDomainAdmin()` et `loginDomainAdminFull()` — un seul chemin de code, donc les deux
  variantes ne peuvent plus diverger :
  1. route **héritée** `sysadmin/manage-domain/{domaine}` (compatibilité anciens builds) ;
  2. route **moderne** : `GET …/sysadmin/domain-admins/{domaine}` → puis
     `POST …/domain/impersonate-user` `{"email": …}` → `impersonateAccessToken`. C'est le
     **même endpoint que `loginUser()`**, dont on sait qu'il fonctionne sur les builds actuels.
- **Parsing tolérant** de `domainAdmins` : accepte une liste de chaînes ou d'objets
  (`email` / `userName`), ignore les entrées vides et complète un nom d'utilisateur seul en
  adresse complète (`admin` → `admin@domaine`). 8 cas vérifiés.
- **Traçabilité** : la réponse expose `via` (`manage-domain` | `impersonate-user` | `aucune`)
  et le journal indique par quelle route le token a été obtenu.
- Bénéficie aussi au **repli EAS/MAPI « live »** du hook de facturation, qui utilise la même
  fonction.

> ⚠️ Le token obtenu impersonifie un **administrateur de domaine** : il porte le contexte du
> domaine mais pas forcément les privilèges SA (p. ex. le contournement de la vérification
> MX). Sans importance en pratique : avec des MX correctement pointés, aucun contournement
> n'est nécessaire — et en contourner un créerait un alias inerte.

### Note de diagnostic — le refus MX du ticket `prisme2s.ca` était LÉGITIME

Vérification DNS : `mail2.astralinternet.com` → `104.254.180.78/.119/.120`, alors que le MX
de `prisme2s.ca` (et de `prisme2s.com`) pointe vers `mail.prismetechnologies.com` →
`184.107.39.186`. Le courrier de ces domaines **ne transite pas par le serveur** : le refus
de SmarterMail est correct, et la solution est de **repointer les MX**, pas de contourner.

## [1.27.8] - 2026-10-22

### Modifié — message d'alias de domaine aligné sur la cause réelle

Le diagnostic livré par 1.27.7 a montré que l'échec MX peut être **indépendant du client** :
SmarterMail compare la cible MX aux **IP liées à la machine**, ce qui échoue quand le serveur
est derrière NAT/pare-feu (l'IP publique n'est pas « vue » comme locale) — même avec des MX
parfaitement configurés. Le message invitait alors à corriger des DNS déjà corrects.

- Message reformulé (FR + EN) : il explique le refus **et** oriente vers le soutien technique
  si les MX sont déjà bons.

> **Cause racine identifiée (action serveur, hors code)** : l'impersonification SA→DA renvoie
> `HTTP 400 — NO_PERMISSIONS` sur SmarterMail 9777 — la route existe, c'est le **privilège
> d'impersonification qui est désactivé** côté serveur (durcissement post-CVE). Or c'est lui
> qui permet de contourner la vérification MX. **Réactiver ce privilège dans SmarterMail**
> rétablit l'ajout d'alias de domaine *et* le repli EAS/MAPI « live » du hook de facturation.

## [1.27.7] - 2026-10-22

### Corrigé — ajout d'alias de domaine impossible (SmarterMail 9777)

**Symptôme (prod)** : ajouter l'alias `prisme2s.ca` au domaine `prisme2s.com` échouait avec
« Impossible d'ajouter l'alias de domaine ». Journal : `Impossible d'obtenir un token
impersonifié … saToken: présent`.

**Cause** : l'**impersonification SA→DA** (`POST …/sysadmin/manage-domain/{domaine}`) ne
renvoie plus de `impersonateAccessToken` sur SmarterMail 9777 — même famille de panne que
l'impersonification *utilisateur* corrigée en 1.24.2. Le code en faisait un **prérequis
bloquant**, alors qu'elle ne sert **qu'à contourner la vérification MX**.

- **Repli sur le token DA standard** quand l'impersonification est indisponible : l'ajout
  n'est plus bloqué. SmarterMail applique alors sa vérification MX, qui **réussit dès que
  l'alias pointe vers ce serveur** (cas normal — vérifié : les MX de `prisme2s.ca` et
  `prisme2s.com` sont identiques).
- **Diagnostic immédiat** : passage à `loginDomainAdminFull()`, qui expose le **code HTTP**
  et l'erreur dans le journal (404 = route déplacée par une MAJ, 401/403 = privilège
  d'impersonification désactivé) — plus besoin de fouiller le Module Log.
- **Message actionnable** : en repli DA, un échec affiche désormais « vérifiez que les
  enregistrements MX de *&lt;alias&gt;* pointent vers ce serveur » au lieu du générique
  « contactez le soutien technique » (nouvelle clé `err_domain_alias_mx`, FR + EN).
- Le journal indique aussi si la vérification MX était imposée, pour lever toute ambiguïté.

⚠️ **À suivre** : la même impersonification SA→DA est utilisée par le hook de facturation
(repli EAS/MAPI « live »). Elle ne casse pas la facturation — la Phase 1 `proto_usage`
fonctionne sans API — mais la route devra être corrigée à la source.

## [1.27.6] - 2026-09-16

### Corrigé — alias dont le nom contient un point (ex. `harbour.master`)

**Symptômes (prod)** : l'ajout d'un alias `harbour.master` échouait en
`USER_ADD_ERROR_NAME_IN_USE` alors que l'alias **existait bien** dans SmarterMail, et
l'alias **n'apparaissait plus** dans l'espace client.

**Cause unique** : `getAlias()` place le nom dans le **chemin de l'URL**
(`GET …/domain/alias/{nom}`). Un nom se terminant par ce qui ressemble à une extension
**protégée ASP.NET/IIS** (`.master`, `.config`, `.asax`, `.cs`, `.resx`…) est **intercepté
par IIS qui renvoie 404 avant d'atteindre l'API**. La méthode retournait alors `[]` sans
distinguer « n'existe pas » de « appel échoué », d'où les deux symptômes : le flux d'ajout
concluait « inexistant » puis tentait une création (→ `NAME_IN_USE`), et l'affichage,
privé des destinations, retirait l'alias de la liste.

- **`getAlias()` résout désormais en cascade** : (1) route normale ; (2) si le nom contient
  un point, nouvelle tentative **avec un slash final** (plus d'« extension » apparente pour
  IIS → les détails complets reviennent) ; (3) repli sur la **liste du domaine**
  (`account-list-search`, où le nom voyage dans le **corps**) — garantit au minimum un
  verdict d'**existence fiable**. Un `[]` signifie maintenant réellement « n'existe pas ».
- **`deleteAlias()`** souffrait du même piège d'URL (suppression silencieusement sans effet)
  → même nouvelle tentative avec slash final.
- **Erreurs d'alias enfin visibles** : le retour de `createAlias()`/`updateAlias()` était
  **ignoré** dans `saveuser` — les échecs sont désormais collectés, journalisés et remontés
  à l'écran (nouvelle clé i18n `err_alias_save`, FR + EN). Les autres réglages continuent
  d'être enregistrés normalement.
- **Sécurité des données** : en cas de `NAME_IN_USE` sur un alias illisible, **aucune mise à
  jour à l'aveugle** n'est tentée (sans ses destinations actuelles, on les écraserait).
- **Performance** : cache de la liste d'alias par token (anti N+1), invalidé à chaque
  création / modification / suppression.

Les alias **sans point** empruntent la voie normale inchangée (aucune régression).

## [1.27.5] - 2026-07-09

### Ajouté — banc d'essai REVENU des nouveaux produits (`tools/test_billing_forfaits.php`)

- Prouve la **chaîne complète d'un produit lié à un forfait** avec le **vrai code de
  production** à chaque maillon (seule la couche BD est simulée en mémoire) :
  POST GUI → `_sm_savePackage` → `_sm_getPackage` → pont `configoption24`
  (`_sm_packageFromServiceRow`/`_sm_resolvePackage`) → clamps du hook (répliqués) →
  `_sm_computeBaseCharge`/`_sm_quotaMaxSizeBytes` → **montants**.
- Couverture : mapping/clamps de sauvegarde (usage→tiers+block, fixe→flat+block,
  `plan_type` inconnu → usage, valeurs hostiles → planchers) ; pont co24 (id nu, libellé
  « #id — nom », forfait inexistant → repli hérité journalisé, vide → hérité, supprimé →
  hérité — le forfait **gagne** sur des configoptions héritées volontairement différentes) ;
  bout-en-bout « À l'usage » (montants exacts 1/4/5 tranches, plafonné au-delà du quota,
  plafond 50 Go poussé au serveur, lignes EAS/MAPI combiné/EAS/MAPI = 13,50 + 5,00 + 3,00,
  éclatement combiné→2 lignes si prix combiné 0) ; « Fixe » (Hosting jamais réécrit) ;
  **mode masqué** (`masked`) : EAS/MAPI désactivé globalement ⇒ offres masquées mais **prix
  intacts** ⇒ la facturation n'est jamais supprimée.
- 59 + 64 assertions ✓. Usage : `php tools/test_billing_forfaits.php [masked]`.

## [1.27.4] - 2026-07-09

### Ajouté — banc d'essai REVENU (`tools/test_billing_logic.php`)

- Banc d'essai **pur CLI** (aucune BD/WHMCS requise, lecture seule) qui charge le **vrai code
  de production** (`_sm_computeBaseCharge`, `_sm_quotaMaxSizeBytes`) et le confronte à la
  formule historique (`max(1, ceil(usage/tranche)) × prix`) sur **53 143 assertions** :
  hérité byte-identique (balayage fin 0→300 Go × 4 tailles de tranche × 4 prix + bornes),
  forfait « À l'usage » (== historique sous quota, plafonné au-delà, quota 0 = illimité),
  forfait « Fixe » (Hosting intact, aucune ligne ajoutée), anciens forfaits « bill »
  préservés (math d'excédent exacte), maxSize poussé uniquement en `block`, clamp
  `gb_per_tier` du hook, mapping 1.27.0 `fixe/usage`.
- Résultat : **✓ aucune perte de revenu détectée**. Usage : `php tools/test_billing_logic.php`
  (à relancer après tout changement touchant la facturation).

## [1.27.3] - 2026-07-09

### Modifié — répondeur VALIDÉ : traces regatées, carte réactivée pour tous

- **Correctif « décodage entrée WHMCS » confirmé en conditions réelles** (traces S0→S5) :
  la couche WHMCS prouvée (`browser.claims` réel vs `post.raw` échappé), décodage exact,
  `isHTML=1`, rendu correct dans SmarterMail, round-trip **stable** (aucun empilement de
  div — l'unique enveloppe `<div>` vient de Froala côté SmarterMail, comportement normal).
- Traces **AR-TRACE regatées** sur `define('SMARTERMAIL_DEBUG', true);` (configuration.php)
  — journal silencieux par défaut, diagnostic réactivable en une ligne.
- **Carte Répondeur réactivée pour tous** les clients (retrait du `{if}` de validation).

## [1.27.2] - 2026-07-09

### Modifié — phase de validation sans friction : carte répondeur + traces actives d'office

- La carte Répondeur est **de nouveau visible** dans l'espace client et les traces
  **AR-TRACE sont actives sans aucun réglage** (plus besoin d'éditer configuration.php
  pour tester). Interrupteur **unique** : `_sm_arTraceOn()` — actuellement forcé à vrai ;
  une fois le correctif confirmé, le regater sur `SMARTERMAIL_DEBUG` (une ligne) et
  retirer le `{if}` de la carte.

## [1.27.1] - 2026-07-09

### Corrigé — répondeur : cause racine identifiée = assainissement d'entrée WHMCS

**Analyse rétrospective des logs.** La preuve décisive (log 17:27, rawurlencode) : un message
**frais** tapé dans l'éditeur avec gras arrivait au handler en `test &lt;b&gt;test&lt;/b&gt; test`.
Or le bouton gras crée un **vrai** `<b>` dans le DOM, `innerHTML` le sérialise en vraies
balises, le navigateur POST tel quel et l'assainisseur sans DOM ne peut pas échapper
(20/20 en CLI). La seule couche restante : **le cœur WHMCS passe TOUT `$_POST` par
`htmlspecialchars` avant le code des modules.** Jamais décodé → chaque save stockait du
HTML échappé dans SmarterMail, qui affichait le code. Explique TOUT : frais texte-simple OK
(rien à échapper), frais formaté KO, existant KO, `isHTML=0` (détection sur corps échappé),
empilement de `<div>` (contenteditable enveloppe le texte littéral à chaque cycle), et la
fausse piste libxml (les tests CLI recevaient du brut, la prod du pré-échappé).

- **Correctif principal** : `_sm_whmcsInputDecode()` — `\WHMCS\Input\Sanitize::decode()`
  (inverse exact de la couche WHMCS), repli `htmlspecialchars_decode(ENT_QUOTES)`. Appliqué
  à `ar_body` **et** `ar_subject` (les apostrophes arrivaient en `&#039;`). **Sans risque
  par construction** : no-op si l'entrée n'est pas échappée ; un « < » littéral survit
  exactement (sur-échappé puis décodé une fois). Pipeline complet simulé **7/7** en CLI,
  y compris la signature exacte du log fautif.
- **Transport lecture → éditeur inattaquable** : le corps voyage en `rawurlencode` (PHP) et
  est décodé par `decodeURIComponent` (JS). Alphabet `A-Za-z0-9-_.~%` : rien à échapper,
  résultat identique quelle que soit la config Smarty. Remplace l'injection
  `|escape:"javascript"`.
- **Télémétrie AR-TRACE permanente** (activée par `define('SMARTERMAIL_DEBUG', true);` dans
  configuration.php — même mécanisme que le MetricsProvider) : trace hop-par-hop en
  rawurlencode — lecture R1→R3, sauvegarde S0 (champ miroir `ar_diag` : ce que le
  navigateur affirme avoir envoyé, insensible à la couche WHMCS) → S1 ($_POST reçu) →
  S2 (décodé) → S3 (assaini) → A1 (payload API final) → S4 (résultat) → **S5 relecture
  immédiate** (ce que SmarterMail a réellement stocké — boucle fermée sans webmail).
  Sondes console C1/C2 côté navigateur. S0 vs S1 mesure directement la couche WHMCS.
- **Carte répondeur visible en mode diagnostic uniquement** (`{if $arDebug}`) pendant la
  validation — testable côté dev, masquée pour les clients. Réactivation générale une fois
  confirmé.

## [1.27.0] - 2026-07-09

### Modifié — refonte des catégories du forfait (facturation) + mot de passe global

**Éditeur de forfait** (addon `smartermail_billing`, v2.2) réorganisé :

- **Mot de passe → Réglages globaux** : politique **unique pour tout le serveur** (plus par
  forfait). La section quitte l'éditeur ; elle vit dans « Réglages globaux » (clé
  `password_policy`). Superposée à la forme résolue dans `_sm_resolvePackage` → **tous les
  consommateurs `$pkg['pwd_*']` restent inchangés**, seule la source change.
- **« Quota et limitation »** (ex-« Disque & facturation ») :
  - Type de facturation à **2 choix** : **Fixe** (prix produit fixe, disque **bloqué** au max)
    ou **À l'usage** (facturer l'usage réel au **prix du produit WHMCS**, **plafonné** par le
    disque bloqué → jamais au-delà du max).
  - « Tranche de facturation (Go) » affichée **uniquement** en mode « À l'usage » (JS `smxPlan`).
  - Regroupe : espace disque max, espace max/boîte, **nombre de comptes** et **nombre d'alias**
    (déplacés de « Serveur »).
  - **Retrait de « Prix tranche excédentaire »** : plus de champ ni de ligne d'excédent ; à
    l'usage, chaque tranche est facturée au **prix du produit WHMCS** (comme avant les forfaits).
    Le max est **poussé dans SmarterMail** (limite physique) → aucun calcul de plafond côté module.
- **« Protocole MAPI et EAS »** (ex-« Protocoles & tarifs ») : renommé, **entièrement masqué**
  si EAS/MAPI est désactivé globalement (valeurs conservées en champs cachés).
- **DNS** : retrait du champ « RUA DMARC suggéré » (valeur conservée en caché).
- **Serveur** : allégé (chemin, IP de sortie, résiliation) et **placé en bas**.

**Mapping** : Fixe → `billing_model='flat'` + `overage_mode='block'` ; À l'usage →
`billing_model='tiers'` + `overage_mode='block'`. **`_sm_computeBaseCharge` et
`_sm_quotaMaxSizeBytes` INCHANGÉS** → **byte-identique préservé** pour les produits hérités
(tiers + quota 0 + notify). La ligne d'excédent du hook (`overageLine`) n'est jamais émise en
mode `block`.

## [1.26.3] - 2026-07-09

### Nettoyé — retrait des logs de débogage temporaires du répondeur

- Suppression de la ligne `logActivity('SmarterMail [saveAR DEBUG] …')` (dernier débug
  restant) et d'un commentaire périmé décrivant l'ancienne détection `isHTML`.
- Plus aucun log de débogage du répondeur dans le module (`saveAR`/`getAR`/`setAR`/`loginUser`
  tous retirés). Le mécanisme préexistant `SMARTERMAIL_DEBUG` (MetricsProvider) est conservé.

## [1.26.2] - 2026-07-09

### Modifié — répondeur automatique masqué côté client (temporaire)

- La carte « Répondeur automatique » de l'espace client est **masquée** (`{if false}` dans
  `edituser.tpl`) : le round-trip HTML n'est pas encore fiable, on y reviendra plus tard.
- **Tout le code reste en place** (modale, éditeur riche, assainisseur sans DOM, handlers,
  endpoints API, correctifs 1.24→1.26.1). Réactivation = retirer le `{if false}`/`{/if}`
  qui entoure la carte. Aucun autre déclencheur (le bouton est le seul point d'entrée).

## [1.26.1] - 2026-07-09

### Corrigé — l'éditeur recevait le HTML échappé par Smarty (`{$ar.body nofilter}` ignoré)

Débug décisif : même un contenu **frais** (« test test test » gras) ressortait échappé
(`test &lt;b&gt;test&lt;/b&gt; test`). L'assainisseur sans DOM ne pouvant PAS échapper, la
source était en amont : **Smarty auto-échappait `{$ar.body}` en l'injectant dans l'éditeur**
(le `nofilter` n'est pas honoré dans ce contexte WHMCS). L'éditeur affichait donc le code et
le renvoyait échappé.

- Le corps est désormais injecté dans l'éditeur via une **chaîne JavaScript**
  (`var SM_AR_BODY = '{$ar.body|escape:"javascript"}'` puis `ed.innerHTML = SM_AR_BODY`) —
  **même technique que `SM_AR_START`**, qui, elle, fonctionne. L'échappement `javascript`
  produit une chaîne JS avec le HTML **réel** (`<div>`), insensible à l'auto-échappement HTML.
- Débug `[saveAR DEBUG]` séparant `rawPost` (octets envoyés par l'éditeur) de `body` (sortie
  assainie), en rawurlencode, pour confirmer sans ambiguïté.

## [1.26.0] - 2026-07-09

### Corrigé (définitif) — répondeur HTML : assainisseur SANS DOM + toujours HTML

Le payload réel de SmarterMail l'a montré : notre module envoyait le corps **échappé**
(`&lt;div&gt;`) avec `isHTML: false`. En cause, `_sm_sanitizeHtml` basé sur **DOMDocument** :
non portable, il ré-échappait tout le corps sur la **libxml du php-fpm de prod** (alors qu'il
fonctionnait en CLI). Deux corrections de fond :

- **Assainisseur réécrit SANS DOMDocument** (100 % chaînes/regex, `strip_tags` pour l'allowlist
  de balises + nettoyage regex des attributs). Aucune dépendance libxml ⇒ **comportement
  identique en CLI et en prod**. Conserve le HTML de mise en forme, neutralise
  script/on*/iframe/`javascript:`/styles dangereux. **20 cas** vérifiés (sécurité + cas réels
  Froala `box-sizing` + récupération).
- **Toujours `isHTML: true`** (constaté avec l'utilisateur : SmarterMail/Froala n'a **pas** de
  mode « texte »). Fin de la détection fragile ; le POST part toujours sur `…/auto-responder/true`.
- **Récupération à la lecture** des répondeurs hérités d'un ancien bug d'échappement : si le
  corps contient des balises **échappées** (`&lt;div&gt;`…), on décode une fois pour retrouver
  le HTML réel (sans faux-décoder un simple « prix &lt; 100 »). Un ré-enregistrement les nettoie.
- Nettoyage des débugs `loginUser` (impersonification confirmée) et `setAR`. Reste un unique
  débug `saveAR` (octets de `$body` en rawurlencode) pour confirmation, à retirer ensuite.

## [1.25.5] - 2026-07-09

### Corrigé/diagnostic — détection HTML robuste + sondes non ambiguës

- Détection `isHTML` durcie : `preg_match` **OU** `strip_tags` (filet si PCRE flanche selon
  la libxml/l'encodage du php-fpm). Si l'un des deux voit des balises → HTML.
- Débug `[saveAR DEBUG]` réécrit en **rawurlencode** + sondes `hasLt`/`hasEnt`/`isHtmlRe` :
  le rendu HTML du journal WHMCS masquait si `$body` contenait un vrai `<` ou un `&lt;`.

## [1.25.4] - 2026-07-09

### Corrigé — LA vraie cause : assainisseur HTML fragile selon la version de libxml

- Le débug l'a tranché : le POST contenait de **vraies balises** (`<div style="box-sizing…">`)
  mais `isHtml=0` — car `isHtml` est calculé sur la **sortie de `_sm_sanitizeHtml`**, et
  celle-ci renvoyait du texte échappé/dénudé sur le **php-fpm de production** (libxml plus
  ancienne), alors qu'elle conservait tout en CLI (libxml récente).
- Cause : `loadHTML(..., LIBXML_HTML_NOIMPLIED …)` + `getElementById` — tous deux **peu
  fiables sur d'anciennes libxml** (le drapeau `NOIMPLIED` est bogué, `getElementById` exige
  une DTD). Le corps ressortait donc échappé → détection ratée → SmarterMail ré-affichait le code.
- Correctif : parse **portable toutes versions** — enveloppe explicite `<html><body>…</body></html>`
  (sans `NOIMPLIED`) et extraction du `<body>` via `getElementsByTagName`. Repli sûr conservé.
- Validé : **16 cas** (12 sécurité + 3 cas réels Froala `box-sizing` + sonde `isHtml`) — la mise
  en forme est conservée (`isHtml=1`), les injections toujours neutralisées.
- Débug `[saveAR DEBUG]` enrichi (tête de `$body` **après** assainissement) pour confirmer en prod.

## [1.25.3] - 2026-07-09

### Corrigé — LA cause : auto-échappement Smarty du corps dans l'éditeur

- Le débug l'a prouvé : `getAutoResponder` renvoie bien du **HTML brut** (`<div>…`).
  L'échappement se produisait **à la sortie Smarty** — l'espace client WHMCS active
  `escape_html`, donc `{$ar.body}` était transformé en `&lt;div&gt;`. L'éditeur
  `contenteditable` affichait alors le **code**, le renvoyait échappé, la détection voyait
  « aucune balise » (`isHTML=0`) et SmarterMail ré-affichait les balises en clair.
- Correctif : **`{$ar.body nofilter}`** dans la zone d'édition. Le corps y est du HTML
  **déjà assaini côté serveur** (`_sm_sanitizeHtml`), donc le sortir non-échappé est sûr.
- Explique le pattern observé : répondeur **neuf** (corps vide → rien à échapper) = OK ;
  répondeur **existant** (corps rempli → échappé) = code affiché.
- Débug temporaire `[saveAR DEBUG]` (longueur + tête du POST) pour confirmer le round-trip.

## [1.25.2] - 2026-07-09

### Corrigé — répondeur existant : le corps revenait entity-encodé (code affiché)

- **Pattern isolé** (merci au test utilisateur) : un répondeur **créé dans le webmail
  SmarterMail** (balises Froala `box-sizing`) puis **édité dans WHMCS** ressortait en code ;
  un répondeur **neuf** posé depuis WHMCS fonctionnait.
- Cause : pour ces répondeurs, `getAutoResponder` (wantHtml=true) renvoie le corps **déjà
  entity-encodé** (`&lt;div&gt;`). L'éditeur affichait alors le code, le renvoyait échappé,
  la détection voyait « aucune balise » (`isHTML=0`) et SmarterMail ré-affichait les balises.
- Correctif **côté lecture** : décodage HTML **conditionnel** — uniquement si `&lt;` est
  présent **sans aucune vraie balise** (le HTML brut, qui a de vraies balises, reste intact).
  L'éditeur reçoit donc du HTML réel, le round-trip repart en `isHTML=1` (`/true`).
- Débug temporaire `[getAR DEBUG]` (tête du corps renvoyé par l'API) pour confirmer, à retirer ensuite.

## [1.25.1] - 2026-07-09

### Corrigé — répondeur : le corps HTML s'affichait en code côté SmarterMail

- Le **POST** du répondeur allait sur `api/v1/settings/auto-responder` **sans segment**
  `{wantHtml}`. Or ce segment décide de l'**interprétation du corps** (comme au GET) :
  sans `/true`, SmarterMail traite le corps comme **texte** et échappe les balises
  (`<div>` → `&lt;div&gt;`) — la réponse d'absence affichait donc le HTML **en toutes
  lettres**, même avec `isHTML: true` dans le payload.
- Le segment est désormais **aligné sur `isHTML`** : corps HTML ⇒ `POST …/auto-responder/true`.
  Repli automatique sans segment si un build refuse la route (404/405) — jamais d'échec dur.
- Débug temporaire (`[setAR DEBUG]`, endpoint + isHTML + code) pour confirmer le rendu, à retirer ensuite.

## [1.25.0] - 2026-07-09

### Ajouté — répondeur : assainissement HTML + éditeur riche

- **Assainisseur HTML** (`_sm_sanitizeHtml`, DOMDocument + allowlist) : le message du
  répondeur autorise le HTML de **mise en forme** (gras, couleurs, listes, liens, tableaux…)
  mais **bloque l'injection** — `<script>`, gestionnaires `on*`, `<iframe>`/`<object>`/`<form>`,
  protocoles `javascript:`/`vbscript:`/`data:` (hors images), styles dangereux
  (`expression()`, `url(javascript:)`, `@import`…). Appliqué à l'**enregistrement ET à la
  lecture**. 13 vecteurs d'attaque vérifiés (script / onclick / onerror / iframe / svg onload…
  neutralisés ; mise en forme conservée).
- **Éditeur riche** dans la modale du répondeur (`contenteditable` + `execCommand`, vanilla JS,
  **aucune dépendance**) : gras / italique / souligné / barré, couleur de texte et surlignage,
  listes à puces / numérotées, alignement gauche / centre / droite, lien, effacer la mise en
  forme, et une **vue code HTML**. Remplace la zone de texte brute. Styles `.sm-rte-*`
  (clair + sombre). Synchronisé vers un champ caché `ar_body` à la saisie et à l'envoi.

Le client compose un message formaté sans écrire de HTML, et le serveur garantit qu'aucun
contenu dangereux n'est stocké ni envoyé.

## [1.24.3] - 2026-07-09

### Corrigé — répondeur : HTML envoyé comme HTML (fin du double-échappement)

Le répondeur envoyait toujours `isHTML: false`. SmarterMail traitait alors un message
HTML comme du **texte brut** : il échappait les balises (`<div>` → `&lt;div&gt;`) et les
enveloppait dans un `<div>`, si bien que le HTML s'affichait **en toutes lettres** dans
la réponse d'absence.

- **`isHTML` auto-détecté** : si le message contient des balises HTML → `isHTML=true`
  (envoyé **tel quel**, sans échappement serveur) ; sinon texte brut (`isHTML=false`,
  retours à la ligne préservés). S'applique au corps ET à la réponse externe (message unique).
- **Lecture en HTML** : `getAutoResponder()` est appelé avec `wantHtml=true` pour un
  aller-retour fidèle (le message affiché = ce qui est réellement stocké).

## [1.24.2] - 2026-07-09

### Corrigé — impersonification utilisateur : bon endpoint (répondeur enfin accessible)

Le débug a révélé la vraie cause du « non accessible » : `loginUser()` appelait de
mauvais endpoints d'impersonification (SA `sysadmin/*` → 404 ; DA
`domain/impersonate-user/{username}` corps vide → 403).

- **Endpoint corrigé** (confirmé via la doc SmarterMail + un wrapper de référence) :
  `POST api/v1/settings/domain/impersonate-user` avec l'email **dans le corps**
  (`{"email":"user@domaine"}`), **pas** dans l'URL. Champ de réponse `impersonateAccessToken`.
- **Token** : l'impersonification est un **privilège SysAdmin** → tentative avec le token
  SA d'abord, DA en repli.
- ⚠️ **Prérequis SmarterMail** : le compte SysAdmin utilisé par le module doit avoir la
  **permission d'impersonification activée** (System Admin → Settings). Sinon le bon
  endpoint renvoie « Access denied ».
- Débug `loginUser` **conservé** pour cette passe de confirmation (message `loginUser DEBUG`
  dans le Journal) — sera retiré une fois validé.

## [1.24.1] - 2026-07-09

### Corrigé — répondeur : POST ré-enveloppé + débug temporaire de l'impersonification

Suite au test : la réponse GET réelle est **enveloppée** sous `autoResponderSettings`
(`{ "autoResponderSettings": {…}, "success": true }`). Donc :

- **POST ré-enveloppé** : `setAutoResponder()` renvoie de nouveau `{ "autoResponderSettings":
  {…} }` (mon passage en objet nu de 1.24.0 était une erreur). La lecture reste tolérante
  (`extractAutoResponder` gère racine ET enveloppe).
- **Cause probable du « non accessible » = `loginUser()`** : le répondeur est *user-only*
  (aucun endpoint Domain Admin de repli, contrairement au forwarding) → il exige un token
  d'impersonification ; si `loginUser` échoue, `getAutoResponder` renvoie `null`.
- **Débug temporaire** dans `loginUser()` : trace chaque endpoint d'impersonification (code
  HTTP, clés de réponse, message) dans le Journal d'activité (chercher `loginUser DEBUG`).
  Aucun token n'est journalisé. **À retirer** une fois le bon endpoint identifié.

## [1.24.0] - 2026-07-09

### Corrigé / Modifié — répondeur automatique (test bac-à-sable)

- **🔴 Répondeur « non accessible » corrigé** : `getAutoResponder()` lisait la réponse GET
  sous une clé `autoResponderSettings` inexistante — SmarterMail renvoie les champs **à la
  racine** (subject/body/externalReply/enabled…). Résultat : la carte affichait « Le
  répondeur automatique n'est pas accessible pour cette boîte » sans aucune option, alors
  que le répondeur est bien activable dans SmarterMail. Extraction désormais **tolérante**
  (racine / `autoResponderSettings` / `autoResponder`) ; le **POST** envoie aussi l'objet
  **à la racine** (sans wrapper), conforme à l'API réelle.
- **Message unique** : `externalReply` est désormais **toujours identique** au corps. Le
  champ « réponse externe » distinct est retiré de la modale — un seul message part aux
  expéditeurs internes et externes ; le sélecteur d'**audience** (0=personne / 1=contacts /
  2=tout le monde) décide seulement qui reçoit une réponse hors du domaine.
- **`externalAudience` confirmé** sur serveur de test : `2` = « Everyone » (pas
  « AllExcept »). Le point « bloquant avant release » de l'audit est **levé**.

## [1.23.0] - 2026-07-09

### Modifié — refonte visuelle de l'addon « Forfaits »

Nouvelle présentation moderne de l'interface d'administration des forfaits, **sans
aucun changement de logique** (mêmes champs `name`, mêmes actions, même CSRF, même
enregistrement) :

- **Éditeur en accordéon** (au lieu d'onglets Bootstrap) : sections Protocoles & tarifs ·
  Serveur · Mot de passe · DNS · Disque & facturation, dépliables individuellement, avec
  « Tout déplier / Tout replier ». En-tête à badge dégradé, carte arrondie, champs
  monétaires à adornement `$`, cases à cocher en « cartes », barre d'action collante.
- **Liste, réglages globaux et réglages produits (hérité)** alignés sur le même langage
  visuel (cartes, tableau, boutons, champs).
- Styles **scopés `.smx-*`** + police Inter (CDN, repli system-ui) + FontAwesome fourni
  par WHMCS (noms d'icônes compatibles FA5/6) ; accordéon piloté par un petit JS vanilla
  (`smxToggle`/`smxAll`). Aucune dépendance de build.

Fonctionnellement identique à 1.22.x — purement présentation. Version interne de l'addon
portée à `2.1`.

## [1.22.1] - 2026-07-09

### Corrigé — échec de création de `mod_sm_packages` (trouvé au test bac-à-sable)

- **`CREATE TABLE mod_sm_packages` échouait** (SQLSTATE 42000, erreur de syntaxe SQL) :
  le `DEFAULT` de la colonne `domain_path` valait `C:\SmarterMail\Domains\`. MySQL
  interprète `\` comme un caractère d'échappement — le backslash **final** échappait le
  guillemet fermant et corrompait tout le `CREATE`. Le défaut SQL de `domain_path` passe
  à **chaîne vide** (la valeur réelle est toujours écrite par `_sm_savePackage()` ; ce
  défaut de colonne n'est jamais la valeur effective). Seul le `DDL` était touché — les
  `INSERT`/`UPDATE` (bindings paramétrés) étaient déjà sûrs.
- **Impact** : sans la table, les forfaits étaient inutilisables — mais le module
  **retombait proprement sur la config héritée** (aucune régression pour les produits sans
  forfait : le garde-fou byte-identique a tenu). Après correctif, la table se crée
  automatiquement à la prochaine ouverture de l'addon.

## [1.22.0] - 2026-07-08

### Ajouté / Modifié — finition des forfaits & nouvelles capacités — P5

Achève la migration vers les forfaits (tous les consommateurs lisent le resolver) et
ajoute les capacités prévues. **Byte-identique** pour un produit sans forfait avec les
réglages globaux au défaut (garanti par `diag_packages.php`).

**Finition de la migration (byte-identique) :**
- **Mot de passe** : l'*enforcement* (`_sm_validatePasswordCore` + wrappers admin / boîte)
  lit désormais le forfait résolu (l'affichage des critères l'était déjà depuis P3).
- **Pages ajout / édition de boîte** : prix EAS/MAPI/combiné, seuil, offres EAS/MAPI
  proviennent du forfait.
- **Minutage `proto_usage`** (seuil de facturation à l'ajout / édition / suppression de
  boîte + synchronisation) lit le forfait → la bascule grâce→facturable respecte le seuil
  du forfait.

**Nouvelles capacités :**
- **Mot de passe « minuscule obligatoire »** (`pwd_require_lower`) de bout en bout :
  validation serveur (`/[a-z]/`), critère live JS, affichage conditionnel, i18n FR/EN
  (`pwd_crit_lower`, `err_pwd_no_lower`). Désactivée par défaut (aucune règle historique).
- **Taille max par boîte** (`max_mailbox_size_gb`) : plafonne la taille demandée à la
  création / édition d'une boîte (un « illimité » client devient le plafond du forfait).
  0 = illimité.
- **Disponibilité EAS/MAPI globale** : si le serveur ne propose pas EAS/MAPI (Réglages
  globaux de l'addon), la section EAS/MAPI est masquée partout dans l'espace client —
  replié dans `offer_eas` / `offer_mapi` du resolver + gate de l'espace client. Défaut :
  disponible (inchangé).
- **Bouton « Convertir en forfait »** (addon, par produit) : crée un forfait reflétant la
  configuration héritée actuelle et lie le produit s'il n'en a pas déjà un — la voie de
  migration 1-clic du parc existant.

Le chantier « forfaits » (P0 → P5) est **complet** : couche données + resolver, GUI à
onglets, et tous les consommateurs (provisioning, facturation, DNS, mot de passe,
affichage) sur la configuration résolue.

## [1.21.0] - 2026-07-08

### Modifié — facturation sur les forfaits : hook + estimé client — P4b

La **génération de factures** (hook `InvoiceCreation`) et l'**estimé du tableau de bord
client** lisent désormais la config résolue. **Byte-identique** pour les produits sans
forfait (garanti par `diag_packages.php`).

⚠️ **À valider en bac-à-sable avant production** — factures WHMCS 9.0 immuables :
générez une facture pour un produit lié à un forfait ET pour un produit hérité, puis
comparez les lignes / montants avant-après.

- **Hook `InvoiceCreation`** : le SELECT expose `configoption24` ; prix EAS/MAPI/combiné,
  seuil de facturation, Go/tranche et sous-forme disque (→ `_sm_computeBaseCharge`)
  proviennent du forfait résolu (`_sm_packageFromServiceRow()`). Planchers `max(0)` / `max(1)`
  conservés à l'identique. Le resolver ne lève jamais → repli hérité → défauts (la
  facturation ne casse jamais).
- **Estimé du tableau de bord** : Go/tranche, prix, seuil, quota, offres EAS/MAPI tirés du
  forfait → l'estimé correspond exactement à la facture, pour un forfait comme en hérité.

**Reste sur l'ancien chemin (→ P5)**, sans impact tant qu'aucun forfait ne diverge des
options du produit : le minutage d'enregistrement `proto_usage` (`configoption16` à
l'ajout / édition / suppression de boîte), l'affichage des prix EAS/MAPI des pages
d'ajout / édition de boîte, et l'*enforcement* des règles de mot de passe.

## [1.20.0] - 2026-07-08

### Modifié — provisioning serveur sur les forfaits — P4a

Le provisioning SmarterMail lit désormais la config résolue (`_sm_packageFromParams()`)
au lieu des configoptions brutes. **Byte-identique** pour les produits sans forfait.

- **CreateAccount** : chemin des domaines, IP de sortie, `userLimit`, `maxSize`
  (quota bloquant) et activation EAS/MAPI proviennent du forfait résolu.
- **ChangePackage** : idem (`userLimit` / `maxSize` / `outgoingIP` re-poussés) + le refus
  « quota bloqué < usage courant » utilise le quota du forfait.
- **UsageUpdate** : la jauge disque native WHMCS (`disklimit`) reflète le quota résolu.

Un produit lié à un forfait provisionne donc selon le forfait. La **facturation**
(hook InvoiceCreation) reste sur l'ancien chemin jusqu'à P4b.

## [1.19.0] - 2026-07-08

### Modifié — bascule des consommateurs d'affichage sur les forfaits — P3

Première bascule réelle vers le resolver de forfaits, limitée aux consommateurs
**sans impact sur la facturation ni le provisioning** (affichage / vérifications
DNS). Byte-identique pour les produits sans forfait (garanti par `diag_packages.php`).

- **Vérifications DNS** (`lib/SmarterMailDnsCheck.php`) : SPF (primaire + secondaires),
  Autodiscover (hôte + cible SRV) et DMARC (activation) lisent désormais la config
  résolue (`_sm_packageFromParams()`) au lieu des configoptions brutes.
- **Espace client** : les défauts du générateur DMARC (RUA + politique) et les
  critères de mot de passe affichés (adduserpage + edituserpage) passent par le
  resolver.
- **Nameservers du guide DNS** : `_sm_providerNameservers()` lit le réglage global
  `provider_nameservers` (page addon → Réglages globaux) avec repli sur les valeurs
  par défaut (`_sm_defaultNameservers()`). Le dé-branding des NS se fait donc sans
  toucher au code.

Un produit lié à un forfait voit désormais ses **réglages DNS / mot de passe (affichés)
issus du forfait**. Provisioning et facturation restent sur l'ancien chemin jusqu'à P4.

## [1.18.0] - 2026-07-08

### Ajouté — GUI du gestionnaire de forfaits (packages) — P2

L'addon « SmarterMail — Forfaits » (anciennement « Facturation & Quotas ») devient
une interface à onglets pour créer et gérer les forfaits. **Toujours sans brancher
les consommateurs** : provisioning, facturation et espace client restent inchangés
tant qu'aucun produit ne pointe vers un forfait.

- **Liste des forfaits** : tableau (nom, type, quota, boîte max, nombre de produits
  liés) + création / modification / suppression (soft-delete, avec avertissement si
  le forfait est encore utilisé par des produits).
- **Éditeur à onglets** (Bootstrap) : Général (protocoles EAS/MAPI, prix, seuil,
  serveur, boîtes, alias, résiliation) · Mot de passe · DNS (SPF / autodiscover /
  SRV / DMARC) · Disque & facturation (type de forfait, quota, tranche, taille max
  par boîte, excédent, seuil). Le « type de forfait » (à l'usage / excédent / bloqué)
  est une projection de `overage_mode` ; `_sm_computeBaseCharge` reste intact.
- **Réglages globaux** : disponibilité EAS/MAPI du serveur (masque la section EAS/MAPI
  des forfaits si désactivée) + nameservers du guide DNS — stockés dans `mod_sm_settings`.
- **Panneau produit « hérité » conservé** (onglet dédié) pour les produits non convertis.
- Helpers CRUD `_sm_savePackage()` / `_sm_deletePackage()` / `_sm_listPackages()` +
  `_sm_defaultNameservers()` (`lib/SmarterMailPackages.php`).

Prochaine étape : bascule progressive des consommateurs sur le resolver — P3 (affichage
espace client, DNS, nameservers globaux), puis P4 (provisioning + facture).

## [1.17.0] - 2026-07-08

### Ajouté — fondation du gestionnaire de forfaits (packages) — P0 + P1

Première étape (invisible et sans risque) du chantier « forfaits » pour la
revente : une couche de données + un pont config-option, **sans encore rien
brancher** — les produits existants restent strictement inchangés.

- **Forme normalisée + resolver + convertisseur** (`lib/SmarterMailPackages.php`,
  nouveau) : une représentation unique de la config d'un produit, résolue soit
  depuis un **forfait nommé** (table `mod_sm_packages`, référencé par
  `configoption24`), soit — à défaut — **convertie depuis les 23 configoptions
  historiques + `mod_sm_product_settings`** de façon **byte-identique**. Le
  resolver ne lève jamais d'exception (forfait → hérité → défauts). Valeurs
  brutes pour les champs à plancher divergent (`gb_per_tier`,
  `billing_threshold_days`) : chaque site d'appel conserve son propre plancher.
- **Tables** `mod_sm_packages` (forfaits, avec soft-delete) et `mod_sm_settings`
  (réglages globaux clé/valeur JSON) — auto-créées à la demande, non bloquantes.
- **`configoption24` « Forfait »** : nouveau dropdown (dernier slot, 24/24) peuplé
  depuis `mod_sm_packages`. Vide = « (Hérité) » = comportement historique. En cas
  d'absence de table / d'erreur, seule l'option héritée s'affiche (la page de
  configuration produit ne casse jamais).
- **Harnais byte-identique** (`tools/diag_packages.php`, lecture seule) : vérifie
  pour chaque produit que le convertisseur reproduit EXACTEMENT chaque expression
  consommateur (défaut + cast + plancher module ET hook). Garde-fou à lancer avant
  de brancher les consommateurs.

**Aucun consommateur ne lit encore les forfaits** — provisioning, facturation et
espace client sont inchangés. Prochaines étapes : GUI à onglets (P2), puis bascule
progressive des consommateurs (P3 affichage, P4 provisioning/facture).

## [1.16.0] - 2026-07-08

### Modifié — factures dans la langue & la devise du client (Phase 2, généricité)

Suite du chantier revente : les factures générées par le module s'adaptent
désormais au **client**, plus seulement à la configuration système. **Sans
changer les montants** facturés en mono-devise (cas d'Astral : identique).

- **Langue de la facture** : les libellés ajoutés par le hook `InvoiceCreation`
  (détail d'utilisation disque, en-têtes EAS/MAPI, dépassement de quota, mention
  « désactivé le… ») sont rendus dans la **langue du client propriétaire** de la
  facture (`tblclients.language`) au lieu de la langue système. Repli propre sur
  la langue système si le client n'a pas de langue définie. Nouveaux helpers
  `_sm_loadLangArray()` (chargeur mutualisé, cache par langue, chemin sécurisé)
  et `_sm_invoiceLang()`.
- **Symbole de devise sur la facture** : le `$` codé en dur dans les libellés de
  prix (« × $6 ») est remplacé par le **symbole de la devise du client**
  (`_sm_hookCurrencySymbol()`). Les *montants* des lignes étaient déjà dans la
  bonne devise (gérés par WHMCS) ; seul le symbole du texte était figé.
- **Estimé du tableau de bord** : correction du tarif produit lu en dur dans la
  devise 1 (`currency=1`) → lecture dans la **devise du client**
  (`_sm_clientCurrencyId()`), avec repli sur la devise par défaut si le produit
  n'a pas de tarif dans cette devise. L'estimé affiché correspond enfin à la
  facture pour un client multidevise.

**Limitation connue** (chantier séparé) : les suppléments EAS/MAPI sont des
valeurs brutes de configoptions (`configoption2/3`), **non converties** par
devise — un revendeur multidevise doit en tenir compte. Aucune incidence en
mono-devise.

## [1.15.0] - 2026-07-08

### Modifié — devise & dé-branding pour la revente (Phase 2, généricité)

Premiers pas vers un module revendable à d'autres hébergeurs, **sans changer le
provisioning**.

- **Devise dynamique** : tous les prix affichés dans l'espace client (estimé du
  tableau de bord, coûts par protocole, détail de facturation, estimés
  d'ajout / édition de boîte) utilisent désormais le **symbole de la devise du
  client** (via WHMCS ; repli sur la devise par défaut puis `$`) au lieu du `$`
  codé en dur — helper `_sm_currencySymbol()` + global JS `SM_CURRENCY`. Le
  suffixe « /mois » réutilise la clé i18n existante `per_month`.
- **Dé-branding** : les nameservers qui pré-sélectionnent l'onglet du guide DNS
  sont extraits dans un helper **documenté et personnalisable**
  (`_sm_providerNameservers()`) — un revendeur y renseigne SES nameservers,
  sinon onglet « générique ». Exemples de configuration `astralinternet.com`
  remplacés par `example.com`.

*Reste de la Phase 2 (chantiers séparés, plus risqués ou lourds) : adoption de
domaines existants (change le provisioning), courriel de bienvenue, LoginLink
admin, fonctions SmarterMail (catch-all, listes…), rapports admin.*

## [1.14.0] - 2026-07-08

### Ajouté — répondeur automatique / réponse d'absence par boîte (Phase 4)

Chaque boîte peut désormais configurer un **répondeur automatique** (réponse
d'absence) depuis l'espace client, via l'endpoint dédié SmarterMail
`api/v1/settings/auto-responder` (token utilisateur, obtenu par impersonification
comme la liste de redirection).

- **API** : `getAutoResponder()` / `setAutoResponder()` (`SmarterMailApi.php`) —
  `null` si le token utilisateur est indisponible (jamais de formulaire vide
  écrasant une config invisible) ; whitelist stricte des 10 champs officiels +
  merge best-effort ; constantes `AR_AUDIENCE_*`.
- **Action** `saveautoresponder` (séparée de saveuser) + handler
  `smartermail_saveautoresponder()` : validation (sujet ≤ 200, corps/externe
  ≤ 20 000, audience 0-2, sujet+corps requis si activé, plage de dates
  début < fin), dates normalisées en UTC, repli corps → réponse externe.
  PRG + flash de succès.
- **UI** (edituser) : carte d'état (Actif / Programmé / Désactivé + aperçu) et
  modale de configuration (sujet, message texte, plage de dates saisie en heure
  locale → convertie en ISO UTC, destinataires externes, courrier direct
  uniquement). Mode dégradé si le répondeur est inaccessible. Accessibilité et
  anti double-soumission hérités du kit modale.
- **i18n** : 28 clés `ar_*` FR/EN (parité stricte). Stratégie texte brut
  (avertissement si un message HTML existant est détecté).

⚠️ Le mapping `externalAudience` (0 = personne / 1 = contacts / 2 = tout le
monde) est déduit de l'enum OOF Exchange — **à confirmer sur un serveur de test**
avant mise en production (centralisé dans `AR_AUDIENCE_*`).

## [1.13.0] - 2026-07-08

### Ajouté — accessibilité : modales + labels de formulaire (Piste B, ♿)

Toutes les modales du module sont désormais correctement exposées au clavier et
aux technologies d'assistance, via le kit modale partagé (`_sm_common.js`) — sans
modifier chaque modale une par une :

- **ARIA** : la boîte de dialogue reçoit `role="dialog"`, `aria-modal="true"` et
  `aria-labelledby` (vers son titre `<h4>`), posés automatiquement à l'ouverture.
- **Piège de focus** : tant qu'une modale est ouverte, la tabulation (Tab /
  Maj+Tab) **cycle** à l'intérieur de la modale au lieu de partir vers la page.
- **Restauration du focus** : à la fermeture, le focus revient sur l'élément qui
  avait ouvert la modale. Le focus initial va au premier champ éditable, sinon au
  premier élément focusable.
- **Labels de formulaire associés** (`for` / `id`) : champs de création et
  d'édition de boîte (nom d'utilisateur, mot de passe, confirmation, taille) et
  de redirection (nom d'alias) ; `aria-label` ajouté aux nouveaux champs de
  saisie inline (alias / redirections / cibles).
- **Labels des enregistrements DNS copiables** (DKIM / SPF) et de **tous les
  champs du générateur DMARC** associés (`for` / `id`) — 14 champs.

*Reste de la passe accessibilité : revue des contrastes (clair + sombre) —
nécessite un rendu visuel de ta part.*

## [1.12.0] - 2026-07-08

### Modifié — saisie inline des alias / redirections (Piste B, UX)

Ajouter un alias, une redirection de boîte ou une destination de redirection ne
passe plus par une **micro-modale** : le champ de saisie est désormais
**directement dans la carte**, sous les pastilles. On tape et on valide (bouton +
ou touche Entrée) sans ouvrir de fenêtre.

- **6 micro-modales supprimées** (edituser : alias + redirection ; adduser :
  idem ; addredirect + editredirect : destination), remplacées par un composant
  partagé `.sm-inline-add` (champ + suffixe @domaine éventuel + bouton +).
- Les fonctions partagées `smAddAlias` / `smAddFwd` / `smAddTarget` sont
  **inchangées** (elles lisent le même id d'input ; leur `smClose` devient un
  no-op inoffensif en l'absence de modale).
- addredirect : les renvois JS qui ouvraient la modale (Entrée sur le nom
  d'alias, validation « aucune destination ») **focalisent** désormais le champ
  inline. Styles `.sm-inline-*` (mode sombre géré).

## [1.11.0] - 2026-07-08

### Modifié — panneau DNS unifié : 1 modale au lieu de 4 (Piste B, UX)

Les 4 modales de détail d'enregistrement DNS (SPF, DKIM, DMARC, Autodiscover)
sont fusionnées en **une seule modale « Enregistrements DNS »**, avec une
**section par enregistrement** (champs Host/Value copiables inchangés). Les
boutons « détails » des mini-cartes ouvrent cette modale et **défilent** jusqu'à
la section concernée (brève surbrillance). Le guide DNS à onglets et le
générateur DMARC restent des modales distinctes (usages différents).

- Nouveau helper `smDnsRecords('<clé>')` : ouvre `sm-dns-records-modal` et
  `scrollIntoView` vers `#sm-dns-rec-<clé>`.
- Contenu des enregistrements (champs copiables, alertes, états) **préservé à
  l'identique** — seules les enveloppes de modale redondantes (en-tête / pied)
  ont été retirées. Le bouton « Générateur DMARC » est déplacé dans la section
  DMARC.
- Nouvelle clé i18n `dns_records_title` (FR/EN) ; styles `.sm-dns-rec-*` (mode
  sombre géré). Structure vérifiée (équilibre `{if}` / `<div>` / `<section>`
  inchangé vs avant remaniement).

## [1.10.0] - 2026-07-08

### Modifié — widget mot de passe inline à la création de boîte (Piste B, UX)

À la création d'une adresse courriel, le widget mot de passe (champ + afficher /
générer + barre de force + critères + confirmation) est désormais **directement
dans le formulaire**, au lieu d'une **modale obligatoire** à ouvrir avant de
pouvoir créer. Le bouton « Créer » passe au vert dès que le nom d'utilisateur ET
le mot de passe sont valides.

- Modale « Définir le mot de passe » + bouton/statut associés **supprimés** ; le
  champ mot de passe (`name="password"`) est soumis directement (plus de champ
  caché intermédiaire ni de `smApplyPwd` / `smPwdSet`).
- Nouveau `smUpdateCreate()` : revalide (via `smCheckPwd` partagé) et bascule
  l'état « prêt » du bouton Créer à chaque frappe (mot de passe, confirmation, nom
  d'utilisateur) et après « Générer ».
- **edituser conserve** sa modale de changement de mot de passe (action
  `savepassword` distincte et **optionnelle** — pas un point de friction).

## [1.9.1] - 2026-07-08

### Corrigé — 3 casses de mise en page mobile (< 600 px, Piste B)

- **Barre d'outils** (recherche + filtres) du tableau de bord : ajout de
  `flex-wrap` — elle débordait sous ~430 px. Sous 600 px, chaque groupe passe
  pleine largeur et le champ de recherche devient extensible.
- **En-tête de la carte DNS** : `flex-wrap` sur l'en-tête et sa partie gauche —
  le titre, les pastilles d'état et le résumé ne débordent plus vers 375 px.
- **Générateur DMARC** : les grilles de champs, jusqu'ici en styles **inline**
  (non surchargeables par media query), passent en classes `.sm-dmarc-row`
  (`.g2` / `.g3`) et s'**empilent en 1 colonne** sous 600 px.

## [1.9.0] - 2026-07-08

### Ajouté — message de succès après une action (flash PRG, Piste B, UX)

Après une action réussie (création / modification / suppression de boîte, mot de
passe, redirection, alias de domaine, DKIM), une **bannière verte de
confirmation** s'affiche à l'arrivée de la redirection Post-Redirect-Get, en
complément de la préservation de la saisie sur erreur (1.7.0).

- **`_sm_flashMessage()`** : le dispatcher ajoute `?smok=<action>` à l'URL de
  redirection ; à l'arrivée, le code d'action est relu et mappé vers un message
  **localisé** via une **whitelist stricte** (aucun contenu arbitraire affiché).
- Bannière `.sm-flash-success` (couleurs par tokens succès → mode sombre géré)
  affichée en tête du **tableau de bord** et de la **page d'édition de boîte**
  (retour après un changement de mot de passe).
- **10 clés i18n `flash_*`** FR / EN (parité stricte).

## [1.8.0] - 2026-07-08

### Ajouté — anti double-soumission des formulaires (Piste B, UX)

Les formulaires de l'espace client (création/modification de boîte, mot de passe,
suppression, redirections, alias de domaine, DKIM) ne peuvent plus être soumis
deux fois : au premier envoi, les boutons de soumission sont **désactivés et
affichent un spinner** jusqu'à la navigation. Évite les doublons de création et
les actions répétées par double-clic ou double-appui sur Entrée.

- **`smLockForm()` + verrou global** dans `_sm_common.js` : un écouteur `submit`
  verrouille tout formulaire mutatif du module (repéré par son champ caché
  `customAction`) et bloque un 2ᵉ envoi. La **validation est respectée**
  (`e.defaultPrevented` : un `onsubmit`/`onclick` qui annule n'entraîne pas de
  verrou) et la validation HTML5 native (`required`) n'est pas gênée.
- **Envois JavaScript** (edituser « Enregistrer », suppression de redirection)
  qui appellent `form.submit()` — lequel ne déclenche pas l'événement `submit` —
  verrouillent explicitement via `smLockForm()`.
- Verrou par chargement de page : après un ré-affichage (ex. erreur serveur avec
  saisie préservée), le formulaire revient déverrouillé.

## [1.7.0] - 2026-07-08

### Ajouté — préservation de la saisie après une erreur serveur (Piste B, UX)

Quand la création ou la modification d'une boîte courriel ou d'une redirection
échoue côté serveur, le client ne perd plus sa saisie : au lieu d'une **page
d'erreur pleine page**, le **formulaire d'origine est ré-affiché pré-rempli**
avec une bannière d'erreur inline. S'applique à `createuser`, `saveuser`,
`createredirect` et `saveredirect`.

- **Mécanisme** (dispatcher) : sur échec d'une action POST disposant d'un
  formulaire source, ce formulaire est re-rendu via son renderer, auquel le
  message d'erreur est transmis (`$params['__sm_formError']`) ; le renderer relit
  `$_POST` pour repeupler les champs. Le jeton **CSRF est régénéré** (re-soumission
  valide). Repli propre sur la page d'erreur si le renderer lui-même échoue (ex.
  domaine injoignable). Les suppressions/bascules conservent la page d'erreur.
- **Champs préservés** : nom d'utilisateur / d'alias, taille de boîte, protocoles
  EAS/MAPI, alias et redirections (pills), options de redirection, destinations.
  Le **mot de passe n'est volontairement pas re-rempli** (le client le re-saisit).
- **Bannière partagée** `.sm-form-error` dans `_sm_styles.css` (couleurs par
  tokens danger → mode sombre géré automatiquement).
- **Sûreté edituser** : l'état RÉEL des protocoles (champs cachés `was_eas` /
  `was_mapi` que `saveuser` compare pour détecter un changement) est préservé
  indépendamment de l'affichage pré-rempli (nouveaux vars `easWas` / `mapiWas`),
  évitant qu'un changement de protocole soit silencieusement ignoré au 2ᵉ envoi.

## [1.6.0] - 2026-07-08

### Modifié — socle CSS/JS partagé & mode sombre par tokens (Piste A, Phase 3)

Refonte interne de l'espace client : les styles et le JavaScript, autrefois
copiés dans chaque template (~850 lignes de `<style>` très dupliquées + ~30
fonctions JS), sont centralisés dans des fichiers uniques injectés par le hook
`ClientAreaHeadOutput`. Palette **unifiée** via des design tokens `--sm-*`.
Facturation inchangée ; seuls changements visuels **volontaires** : les
redirections passent du vert à l'indigo commun.

- **`_sm_styles.css`** (nouveau, injecté) — kit modale, widget mot de passe et
  composants partagés (pills, boutons, boîtes de prix…) + ~22 **design tokens**
  (primaire indigo, succès vert unique, danger, avertissement, surfaces /
  bordures / texte). Chaque template ne conserve que ses vraies spécificités.
- **`_sm_common.js`** (nouveau, injecté dans le `<head>`) — fonctions JS
  partagées, retirées des templates : kit modale (`smOpen` / `smClose` / `smBg`
  + fermeture Échap), échappement (`escHtml` / `escAttr`), widget mot de passe
  (`smTogglePwd` / `smGeneratePwd` / `smCrit` / `smCheckPwd`) et gestion des
  listes d'adresses (ajout/retrait d'alias, de redirections et de cibles + rendu
  des cibles). Gardes `typeof` pour les rappels propres à un template
  (`smMarkDirty`, `smCheckReady`). Effets bénéfiques : fermeture Échap sur toutes
  les pages, focus automatique à l'ouverture des modales. Le rendu des pills
  d'alias/redirection reste local (modèles de soumission distincts entre
  edituser et adduser).
- **Mode sombre par redéfinition de tokens** — `_sm_dark_mode.css` redéfinit les
  tokens `--sm-*` sous `html.lagom-dark-mode` ; les règles tokenisées s'adaptent
  seules. Modales de redirection basculées sur les variantes partagées
  `.info` / `.del` (cohérentes clair **et** sombre).
- **Palette unifiée (changement visuel volontaire)** — pages de redirection en
  indigo commun ; un des deux verts concurrents disparaît au profit d'un vert
  « succès » unique.
- **Templates morts purgés** — `pwdmodal.tpl`, `pwdwidget.tpl`,
  `_dns_copy_field.tpl` (222 lignes, confirmés inutilisés).

### Corrigé

- **Info-bulle « Retirer » des pills alias/redirection** (edituser) : le
  `title="{$lang.btn_remove}"` piégé dans un bloc `{literal}` s'affichait
  littéralement au lieu d'être traduit → nouveau global `SM_LANG_BTN_REMOVE`
  (réutilise la clé i18n existante `btn_remove`). Ajouté aussi aux pills
  d'adduser pour cohérence.

## [1.5.0] - 2026-07-06

### Ajouté — quota disque bloquant & modèles de facturation (Phase 2, design §3.3)

Nouvelle capacité de « revente » : chaque produit peut porter un **modèle de
facturation** (forfait fixe ou tranches disque) et un **quota disque** avec trois
modes de dépassement, configurables via une **page d'administration** dédiée.
Réglages stockés dans la table `mod_sm_product_settings` (les 23/24 configoptions
étant consommées). **Strictement rétro-compatible** : un produit sans réglage
conserve le comportement historique (tranches, aucun quota).

- **Table `mod_sm_product_settings` + `_sm_getProductSettings()`** (nouvelle lib
  `SmarterMailProductSettings.php`) : requête séparée, cache statique, **repli sur
  défauts sur toute erreur** — la facturation ne casse jamais. Table auto-créée
  (provisionnée au `DailyCronJob`).
- **`_sm_computeBaseCharge()`** — fonction pure « base + modificateur » partagée
  par le hook de facturation ET l'estimé du tableau de bord (plus de divergence
  possible) :
  - modèle `tiers` (défaut) : réécrit la ligne Hosting = tranches × prix ;
  - modèle `flat` : la ligne Hosting reste au prix produit ;
  - quota `block` : plafonne les tranches facturées au quota ; `bill` : ligne
    d'excédent au prix de tranche excédentaire ; `notify` : aucun effet facture,
    alerte seule.
- **Quota ↔ serveur** : `CreateAccount` pousse `maxSize = quota×1024³` en mode
  `block` (le serveur refuse le stockage au-delà) ; `UsageUpdate` renvoie
  `disklimit` (jauge disque native WHMCS, tous modes) ; nouvelle fonction
  **`smartermail_ChangePackage()`** qui réapplique `userLimit`/`maxSize`/`outgoingIP`
  à chaque changement de forfait et **refuse** un quota `block` inférieur à
  l'utilisation courante (auparavant, un changement de forfait n'avait aucun effet
  serveur).
- **Jauge de quota dans l'espace client** : barre colorée (vert < seuil, orange ≥
  seuil, rouge ≥ 100 %) + message contextuel selon le mode, affichée uniquement si
  un quota est défini. Mode sombre pris en charge.
- **Module addon `smartermail_billing`** : page d'administration pour éditer les
  réglages par produit + bouton « Appliquer aux services actifs » (pousse `maxSize`
  au parc existant). CSRF par jeton de session.
- i18n : clés `inv_overage_label`, `err_change_package`, `err_quota_below_usage`,
  `quota_*` (FR/EN, parité maintenue).

> Les modèles `per_mailbox` et `hybrid` (facturation à la boîte) sont réservés à
> une étape ultérieure (comptage de boîtes) — traités comme `tiers` en attendant,
> et non exposés dans la page addon. Le module addon doit être **activé**
> (Configuration → Modules complémentaires) pour éditer les réglages.

## [1.4.1] - 2026-07-06

### Corrigé — le rollover couvre désormais les boîtes créées hors module

Le report (« rollover ») introduit en 1.3.0 ne fonctionnait que pour les
protocoles EAS/MAPI **tracés** dans `mod_sm_proto_usage`, c.-à-d. activés via le
module (createuser/saveuser). Les boîtes dont EAS/MAPI avait été activé
**directement dans SmarterMail** (ou avant l'existence du suivi) n'étaient jamais
inscrites dans la table : elles étaient facturées uniquement par le **fallback
live (Phase 2)**, sans jamais alimenter le rollover. Résultat : pour ces boîtes,
la facturation récurrente **continuait de dépendre de l'API live** — exactement ce
que le rollover devait éliminer.

- **Seeding Phase 2** (`_sm_seedLiveProtoUsage`, `hooks.php` + `SmarterMailProtoUsage.php`).
  Quand la Phase 2 facture un protocole EAS/MAPI en live, elle **matérialise**
  désormais ce protocole dans `mod_sm_proto_usage`, après le succès d'`UpdateInvoice` :
  - une ligne **période courante** `billed=1` (+ `invoiceid`/`billed_at`) — trace la
    facturation live et la rend annulable par le hook `InvoiceCancelled` ;
  - une ligne **période suivante** `billed=0` (rollover) — dès le cycle suivant, la
    Phase 1 (BD) facture le renouvellement **sans l'API live**, puis le rollover
    normal prend le relais.
- Transaction **séparée** du marquage Phase 1 : un échec du seeding ne peut pas
  annuler le marquage déjà appliqué.
- Seuls les protocoles **réellement facturés** (prix > 0) sont matérialisés, et
  seulement hors « mode live » (`configoption16 = 0`, où le suivi BD est
  volontairement désactivé). Insertions **idempotentes** (garde `exists()` +
  contrainte d'unicité). Journalisé : `[P2-seed] service #N : X protocole(s) …`.

**Effet** : au premier passage de facturation, une boîte non tracée est facturée
en live **et** inscrite dans la table ; dès la facture suivante, elle est couverte
par la Phase 1 (BD) + rollover. La dépendance à l'API live au moment de la
facturation disparaît progressivement pour tout le parc existant.

## [1.4.0] - 2026-07-06

### Ajouté — connexion automatique au webmail (SSO) par boîte courriel

- **Auto-login webmail par boîte, par jeton à usage unique.** Le client ouvre le
  webmail d'une adresse **sans ressaisir ses identifiants** : le module demande au
  SysAdmin un jeton d'auto-login pour la boîte visée (endpoint
  `retrieve-login-token`, via `getAutoLoginUrl()` — jusqu'ici présent dans le
  wrapper mais **jamais branché**) puis redirige le navigateur (302) vers l'URL de
  connexion automatique. L'auto-login cible la **boîte demandée** (partie locale du
  username + domaine du service), et non plus l'admin du domaine.
- **Deux points d'entrée**, tous deux par boîte :
  - le bouton « Ouvrir le webmail » ajouté dans l'en-tête de la **page d'édition
    d'un compte** (ouvre le webmail de la boîte en cours de modification) ;
  - l'icône « boîte de réception » de chaque ligne de la **grille des comptes**
    (ouvre le webmail de cette boîte-là).
- **Repli gracieux** : si l'auto-login échoue (SysAdmin injoignable, domaine non
  provisionné, boîte inexistante, version SmarterMail sans l'endpoint…), le lien
  retombe sur la **page de connexion manuelle** du webmail — il reste donc toujours
  utilisable. L'échec technique est journalisé pour l'administrateur ; le client,
  lui, n'est jamais bloqué.

Notes de sécurité : le jeton d'auto-login est à usage unique, expire en quelques
secondes et n'est **jamais exposé au JavaScript de la page** (redirection 302 côté
serveur). Le domaine provient exclusivement du service WHMCS authentifié et le
username de boîte est re-validé côté serveur (partie locale) — le SysAdmin ne peut
connecter que des comptes **du domaine du service**, jamais d'un domaine tiers.

### Retiré

- **Bouton « Ouvrir le webmail » du tableau de bord principal** (remplacé par
  l'auto-login **par boîte** : le bouton de dashboard, niveau domaine, n'avait plus
  de sens).
- **SSO natif WHMCS niveau domaine** (`smartermail_ServiceSingleSignOn()` +
  métadonnée `ServiceSingleSignOnLabel`) : le SSO est désormais **exclusivement par
  boîte**. Un SSO admin niveau domaine pourra être réintroduit séparément via
  `AdminSingleSignOn` si besoin (réutiliserait le même helper).

## [1.3.0] - 2026-07-03

Phase 1 de la remédiation d'audit — **robustesse**. Restaure l'intégrité de la
facturation récurrente et fiabilise le transport API, les vérifications DNS, la
résiliation et la politique de mots de passe.

### Ajouté / Modifié — facturation récurrente résiliente (rollover `proto_usage`)

- **Report (« rollover ») des lignes `proto_usage` d'une période à l'autre.** La
  récurrence EAS/MAPI ne dépend plus d'un appel API *live* au moment de la
  facturation : après un `UpdateInvoice` réussi, les lignes `grace`/`active` sont
  reportées sur la période suivante (`billed=0`) dans la **même transaction** que
  le marquage. La facture du mois suivant se génère donc même si l'API SmarterMail
  est injoignable ce jour-là. Report ignoré pour les cycles *One Time*.
- **Marquage par critère au lieu de DELETE** : `_sm_markEntriesAsBilled()` pose
  `billed=1` + `invoiceid` + `billed_at` (colonnes ajoutées, avec chemin d'upgrade
  automatique du schéma) au lieu d'effacer les lignes — traçabilité facture ↔ usage.
- **Reprise après échec** : `_sm_finalizeAndGetBillable()` sélectionne désormais
  `period_start <=` la période courante (+ `ORDER BY ASC`), donc les lignes non
  marquées après un échec `UpdateInvoice` sont reprises au cycle suivant au lieu
  d'être perdues.
- **Hook `InvoiceCancelled`** : l'annulation d'une facture rend ses lignes de nouveau
  facturables (`billed=0`, `invoiceid=NULL`) — plus de suppléments « avalés » par une
  facture annulée.
- **Correction d'une double-facturation possible** : la déduplication Phase 1/Phase 2
  comparait une clé e-mail brute (API) à des e-mails stockés en minuscules → ratée
  pour toute casse mixte. Dédup désormais par `strtolower(email)` + protocole.
- **Événements re-ciblés sur la « ligne vivante »** (activation/désactivation d'un
  protocole après facturation dans la même période) pour éviter un événement perdu
  ou une violation de contrainte d'unicité.
- **Purge différée** `_sm_purgeBilledProtoUsage(90 j)` au cron dominical (rétention
  des lignes facturées à des fins d'audit avant nettoyage).

### Corrigé — transport API résilient (`SmarterMailApi`)

- **Retries avec backoff + jitter** sur les échecs transitoires (code réseau `0`,
  HTTP 5xx) pour les requêtes idempotentes (GET/DELETE) — 3 tentatives. Une panne
  réseau momentanée ne fait plus échouer une facturation ou une collecte de métriques.
- **`logModuleCall()` sur échec** (tokens et mots de passe masqués) : les appels API
  ratés sont désormais tracés dans le journal des modules WHMCS (auparavant : aucune
  trace).
- **Cache de token SysAdmin** (90 s, par serveur + identifiants) : évite de se
  ré-authentifier à chaque itération de la boucle `InvoiceCreation` et à chaque
  chargement de page client. TTL court → jamais de réutilisation d'un JWT expiré.
- **Délais configurables** (`setTimeouts()`), séparant connexion et opération.

### Corrigé — vérifications DNS fiables

- **Échec de résolution ≠ absence d'enregistrement.** Un `dns_get_record()` qui
  renvoie `false` (timeout, SERVFAIL, résolveur du serveur WHMCS en panne) n'est plus
  **mis en cache** : la vérification se retente au prochain affichage (auto-guérison)
  au lieu d'afficher un faux « rouge » (« enregistrements manquants ») figé 4 h.
- **Conversion IDN → punycode** (`idn_to_ascii`) : un domaine accentué (« café.ca »)
  est désormais interrogé en `xn--…`, sinon la vérification restait rouge en permanence.
- **Détection des NS via le cache** au lieu d'un lookup DNS *live* à chaque rendu du
  tableau de bord (qui pouvait bloquer la page si le résolveur était lent).
- **Cooldown anti-martèlement** sur `refreshdns` : un rafraîchissement forcé est limité
  à 1 / 20 s / service (au-delà, lecture cache) pour éviter la saturation des workers PHP.
- **`AbortController`** (timeout 20 s) sur les requêtes `refreshdns`/`checkdns` côté
  client : plus de bouton figé en « vérification… » si le serveur ne répond pas.

### Corrigé — résiliation & usage robustes

- **`TerminateAccount` traite un `404` comme un succès idempotent** : une résiliation
  ne reste plus bloquée si le domaine a déjà été supprimé côté SmarterMail. La purge de
  `mod_sm_proto_usage` se fait directement par `serviceid` (l'ancien filtre par statut
  était un no-op qui laissait des lignes orphelines).
- **`UsageUpdate` ne persiste plus `0.0` silencieusement** en cas d'erreur de lecture
  disque (`getDomainDiskUsageGB` renvoie `-1.0` → l'appelant retourne `['error']`),
  évitant une désynchronisation SmarterMail ↔ WHMCS.

### Corrigé — politique de mot de passe unifiée

- **Complexité vérifiée côté serveur** pour les boîtes (`createuser`/`savepassword`/
  `saveuser`) via un cœur de validation partagé (`_sm_validateMailboxPassword`).
  Auparavant `saveuser` ne validait que la longueur → un mot de passe faible était
  acceptable par POST direct. Correction aussi du `(int)'' = 0` (longueur minimale
  jamais nulle).

## [1.2.3] - 2026-07-02

### Corrigé — intégrité de la facturation (Phase 0 de la remédiation d'audit)

Correctifs des fuites de revenus identifiées par l'audit complet
(`AUDIT_COMPLET_smartermail.md`).

- **Marquage « facturé » déplacé APRÈS le succès d'`UpdateInvoice`** (`hooks.php`).
  Auparavant `_sm_markEntriesAsBilled()` s'exécutait en Phase 1, AVANT l'appel
  `localAPI('UpdateInvoice')` : il pose `billed=1` et efface les lignes
  `status='deleted'`. Un échec de l'appel faisait alors disparaître les suppléments
  EAS/MAPI de la période sans qu'aucune ligne de facture n'existe — perte de revenu
  irréversible et quasi silencieuse. Le marquage n'a désormais lieu que dans la
  branche de succès confirmé ; en cas d'échec, rien n'est marqué (suppléments
  préservés) et un avertissement est journalisé.
- **Détection des erreurs métier sous HTTP 200** (`SmarterMailApi::request()`).
  L'API SmarterMail peut répondre `HTTP 200` avec `{ success:false, message:… }` ;
  le contrat était documenté en tête de fichier mais jamais vérifié → un échec
  métier passait pour un succès. `request()` l'honore désormais pour tous les
  appelants, et détecte aussi une réponse 2xx non-JSON (proxy/WAF). En conséquence,
  `createuser`/`saveuser` ne facturent plus un protocole EAS/MAPI dont l'activation
  n'a pas été **confirmée** par l'API.
- **Plus de `disk_gb=0` facturable** (`SmarterMailMetricsProvider` + hook). Le
  provider n'émet plus de métriques à zéro en cas d'échec API (le tenant est omis
  → WHMCS conserve sa dernière valeur). Le hook lit désormais la dernière valeur
  `disk_gb` **non nulle** et journalise un avertissement s'il n'en existe aucune —
  évite la sous-facturation massive (« 1 tranche pour tout le monde ») après une
  panne du cron de métriques.
- **Interrupteur de verbosité du journal** (`SMARTERMAIL_DEBUG`). Les ~2 lignes de
  succès par domaine et par collecte du MetricsProvider (qui noyaient les messages
  financiers critiques) sont désormais conditionnées à
  `define('SMARTERMAIL_DEBUG', true)`. Par défaut, seuls les échecs restent visibles.

### Corrigé — interface client

- **Bouton « Générer » de la modale mot de passe** (`edituser.tpl`) : la fonction
  remplit désormais aussi le champ de confirmation, sinon le bouton de soumission
  restait bloqué et le client devait recopier le mot de passe à la main.

### Documentation

- `AUDIT_COMPLET_smartermail.md` enrichi de 3 sections de conception
  pré-implémentation (validation Fable) : rollover `proto_usage` (§2.2), quota ×
  modèles de facturation (§3.3), et fonctionnalité répondeur automatique (nouvelle
  section 6).

---

## [1.2.2] - 2026-06-09

### Sécurité

Durcissement suite à un audit de sécurité statique externe (verdict : **aucune
vulnérabilité critique ou exploitable** ; code défensif de bonne qualité). Trois
points de faible sévérité traités, deux décisions produit prises.

- **F-1 — Avertissement transport HTTP en clair.** Le constructeur de
  `SmarterMailApi` journalise désormais un avertissement (`logActivity`)
  lorsqu'un serveur est configuré **sans SSL** : dans ce cas, les identifiants
  SysAdmin et les tokens JWT Bearer transitent **en clair**. L'avertissement
  n'est **pas bloquant** (certains déploiements internes utilisent HTTP
  volontairement — décision produit) et est limité à un message par hôte et par
  requête PHP (garde statique). Placé dans le **constructeur** plutôt que
  `fromParams()` pour couvrir aussi les instanciations directes (ex: le hook de
  facturation).

- **F-1 (annexe) — Docblock `$verifySsl` corrigé.** L'ancienne documentation
  indiquait « FALSE (défaut) », en contradiction avec le constructeur (défaut
  `true`) et `fromParams()` (`= $secure`). Réécrite pour refléter le comportement
  réel : vérification TLS **activée par défaut**, stricte en HTTPS
  (`CURLOPT_SSL_VERIFYPEER` + `CURLOPT_SSL_VERIFYHOST = 2`).

- **F-3 — Encodage JSON durci (defense-in-depth).** L'injection des cibles de
  redirection dans le `<script>` d'`editredirect.tpl` ajoute désormais
  `JSON_HEX_APOS | JSON_HEX_QUOT` aux flags existants `JSON_HEX_TAG |
  JSON_UNESCAPED_UNICODE` (`smartermail.php`). Non exploitable en l'état (les
  cibles passent par `FILTER_VALIDATE_EMAIL`), mais protège si la validation
  amont venait à être assouplie.

### Non retenu (volontairement)

- **F-2 — hook `ClientAreaHeadOutput` sans contrôle de propriété** : laissé tel
  quel. Impact réel **nul** (la seule sortie est un bloc `<style>` statique
  chargé d'un fichier du module, aucune donnée de la requête n'est reflétée), et
  ajouter un filtre par `userid` risquerait de casser l'affichage du mode sombre
  lors d'une consultation admin en impersonation — pour aucun gain de sécurité.

---

## [1.2.1] - 2026-06-04

### Corrigé

#### « Token DA absent » → suppléments EAS/MAPI non facturés en production

- **Symptôme** : après déploiement de la 1.2.0, le hook journalisait
  `[UpdateInvoice] OK … + 0 ligne(s) EAS/MAPI` accompagné de `Token DA absent —
  Phase 2 live ignorée`. La ligne disque se facturait correctement, mais aucune
  ligne EAS/MAPI n'était ajoutée pour les boîtes facturées via la **Phase 2
  (fallback live API)**.

- **Cause** : le hook `InvoiceCreation` authentifiait le SysAdmin SmarterMail
  avec `decrypt($service->serverpassword)` **sans** `html_entity_decode`,
  contrairement au reste du module (`loginSysAdminFromParams`,
  `_sm_decodePassword`). Quand le mot de passe SA contient un caractère HTML
  (`&`, `<`, `>`, `"`, `'`), WHMCS le stocke encodé (`p&ss` → `p&amp;ss`) : la
  forme brute fait échouer l'authentification SA → aucun token Domain Admin →
  Phase 2 ignorée. Le `SmarterMailMetricsProvider` fonctionnait déjà (d'où des
  statistiques disque correctes) **car il applique `html_entity_decode`** via
  `loginSysAdminFromParams` — d'où l'asymétrie qui a permis d'isoler la cause.

- **Correctif** : le hook applique désormais
  `html_entity_decode(decrypt(...), ENT_QUOTES | ENT_HTML5, 'UTF-8')` au mot de
  passe serveur avant le login SA, alignant le hook sur le reste du module.
  Opération **idempotente** (no-op si le mot de passe est déjà brut).

### Outils

- Ajout de `tools/diag_billing.php` — script de diagnostic **lecture seule**
  (CLI) qui vérifie, sur un serveur de production, tous les points de
  défaillance de la facturation EAS/MAPI : version WHMCS, code réellement
  déployé, OPcache, compte admin `localAPI` + permission factures, connexion API
  SmarterMail (test du mot de passe **brut** et **décodé** pour isoler le
  problème d'encodage), état de `mod_sm_proto_usage`, puis un **verdict** ciblé.
  À supprimer après usage.

---

## [1.2.0] - 2026-06-04

### Corrigé

#### Facturation EAS/MAPI absente sur WHMCS 9.0 (régression majeure)

- **Symptôme** : après la migration vers **WHMCS 9.0**, les lignes de
  supplément **ActiveSync (EAS)** et **MAPI/Exchange** n'apparaissaient plus
  sur les factures clients. La ligne principale (disque, facturée à la tranche)
  restait correcte.

- **Cause** : WHMCS 9.0 a introduit l'**immutabilité des factures** (*« non-Draft
  invoices are immutable »*). Le hook `InvoiceCreation` écrivait les lignes
  directement dans `tblinvoiceitems` en **SQL brut** (`Capsule::insert/delete`)
  puis mettait à jour `tblinvoices.total` à la main. En 9.0, WHMCS **finalise et
  recalcule la facture après le hook** via sa couche modèle : il conserve la
  ligne `Hosting` (reconnue, `type='Hosting'`/`relid=<serviceid>`) mais
  **élimine les lignes « orphelines »** insérées en SQL brut
  (`type=''`/`relid=0`) — précisément les lignes EAS/MAPI. Le `total` recalculé
  par WHMCS écrasait aussi le total écrit manuellement.

- **Correctif** : le hook `InvoiceCreation` passe désormais par l'**API
  officielle `UpdateInvoice`** (LocalAPI) au lieu de toute écriture SQL directe :
  - Ligne disque modifiée **en place** via `itemdescription` / `itemamount` /
    `itemtaxed` (indexés par `lineItemId`) — préserve `type='Hosting'` et
    `relid`, donc le renouvellement du service reste correct.
  - Lignes EAS/MAPI **ajoutées** via `newitemdescription` / `newitemamount` /
    `newitemtaxed` — WHMCS les conserve comme items légitimes.
  - **Total recalculé automatiquement** par WHMCS (la fonction
    `_sm_recalculerTotalFacture()`, qui écrivait `tblinvoices.total` en direct,
    est supprimée).
  - L'appel `localAPI` s'exécute avec un **compte administrateur actif** (helper
    `_sm_getAdminUsername()`) et **journalise systématiquement son résultat**
    (succès *et* échec) dans `Configuration → Journal d'activité` — aucune
    défaillance silencieuse possible (contrairement au SQL brut).

### Modifié

- **Phase 1 (suivi `mod_sm_proto_usage`) découplée de l'API** : la facturation
  des suppléments **tracés** est désormais appliquée **même si le serveur
  SmarterMail est injoignable** au moment de la génération de la facture.
  Auparavant, l'absence de token Domain Admin faisait sauter *toute* la
  facturation EAS/MAPI (Phase 1 incluse), alors que la Phase 1 ne lit que la
  base de données. La **Phase 2** (fallback live API) reste, elle, conditionnée
  à la connexion API et est simplement ignorée (avec journalisation) si le
  token DA est absent.

- **Point de sortie unique** dans le hook : suppression des `continue`
  prématurés ; toutes les écritures sont accumulées dans un payload appliqué en
  **un seul appel `UpdateInvoice` par service**.

### Compatibilité

- Module **compatible WHMCS 9.0+** (en plus de 8.x). Le hook `InvoiceCreation`
  reste le point d'entrée ; seule la **méthode d'écriture** des lignes change.

### Migration

- **Aucune action manuelle requise** au déploiement. Le correctif prend effet à
  la prochaine génération de factures. Les factures **déjà émises** avant la
  mise à jour ne sont pas rétroactivement corrigées (factures immuables en 9.0).

---

## [1.1.0] - 2026-04-29

### Ajouté

#### Sécurité
- **Protection CSRF** sur toutes les actions mutatives de l'espace client
  (création/modification/suppression de boîtes, changement de mot de passe,
  bascule DKIM, ajout/suppression d'alias et de redirections). Helpers
  `_sm_csrfToken()` et `_sm_checkCsrf()` ajoutés. Validation déléguée à
  `check_token()` de WHMCS quand disponible, fallback manuel à temps constant
  via `hash_equals`. Logging diagnostic en cas de refus.

#### Vérifications DNS étendues (SPF / DKIM / Autodiscover / DMARC)
- Nouvelle bibliothèque `lib/SmarterMailDnsCheck.php` qui centralise toute
  la logique DNS et expose `_sm_collectDnsStatus()`,
  `_sm_dnsLookup()` et `_sm_buildDmarcRecord()`.
- **Vérification Autodiscover** : enregistrement CNAME/A
  `autodiscover.{domaine}` + enregistrement SRV `_autodiscover._tcp.{domaine}`.
  Statut tri-état : ✗ rouge (aucun), ⚠ jaune (un seul), ✓ vert (les deux).
  Gestion intelligente du record A : la cible attendue
  (`configoption19` ou `serverhostname`) est résolue dynamiquement en IP(s)
  via le cache DNS, et le record A du client est validé si SON IP est
  présente dans le set des IPs résolues (gère les configs multi-A et le
  round-robin DNS). Aucune configoption d'IP à maintenir — si l'IP du
  serveur change, la vérification suit automatiquement.
- **Vérification DMARC** : enregistrement TXT `_dmarc.{domaine}`. Statut
  bi-état : ✗ rouge (absent), ✓ vert (présent).
- **Cache DNS partagé** : nouvelle table `mod_sm_dns_cache` avec TTL 4 heures
  (modifiable par appel à `_sm_dnsLookup` avec un autre `$ttl`). Création
  automatique au premier accès (pattern `_sm_ensureDnsCacheTable`). Évite
  les requêtes DNS coûteuses à chaque chargement de page.
- **Lazy-load AJAX au render initial** : si le cache est vide pour une ou
  plusieurs vérifications, la page se rend immédiatement avec des pills/
  mini-cartes en état `loading` (animation spinner bleu). Un appel AJAX
  `customAction=checkdns` est déclenché au `DOMContentLoaded` qui remplit
  le cache et met à jour l'UI en place. Aucune requête DNS ne bloque
  jamais le render PHP — le tableau de bord s'affiche en moins de 100 ms
  même sur cache froid. Le mode `$cacheOnly=true` du helper
  `_sm_dnsLookup` retourne `null` au lieu de faire un live lookup.
- **Purge automatique du cache DNS** :
  - **Immédiate** : `smartermail_TerminateAccount()` appelle
    `_sm_purgeDnsCacheForDomain($domain)` après suppression du domaine
    dans SmarterMail. Cible explicitement les hôtes interrogés par le
    module (SPF, DKIM via LIKE sécurisé, DMARC, Autodiscover CNAME/A,
    Autodiscover SRV).
  - **Hebdomadaire** : `DailyCronJob` (le dimanche, en plus du
    `_sm_cleanProtoUsage` existant) parcourt `tblhosting` pour les
    services avec `domainstatus IN ('Cancelled','Fraud','Terminated')`
    et purge leurs entrées DNS — filet de sécurité si la purge immédiate
    a été manquée. Puis `_sm_cleanDnsCacheStale(7 jours)` retire les
    entrées dont `cached_at` est antérieur à 7 jours, indépendamment
    du statut du service (TTL = 4 h donc 7 j = 42× TTL → aucun risque
    de supprimer une entrée encore valide).
- **Bouton "Actualiser"** dans la barre de titre de la carte DNS — déclenche
  un appel POST AJAX (`customAction=refreshdns`) avec jeton CSRF, qui force une
  nouvelle lecture DNS (bypass cache) et met à jour les pills + mini-cartes
  en place sans recharger la page.
- **Endpoints AJAX JSON** : `customAction=checkdns` (lecture, pas de CSRF) et
  `customAction=refreshdns` (force refresh, CSRF requis). Réponses
  `{ok:true,data:{...},checked_at_iso:"..."}`.

#### Générateur DMARC interactif
- Nouvelle modale **"Générateur DMARC"** accessible depuis la mini-carte DMARC.
- Champs configurables : Politique (none/quarantine/reject), Politique
  sous-domaines, Alignement DKIM/SPF, Pourcentage, Format de rapport
  (AFRF/IODEF), Intervalle, RUA, RUF.
- **Aperçu en direct** du record TXT à chaque modification (via
  `smDmarcUpdatePreview` côté JS).
- Bouton "Copier" sur le record généré.
- Pré-remplissage selon `configoption22` (RUA suggéré) et `configoption23`
  (politique suggérée).
- Fonction PHP `_sm_buildDmarcRecord()` disponible pour validation côté
  serveur si nécessaire.

#### Refonte UI du tableau de bord DNS
- **Grille 2×2** de mini-cartes (SPF / DKIM / Autodiscover / DMARC) avec
  bordure gauche colorée selon l'état. Responsive : passe en 1 colonne sous
  600 px.
- **4 pills** dans la barre de titre (au lieu de 2) avec animation pulse
  pendant un refresh.
- Texte explicatif synthétique au-dessus de la grille.
- Indicateur "Dernière vérification" sous le texte explicatif (mis à jour
  après chaque refresh).
- Toggle DKIM conservé dans la mini-carte DKIM (avec CSRF).
- Modales détaillées Autodiscover et DMARC (en plus des modales SPF/DKIM
  existantes), conçues pour la compacité :
  - Texte explicatif déplacé dans une bulle d'aide (i) à droite du titre
    (tooltip natif via `title`, accessible et sans JS).
  - Modale Autodiscover : enregistrements CNAME et SRV séparés visuellement
    par des cartes encadrées (classe `sm-record-card`), avec en-tête
    indiquant le statut Présent/Manquant en couleur.
  - Modale Autodiscover : champs SRV (Priorité, Poids, Port, Cible) sur une
    seule ligne en proportions 20%-20%-20%-40% (responsive : repli en 2×2
    sous 560 px).
  - Générateur DMARC : 4 rangées denses de 2-3 colonnes au lieu d'un
    empilement vertical, aperçu en 2 colonnes (Hôte | Enregistrement) avec
    input single-line au lieu d'un textarea multi-lignes.

#### Configoptions 19 à 23
- `configoption19` — Hôte Autodiscover attendu (vide = `serverhostname`).
- `configoption20` — Cible SRV Autodiscover (vide = `serverhostname`).
- `configoption21` — Vérifier DMARC (yesno) — désactive la mini-carte si off.
- `configoption22` — RUA DMARC suggéré par défaut (pré-rempli dans le
  Générateur).
- `configoption23` — Politique DMARC suggérée (none/quarantine/reject).

#### Espace client
- **Bouton "Annuler"** dans la barre d'actions de la page d'édition d'une
  adresse courriel (`edituser.tpl`) — renvoie au tableau de bord sans
  soumettre le formulaire.
- **Mappage du mode de paiement** côté tableau de bord — les modules
  `authorize` / `authorizenet` / `authorizecim` sont affichés "Carte de
  crédit (Visa/Mastercard)" (ou "Credit Card (Visa/Mastercard)" en anglais).
  Fallback intelligent vers le *Display Name* configuré dans
  `tblpaymentgateways.value` (setting=`name`), puis `ucfirst` du slug brut.
  Libellés stockés dans les fichiers de langue (`pm_credit_card`).

### Corrigé

- **Tag `<code>` rendu en rouge « erreur »** par certains thèmes WHMCS
  (notamment Lagom, `rgb(199, 37, 78)` sur fond beige) dans le tableau de
  bord client. Le client pouvait croire qu'il s'agissait d'un message
  d'erreur alors que le `<code>` ne sert qu'à afficher une valeur DNS,
  un nom d'hôte, etc. Remplacé par un bleu indigo cohérent avec l'accent
  du module (`#3949ab`), sur fond gris très clair (`#f7f8fa`). Scope
  limité à `.sm-card code` et `.sm-mbox code` pour ne pas affecter
  d'autres modules WHMCS partageant la page.

- **Mots de passe contenant des caractères HTML spéciaux (`&`, `<`, `>`, `"`, `'`)**
  étaient envoyés à SmarterMail sous leur forme HTML-encodée (`foo&bar` →
  `foo&amp;bar`), ce qui rendait impossible la connexion ultérieure avec le
  mot de passe original. Cause probable : WHMCS applique une couche de
  sanitization HTML sur les champs `$params['password']`, `$params['serverpassword']`
  et potentiellement `$_POST['password']` selon la configuration anti-XSS
  active.

  **Fix** : nouveau helper `_sm_decodePassword()` (appliquant
  `html_entity_decode($pwd, ENT_QUOTES | ENT_HTML5, 'UTF-8')` + `trim`) inséré
  à tous les points d'entrée :
  - `_sm_initDomainAdmin` (auth DA via `$params['password']`)
  - `_sm_initApi` → `loginSysAdminFromParams` (auth SA via `$params['serverpassword']`)
  - `smartermail_CreateAccount` (mot de passe admin secret)
  - `smartermail_ChangePassword` (changement admin via WHMCS Admin)
  - `smartermail_savepassword` (changement par le client dans l'espace client)
  - `smartermail_createuser` (création de boîte)
  - `smartermail_saveuser` (modification de boîte + changement de mot de passe)

  Le helper est **idempotent** — `html_entity_decode` sur une chaîne déjà
  brute est un no-op, donc aucun risque de double-décodage si WHMCS cesse
  un jour d'encoder.

- **Nom complet (`fullName`) contenant `&`, apostrophe ou guillemets**
  pouvait subir le même problème (« O'Brien » → « O&#039;Brien »). Même
  fix appliqué dans `smartermail_saveuser` : la chaîne passe désormais par
  `strip_tags → html_entity_decode → trim → mb_substr(0, 100)`.

### Ajouté (suite)

- **Mode sombre Lagom (`html.lagom-dark-mode`)** : le tableau de bord client
  s'adapte automatiquement quand l'utilisateur active le mode sombre depuis
  la barre supérieure du thème Lagom. Couverture exhaustive de tous les
  composants de la dashboard :
  - Cartes (Stats, Info service, DNS, Comptes courriel, Alias de domaine)
  - Mini-cartes DNS (SPF/DKIM/Autodiscover/DMARC) + 4 pills + bouton refresh
  - Modales (Autodiscover, DMARC, DMARC Builder, SPF, DKIM, guide DNS,
    facturation, mot de passe, alias)
  - Tableaux + pagination + boutons + toggle DKIM + tooltips
  - Inputs, textareas, selects (forcés en `#1c1f24` / `#e0e0e0` via `!important`
    pour neutraliser les styles Bootstrap inline)
  - Code blocks → bleu teal (`#80cbc4`) sur fond très sombre pour distinguer
    visuellement du rouge "erreur"
  - Badges de statut et étiquettes (Active/Suspended/etc., EAS/MAPI, alias)
    avec arrière-plans translucides pour conserver la lisibilité
  - Variantes colorées des en-têtes de modale (`.sm-mhead.dark/.green/.red/.orange`)
    assombries pour préserver le contraste avec le texte blanc.

  **Architecture : injection PHP via hook** : toutes les règles dark mode
  + le fix `<code>` sont stockées dans un fichier CSS unique
  `templates/_sm_dark_mode.css`. Un nouveau hook `ClientAreaHeadOutput`
  (`hooks.php`) injecte ce CSS dans le `<head>` de toutes les pages
  `clientarea.php?action=productdetails` dont le service appartient au
  module `smartermail` (vérifié via JOIN sur `tblservers.type`). Avantages :
  - Source unique (un seul fichier à modifier pour les futures évolutions)
  - Aucun chemin Smarty fragile (`{include}` cross-module ne fonctionne pas
    de façon fiable dans le contexte clientarea WHMCS)
  - Injection automatique sur toutes les pages du module (dashboard +
    pages secondaires) sans modification des templates
  - Aucune injection sur les services d'autres modules (filtre `serverType`)

  **Couverture pages secondaires** : règles spécifiques aux pages d'édition
  ajoutées au partial — `.sm-back`, `.sm-header` (hero gradient),
  `.sm-actions`, `.sm-pill`/`.sm-pill.fwd` (alias et forwards),
  `.sm-form-label`/`.sm-form-hint`, `.sm-chk-row label`, `.sm-info-btn`,
  `.sm-email-row`/`.sm-email-suffix`, `.sm-pwd-status`/`.sm-btn-setpwd`,
  `.sm-fwd-opts`, `.sm-price-box`, `.sm-pwd-crit`, `.sm-progress`,
  `.sm-del-warn`, `.sm-btn-pwd`/`.sm-btn-save`.

  **Correction** : la classe `.sm-dns-card-header` (utilisée dans la
  carte DNS de la dashboard, en plus de `.sm-card-header`) avait été
  oubliée — l'en-tête de la carte DNS restait gris clair en mode sombre.
  Maintenant inclus dans le partial.

### Modifié

- **Repositionnement de la carte "Alias de domaine"** : déplacée de sous le
  bloc DNS à sous la table "Comptes courriel" — meilleure cohérence
  fonctionnelle (les alias sont une extension de la gestion des comptes
  plutôt qu'une vérification DNS). Les modales associées sont conservées
  ailleurs dans le DOM mais restent enveloppées par le garde
  `{if $domainAliasMax > 0}`.

- **Carte DNS — alignement à gauche** : ajout de `text-align:left`,
  `align-self:stretch`, `width:100%` sur `.sm-card`, et
  `justify-content:flex-start` explicite sur `.sm-card-header`,
  `.sm-stat-row`, `.sm-info-row`, `.sm-stat-value`, `.sm-info-value` —
  contrecarre un éventuel `flex-end` hérité du thème WHMCS parent.

- **Refactor DNS** : la collecte SPF/DKIM inline (~150 lignes dans
  `smartermail.php`) est remplacée par un appel unique à
  `_sm_collectDnsStatus()`. Logique unifiée pour les 4 vérifications,
  passage automatique par le cache.

- **Commentaire CSRF obsolète corrigé** : la docblock de
  `smartermail_toggledkim` indiquait à tort que `$_POST` "évite le CSRF
  trivial". Mise à jour pour refléter la nouvelle protection par jeton.

### Sécurité (non-CSRF)

- **`SmarterMailApi`** : aucun changement, déjà conforme (CURLOPT_SSL_VERIFYPEER
  activé en HTTPS, urlencode systématique, pas de mot de passe loggé).
- **Validation d'entrée** : conservée intacte (`FILTER_VALIDATE_EMAIL`,
  regex strictes pour les usernames/domaines, whitelist d'actions).

### Internationalisation

- ~50 nouvelles clés de langue dans `lang/french.php` et `lang/english.php`
  pour Autodiscover, DMARC, le Générateur DMARC et les libellés UI
  (Refresh, statuts génériques, etc.).
- Clé `err_csrf` ajoutée pour le message d'erreur de jeton invalide.
- Clé `pm_credit_card` ajoutée pour le libellé de paiement.

### Migration

- **Aucune action manuelle requise** au déploiement. La table
  `mod_sm_dns_cache` est créée automatiquement par le pattern lazy
  (`_sm_ensureDnsCacheTable`) lors de la première vérification DNS, soit
  au premier chargement du tableau de bord d'un service après mise à jour.

---

## [1.0.0] - Version initiale

Première version stable du module. Voir le `README.md` à la racine du dépôt
pour la liste exhaustive des fonctionnalités initialement livrées :

- Provisionnement de comptes SmarterMail depuis WHMCS (CreateAccount,
  SuspendAccount, UnsuspendAccount, TerminateAccount, ChangePackage).
- Gestion des boîtes courriel depuis l'espace client (création, modification,
  changement de mot de passe, suppression).
- Gestion des alias et redirections autonomes.
- Gestion des alias de domaine (limite via configoption).
- Suivi de facturation EAS / MAPI / combiné EAS+MAPI avec table
  `mod_sm_proto_usage` (machine d'états grace → active → deleted).
- Vérification DNS SPF et DKIM avec pills statut.
- Modale de configuration DNS multi-onglets (cPanel, Plesk, Espace client,
  Générique).
- Toggle DKIM côté espace client.
- Métriques d'utilisation disque pour facturation par tranches.
- Authentification déléguée (Domain Admin via impersonification System Admin).
- Localisation française et anglaise complète.
