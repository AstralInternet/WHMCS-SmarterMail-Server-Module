# À savoir — finalisation et test de `tools/deploy.bat`

> Note de passation, écrite le 2026-12-08 à la fin d'une session.
> Destinataire : la prochaine session (Claude ou humain) qui reprendra le
> déploiement. Ce fichier est dans `tools/`, donc **jamais livré au client** :
> `build/package.ps1` exclut tout le dossier (`$MustNotShip`).

---

## 1. Ce qui est fait, ce qui ne l'est pas

| | État |
|---|---|
| `package.ps1` — empaquetage + contrôles | ✅ testé, chaque refus déclenché |
| **Encodage ionCube** (encodeur 15.0.1, génération legacy, bundle 8.1 + 8.2) | ✅ 2026-12-08 — exécuté, sortie contrôlée fichier par fichier |
| **Module encodé chargé sous Loader 15.5** (PHP 8.3 x86, 8.4 x64, 8.5 x86) | ✅ 2026-12-08 — `build\test-encoded.php`, intégré au build |
| Module encodé sous **PHP 8.1 et 8.2** | ❌ aucun PHP 8.1/8.2 sur ce poste (l'encodage 8.1 n'est donc prouvé que par l'encodeur) |
| `deploy.ps1` — FTPS, `--init`, `--check`, refus, relecture, HMAC | ✅ contre un curl simulé (scénarios : mauvais secret, envoi neuf, doublon, `--force`, renommage refusé, transfert corrompu, 401, archive exposée) ; signature HMAC vérifiée avec le code exact de `VerifyHmacSignature` |
| **Tag + push automatiques** (`git.auto_tag`, `git.auto_push`) | ✅ 2026-12-08 contre un dépôt nu local + curl simulé : tag annoté créé après la construction, `push --atomic` branche + tag, relance qui reprend, refus (tag sur un autre commit ici / sur le distant, branche distante en avance, push refusé sans console). ⚠️ La **pause interactive** (Entrée / A) n'a pas été jouée dans une vraie console. Push non interactif vers GitHub vérifié (`--dry-run`) sur ce poste |
| Mise à jour depuis GitHub (`git.auto_pull`) | ✅ 2026-12-09 sur le banc (dépôt nu local + « autre poste » qui pousse) : en retard → avance rapide, depuis `main` (référence avancée sans extraction, puis bascule) comme sur `release/prod` (merge `--ff-only`, puis script relancé) ; vraie publication après mise à jour (tag + push + dépôt) ; en avance → rien à récupérer ; divergé → refus, rien construit ; en retard avec fichier modifié → refus ; branche absente de GitHub → signalée, poussée ensuite ; GitHub injoignable → avis en essai, refus en publication ; `--offline` et `--check` sans fetch ; `auto_pull: false` + en retard → avis en essai, refus en publication (avant, la version périmée passait sans rien dire). Compatible avec un ancien deploy.ps1 resté sur `main` : c'est celui de `release/prod` qui met à jour |
| Bascule de branche (`git.auto_switch`) | ✅ 2026-12-09 sur le banc (dépôt nu + curl simulé), lancé depuis `main` : `--dry-run` et publication réelle sur `release/prod` (tag sur son commit), commits de `main` non fusionnés signalés, refus avec un fichier non commité, retour sur `main` après succès comme après échec, `--check` sans bascule, `auto_switch: false` = refus |
| Clé API chiffrée (`--init-api`, `activation.secret_enc`) | ✅ 2026-12-09 contre curl simulé : clé refusée (401) → rien écrit ; acceptée → chiffrée, aucune trace en clair ; publication, `--dry-run` et `--check` la déchiffrent (signatures validées par le code de `VerifyHmacSignature`) ; valeur altérée → avertissement en essai, refus en publication ; `ASTRAL_API_SECRET` l'emporte. Saisie masquée non jouée dans une vraie console |
| Dérivation du mot de passe FTP | ✅ identique au caractère près à `derive_password()` de Toolbox |
| **Compte FTP réel `sm_whmcs-deploy@`** + `--check` réel | ✅ 2026-12-08 — FTPS, certificat, envoi / renommage / relecture / suppression sur web17, compte confiné à `release/whmcs-smartermail` (racine : `dev/`, `stable/`). Un premier essai enraciné sur le sous-domaine a montré le piège : deploy refuse désormais une racine contenant `config.php` + `public/` (sauf `remote_path` en `release/…`) ou `d.php` (webroot, toujours) |
| **Première publication réelle** (`deploy.bat stable`) | ✅ 2026-12-09 — **SmarterMail 1.28.0** : `smartermail-1.28.0-php81.zip` (1 001 098 octets) dans `stable/`, non téléchargeable sans grant (`404`) ; release déclarée (`stable 1.28.0`, `released_at` 2026-12-09) ; tag annoté `v1.28.0` sur `9cee1e3` poussé avec `release/prod`. Confirmé par `--check` |
| Endpoint `POST /api/v1/admin/releases` | ⚠️ absent du dépôt `Activation-Server` de ce poste (en retard sur la production) : forme supposée d'après `package.ps1`. deploy fait un `GET` de contrôle avant de construire : `401`/`403` arrête tout ; une autre réponse (route de lecture absente) n'est qu'un avertissement. ✅ 2026-12-09 : clé dédiée `smartermail-deploy` (IP `104.254.180.19`) acceptée par la production, `GET /api/v1/admin/releases?product=whmcs-smartermail` → `200`. ✅ 2026-12-09 : le `POST` a déclaré 1.28.0 à la première publication (relu par le `GET` de `--check`) |
| Chaîne CDN (grant → fichier) | ✅ validée à la main : `200` / `403` falsifié / `404` absent |
| Bout-en-bout WHMCS (clé → badge → refus hors fenêtre) | ❌ pas fait |
| **Mise à jour en un clic** (1.29.0, `lib/SmarterMailUpdater.php` + onglet Licence) | ✅ 2026-12-10 sur banc : `tools/test_updater.php` (112 assertions, fausse racine, aucun réseau ; chaque refus et chaque panne d'écriture laissent la racine identique à l'octet près) ; fenêtre de confirmation et rechargement vérifiés dans un navigateur, mise à jour simulée. ✅ 2026-12-10 **en réel** sur le WHMCS de dev : 1.29.0 → 1.29.1 par le bouton, vrai `download-grant` + CDN, 11 fichiers écrits, rechargement confirmé, entrée au journal d'activité. ❌ Le refus « hors fenêtre » n'a pas été joué en réel |
| **Signature des archives** (1.31.0 : `build/signing.php`, `SmarterMailUpdater::verifySignedEntries`, `--init-signing`) | ✅ 2026-12-10 : `tools/test_updater.php` (155 assertions : non signée, clé inconnue, clé usurpée, fichier modifié / ajouté / retiré, manifeste réécrit, rejeu d'une autre version, autre produit, aucune clé épinglée — chaque refus laisse la racine intacte) ; 5 sabotages de la vérification, tous détectés ; `package.ps1 -SkipEncode` réel avec clé jetable (25 entrées signées, vérifiées par le code du module ; clé non épinglée → archive supprimée) ; contrôle de `test-encoded.php` joué avec un Loader simulé. ✅ **En réel** (2026-12-10, poste de déploiement) : `--init-signing` (clé `smartermail-a`, épinglée dans `v2.0.0`), 2.0.0 puis 2.0.1 construites encodées, signées et publiées. ✅ **Premier passage vérifié par signature** : WHMCS de dev 2.0.0 → 2.0.1 par le bouton, réussi (le code 2.0.0 refuse toute archive non signée par `smartermail-a`). ❌ Pas joué en réel : un refus de signature (archive altérée sur le CDN) — couvert seulement par le banc |
| Hook `AfterModuleRenew` en vrai WHMCS | ❌ pas fait |

**1.28.0 est publiée (2026-12-09).** Ce qui n'a pas encore tourné, c'est le
côté client : clé activée dans un vrai WHMCS, badge, téléchargement par un
grant réel (section 7). Avant chaque publication : `--dry-run`, toujours.

---

## 2. Pièges de l'environnement — tous rencontrés pour de vrai

**PHP : les dossiers s'appellent `C:\php\8.3`, `8.4`, `8.5`** (pas `84`), et
aucun ne charge de `php.ini`. `package.ps1` prend le plus récent pour le lint
(`-n`, sans extension). `tools/test_billing_forfaits.php` demande `mbstring` :
`-d extension=mbstring` avec `C:\php\8.4\php.exe`.

**Loaders ionCube** : téléchargés le 2026-12-08 dans `C:\php\ioncube-loaders\`
(un sous-dossier par paquet : VC16 x86, VC17 x86, VC17 x64, thread-safe). Les
`php.ini` ne sont pas modifiés : les tests chargent le Loader par
`-d zend_extension=<dll>`.

**Il n'existe pas de `ioncube_encoder.exe` sous Windows** : un exécutable par
langage (`ioncube_encoder81.exe`, …), et l'option `--php-target` n'existe pas.
L'ancien appel de `package.ps1` n'aurait jamais encodé quoi que ce soit.
Et `cmd /c` casse sur `Program Files (x86)` : d'où `build\Invoke-Native.ps1`.

**PowerShell `-File` avale les arguments `-` et `--…`** : un faux curl écrit en
PowerShell ne reçoit pas ses arguments. Le banc d'essai du transport utilise un
faux curl en PHP.

**`chcp 65001` met un BOM dans l'entrée standard des processus lancés** —
rencontré au premier `--check` réel : curl lisait `﻿user = …`, option
inconnue (code 2, connexion jamais tentée). .NET Framework écrit le préambule
de l'encodage console dès le lancement. `Invoke-Native` prête à la console un
UTF-8 sans BOM le temps du `Start()`. **Tester le transport via `deploy.bat`**
(qui fait le `chcp`), pas en appelant `deploy.ps1` directement.

**Les `.ps1` doivent être enregistrés en UTF-8 AVEC BOM.** Sans BOM, Windows
PowerShell 5.1 les lit en ANSI, les accents deviennent du charabia et le script
ne s'analyse même pas. Après toute écriture d'un `.ps1` :

```powershell
$s = [System.IO.File]::ReadAllText($p, [System.Text.Encoding]::UTF8)
[System.IO.File]::WriteAllText($p, $s, (New-Object System.Text.UTF8Encoding($true)))
```

**PowerShell 5.1** : pas de `&&`, pas de ternaire, pas de `??`.

**Splatting : table de hachage, jamais tableau.** Un tableau passe des
arguments **positionnels**. `@('-Channel', $c)` a fait recevoir la chaîne
`-Channel` au paramètre `$PhpTarget` (position 0 de `package.ps1`), produisant
`smartermail-1.28.0-php-Channel.zip`. Utiliser `@{ Channel = $c }`.

**Sortie d'erreur d'un `.exe`** : PowerShell l'emballe en `ErrorRecord`, et
avec `ErrorActionPreference='Stop'` une simple erreur de syntaxe PHP fait
remonter une trace illisible. Laisser `cmd` fusionner les flux :
`& cmd.exe /c "`"$php`" -l `"$f`" 2>&1"`.

**Archives ZIP** : `CreateFromDirectory` écrit des **antislashs** sous Windows.
Le client déballe sur un WHMCS **Linux** → un seul fichier nommé
`modules\servers\...` au lieu de l'arborescence. `package.ps1` construit donc
l'archive entrée par entrée et refuse tout antislash.

---

## 3. Infrastructure — l'état au 2026-12-08

Hôte cPanel (web17), accès SSH par clé ; les détails sont dans votre
`deploy.json` privé, pas ici.

**Serveur d'activation** — déployé ce jour : `app/Services/UpdateWindowService.php`
(nouveau) + `DownloadGrantController.php` + `HeartbeatController.php` + le seeder.
Sauvegardes dans `~/deploy-backups/<horodatage>/`. Toutes les migrations sont
passées. Le produit `whmcs-smartermail` existe, `trial_days = NULL`.

> ⚠️ **`trial_days` doit rester `NULL`.** Avec un essai, un enrôlement **sans
> clé** obtient un entitlement `trial`, que le `download-grant` accepte :
> n'importe qui repartait avec le zip. Pour un module à exécution perpétuelle,
> un essai n'expire jamais vraiment — c'est le produit, offert.
> Verrouillé par `DownloadWindowTest::test_keyless_enroll_grants_no_download`.

**CDN** — deux défauts corrigés ce jour, à ne pas réintroduire :

1. `files_root` pointait sur un chemin **inexistant** (`/home/` au lieu de
   `/home/astral360/`). `realpath()` renvoyait `false` → tout téléchargement
   échouait, grant parfait ou non. Sauvegarde : `config.php.avant-correctif-*`.
2. Le *Document Root* du sous-domaine pointait sur le dossier du domaine au
   lieu de son `public/`. Deux conséquences : `/d/<grant>` n'atteignait jamais
   `d.php`, et surtout **`release/` était téléchargeable publiquement**, sans
   aucun grant. Corrigé dans cPanel par le propriétaire.

**Contrôle de non-régression à repasser après toute intervention CDN :**

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://whmcs-smartermail.cdn.astral360.com/release/whmcs-smartermail/stable/
```

`404` attendu. Un `200` veut dire que le produit est en libre-service.

**Tester le CDN sans créer la moindre donnée** — `grant:make` forge un grant
signé sans licence ni clé :

```bash
cd ~/activation.astral360.com && php artisan grant:make whmcs-smartermail/stable/<fichier> --ip=<IP qui téléchargera>
```

Le grant est lié à l'IP ; le plus simple est de le forger pour l'hôte lui-même
et de faire le `curl` depuis l'hôte.

Le fichier de test `release/whmcs-smartermail/stable/test-plomberie.txt` a été
supprimé : au `--check` du 2026-12-09, `stable/` ne contient que l'archive 1.28.0.

---

## 4. Décisions déjà prises — ne pas les refaire

**Noms d'artefacts versionnés**, pas le `module.tar.gz` de WSA et Toolbox. Un
nom fixe est écrasé à chaque version : un client hors fenêtre, qui a droit à sa
dernière version couverte, n'aurait plus rien à télécharger. Le serveur impose
d'ailleurs que `file` contienne `version` (`file_version_mismatch`).

**Le module ne verrouille rien.** `lib/SmarterMailActivation.php` est un
afficheur : badge, « mise à jour disponible », tolérant à tout. Le verrou réel
est le `download-grant` — IonCube empêche de *lire* le code, pas de *corriger
un booléen*. Ne jamais ajouter de garde d'exécution côté module : l'exécution
est perpétuelle, c'est contractuel.

**L'empaquetage reste dans `package.ps1`.** `deploy.ps1` l'orchestre, ne le
réimplémente pas. Toolbox a 2 273 lignes de `deploy.php` qui refont ce travail ;
dupliquer les sept contrôles garantirait qu'un jour les deux divergent.

**Transport FTPS, compte dédié `sm_whmcs-deploy@astral360.com`** (décision du
propriétaire, 2026-12-08), mot de passe dérivé comme Toolbox et WSA. Remplace
SCP : la clé SSH ouvrait **tout le compte** d'hébergement, et elle n'existe
d'ailleurs pas sur ce poste. Répertoire du compte : le dossier des archives
seulement, jamais celui du sous-domaine (`config.php`, `d.php`). La
vérification par grant forgé (SSH) reste possible en option (`verify_ssh`).

**Bundle ionCube 8.1 + 8.2, génération legacy**, une seule archive
`-php81` pour PHP 8.1 à 8.5. Un encodage 8.1 seul ne tourne que sur 8.1.

**Clé API Admin dédiée, rangée chiffrée dans `deploy.json`** (décision du
propriétaire, 2026-12-09 : elle doit survivre aux redémarrages et aux
sessions). Clé propre au déploiement (IP de ce poste), pas `whmcs-prod`.
`--init-api` la vérifie puis l'écrit dans `activation.secret_enc`, chiffrée par
le secret de déploiement (PBKDF2 sel propre → AES-256-CBC + HMAC-SHA256) : un
seul secret à saisir par publication, comme avant, et rien d'utilisable sur
disque sans lui. Le secret ne s'écrit jamais en clair sur une ligne de commande
PowerShell (PSReadLine 2.0 de ce poste garde l'historique sur disque).

---

## 5. Questions ouvertes

1. **Loader minimal des clients** — la génération legacy (encodeur 14)
   demande un Loader récent ; le guide ionCube ne chiffre pas le minimum.
   Toolbox fait le même choix sur son parc. Si un acheteur sur un vieux Loader
   se plaint : `ioncube.generation = obsolete` (encodeur 13).
2. **Clé de test contre le serveur de production** — pour le bout-en-bout
   WHMCS il faut créer une clé dans la base de licences **de production**. Jamais
   autorisé explicitement. Demander avant.
3. **Dépôt `Activation-Server` entièrement non commité**, alors que son code
   **tourne déjà en production**. En cas de retour arrière, aucune référence git.
4. **Noms d'Astral chez l'acheteur** (un hébergeur concurrent) — la
   documentation n'est plus livrée (décision du propriétaire, 2026-12-09) :
   l'archive ne porte qu'un `README.md` (racine du dépôt) qui renvoie à
   `https://docs.astral360.com/whmcs-smartermail/` (en, fr) ; `documentation/`
   reste la source du site et figure dans `$MustNotShip`. Reste
   `_sm_defaultNameservers()`, qui propose les NS d'Astral par défaut dans
   l'onglet pré-sélectionné du guide DNS (code encodé, donc hors analyse).

---

## 6. Règles de travail du propriétaire

- **Il commite lui-même.** Ne jamais lancer `git add` / `git commit` de sa
  propre initiative — sauf demande explicite, ce qui est arrivé une fois.
- **Ne jamais pousser** sans demande explicite. Une publication réelle
  (`tools\deploy.bat stable` sans `--dry-run`) **pousse** la branche et le tag
  `v<version>` vers GitHub : c'est au propriétaire de la lancer. Les essais
  se font contre un dépôt nu local (clone `--bare`) et `--config` simulé.
- `activation.astral360.com` est **la production** (Toolbox et WSA en dépendent).
  Le WHMCS `whmcs.astralinternet.com` est en revanche une **licence de
  développement** malgré son nom d'hôte — WHMCS l'affiche lui-même.
- Un backup complet du compte existe : `backup-12.8.2026_15-13-49_astral360.tar.gz`.

---

## 7. Publier une version — l'ordre suivi pour 1.28.0

✅ Fait le 2026-12-09 pour **1.28.0**, dans cet ordre. Pour une version
suivante, seules les commandes du point 2 sont à refaire (après avoir monté
`MODVersion` et fusionné dans `release/prod`).

```powershell
# 1. une fois : deploy.json privé, puis le compte FTP
tools\deploy.bat --init        # affiche le mot de passe à saisir dans cPanel
tools\deploy.bat --check       # connexion FTPS + ce que voit le compte
tools\deploy.bat --init-api    # clé API dédiée (backend → Clés API), chiffrée dans deploy.json
# 2. publier ce qui est commité sur release/prod, depuis n'importe quelle branche
#    (le script bascule sur release/prod, tague v<version>, pousse, puis revient)
tools\deploy.bat stable --dry-run
tools\deploy.bat stable
tools\deploy.bat --check
```

**Prochaine étape (pas faite)** : activer une clé dans le WHMCS de dev,
lancer le cron quotidien et vérifier les trois états du badge — *à jour* →
*MAJ disponible* → *hors fenêtre* avec le refus `update_not_covered` — puis
télécharger l'archive par un grant réel. Le nom de fichier demandé au
`download-grant` est toujours `smartermail-<version>-php81.zip`, quelle que
soit la version PHP du serveur (une seule archive couvre PHP 8.1 à 8.5) :
ne jamais le dériver de `PHP_VERSION`.
