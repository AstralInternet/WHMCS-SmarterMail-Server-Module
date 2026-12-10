---
title: Administration & automatisation
description: Le cycle de vie du domaine automatisé par le module — création, suspension, réactivation, résiliation — plus la connexion admin et le cron d'usage.
---

# Administration & automatisation

Cette page couvre les actions de **niveau domaine** que WHMCS pilote via le module — le cycle de vie auquel le client n'a pas accès depuis l'espace client. La plupart sont automatiques (déclenchées par les commandes, les annulations et le cron) ; quelques-unes sont des boutons manuels sur la page de service de l'admin.

## Cycle de provisionnement

| Action WHMCS | Ce que le module fait sur SmarterMail |
|---|---|
| **Create** (créer) | Crée le domaine sur le serveur avec le *Domains path* et l'*Outbound IP* du forfait, applique son plafond de boîtes et son espace disque maximum, et provisionne la boîte principale. **Refusé si le produit n'a pas de forfait.** S'exécute automatiquement à l'acceptation d'une commande, ou manuellement via *Create* sur la page de service. |
| **Suspend** (suspendre) | Désactive le domaine — le courrier est rejeté/retenu et les utilisateurs ne peuvent plus se connecter — sans rien supprimer. Déclenché automatiquement à la suspension pour impayé, ou manuellement. |
| **Unsuspend** (réactiver) | Réactive un domaine suspendu. Déclenché au paiement de la facture en souffrance, ou manuellement. |
| **Terminate** (résilier) | Retire le domaine de SmarterMail. **La suppression ou non des données sur le disque dépend du forfait** (*Delete the mail data on termination*) — voir [Configuration du produit → Résiliation](configuration.md#resiliation). |
| **Change password** | Réinitialise le mot de passe de la boîte principale. |

> **La résiliation est destructrice.** Case cochée, résilier retire le domaine **et tout le courrier/les données**. Si vous gardez un délai de grâce ou faites votre propre archivage, décochez-la et nettoyez les fichiers vous-même plus tard.
>
> *Jusqu'en 1.x, la résiliation lisait l'ancien réglage du produit (option 8) même quand le produit avait un forfait : la case du forfait était sans effet. Depuis 2.0, c'est le forfait qui décide : vérifiez cette case sur vos forfaits avant la mise à jour.*

## Connexion admin (authentification unique)

Depuis la page de service de l'admin, vous pouvez entrer directement dans la gestion SmarterMail du domaine en tant qu'administrateur de domaine, sans saisir d'identifiants. Utilisez-la pour inspecter ou corriger le domaine d'un client (filtrage de contenu, partage, règles côté serveur) qui n'est pas exposé dans l'espace client WHMCS.

## Cron d'usage

Le `UsageUpdate` du module s'exécute via le **cron système de WHMCS**. À chaque passage, il interroge l'API SmarterMail pour l'usage disque réel de chaque domaine actif et l'écrit (en Mo) dans `tblhosting.diskusage`. C'est cette valeur stockée que le [hook de facturation](billing.md) lit pour calculer les tranches disque.

- **Planifiez-le quotidiennement** — voir [Installation → Planifier le cron d'usage](installation.md#7-planifier-le-cron-dusage).
- Si le cron ne s'exécute jamais, `diskusage` reste à la dernière valeur connue (ou `0`), donc la facturation disque ne reflète pas la réalité. Un cron absent ou trop espacé est la cause habituelle d'un « usage disque erroné sur la facture ».

## Où chaque réglage s'applique

| Phase | Champs du forfait consultés |
|---|---|
| Création | *Domains path*, *Outbound IP*, *Number of email accounts*, *Maximum disk space* |
| Changement de produit (upgrade/downgrade) | le forfait du nouveau produit : plafond de boîtes, espace disque maximum, IP sortante |
| Résiliation | *Delete the mail data on termination* |
| Cron d'usage | — (lit l'API en direct, écrit `diskusage`) |
| Facture (hook) | *Billing type*, *Billing tranche*, *Maximum disk space*, prix EAS/MAPI, *Billing threshold* |

Le reste (offre de protocoles, alias de domaine, taille par boîte, DNS) façonne l'**espace client** et est couvert dans [Espace client](client-area.md) et [Configuration du produit](configuration.md). La politique de mot de passe est globale (*Global settings*).
