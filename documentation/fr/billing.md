---
title: Modèle de facturation
description: Comment la facture SmarterMail est calculée dans WHMCS — tranches de disque, ActiveSync et MAPI par boîte, tarif combiné et seuil de facturation —, avec des exemples chiffrés.
---

# Modèle de facturation

Chaque fois que WHMCS crée une facture qui contient un service SmarterMail, le module recalcule les lignes de ce service pour que la facture reflète l'**usage réel** à ce moment. Deux éléments peuvent être facturés :

1. **l'espace disque** : la ligne d'hébergement, ajustée à l'espace utilisé (forfaits à l'usage) ou laissée au prix du produit (forfaits fixes) ;
2. **les protocoles** : une ligne par type de protocole, pour les boîtes qui utilisent ActiveSync (EAS) et/ou MAPI/Exchange.

Tout est piloté par le [forfait](configuration.md) du produit. Le module n'écrit jamais directement dans les tables de factures de WHMCS : il passe par l'API de facturation de WHMCS, pour que les totaux, les taxes et les crédits restent cohérents.

## Espace disque

### Forfaits à l'usage

- Chaque jour, le cron WHMCS demande à SmarterMail l'espace disque réel du domaine et l'enregistre sur le service (voir [Le cron quotidien](admin.md#le-cron-quotidien)).
- Sur la facture, le module divise cet espace par la **Billing tranche (GB)** du forfait et arrondit **vers le haut**. Un service paie toujours au moins une tranche.
- Si le forfait fixe un **Maximum disk space**, le nombre de tranches est plafonné aux tranches qu'il contient.
- Le montant de la ligne d'hébergement devient **tranches × prix mensuel du produit**, et un résumé de l'usage s'ajoute sous sa description.

**Exemple.** Prix du produit 6,00 $, tranche de 10 Go, maximum 100 Go.

| Espace utilisé | Tranches facturées | Ligne d'hébergement |
|---|---|---|
| 0,4 Go | 1 | 6,00 $ |
| 10,0 Go | 1 | 6,00 $ |
| 21,0 Go | 3 | 18,00 $ |
| 99,9 Go | 10 | 60,00 $ |
| 100 Go et plus | 10 (plafond) | 60,00 $, et SmarterMail refuse le nouveau courrier |

Sur la facture :

```
Hébergement courriel — Affaires - example.com (10/12/2026 - 09/01/2027)
» 21.00 Go utilisé · 3 Tranche(s) de 10 Go × $6.00                  18,00 $
```

### Forfaits fixes

La ligne d'hébergement garde le prix du produit. L'espace maximal du forfait est appliqué dans SmarterMail comme limite stricte : la facture ne dépend donc jamais de l'usage.

> **Fixez le prix du produit à une tranche.** Pour un forfait à l'usage, l'onglet *Pricing* contient le prix d'**une seule** tranche, pas le montant que vous pensez facturer. La première facture d'une nouvelle commande correspond généralement à une tranche, puisqu'un nouveau domaine n'utilise presque pas d'espace.

## ActiveSync (EAS) et MAPI/Exchange

Pour chaque boîte, le module sait si EAS, MAPI ou les deux sont activés. Il ajoute **une ligne par type de protocole**, qui liste les boîtes concernées :

| La boîte a | Facturée sur la ligne | Au prix du forfait |
|---|---|---|
| EAS seulement | `ActiveSync (EAS) :` | *EAS price* |
| MAPI seulement | `MAPI/Exchange :` | *MAPI price* |
| EAS **et** MAPI | `EAS + MAPI/Exchange :` | *Combined EAS+MAPI*, qui **remplace** les deux prix séparés |

- Le montant d'une ligne est le nombre de boîtes listées × le prix.
- Si le prix d'un protocole est `0`, il n'est pas facturé (il peut quand même être offert gratuitement).
- Si le prix combiné est `0`, une boîte qui a les deux protocoles apparaît sur la ligne EAS **et** sur la ligne MAPI.

**Exemple.** EAS 2,00 $, MAPI 3,00 $, combiné 4,50 $ ; `alex@` a EAS et MAPI, `ventes@` et `soutien@` ont EAS seulement.

```
EAS + MAPI/Exchange :
- alex@example.com                                                  4,50 $
ActiveSync (EAS) :
- ventes@example.com
- soutien@example.com                                               4,00 $
```

Le tarif combiné est un rabais, pas une somme : alex@ coûte 4,50 $, et non 2,00 $ + 3,00 $.

## Le seuil de facturation

Le **Billing threshold (days)** du forfait évite de facturer les clients qui ne font qu'essayer un protocole.

### Seuil de 1 jour ou plus

Dès qu'un client active EAS ou MAPI dans l'espace client, le module enregistre combien de temps le protocole reste activé pendant la période de facturation.

- Un protocole est facturé dès qu'il a été activé au moins la durée du seuil, **de façon cumulative** : 12 heures + 12 heures = 1 jour.
- Il est facturé **une fois par période**, peu importe le nombre d'activations et de désactivations.
- Une boîte qui a franchi le seuil, puis a été **supprimée** ou a vu le protocole désactivé, est **quand même facturée** sur la facture suivante, avec sa date de désactivation : `- bob@example.com (Désactivé le 15-Jan-27)`. Supprimer une boîte avant la facture n'évite pas les frais.
- Tant que le seuil n'est pas atteint, le client voit **Période de grâce en cours** dans son détail de facturation.

### Seuil de 0

La facture comprend exactement les protocoles activés **au moment où elle est créée**, sans durée minimale.

### Protocoles activés hors de l'espace client

Un protocole que vous avez activé vous-même, directement dans SmarterMail, est facturé selon son état au moment de la création de la facture, puis suivi comme les autres. Pour les boîtes qui avaient déjà EAS ou MAPI avant l'installation du module, utilisez **Sync MAPI/EAS** sur le service afin que leur usage soit suivi depuis le début de la période en cours (voir [Administration](admin.md#commandes-du-module)).

## Ce que voit le client avant la facture

L'espace client affiche une **estimation** calculée comme la facture : tranches d'espace, chaque protocole et le total. Le bouton ⓘ à côté de *Montant* ouvre le détail de la période en cours :

![Détail de facturation dans l'espace client](img/client-billing-detail.png)

L'estimation de l'espace et la facture partagent le même calcul : elles concordent pour un même usage. Le montant final dépend de l'usage enregistré le jour où la facture est créée.

## Cas particuliers

| Situation | Ce qui se passe |
|---|---|
| **Le produit n'a pas de forfait** | La facture garde le prix du produit, sans détail d'usage ni lignes de protocoles. Une ligne est inscrite au journal d'activité. |
| **Une facture est annulée** | L'usage EAS/MAPI qu'elle facturait redevient facturable et est repris sur la facture suivante du service. |
| **SmarterMail est injoignable à la création de la facture** | Les protocoles suivis par le seuil sont quand même facturés à partir des données du module ; l'espace disque reprend le dernier usage enregistré par le cron. |
| **Le cron ne roule plus depuis des jours** | La ligne d'espace reprend le dernier usage enregistré. Assurez-vous que le cron WHMCS roule chaque jour. |
| **Taxes** | Les lignes de protocoles prennent le statut taxable de la ligne d'hébergement du service. |
| **Changement de produit** | Le forfait du nouveau produit s'applique dès la facture suivante ; WHMCS gère comme d'habitude la facture de mise à niveau au prorata. |

## Vérifier une facture

Pour comprendre un montant, comparez :

1. l'**espace disque** enregistré sur le service (fiche du service dans l'administration, *Metric Statistics*, ou tableau de bord du client) ;
2. la **taille de tranche**, l'**espace maximal** et les **prix** du forfait ;
3. les protocoles activés sur chaque boîte (la liste des comptes courriel du client affiche les badges EAS et MAPI).

Le module inscrit ses actions importantes et chaque erreur dans *Utilities → Logs → Activity Log*, avec le préfixe `SmarterMail`.
