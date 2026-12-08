# Publication du module SmarterMail — `tools/deploy.bat`

Une commande : encoder, vérifier, téléverser, déclarer la version, contrôler
qu'elle se télécharge réellement.

```
tools\deploy.bat                    publie le canal stable
tools\deploy.bat dev                publie le canal dev
tools\deploy.bat stable --dry-run   tout sauf l'envoi et la déclaration
tools\deploy.bat --check            état en ligne (artefacts + versions déclarées)
tools\deploy.bat stable --force     autorise l'écrasement d'une archive déjà en ligne
```

Codes de sortie : `0` publié · `1` refus ou échec · `2` téléversé mais release
non déclarée (secret absent).

---

## Ce que fait la chaîne

```
build\package.ps1 ──► dist\smartermail-<version>-php<cible>.zip
       │               (encodage ionCube + 7 contrôles bloquants)
       ├──► scp ──────► <remote_root>/whmcs-smartermail/<canal>/
       │               puis comparaison sha256 des deux côtés
       ├──► POST /api/v1/admin/releases     la version devient officielle
       └──► grant forgé sur l'hôte ──► téléchargement réel ──► 200 + taille exacte
```

L'empaquetage n'est **pas** réimplémenté ici : `build\package.ps1` porte déjà la
liste blanche, le lint, l'analyse de fuites et la vérification de la signature
ionCube. Les dupliquer garantirait qu'un jour les deux divergent — et une
divergence sur ces contrôles, c'est soit du code client qui fuit, soit un module
amputé chez un acheteur.

---

## Mise en place (une seule fois)

### 1. Configuration, hors du dépôt

Copier `tools\deploy.example.json` vers le dossier **voisin** du dépôt :

```
C:\GitHub\WHMCS-SmarterMail-Server-Module-private\deploy.json
```

Il n'a rien à faire dans le dépôt : il désigne une clé SSH et l'encodeur.
Un autre emplacement se passe avec `--config <chemin>`.

### 2. Accès SSH

`ssh` et `scp` du client OpenSSH de Windows suffisent (déjà présents ;
sinon *Paramètres → Applications → Fonctionnalités facultatives*).

> ⚠️ La clé indiquée dans `ssh.key` ouvre **tout le compte d'hébergement** —
> courriels et autres domaines compris, pas seulement le CDN. Pour une machine
> de publication, préférez un compte dédié dont la racine est le dossier du CDN,
> comme le fait Toolbox avec son compte FTP `toolbox-deploy@`.

### 3. Encodeur ionCube

`ioncube.encoder` doit pointer sur `ioncube_encoder.exe`. **Laissé vide, deploy
refuse de publier** : `package.ps1` produirait une archive `-SOURCE` contenant
le code en clair, et la publier reviendrait à donner le produit.

### 4. Secret de l'API Admin

Jamais sur disque. Dans la session, avant de publier :

```powershell
$env:ASTRAL_API_SECRET = '<secret HMAC>'
```

Sans lui, l'archive est téléversée mais la version n'est pas déclarée — donc
invisible des modules installés. Le script le dit et sort en code `2`.

---

## Ce que deploy **refuse**

| Refus | Pourquoi |
|---|---|
| Archive `-SOURCE` | elle contient le code en clair |
| Canal publié depuis la mauvaise branche | `stable` ← `release/prod`, `dev` ← `release/dev` |
| Dépôt sale | un artefact publié depuis du non-commité est introuvable ensuite |
| Commit sans tag `v<version>` | voir ci-dessous |
| Archive du même nom déjà en ligne | un artefact publié ne doit pas changer sous les clients qui l'ont déjà (`--force` pour outrepasser) |
| Empreintes sha256 différentes après transfert | un transfert tronqué donnerait une archive corrompue à des clients payants |

### Pourquoi le tag est exigé

Le serveur d'activation enregistre `version` + `released_at`. Un client dont la
fenêtre de mises à jour s'est arrêtée avant une version donnée a droit à la
**précédente** — et peut la réclamer des mois plus tard, après une purge du CDN
ou pour une autre cible PHP. Sans tag, `release/prod` aura avancé et plus
personne ne saura quelle source a produit cet artefact.

```powershell
git tag -a v1.28.0 -m "SmarterMail 1.28.0"
```

`git.require_tag: false` désactive le contrôle, au prix de cette traçabilité.

---

## Nommage des artefacts — ne pas copier WSA

WSA et Toolbox publient des noms **fixes** (`module.tar.gz`), écrasés à chaque
version. Ce modèle **casserait** SmarterMail : la fenêtre de mises à jour promet
à un client hors support qu'il garde l'accès à sa dernière version couverte,
mais si le fichier a été écrasé, il n'y a plus rien à lui servir.

D'où `smartermail-<version>-php<cible>.zip`, que `package.ps1` produit et que le
`download-grant` impose (`file_version_mismatch` sinon). **Les anciennes
versions restent en place** : c'est ce qui donne un sens à la fenêtre.

---

## Première publication, dans cet ordre

```powershell
git checkout release/prod
git tag -a v1.28.0 -m "SmarterMail 1.28.0"
tools\deploy.bat stable --dry-run      # valide tout sans rien publier
$env:ASTRAL_API_SECRET = '<secret>'
tools\deploy.bat stable
tools\deploy.bat --check               # confirme ce qui est en ligne
```

---

## Dépannage

**`401` à la déclaration de la release** — secret, `key_id`, horloge (fenêtre
±300 s) ou IP hors allowlist de la clé API.

**Le CDN répond `404` avec un grant valide** — le fichier n'est pas sous
`files_root/<produit>/<canal>/`. Vérifier `files_root` dans le `config.php` du
CDN : il doit être un chemin **absolu existant** (`realpath` y échoue
silencieusement sinon).

**Le CDN répond `403`** — signature, expiration (TTL 120 s) ou IP : le grant est
lié à l'IP qui télécharge.

**Tout `/d/...` répond `404` en HTML Apache** — le *Document Root* du
sous-domaine ne pointe pas sur son dossier `public/`. Conséquence plus grave que
le 404 : l'arborescence `release/` devient alors téléchargeable publiquement,
sans aucun grant.
