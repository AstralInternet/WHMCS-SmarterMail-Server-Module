---
title: Installation
description: Acheter le module, le télécharger, l'installer dans WHMCS, activer la licence, connecter le serveur SmarterMail, créer le produit et garder le module à jour.
---

# Installation

Ce guide vous mène de l'achat à une première boîte courriel fonctionnelle en une trentaine de minutes. Suivez les étapes dans l'ordre : chacune s'appuie sur la précédente.

| Étape | Où | Durée |
|---|---|---|
| [1. Prérequis](#1-prerequis) | vos serveurs WHMCS et SmarterMail | 5 min |
| [2. Acheter une licence](#2-acheter-une-licence) | boutique Astral360 | 2 min |
| [3. Télécharger le module](#3-telecharger-le-module) | espace client Astral360 | 1 min |
| [4. Installer les fichiers](#4-installer-les-fichiers) | serveur WHMCS | 2 min |
| [5. Activer le module complémentaire](#5-activer-le-module-complementaire) | administration WHMCS | 1 min |
| [6. Activer votre licence](#6-activer-votre-licence) | administration WHMCS | 1 min |
| [7. Ajouter le serveur SmarterMail](#7-ajouter-le-serveur-smartermail) | administration WHMCS | 3 min |
| [8. Créer un forfait](#8-creer-un-forfait) | administration WHMCS | 5 min |
| [9. Créer le produit](#9-creer-le-produit) | administration WHMCS | 5 min |
| [10. Vérifier le cron](#10-verifier-le-cron) | serveur WHMCS | 1 min |
| [11. Tester](#11-tester) | administration et espace client WHMCS | 5 min |

La mise à jour du module est traitée à la section [12. Mises à jour](#12-mises-a-jour).

> **L'administration du module est en anglais.** Les noms de menus, d'onglets et de champs sont donc cités tels qu'ils apparaissent à l'écran. L'espace client, lui, s'affiche en français ou en anglais selon la langue de chaque client.

## 1. Prérequis

### Serveur WHMCS

- **WHMCS 8.0 ou plus récent** (développé et testé sur WHMCS 9.0).
- **PHP 8.1 à 8.5** avec l'**ionCube Loader** correspondant à cette version de PHP. Une seule archive couvre toutes ces versions.
- **Le cron système de WHMCS**, exécuté au moins une fois par jour.
- **Un accès HTTPS sortant** vers `activation.astral360.com` (licence et vérification des mises à jour) et `whmcs-smartermail.cdn.astral360.com` (téléchargement des mises à jour). Sans cet accès, le module fonctionne, mais ne peut ni s'activer ni se mettre à jour.
- Pour la **mise à jour en un clic** seulement : les extensions PHP `zip`, `curl` et `openssl`, et le droit d'écriture de PHP sur `modules/servers/smartermail/` et `modules/addons/smartermail_billing/`.

> **Vérifiez d'abord l'ionCube Loader.** C'est le problème d'installation le plus fréquent, et l'erreur qu'il provoque ne le mentionne pas. Dans WHMCS, ouvrez *Utilities → System → PHP Info* et cherchez « ionCube ». S'il est absent, ou s'il ne correspond pas à votre version de PHP, les fichiers du module ne se chargent pas et WHMCS affiche une erreur sans rapport apparent ou une page blanche. Les Loaders sont gratuits : <https://www.ioncube.com/loaders.php>

### Serveur SmarterMail

- **SmarterMail 16 ou plus récent**, sous **Windows** ou **Linux**, avec son **API REST** joignable depuis le serveur WHMCS (HTTPS sur le port 443, ou HTTP sur le port 9998 par défaut).
- Un compte **administrateur système**, que le module utilise pour créer et gérer les domaines. Il ne doit pas être soumis à une **double authentification** ni à un **changement de mot de passe imposé**, et son mot de passe doit respecter la politique du serveur.
- Les options **ActiveSync (EAS)** et **MAPI/Exchange** dans votre licence SmarterMail, seulement si vous voulez les vendre. Sinon, décochez un seul réglage et le module les masque partout : voir [Réglages globaux](configuration.md#reglages-globaux).

## 2. Acheter une licence

Achetez le module dans la boutique Astral360 :

**→ [Acheter le module WHMCS SmarterMail](https://clients.astralinternet.com/store/module-de-licence/whmcs-smartermail-module)**

Ce que vous recevez :

- une **clé d'activation** de la forme `SMWM-XXXXX-XXXXX-XXXXX-XXXXX`, affichée dans votre espace client et dans le courriel de bienvenue envoyé à la mise en service de votre licence ;
- **un an de mises à jour**, prolongé à chaque renouvellement ;
- le **droit perpétuel d'utiliser** la version installée. Si vous ne renouvelez pas, le module continue de fonctionner sans aucune limitation ; vous cessez simplement de recevoir les nouvelles versions.

Une clé n'est active que sur **une installation WHMCS à la fois**. Prévoyez une licence par WHMCS de production.

## 3. Télécharger le module

1. Connectez-vous à votre **[espace client Astral360](https://clients.astralinternet.com/)**.
2. Ouvrez **Mes services** et sélectionnez votre licence *Module WHMCS SmarterMail*.
3. Le panneau **Licence du module** affiche votre clé, son état et la date jusqu'à laquelle les mises à jour sont couvertes. Cliquez sur **Télécharger le module**.

Vous obtenez une archive nommée `smartermail-2.0.1-php81.zip`. Le suffixe `php81` signifie « PHP 8.1 **et plus** » : la même archive fonctionne de PHP 8.1 à 8.5.

> Le lien de téléchargement est **personnel et valable deux minutes**, et il est lié à l'adresse IP depuis laquelle vous cliquez. Le conserver ou le transmettre ne sert à rien : revenez simplement cliquer de nouveau.
>
> Le téléchargement est possible **tant que votre fenêtre de mises à jour est ouverte**. Après son échéance, le module installé continue de fonctionner sans aucune limitation, mais vous ne pouvez plus télécharger d'archive (même pour une réinstallation). Le renouvellement rétablit l'accès immédiatement.

## 4. Installer les fichiers

Décompressez l'archive sur votre ordinateur. Elle contient :

```
modules/
├── servers/smartermail/            le module d'approvisionnement
└── addons/smartermail_billing/     le gestionnaire de forfaits et l'onglet Licence
README.md                           lien vers cette documentation
manifest.json, manifest.json.sig    signature de l'archive (utilisée par la mise à jour en un clic)
```

Copiez le dossier **`modules`** à la **racine de votre installation WHMCS** (là où se trouve `configuration.php`), par FTP, SFTP ou le gestionnaire de fichiers de votre panneau de contrôle. Fusionnez-le avec le dossier `modules` existant : rien d'autre dans WHMCS n'est modifié. Les fichiers `README.md` et `manifest.json*` n'ont pas besoin d'être téléversés.

Le module crée lui-même ses tables à la première utilisation : il n'y a rien à importer.

> **Serveurs Linux :** assurez-vous que les fichiers copiés sont lisibles par l'utilisateur qui exécute PHP (en général, le même propriétaire que le reste de WHMCS). Pour la mise à jour en un clic, PHP doit aussi pouvoir écrire dans les deux dossiers du module.

## 5. Activer le module complémentaire

Dans WHMCS, allez dans **Configuration → System Settings → Addon Modules**, repérez **SmarterMail — Plans** et cliquez sur **Activate**. Cliquez ensuite sur **Configure**, cochez les rôles d'administrateur autorisés à gérer les forfaits, puis cliquez sur **Save Changes**.

![Activation du module complémentaire SmarterMail — Plans](img/addon-activate.png)

Le module complémentaire apparaît maintenant sous **Addons → SmarterMail — Plans**. Il compte trois onglets : **Plans** (les forfaits), **Global settings** (réglages globaux) et **Licence**.

> **Le module complémentaire est obligatoire.** Il contient l'éditeur de forfaits, sans lequel aucun produit ne peut être provisionné, et l'onglet **Licence**, sans lequel le module ne peut être ni activé ni mis à jour. Le numéro de version affiché dans *Addon Modules* est la version interne du module complémentaire ; la version du module est indiquée dans l'onglet **Licence**.

## 6. Activer votre licence

1. Ouvrez **Addons → SmarterMail — Plans → Licence**.
2. Dans **Activate the module**, collez votre clé `SMWM-…` (la casse et les espaces n'ont pas d'importance) et cliquez sur **Activate**.
3. La pastille en haut à droite passe à **Active · updates until** suivie de la date de fin de votre fenêtre de mises à jour.

![L'onglet Licence, activé et à jour](img/licence-up-to-date.png)

| Champ | Signification |
|---|---|
| **Installed version** | La version du module installée sur ce WHMCS |
| **Key** | Votre clé, en partie masquée |
| **Updates until** | La fin de votre fenêtre de mises à jour |
| **Updates** | Si une version plus récente existe. L'icône ⟳ (*Check for updates now*) vérifie immédiatement, sans attendre le cron quotidien ; *Last checked* indique l'heure de la dernière vérification réussie |
| **Last update** | La dernière mise à jour faite depuis cette page, et l'emplacement de la copie des fichiers de la version précédente |

Si l'activation échoue, le message en donne la raison :

| Message | Que faire |
|---|---|
| **Unknown key** | Vérifiez la clé ; collez-la plutôt que de la retaper |
| **This key belongs to another product** | Vous avez saisi la clé d'un autre produit Astral360 |
| **This key is still bound to another server** | La clé est active sur un autre WHMCS. Dans votre espace client Astral360, cliquez sur **Réinitialiser le lien serveur**, puis activez de nouveau |
| **This key is suspended / has been revoked** | Communiquez avec le soutien Astral360 |

> **L'activation ne conditionne que les mises à jour.** Avant l'activation, ou après la fin de votre fenêtre de mises à jour, toutes les fonctions du module continuent de fonctionner. Ni vos forfaits ni les factures de vos clients ne sont touchés.

## 7. Ajouter le serveur SmarterMail

Allez dans **Configuration → System Settings → Servers → Add New Server**. WHMCS 9 ouvre un formulaire simplifié : cliquez sur **Go to Advanced Mode** pour voir tous les champs, puis remplissez :

![Ajout du serveur SmarterMail dans WHMCS](img/server-add.png)

| Champ | Valeur |
|---|---|
| **Name** | Une étiquette de votre choix, par exemple `SmarterMail 01` |
| **Hostname** | Le nom que les logiciels de courriel des clients utiliseront, par exemple `mail.example.net`. Il sert aux appels d'API et, par défaut, de cible Autodiscover attendue dans le guide DNS de l'espace client |
| **IP Address** | L'adresse IP du serveur (à titre informatif) |
| **Module** | `SmarterMail (Email Hosting)` |
| **Username** | Le compte **administrateur système** SmarterMail |
| **Password** | Le mot de passe de ce compte |
| **Secure** | Coché pour HTTPS (recommandé) |
| **Port** | `443` en HTTPS (rempli automatiquement), ou `9998` pour le port HTTP par défaut de SmarterMail. Cochez *Override with Custom Port* pour en utiliser un autre |

Cliquez sur **Test Connection** : WHMCS doit confirmer la connexion. Cliquez ensuite sur **Save Changes**.

Enfin, créez un **groupe de serveurs** (*Create New Group* sur la même page), par exemple `SmarterMail`, et ajoutez-y le serveur. Les produits pointent vers le groupe, ce qui vous permettra d'ajouter d'autres serveurs SmarterMail plus tard sans toucher à vos produits.

## 8. Créer un forfait

Le **forfait** regroupe tout ce qui définit votre offre : type de facturation, limites de disque et de boîtes, protocoles que les clients peuvent activer et leur prix, vérifications DNS et comportement à la résiliation. Un produit n'a qu'un seul réglage de module : son forfait.

Ouvrez **Addons → SmarterMail — Plans**, cliquez sur **Create a plan**, remplissez les quatre sections et cliquez sur **Create the plan**. Les forfaits créés apparaissent dans la liste, avec le nombre de produits qui utilisent chacun d'eux.

![La liste des forfaits](img/plans-list.png)

Chaque champ, sa valeur par défaut et ce qu'il implique sont documentés dans [Forfaits et réglages globaux](configuration.md), avec des [exemples prêts à l'emploi](configuration.md#exemples-de-forfaits). Profitez-en pour passer en revue l'onglet **Global settings** : la politique de mot de passe et les serveurs de noms utilisés par le guide DNS s'y règlent.

## 9. Créer le produit

### Créer le produit

Allez dans **Configuration → System Settings → Products/Services → Create a New Product** :

- **Product Type** : *Shared Hosting*.
- **Product Group** : le groupe dans lequel le produit sera vendu.
- **Product Name** : le nom que verront les clients.
- **Module** : `SmarterMail (Email Hosting)`.
- **Create as Hidden** : laissez-le activé pendant vos tests.

![Création du produit](img/product-create.png)

Cliquez sur **Continue**.

### Onglet Module Settings

- **Module Name** : `SmarterMail (Email Hosting)`.
- **Server Group** : le groupe créé à l'étape 7.
- **Plan** : le forfait créé à l'étape 8. Choisissez-le explicitement dans la liste.
- **Metric Billing** : laissez toutes les métriques **désactivées**. Le module facture déjà l'espace disque et EAS/MAPI par l'entremise du forfait. Ces métriques servent seulement à afficher les statistiques d'utilisation sur la fiche du service ; les activer ajouterait une seconde facturation.
- Choisissez le moment où WHMCS crée le compte. **Automatically setup the product as soon as the first payment is received** convient à la plupart des hébergeurs.

![L'onglet Module Settings du produit](img/product-module-settings.png)

> **Pas de forfait, pas de service.** Un produit sans forfait ne peut pas être provisionné : *Create* est refusé avec un message, et ses factures restent au prix du produit, sans détail d'usage ni lignes EAS/MAPI. Chaque refus est inscrit au journal d'activité.

### Onglet Pricing

Choisissez **Recurring** et fixez le prix **mensuel** :

- pour un forfait **à l'usage**, saisissez le prix d'**une seule tranche** de disque (par exemple 6,00 $ par 10 Go), **pas** le total que vous pensez facturer. La facture le multiplie par le nombre de tranches utilisées ;
- pour un forfait **à prix fixe**, saisissez le prix de l'offre.

![L'onglet Pricing du produit](img/product-pricing.png)

Les prix EAS et MAPI ne se saisissent pas ici : ils viennent du forfait. Cliquez sur **Save Changes**.

## 10. Vérifier le cron

La facturation à l'usage repose sur le **cron système de WHMCS** (*Configuration → System Settings → Automation Settings* affiche la commande exacte). Chaque jour, le cron :

- demande à SmarterMail l'espace disque réel de chaque domaine et l'enregistre sur le service ;
- vérifie votre licence et la disponibilité d'une mise à jour.

Sans cron, l'usage enregistré ne change jamais et les factures reprennent des valeurs périmées. Voir [Administration → Le cron quotidien](admin.md#le-cron-quotidien).

## 11. Tester

1. Passez une commande de test pour le produit, ou ajoutez une commande depuis l'administration (*Orders → Add New Order*), pour un domaine de test.
2. Sur la fiche du service (*Clients → le client → Products/Services*), cliquez sur **Create** dans **Module Commands** si le compte n'a pas été créé automatiquement. Le message *Service Created Successfully* le confirme, et le domaine existe maintenant dans SmarterMail.
3. Utilisez **Login as Owner** sur la fiche du client, ouvrez le service et vérifiez que le tableau de bord, la liste des comptes courriel et le guide DNS s'affichent.
4. Créez une boîte depuis l'espace client et connectez-vous au webmail avec **Ouvrir le webmail**.

Si *Create* échoue, voir [Dépannage](troubleshooting.md#create-echoue).

Quand tout fonctionne, décochez **Hidden** sur le produit pour que vos clients puissent le commander.

## 12. Mises à jour

Quand une nouvelle version est publiée, l'onglet **Licence** l'indique : la pastille passe à **Update X available**, et un bouton **Update** apparaît dans la carte *Licence status*. La vérification a lieu une fois par jour avec le cron ; cliquez sur ⟳ (*Check for updates now*), à côté de *Updates*, pour vérifier tout de suite.

![Une nouvelle version est disponible](img/licence-update-available.png)

### Mise à jour en un clic

1. Par précaution, **sauvegardez la base de données de WHMCS**. La mise à jour ne modifie pas la base de données : elle remplace seulement les fichiers du module.
2. Cliquez sur **Update**.
3. Dans la fenêtre, cochez **I have backed up the WHMCS database.** et cliquez sur **Update**.
4. Gardez la page ouverte. À la fin, la page se recharge et affiche *Update complete: version X is installed and active*.

![Confirmation de la mise à jour](img/licence-update-confirm.png)

Ce que fait le module pendant la mise à jour :

- il télécharge l'archive par un lien personnel de courte durée ;
- il vérifie la **signature** de l'archive : seule une archive construite et signée par l'éditeur est acceptée, et tout fichier modifié, ajouté ou manquant est refusé ;
- il contrôle chaque fichier **avant** d'écrire quoi que ce soit, puis conserve une **copie des fichiers actuels** dans le dossier temporaire du serveur (seule la plus récente est gardée, indiquée sous *Last update*) ;
- il remplace les fichiers. Au moindre problème, les fichiers d'origine sont remis en place : le module n'est jamais laissé à moitié mis à jour.

Si le bouton est remplacé par un message comme *Automatic update unavailable: the PHP "zip" extension is missing*, utilisez la méthode manuelle.

> L'autorisation de téléchargement est liée à l'adresse IP publique du serveur WHMCS. Si votre serveur sort sur Internet par plusieurs adresses IP (répartiteur de charge, mandataire), utilisez la méthode manuelle.

### Mise à jour manuelle

1. Téléchargez la nouvelle archive depuis votre espace client Astral360 ([étape 3](#3-telecharger-le-module)).
2. Copiez son dossier `modules` par-dessus l'existant, à la racine de votre WHMCS.
3. Rechargez l'onglet **Licence** : la version installée a changé.

Dans les deux cas, vos forfaits, réglages, services et factures ne sont pas touchés.

> **Gabarits personnalisés ?** Les gabarits de l'espace client (`modules/servers/smartermail/templates/`) et les fichiers de langue (`modules/servers/smartermail/lang/`) sont livrés non encodés pour que vous puissiez les adapter. Une mise à jour les remplace : conservez une copie de vos modifications et réappliquez-les après la mise à jour.

> Si la pastille indique **Out of support · updates until …**, une version plus récente existe, mais elle est parue après la fin de votre fenêtre de mises à jour. Renouvelez pour l'obtenir. Votre installation continue de fonctionner sans limitation.

### Mise à jour depuis la version 1.x

La version 2.0 a rendu le forfait obligatoire : les 23 réglages individuels du produit de la version 1.x ont disparu, et le forfait est désormais le seul réglage du produit.

- Le module reporte automatiquement le forfait de chaque produit vers le nouveau réglage, à la première ouverture de la page du module complémentaire après la mise à jour (ou au cron quotidien suivant).
- Un produit qui n'avait **pas de forfait** en 1.x doit en recevoir un avant sa prochaine commande ou facture.
- Avant la mise à jour, vérifiez deux champs du forfait que la version 1.x ignorait et qui s'appliquent maintenant : **Delete the mail data on termination** et **Number of domain aliases**.
- Revenir en 1.x n'est pas pris en charge une fois des produits enregistrés en 2.x : restaurez plutôt votre sauvegarde de base de données.

### Déménager vers un autre serveur WHMCS

1. Copiez le module sur le nouveau WHMCS (les forfaits et réglages suivent votre base de données).
2. Dans votre espace client Astral360, cliquez sur **Réinitialiser le lien serveur**.
3. Saisissez votre clé dans l'onglet **Licence** de la nouvelle installation.
