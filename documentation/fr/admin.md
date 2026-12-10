---
title: Administration et automatisation
description: Le cycle de vie d'un service SmarterMail dans WHMCS — création, suspension, réactivation, résiliation, changement de produit —, les commandes du module, le cron quotidien et le journal d'activité.
---

# Administration et automatisation

Cette page couvre ce qui se passe au niveau du **domaine** : les actions que WHMCS exécute sur SmarterMail par l'entremise du module. La plupart se déclenchent seules, au rythme des commandes, des factures en retard, des changements de produit et des annulations ; vous pouvez aussi lancer chacune à la main depuis la fiche du service.

## La fiche du service

Ouvrez un service depuis *Clients → le client → Products/Services*. La ligne **Module Commands** regroupe les actions du module.

![La fiche du service dans l'administration WHMCS](img/admin-service.png)

- **Domain** : le domaine courriel du client, tel qu'il a été créé dans SmarterMail.
- **Username / Password** : l'**administrateur de domaine caché** que le module crée avec le domaine et utilise pour toutes les opérations suivantes. Le client ne le voit jamais et n'en a jamais besoin : il se connecte à ses propres boîtes. Ne modifiez pas ces champs à la main ; utilisez *Change Password* au besoin.
- **Metric Statistics** : espace disque, adresses courriel, alias, comptes ActiveSync et MAPI, tels que SmarterMail les a rapportés la dernière fois. **Refresh Now** les relit.

## Commandes du module

| Commande | Ce que le module fait dans SmarterMail | Quand WHMCS la lance automatiquement |
|---|---|---|
| **Create** | Vérifie que le domaine n'existe pas encore, le crée avec le *Domains path* et l'*Outbound IP* du forfait, applique le plafond de boîtes et l'espace maximal, crée l'administrateur de domaine caché et tente d'activer DKIM. Si une étape échoue, le domaine est retiré. **Refusée si le produit n'a pas de forfait.** | À une nouvelle commande, selon l'option de configuration automatique du produit |
| **Suspend** | Désactive le domaine dans SmarterMail : ses utilisateurs ne peuvent plus se connecter. Rien n'est supprimé. | Quand une facture est en retard, selon les *Automation Settings* |
| **Unsuspend** | Réactive le domaine. | Quand la facture en retard est payée |
| **Terminate** | Supprime le domaine. Le champ *Delete the mail data on termination* du forfait décide si ses fichiers sont supprimés aussi. Un domaine déjà absent de SmarterMail ne bloque pas la résiliation. | Après une demande d'annulation, ou à la fin du terme si c'est configuré |
| **Change Package** | Applique le forfait du nouveau produit : plafond de boîtes, espace maximal et IP de sortie. | À une mise à niveau ou à un déclassement |
| **Change Password** | Donne au mot de passe de l'administrateur de domaine caché la valeur du champ *Password*. Les boîtes des clients ne sont pas touchées. | Quand vous changez le mot de passe depuis la fiche du service |
| **Sync MAPI/EAS** | Relève les boîtes qui ont actuellement EAS ou MAPI dans SmarterMail et commence à les suivre depuis le début de la période de facturation en cours. À utiliser pour les domaines ou protocoles qui existaient avant l'installation du module. Peut être lancée plusieurs fois sans risque. | Jamais ; à lancer à la main |
| **Proto Usage Cleanup** | Supprime les données de suivi EAS/MAPI des services annulés, résiliés ou marqués comme fraude, pour toute l'installation. | Jamais ; à lancer à la main pour faire le ménage |

> **La résiliation est définitive quand la case est cochée.** Avec *Delete the mail data on termination* coché dans le forfait, résilier retire le domaine **et tout son courrier**. Si vous accordez une période de grâce ou archivez vous-même les boîtes, décochez-la et supprimez les fichiers sur le serveur SmarterMail une fois terminé.

## Le cron quotidien

Le module s'appuie sur le **cron système de WHMCS**. Chaque jour :

| Tâche | Effet |
|---|---|
| **Espace disque** | WHMCS demande au module l'espace disque réel de chaque domaine actif, lu dans SmarterMail et enregistré sur le service. C'est ce chiffre que la [facture](billing.md) utilise. |
| **Statistiques d'utilisation** | WHMCS recueille les métriques affichées sous *Metric Statistics*. |
| **Licence et mises à jour** | Le module vérifie sa licence et la disponibilité d'une nouvelle version, au plus toutes les 12 heures. Le résultat s'affiche dans l'onglet **Licence**. Un échec n'est jamais bloquant : le module continue avec le dernier état connu. |
| **Entretien** | Les produits dont le forfait est encore inscrit dans le réglage de la version 1.x sont reportés vers le réglage 2.x. |

Si le cron ne roule pas, l'espace disque enregistré cesse de changer et les factures reprennent des valeurs périmées. Un cron absent ou trop espacé est la cause la plus fréquente d'un « espace disque erroné sur la facture ».

## Le journal d'activité

Chaque action importante et chaque erreur sont inscrites dans **Utilities → Logs → Activity Log**, avec le préfixe `SmarterMail`, par exemple :

```
SmarterMail [toggledkim] DKIM enabled via rollover for example.com — selector: aj8DF56DD380597BE
SmarterMail: module updated 2.0.0 → 2.0.1 (11 file(s); backup of the previous installation: …)
SmarterMail [plans] Product #212: plan #1 moved to the "Plan" setting
```

Commencez par là quand quelque chose ne se comporte pas comme prévu. Pour le détail des échanges avec l'API, activez temporairement *Utilities → Logs → Module Log* : les requêtes et réponses échangées avec SmarterMail y sont consignées.

## Où chaque réglage s'applique

| Moment | Ce que le module lit |
|---|---|
| **Create** | Forfait : *Domains path*, *Outbound IP*, *Number of email accounts*, *Maximum disk space* |
| **Change Package** | Forfait du nouveau produit : *Number of email accounts*, *Maximum disk space*, *Outbound IP* |
| **Terminate** | Forfait : *Delete the mail data on termination* |
| **Cron quotidien** | L'espace disque en direct dans SmarterMail |
| **Facture** | Forfait : *Billing type*, *Billing tranche*, *Maximum disk space*, prix des protocoles, *Billing threshold* ; le prix du produit |
| **Espace client** | Forfait : offre des protocoles, nombre d'alias de domaine, taille maximale d'une boîte, champs DNS ; réglages globaux : politique de mot de passe, serveurs de noms |

Modifier un forfait ne réécrit pas les domaines qui existent déjà dans SmarterMail : les limites et l'IP de sortie s'appliquent à *Create* et à *Change Package*. Les réglages de facturation et de l'espace client s'appliquent immédiatement.

## Administrateurs et permissions

- Le module complémentaire **SmarterMail — Plans** est visible pour les rôles d'administrateur cochés dans *Configuration → System Settings → Addon Modules → Configure*.
- Les écrans d'administration, les messages et les entrées de journal du module sont en **anglais**. Les factures et l'espace client suivent la langue de chaque client.
