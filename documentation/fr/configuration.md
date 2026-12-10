---
title: Configuration du produit
description: Un produit SmarterMail n'a qu'un réglage, son forfait. Ce que fait chaque champ du forfait, et ce qu'il implique pour la facturation, les clients et la délivrabilité.
---

# Configuration du produit — le forfait

Un produit SmarterMail n'a **qu'un seul réglage de module : son forfait** (Configuration → Products/Services → votre produit → *Module Settings* → **Plan**). Tout le reste — tarifs, limites de disque et de boîtes, vérifications DNS, résiliation — se définit dans le **forfait**, créé dans **Addons → SmarterMail — Plans**. Plusieurs produits peuvent partager le même forfait.

Cette page documente chaque champ du forfait **et son implication** — ce que choisir une valeur fait réellement à la facturation, à ce que les clients peuvent faire, et aux vérifications de délivrabilité.

> **L'administration du module est en anglais.** Chaque champ est nommé ici par le libellé exact qu'affiche l'éditeur de forfait ; l'espace client, lui, reste en français et en anglais selon la langue du client.

> **Pas de forfait, pas de service.** Un produit sans forfait ne peut pas être provisionné : *Create* est refusé avec un message. Ses factures restent au prix du produit, sans détail d'usage ni lignes EAS/MAPI, et une entrée est écrite au journal d'activité. Un forfait utilisé par un produit ne peut pas être supprimé.

> **Mise à jour depuis 1.x.** Jusqu'en 1.x, le produit avait 23 réglages individuels et le forfait était le 24e. En 2.0, ces 23 réglages disparaissent et le forfait est le seul. Le module y reporte automatiquement le forfait de chaque produit à la première ouverture de la page de l'addon après la mise à jour (ou au cron quotidien suivant). Un produit qui n'avait pas de forfait doit en recevoir un.

---

## Facturation

Section *Quota and limits* du forfait. Ces champs définissent *ce qui* est facturé ; le [Modèle de facturation](billing.md) explique *comment* la facture est assemblée.

| Champ | Défaut | Ce qu'il fait — et l'implication |
|---|---|---|
| **Billing type** | Usage-based | **Usage-based** (à l'usage) — le prix récurrent du produit est facturé **une fois par tranche entamée** d'usage disque, plafonné à l'espace maximum. **Flat** (fixe) — le prix du produit tel quel ; l'espace maximum est imposé par SmarterMail, qui refuse tout dépassement. |
| **Billing tranche (GB)** | `10` | *(À l'usage seulement.)* Taille d'un incrément d'usage disque. *Implication :* avec `10` et un prix de `6,00 $`, un client à 21 Go est facturé 3 tranches = `18,00 $`, affiché *« 21.00 Go utilisés sur 30 Go facturés »*. Des tranches plus petites = granularité plus fine mais plus de sauts. |
| **Maximum disk space (GB)** | `0` | `0` = illimité. Poussé à SmarterMail comme limite de taille du domaine. *Implication :* à l'usage, il plafonne aussi la facturation — un client n'est jamais facturé au-delà. |

> Le **prix** récurrent vit dans l'onglet *Pricing* du produit, pas dans le forfait — le forfait ne fixe que **la taille de tranche, les limites et les tarifs d'options**.

## Limites

Même section, *Quota and limits*.

| Champ | Défaut | Ce qu'il fait — et l'implication |
|---|---|---|
| **Max disk space per mailbox (GB)** | `0` | `0` = illimité. Plafonne la taille qu'un client peut donner à une boîte ; une demande « illimitée » depuis l'espace client devient ce plafond. |
| **Number of email accounts** | `0` | `0` = illimité. Plafond de boîtes du domaine, appliqué à la création des boîtes — permet des offres par paliers (ex. un produit « 5 boîtes »). |
| **Number of domain aliases** | `0` | Combien d'**alias de domaine** le client peut ajouter depuis l'espace client. Un alias de domaine permet aux boîtes du domaine principal de recevoir aussi le courrier adressé à **un autre nom de domaine** (ex. `client.ca` → `client.com`). *Implication :* `0` **masque entièrement la fonction** ; `N > 0` permet au client d'en ajouter jusqu'à N. La limite est vérifiée côté serveur (PHP) : impossible de la contourner depuis le navigateur. |

---

## Protocoles EAS / MAPI

Section *MAPI and EAS protocols* du forfait. Elle est masquée quand **Plans → Global settings** indique que votre licence SmarterMail n'inclut pas ActiveSync/MAPI : les offres sont alors masquées partout, et les prix sont conservés.

| Champ | Défaut | Ce qu'il fait — et l'implication |
|---|---|---|
| **Offer ActiveSync (EAS) to clients** | coché | **coché** → la case EAS apparaît quand un client crée/modifie une boîte ; **décoché** → elle est masquée et seul un admin peut activer EAS (via SmarterMail ou l'admin WHMCS). |
| **Offer MAPI/Exchange to clients** | coché | Pareil, pour MAPI. |
| **EAS price / mailbox / month** | `0.00` | Frais mensuels ajoutés **par boîte ayant EAS activé** (une ligne de facture chacune). `0` = EAS n'est pas facturé. |
| **MAPI price / mailbox / month** | `0.00` | Frais mensuels par boîte ayant MAPI (Outlook en mode Exchange) activé. `0` = MAPI n'est pas facturé. |
| **Combined EAS+MAPI / month** | `0.00` | Tarif réduit quand une boîte a **les deux**, EAS et MAPI. *Implication :* il **remplace** les deux prix séparés (pas de cumul). `0` = facturer les deux prix séparés même en combinaison. |

> **Pourquoi l'offre est séparée du prix :** vous pouvez *offrir EAS gratuitement* (offert, prix `0`), ou *facturer EAS sans laisser les clients l'activer eux-mêmes* (non offert, prix fixé, l'admin l'active manuellement). Les cases d'offre contrôlent la **visibilité dans l'interface** ; les prix contrôlent la **facturation**.

## Seuil de facturation EAS / MAPI

| Champ | Défaut | Ce qu'il fait |
|---|---|---|
| **Billing threshold (days)** | `0` | Jours **cumulatifs** minimum d'activation d'un protocole dans la période de facturation avant qu'il soit facturé pour ce mois. |

**Implications — à lire avant de changer :**

- **Temps cumulatif.** Actif 12 h + désactivé + réactivé 12 h = 1 jour → facturable au seuil `1`. Les brefs essais sous le seuil ne sont **pas** facturés.
- **Idempotent.** Une boîte/protocole est facturée **une seule fois par période**, même si basculée plusieurs fois.
- **Les boîtes supprimées sont quand même facturées.** Si une boîte a franchi le seuil puis est supprimée, elle est **quand même facturée** sur la prochaine facture avec la plage de dates (*« Actif du jj-mmm au jj-mmm »*) — un client ne peut donc pas éviter les frais en activant, utilisant, puis supprimant.
- **`0` = facturation en direct.** Facture selon l'**état au moment de la facture** (ce qui est activé à la génération).

---

## DNS

Section *DNS* du forfait. Le guide DNS de l'espace client vérifie les enregistrements du client et affiche un statut vert/rouge pour chacun.

### SPF

| Champ | Défaut | Ce qu'il fait |
|---|---|---|
| **Primary SPF mechanism** | *(vide)* | Le mécanisme que le client **doit ajouter** (ex. `include:mail.example.com` ou `ip4:1.2.3.4`). C'est celui **affiché et recommandé** dans le guide DNS. |
| **Secondary SPF mechanisms** | *(vide)* | Mécanismes supplémentaires **acceptés comme valides**, séparés par des virgules (ex. `include:old-mail.server.com, ip4:203.0.113.5`). |

Le SPF est **valide** si le mécanisme **principal OU n'importe quel secondaire** est trouvé dans le DNS du client. Seul le principal est affiché ; les secondaires servent **uniquement à la validation**. Utilisez-les pendant les **migrations / configurations multi-serveurs**, pour que l'ancien et le nouvel hôte d'envoi soient validés le temps que le client fasse la transition.

### Autodiscover

Le tableau de bord vérifie deux enregistrements pour la configuration automatique d'Outlook / Apple Mail : **CNAME/A** `autodiscover.{domaine}` et **SRV** `_autodiscover._tcp.{domaine}` sur le port **443**.

| Champ | Défaut | Ce qu'il fait — et l'implication |
|---|---|---|
| **Autodiscover host** | *(vide)* | Cible attendue pour `autodiscover.{domaine}`. **Vide → le Hostname du serveur WHMCS.** À changer seulement quand l'Autodiscover doit pointer vers un autre nom (ex. un `mail.example.com` dédié). |
| **Autodiscover SRV target** | *(vide)* | Cible attendue pour l'enregistrement SRV (port 443 imposé). Vide → le Hostname du serveur WHMCS. |

### DMARC

| Champ | Défaut | Ce qu'il fait — et l'implication |
|---|---|---|
| **Check / suggest DMARC** | coché | Affiche la mini-carte DMARC et vérifie l'enregistrement TXT `_dmarc.{domaine}`. Décochez pour les produits où la conformité DMARC est hors sujet — un DMARC absent ne signalera alors pas de problème au client. |
| **Suggested DMARC policy** | `none` | Politique présélectionnée dans le générateur DMARC. **`none`** = observation seulement (le plus sûr pour commencer) ; **`quarantine`** = le courrier suspect va aux indésirables ; **`reject`** = bloqué net. |

---

## Serveur

Section *Server* du forfait — comment le domaine est créé sur SmarterMail.

| Champ | Défaut | Ce qu'il fait — et l'implication |
|---|---|---|
| **Domains path** | `C:\SmarterMail\Domains\` | Où vivent les fichiers du domaine sur le serveur Windows. Le nom du domaine est ajouté (`…\Domains\client.com\`). *Implication :* doit être un chemin valide sur **ce** serveur ; un mauvais chemin fait échouer *Create*. |
| **Outbound IP** | `default` | L'IP d'envoi du courrier sortant de ce domaine. Gardez `default` pour l'IP par défaut du serveur ; mettez une IP précise quand vous vendez des **IP d'envoi dédiées** (impacte SPF/réputation). |

## Résiliation

Même section, *Server*.

| Champ | Défaut | Ce qu'il fait — et l'implication |
|---|---|---|
| **Delete the mail data on termination** | coché | À la *résiliation* : **coché** retire le domaine **et tout son courrier/ses données** de SmarterMail ; **décoché** retire le domaine mais **laisse les fichiers sur disque**. *Implication :* décochez si vous gérez vous-même l'archivage ou voulez une fenêtre de grâce avant suppression manuelle — mais ces fichiers continuent d'occuper du disque jusqu'à leur retrait. Un produit sans forfait garde toujours les fichiers. |

---

## Politique de mot de passe

Pas par forfait : une seule politique pour tout le serveur, dans **Plans → Global settings → Password policy (all mailboxes)** — *Minimum length*, *Require an uppercase letter*, *Require a lowercase letter*, *Require a digit*, *Require a special character*. L'espace client affiche ces règles et les applique quand un mot de passe de boîte est défini ou changé.

> **Gardez-la synchronisée avec SmarterMail.** SmarterMail applique ses **propres** règles de mot de passe (Admin → Configuration → Password Requirements). Si les deux diffèrent, les clients passeront la vérification de l'espace client puis seront rejetés par SmarterMail (ou l'inverse). Utilisez les **mêmes valeurs** des deux côtés.
