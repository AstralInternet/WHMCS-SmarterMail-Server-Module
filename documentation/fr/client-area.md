---
title: Espace client
description: Ce que vos clients peuvent faire depuis l'espace client WHMCS — tableau de bord, vérifications et guide DNS, boîtes, alias, redirections, répondeur automatique, alias de domaine et webmail.
---

# Espace client

Vos clients gèrent tout leur domaine courriel depuis la page du service dans l'espace client WHMCS (*Mes services → leur service courriel*). Ils n'ont jamais besoin de se connecter à l'administration de SmarterMail.

L'espace client s'affiche en **français ou en anglais**, selon la langue choisie par le client dans WHMCS. Ce qui apparaît dépend du [forfait](configuration.md) du produit : les options de protocoles, le bloc des alias de domaine et les limites en viennent.

> Les captures de cette page proviennent d'un domaine de démonstration, `example.com`, qui utilise le forfait de l'[exemple 1](configuration.md#exemple-1-courriel-daffaires-facture-a-lusage).

## Tableau de bord

Le haut de la page résume le service.

![Le tableau de bord du client](img/client-dashboard.png)

**Statistiques**

- Les **Go utilisés**, et le prix d'espace qui en découle (par exemple *1 Tranche de 10 Go × 6,00 $*).
- **Quota disque** : l'usage par rapport à l'espace maximal du forfait, avec une barre de progression.
- Le nombre d'**adresses courriel** et d'**alias**.
- Pour chaque protocole utilisé, le nombre de boîtes et leur coût mensuel, puis le **total des protocoles**.

**Information du service**

- État, date de début, cycle, prochaine échéance et mode de paiement.
- **Montant** : le total mensuel estimé, réparti entre l'espace et les protocoles. Le bouton ⓘ ouvre le **détail de facturation**, ligne par ligne, pour la période en cours (voir [Modèle de facturation](billing.md#ce-que-voit-le-client-avant-la-facture)).

## Enregistrements DNS

La carte DNS vérifie les quatre enregistrements qui déterminent si le courrier du client est bien livré et si ses logiciels de courriel se configurent seuls.

![La carte Enregistrements DNS](img/client-dns-card.png)

- L'en-tête affiche une pastille par enregistrement : verte quand il est correct, rouge quand il manque ou est erroné. **Actualiser** vérifie de nouveau tout de suite ; sinon, les résultats sont conservés quelques minutes.
- Chaque carte indique le résultat et ce qui est attendu :

| Carte | Ce qui est vérifié | Réglé par |
|---|---|---|
| **SPF** | L'enregistrement SPF du domaine contient le mécanisme requis (ou un mécanisme secondaire accepté) | Les champs SPF du forfait |
| **DKIM** | La signature DKIM est activée dans SmarterMail et sa clé publique est publiée | Le client, avec l'interrupteur de la carte |
| **Autodiscover** | `autodiscover.<domaine>` (CNAME ou A) et `_autodiscover._tcp.<domaine>` (SRV, port 443) pointent vers l'hôte attendu | Les champs Autodiscover du forfait (ou le nom d'hôte du serveur) |
| **DMARC** | Un enregistrement `_dmarc.<domaine>` existe | Les champs DMARC du forfait |

**Voir / Configurer** ouvre le détail de chaque enregistrement, avec des boutons de copie :

![La fenêtre Enregistrements DNS](img/client-dns-records.png)

- **Clé DKIM** : le nom de l'enregistrement (`<sélecteur>._domainkey.<domaine>`) et la valeur TXT à publier. Une fois l'enregistrement dans le DNS, SmarterMail le valide et commence à signer.
- **Enregistrement SPF** : l'enregistrement complet à ajouter. Si le domaine a déjà un enregistrement SPF, la fenêtre l'affiche et demande au client d'y ajouter le mécanisme plutôt que d'en créer un second.
- **Autodiscover** : les valeurs CNAME et SRV, chacune avec son état.
- **DMARC** : l'enregistrement actuel et le **Générateur DMARC**, qui compose un enregistrement à partir d'une politique (présélectionnée selon le forfait), d'une politique pour les sous-domaines, des modes d'alignement et d'un pourcentage.

L'**interrupteur DKIM** de la carte DKIM active ou désactive la signature pour tout le domaine, après confirmation.

## Guide DNS

**Comment configurer vos enregistrements DNS** ouvre des instructions pas à pas, adaptées à l'endroit où le DNS du client est hébergé :

![Le guide DNS](img/client-dns-guide.png)

- Des onglets pour **cPanel**, **Plesk**, votre **Espace client** (votre propre gestionnaire DNS) et **Autre / Générique** (tout registraire ou fournisseur DNS).
- Le bon onglet s'ouvre de lui-même, selon les serveurs de noms du domaine et les listes des [réglages globaux](configuration.md#serveurs-de-noms-preselection-de-longlet-du-guide-dns).
- Chaque onglet donne les valeurs exactes pour ce domaine, prêtes à copier, et prévient le piège le plus courant : ne jamais créer un second enregistrement SPF.

## Comptes courriel

La liste montre toutes les adresses du domaine.

![La liste des comptes courriel](img/client-mailboxes.png)

- **Recherchez** par adresse, alias ou redirection, triez par colonne et choisissez le nombre de lignes par page.
- Pour chaque adresse : ses **alias**, sa **redirection**, l'**espace** utilisé et les badges **EAS** / **MAPI/Exchange**.
- L'icône distingue une **boîte courriel** d'une **redirection autonome**.
- **Gérer** ouvre l'adresse.
- **+ Courriel** crée une boîte, **Redirection** crée une redirection. *Ajouter une adresse courriel* est aussi offert dans le menu *Actions* de la page.

### Créer une boîte

![Création d'une boîte](img/client-add-mailbox.png)

| Champ | Ce qu'il fait |
|---|---|
| **Adresse courriel** | La partie avant le `@`. Lettres, chiffres, points, tirets et traits de soulignement. |
| **Mot de passe** et **Confirmer** | Vérifiés en direct selon la [politique de mot de passe](configuration.md#politique-de-mot-de-passe-toutes-les-boites). Le bouton 🔀 génère un mot de passe robuste, et le bouton 👁 l'affiche. Le mot de passe ne peut pas contenir le nom d'utilisateur ni le nom de domaine. |
| **Alias de cette adresse** | D'autres noms qui livrent dans cette boîte, par exemple `info@` vers `alex@`. |
| **Redirection (Forwarding)** | Des adresses qui reçoivent une copie du courrier entrant. *Conserver l'expéditeur et les destinataires d'origine* préserve les en-têtes d'origine ; *Supprimer après transfert* ne garde aucune copie dans la boîte. |
| **Limite d'espace (Mo)** | La taille de la boîte. `0` = illimité, qui devient la taille maximale d'une boîte du forfait si celui-ci en fixe une. |
| **ActiveSync (EAS)** / **MAPI/Exchange** | Affichés seulement si le forfait les offre. La note en dessous rappelle la règle de facturation et, quand les deux sont cochés, le prix groupé et l'économie. |

La création est refusée une fois le nombre de comptes courriel du forfait atteint.

### Gérer une boîte

![Gestion d'une boîte](img/client-edit-mailbox.png)

- **Ouvrir le webmail** connecte le client au webmail SmarterMail de cette boîte, dans un nouvel onglet, sans saisir de mot de passe.
- La **barre d'utilisation** montre l'espace utilisé par rapport à la limite de la boîte.
- **Alias**, **Redirection** et **Paramètres** (taille, EAS, MAPI) fonctionnent comme à la création. Cliquez sur **Sauvegarder** pour appliquer.
- **Répondeur automatique** : activez une réponse d'absence avec un objet et un message, choisissez de répondre seulement au courrier adressé directement à la boîte et quels expéditeurs externes la reçoivent (aucun, contacts connus ou tout le monde, avec un message distinct facultatif), et limitez-la au besoin à une plage de dates.
- **Mot de passe** change le mot de passe de la boîte.
- **Supprimer** retire la boîte et son courrier, après confirmation. Si elle avait EAS ou MAPI au-delà du seuil de facturation, ils figurent quand même sur la facture suivante (voir [Modèle de facturation](billing.md#le-seuil-de-facturation)).

### Redirections

Une redirection transfère le courrier envoyé à une adresse, sans créer de boîte. Elle peut livrer à des adresses du domaine comme à des adresses externes.

![Création d'une redirection](img/client-add-redirect.png)

Saisissez le **nom de la redirection**, ajoutez une ou plusieurs **adresses de destination** (Entrée ou **+** après chacune), puis cliquez sur **Créer la redirection**.

## Alias de domaine

Affiché seulement quand le forfait permet au moins un alias de domaine. Un alias de domaine fait aussi recevoir aux boîtes du domaine le courrier envoyé à un autre nom de domaine : avec l'alias `example.ca`, le courrier envoyé à `alex@example.ca` arrive dans `alex@example.com`.

![Le bloc Alias de domaine](img/client-domain-aliases.png)

- Le compteur indique le nombre d'alias utilisés par rapport à la limite du forfait ; la limite est vérifiée par le serveur.
- **+ Alias de domaine** demande le nom de domaine.
- Les **enregistrements MX du domaine alias doivent déjà pointer vers votre serveur de courriel** : sinon, SmarterMail refuse l'alias et le client voit un message l'invitant à corriger d'abord ses MX.

## Ce que le client ne peut pas faire

Le client gère ce qui se trouve **dans** son domaine : boîtes, alias, redirections et DNS. La création, la suspension ou la résiliation du domaine lui-même, les limites et les prix du forfait, et les réglages du serveur restent entre vos mains (voir [Administration](admin.md)).

## Adapter l'espace client

Les gabarits de l'espace client (`modules/servers/smartermail/templates/*.tpl`, `.css`, `.js`) et les fichiers de langue (`modules/servers/smartermail/lang/english.php`, `french.php`) sont livrés **non encodés** : vous pouvez ajuster les textes, les couleurs ou la mise en page à votre image.

> Les mises à jour remplacent ces fichiers. Conservez une copie de vos modifications (ou un diff) et réappliquez-les après chaque mise à jour.
