---
title: Dépannage et FAQ
description: Solutions aux problèmes les plus fréquents du module WHMCS SmarterMail — installation, licence, approvisionnement, espace client et facturation — et réponses aux questions courantes.
---

# Dépannage et FAQ

La plupart des problèmes laissent une trace dans **Utilities → Logs → Activity Log**, sur des lignes qui commencent par `SmarterMail`. Lisez-les d'abord : elles nomment généralement la cause.

## Installation et licence

### Page blanche ou erreur sans rapport après le téléversement des fichiers

L'**ionCube Loader** est absent ou ne correspond pas à votre version de PHP. Vérifiez *Utilities → System → PHP Info* (cherchez « ionCube »), installez le Loader de votre version exacte de PHP, redémarrez PHP et rechargez la page. Voir [Prérequis](installation.md#1-prerequis).

### Le module complémentaire SmarterMail — Plans n'apparaît pas dans le menu Addons

Activez-le dans *Configuration → System Settings → Addon Modules*, puis cliquez sur **Configure** et cochez votre rôle d'administrateur. Voir [Activer le module complémentaire](installation.md#5-activer-le-module-complementaire).

### Le menu Plan du produit est vide ou ne se charge pas

- Le menu liste les forfaits créés dans *Addons → SmarterMail — Plans* : créez-en un d'abord.
- Si l'onglet *Module Settings* reste sur *Choose a module to load configuration settings*, WHMCS attend peut-être que vous confirmiez votre mot de passe d'administrateur (il le demande sur les pages sensibles). Rechargez la page du produit, confirmez votre mot de passe si on vous le demande, puis rouvrez l'onglet.
- Choisissez toujours le forfait explicitement, puis enregistrez le produit.

### L'activation échoue

Le message nomme la cause : clé inconnue, clé d'un autre produit, clé liée à un autre serveur, clé suspendue ou révoquée. Voir le tableau de [Activer votre licence](installation.md#6-activer-votre-licence). Pour déplacer une clé vers un autre WHMCS, cliquez sur **Réinitialiser le lien serveur** dans votre espace client Astral360.

### La pastille indique « Status unknown »

Le module n'a pas pu joindre `activation.astral360.com` depuis plus de 14 jours, ou la réponse était illisible. Vérifiez que le serveur WHMCS peut ouvrir des connexions HTTPS sortantes vers cette adresse (pare-feu, mandataire). En attendant, le module fonctionne normalement.

### Le bouton Update n'apparaît pas

- La licence doit être **active** et la nouvelle version doit être parue **pendant votre fenêtre de mises à jour**. Si la pastille indique *Out of support*, renouvelez pour obtenir la nouvelle version.
- Si un message indique *Automatic update unavailable: …*, il manque un prérequis au serveur (extension PHP `zip`, `curl` ou `openssl`, ou droit d'écriture sur les dossiers du module). Installez l'élément manquant ou [faites la mise à jour à la main](installation.md#mise-a-jour-manuelle).
- Cliquez sur ⟳ (*Check for updates now*) pour actualiser l'état sans attendre le cron quotidien.

### La mise à jour est refusée

Le message d'erreur en donne la raison, et rien n'a été modifié. Les causes habituelles :

- l'archive n'a pas pu être téléchargée : l'autorisation est liée à l'IP publique du serveur WHMCS. Avec plusieurs adresses IP sortantes, [faites la mise à jour à la main](installation.md#mise-a-jour-manuelle) ;
- l'archive n'a pas passé la vérification de signature ou de contenu : réessayez plus tard, ou téléchargez-la depuis votre espace client et faites la mise à jour à la main.

## Approvisionnement

### Create échoue

| Message ou ligne du journal | Cause et solution |
|---|---|
| Le produit n'a pas de forfait | Choisissez un forfait dans l'onglet *Module Settings* du produit. |
| Le domaine existe déjà | Le domaine est déjà sur le serveur SmarterMail (autre client, ancien service ou création manuelle). Retirez-le de SmarterMail ou utilisez un autre domaine. |
| Erreur d'authentification, HTTP 401 | Nom d'utilisateur ou mot de passe de l'administrateur système erroné dans le serveur WHMCS, ou compte soumis à une double authentification ou à un changement de mot de passe en attente. |
| Erreur de connexion, délai dépassé | Nom d'hôte ou port erroné, case *Secure* qui ne correspond pas (HTTPS ou HTTP), ou pare-feu qui bloque le serveur WHMCS. Utilisez **Test Connection** dans le serveur WHMCS. |
| Erreur sur le chemin des domaines | Le *Domains path* du forfait n'existe pas sur le serveur SmarterMail, ou SmarterMail ne peut pas y écrire. Sur un serveur Linux, vérifiez aussi que le forfait ne contient pas encore un chemin Windows (`C:\…`). |

### Test Connection échoue

Vérifiez, dans l'ordre : le **Hostname** se résout depuis le serveur WHMCS ; le **port** (443 avec *Secure* coché, 9998 sans) ; l'interface web de SmarterMail répond à cette adresse ; le compte est un **administrateur système** sans double authentification.

## Espace client

### Les états DNS restent rouges alors que le client a corrigé ses enregistrements

La propagation DNS peut prendre jusqu'à 24 à 48 heures, et le module conserve les résultats quelques minutes. Cliquez sur **Actualiser** dans la carte DNS. Vérifiez ensuite l'enregistrement avec un outil public de recherche DNS : le module voit ce que voit Internet.

### SmarterMail refuse un mot de passe que l'espace client a accepté

La [politique de mot de passe](configuration.md#politique-de-mot-de-passe-toutes-les-boites) du module est plus souple que les exigences de SmarterMail. Rendez-les identiques.

### Un alias de domaine est refusé

SmarterMail n'accepte un alias que si ses **enregistrements MX pointent déjà vers votre serveur de courriel**. Demandez au client de mettre à jour les MX du domaine alias, attendez la propagation, puis ajoutez de nouveau l'alias.

### Certaines fonctions indiquent « pas accessible actuellement », ou les statistiques restent à 0

Le répondeur automatique, les statistiques d'utilisation, la facturation en direct des protocoles et certaines opérations sur les alias de domaine exigent que le module ouvre une session en tant qu'**administrateur du domaine**. Si le journal d'activité contient `DA token unavailable` ou `DA impersonation failed` :

1. vérifiez que le compte inscrit dans le serveur WHMCS est un **administrateur système** SmarterMail avec tous les droits et sans double authentification ;
2. vérifiez que l'administrateur caché du domaine (le *Username* de la fiche du service) existe toujours dans SmarterMail, et qu'il n'a été ni supprimé ni renommé ;
3. cliquez sur **Change Password** dans la fiche du service pour lui redonner son mot de passe depuis WHMCS.

### « Ouvrir le webmail » demande au client de se connecter

La connexion automatique a échoué (le journal en donne la raison). Le client peut se connecter au webmail avec l'adresse et le mot de passe de la boîte.

## Facturation

### L'espace disque sur la facture est erroné

La facture utilise l'usage enregistré par le **cron quotidien**. Vérifiez que le cron WHMCS roule chaque jour (*Utilities → System → Automation Status*), puis utilisez **Refresh Now** sous *Metric Statistics* dans la fiche du service pour comparer avec SmarterMail.

### EAS ou MAPI n'est pas facturé

- Le prix du protocole est `0` dans le forfait.
- Le forfait a un seuil de facturation et le protocole ne l'a pas encore atteint : le client voit *Période de grâce en cours*.
- Le protocole était activé avant l'installation du module : lancez **Sync MAPI/EAS** sur le service.

### La facture garde le prix du produit, sans détail d'usage

Le produit n'a pas de forfait, ou son forfait n'a pas pu être lu. Le journal d'activité contient une ligne qui l'explique. Choisissez un forfait sur le produit.

### Un client a été facturé pour un protocole qu'il a désactivé

C'est normal si le protocole était activé depuis plus longtemps que le seuil de facturation pendant la période : la ligne indique sa date de désactivation. Voir [Le seuil de facturation](billing.md#le-seuil-de-facturation).

## Questions fréquentes

**Le module fonctionne-t-il avant d'être activé, ou après la fin de ma fenêtre de mises à jour ?**
Oui. L'activation donne seulement accès aux mises à jour. Toutes les fonctions marchent sans elle, et vos forfaits et factures ne sont jamais touchés.

**Puis-je connecter plusieurs serveurs SmarterMail ?**
Oui. Ajoutez chaque serveur dans WHMCS, regroupez-les dans un groupe de serveurs et faites pointer vos produits vers ce groupe.

**Dans quelles langues l'espace client est-il offert ?**
En français et en anglais, selon la langue de chaque client dans WHMCS. Pour une autre langue, copiez `lang/english.php` sous le nom WHMCS de cette langue (par exemple `spanish.php`) et traduisez-le ; les clients dont la langue n'a pas de fichier voient l'anglais. L'administration est en anglais.

**Le client peut-il voir ou utiliser l'administrateur de domaine caché ?**
Non. Il sert uniquement au module. Les clients se connectent avec leurs propres boîtes.

**Puis-je modifier un forfait déjà utilisé par des produits ?**
Oui. Les réglages de facturation et de l'espace client s'appliquent immédiatement ; les limites de disque, le plafond de boîtes et l'IP de sortie s'appliquent à un domaine à *Create* et à *Change Package*.

**La mise à jour touche-t-elle ma base de données, mes forfaits ou mes factures ?**
Non. Une mise à jour remplace seulement les fichiers du module. Sauvegardez quand même votre base de données, comme avant tout changement.

**Où trouver ma clé de licence ?**
Dans votre [espace client Astral360](https://clients.astralinternet.com/), sur la page de votre licence, et dans le courriel envoyé à la mise en service de la licence.
