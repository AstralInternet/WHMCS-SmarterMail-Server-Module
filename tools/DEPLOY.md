# Publication du module SmarterMail — `tools/deploy.bat`

Une commande : encoder, prouver que l'archive se charge, téléverser par FTPS,
déclarer la version.

```
tools\deploy.bat --init               une fois : sel + mot de passe du compte FTP
tools\deploy.bat --check              connexion FTPS + sonde d'écriture + état en ligne
tools\deploy.bat stable --offline     encodage + tous les contrôles, sans réseau
tools\deploy.bat stable --dry-run     idem + connexion FTPS testée, sans rien envoyer
tools\deploy.bat                      publie le canal stable
tools\deploy.bat dev                  publie le canal dev
tools\deploy.bat stable --force       autorise l'écrasement d'une archive déjà en ligne
```

Codes de sortie : `0` publié · `1` refus ou échec · `2` téléversé mais release
non déclarée (secret API absent).

---

## Ce que fait la chaîne

```
secret ──PBKDF2──► mot de passe FTP ──► connexion FTPS testée EN PREMIER
                                         (une faute de frappe coûte 1 s, pas un encodage)
build\package.ps1 ──► dist\smartermail-<version>-php81.zip
       │               liste blanche, lint, fuites, encodage ionCube en BUNDLE
       │               8.1 + 8.2, version lisible, puis l'archive extraite est
       │               CHARGÉE sous chaque PHP + Loader configuré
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

### 4. Secret de l'API Admin

Jamais sur disque. Dans la session, avant de publier :

```powershell
$env:ASTRAL_API_SECRET = '<secret HMAC>'
```

Sans lui, l'archive est téléversée mais la version n'est pas déclarée — donc
invisible des modules installés. Le script le dit et sort en code `2`. La
signature est calculée par `deploy.ps1` lui-même (même chaîne que
`VerifyHmacSignature` : horodatage, méthode, chemin, sha256 du corps).

---

## Ce que deploy **refuse**

| Refus | Pourquoi |
|---|---|
| Archive `-SOURCE` | elle contient le code en clair |
| Canal publié depuis la mauvaise branche | `stable` ← `release/prod`, `dev` ← `release/dev` |
| Dépôt sale | un artefact publié depuis du non-commité est introuvable ensuite |
| Commit sans tag `v<version>` | voir ci-dessous |
| Commit ou tag non poussé | la traçabilité ne doit pas dépendre du disque de ce poste |
| Archive qui ne se charge pas sous un Loader configuré | elle casserait chez le client |
| Archive du même nom déjà en ligne | un artefact publié ne doit pas changer sous les clients qui l'ont déjà (`--force` pour outrepasser) |
| Relecture FTPS différente de l'original | la copie distante est supprimée ; une archive tronquée n'est jamais renommée à son nom officiel |
| Archive téléchargeable publiquement | sortie en code `1` : le Document Root du CDN est à corriger |

### Pourquoi le tag est exigé

Le serveur d'activation enregistre `version` + `released_at`. Un client dont la
fenêtre de mises à jour s'est arrêtée avant une version donnée a droit à la
**précédente** — et peut la réclamer des mois plus tard, après une purge du CDN.
Sans tag, `release/prod` aura avancé et plus personne ne saura quelle source a
produit cet artefact.

`git.require_tag: false` / `git.require_pushed: false` désactivent ces
contrôles, au prix de cette traçabilité.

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
# les modifications de tools\ et build\ commitées, release/prod à jour et poussée
git checkout release/prod
git tag -a v1.28.0 -m "SmarterMail 1.28.0"
git push origin release/prod v1.28.0
tools\deploy.bat stable --dry-run      # tout valider, connexion FTPS comprise
$env:ASTRAL_API_SECRET = '<secret>'
tools\deploy.bat stable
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
±300 s) ou IP hors allowlist de la clé API.

**Le CDN répond `404` avec un grant valide** — le fichier n'est pas sous
`files_root/<produit>/<canal>/`. Vérifier `files_root` dans le `config.php` du
CDN : il doit être un chemin **absolu existant** (`realpath` y échoue
silencieusement sinon).

**Le CDN répond `403`** — signature, expiration (TTL 120 s) ou IP : le grant est
lié à l'IP qui télécharge.

**La sonde publique répond `200`** — le *Document Root* du sous-domaine ne
pointe pas sur son dossier `public/` : l'arborescence `release/` est
téléchargeable sans aucun grant. À corriger dans cPanel immédiatement.
