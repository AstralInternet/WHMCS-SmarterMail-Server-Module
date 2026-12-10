---
title: Installation
description: Obtenir le module, l'installer, activer la licence, ajouter le serveur SmarterMail dans WHMCS, créer le produit et planifier le cron d'usage.
---

# Installation

## 1. Prérequis

- **WHMCS 8.0+**, **PHP 8.1 à 8.5**, avec l'**ionCube Loader** — le module est livré encodé.
- Un serveur **SmarterMail 16+** (Windows) avec son **API REST v1** activée.
- Un **administrateur système** SmarterMail (sysadmin) — le module s'authentifie avec lui pour créer et gérer les domaines.
- Votre **clé d'activation** `SMWM-…`, reçue à l'achat.

> **Vérifiez l'ionCube Loader avant tout.** C'est la cause d'échec la plus fréquente, et son message d'erreur n'est pas parlant. Dans WHMCS : **Utilities → System → PHP Info**, cherchez « ionCube ». S'il est absent, ou si sa version ne correspond pas à votre PHP, les fichiers du module ne se chargeront pas et WHMCS affichera une erreur sans rapport apparent. Les Loaders sont fournis par ionCube : <https://www.ioncube.com/loaders.php>

## 2. Obtenir le module

Connectez-vous à votre **espace client chez votre fournisseur**, ouvrez le service correspondant au module, et cliquez sur **« Télécharger le module »**.

Vous obtenez une archive nommée `smartermail-<version>-php<cible>.zip`.

> Le lien de téléchargement est **personnel et valable deux minutes** : il est lié à l'adresse IP depuis laquelle vous cliquez. Le recopier ailleurs ou le conserver ne sert à rien — revenez simplement cliquer à nouveau.
>
> Le téléchargement n'est possible que **pendant votre fenêtre de mises à jour**. Passé l'échéance, le module déjà installé continue de fonctionner sans aucune limitation, mais vous ne pouvez plus obtenir d'archive — y compris pour une réinstallation. Le renouvellement rétablit immédiatement l'accès.

## 3. Installer les fichiers

Déballez l'archive **à la racine de votre WHMCS**. Les chemins qu'elle contient sont déjà corrects :

```
modules/servers/smartermail/          le module d'approvisionnement
modules/addons/smartermail_billing/   le gestionnaire de forfaits (et l'onglet Licence)
README.md                             lien vers cette documentation
```

Puis activez le module complémentaire : **Configuration → System Settings → Addon Modules** → activez **« SmarterMail — Plans »**, et cochez les rôles d'administrateur qui doivent y accéder.

> **L'addon n'est pas optionnel.** C'est lui qui porte l'onglet **Licence** où se saisit votre clé. Sans lui, le module fonctionne mais ne peut pas être activé, donc ne recevra jamais de mise à jour.

Aucune modification de base de données n'est requise : les tables du module sont créées automatiquement à la première utilisation.

> **L'administration du module est en anglais** (addon, réglages du produit, messages et journal d'activité). L'espace client, lui, s'affiche en français ou en anglais selon la langue du client.

## 4. Activer votre licence

Ouvrez **Addons → SmarterMail — Plans → onglet Licence**, collez votre clé `SMWM-…` et cliquez **Activate**.

Le badge en haut de page doit passer à **« Active · updates until … »**.

| Message | Ce qu'il signifie |
|---|---|
| **Unknown key** | erreur de saisie — préférez un copier-coller au clavier |
| **This key is still bound to another server** | une clé n'est active que sur **une installation à la fois**. Utilisez « Réinitialiser le lien serveur » dans votre espace client, puis réessayez |
| **This key is suspended / has been revoked** | contactez votre fournisseur |

Tant que le module n'est pas activé, **il fonctionne normalement** : l'activation ne conditionne que l'accès aux mises à jour.

## 5. Ajouter le serveur SmarterMail dans WHMCS

Dans WHMCS, allez dans **Configuration → System Settings → Servers** et **Add New Server** :

| Champ | Valeur |
|---|---|
| **Name** | Une étiquette pour ce serveur SmarterMail |
| **Hostname** | L'adresse de votre serveur SmarterMail, ex. `mail.votreserveur.com` |
| **Module** | `SmarterMail (Email Hosting)` |
| **Port** | `443` (HTTPS) ou `9998` (HTTP par défaut de SmarterMail) |
| **Secure** | Activé si vous utilisez HTTPS |
| **Username** | Le compte **sysadmin** SmarterMail |
| **Password** | Le mot de passe de ce compte sysadmin |

Le **Hostname** réglé ici sert aussi de valeur par défaut au guide DNS de l'espace client pour l'Autodiscover, quand vous laissez ces champs du forfait vides — voir [Configuration du produit → Autodiscover](configuration.md#autodiscover).

> Le compte sysadmin ne doit pas être soumis à une **double authentification** ni à un **changement de mot de passe imposé** : SmarterMail délivre alors un jeton d'étape, refusé sur toutes les opérations, et le module ne peut plus rien faire. Vérifiez aussi que son mot de passe respecte la politique de mots de passe du serveur.

## 6. Créer le produit

Dans **Configuration → System Settings → Products/Services**, créez ou modifiez un produit :

1. **Onglet Module Settings** — choisissez `SmarterMail (Email Hosting)` et le serveur (ou groupe de serveurs) de l'étape 5.
2. **Plan** — le seul réglage de module du produit. Créez d'abord le forfait dans **Addons → SmarterMail — Plans** (tarifs, limites, protocoles que les clients peuvent activer, valeurs DNS…), puis choisissez-le ici. Un produit sans forfait ne peut pas être provisionné. **Chaque champ du forfait et son implication sont documentés dans [Configuration du produit](configuration.md).**
3. **Onglet Pricing** — réglez le prix récurrent au **prix par tranche de Go** (voir ci-dessous).

> Le prix mensuel que vous réglez n'est **pas** un prix fixe — il est multiplié par le nombre de tranches d'usage disque consommées par le client. Exemple : un prix de `6,00 $` avec *GB per billing tranche* `= 10` facture un client utilisant 21 Go à `3 × 6,00 $ = 18,00 $`. Voir [Modèle de facturation](billing.md).

## 7. Planifier le cron d'usage

La facturation à l'usage disque repose sur l'appel par WHMCS de la fonction `UsageUpdate` du module, qui interroge l'API SmarterMail pour l'usage disque réel de chaque domaine et l'écrit dans `tblhosting.diskusage`.

- Assurez-vous que le **cron système WHMCS** est configuré (le cron WHMCS documenté).
- **Exécutez-le au moins quotidiennement** pour que les factures reflètent l'usage courant.

Sans le cron, `diskusage` reste à sa dernière valeur connue et les factures peuvent facturer un usage périmé.

> Le même cron quotidien vérifie aussi votre licence et la disponibilité des mises à jour. Cette vérification n'échoue jamais bruyamment : serveur injoignable ou licence échue, le module continue de fonctionner à l'identique.

## 8. Vérifier

- Passez une commande de test (ou utilisez *Create* sur un service en attente). Le domaine devrait apparaître dans SmarterMail avec un compte admin caché.
- Ouvrez le service dans l'espace client WHMCS — vous devriez voir le tableau de bord, le gestionnaire de boîtes et le guide DNS.

Si *Create* échoue, les causes les plus courantes sont : mauvais identifiants sysadmin, API REST désactivée sur SmarterMail, ou un pare-feu bloquant le port de l'API.

## 9. Mettre à jour le module

Le badge de l'onglet **Licence** vous prévient : **« Update 1.29.0 available »**. La vérification a lieu une fois par jour avec le cron ; pour vérifier tout de suite, cliquez l'icône ⟳ (*Check for updates now*) sur la ligne **Updates** (à partir de la 2.0.1).

### En un clic, depuis WHMCS (à partir de la version 1.29.0)

1. Par précaution, **faites une sauvegarde de la base de données de WHMCS**. La mise à jour ne modifie pas la base : elle ne remplace que les fichiers du module.
2. Ouvrez **Addons → SmarterMail — Plans → onglet Licence** et cliquez **Update**.
3. Dans la fenêtre qui s'ouvre, cochez **« I have backed up the WHMCS database. »**, puis **Update**.
4. À la fin, la page se recharge et confirme la version installée.

Le module télécharge l'archive, vérifie sa **signature** (seule une archive construite et signée par l'éditeur est acceptée — à partir de la 1.31.0), la contrôle **avant** de toucher à quoi que ce soit, garde une copie des fichiers actuels, puis remplace les fichiers. À la moindre erreur, les fichiers d'origine sont restaurés : le module n'est jamais laissé à moitié mis à jour. La copie de la version précédente est indiquée dans l'onglet Licence (seule la plus récente est conservée, dans le dossier temporaire du serveur, pour ne pas encombrer le disque).

Pour que le bouton fonctionne, PHP doit pouvoir **écrire** dans `modules/servers/smartermail/` et `modules/addons/smartermail_billing/`, et disposer des extensions `zip` et `curl`. Sinon, la fenêtre l'indique et rien n'est modifié : utilisez la méthode manuelle.

> L'autorisation de téléchargement est liée à l'adresse IP du serveur WHMCS. Si celui-ci sort sur Internet par plusieurs adresses IP, utilisez la méthode manuelle.

### À la main

1. Téléchargez la nouvelle archive depuis votre espace client (étape 2).
2. Déballez-la à la racine de votre WHMCS, **par-dessus** l'installation existante.
3. Rechargez l'onglet Licence : la version installée doit avoir changé.

C'est la seule méthode pour passer d'une version 1.28.x à la 1.29.0, première à proposer le bouton.

Dans les deux cas, vos réglages, forfaits et services ne sont pas touchés — seuls les fichiers du module sont remplacés.

> Si le badge indique **« Out of support »**, une version plus récente existe mais votre fenêtre de mises à jour est échue. Renouvelez pour y accéder. Votre installation actuelle, elle, continue de fonctionner sans limitation.
