---
title: SmarterMail Hébergement courriel pour WHMCS — Documentation
description: Vendez et automatisez l'hébergement courriel SmarterMail depuis WHMCS — forfaits réutilisables, facturation à l'usage, options ActiveSync/MAPI, libre-service client et vérifications DNS de délivrabilité. Version 2.0.1.
---

# SmarterMail Hébergement courriel pour WHMCS

> Un **module d'approvisionnement** WHMCS signé [Astral360](https://astral360.com/fr/whmcs-smartermail/) qui fait d'un serveur SmarterMail un produit d'hébergement courriel entièrement automatisé. **Version actuelle : 2.0.1.**

Vos clients commandent leur hébergement courriel dans WHMCS et le domaine est créé sur SmarterMail. Ils gèrent ensuite eux-mêmes leurs boîtes, alias, redirections et DNS depuis l'espace client WHMCS. Chaque mois, la facture suit l'espace disque réellement utilisé et les options ActiveSync/MAPI réellement activées. Vous n'avez plus rien à faire à la main dans SmarterMail.

![Le tableau de bord du client dans l'espace client WHMCS](img/client-dashboard.png)

[**Acheter une licence**](https://clients.astralinternet.com/store/module-de-licence/whmcs-smartermail-module) · [Guide d'installation](installation.md) · [Forfaits et exemples](configuration.md)

## Fonctionnalités

| | |
|---|---|
| **Approvisionnement automatique** | *Create*, *Suspend*, *Unsuspend*, *Terminate* et *Change Package* pilotent le domaine SmarterMail au rythme de WHMCS : commandes, factures en retard, changements de produit et annulations. |
| **Forfaits réutilisables** | Chaque produit pointe vers un **forfait**, créé dans un module complémentaire dédié : type de facturation, limites, protocoles et leurs prix, vérifications DNS et comportement à la résiliation. Modifiez un forfait une fois, et tous les produits qui l'utilisent suivent. |
| **Facturation à l'usage ou fixe** | Facturez par **tranche d'espace disque** réellement utilisée (par exemple 6 $ par tranche de 10 Go entamée), ou à prix fixe avec une limite d'espace stricte. |
| **Options ActiveSync (EAS) et MAPI/Exchange** | Facturées **par boîte**, avec un tarif combiné réduit et un seuil d'essai facultatif pour qu'un bref essai ne soit jamais facturé. |
| **Libre-service client** | Boîtes (mot de passe, quota, alias, redirection, répondeur automatique, EAS/MAPI), redirections, alias de domaine et accès au **webmail** en un clic, le tout depuis l'espace client. |
| **Guide de délivrabilité** | Vérification en direct de **SPF, DKIM, Autodiscover et DMARC**, enregistrements prêts à copier, instructions pas à pas pour cPanel, Plesk ou tout fournisseur DNS, et générateur DMARC. |
| **Espace client bilingue** | Français ou anglais, selon la langue de chaque client. L'administration est en anglais. |
| **Mises à jour en un clic** | Depuis WHMCS, avec vérification de signature et retour automatique en arrière en cas d'erreur. |

## Comment ça fonctionne

```
 Commande WHMCS ──► module ──► API REST SmarterMail ──► domaine + administrateur de domaine caché
       │                                                     │
       │   cron quotidien : espace disque réel ◄─────────────┘
       ▼
 facture = prix du produit × tranches de disque  +  EAS / MAPI par boîte
```

1. **Vous** créez un [forfait](configuration.md) dans *Addons → SmarterMail — Plans*, puis un produit WHMCS qui l'utilise.
2. **À la commande**, *Create* ajoute le domaine à SmarterMail avec un compte administrateur de domaine caché, que le module utilise pour toutes les opérations suivantes.
3. **Le client** gère son domaine depuis l'espace client : voir [Espace client](client-area.md).
4. **Chaque jour**, le cron WHMCS relève l'espace disque du domaine. **À chaque facture**, le module recalcule la ligne d'hébergement et ajoute une ligne par type de protocole pour les boîtes qui utilisent EAS ou MAPI : voir [Modèle de facturation](billing.md).

## Prérequis en bref

| Composant | Prérequis |
|---|---|
| WHMCS | 8.0 ou plus récent (développé et testé sur WHMCS 9.0) |
| PHP | 8.1 à 8.5, avec l'**ionCube Loader** (le module est encodé) |
| SmarterMail | 16 ou plus récent, sous Windows ou Linux, API REST activée, un compte administrateur système |
| ActiveSync / MAPI | Seulement si votre licence SmarterMail les inclut |
| Réseau | Le serveur WHMCS joint votre serveur SmarterMail (port 443 ou 9998) et, pour la licence et les mises à jour, `activation.astral360.com` et `whmcs-smartermail.cdn.astral360.com` en HTTPS |

Tous les détails : [Installation → Prérequis](installation.md#1-prerequis).

## Documentation

| Page | Contenu |
|---|---|
| [Installation](installation.md) | Achat, téléchargement, installation, activation de la licence, connexion du serveur, création du produit, cron, premier test, mises à jour |
| [Forfaits et réglages globaux](configuration.md) | Chaque champ du forfait et ce qu'il implique, les réglages globaux, et des **exemples de forfaits prêts à l'emploi** |
| [Modèle de facturation](billing.md) | Comment chaque facture est calculée, avec des exemples chiffrés |
| [Espace client](client-area.md) | Tout ce que vos clients peuvent faire, écran par écran |
| [Administration et automatisation](admin.md) | Le cycle de vie du service, les commandes du module, le cron et les journaux |
| [Dépannage et FAQ](troubleshooting.md) | Les erreurs courantes et leurs solutions |

## Démarrage rapide

1. [Achetez une licence](https://clients.astralinternet.com/store/module-de-licence/whmcs-smartermail-module) et téléchargez le module depuis votre [espace client](https://clients.astralinternet.com/).
2. Copiez le dossier `modules` à la racine de votre WHMCS, puis activez le module complémentaire **SmarterMail — Plans**.
3. Saisissez votre clé `SMWM-…` dans l'onglet **Licence** du module complémentaire.
4. Ajoutez votre serveur SmarterMail dans *Configuration → System Settings → Servers*.
5. Créez un forfait dans *Addons → SmarterMail — Plans*.
6. Créez un produit, choisissez le module **SmarterMail (Email Hosting)** et votre forfait, puis fixez le prix.
7. Passez une commande de test et ouvrez le service dans l'espace client.

Chaque étape est détaillée dans le [guide d'installation](installation.md).

## Assistance

Questions, signalement d'un bogue ou demande de fonctionnalité : ouvrez un billet depuis votre [espace client Astral360](https://clients.astralinternet.com/). Indiquez la version du module (affichée dans l'onglet **Licence**) et, en cas d'erreur, les lignes correspondantes de *Utilities → Logs → Activity Log*.
