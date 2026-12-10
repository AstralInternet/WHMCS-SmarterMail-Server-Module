# Publication du module SmarterMail — `tools/deploy.bat`

Une commande : encoder, prouver que l'archive se charge, taguer et pousser
`v<version>`, téléverser par FTPS, déclarer la version.

```
tools\deploy.bat --init               une fois : sel + mot de passe du compte FTP
tools\deploy.bat --init-api           une fois : clé API Admin, vérifiée puis chiffrée
tools\deploy.bat --init-signing       une fois : clé de signature des archives, chiffrée + épinglée
tools\deploy.bat --check              connexion FTPS + sonde d'écriture + état en ligne
tools\deploy.bat stable --offline     encodage + tous les contrôles, sans réseau
tools\deploy.bat stable --dry-run     idem + connexion FTPS testée, sans rien envoyer
tools\deploy.bat                      publie le canal stable
tools\deploy.bat dev                  publie le canal dev
tools\deploy.bat stable --force       autorise l'écrasement d'une archive déjà en ligne
```

Codes de sortie : `0` publié · `1` refus ou échec.

**Depuis n'importe quelle branche.** Lancé depuis `main`, deploy extrait la
branche du canal (`stable` ← `release/prod`, `dev` ← `release/dev`), relance le
`deploy.ps1` **de cette branche** — l'outil et ce qu'il publie viennent du même
commit — puis revient sur `main`, que la publication réussisse ou non. Il
refuse de basculer avec des modifications non commitées, et signale les commits
de `main` absents de `release/prod` : **ils ne partent pas** tant qu'ils n'y
sont pas fusionnés. `git.auto_switch: false` rétablit le refus simple.

**Toujours la dernière version de GitHub.** Avant tout le reste, deploy fait un
`git fetch` puis une **avance rapide** de la branche du canal : ce qui est
construit, et comparé à ce qui est déjà en ligne, est ce qui est sur GitHub —
même si un autre poste a poussé entre-temps. Jamais de fusion : si ce poste et
GitHub ont divergé, deploy refuse et vous laisse réconcilier. La branche de
départ (`main`) n'est pas touchée. `--offline` ne consulte pas GitHub ;
`git.auto_pull: false` désactive la mise à jour, et un poste en retard est alors
refusé en publication réelle.

---

## Ce que fait la chaîne

```
git fetch ───────► branche du canal avancée sur GitHub (avance rapide seulement)
secret ──PBKDF2──► mot de passe FTP ──► connexion FTPS testée EN PREMIER
                                         (une faute de frappe coûte 1 s, pas un encodage)
contrôles git ───► branche du canal, dépôt propre, tag v<version> libre, GitHub
API Admin ───────► clé déchiffrée, signature acceptée (GET, lecture)
archive déjà en ligne ? ──► refus immédiat, avant tout encodage
clé de signature ─► déchiffrée en mémoire, épinglée dans le module construit ET
                    dans la release précédente (sinon le parc refuserait)
build\package.ps1 ──► dist\smartermail-<version>-php81.zip
       │               liste blanche, lint, fuites, encodage ionCube en BUNDLE
       │               8.1 + 8.2, version lisible, manifest.json + .sig SIGNÉS
       │               (RSA-SHA256), archive vérifiée par le code du module,
       │               puis extraite et CHARGÉE sous chaque PHP + Loader
       │               (signature revérifiée par le module ENCODÉ)
       ├──► git tag -a v<version>  +  git push --atomic <branche> v<version>
       │               push impossible : PAUSE, le temps de pousser à la main
       ├──► FTPS ─────► <compte FTP>/<canal>/<archive>.part
       │               relue, sha256 comparé, puis renommée à son vrai nom
       ├──► POST /api/v1/admin/releases     la version devient officielle (HMAC)
       └──► sonde publique : l'archive ne doit PAS être téléchargeable sans grant
```

L'empaquetage n'est **pas** réimplémenté ici : `build\package.ps1` porte la
liste blanche et tous les contrôles. Les dupliquer garantirait qu'un jour les
deux divergent — et une divergence sur ces contrôles, c'est soit du code client
qui fuit, soit un module amputé chez un acheteur.

---

## ionCube — ce qu'il faut savoir

**Un encodage 8.1 ne tourne QUE sur PHP 8.1** (guide de l'encodeur 15, §2.1).
Un encodage 8.2 tourne sur 8.2 et plus. Chaque fichier encodé porte donc un
**bundle 8.1 + 8.2** : une seule archive pour PHP 8.1 à 8.5. Vérifié sous
Loader 15.5 ; la contre-épreuve (encodage 8.1 seul sur PHP 8.4) est refusée par
le Loader : *« Only files produced by either the PHP 8.2 or 8.3 or 8.4 ionCube
Encoders can run on PHP 8.4 or 8.5 »*. Le suffixe `-php81` du nom de l'archive
désigne la version **minimale**.

**Génération `legacy`** (encodeur 14), comme Toolbox : lisible par des Loaders
moins récents que la génération courante. `ioncube.generation` permet `current`
ou `obsolete`.

**La version reste lisible dans le fichier encodé.** Le cron (`DailyCronJob`) et
l'addon lisent `MODVersion` dans le *source* de `smartermail.php`
(`SmarterMailActivation::versionFromSource`) parce que le module n'y est pas
chargé. Encodé, ce source n'existe plus : la version aurait été lue `0.0.0`, et
le module aurait annoncé une mise à jour en permanence, chez tous les clients.
`package.ps1` écrit donc `'MODVersion' => '<version>'` dans l'en-tête ionCube
(en clair) et **vérifie** sur le fichier produit que l'expression régulière du
module l'y retrouve.

**Le chargement réel est prouvé** : `ioncube.runtime_tests` liste des couples
`php.exe` + Loader ; l'archive extraite y est chargée par
`build\test-encoded.php` (module, 6 `lib/`, hooks, addon, provider de métriques
par namespace). Une archive qui ne se charge pas est supprimée. Loaders Windows :
<https://www.ioncube.com/loaders.php> — prendre la DLL *thread-safe* de la
compilation de PHP (VC16/VC17, x86/x64 : `php -v` l'indique).

**L'encodeur n'est pas déterministe** : deux constructions du même commit
donnent deux sha256 différents. Le tag fige le *source*, pas les octets.

---

## Mise en place (une seule fois)

### 1. Configuration, hors du dépôt

Copier `tools\deploy.example.json` vers le dossier **voisin** du dépôt :

```
C:\GitHub\WHMCS-SmarterMail-Server-Module-private\deploy.json
```

Un autre emplacement se passe avec `--config <chemin>`.

### 2. Compte FTP dédié

Dans cPanel (web17, compte `astral360`) → **Comptes FTP** :

| Champ | Valeur |
|---|---|
| Identifiant | `sm_whmcs-deploy` @ `astral360.com` |
| Répertoire | `whmcs-smartermail.cdn.astral360.com/release/whmcs-smartermail` |
| Mot de passe | celui qu'affiche `tools\deploy.bat --init` |
| Quota | illimité |

**Le répertoire compte.** Pas le dossier du sous-domaine : il contient
`config.php` et `d.php` du CDN, et un compte qui peut les réécrire peut ouvrir
le produit à tout le monde. Confiné aux archives, un mot de passe volé ne permet
que d'y déposer des fichiers — qu'aucun client ne recevra sans une release
déclarée par l'API Admin. (Si le compte a malgré tout pour racine le dossier du
sous-domaine : `ftp.remote_path` = `release/{product}/{channel}`.)

`tools\deploy.bat --init` demande un **secret** (deux fois, masqué), crée le sel
dans `deploy.json` et affiche le mot de passe à saisir dans cPanel. Le secret
n'est stocké nulle part : il est redemandé à chaque publication (ou lu dans
`SMARTERMAIL_DEPLOY_SECRET`), et le mot de passe en est redérivé — la méthode de
Toolbox et de WSA, dérivation identique.

> ⚠️ **cPHulk.** Chaque essai avec un mauvais secret est un échec de connexion
> FTP sur web17. Plusieurs d'affilée peuvent faire bloquer l'IP du poste de
> build. Au premier `code 67`, vérifier le secret avant de relancer.

Puis `tools\deploy.bat --check` : il liste la racine du compte, puis fait sur
un fichier jetable **exactement** les opérations d'une publication (envoi sous
`.part`, renommage, relecture, suppression) dans le dossier du canal — qu'il
crée au besoin — et liste chaque canal. Rien n'est publié ni déclaré.

### 3. Encodeur ionCube

`ioncube.encoder` désigne le **dossier** d'installation
(`C:\Program Files (x86)\ionCube PHP Encoder 15.0.1`). Laissé vide, deploy
refuse de publier : `package.ps1` produirait une archive `-SOURCE` contenant le
code en clair.

### 4. Clé de l'API Admin

Pourquoi SmarterMail en a besoin, et pas WSA ni Toolbox : eux annoncent une
version par un `manifest.json` signé déposé sur le CDN ; SmarterMail l'annonce
au **serveur d'activation**, qui décide quelle licence a droit à quelle version
(fenêtre de mises à jour) et signe les grants de téléchargement. Une archive
téléversée mais non déclarée n'est vue par aucun module.

1. Dans le backend d'activation (`/gestion` → **Clés API**), créer une clé
   **dédiée** au déploiement — pas `whmcs-prod`, celle du serveur WHMCS :
   `key_id` (ex. `smartermail-deploy`), libellé, et l'**IP publique de ce
   poste** dans l'allowlist (vide = tout refusé). Le secret `sk_…` s'affiche
   **une seule fois** : le garder dans le gestionnaire de mots de passe.
2. Mettre ce `key_id` dans `activation.key_id` de `deploy.json`.
3. Une seule fois :

   ```powershell
   tools\deploy.bat --init-api
   ```

   Il demande le secret de déploiement (validé par la connexion FTPS), puis le
   secret `sk_…` (saisie masquée : clic droit pour coller), **vérifie la clé
   auprès du serveur** (`GET` en lecture seule — un `401`/`403` n'enregistre
   rien), et l'écrit dans `activation.secret_enc`, **chiffrée** par le secret
   de déploiement (PBKDF2-SHA256 avec son propre sel, AES-256-CBC + HMAC-SHA256).

Elle survit ainsi aux redémarrages et aux sessions, sans rien de plus à saisir :
chaque publication la déchiffre avec le secret de déploiement déjà demandé pour
le FTP. `deploy.json` volé, dossier `-private` copié ou sauvegarde égarée ne
livrent rien sans ce secret, stocké nulle part. Si le secret de déploiement
change (`--init --force`), refaire `--init-api`.

La variable `ASTRAL_API_SECRET`, si elle est définie, l'emporte sur la clé
enregistrée (essayer une clé de remplacement, CI). Ne jamais l'écrire en clair
sur une ligne de commande PowerShell : PSReadLine 2.0 l'enregistrerait dans
`%APPDATA%\Microsoft\Windows\PowerShell\PSReadLine\ConsoleHost_history.txt`.

Sans clé utilisable, la publication est refusée **avant** de construire, taguer, pousser
ou téléverser : une version taguée et en ligne mais non déclarée serait
invisible des modules installés. Le script vérifie aussi, en lecture seule
(`GET /api/v1/admin/releases`), que la signature est acceptée : un `401`/`403`
arrête tout au même endroit. La signature est calculée par `deploy.ps1`
lui-même (même chaîne que `VerifyHmacSignature` : horodatage, méthode, chemin,
sha256 du corps).

### 5. Clé de signature des archives

Même modèle que Toolbox et WSA : l'archive porte à sa racine un `manifest.json`
(produit, version, `key_id`, sha256 de **chaque** fichier) et sa signature
RSA-SHA256 `manifest.json.sig`. Le module installé (1.31.0 et plus) refuse,
**avant d'écrire quoi que ce soit**, toute archive non signée, signée par une
clé qu'il ne connaît pas, ou dont un seul fichier diffère, manque ou s'ajoute.

Ce que ça ferme : HTTPS protège le **transport**, pas la **source**. Sans
signature, quiconque peut écrire sur le CDN (ce compte FTP, le cPanel de web17)
ou contrôle le serveur d'activation pourrait faire installer n'importe quel zip
bien formé à tout le parc.

Une seule fois, **sur le poste de déploiement** :

```powershell
tools\deploy.bat --init-signing
```

Il demande le secret de déploiement (validé par la connexion FTPS), génère une
paire RSA-2048 et :

- écrit la clé **privée** dans `deploy.json` (`signing.key_enc`), **chiffrée**
  par le secret de déploiement — même schéma que la clé API, usage séparé. Elle
  n'existe nulle part ailleurs : ni dans le dépôt, ni en clair sur le disque ;
- **épingle la clé publique** dans
  `modules\servers\smartermail\lib\SmarterMailUpdater.php` (`SIGNING_KEYS`,
  entre les marqueurs `@signing-keys`) — **à commiter**.

Rejouable sans risque : une clé déjà enregistrée n'est jamais remplacée, sa clé
publique est seulement réépinglée. **`deploy.json` est la seule copie de la clé
privée** : le sauvegarder (inutilisable sans le secret de déploiement).

À chaque publication, la clé est déchiffrée **en mémoire** et passée à
`build\signing.php` par l'entrée standard — jamais sur une ligne de commande,
jamais sur le disque. `build\signing.php verify` contrôle ensuite l'archive avec
`SmarterMailUpdater::readArchive()`, le code même du module : ce que le build
accepte, le parc l'accepte.

**La première mise à jour vérifiée** part d'une version qui contient la clé :
les installations vérifient avec les clés de **leur** version. Le passage
1.30.x → 1.31.0 n'est donc pas encore vérifié ; tous les suivants le sont.

**Rotation (à la main, rare)** : une installation en version N vérifie
l'archive N+1 avec les clés de N. Il faut donc épingler la nouvelle clé dans une
version N **signée encore par l'ancienne**, puis signer N+1 avec la nouvelle.
deploy refuse de publier une archive signée par une clé que la release
précédente ne connaît pas — c'est ce contrôle qui empêche de se tromper.

---

## Ce que deploy **refuse**

| Refus | Pourquoi |
|---|---|
| Archive `-SOURCE` | elle contient le code en clair |
| Changer de branche avec des modifications non commitées | elles suivraient, ou bloqueraient l'extraction |
| Canal publié depuis la mauvaise branche (seulement avec `git.auto_switch: false`) | `stable` ← `release/prod`, `dev` ← `release/dev` |
| Dépôt sale | un artefact publié depuis du non-commité est introuvable ensuite |
| Tag `v<version>` déjà posé sur un **autre** commit (ici ou sur GitHub) | cette version existe déjà : augmenter `MODVersion` |
| Branche du canal et GitHub **divergents** (commits propres de chaque côté) | deploy n'avance que par avance rapide, il ne fusionne jamais à votre place : réconcilier (`git pull`) — vérifié avant de construire |
| Poste **en retard** sur GitHub (seulement avec `git.auto_pull: false`) | la version construite serait périmée — vérifié avant de construire |
| Téléversement avant que commit **et** tag soient sur GitHub | la traçabilité ne doit pas dépendre du disque de ce poste |
| Aucune clé API utilisable (ni `secret_enc`, ni `ASTRAL_API_SECRET`), clé indéchiffrable, ou signature refusée | la version serait en ligne mais jamais déclarée |
| Archive qui ne se charge pas sous un Loader configuré | elle casserait chez le client |
| Aucune clé de signature (`signing.key_enc`), clé indéchiffrable, ou non épinglée dans le module construit | archive non signée ou signée par une clé inconnue : refusée par tout le parc |
| Clé de signature inconnue de la **release précédente** (plus haut tag `v*` inférieur) | les installations existantes refuseraient la mise à jour — voir la rotation |
| Archive que le module refuserait (`build\signing.php verify`) | supprimée avant tout téléversement |
| Archive du même nom déjà en ligne | un artefact publié ne doit pas changer sous les clients qui l'ont déjà (`--force` pour outrepasser) |
| Relecture FTPS différente de l'original | la copie distante est supprimée ; une archive tronquée n'est jamais renommée à son nom officiel |
| Archive téléchargeable publiquement | sortie en code `1` : le Document Root du CDN est à corriger |

### Pourquoi le tag est exigé

Le serveur d'activation enregistre `version` + `released_at`. Un client dont la
fenêtre de mises à jour s'est arrêtée avant une version donnée a droit à la
**précédente** — et peut la réclamer des mois plus tard, après une purge du CDN.
Sans tag, `release/prod` aura avancé et plus personne ne saura quelle source a
produit cet artefact.

### Tag et push : automatiques

Le script **ne commite rien** : il publie ce qui est commité. Le reste, il le
fait lui-même, dans cet ordre :

1. **Avant de construire**, il vérifie que `v<version>` n'existe nulle part sur
   un autre commit, et que la branche distante n'a pas de commits absents du
   poste (sinon le push échouerait après l'encodage).
2. **Après une construction réussie**, il crée le tag annoté
   `v<version>` (« SmarterMail <version> ») sur le commit construit. Une
   construction qui échoue ne laisse donc aucun tag d'une version jamais publiée.
3. Il pousse **branche et tag ensemble** (`git push --atomic`) : jamais l'un
   sans l'autre.
4. **Il ne téléverse rien** tant que commit et tag ne sont pas vus sur GitHub.

Si le push échoue (identifiants, branche protégée, réseau), le script **fait une
pause** et affiche la commande à lancer dans un autre terminal :

```
  En attente du push — manque sur origin : release/prod, v1.28.0
    git push origin release/prod v1.28.0
  Entrée : vérifier de nouveau  ·  A : abandonner
```

Entrée revérifie GitHub et reprend la publication ; `A` abandonne sans rien
téléverser. Un commit fait pendant la pause est détecté : l'archive construite
ne lui correspondrait plus, le script s'arrête. Sans console (entrée
redirigée), il s'arrête au lieu d'attendre. Dans tous les cas, **relancer
reprend** : un tag local déjà posé sur ce commit est réutilisé, et un tag poussé
depuis un autre poste est récupéré plutôt que recréé.

`--dry-run` annonce le tag et le push qu'il ferait, sans les faire.

| Clé (`git`) | Défaut | Effet |
|---|---|---|
| `auto_pull` | `true` | `git fetch` puis avance rapide de la branche du canal, avant tout. Divergence : refus. `false` : poste en retard refusé en publication réelle |
| `auto_switch` | `true` | extrait la branche du canal, puis revient sur la branche de départ. `false` : refus si l'on n'y est pas |
| `auto_tag` | `true` | crée `v<version>` après la construction. `false` : le tag doit exister (`require_tag`) |
| `auto_push` | `true` | pousse branche + tag. `false` : la pause attend un push manuel |
| `require_tag` / `require_pushed` | `true` | à `false` **avec** `auto_*` à `false` : contrôles désactivés, au prix de la traçabilité |

---

## Nommage des artefacts — ne pas copier WSA

WSA et Toolbox publient des noms **fixes** (`module.tar.gz`), écrasés à chaque
version. Ce modèle **casserait** SmarterMail : la fenêtre de mises à jour promet
à un client hors support qu'il garde l'accès à sa dernière version couverte,
mais si le fichier a été écrasé, il n'y a plus rien à lui servir.

D'où `smartermail-<version>-php81.zip`, que `package.ps1` produit et que le
`download-grant` impose (`file_version_mismatch` sinon). **Les anciennes
versions restent en place** : c'est ce qui donne un sens à la fenêtre.

---

## Première publication, dans cet ordre

```powershell
# release/prod contient ce qu'il faut publier, tout est commité ;
# lancé depuis main, deploy bascule sur release/prod et revient ensuite
tools\deploy.bat --init-api            # une fois : clé API (key_id dans deploy.json)
tools\deploy.bat --init-signing        # une fois : clé de signature, puis commiter SmarterMailUpdater.php
tools\deploy.bat stable --dry-run      # tout valider : FTPS, API, git, encodage, signature
tools\deploy.bat stable                # tag + push + téléversement + déclaration
tools\deploy.bat --check               # confirme ce qui est en ligne
```

---

## Dépannage

**`curl code 67`** — identifiants refusés : secret mal saisi, ou mot de passe du
compte FTP différent de celui affiché par `--init`. Attention à cPHulk.

**`curl code 60`** — certificat refusé : `ftp.host` doit être le nom couvert par
le certificat du serveur FTP (`web17.astralinternet.com`).

**`curl code 9`** — dossier refusé : vérifier le répertoire du compte FTP et
`ftp.remote_path` (`--check` montre ce que voit le compte).

**`401` à la déclaration de la release** — secret, `key_id`, horloge (fenêtre
±300 s) ou IP hors allowlist de la clé API. Normalement attrapé avant de
construire (GET de contrôle) ; si le POST seul échoue, l'archive est en ligne
mais non déclarée : corriger, puis `tools\deploy.bat stable --force` (tag et
push déjà faits, la relance les reconnaît).

**« activation.secret_enc ne se déchiffre pas »** — la clé a été enregistrée
avec un autre secret de déploiement (changé depuis par `--init --force`), ou la
valeur a été modifiée : `tools\deploy.bat --init-api` avec le secret `sk_…` du
gestionnaire de mots de passe (perdu : révoquer la clé dans le backend et en
créer une autre).

**`403 ip_not_allowed`** — le serveur d'activation voit une autre IP que celle
de l'allowlist de la clé ; le journal Laravel du serveur indique laquelle.

**« Le tag v… existe déjà … sur ce poste »** — reste d'un essai abandonné avant
le push, sur un commit depuis modifié. Jamais publié : `git tag -d v<version>`.
Sinon, augmenter `MODVersion`.

**« release/prod et origin/release/prod ont divergé »** — un commit fait sur ce
poste directement dans `release/prod` alors qu'un autre a été poussé sur GitHub.
deploy ne choisit pas : `git checkout release/prod`, `git pull origin release/prod`
(résoudre s'il y a conflit), puis relancer.

**« … de retard sur origin, et des modifications non commitées empêchent de la
mettre à jour »** — vous êtes sur la branche du canal avec des fichiers
modifiés : les commiter ou les ranger (`git stash`), puis relancer.

**Le push échoue à chaque fois** — vérifier que `git push` fonctionne dans un
terminal (le gestionnaire d'identifiants de Windows peut demander de se
reconnecter à GitHub) ; le script, lui, ne pose jamais de question de mot de
passe dans sa console.

**Le CDN répond `404` avec un grant valide** — le fichier n'est pas sous
`files_root/<produit>/<canal>/`. Vérifier `files_root` dans le `config.php` du
CDN : il doit être un chemin **absolu existant** (`realpath` y échoue
silencieusement sinon).

**Le CDN répond `403`** — signature, expiration (TTL 120 s) ou IP : le grant est
lié à l'IP qui télécharge.

**La sonde publique répond `200`** — le *Document Root* du sous-domaine ne
pointe pas sur son dossier `public/` : l'arborescence `release/` est
téléchargeable sans aucun grant. À corriger dans cPanel immédiatement.
