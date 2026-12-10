---
title: Forfaits et réglages globaux
description: Comment créer des forfaits SmarterMail dans WHMCS — chaque champ et ce qu'il implique pour la facturation, les clients et la délivrabilité —, les réglages globaux et des exemples de forfaits prêts à l'emploi.
---

# Forfaits et réglages globaux

Un produit SmarterMail dans WHMCS n'a **qu'un seul réglage de module : son forfait**. Tout ce qui définit l'offre vit dans le forfait : le mode de facturation, les limites de disque et de boîtes, les protocoles que les clients peuvent activer et leur prix, les enregistrements DNS vérifiés par l'espace client, et ce qui se passe à la résiliation.

Les forfaits se gèrent dans **Addons → SmarterMail — Plans**. Plusieurs produits peuvent partager le même forfait : modifiez-le une fois et tous les produits qui l'utilisent suivent, pour les nouveaux services comme pour les existants.

Cette page couvre :

- la [gestion des forfaits](#gestion-des-forfaits) ;
- les quatre sections d'un forfait : [Quota and limits](#quota-and-limits-quota-et-limites), [MAPI and EAS protocols](#mapi-and-eas-protocols-protocoles), [DNS](#dns), [Server](#server-serveur) ;
- les [réglages globaux](#reglages-globaux), communs à tous les forfaits ;
- des [exemples de forfaits](#exemples-de-forfaits), prêts à reproduire.

> **Les écrans d'administration sont en anglais.** Chaque champ est donc nommé ici par son libellé exact. L'espace client s'affiche en français ou en anglais selon la langue de chaque client.

## Gestion des forfaits

L'onglet **Plans** liste vos forfaits avec leur type de facturation, l'espace disque maximal, la taille maximale d'une boîte et le nombre de produits qui utilisent chacun d'eux.

![La liste des forfaits](img/plans-list.png)

- **Create a plan** ouvre un forfait vide. Donnez-lui un nom que votre équipe reconnaîtra (les clients ne le voient jamais), remplissez les sections, puis cliquez sur **Create the plan**.
- **Edit** ouvre un forfait existant. Les changements s'appliquent immédiatement à tous les produits qui l'utilisent. Les limites de disque, le plafond de boîtes et l'IP de sortie sont transmis à SmarterMail la prochaine fois qu'un service est créé ou change de produit ; les réglages de facturation s'appliquent dès la prochaine facture.
- Le bouton de **suppression** est désactivé tant qu'un produit utilise le forfait : choisissez d'abord un autre forfait sur ces produits. Un produit sans forfait ne peut plus être provisionné ni facturé.
- **Expand all / Collapse all** ouvre ou ferme d'un coup les quatre sections de l'éditeur.

## Quota and limits (quota et limites)

La première section définit **ce qui est facturé** et **jusqu'où le client peut aller**.

![Éditeur de forfait — Quota and limits](img/plan-editor-quota.png)

| Champ | Défaut | Ce qu'il fait, et ce qu'il implique |
|---|---|---|
| **Plan name** | — | Nom interne, affiché dans la liste des forfaits et dans le menu *Plan* du produit. |
| **Billing type** | Usage-based | **Usage-based** (à l'usage) : le prix mensuel du produit est facturé **une fois par tranche entamée** d'espace disque utilisé, jusqu'à l'espace maximal. **Flat** (fixe) : le prix du produit, tel quel, quel que soit l'usage. Dans les deux cas, l'espace maximal est appliqué dans SmarterMail. Voir [Modèle de facturation](billing.md). |
| **Billing tranche (GB)** | `10` | *À l'usage seulement.* La taille d'une tranche de facturation. Avec `10` et un prix de produit de 6,00 $, un domaine qui utilise 21 Go paie 3 tranches, soit 18,00 $. Des tranches plus petites suivent l'usage de plus près ; des tranches plus grandes donnent des factures plus prévisibles. |
| **Maximum disk space (GB)** | `0` | `0` = illimité. Sinon, appliqué dans SmarterMail comme limite de taille du domaine : SmarterMail refuse le nouveau courrier au-delà. À l'usage, il **plafonne aussi la facture** : un client n'est jamais facturé au-delà des tranches qu'il contient. |
| **Max disk space per mailbox (GB)** | `0` | `0` = illimité. La taille maximale qu'un client peut donner à une boîte. Une boîte demandée « illimitée » dans l'espace client reçoit cette taille. |
| **Number of email accounts** | `0` | `0` = illimité. Le nombre de boîtes que le domaine peut contenir, appliqué quand le client en crée une. Pratique pour des offres par paliers (5, 10, 25 boîtes…). |
| **Number of domain aliases** | `0` | `0` = la fonction est **masquée** dans l'espace client. Sinon, le nombre d'[alias de domaine](client-area.md#alias-de-domaine) que le client peut ajouter (un autre nom de domaine qui livre dans les mêmes boîtes, par exemple `example.ca` → `example.com`). La limite est vérifiée par le serveur, pas seulement par la page. |

> Le **prix** lui-même n'est pas dans le forfait : c'est le prix mensuel du produit, dans son onglet *Pricing*. Pour un forfait à l'usage, saisissez le prix d'**une seule tranche**.

## MAPI and EAS protocols (protocoles)

Cette section décide si les clients peuvent activer **ActiveSync (EAS)**, qui synchronise courriel, calendrier et contacts sur téléphones et tablettes, et **MAPI/Exchange**, utilisé par Outlook en mode Exchange. Elle fixe aussi le prix de chacun.

![Éditeur de forfait — MAPI and EAS protocols](img/plan-editor-protocols.png)

| Champ | Défaut | Ce qu'il fait, et ce qu'il implique |
|---|---|---|
| **Offer ActiveSync (EAS) to clients** | coché | Coché : la case EAS apparaît quand un client crée ou modifie une boîte. Décoché : masquée ; vous seul pouvez activer EAS, directement dans SmarterMail. |
| **Offer MAPI/Exchange to clients** | coché | Même chose, pour MAPI. |
| **EAS price / mailbox / month** | `0.00` | Ajouté à la facture pour chaque boîte où EAS est activé. `0` = EAS est gratuit. |
| **MAPI price / mailbox / month** | `0.00` | Ajouté pour chaque boîte où MAPI est activé. `0` = MAPI est gratuit. |
| **Combined EAS+MAPI / month** | `0.00` | Tarif réduit pour une boîte qui a **les deux**. Il **remplace** les deux prix séparés. `0` = les deux prix s'additionnent. |
| **Billing threshold (days)** | `0` | Durée minimale pendant laquelle un protocole doit avoir été activé dans la période avant d'être facturé. `0` = facturer ce qui est activé au moment où la facture est créée. |

**L'offre et le prix sont indépendants.** Les cases *Offer* contrôlent ce que le client **voit** ; les prix contrôlent ce qui est **facturé**. Par exemple :

- offert, prix `0` : une fonction gratuite que le client active lui-même ;
- offert, prix fixé : une option payante en libre-service, le cas le plus courant ;
- non offert, prix fixé : une option payante que vous activez sur demande, directement dans SmarterMail. Elle est facturée de la même façon.

**Ce qu'implique le seuil de facturation.** À lire avant de le régler au-dessus de `0` :

- **Le temps est cumulatif.** Activé 12 heures, désactivé, puis réactivé 12 heures = 1 jour : facturable avec un seuil de `1`. Un bref essai sous le seuil n'est pas facturé.
- **Facturé une fois par période**, peu importe le nombre de fois où le client active et désactive le protocole.
- **Supprimer la boîte n'évite pas les frais.** Une boîte qui a franchi le seuil, puis a été supprimée, figure quand même sur la facture suivante avec ses dates d'utilisation.
- Le client voit la règle dans le formulaire de la boîte (« *Si désactivé en moins de 1 jour(s), aucun frais ne s'applique* ») et la mention **Période de grâce en cours** dans son détail de facturation tant que le seuil n'est pas atteint.

> Cette section disparaît de l'éditeur, et EAS/MAPI disparaissent de l'espace client, quand le [réglage global](#reglages-globaux) *The SmarterMail server offers EAS / MAPI* est décoché. Les prix saisis sont conservés.

## DNS

L'espace client vérifie les enregistrements DNS de chaque client et affiche un état vert ou rouge pour **SPF, DKIM, Autodiscover et DMARC**, avec les enregistrements exacts à ajouter. Cette section lui indique quoi attendre.

![Éditeur de forfait — DNS](img/plan-editor-dns.png)

### SPF

| Champ | Défaut | Ce qu'il fait |
|---|---|---|
| **Primary SPF mechanism** | *(vide)* | Le mécanisme que les clients doivent ajouter à leur enregistrement SPF, par exemple `include:spf.mail.example.net` ou `ip4:203.0.113.25`. C'est celui affiché et recommandé dans l'espace client. |
| **Secondary SPF mechanisms** | *(vide)* | D'autres mécanismes **acceptés comme valides**, séparés par des virgules. Ils ne sont jamais montrés aux clients. |

Le SPF est valide quand l'enregistrement du domaine contient le mécanisme principal **ou** un mécanisme secondaire. Utilisez les secondaires pendant une **migration** ou avec **plusieurs serveurs d'envoi**, pour que les clients qui ont encore l'ancienne valeur ne soient pas signalés en erreur.

### Autodiscover

Autodiscover permet à Outlook, Apple Mail et aux téléphones de se configurer à partir de la seule adresse courriel. L'espace client vérifie deux enregistrements : un **CNAME** (ou A) sur `autodiscover.<domaine>` et un enregistrement **SRV** `_autodiscover._tcp.<domaine>` sur le port 443.

| Champ | Défaut | Ce qu'il fait |
|---|---|---|
| **Autodiscover host** | *(vide)* | La cible attendue de `autodiscover.<domaine>`. Vide = le **Hostname** du serveur dans WHMCS. |
| **Autodiscover SRV target** | *(vide)* | La cible attendue de l'enregistrement SRV (port 443). Vide = le même Hostname. |

### DMARC

| Champ | Défaut | Ce qu'il fait |
|---|---|---|
| **Check / suggest DMARC** | coché | Affiche la carte DMARC et vérifie l'enregistrement `_dmarc.<domaine>`. Décochez-le pour les produits où DMARC n'est pas pertinent : un enregistrement absent n'est alors plus signalé comme un problème. |
| **Suggested DMARC policy** | `none` | La politique présélectionnée dans le générateur DMARC du client. `none` = observation seulement (le départ prudent), `quarantine` = le courrier suspect va aux indésirables, `reject` = le courrier suspect est refusé. |

### DKIM

DKIM n'a pas de réglage dans le forfait. Le module tente d'activer la signature DKIM à la création du domaine, et chaque client peut l'activer ou la désactiver depuis l'espace client, qui affiche alors l'enregistrement à publier. Voir [Espace client → Enregistrements DNS](client-area.md#enregistrements-dns).

## Server (serveur)

Comment le domaine est créé sur SmarterMail, et ce qui se passe à la résiliation.

![Éditeur de forfait — Server](img/plan-editor-server.png)

| Champ | Défaut | Ce qu'il fait, et ce qu'il implique |
|---|---|---|
| **Domains path** | `C:\SmarterMail\Domains\` | L'emplacement des fichiers du domaine sur le serveur SmarterMail. Le nom du domaine est ajouté à la fin (`…\Domains\example.com`). Il doit s'agir d'un chemin valide **sur ce serveur**, sinon *Create* échoue. Sur un serveur SmarterMail **Linux**, saisissez un chemin qui commence par `/`, en général `/var/lib/smartermail/domains/` (le domaine va alors dans `…/domains/example.com`). |
| **Outbound IP** | `default` | L'adresse IP utilisée pour envoyer le courrier de ce domaine. `default` = l'adresse par défaut du serveur. Saisissez une IP précise si vous vendez des **IP d'envoi dédiées** (pensez à l'inclure dans le mécanisme SPF). |
| **Delete the mail data on termination** | coché | À la résiliation (*Terminate*) : coché, le domaine **et tout son courrier** sont supprimés de SmarterMail ; décoché, le domaine est retiré, mais ses **fichiers restent sur le disque**, pour votre propre archivage ou une période de grâce. Ces fichiers continuent d'occuper de l'espace jusqu'à ce que vous les supprimiez. |

## Réglages globaux

L'onglet **Global settings** regroupe les réglages communs à tous les forfaits.

![Réglages globaux](img/global-settings.png)

### Le serveur SmarterMail offre EAS / MAPI

Décochez *The SmarterMail server offers EAS / MAPI* si votre licence SmarterMail n'inclut pas ActiveSync ou MAPI. La section EAS/MAPI disparaît alors de l'éditeur de forfait et de l'espace client, partout. Les prix des forfaits sont conservés, au cas où vous la réactiveriez plus tard.

### Politique de mot de passe (toutes les boîtes)

*Password policy (all mailboxes)* : les règles appliquées chaque fois qu'un client crée une boîte ou change son mot de passe, pour **tous les forfaits** : **Minimum length** (longueur minimale) et l'exigence d'une **majuscule**, d'une **minuscule**, d'un **chiffre** ou d'un **caractère spécial**. L'espace client affiche ces règles en direct, et refuse aussi un mot de passe qui contient le nom d'utilisateur de l'adresse ou le nom de domaine.

> **Gardez-la identique à celle de SmarterMail.** SmarterMail applique ses propres exigences de mot de passe, réglées par l'administrateur système dans SmarterMail. Si les deux diffèrent, un mot de passe accepté par l'espace client peut être refusé par SmarterMail, ou l'inverse.

### Serveurs de noms (présélection de l'onglet du guide DNS)

Le [guide DNS](client-area.md#guide-dns) de l'espace client compte un onglet pour **cPanel**, **Plesk**, votre **propre gestionnaire DNS** (*Espace client*) et **tout autre fournisseur**. Quand un client l'ouvre, le module regarde les enregistrements NS du domaine et ouvre l'onglet correspondant. Inscrivez ici, un par ligne, les serveurs de noms de chacune de vos plateformes.

Ces listes servent seulement à choisir l'onglet ouvert en premier ; elles n'ont aucun autre effet. Videz une liste pour revenir aux valeurs par défaut, et remplacez celles-ci par vos propres serveurs de noms.

## Exemples de forfaits

Les exemples ci-dessous couvrent les offres les plus courantes. Créez-les dans **Addons → SmarterMail — Plans**, puis associez chacun à un produit. Les montants sont calculés comme décrit dans [Modèle de facturation](billing.md).

### Exemple 1 : courriel d'affaires facturé à l'usage

Le domaine paie l'espace qu'il utilise, avec les protocoles en options payantes.

| Section | Champ | Valeur |
|---|---|---|
| Quota and limits | Billing type | Usage-based |
| | Billing tranche (GB) | `10` |
| | Maximum disk space (GB) | `100` |
| | Max disk space per mailbox (GB) | `25` |
| | Number of email accounts | `0` (illimité) |
| | Number of domain aliases | `2` |
| MAPI and EAS | Offer EAS / Offer MAPI | coché / coché |
| | EAS / MAPI / Combined | `2.00` / `3.00` / `4.50` |
| | Billing threshold (days) | `1` |
| DNS | Primary SPF mechanism | `include:spf.mail.example.net` |
| | Check / suggest DMARC | coché, politique `none` |
| Produit | Prix mensuel | **6,00 $** (une tranche de 10 Go) |

Un client qui utilise **21 Go** avec trois boîtes (une avec EAS et MAPI, une avec EAS seulement, une sans) reçoit :

| Ligne de facture | Montant |
|---|---|
| Hébergement courriel : 21,00 Go utilisés · 3 tranches de 10 Go × 6,00 $ | 18,00 $ |
| EAS + MAPI/Exchange : 1 boîte × 4,50 $ | 4,50 $ |
| ActiveSync (EAS) : 1 boîte × 2,00 $ | 2,00 $ |
| **Total** | **24,50 $** |

La ligne d'espace ne dépasse jamais 10 tranches (60,00 $), puisque le domaine ne peut pas stocker plus de 100 Go.

### Exemple 2 : forfait de départ à prix fixe

Une offre simple et prévisible pour les petites entreprises, sans option payante.

| Section | Champ | Valeur |
|---|---|---|
| Quota and limits | Billing type | Flat |
| | Maximum disk space (GB) | `10` |
| | Max disk space per mailbox (GB) | `2` |
| | Number of email accounts | `5` |
| | Number of domain aliases | `0` (fonction masquée) |
| MAPI and EAS | Offer EAS / Offer MAPI | décoché / décoché |
| | Prix | `0.00` |
| Produit | Prix mensuel | **4,99 $** |

Chaque facture est de 4,99 $. SmarterMail refuse le nouveau courrier quand le domaine atteint 10 Go, et l'espace client refuse une sixième boîte. Les clients ne voient pas les options EAS et MAPI.

### Exemple 3 : forfait haut de gamme, Exchange inclus

Outlook en mode Exchange et la synchronisation mobile inclus dans le prix, pour un forfait fixe plus élevé.

| Section | Champ | Valeur |
|---|---|---|
| Quota and limits | Billing type | Flat |
| | Maximum disk space (GB) | `50` |
| | Max disk space per mailbox (GB) | `10` |
| | Number of email accounts | `10` |
| | Number of domain aliases | `1` |
| MAPI and EAS | Offer EAS / Offer MAPI | coché / coché |
| | EAS / MAPI / Combined | `0.00` / `0.00` / `0.00` |
| DNS | Suggested DMARC policy | `quarantine` |
| Produit | Prix mensuel | **19,99 $** |

Les clients activent eux-mêmes EAS et MAPI sur n'importe quelle boîte, sans frais supplémentaires ; la facture reste à 19,99 $.

### Exemple 4 : MAPI sur demande

Vous voulez facturer Outlook/Exchange, mais garder la main sur qui l'obtient. Partez de l'exemple 1 et changez :

| Champ | Valeur |
|---|---|
| Offer MAPI/Exchange to clients | décoché |
| MAPI price / mailbox / month | `3.00` |

Les clients ne voient plus la case MAPI et doivent vous en faire la demande. Quand vous activez MAPI sur une boîte directement dans SmarterMail, la facture suivante le facture comme toute autre boîte MAPI. Pour une boîte qui avait déjà un protocole avant l'installation du module, utilisez **Sync MAPI/EAS** sur le service afin que son usage soit suivi depuis le début de la période (voir [Administration](admin.md#commandes-du-module)).

### Exemple 5 : migration vers un nouveau serveur d'envoi

Vous remplacez `mail-old.example.net` par `mail.example.net`. Pendant la transition, les clients qui n'ont pas encore mis à jour leur SPF ne doivent pas voir d'état rouge.

| Champ | Valeur |
|---|---|
| Primary SPF mechanism | `include:spf.mail.example.net` |
| Secondary SPF mechanisms | `include:spf.mail-old.example.net, ip4:198.51.100.10` |

L'espace client recommande seulement le nouveau mécanisme, mais accepte l'un ou l'autre comme valide. Videz le champ secondaire une fois la migration terminée.

### À l'usage ou à prix fixe ?

| | À l'usage (Usage-based) | Prix fixe (Flat) |
|---|---|---|
| Facture | Suit l'espace réel, par tranche | Toujours la même |
| Espace maximal | Facultatif ; plafonne l'espace et la facture | Généralement fixé : c'est ce que le client achète |
| Idéal pour | Entreprises en croissance, archivage, grosses boîtes | Petits forfaits, revendeurs qui vendent un prix fixe |
| À expliquer au client | La taille et le prix d'une tranche | La limite d'espace |

Les deux types peuvent offrir EAS et MAPI moyennant un prix, gratuitement, ou pas du tout.
