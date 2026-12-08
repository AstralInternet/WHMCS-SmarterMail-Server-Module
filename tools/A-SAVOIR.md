# À savoir — finalisation et test de `tools/deploy.bat`

> Note de passation, écrite le 2026-12-08 à la fin d'une session.
> Destinataire : la prochaine session (Claude ou humain) qui reprendra le
> déploiement. Ce fichier est dans `tools/`, donc **jamais livré au client** :
> `build/package.ps1` exclut tout le dossier (`$MustNotShip`).

---

## 1. Ce qui est fait, ce qui ne l'est pas

| | État |
|---|---|
| `package.ps1` — empaquetage + 7 contrôles | ✅ testé, chaque refus déclenché |
| `deploy.ps1` / `deploy.bat` — gardes et `--dry-run` | ✅ testés |
| **L'encodage ionCube lui-même** | ❌ **jamais exécuté** |
| Téléversement réel + déclaration de release via `deploy.bat` | ❌ jamais fait (seulement en `--dry-run`) |
| Chaîne CDN (grant → fichier) | ✅ validée à la main : `200` / `403` falsifié / `404` absent |
| `--check` | ⚠️ non exercé (demande `admin-api.ps1` + `ASTRAL_API_SECRET`) |
| Bout-en-bout WHMCS (clé → badge → refus hors fenêtre) | ❌ pas fait |
| Hook `AfterModuleRenew` en vrai WHMCS | ❌ pas fait |

**Le premier vrai `deploy.bat stable` n'a jamais tourné.** Faire un `--dry-run`
avant, toujours.

---

## 2. Pièges de l'environnement — tous rencontrés pour de vrai

**PHP : utiliser `C:\php\84\php.exe`.** Les installations `83` et `85` n'ont
pas `mbstring` ; `tools/test_billing_forfaits.php` y meurt sur `mb_substr()`.
Ce n'est pas une régression du code.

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

**Reste un fichier de test** : `release/whmcs-smartermail/stable/test-plomberie.txt`.
À supprimer avant la mise en service.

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

**Transport SCP.** Fonctionne, éprouvé. Mais la clé ouvre **tout le compte**
d'hébergement, pas seulement le CDN — un compte dédié confiné au dossier du
CDN (comme `toolbox-deploy@` pour Toolbox) serait plus sain pour une machine
de publication. Compromis assumé, pas un oubli.

---

## 5. Questions ouvertes

1. **Chemin de `ioncube_encoder.exe`** — toujours pas fourni. Tant que
   `ioncube.encoder` est vide, `deploy` refuse de publier. Le
   `deploy.example.json` de Toolbox référence un export `.iep`, donc l'encodeur
   existe quelque part sur le poste de build.
2. **Clé de test contre le serveur de production** — pour le bout-en-bout
   WHMCS il faut créer une clé dans la base de licences **de production**. Jamais
   autorisé explicitement. Demander avant.
3. **Dépôt `Activation-Server` entièrement non commité**, alors que son code
   **tourne déjà en production**. En cas de retour arrière, aucune référence git.
4. **Documentation client** — `documentation/*.md` cite `astralinternet.com` et
   `dmarc-reports@astralinternet.com` en exemples ; `_sm_defaultNameservers()`
   propose les NS d'Astral par défaut. L'acheteur est un hébergeur concurrent.
   Signalé par l'analyse de fuites de `package.ps1` (avertissement, pas erreur).

---

## 6. Règles de travail du propriétaire

- **Il commite lui-même.** Ne jamais lancer `git add` / `git commit` de sa
  propre initiative — sauf demande explicite, ce qui est arrivé une fois.
- **Ne jamais pousser** sans demande explicite.
- `activation.astral360.com` est **la production** (Toolbox et WSA en dépendent).
  Le WHMCS `whmcs.astralinternet.com` est en revanche une **licence de
  développement** malgré son nom d'hôte — WHMCS l'affiche lui-même.
- Un backup complet du compte existe : `backup-12.8.2026_15-13-49_astral360.tar.gz`.

---

## 7. Première publication réelle — ordre suggéré

```powershell
git checkout release/prod
git tag -a v1.28.0 -m "SmarterMail 1.28.0"
# renseigner ioncube.encoder dans le deploy.json privé
tools\deploy.bat stable --dry-run
$env:ASTRAL_API_SECRET = '<secret HMAC>'
tools\deploy.bat stable
tools\deploy.bat --check
```

Puis seulement : activer une clé dans le WHMCS de dev et vérifier les trois
états du badge — *à jour* → *MAJ disponible* → *hors fenêtre* avec le refus
`update_not_covered`.
