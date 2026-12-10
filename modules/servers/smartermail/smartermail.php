<?php
/**
 * ============================================================================
 *  smartermail.php — Module Serveur WHMCS pour SmarterMail
 * ============================================================================
 *
 * Point d'entrée principal du module. Ce fichier contient toutes les fonctions
 * que WHMCS appelle automatiquement selon les actions déclenchées par l'admin
 * ou par le client dans son espace.
 *
 * STRUCTURE D'UN MODULE SERVEUR WHMCS :
 * ─────────────────────────────────────
 * Un module serveur WHMCS doit définir des fonctions avec le préfixe du nom
 * du module (ici "smartermail_"). WHMCS appelle automatiquement ces fonctions
 * selon les événements :
 *
 *   Cycle de vie du service (appelés par l'admin ou par des automatisations) :
 *     smartermail_CreateAccount()   → Provisionnement initial
 *     smartermail_SuspendAccount()  → Suspension (ex: facture impayée)
 *     smartermail_UnsuspendAccount()→ Réactivation
 *     smartermail_TerminateAccount()→ Résiliation définitive
 *
 *   Métriques (appelé par le cron WHMCS quotidien) :
 *     smartermail_UsageUpdate()     → Mise à jour de l'utilisation disque
 *
 *   Interface admin :
 *     smartermail_LoginLink()       → Lien "Accéder au serveur" dans l'admin
 *
 *   Espace client :
 *     smartermail_ClientArea()                → Page d'accueil
 *     smartermail_ClientAreaCustomButtonArray()→ Boutons personnalisés
 *     smartermail_ClientAreaAllowedFunctions() → Liste des actions autorisées
 *     smartermail_manageusers()               → Liste des boîtes courriel
 *     smartermail_adduserpage()               → Formulaire ajout boîte
 *     smartermail_createuser()                → Action : créer boîte
 *     smartermail_edituserpage()              → Formulaire modif boîte
 *     smartermail_saveuser()                  → Action : sauvegarder boîte
 *     smartermail_deleteuser()                → Action : supprimer boîte
 *     smartermail_managealiases()             → Liste des alias
 *     smartermail_addaliaspage()              → Formulaire ajout alias
 *     smartermail_createalias()               → Action : créer alias
 *     smartermail_editaliaspage()             → Formulaire modif alias
 *     smartermail_savealias()                 → Action : sauvegarder alias
 *     smartermail_deletealias()               → Action : supprimer alias
 *
 * TABLEAU $params (fourni par WHMCS à chaque fonction) :
 * ─────────────────────────────────────────────────────
 * Ce tableau contient toutes les informations contextuelles. Clés importantes :
 *
 *   Serveur :
 *     $params['serverhostname']  → Hostname du serveur SmarterMail
 *     $params['serversecure']    → HTTPS activé ? (0 ou 1)
 *     $params['serverport']      → Port configuré dans WHMCS
 *     $params['serverusername']  → Username admin SmarterMail (SysAdmin)
 *     $params['serverpassword']  → Mot de passe SysAdmin (décrypté automatiquement)
 *
 *   Service :
 *     $params['serviceid']       → ID du service WHMCS (tblhosting.id)
 *     $params['domain']          → Domaine du service (ex: "client.com")
 *     $params['username']        → Username associé au service (notre admin secret)
 *     $params['password']        → Mot de passe associé (admin secret, décrypté)
 *
 *   Configuration du produit (Module Settings) :
 *     $params['configoption1']   → GB par tranche de facturation
 *     $params['configoption2']   → Prix EAS par boîte/mois
 *     $params['configoption3']   → Prix MAPI par boîte/mois
 *     $params['configoption4']   → Prix combiné EAS+MAPI
 *     $params['configoption5']   → Chemin des domaines sur le serveur
 *     $params['configoption6']   → Adresse IP de sortie
 *     $params['configoption7']   → Nombre max d'utilisateurs
 *     $params['configoption8']   → Supprimer les données à la résiliation ?
 *     $params['configoption9']   → Longueur minimale du mot de passe
 *     $params['configoption10']  → Exiger une lettre majuscule
 *     $params['configoption11']  → Exiger un chiffre
 *     $params['configoption12']  → Exiger un caractère spécial
 *     $params['configoption13']  → Mécanisme SPF requis
 *     $params['configoption14']  → Proposer ActiveSync (EAS) aux clients (yesno)
 *     $params['configoption15']  → Proposer MAPI/Exchange aux clients (yesno)
 *     $params['configoption16']  → Seuil de facturation EAS/MAPI (jours)
 *     $params['configoption17']  → Nombre maximal d'alias de domaine (0 = désactivé)
 *     $params['configoption18']  → Mécanismes SPF secondaires (virgules, validation seulement)
 *     $params['configoption19']  → Hôte Autodiscover attendu (vide = serverhostname)
 *     $params['configoption20']  → Cible SRV Autodiscover (vide = serverhostname)
 *     $params['configoption21']  → Vérifier DMARC (yesno)
 *     $params['configoption22']  → RUA DMARC suggéré par défaut (générateur)
 *     $params['configoption23']  → Politique DMARC suggérée (none/quarantine/reject)
 *
 * VALEURS DE RETOUR DES FONCTIONS DE CYCLE DE VIE :
 * ─────────────────────────────────────────────────
 * Les fonctions CreateAccount, SuspendAccount, etc. doivent retourner :
 *   - La chaîne "success" si l'opération a réussi
 *   - N'importe quelle autre chaîne pour indiquer une erreur (elle sera affichée)
 *   - NE PAS retourner de booléen, array, ou null
 */

if (!defined('WHMCS')) {
    die('Accès direct interdit.');
}

// Inclure la classe wrapper de l'API SmarterMail
// __DIR__ = répertoire du fichier courant = modules/servers/smartermail/
require_once __DIR__ . '/lib/SmarterMailApi.php';
// Bibliothèque partagée de suivi d'utilisation EAS/MAPI (partagée avec hooks.php)
require_once __DIR__ . '/lib/SmarterMailProtoUsage.php';
// Réglages de facturation par produit (modèles + quota disque — table séparée)
require_once __DIR__ . '/lib/SmarterMailProductSettings.php';
// Vérification DNS unifiée (SPF/DKIM/Autodiscover/DMARC) avec cache 5 min
require_once __DIR__ . '/lib/SmarterMailDnsCheck.php';
// Forfaits (packages) : forme normalisée + resolver + convertisseur legacy.
require_once __DIR__ . '/lib/SmarterMailPackages.php';
// Licence du module (clé d'activation + fenêtre de mises à jour). Purement
// informatif : le verrou réel est le download-grant du serveur d'activation.
// Chargé APRÈS SmarterMailPackages.php, dont il utilise le K/V global.
require_once __DIR__ . '/lib/SmarterMailActivation.php';

use WHMCS\Database\Capsule;


// =============================================================================
//  MÉTADONNÉES ET CONFIGURATION DU MODULE
// =============================================================================

/**
 * Métadonnées du module — Identité et comportement global.
 *
 * Ces informations sont lues par WHMCS lors du chargement du module et
 * apparaissent dans l'interface d'administration.
 *
 * Versionnement — schéma MAJEUR.MINEUR.CORRECTIF (SemVer simplifié) :
 *   MAJEUR  → Changement incompatible (ex: refonte de la structure de base de données)
 *   MINEUR  → Nouvelle fonctionnalité rétrocompatible (ex: ajout d'une option de config)
 *   CORRECTIF → Correction de bogue ou de sécurité sans nouvelle fonctionnalité
 *
 * @return array Tableau de métadonnées
 */
function smartermail_MetaData(): array
{
    return [
        // Nom affiché dans l'admin WHMCS (liste des modules serveur)
        'DisplayName' => 'SmarterMail (Email Hosting)',

        // Version du module — incrémenter à chaque déploiement en production
        // Format : MAJEUR.MINEUR.CORRECTIF  (ex: 1.0.1 pour un correctif, 1.1.0 pour une nouveauté)
        // Voir CHANGELOG.md à la racine du dépôt pour l'historique détaillé.
        'MODVersion' => '1.30.0',

        // Version de l'API WHMCS utilisée (1.1 = compatibilité large)
        'APIVersion' => '1.1',

        // Ce module NÉCESSITE un serveur configuré dans WHMCS → Serveurs
        // Sans serveur, le module ne peut pas fonctionner
        'RequiresServer' => true,

        // Ports par défaut suggérés dans la configuration du serveur WHMCS
        'DefaultNonSSLPort' => '9998',  // Port HTTP par défaut de SmarterMail
        'DefaultSSLPort'    => '443',   // Port HTTPS standard
    ];
}

/**
 * Fournisseur de métriques WHMCS — Statistiques d'utilisation SmarterMail.
 *
 * WHMCS (7.9+) appelle cette fonction pour obtenir une instance de
 * SmarterMailMetricsProvider, qui implémente ProviderInterface.
 *
 * Métriques exposées :
 *   - Espace disque (Go)
 *   - Adresses courriel actives
 *   - Alias
 *   - Comptes ActiveSync (EAS)
 *   - Comptes MAPI/Exchange
 *
 * Ces métriques s'affichent dans :
 *   - Admin → Clients → [Client] → Services → [Service] → onglet Utilisation
 *   - Les rapports d'utilisation WHMCS
 *   - Peuvent être utilisées pour la facturation à l'usage (Usage Billing)
 *
 * @param  array  $params Paramètres du serveur (serverid, serverhostname, etc.)
 * @return \WHMCS\Module\Server\Smartermail\SmarterMailMetricsProvider
 */
function smartermail_MetricProvider(array $params): object
{
    return new \WHMCS\Module\Server\Smartermail\SmarterMailMetricsProvider($params);
}

/**
 * Options de configuration du module (onglet "Module Settings" du produit WHMCS).
 *
 * Ces options s'affichent dans Configuration → Produits/Services → [Produit] → Onglet Module.
 * Elles permettent de personnaliser le comportement du module par produit.
 *
 * Les valeurs sont accessibles dans $params via $params['configoptionN'] (N = 1 à 8).
 *
 * IMPORTANT : Le prix par tranche (configoption1) fonctionne EN COMBINAISON avec
 * le prix mensuel du produit configuré dans l'onglet Tarification de WHMCS.
 * Le prix mensuel du produit = prix pour 1 tranche.
 * Ex: Produit à 6$/mois + configoption1 = 10 GB → client utilisant 21 GB = 18$
 *
 * @return array Tableau de configuration des options du module
 */
function smartermail_ConfigOptions(): array
{
    return [
        // ── FACTURATION ──────────────────────────────────────────────────────

        'configoption1' => [
            'FriendlyName' => 'GB per billing tranche',
            'Type'         => 'text',
            'Size'         => '5',
            'Default'      => '10',
            'Description'  => implode(' ', [
                'Size of one disk-usage increment, in GB. The product\'s recurring price is charged once per started tranche.',
                'E.g. value=10, product at $6/month → a customer using 21 GB is billed',
                '3 tranches × $6 = $18, shown as "21.00 GB used of 30 GB billed" on the invoice.',
            ]),
        ],

        'configoption2' => [
            'FriendlyName' => 'ActiveSync (EAS) price / mailbox / month',
            'Type'         => 'text',
            'Size'         => '8',
            'Default'      => '2.00',
            'Description'  => implode(' ', [
                'Monthly fee added per mailbox that has ActiveSync enabled.',
                'One separate invoice line is added per mailbox.',
                'Set to 0 to disable EAS billing.',
            ]),
        ],

        'configoption3' => [
            'FriendlyName' => 'MAPI/Exchange price / mailbox / month',
            'Type'         => 'text',
            'Size'         => '8',
            'Default'      => '3.00',
            'Description'  => implode(' ', [
                'Monthly fee added per mailbox that has MAPI (Outlook Exchange mode) enabled.',
                'Set to 0 to disable MAPI billing.',
            ]),
        ],

        'configoption4' => [
            'FriendlyName' => 'Combined EAS + MAPI price / mailbox / month',
            'Type'         => 'text',
            'Size'         => '8',
            'Default'      => '4.50',
            'Description'  => implode(' ', [
                'Discounted rate applied when a mailbox has BOTH EAS AND MAPI enabled.',
                'Replaces the two separate prices (no stacking).',
                'Set to 0 to bill the two separate prices even when combined.',
            ]),
        ],

        // ── PARAMÈTRES SMARTERMAIL ────────────────────────────────────────────

        'configoption5' => [
            'FriendlyName' => 'Domain storage path on the server',
            'Type'         => 'text',
            'Size'         => '40',
            'Default'      => 'C:\\SmarterMail\\Domains\\',
            'Description'  => implode(' ', [
                'Storage path on the Windows SmarterMail server.',
                'The domain name is appended automatically.',
                'E.g. "C:\\SmarterMail\\Domains\\" → stored in "C:\\SmarterMail\\Domains\\client.com\\".',
                'Must be a valid path on that server, otherwise Create fails.',
            ]),
        ],

        'configoption6' => [
            'FriendlyName' => 'Outbound IP address',
            'Type'         => 'text',
            'Size'         => '20',
            'Default'      => 'default',
            'Description'  => implode(' ', [
                'IP used to send this domain\'s outbound mail.',
                'Leave "default" to use the server\'s default IP.',
                'Useful when the server has several IPs (e.g. dedicated sending IPs per customer).',
            ]),
        ],

        'configoption7' => [
            'FriendlyName' => 'Max users per domain',
            'Type'         => 'text',
            'Size'         => '5',
            'Default'      => '0',
            'Description'  => '0 = unlimited. A positive number caps the mailboxes, e.g. to build tiered plans.',
        ],

        // ── RÉSILIATION ────────────────────────────────────────────────────────

        'configoption8' => [
            'FriendlyName' => 'Delete data on termination',
            'Type'         => 'yesno',
            'Default'      => 'on',
            'Description'  => implode(' ', [
                'If enabled: deletes all of the domain\'s mail and data on termination.',
                'If disabled: removes the domain from SmarterMail but keeps the files on disk',
                '(useful for manual archival or if you manage data retention yourself).',
            ]),
        ],

        // ── POLITIQUE DE MOT DE PASSE ─────────────────────────────────────────
        // Ces critères sont affichés lors du changement de mot de passe dans
        // l'espace client et doivent correspondre aux règles configurées dans
        // SmarterMail (Admin → Configuration → Password Requirements).

        'configoption9' => [
            'FriendlyName' => 'Minimum password length',
            'Type'         => 'text',
            'Size'         => '3',
            'Default'      => '8',
            'Description'  => 'Minimum number of characters. Must match the SmarterMail configuration.',
        ],

        'configoption10' => [
            'FriendlyName' => 'Require an uppercase letter',
            'Type'         => 'yesno',
            'Default'      => 'on',
            'Description'  => 'The password must contain at least one uppercase letter (A-Z).',
        ],

        'configoption11' => [
            'FriendlyName' => 'Require a digit',
            'Type'         => 'yesno',
            'Default'      => 'on',
            'Description'  => 'The password must contain at least one digit (0-9).',
        ],

        'configoption12' => [
            'FriendlyName' => 'Require a special character',
            'Type'         => 'yesno',
            'Default'      => 'on',
            'Description'  => 'The password must contain at least one special character (!@#$%^&*-_=+).',
        ],

        // ── ENREGISTREMENTS DNS ───────────────────────────────────────────────

        'configoption13' => [
            'FriendlyName' => 'Primary SPF mechanism',
            'Type'         => 'text',
            'Size'         => '60',
            'Default'      => 'include:mail.example.com',
            'Description'  => implode(' ', [
                'Primary SPF mechanism the customer should add to their DNS',
                '(e.g. include:mail.example.com or ip4:1.2.3.4).',
                'This is the mechanism shown and recommended in the client area',
                'DNS guide. See "Secondary SPF mechanisms" for additional',
                'mechanisms accepted during validation.',
            ]),
        ],

        // ── OFFRE DE PROTOCOLES SUPPLÉMENTAIRES ─────────────────────────────────
        // Ces options contrôlent si les protocoles EAS et MAPI sont PROPOSÉS aux
        // clients dans leur espace client. Elles sont INDÉPENDANTES du prix :
        //   - Une option peut être activée avec un prix à 0 (offert gratuitement)
        //   - Une option peut être désactivée même si un prix est configuré
        //     (l'admin gère alors les activations manuellement via SmarterMail)
        //
        // IMPORTANT : Ces options pilotent l'AFFICHAGE des cases à cocher dans
        // l'interface client (Ajouter / Modifier une adresse courriel).
        // La facturation reste gérée par les prix configoption2/3/4.

        'configoption14' => [
            'FriendlyName' => 'Offer ActiveSync (EAS) to customers',
            'Type'         => 'yesno',
            'Default'      => 'on',
            'Description'  => implode(' ', [
                'If enabled: customers see and can enable the ActiveSync (EAS) option',
                'in their client area when creating or editing a mailbox.',
                'If disabled: the option is hidden — only an administrator can enable EAS',
                'from SmarterMail or the WHMCS admin. Independent of the EAS price.',
            ]),
        ],

        'configoption15' => [
            'FriendlyName' => 'Offer MAPI/Exchange to customers',
            'Type'         => 'yesno',
            'Default'      => 'on',
            'Description'  => implode(' ', [
                'If enabled: customers see and can enable the MAPI/Exchange option',
                'in their client area when creating or editing a mailbox.',
                'If disabled: the option is hidden — only an administrator can enable MAPI',
                'from SmarterMail or the WHMCS admin. Independent of the MAPI price.',
            ]),
        ],

        // ── SEUIL DE FACTURATION EAS/MAPI ────────────────────────────────────────
        // Nombre de jours cumulatifs d'activation minimum dans la période de
        // facturation avant qu'EAS ou MAPI soit facturé pour ce mois.
        //
        // COMPORTEMENT :
        //   - Le temps est CUMULATIF : actif 12h + désactivé + réactivé 12h = 1 jour → facturable
        //   - IDEMPOTENCE : une seule facturation par adresse/protocole/période,
        //     même si désactivé/réactivé plusieurs fois
        //   - Adresses SUPPRIMÉES : si seuil atteint, facturées quand même sur la prochaine
        //     facture avec la plage de dates (Actif du jj-mmm au jj-mmm)
        //   - Valeur 0 → désactivé → facturation live (état au moment de la facture)
        'configoption16' => [
            'FriendlyName' => 'EAS/MAPI billing threshold (days)',
            'Type'         => 'text',
            'Size'         => '5',
            'Default'      => '1',
            'Description'  => implode(' ', [
                'Minimum cumulative days a protocol must be enabled within the billing period for EAS or MAPI to be billed.',
                'Default: 1 day. Example: 1 = enabled ≥ 24h cumulative in the period → billed.',
                'Set to 0 to bill on the live state at invoice time.',
            ]),
        ],

        // ── Alias de domaine ─────────────────────────────────────────────
        //
        // Nombre maximal d'alias de domaine que le client peut ajouter
        // depuis son espace client. Un alias de domaine permet aux boîtes
        // du domaine principal de recevoir du courrier adressé à un autre
        // nom de domaine (ex: « client.ca » → « client.com »).
        //
        // COMPORTEMENT :
        //   - 0 = fonctionnalité désactivée (le bloc n'apparaît PAS
        //     dans l'espace client)
        //   - N > 0 = le client peut ajouter jusqu'à N alias de domaine
        //   - Le compteur est vérifié côté PHP avant l'appel API pour
        //     éviter les contournements JavaScript
        //
        // SÉCURITÉ : La valeur est castée en (int) et forcée à min 0
        // partout où elle est lue. Aucune valeur négative n'est acceptée.
        'configoption17' => [
            'FriendlyName' => 'Max domain aliases',
            'Type'         => 'text',
            'Size'         => '5',
            'Default'      => '0',
            'Description'  => implode(' ', [
                'Maximum number of domain aliases the customer may add from the client area.',
                '0 = feature disabled (the block does not appear in the client area).',
                'A domain alias lets the primary domain\'s mailboxes also receive mail',
                'addressed to another domain name.',
            ]),
        ],

        // ── SPF secondaire ───────────────────────────────────────────────
        //
        // Mécanismes SPF additionnels acceptés comme valides, en plus du
        // mécanisme principal (configoption13). Utilisé pour :
        //   - Migration : l'ancien et le nouveau serveur sont tous deux acceptés
        //   - Multi-serveur : plusieurs include: ou ip4: sont valides
        //   - Transition : le client peut avoir l'ancien SPF le temps de migrer
        //
        // COMPORTEMENT :
        //   - Le SPF est VALIDE si le mécanisme principal (configoption13)
        //     OU n'importe quel mécanisme secondaire est trouvé dans le DNS
        //   - SEUL le mécanisme principal est affiché et recommandé dans
        //     le guide DNS de l'espace client — les secondaires sont
        //     uniquement utilisés pour la validation (pill verte/rouge)
        //   - Vide = pas de mécanisme secondaire (seul le principal compte)
        //
        // FORMAT : Séparés par des virgules, espaces optionnels autour
        //   ex: include:old-mail.server.com, ip4:203.0.113.5
        'configoption18' => [
            'FriendlyName' => 'Secondary SPF mechanisms',
            'Type'         => 'text',
            'Size'         => '60',
            'Default'      => '',
            'Description'  => implode(' ', [
                'Additional SPF mechanisms accepted as valid (comma-separated).',
                'SPF is valid if the primary mechanism OR any',
                'of these secondary mechanisms is found in the customer\'s DNS.',
                'Only the primary mechanism is shown in the DNS guide.',
                'Leave blank if no secondary mechanism is needed (e.g. single sending host).',
            ]),
        ],

        // ── Autodiscover (configoption19, 20) ────────────────────────────
        //
        // Le tableau de bord client vérifie deux enregistrements DNS pour
        // l'auto-configuration des clients courriel (Outlook, Apple Mail) :
        //   - CNAME/A : autodiscover.{domaine}        → doit pointer sur l'hôte
        //   - SRV     : _autodiscover._tcp.{domaine}  → doit cibler l'hôte sur :443
        //
        // Si l'admin laisse les deux options vide, le module utilise par
        // défaut $params['serverhostname'] (hostname configuré dans le
        // serveur WHMCS). Override possible si le hostname différait pour
        // l'autodiscover (ex: cname dédié comme mail.example.com).
        'configoption19' => [
            'FriendlyName' => 'Expected Autodiscover host',
            'Type'         => 'text',
            'Size'         => '40',
            'Default'      => '',
            'Description'  => implode(' ', [
                'Expected target of the CNAME or A record',
                '"autodiscover.{domain}". Blank = uses the hostname',
                'of the WHMCS server ("Hostname" field of tblservers).',
                'E.g. mail.example.com',
            ]),
        ],
        'configoption20' => [
            'FriendlyName' => 'Autodiscover SRV target',
            'Type'         => 'text',
            'Size'         => '40',
            'Default'      => '',
            'Description'  => implode(' ', [
                'Expected target of the SRV record',
                '"_autodiscover._tcp.{domain}" (port 443 is forced).',
                'Blank = uses the WHMCS server hostname.',
                'E.g. mail.example.com',
            ]),
        ],

        // ── DMARC (configoption21, 22, 23) ───────────────────────────────
        //
        // configoption21 : interrupteur global. Si "off", la mini-carte
        //                  DMARC n'est PAS vérifiée ni affichée comme
        //                  problématique — utile pour les produits où
        //                  le client n'a pas à se soucier du DMARC.
        // configoption22 : RUA (adresse de rapports agrégés) suggérée
        //                  par défaut dans la modale "Générateur DMARC".
        // configoption23 : politique DMARC suggérée par défaut.
        'configoption21' => [
            'FriendlyName' => 'Check DMARC',
            'Type'         => 'yesno',
            'Description'  => implode(' ', [
                'Shows the DMARC mini-card and checks the',
                '_dmarc.{domain} TXT record. Turn off for products where',
                'DMARC compliance is out of scope.',
            ]),
        ],
        'configoption22' => [
            'FriendlyName' => 'Suggested DMARC RUA',
            'Type'         => 'text',
            'Size'         => '60',
            'Default'      => '',
            'Description'  => implode(' ', [
                'Address pre-filled in the "Send Aggregate Reports To" field',
                'of the DMARC generator. The customer can edit it before copying.',
                'E.g. dmarc-reports@example.com',
            ]),
        ],
        'configoption23' => [
            'FriendlyName' => 'Suggested DMARC policy',
            'Type'         => 'dropdown',
            'Options'      => 'none,quarantine,reject',
            'Default'      => 'none',
            'Description'  => implode(' ', [
                'Policy pre-selected in the DMARC generator.',
                '"none" is the safest to start with (observation only),',
                '"quarantine" sends suspicious mail to spam,',
                '"reject" blocks it outright.',
            ]),
        ],

        // ── FORFAIT (pont vers le gestionnaire de forfaits — addon) ───────────
        // Dernier slot configoption (24/24). S'il est renseigné, le forfait PREND
        // LE PAS sur toutes les options individuelles ci-dessus (résolu via
        // _sm_resolvePackage). « (Hérité) » = continuer à utiliser ces options
        // (comportement historique strict). Dropdown peuplé depuis mod_sm_packages ;
        // en cas d'absence de table / d'erreur, seule l'option héritée s'affiche
        // (la page de configuration produit ne casse jamais).
        'configoption24' => [
            'FriendlyName' => 'Plan (overrides the options above)',
            'Type'         => 'dropdown',
            'Options'      => _sm_configOptionPackageChoices(),
            'Default'      => '',
            'Description'  => implode(' ', [
                'Select a plan created in the "SmarterMail — Plans" addon.',
                'A plan replaces ALL the individual options above.',
                'Leave "(Legacy — options above)" to keep using these options.',
            ]),
        ],
    ];
}


// =============================================================================
//  FONCTIONS HELPERS INTERNES
// =============================================================================
//
//  Ces fonctions ne sont pas appelées par WHMCS directement.
//  Elles factorisent la logique commune utilisée par plusieurs fonctions du module.
// =============================================================================

/**
 * Génère un nom d'utilisateur aléatoire de $length caractères minuscules.
 *
 * Utilisé pour créer le compte administrateur "secret" du domaine.
 * Ce compte est invisible pour le client — il est uniquement utilisé
 * par WHMCS pour l'impersonification Domain Admin via l'API SmarterMail.
 *
 * Exemple de résultat : "xkqmtparis", "bhzlonuavq"
 *
 * Note : Uniquement des lettres minuscules pour éviter les conflits
 * avec les règles de validation des usernames de SmarterMail.
 *
 * @param int $length Longueur souhaitée (défaut: 10)
 * @return string     Username aléatoire en minuscules
 */
/**
 * Charge et retourne le tableau de traductions selon la langue active du client.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  ORDRE DE RÉSOLUTION DE LA LANGUE
 * ─────────────────────────────────────────────────────────────────────────────
 *  0. Contexte administrateur — admin WHMCS (ADMINAREA) ou cron (CLI) :
 *     toujours 'english', quelle que soit la langue du client du service.
 *     L'admin est en anglais seulement ; l'espace client reste bilingue.
 *
 *  1. $_SESSION['Language'] — langue sélectionnée par le sélecteur de langue
 *     du portail client WHMCS. C'est la source la plus fiable car elle reflète
 *     le choix actif de la session, même si le client n'a pas de préférence
 *     enregistrée dans son profil.
 *
 *  2. $params['clientsdetails']['language'] — préférence de langue stockée
 *     dans le profil du compte client WHMCS. Peut être vide ('') si le client
 *     n'a jamais défini de préférence explicite (valeur vide ≠ null — l'ancien
 *     opérateur ?? ne capturait pas les chaînes vides, ce qui forçait toujours
 *     le retour en anglais). On utilise !empty() pour ignorer les chaînes vides.
 *
 *  3. $GLOBALS['CONFIG']['Language'] — langue par défaut configurée par
 *     l'administrateur WHMCS dans Paramètres → Général. Même traitement
 *     !empty() pour ignorer les valeurs vides éventuelles.
 *
 *  4. Fallback final : 'english' — valeur sûre si toutes les sources sont vides.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  SÉCURITÉ — PATH TRAVERSAL
 * ─────────────────────────────────────────────────────────────────────────────
 *  Le nom de langue est nettoyé par preg_replace (lettres et tirets uniquement)
 *  avant d'être utilisé pour construire le chemin du fichier. Cela neutralise
 *  les tentatives d'injection via la session ou le profil client
 *  (ex : "../../config", "../../../etc/passwd").
 *  realpath() valide ensuite que le fichier résolu reste bien dans /lang/.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  CACHE STATIQUE
 * ─────────────────────────────────────────────────────────────────────────────
 *  Le tableau est mis en cache par nom de langue résolu pour éviter de relire
 *  le fichier à chaque appel dans la même requête PHP.
 *  La clé de cache est la langue nettoyée (jamais '') — l'ancienne implémentation
 *  pouvait mettre en cache les traductions anglaises sous la clé '' et ne jamais
 *  réévaluer la langue active lors d'un appel suivant dans la même requête.
 *
 * @param  array $params Paramètres WHMCS du service
 * @return array<string,string> Tableau de traductions ['clé' => 'texte traduit']
 */
function _sm_lang(array $params): array
{
    // Cache statique indexé par langue résolue (pas par langue brute).
    // Jamais de clé vide — une langue vide sera toujours résolue en 'english'
    // avant d'être utilisée comme clé de cache.
    static $cache = [];

    // ── Étape 1 : collecter la langue brute selon l'ordre de priorité ────────
    //
    // On teste chaque source avec !empty() pour ignorer les chaînes vides
    // (cas fréquent quand le client n'a pas de préférence enregistrée dans WHMCS).
    // L'ancien opérateur ?? ne capturait que null, pas les chaînes vides.
    $rawLanguage = '';

    // Source 0 — Contexte administrateur : toujours l'anglais.
    // Tout ce que voit un administrateur est en anglais (décision produit).
    // Les commandes du module lancées depuis l'admin WHMCS (Create, Suspend,
    // Terminate, ChangePackage, ChangePassword, TestConnection, boutons
    // personnalisés) et par le cron (CLI) ne doivent donc PAS retourner leurs
    // messages dans la langue du client du service. L'espace client, lui,
    // reste bilingue : les sources 1 à 3 ci-dessous ne changent pas.
    if (defined('ADMINAREA') || PHP_SAPI === 'cli') {
        $rawLanguage = 'english';
    }

    // Source 1 — Sélecteur de langue actif dans la session du portail client.
    // WHMCS stocke la langue choisie via le sélecteur dans $_SESSION['Language'].
    // C'est la source la plus fiable pour l'espace client car elle reflète
    // le choix effectif de navigation, indépendamment du profil enregistré.
    if (empty($rawLanguage) && !empty($_SESSION['Language'])) {
        $rawLanguage = $_SESSION['Language'];
    }

    // Source 2 — Préférence de langue enregistrée dans le profil client WHMCS.
    // Disponible via $params['clientsdetails']['language']. Peut être '' si
    // le client n'a jamais défini de préférence — on ignore les chaînes vides.
    if (empty($rawLanguage) && !empty($params['clientsdetails']['language'])) {
        $rawLanguage = $params['clientsdetails']['language'];
    }

    // Source 3 — Langue par défaut du système WHMCS (Admin → Paramètres → Général).
    // Exposée via $GLOBALS['CONFIG']['Language']. Dernier recours avant le fallback.
    if (empty($rawLanguage) && !empty($GLOBALS['CONFIG']['Language'])) {
        $rawLanguage = $GLOBALS['CONFIG']['Language'];
    }

    // ── Étape 2 : normaliser et sécuriser le nom de langue ───────────────────
    //
    // strtolower() : harmonise la casse ('French' → 'french').
    // preg_replace() : supprime tout caractère non-alphabétique et non-tiret
    //   pour prévenir les attaques path traversal via la session ou le profil
    //   client (ex: '../../etc/passwd' → '', '../config' → 'config').
    // Si le résultat est vide (langue non définie partout), on force 'english'.
    $language = preg_replace('/[^a-z\-]/', '', strtolower(trim((string) $rawLanguage)));
    if (empty($language)) {
        $language = 'english';
    }

    // Retour depuis le cache si cette langue a déjà été résolue dans la requête
    if (isset($cache[$language])) {
        return $cache[$language];
    }

    // ── Étape 3 : résoudre le chemin du fichier de langue avec realpath() ────
    //
    // realpath() résout les symlinks et les séquences '..' — garantit que
    // $langDir pointe bien sur le répertoire /lang/ du module, jamais ailleurs.
    $langDir = realpath(__DIR__ . '/lang');

    // Sécurité : si realpath() échoue (répertoire absent ou droits insuffisants),
    // on retourne un tableau vide plutôt que de risquer une inclusion hors-path.
    if ($langDir === false) {
        return $cache[$language] = [];
    }

    $langFile = $langDir . '/' . $language . '.php';

    // Vérification de confinement : realpath() du fichier résolu doit commencer
    // par $langDir pour confirmer que le chemin n'a pas traversé les '..' résiduels.
    if (!file_exists($langFile) || strpos((string) realpath($langFile), $langDir) !== 0) {
        // Fallback vers l'anglais si la langue demandée est introuvable ou hors-path.
        // Ne pas logguer ici — une langue non supportée est un cas normal
        // (ex : client avec préférence 'spanish' non traduit dans ce module).
        $langFile = $langDir . '/english.php';
    }

    // ── Étape 4 : charger le tableau $_lang depuis le fichier de langue ───────
    //
    // Le fichier de langue déclare : $_lang = [ 'clé' => 'valeur', ... ]
    // On l'inclut dans la portée locale — $_lang sera disponible juste après.
    // Initialisation explicite à [] pour éviter tout résidu d'un include précédent.
    $_lang = [];
    if (file_exists($langFile)) {
        include $langFile; // $_lang est peuplé par le fichier inclus
    }

    return $cache[$language] = $_lang;
}

/**
 * Retourne le jeton CSRF courant pour injection dans les formulaires.
 *
 * STRATÉGIE (par ordre de préférence) :
 *   1) generate_token('plain') de WHMCS — disponible WHMCS 8.x+, retourne
 *      directement la chaîne du jeton et garantit son initialisation.
 *   2) generate_token('link') puis lecture de $_SESSION['CSRF'] —
 *      fallback compatible WHMCS 6.x/7.x.
 *   3) Initialisation locale via random_bytes() si aucune des deux
 *      premières voies ne fonctionne (cas de tests hors-WHMCS).
 *
 * Le jeton est toujours injecté dans les formulaires sous la forme :
 *   <input type="hidden" name="token" value="...">
 * et validé côté serveur par _sm_checkCsrf().
 *
 * @return string Jeton CSRF brut (jamais vide en fonctionnement normal).
 */
function _sm_csrfToken(): string
{
    // Voie 1 — API moderne WHMCS (retourne directement la chaîne)
    if (function_exists('generate_token')) {
        try {
            $t = generate_token('plain');
            if (is_string($t) && $t !== '') {
                return $t;
            }
        } catch (\Throwable $e) { /* fallback voie 2 */ }

        // Voie 2 — Mode 'link' qui force l'initialisation de $_SESSION['CSRF']
        try { generate_token('link'); } catch (\Throwable $e) { /* ignore */ }
    }
    if (!empty($_SESSION['CSRF'])) {
        return (string) $_SESSION['CSRF'];
    }
    // Voie 3 — Initialisation locale (cas dégradé)
    if (empty($_SESSION['CSRF'])) {
        $_SESSION['CSRF'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['CSRF'];
}

/**
 * Valide le jeton CSRF posté avec une action mutative de l'espace client.
 *
 * STRATÉGIE :
 *   1) Si check_token() existe (WHMCS), on lui délègue : c'est la même
 *      logique que le reste du portail client, donc cohérente avec la
 *      rotation/initialisation interne de la session WHMCS.
 *   2) Fallback manuel : comparaison à temps constant (hash_equals)
 *      entre $_POST['token'] (ou $_GET) et $_SESSION['CSRF'].
 *
 * NOTE : check_token() de WHMCS lance une exception ou termine la
 * requête en cas d'échec. On capture \Throwable pour transformer cela
 * en un simple `false` que le dispatcher convertit en page d'erreur
 * localisée (plutôt que la page 403 brute de WHMCS).
 *
 * @return bool true si le jeton est valide, false sinon
 */
function _sm_checkCsrf(): bool
{
    // Voie 1 — délégation à WHMCS (préférée pour rester aligné avec les
    // évolutions internes du framework)
    if (function_exists('check_token')) {
        try {
            check_token();
            return true;
        } catch (\Throwable $e) {
            // Logging diagnostic — utile en cas de mismatch persistant.
            // Ne contient PAS le jeton lui-même, seulement sa signature
            // tronquée pour distinguer les cas (token absent vs non-match).
            if (function_exists('logActivity')) {
                $got = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
                logActivity('SmarterMail CSRF rejected (check_token): '
                    . 'received=' . ($got === '' ? 'EMPTY' : substr($got, 0, 8) . '...')
                    . ' err=' . $e->getMessage());
            }
            return false;
        }
    }

    // Voie 2 — comparaison manuelle (cas hors-WHMCS / fallback)
    $expected = (string) ($_SESSION['CSRF'] ?? '');
    $got = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
    if ($expected === '' || $got === '') return false;
    $ok = hash_equals($expected, $got);
    if (!$ok && function_exists('logActivity')) {
        logActivity('SmarterMail CSRF rejected (manual): '
            . 'received=' . substr($got, 0, 8) . '...'
            . ' expected=' . substr($expected, 0, 8) . '...');
    }
    return $ok;
}

/**
 * Décode les entités HTML d'un mot de passe lu depuis $params ou $_POST.
 *
 * POURQUOI :
 *   WHMCS applique parfois une couche de sanitization HTML sur les champs
 *   passés aux hooks de modules (notamment $params['password'] et
 *   $params['serverpassword']). Résultat : un mot de passe contenant
 *   « foo&bar » devient « foo&amp;bar », « foo<bar » devient « foo&lt;bar »,
 *   etc. Si on l'envoie tel quel à SmarterMail, le compte sera créé/
 *   modifié avec la version encodée — le client ne pourra plus se connecter
 *   avec son mot de passe original.
 *
 *   Le formulaire de l'espace client (clientarea.php) peut aussi être
 *   sujet à ce comportement selon la configuration WHMCS (anti-XSS
 *   middleware), donc on applique le même traitement à $_POST['password']
 *   par précaution — html_entity_decode sur une chaîne sans entités
 *   est un no-op, donc aucun risque de double-décodage.
 *
 * CARACTÈRES COUVERTS :
 *   - &amp;  → &
 *   - &lt;   → <
 *   - &gt;   → >
 *   - &quot; → "
 *   - &#039; / &apos; → '
 *   - autres entités numériques et nommées HTML5
 *
 * @param  string $pwd Mot de passe potentiellement encodé HTML
 * @return string      Mot de passe brut (entités décodées + trim)
 */
function _sm_decodePassword(string $pwd): string
{
    // ENT_QUOTES gère les apostrophes simples et doubles.
    // ENT_HTML5 reconnaît un plus grand jeu d'entités nommées.
    // UTF-8 explicite pour éviter les surprises selon la locale serveur.
    return trim(html_entity_decode($pwd, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function _sm_randomUsername(int $length = 10): string
{
    $chars  = 'abcdefghijklmnopqrstuvwxyz';
    $result = '';
    for ($i = 0; $i < $length; $i++) {
        // random_int() est cryptographiquement sûr (contrairement à rand())
        $result .= $chars[random_int(0, 25)];
    }
    return $result;
}

/**
 * Génère un mot de passe sécurisé aléatoire.
 *
 * Utilisé pour le mot de passe du compte administrateur secret du domaine.
 * Ce mot de passe est stocké dans WHMCS (champ password du service) et
 * n'est jamais communiqué au client.
 *
 * Le jeu de caractères inclut des lettres, chiffres et symboles spéciaux
 * pour satisfaire les politiques de mots de passe de SmarterMail.
 *
 * @param int $length Longueur souhaitée (défaut: 24)
 * @return string     Mot de passe aléatoire fort
 */
function _sm_randomPassword(int $length = 24): string
{
    $chars  = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*-_=+';
    $max    = strlen($chars) - 1;
    $result = '';
    for ($i = 0; $i < $length; $i++) {
        $result .= $chars[random_int(0, $max)];
    }
    return $result;
}

/**
 * Valide un mot de passe selon les critères configurés dans les configoptions.
 *
 * Cette fonction centralise TOUTES les règles de validation de mot de passe
 * pour le compte Primary Admin (Domain Admin secret de SmarterMail).
 * Elle est appelée dans :
 *   - smartermail_ChangePassword()  → validation avant envoi à SmarterMail
 *   - smartermail_CreateAccount()   → validation du mot de passe saisi manuellement
 *
 * RÈGLES APPLIQUÉES (selon configoptions du module) :
 *   - Longueur minimale                  (configoption9,  défaut : 8)
 *   - Au moins une lettre majuscule      (configoption10, défaut : on)
 *   - Au moins un chiffre                (configoption11, défaut : on)
 *   - Au moins un caractère spécial      (configoption12, défaut : on)
 *   - Ne doit pas contenir le username   (toujours vérifié)
 *   - Ne doit pas contenir le domaine    (toujours vérifié)
 *
 * VALEUR DE RETOUR :
 *   - null   → mot de passe valide, aucune erreur
 *   - string → message d'erreur localisé (prêt à être retourné à WHMCS)
 *
 * @param string $password   Mot de passe à valider
 * @param string $username   Nom d'utilisateur (vérifié pour éviter le mot de passe = username)
 * @param string $domain     Domaine (vérifié pour éviter que le mdp contienne le domaine)
 * @param array  $params     Tableau $params WHMCS (pour lire les configoptions)
 * @return string|null       null si valide, message d'erreur sinon
 */
function _sm_validateAdminPassword(string $password, string $username, string $domain, array $params): ?string
{
    // Compte admin secret : plancher absolu de 8 caractères (protège le compte de
    // service utilisé par le module pour l'impersonification).
    $pkg = _sm_packageFromParams($params);
    return _sm_validatePasswordCore(
        $password, $username, $domain, $params,
        max(8, (int) $pkg['pwd_min_len']),
        $pkg
    );
}

/**
 * (P1.5) Validation des mots de passe de BOÎTE (createuser / savepassword / saveuser).
 *
 * Applique EXACTEMENT la même politique que l'admin (longueur + majuscule + chiffre
 * + spécial + username + domaine, selon configoption9-12), mais la longueur minimale
 * suit configoption9 telle qu'affichée au client (plancher 1, défaut 8).
 *
 * Avant ce correctif, les trois chemins de boîte étaient divergents : défaut 6,
 * complexité (majuscule/chiffre/spécial) NON vérifiée côté serveur, et saveuser ne
 * vérifiait QUE la longueur — la politique affichée au client (validée seulement en
 * JavaScript) était donc contournable par un POST direct. Le `max(1, …)` corrige
 * aussi le cas configoption9='' → (int)'' = 0 (qui supprimait toute longueur minimale).
 *
 * @param string $password Mot de passe à valider
 * @param string $username Nom d'utilisateur (mdp ne doit pas le contenir)
 * @param string $domain   Domaine (mdp ne doit pas le contenir)
 * @param array  $params   Paramètres WHMCS (configoptions)
 * @return string|null     null si valide, message d'erreur localisé sinon
 */
function _sm_validateMailboxPassword(string $password, string $username, string $domain, array $params): ?string
{
    $pkg = _sm_packageFromParams($params);
    return _sm_validatePasswordCore(
        $password, $username, $domain, $params,
        max(1, (int) $pkg['pwd_min_len']),
        $pkg
    );
}

/**
 * Cœur de validation partagé entre _sm_validateAdminPassword et
 * _sm_validateMailboxPassword (P1.5) — la seule différence entre les deux est le
 * plancher de longueur minimale ($minLen).
 *
 * @param int $minLen Longueur minimale exigée
 * @return string|null null si valide, message d'erreur localisé sinon
 */
function _sm_validatePasswordCore(string $password, string $username, string $domain, array $params, int $minLen, array $pkg): ?string
{
    $requireUpper   = $pkg['pwd_require_upper'];
    $requireLower   = $pkg['pwd_require_lower'];   // NOUVEAU (défaut legacy : false → no-op)
    $requireNumber  = $pkg['pwd_require_digit'];
    $requireSpecial = $pkg['pwd_require_special'];

    // Chargement du tableau de langue une seule fois pour cette validation.
    $l = _sm_lang($params);

    // ── Longueur minimale ──────────────────────────────────────────────────
    if (strlen($password) < $minLen) {
        return sprintf($l['err_pwd_min_length'] ?? 'Le mot de passe doit contenir au moins %d caractères.', $minLen);
    }

    // ── Lettre majuscule obligatoire ───────────────────────────────────────
    if ($requireUpper && !preg_match('/[A-Z]/', $password)) {
        return $l['err_pwd_no_upper'] ?? 'Le mot de passe doit contenir au moins une lettre majuscule (A-Z).';
    }

    // ── Lettre minuscule obligatoire (NOUVEAU — off en legacy) ─────────────
    if ($requireLower && !preg_match('/[a-z]/', $password)) {
        return $l['err_pwd_no_lower'] ?? 'Le mot de passe doit contenir au moins une lettre minuscule (a-z).';
    }

    // ── Chiffre obligatoire ────────────────────────────────────────────────
    if ($requireNumber && !preg_match('/[0-9]/', $password)) {
        return $l['err_pwd_no_digit'] ?? 'Le mot de passe doit contenir au moins un chiffre (0-9).';
    }

    // ── Caractère spécial obligatoire ──────────────────────────────────────
    if ($requireSpecial && !preg_match('/[!@#$%^&*\-_=+]/', $password)) {
        return $l['err_pwd_no_special'] ?? 'Le mot de passe doit contenir au moins un caractère spécial (!@#$%^&*-_=+).';
    }

    // ── Ne doit pas contenir le nom d'utilisateur ──────────────────────────
    if ($username !== '' && stripos($password, $username) !== false) {
        return sprintf($l['err_pwd_has_user'] ?? 'Le mot de passe ne doit pas contenir le nom d\'utilisateur (%s).', $username);
    }

    // ── Ne doit pas contenir le domaine ───────────────────────────────────
    $domainBase = strstr($domain, '.', true) ?: $domain;
    if ($domain !== '' && stripos($password, $domain) !== false) {
        return sprintf($l['err_pwd_has_domain'] ?? 'Le mot de passe ne doit pas contenir le nom de domaine (%s).', $domain);
    }
    if (strlen($domainBase) >= 4 && stripos($password, $domainBase) !== false) {
        return sprintf($l['err_pwd_has_domain'] ?? 'Le mot de passe ne doit pas contenir le nom de domaine (%s).', $domainBase);
    }

    // ── Tous les critères passés — mot de passe valide ────────────────────
    return null;
}

/**
 * Extrait le message d'erreur lisible depuis une réponse API.
 *
 * Raccourci pour accéder à $resp['error'] avec une valeur de repli.
 * Utilisé pour générer des messages d'erreur cohérents dans les fonctions.
 *
 * @param array  $resp     Tableau de réponse retourné par SmarterMailApi
 * @param string $fallback Message par défaut si $resp['error'] est vide
 * @return string          Message d'erreur lisible
 */
function _sm_apiError(array $resp, string $fallback = 'An error occurred.'): string
{
    return $resp['error'] ?? $fallback;
}

/**
 * Initialise l'API SmarterMail et obtient un token SysAdmin.
 *
 * Fonction utilitaire utilisée en DÉBUT DE CHAQUE FONCTION du module.
 * Elle centralise la logique d'initialisation pour éviter la duplication.
 *
 * En cas de succès, retourne :
 *   ['api' => SmarterMailApi, 'token' => string]
 *
 * En cas d'échec (serveur inaccessible, credentials invalides) :
 *   ['error' => string]
 *
 * Usage typique :
 *   $init = _sm_initApi($params);
 *   if (isset($init['error'])) return $init['error']; // Retourner l'erreur à WHMCS
 *   $api     = $init['api'];
 *   $saToken = $init['token'];
 *
 * @param  array $params Tableau $params fourni par WHMCS
 * @return array         ['api' => ..., 'token' => ...] ou ['error' => string]
 */
function _sm_initApi(array $params): array
{
    $api     = SmarterMailApi::fromParams($params);
    $saToken = $api->loginSysAdminFromParams($params);

    if (!$saToken) {
        // Journaliser l'erreur technique pour l'admin — le message client reste générique
        logActivity('SmarterMail [initApi] SA login failed'
            . ' | server: ' . ($params['serverhostname'] ?? '')
            . ' | domain: ' . ($params['domain'] ?? ''));
        return ['error' => (_sm_lang($params)['err_server_connect'] ?? 'Le service courriel est temporairement indisponible.')];
    }

    return ['api' => $api, 'token' => $saToken];
}


/**
 * Initialise l'API SmarterMail et obtient un token Domain Admin via impersonification SA.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  STRATÉGIE D'AUTHENTIFICATION POUR L'ESPACE CLIENT
 * ─────────────────────────────────────────────────────────────────────────────
 *
 *  La connexion directe DA (loginDomainAdminDirect) nécessite que le mot de
 *  passe stocké dans WHMCS corresponde exactement à celui dans SmarterMail.
 *  Ce n'est pas garanti pour les domaines créés manuellement ou migrés.
 *
 *  On utilise plutôt l'impersonification SA → DA :
 *    1. Connexion SA avec les credentials du SERVEUR (tblservers)
 *    2. Impersonification du domaine du SERVICE → token DA limité à CE domaine
 *
 *  SÉCURITÉ :
 *    - Le token DA retourné est strictement limité au domaine du service
 *    - Il ne peut pas accéder aux autres domaines du serveur
 *    - Les credentials SA ne sont jamais exposés au client
 *    - $params['serverusername'] et ['serverpassword'] sont des credentials
 *      serveur, pas des credentials client — ils viennent de tblservers
 *
 *  En cas de succès, retourne :
 *    ['api' => SmarterMailApi, 'token' => string]  (token = daToken via impersonification)
 *
 *  En cas d'échec :
 *    ['error' => string]  avec message détaillé pour debug
 *
 * @param  array $params Tableau $params fourni par WHMCS
 * @return array         ['api' => ..., 'token' => ...] ou ['error' => string]
 */
function _sm_initDomainAdmin(array $params): array
{
    $api    = SmarterMailApi::fromParams($params);
    $domain = $params['domain'];
    // strtolower() : SmarterMail traite les usernames de façon insensible à la casse,
    // mais l'endpoint authenticate-user peut être sensible selon la version.
    // On normalise en minuscules pour cohérence avec _sm_randomUsername() et éviter
    // les échecs d'authentification causés par des majuscules saisies manuellement.
    $daUser = strtolower(trim($params['username'] ?? ''));
    // _sm_decodePassword : neutralise l'encodage HTML appliqué par WHMCS
    // sur $params['password'] (sinon « foo&bar » → « foo&amp;bar » → login KO).
    $daPass = _sm_decodePassword((string) ($params['password'] ?? ''));

    // ── Étape 1 : Connexion SA ───────────────────────────────────
    $saToken = $api->loginSysAdminFromParams($params);
    if (!$saToken) {
        // Journaliser l'erreur technique pour l'admin — le message client reste générique
        logActivity('SmarterMail [initDA] SA login failed'
            . ' | server: ' . ($params['serverhostname'] ?? '')
            . ' | domain: ' . $domain);
        return ['error' => (_sm_lang($params)['err_server_connect'] ?? 'Le service courriel est temporairement indisponible.')];
    }

    // ── Étape 2 : Authentification Domain Admin ────────────────────
    //
    // Si des credentials DA sont enregistrés (username/password du service WHMCS),
    // on utilise la CONNEXION DIRECTE — pas l'impersonification SA.
    //
    // Avantages :
    //   1. Vérifie que le compte est bien lié au bon domaine dans SmarterMail.
    //   2. Évite d'accéder silencieusement au mauvais domaine via le SA.
    //   3. Détecte immédiatement une désynchronisation de credentials.
    //
    // ATTENTION : une authentification réussie ne suffit PAS. Un compte
    // SysAdmin (« Primary Administrator ») s'authentifie parfaitement mais son
    // token est refusé sur les endpoints de domaine (403 « AuthStep not allowed
    // for this endpoint »), ce qui produisait un espace client VIDE sans erreur.
    // On sonde donc le contexte du token avant de l'accepter.
    //
    // Si les credentials sont vides (service jamais provisionné) OU sans
    // contexte de domaine exploitable :
    //   Fallback vers l'impersonification SA.
    //
    if ($daUser !== '' && $daPass !== '') {

        $directResult = $api->loginDomainAdminDirectFull($daUser, $daPass, $domain);

        if ($directResult['token']) {
            // L'authentification seule ne prouve RIEN : SmarterMail délivre un
            // accessToken même quand ce token ne permet AUCUNE opération (jeton
            // d'étape : mot de passe à renouveler, 2FA à compléter). Comme les
            // getters renvoient [] sur échec, l'espace client s'affichait VIDE,
            // sans erreur. On sonde donc le token avant de l'accepter.
            $scope = $api->domainScopeOf($directResult['token']);
            $scopeOk = $scope['ok']
                && ($scope['domain'] === null || $scope['domain'] === strtolower(trim($domain)));

            if ($scopeOk) {
                return ['api' => $api, 'token' => $directResult['token'], 'saToken' => $saToken];
            }

            // Journal ADMIN : la réponse d'authentification complète (sans aucun
            // secret) est le seul moyen de trancher entre les causes possibles.
            logActivity('SmarterMail [initDA] Unusable token for ' . $domain
                . ' | user=' . $daUser
                . ' | probe: HTTP ' . ($scope['code'] ?? '?')
                . ' — ' . ($scope['error'] ?? 'ok')
                . ' | token domain: ' . ($scope['domain'] ?? 'unknown')
                . ' | auth response: ' . json_encode(
                    $directResult['authDiag'] ?? [],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ));

            // ── Jeton d'ÉTAPE : le compte est à débloquer DANS SmarterMail ──
            // Inutile de tenter l'impersonification : le problème n'est pas le
            // domaine, c'est le COMPTE. Et surtout, ne jamais répondre
            // « temporairement indisponible / réessayez plus tard » — attendre
            // ne règle rien et le client n'ouvre alors aucun ticket.
            if (!empty($scope['authStep'])) {
                logActivity('SmarterMail [initDA] ⚠ ACTION REQUIRED on account "' . $daUser
                    . '@' . $domain . '" in SmarterMail: the server requires a step before'
                    . ' any API access (password no longer meets the password'
                    . ' policy, or two-factor authentication to complete). Fix the password'
                    . ' in SmarterMail THEN mirror it in the WHMCS service.');

                return [
                    'error'  => (_sm_lang($params)['err_auth_step_required']
                        ?? 'L\'accès à la gestion de votre service courriel est bloqué par une vérification de sécurité du serveur de courriel. Veuillez ouvrir un ticket de support : une intervention est nécessaire.'),
                    'domain' => $domain,
                ];
            }

            // Autre cause (jeton d'un autre domaine, droits manquants) : plutôt
            // que d'afficher un espace client vide, on bascule sur
            // l'impersonification SA (plus bas), qui fournit un vrai token de domaine.
            logActivity('SmarterMail [initDA] → falling back to SA impersonation for ' . $domain
                . '. Check that the WHMCS service really uses the DOMAIN ADMINISTRATOR.');
        } else {
            // Échec : les credentials WHMCS ne correspondent pas à SmarterMail.
            logActivity('SmarterMail [initDA] Invalid DA credentials for '
                . $domain . ' | user=' . $daUser
                . ' | attempts=' . json_encode($directResult['attemptLog']));

            return [
                // Clé err_domain_not_ready : service commandé mais domaine pas encore créé
                // dans SmarterMail (credentials WHMCS invalides → domaine non prêt).
                'error'          => (_sm_lang($params)['err_domain_not_ready'] ?? 'Ce service courriel n\'est pas encore activé. Veuillez ouvrir un ticket de support.'),
                'domainNotReady' => true,
                'domain'         => $domain,
            ];
        }
    }

    // ─ Repli impersonification SA ─────────────────────────────────────────
    // Atteint dans DEUX cas : aucun credential stocké (service jamais
    // provisionné) OU credentials valides mais sans contexte de domaine
    // exploitable (SysAdmin, ou token d'un autre domaine) — cf. sonde ci-dessus.
    $daResult = $api->loginDomainAdminFull($saToken, $domain);

    if (!$daResult['token']) {
        $code     = $daResult['code'];
        $apiError = (string) ($daResult['error'] ?? '');

        $isDomainMissing = $code === 404
            || ($code === 400 && str_contains($apiError, 'INVALID_PERMISSIONS'));

        if ($isDomainMissing) {
            return [
                // Même message que le bloc direct credentials — domaine non encore provisionné
                'error'          => (_sm_lang($params)['err_domain_not_ready'] ?? 'Ce service courriel n\'est pas encore activé. Veuillez ouvrir un ticket de support.'),
                'domainNotReady' => true,
                'domain'         => $domain,
            ];
        }

        // ── Message d'erreur contextuel selon le code HTTP reçu ──────────────
        // Les détails techniques sont journalisés pour l'admin via logActivity().
        // Le message affiché au client reste générique et non technique.
        $l = _sm_lang($params);

        // Le compte SA du SERVEUR est lui aussi soumis à la machine à états
        // d'authentification : si son mot de passe ne respecte plus la politique
        // du serveur, SmarterMail délivre un jeton d'étape et TOUS les domaines
        // tombent d'un coup. Sans ce test, le symptôme serait « panne serveur ».
        $saAuthStep = SmarterMailApi::isAuthStepRefusal($code, $apiError);

        $hint = match (true) {
            $saAuthStep   => 'ACTION REQUIRED on the SysAdmin account configured in the WHMCS server:'
                             . ' SmarterMail requires a step before any API access (password no'
                             . ' longer meets the password policy, or two-factor'
                             . ' authentication). ALL domains on this server are affected.',
            $code === 401 => 'SA token invalid or expired.',
            $code === 403 => 'The SA account lacks impersonation rights.',
            $code === 0   => 'SmarterMail server unreachable (network/DNS/SSL error).',
            default       => sprintf('API error HTTP %d.', $code),
        };

        // Journaliser les détails techniques pour l'admin — le client ne voit
        // JAMAIS ces informations (identifiants, codes HTTP, messages API).
        logActivity('SmarterMail [initDA] ' . $hint . ' | API: ' . $apiError . ' | domain: ' . $domain);

        // Message client générique — pas de détails techniques, pas de mention
        // d'identifiants, de serveur ou de codes HTTP. Le client est guidé
        // vers le support technique. Un jeton d'étape n'étant PAS temporaire,
        // on évite le « réessayez plus tard » qui dissuaderait d'ouvrir un ticket.
        if ($saAuthStep) {
            return ['error' => $l['err_auth_step_required']
                ?? 'L\'accès à la gestion de votre service courriel est bloqué par une vérification de sécurité du serveur de courriel. Veuillez ouvrir un ticket de support : une intervention est nécessaire.'];
        }

        return ['error' => $l['err_server_connect'] ?? 'Le service courriel est temporairement indisponible.'];
    }

    return ['api' => $api, 'token' => $daResult['token'], 'saToken' => $saToken];
}


// =============================================================================
//  AUTO-LOGIN WEBMAIL (SSO) — PAR BOÎTE COURRIEL
// =============================================================================
//
// Le client accède au webmail d'une boîte SANS ressaisir ses identifiants : le
// module demande au SysAdmin un token d'auto-login à usage unique pour la boîte
// visée, puis redirige le navigateur vers l'URL de connexion automatique.
//
// Point d'entrée unique : customAction=webmailsso&ssouser=<boîte>, câblé sur le
// bouton « Ouvrir le webmail » de la page d'édition d'un compte ET sur l'icône
// de boîte de la grille des comptes. Repli gracieux vers la page de connexion
// manuelle si l'auto-login échoue.
//
// SÉCURITÉ :
//   - Le domaine provient du service WHMCS authentifié ($params) ; le username
//     de boîte est validé (partie locale). Aucun accès à un domaine tiers : le
//     SysAdmin ne peut connecter que des comptes DU domaine du service.
//   - Le token d'auto-login est à usage unique, expire en quelques secondes et
//     n'est JAMAIS exposé au JS de la page (redirection 302 côté serveur).
// =============================================================================

/**
 * Génère une URL d'auto-login webmail pour le service courant.
 *
 * @param array  $params     Paramètres du module WHMCS (service authentifié).
 * @param string $targetUser Username à connecter. Vide = l'admin du domaine
 *                           (username du service) ; renseigné = SSO par boîte.
 * @param string $redirect   Chemin de redirection interne SmarterMail (optionnel).
 * @return array             ['url' => string] en cas de succès,
 *                           ['error' => string] (message client localisé) sinon.
 */
function _sm_buildWebmailSsoUrl(array $params, string $targetUser = '', string $redirect = ''): array
{
    $l = _sm_lang($params);

    // Valide la connexion + le provisioning du domaine ET récupère le token SA.
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        return ['error' => $init['error']];
    }

    $domain  = strtolower(trim((string) ($params['domain'] ?? '')));
    $saToken = (string) ($init['saToken'] ?? '');

    // Cible par défaut : l'admin du domaine (compte du service WHMCS).
    $username = $targetUser !== ''
        ? strtolower(trim($targetUser))
        : strtolower(trim((string) ($params['username'] ?? '')));

    if ($domain === '' || $saToken === '' || $username === '') {
        logActivity('SmarterMail [webmail-sso] Insufficient parameters'
            . ' | domain: ' . $domain
            . ' | user: ' . ($username !== '' ? $username : '(empty)')
            . ' | saToken: ' . ($saToken !== '' ? 'present' : 'missing'));
        return ['error' => $l['err_webmail_sso']
            ?? ($l['err_server_connect'] ?? 'La connexion automatique au webmail a échoué.')];
    }

    $url = $init['api']->getAutoLoginUrl($username, $domain, $saToken, $redirect);
    if ($url === '') {
        logActivity('SmarterMail [webmail-sso] getAutoLoginUrl failed'
            . ' | domain: ' . $domain . ' | user: ' . $username);
        return ['error' => $l['err_webmail_sso']
            ?? ($l['err_server_connect'] ?? 'La connexion automatique au webmail a échoué.')];
    }

    return ['url' => $url];
}


// =============================================================================
//  UTILITAIRE DKIM — Activation avec fallback rollover
// =============================================================================

/**
 * Active la signature DKIM d'un domaine avec fallback automatique vers le rollover.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  POURQUOI CE FALLBACK EST NÉCESSAIRE
 * ─────────────────────────────────────────────────────────────────────────────
 *
 * Sur certaines installations SmarterMail, l'endpoint EnableDkim
 * (POST api/v1/settings/domain/dkim-enable) échoue avec une erreur car
 * DKIM n'a jamais été initialisé sur le domaine — aucune paire de clés
 * RSA n'a encore été générée.
 *
 * Dans ce cas, il FAUT d'abord créer la paire de clés via le mécanisme
 * de rollover (POST api/v1/settings/domain/dkim-create-rollover/{keySize}),
 * puis valider l'enregistrement DNS pour activer la clé.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  FLUX D'EXÉCUTION
 * ─────────────────────────────────────────────────────────────────────────────
 *
 *  TENTATIVE 1 — EnableDkim standard :
 *    POST api/v1/settings/domain/dkim-enable/false
 *    ├─ success=true  → DKIM activé normalement → retourner ['success' => true]
 *    └─ success=false → DKIM non installé → TENTATIVE 2
 *
 *  TENTATIVE 2 — CreateDkimRollover :
 *    POST api/v1/settings/domain/dkim-create-rollover/2048
 *    ├─ success=true  → Clé générée (état « pending ») → retourner [
 *    │                     'success'    => true,
 *    │                     'rollover'   => true,       ← marqueur : via rollover
 *    │                     'publicKey'  => '...',      ← à mettre dans le DNS
 *    │                     'selector'   => '...',
 *    │                  ]
 *    └─ success=false → Les deux méthodes ont échoué → retourner ['success' => false]
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  ÉTAT APRÈS SUCCÈS VIA ROLLOVER
 * ─────────────────────────────────────────────────────────────────────────────
 *
 *  La clé est en état « pending » — la signature DKIM N'est PAS encore active.
 *  Pour finaliser :
 *    - Le client doit ajouter l'enregistrement TXT dans son DNS.
 *    - SmarterMail vérifiera automatiquement (nextCheckUtc) OU
 *    - L'admin peut appeler verifyDkimRollover() manuellement.
 *
 *  Ce comportement est identique à ce que ferait EnableDkim lorsqu'il crée
 *  un enregistrement « pending » — la différence est uniquement dans l'API
 *  appelée pour obtenir ce résultat.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  SÉCURITÉ
 * ─────────────────────────────────────────────────────────────────────────────
 *
 *  - Le token DA passé en paramètre est TOUJOURS limité au domaine du service
 *    WHMCS du client — impossible d'agir sur un autre domaine.
 *  - La taille de clé 2048 est la valeur recommandée par l'IETF (RFC 6376).
 *    Elle est codée en dur ici pour éviter qu'un paramètre externe puisse
 *    forcer une clé trop faible (ex: 512 bits).
 *  - Aucune information sensible (token DA, clé privée) n'est loguée.
 *    Seuls le domaine et le résultat (succès/échec) sont journalisés.
 *
 * @param SmarterMailApi $api      Instance API déjà initialisée
 * @param string         $daToken  Token Domain Admin valide pour le domaine
 * @param string         $domain   Nom de domaine (pour la journalisation uniquement)
 * @return array {
 *   'success'   : bool   — true si l'opération a réussi (EnableDkim OU rollover)
 *   'rollover'  : bool   — true si c'est le rollover qui a été utilisé
 *   'publicKey' : string — clé publique (disponible seulement si rollover=true)
 *   'selector'  : string — sélecteur DNS (disponible seulement si rollover=true)
 *   'error'     : string — message d'erreur si success=false
 * }
 */
function _sm_enableOrRolloverDkim(SmarterMailApi $api, string $daToken, string $domain): array
{
    // ── ÉTAPE 1 : Appeler EnableDkim ──────────────────────────────────────
    //
    // EnableDkim est appelé en premier, mais son code retour success=true
    // n'est PAS suffisant pour confirmer que le DKIM est réellement activé.
    // Sur certaines versions de SmarterMail, l'endpoint répond success=true
    // même quand aucune paire de clés RSA n'a jamais été générée pour ce
    // domaine — l'appel "réussit" sans effet observable.
    //
    // C'est pourquoi on NE SE FIE PAS au seul retour de EnableDkim.
    // On vérifie systématiquement la présence d'une clé réelle à l'étape 2.
    $api->enableDkim($daToken, false);
    // Le résultat de enableDkim est intentionnellement ignoré ici.
    // On considère qu'un éventuel échec HTTP sera détecté à l'étape suivante
    // (absence de clé dans getDomainSettings). Ce design évite de traiter
    // différemment un vrai échec d'un succès silencieux.

    // ── ÉTAPE 2 : Vérifier la présence effective d'une clé DKIM ──────────
    //
    // On interroge getDomainSettings pour inspecter le sous-objet
    // « domainKeysSettings » qui contient la clé DKIM active du domaine.
    //
    // Les champs significatifs :
    //   domainKeysSettings.publicKey → clé publique RSA brute (non vide = clé présente)
    //   domainKeysSettings.selector  → sélecteur DNS (ex: « selector1 »)
    //
    // Si publicKey ET selector sont non vides, EnableDkim a bien initialisé
    // ou réactivé une clé DKIM existante → succès confirmé.
    //
    // Si l'un ou l'autre est vide (ou domainKeysSettings absent), cela signifie
    // que EnableDkim n'a pas créé de clé — on doit passer au rollover.
    $domSettings    = $api->getDomainSettings($daToken);
    $dkimRaw        = $domSettings['domainKeysSettings'] ?? [];

    // ── Vérification de la clé active (champs directs) ───────────────────
    // Ces champs sont peuplés quand SmarterMail a une clé active confirmée.
    $activeKey      = trim((string) ($dkimRaw['publicKey'] ?? ''));
    $activeSelector = trim((string) ($dkimRaw['selector']  ?? ''));

    // ── Vérification de la clé pending (sous-objet pending) ──────────────
    // Peuplé quand une clé a été créée (rollover ou EnableDkim first-time)
    // mais que le DNS n'a pas encore été validé par SmarterMail.
    // C'est l'état normal après CreateDkimRollover ou EnableDkim sur un domaine
    // qui n'avait jamais eu de DKIM — la clé existe, le DNS reste à configurer.
    $pendingRaw      = $dkimRaw['pending'] ?? [];
    $pendingKey      = trim((string) ($pendingRaw['publicKey'] ?? ''));
    $pendingSelector = trim((string) ($pendingRaw['selector']  ?? ''));

    if ($activeKey !== '' && $activeSelector !== '') {
        // ── Clé ACTIVE confirmée ─────────────────────────────────────────
        // EnableDkim a activé ou réactivé une clé existante.
        logActivity('SmarterMail [DKIM] Active key confirmed for ' . $domain
            . ' | selector: ' . $activeSelector . ' — EnableDkim OK.');
        return [
            'success'   => true,
            'rollover'  => false,
            'publicKey' => $activeKey,
            'selector'  => $activeSelector,
        ];
    }

    if ($pendingKey !== '' && $pendingSelector !== '') {
        // ── Clé PENDING détectée ─────────────────────────────────────────
        // EnableDkim a créé une clé initiale mais elle est en attente de
        // validation DNS. Pas besoin de rollover — la clé existe, le client
        // doit simplement ajouter l'enregistrement DNS.
        logActivity('SmarterMail [DKIM] Pending key confirmed for ' . $domain
            . ' | selector: ' . $pendingSelector . ' — EnableDkim created a pending key.');
        return [
            'success'   => true,
            'rollover'  => false,   // EnableDkim a fonctionné (clé pending = normal)
            'publicKey' => $pendingKey,
            'selector'  => $pendingSelector,
        ];
    }

    // ── ÉTAPE 3 : Aucune clé détectée (ni active, ni pending) ─────────────
    //
    // EnableDkim n'a eu aucun effet observable : ni clé active, ni clé pending.
    // Cela se produit quand DKIM n'a jamais été installé sur ce serveur
    // SmarterMail. On crée la paire de clés via CreateDkimRollover.
    //
    // Taille 2048 bits : recommandation IETF RFC 6376 §3.3.
    //   → Plus sécurisée que 1024 sans impact sur les performances de signature.
    //   → 4096 bits peut causer des problèmes de fragmentation UDP des réponses
    //     DNS et des incompatibilités avec certains serveurs de réception.
    logActivity('SmarterMail [DKIM] No key detected after EnableDkim for '
        . $domain . ' — trying CreateDkimRollover (2048 bits).');

    $rolloverResp = $api->createDkimRollover($daToken, 2048);

    if (!$rolloverResp['success']) {
        // Les deux approches ont échoué — rien de plus à tenter.
        // Le domaine est fonctionnel sans DKIM ; l'admin doit investiguer
        // manuellement dans la console SmarterMail.
        $rolloverError = $rolloverResp['error'] ?? 'unknown error';
        logActivity('SmarterMail [DKIM] CreateDkimRollover failed for ' . $domain
            . ' (' . $rolloverError . ') — DKIM not enabled, manual intervention required.');
        return [
            'success'  => false,
            'rollover' => true,   // Indique qu'on a TENTÉ le rollover (pour les logs)
            'error'    => 'EnableDkim had no effect + CreateDkimRollover: ' . $rolloverError,
        ];
    }

    // ── Rollover réussi — extraire la clé et le sélecteur ─────────────────
    //
    // L'API CreateDkimRollover retourne directement la clé publique et le
    // sélecteur dans la réponse (contrairement à EnableDkim qui nécessite
    // un appel getDomainSettings séparé pour les lire).
    //
    // La clé est en état « pending » — elle ne signera pas encore les
    // courriels jusqu'à ce que SmarterMail valide l'enregistrement DNS
    // (automatiquement via nextCheckUtc, ou manuellement via verifyDkimRollover).
    $data          = $rolloverResp['data'] ?? [];
    $rolloverKey   = trim((string) ($data['publicKey'] ?? ''));
    $rolloverSel   = trim((string) ($data['selector']  ?? ''));

    logActivity('SmarterMail [DKIM] CreateDkimRollover succeeded for ' . $domain
        . ' | selector: ' . ($rolloverSel ?: 'unknown')
        . ' — Key awaiting DNS validation (pending).');

    return [
        'success'   => true,
        'rollover'  => true,          // La clé est « pending » — DNS requis
        'publicKey' => $rolloverKey,
        'selector'  => $rolloverSel,
    ];
}


// =============================================================================
//
//  Ces fonctions sont appelées par WHMCS lors des actions sur le service.
//  Elles doivent retourner "success" ou un message d'erreur.
// =============================================================================

/**
 * Provisionnement initial — Crée le domaine courriel dans SmarterMail.
 *
 * Appelé par WHMCS lors de :
 *   - L'activation manuelle par un admin (Admin → Client → Services → Activer)
 *   - La commande d'un client si l'activation automatique est configurée
 *   - Un clic sur "Create" dans la vue d'un service admin
 *
 * ÉTAPES EXÉCUTÉES :
 *   1. Vérification que le domaine n'existe PAS déjà dans SmarterMail
 *      (évite les doublons si CreateAccount est appelé deux fois par erreur)
 *   2. Génération du compte admin secret (username 10 chars aléatoires + password fort)
 *   3. Sauvegarde des credentials dans WHMCS (champs username/password du service)
 *   4. Création du domaine dans SmarterMail via l'API
 *   5. Application des paramètres supplémentaires (EAS/MAPI/forwarding)
 *   6. En cas d'erreur à l'étape 5 : rollback (suppression du domaine créé)
 *
 * @param array $params Paramètres WHMCS (voir entête du fichier)
 * @return string       "success" ou message d'erreur
 */
function smartermail_CreateAccount(array $params): string
{
    $domain = $params['domain'];

    // ── Étape 1 : Initialiser l'API et se connecter ───────────────────────
    $init = _sm_initApi($params);
    if (isset($init['error'])) {
        return $init['error'];
    }
    /** @var SmarterMailApi $api */
    $api     = $init['api'];
    $saToken = $init['token'];

    // ── Étape 2 : Vérifier que le domaine n'existe pas déjà ───────────────
    // Cela peut arriver si :
    //   - Un domaine a été créé manuellement dans SmarterMail
    //   - CreateAccount a été appelé deux fois (bug ou retry)
    //   - Un ancien client avait le même domaine
    if ($api->domainExists($domain, $saToken)) {
        // Cas : domaine créé manuellement dans SmarterMail ou double appel de CreateAccount.
        // %s = nom de domaine pour que l'admin identifie rapidement le conflit.
        $l = _sm_lang($params);
        return sprintf(
            $l['err_domain_exists'] ?? 'Erreur : Le domaine « %s » existe déjà dans SmarterMail. Créez manuellement le service ou contactez votre administrateur.',
            $domain
        );
    }

    // ── Étape 3 : Résoudre le compte administrateur secret ─────────────────
    //
    // LOGIQUE DE RÉSOLUTION (priorité décroissante) :
    //
    //   A) WHMCS a un username ET un password → vérifier la solidité :
    //        - Username < 8 chars  → jugé trop court/prévisible → régénérer
    //        - Password ne passe pas la validation → régénérer
    //      Si l'un des deux est régénéré, $credentialsUpdated = true
    //      et les deux valeurs seront sauvegardées dans WHMCS à l'étape 4b.
    //
    //   B) Un des deux champs est vide → générer les deux entièrement.
    //
    // POURQUOI 8 caractères minimum pour le username ?
    //   Un username court (ex: "ab", "john", "admin") est facilement devinable
    //   par énumération. Le compte Primary Admin est le seul compte avec accès
    //   Domain Admin — il doit être difficile à retrouver. 10 chars aléatoires
    //   minuscules offrent 26^10 ≈ 141 billions de combinaisons.
    //
    // NOTE : _sm_randomUsername() génère des lettres minuscules uniquement
    //        pour assurer la compatibilité maximale avec SmarterMail.
    // strtolower() appliqué immédiatement : si un admin a saisi "AdminUser"
    // manuellement dans WHMCS, on normalise ici avant tout traitement.
    $adminUser = strtolower(trim($params['username'] ?? ''));
    // _sm_decodePassword : voir helper ; corrige les entités HTML que WHMCS
    // pourrait avoir appliquées (& → &amp;, < → &lt;, etc.).
    $adminPass = _sm_decodePassword((string) ($params['password'] ?? ''));

    // Indique si les credentials ont été modifiés → déclenche la mise à jour WHMCS
    $credentialsUpdated = false;

    if ($adminUser === '' || $adminPass === '') {
        // ── Cas B : l'un des deux champs est vide → générer les deux ──────
        // On génère TOUJOURS les deux ensemble pour garantir la cohérence.
        // Si seul le username était vide, le password saisi manuellement
        // pourrait ne pas satisfaire nos critères — on génère tout.
        $adminUser = _sm_randomUsername(10);
        $adminPass = _sm_randomPassword(24);
        $credentialsUpdated = true;
        logActivity('SmarterMail [CreateAccount] Credentials generated automatically for ' . $domain);

    } else {
        // ── Cas A : les deux champs sont présents — vérifier la solidité ──

        // Vérification du username : longueur minimale de 8 caractères
        // Un admin peut avoir saisi "admin", "test", etc. → remplacer silencieusement
        if (strlen($adminUser) < 8) {
            $oldUser   = $adminUser;
            $adminUser = _sm_randomUsername(10);
            $credentialsUpdated = true;
            logActivity('SmarterMail [CreateAccount] Username too short ('
                . strlen($oldUser) . ' chars) replaced with a generated username (10 chars) for ' . $domain);
        }

        // Vérification du password : tous les critères de sécurité
        // On valide avec le username FINAL (potentiellement régénéré) pour
        // s'assurer que le mot de passe ne contient pas le nouveau username non plus.
        $pwdError = _sm_validateAdminPassword($adminPass, $adminUser, $domain, $params);
        if ($pwdError !== null) {
            // Mot de passe trop faible → générer un password fort aléatoire
            // Le nouveau password passe forcément la validation (générateur garanti)
            $adminPass = _sm_randomPassword(24);
            $credentialsUpdated = true;
            logActivity('SmarterMail [CreateAccount] Password did not meet the requirements ('
                . $pwdError . ') — replaced with a generated password for ' . $domain);
        }
    }


    // ── Étape 4 : Créer le domaine dans SmarterMail ───────────────────────
    // Config résolue : forfait sélectionné (configoption24) sinon options héritées.
    // Byte-identique au comportement historique quand aucun forfait n'est lié.
    $pkg      = _sm_packageFromParams($params);
    $maxUsers = (int) $pkg['max_users'];
    $outIP    = $pkg['outbound_ip'];

    // (Étape 3) Quota disque : en mode 'block', pousser maxSize = quota×1024³ au
    // serveur (SmarterMail refuse alors le stockage au-delà) ; en 'bill'/'notify',
    // 0 (illimité côté serveur — la facturation gère l'excédent / l'alerte).
    $maxSizeBytes = _sm_quotaMaxSizeBytes($pkg);

    $domainOptions = [
        // Champs documentés dans domainData (voir doc API domain-put)
        'path'       => rtrim($pkg['domain_path'], '\\') . '\\' . $domain,
        'hostname'   => 'mail.' . $domain,
        'userLimit'  => $maxUsers,
        'maxSize'    => $maxSizeBytes,   // 0 = illimité ; >0 = plafond (mode block)
        'aliasLimit' => 0,   // Illimité
        'listLimit'  => 0,   // Illimité
        // outgoingIP est appliqué via setDomainSettings() après création (non documenté dans domain-put)
    ];

    $createResp = $api->createDomain($domain, $adminUser, $adminPass, $domainOptions, $saToken);
    if (!$createResp['success']) {
        $msg = $createResp['error'] ?? '';
        $l   = _sm_lang($params);
        // Retourner des messages d'erreur lisibles pour les cas communs
        if (str_contains($msg, 'NAME_IN_USE')) {
            // Conflit de nom détecté par l'API SmarterMail — domaine déjà enregistré
            return sprintf($l['err_domain_duplicate'] ?? 'Erreur : Le domaine « %s » est déjà utilisé dans SmarterMail.', $domain);
        }
        // Erreur générique — inclure le message brut de l'API pour le débogage admin
        return sprintf($l['err_create_domain'] ?? 'Erreur lors de la création du domaine : %s', $msg);
    }

    // ── Étape 4b : Sauvegarder les credentials dans WHMCS ────────────────
    //
    // On sauvegarde dès que $credentialsUpdated = true, c'est-à-dire :
    //   - Cas B : credentials entièrement générés (champs vides dans WHMCS)
    //   - Cas A : username trop court ou password trop faible → renforcés
    //
    // IMPORTANT : La sauvegarde se fait APRÈS la création réussie du domaine
    // pour éviter d'écraser les credentials WHMCS si la création échoue.
    //
    // POURQUOI Capsule plutôt que localAPI('UpdateClientProduct') ?
    // ─────────────────────────────────────────────────────────────
    //   localAPI() passe par toute la couche WHMCS (validation, hooks, permissions).
    //   Dans certains contextes d'exécution (provisionnement automatique, cron,
    //   appel depuis un hook), localAPI() peut silencieusement échouer ou retourner
    //   une erreur de permission sans lever d'exception — les credentials ne seraient
    //   pas mis à jour sans qu'on s'en aperçoive.
    //
    //   Capsule écrit directement dans tblhosting, exactement comme WHMCS le fait
    //   lui-même en interne. C'est fiable dans TOUS les contextes d'exécution.
    //
    // CHIFFREMENT DU MOT DE PASSE :
    // ─────────────────────────────
    //   WHMCS stocke tblhosting.password chiffré via sa propre fonction encrypt().
    //   Écrire le mot de passe en clair corromprait la colonne et empêcherait
    //   WHMCS de le déchiffrer dans $params['password'] lors des prochains appels.
    //   On DOIT appeler encrypt() avant d'écrire dans la DB.
    //
    //   WHMCS déchiffre automatiquement via decrypt() quand il remplit $params.
    //   La fonction encrypt() est une globale WHMCS, disponible partout dans les modules.
    if ($credentialsUpdated) {
        try {
            $sid = (int) $params['serviceid'];

            // Vérification de sécurité : on s'assure que l'ID de service est valide
            // et que la ligne existe avant d'écrire — évite un UPDATE sans WHERE cible.
            if ($sid <= 0) {
                throw new \RuntimeException('Invalid service ID: ' . $params['serviceid']);
            }

            // Chiffrer le mot de passe via la fonction globale WHMCS avant stockage.
            // encrypt() utilise la clé de chiffrement configurée dans WHMCS (config.php).
            // Le username n'est PAS chiffré dans tblhosting — il est stocké en clair.
            $encryptedPassword = encrypt($adminPass);

            $updated = Capsule::table('tblhosting')
                ->where('id', $sid)
                ->update([
                    'username' => $adminUser,       // Stocké en clair dans tblhosting
                    'password' => $encryptedPassword, // Doit être chiffré via encrypt()
                ]);

            // $updated = nombre de lignes affectées (0 si l'ID n'existe pas)
            if ($updated === 0) {
                logActivity('SmarterMail [CreateAccount] WARNING: no row updated '
                    . 'in tblhosting for serviceid=' . $sid . ' (domain: ' . $domain . '). '
                    . 'Does the service still exist in WHMCS?');
            } else {
                logActivity('SmarterMail [CreateAccount] Credentials updated in tblhosting '
                    . 'for ' . $domain . ' (serviceid=' . $sid . ').');
            }

        } catch (\Throwable $e) {
            // Non bloquant — le domaine est créé dans SmarterMail mais WHMCS
            // affichera encore les anciennes valeurs. L'admin peut corriger manuellement
            // depuis Admin → Services → [Service] → Module Settings.
            logActivity('SmarterMail [CreateAccount] Unable to save the credentials '
                . 'for ' . $domain . ': ' . $e->getMessage());
        }
    }

    // ── Étape 5 : Appliquer les paramètres supplémentaires du domaine ──────
    // Ces paramètres contrôlent les fonctionnalités disponibles pour le domaine.
    //
    // LOGIQUE DE DÉCISION pour enableActiveSyncAccountManagement /
    //                           enableMapiEwsAccountManagement :
    //
    //   On active la gestion EAS/MAPI au niveau du domaine SmarterMail si
    //   configoption14/15 = 'on' (l'offre est activée dans la config du produit).
    //   La disponibilité est désormais pilotée par la configuration WHMCS,
    //   indépendamment du prix configuré. Cela permet :
    //     - D'offrir EAS/MAPI gratuitement (option on, prix = 0)
    //     - De désactiver l'accès client même si un prix est configuré
    //       (pour gérer les activations manuellement)
    $enableEas  = $pkg['offer_eas'];
    $enableMapi = $pkg['offer_mapi'];

    $outIPValue = ($outIP === 'default' ? '' : $outIP);

    $settingsResp = $api->setDomainSettings($domain, [
        'isEnabled'                         => true,
        'enableMailForwarding'              => true,
        'enableSmtpAccounts'               => true,
        'enableActiveSyncAccountManagement' => $enableEas,
        'enableMapiEwsAccountManagement'    => $enableMapi,
        // outgoingIP appliqué ici (champ de setDomainSettings, pas de domain-put)
        'outgoingIP'                        => $outIPValue,
    ], $saToken);

    if (!$settingsResp['success']) {
        // ROLLBACK : Si l'application des paramètres échoue, supprimer le domaine
        // pour ne pas laisser un domaine dans un état incohérent
        $api->deleteDomain($domain, true, $saToken);
        // err_config_domain : %s = message d'erreur brut retourné par l'API
        return sprintf(
            _sm_lang($params)['err_config_domain'] ?? 'Erreur lors de la configuration du domaine (domaine supprimé) : %s',
            _sm_apiError($settingsResp)
        );
    }

    // ── Étape 6 : Activer la signature DKIM ───────────────────────────────
    // Nécessite un token Domain Admin — on impersonifie le DA via le SA.
    // ── Étape 6 : Activer la signature DKIM ───────────────────────────────
    //
    // COMPORTEMENT AVEC FALLBACK AUTOMATIQUE :
    //   1re tentative : EnableDkim standard
    //      POST api/v1/settings/domain/dkim-enable/false
    //      Fonctionne si DKIM a déjà été initialisé une fois sur ce domaine.
    //
    //   2e tentative  : CreateDkimRollover (si EnableDkim échoue)
    //      POST api/v1/settings/domain/dkim-create-rollover/2048
    //      Utilisé lorsque DKIM n'a JAMAIS été installé — génère la paire
    //      de clés RSA initiale en mode « pending » (attente validation DNS).
    //
    // NON BLOQUANT : Si les deux méthodes échouent, le domaine est quand même
    // créé et fonctionnel sans DKIM. L'admin verra l'erreur dans les logs
    // WHMCS et le client pourra activer DKIM depuis l'espace client.
    //
    // Token DA requis : on impersonifie via le SA (credentials DA pas encore
    // stockés à ce stade du provisionnement — CreateAccount vient de les créer).
    $daResult = $api->loginDomainAdminFull($saToken, $domain);
    if ($daResult['token']) {
        // _sm_enableOrRolloverDkim() gère le fallback EnableDkim → CreateDkimRollover.
        // Résultat journalisé dans la fonction — on n'a pas besoin de traiter ici.
        _sm_enableOrRolloverDkim($api, $daResult['token'], $domain);
    } else {
        // Token DA impossible à obtenir — DKIM ignoré (domaine fonctionnel sans DKIM).
        // Le client pourra activer DKIM depuis l'espace client après provisionnement.
        logActivity('SmarterMail [CreateAccount] DA token unavailable for DKIM on '
            . $domain . ' (HTTP ' . $daResult['code'] . ') — DKIM skipped.');
    }

    return 'success';
}

/**
 * Suspension du compte — Désactive le domaine dans SmarterMail.
 *
 * Appelé par WHMCS lors de :
 *   - Suspension manuelle par un admin
 *   - Facture impayée (si la suspension automatique est configurée dans WHMCS)
 *   - Dépassement d'une limite (si configuré)
 *
 * EFFET : Le domaine devient inaccessible (connexions refusées, courriels refusés).
 * Les données sont conservées intactes. La réactivation (UnsuspendAccount) restore
 * tout immédiatement.
 *
 * @param array $params Paramètres WHMCS
 * @return string       "success" ou message d'erreur
 */
function smartermail_SuspendAccount(array $params): string
{
    $init = _sm_initApi($params);
    if (isset($init['error'])) {
        return $init['error'];
    }

    // setDomainEnabled(false) = envoyer { "domainSettings": { "isEnabled": false } }
    $resp = $init['api']->setDomainEnabled($params['domain'], false, $init['token']);
    // err_suspend : %s = message d'erreur brut de l'API (pour débogage admin)
    return $resp['success'] ? 'success' : sprintf(
        _sm_lang($params)['err_suspend'] ?? 'Erreur lors de la suspension : %s',
        _sm_apiError($resp)
    );
}

/**
 * Réactivation du compte — Réactive le domaine dans SmarterMail.
 *
 * Appelé par WHMCS lors de :
 *   - Réactivation manuelle par un admin
 *   - Paiement d'une facture impayée (si configuré)
 *
 * @param array $params Paramètres WHMCS
 * @return string       "success" ou message d'erreur
 */
function smartermail_UnsuspendAccount(array $params): string
{
    $init = _sm_initApi($params);
    if (isset($init['error'])) {
        return $init['error'];
    }

    $resp = $init['api']->setDomainEnabled($params['domain'], true, $init['token']);
    // err_unsuspend : %s = message d'erreur brut de l'API
    return $resp['success'] ? 'success' : sprintf(
        _sm_lang($params)['err_unsuspend'] ?? 'Erreur lors de la réactivation : %s',
        _sm_apiError($resp)
    );
}

/**
 * Résiliation du compte — Supprime le domaine et optionnellement ses données.
 *
 * Appelé par WHMCS lors de :
 *   - Résiliation manuelle par un admin
 *   - Expiration du service (si configuré)
 *
 * ⚠️  ATTENTION : Cette action est IRRÉVERSIBLE si configoption8 = 'on'.
 *
 * Le comportement de suppression des données est contrôlé par configoption8 :
 *   - "on"  → Supprime le domaine ET tous les fichiers courriel du disque
 *   - autre → Supprime le domaine de SmarterMail mais conserve les fichiers
 *
 * @param array $params Paramètres WHMCS
 * @return string       "success" ou message d'erreur
 */
function smartermail_TerminateAccount(array $params): string
{
    $init = _sm_initApi($params);
    if (isset($init['error'])) {
        return $init['error'];
    }

    // Lire la configuration : supprimer les données sur disque ?
    $deleteData = ($params['configoption8'] === 'on');

    $resp = $init['api']->deleteDomain($params['domain'], $deleteData, $init['token']);

    // (P1.4) Idempotence : un domaine déjà ABSENT de SmarterMail (HTTP 404) ne doit
    // pas bloquer la résiliation WHMCS (cas : suppression manuelle côté serveur, ou
    // résiliation précédente partiellement aboutie). On poursuit alors les nettoyages.
    // Toute autre erreur (réseau, permissions…) reste bloquante pour permettre un essai.
    if (!$resp['success']) {
        if ((int) ($resp['code'] ?? 0) === 404) {
            logActivity('SmarterMail [TerminateAccount] Domain "' . $params['domain']
                . '" already absent from SmarterMail (404) — termination treated as idempotent.');
        } else {
            // err_terminate : %s = message d'erreur brut de l'API SmarterMail
            return sprintf(
                _sm_lang($params)['err_terminate'] ?? 'Erreur lors de la résiliation : %s',
                _sm_apiError($resp)
            );
        }
    }

    // ── (P1.4) Purge DIRECTE des enregistrements EAS/MAPI de ce service ──────
    // _sm_cleanProtoUsage() filtre sur domainstatus IN (Cancelled/Fraud/Terminated),
    // or WHMCS ne bascule le statut à Terminated qu'APRÈS le retour de cette fonction
    // → l'appel filtré était un no-op. On supprime donc directement par serviceid
    // (le contexte de résiliation fait autorité).
    try {
        _sm_ensureProtoUsageTable();
        Capsule::table('mod_sm_proto_usage')
            ->where('serviceid', (int) $params['serviceid'])
            ->delete();
    } catch (\Throwable $e) {
        logActivity('SmarterMail [TerminateAccount] purge proto_usage service #'
            . ($params['serviceid'] ?? '?') . ' : ' . $e->getMessage());
    }

    // ── Nettoyage du cache DNS pour ce domaine ───────────────────────────
    // Évite de garder des entrées orphelines qui ne seront plus jamais
    // utilisées (TTL = 4 h, donc invalidation naturelle après ~4 h, mais
    // plus propre de purger immédiatement). Couvre SPF, DKIM, DMARC,
    // Autodiscover (CNAME + SRV) et toute clé DKIM avec sélecteur variable.
    try {
        $purged = _sm_purgeDnsCacheForDomain((string) ($params['domain'] ?? ''));
        if ($purged > 0) {
            logActivity(sprintf(
                'SmarterMail TerminateAccount [dns-cache] %d DNS cache entry(ies) purged for domain %s.',
                $purged,
                $params['domain'] ?? '?'
            ));
        }
    } catch (\Throwable $e) {
        // Non bloquant — l'échec de purge n'empêche pas la résiliation
        logActivity('SmarterMail TerminateAccount [dns-cache] EXCEPTION: ' . $e->getMessage());
    }

    return 'success';
}

/**
 * Changement de mot de passe du compte Primary Admin — Appelé par WHMCS.
 *
 * WHMCS appelle cette fonction quand un admin change le mot de passe depuis
 * la page de détails du service (Admin → Client → Services → Change Password).
 *
 * Le mot de passe fourni dans $params['password'] est le nouveau mot de passe
 * déjà saisi par l'admin dans WHMCS. WHMCS se charge de le stocker dans la DB
 * après un retour 'success' — pas besoin de l'écrire manuellement.
 *
 * Le compte concerné est le Primary Admin (Domain Admin secret) dont le
 * username est stocké dans $params['username'].
 *
 * @param array $params Paramètres WHMCS — $params['password'] = nouveau mot de passe
 * @return string       "success" ou message d'erreur
 */
function smartermail_ChangePassword(array $params): string
{
    // ChangePassword utilise _sm_initApi (SA) + impersonification SA — PAS _sm_initDomainAdmin.
    // Raison : WHMCS passe le NOUVEAU mot de passe dans $params['password'].
    // _sm_initDomainAdmin tenterait de se connecter avec ce nouveau mot de passe
    // alors que SmarterMail a encore l'ancien — la connexion directe DA échouerait.
    // Le SA peut impersonifier sans connaître le mot de passe DA.
    $init = _sm_initApi($params);
    if (isset($init['error'])) return $init['error'];

    $api      = $init['api'];
    $saToken  = $init['token'];
    // strtolower() pour cohérence — SmarterMail stocke les usernames en minuscules
    $username = strtolower(trim($params['username'] ?? ''));
    $domain   = $params['domain'];
    // _sm_decodePassword : décode les entités HTML potentiellement appliquées
    // par WHMCS sur $params['password'] (cas typique : « foo&bar » devient
    // « foo&amp;bar » côté admin WHMCS lors d'un changement manuel).
    $password = _sm_decodePassword((string) ($params['password'] ?? ''));

    // ── Validation : username présent ─────────────────────────────────────
    // Sans username, on ne peut pas identifier le compte DA à modifier dans WHMCS.
    if ($username === '') {
        return _sm_lang($params)['err_admin_user_missing'] ?? 'Nom d\'utilisateur admin non configuré dans WHMCS.';
    }

    // ── Validation : mot de passe non vide ────────────────────────────────
    if ($password === '') {
        return _sm_lang($params)['err_new_pwd_empty'] ?? 'Le nouveau mot de passe ne peut pas être vide.';
    }

    // ── Validation complète des critères de sécurité ──────────────────────
    //
    // POURQUOI cette validation ici et pas seulement côté client ?
    //   - Le formulaire "Change Password" de l'admin WHMCS (clientsservices.php)
    //     est une interface native WHMCS qui n'a PAS de champs de configuration
    //     personnalisés : on ne peut pas y injecter de JS de validation.
    //   - Un admin pourrait saisir "patate" ou "123456" et WHMCS l'enverrait
    //     directement à ce module sans aucune vérification préalable.
    //   - La seule barrière fiable est donc côté PHP, ici, avant tout appel API.
    //
    // _sm_validateAdminPassword() lit les mêmes configoptions que le reste du
    // module (longueur min, majuscule, chiffre, caractère spécial).
    // Elle retourne null si le mot de passe est valide, ou un message d'erreur.
    $validationError = _sm_validateAdminPassword($password, $username, $domain, $params);
    if ($validationError !== null) {
        // Journaliser la tentative sans révéler le mot de passe en clair
        logActivity('SmarterMail [ChangePassword] Password rejected for '
            . $username . '@' . $domain . ' — rule: ' . $validationError);
        return $validationError;
    }

    // ── Impersonifier le DA via SA ────────────────────────────────────────
    $daResult = $api->loginDomainAdminFull($saToken, $domain);
    if (!$daResult['token']) {
        // err_domain_http_access : %s = domaine, %d = code HTTP retourné par SmarterMail
        return sprintf(
            _sm_lang($params)['err_domain_http_access'] ?? 'Impossible d\'accéder au domaine %s (HTTP %d).',
            $domain,
            (int) $daResult['code']
        );
    }

    $email = $username . '@' . $domain;
    $resp  = $api->updateUser($email, ['password' => $password], null, $daResult['token']);

    // err_pwd_change_api : %s = message d'erreur brut retourné par l'API SmarterMail
    return $resp['success'] ? 'success' : sprintf(
        _sm_lang($params)['err_pwd_change_api'] ?? 'Erreur lors du changement de mot de passe : %s',
        _sm_apiError($resp)
    );
}


/**
 * Mise à jour de l'utilisation disque — Appelé par le cron WHMCS.
 *
 * RÔLE DE CETTE FONCTION vs MetricProvider :
 * ─────────────────────────────────────────
 *  UsageUpdate()     → Met à jour tblhosting.diskusage (en MB)
 *                      Utilisé par hooks.php pour calculer les tranches de facturation.
 *                      WHMCS affiche aussi cette valeur dans l'admin.
 *
 *  MetricProvider()  → Collecte TOUTES les métriques (disque + email + EAS + MAPI)
 *                      Stockées dans les tables internes WHMCS de métriques.
 *                      Affichées dans l'onglet "Utilisation" du service.
 *
 * UsageUpdate() collecte uniquement le disque car c'est la seule valeur
 * dont hooks.php a besoin dans tblhosting.diskusage pour la facturation.
 * Les autres métriques sont gérées exclusivement par MetricProvider.
 *
 * @param array $params Paramètres WHMCS
 * @return array        ['diskusage' => float, ...] ou ['error' => string]
 */
function smartermail_UsageUpdate(array $params): array
{
    // ── Garde : domaine manquant ou null ──────────────────────────────────
    //
    // Le cron WHMCS (UpdateServerUsage) appelle cette fonction pour TOUS les
    // services rattachés au serveur, y compris ceux dont le provisionnement
    // est incomplet (status Pending, domain non encore renseigné, etc.).
    //
    // Si $params['domain'] est null ou vide, getDomainDiskUsageGB() reçoit
    // null comme premier argument et lève un TypeError fatal (type hint string).
    //
    // Correction : on retourne silencieusement 0 MB sans appel API.
    // WHMCS ignorera cette valeur (diskusage = 0) sans bloquer le cron.
    // Un log d'activité est émis pour faciliter le diagnostic admin.
    // (Étape 3) Limite disque pour la jauge native WHMCS = quota du produit (Mo),
    // dans tous les modes (block/bill/notify). 0 si aucun quota défini.
    $diskLimitMB = _sm_quotaDiskLimitMB(_sm_packageFromParams($params));

    $domain = trim((string) ($params['domain'] ?? ''));
    if ($domain === '') {
        logActivity(
            'SmarterMail UsageUpdate skipped — missing domain for service #'
            . ($params['serviceid'] ?? '?')
            . '. The service may be awaiting provisioning.'
        );
        return [
            'diskusage'  => 0,
            'disklimit'  => $diskLimitMB,
            'bwusage'    => 0,
            'bwlimit'    => 0,
            'carryoveru' => 0,
        ];
    }

    $init = _sm_initApi($params);
    if (isset($init['error'])) {
        return ['error' => $init['error']];
    }

    $usageGB = $init['api']->getDomainDiskUsageGB($domain, $init['token']);

    // (P1.4) usageGB < 0 = données domaine indisponibles (404 domaine absent côté
    // SmarterMail, ou API injoignable). On retourne ['error'] : WHMCS conserve alors
    // la dernière valeur diskusage connue au lieu d'écrire 0 (évite la sous-facturation
    // d'affichage et signale une désynchronisation SM↔WHMCS que l'admin peut traiter).
    if ($usageGB < 0) {
        logActivity('SmarterMail UsageUpdate: disk data unavailable for "'
            . $domain . '" (service #' . ($params['serviceid'] ?? '?')
            . ') — last value kept. Domain missing from SmarterMail or API unreachable?');
        return ['error' => 'Disk data unavailable for ' . $domain];
    }

    $usageMB = round($usageGB * 1024, 2);

    return [
        'diskusage'  => $usageMB,  // En MB → tblhosting.diskusage (facturation)
        'disklimit'  => $diskLimitMB,  // (Étape 3) quota×1024 Mo → jauge WHMCS native
        'bwusage'    => 0,
        'bwlimit'    => 0,
        'carryoveru' => 0,
    ];
}


/**
 * Change de forfait (upgrade/downgrade WHMCS) — réapplique les limites serveur.
 *
 * WHMCS appelle cette fonction quand le produit d'un service change. Sans elle,
 * un changement de forfait n'avait AUCUN effet côté SmarterMail (limites
 * inchangées). On re-pousse userLimit / maxSize / outgoingIP via setDomainSettings
 * (merge partiel). En mode quota 'block', on REFUSE un passage à un quota
 * inférieur à l'utilisation disque courante (sinon le domaine déborderait).
 *
 * @param  array  $params  Paramètres du module (le NOUVEAU produit est déjà lié).
 * @return string          'success' ou un message d'erreur (affiché par WHMCS).
 */
function smartermail_ChangePackage(array $params): string
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        // Domaine pas encore provisionné (service Pending) : rien à appliquer côté
        // serveur — CreateAccount utilisera les réglages du NOUVEAU produit à la
        // création. On ne bloque donc pas le changement de forfait.
        if (!empty($init['domainNotReady'])) {
            return 'success';
        }
        return $init['error'];
    }
    $api     = $init['api'];
    $daToken = $init['token'];
    $saToken = (string) ($init['saToken'] ?? '');
    $domain  = strtolower(trim((string) ($params['domain'] ?? '')));

    if ($domain === '' || $saToken === '') {
        logActivity('SmarterMail [ChangePackage] Insufficient context (domain/SA token) '
            . 'for service #' . ($params['serviceid'] ?? '?'));
        return _sm_lang($params)['err_server_connect']
            ?? 'Le service courriel est temporairement indisponible.';
    }

    // Config résolue : forfait (configoption24) sinon options héritées. Contient la
    // sous-forme disque (quota_gb, overage_mode…) ET max_users/outbound_ip → byte-identique.
    $psettings    = _sm_packageFromParams($params);
    $maxSizeBytes = _sm_quotaMaxSizeBytes($psettings);
    $maxUsers     = (int) $psettings['max_users'];
    $outIP        = $psettings['outbound_ip'];
    $outIPValue   = ($outIP === 'default' ? '' : $outIP);

    // ── Refus : quota BLOCK inférieur à l'utilisation courante ────────────────
    // Appliquer un maxSize sous l'usage réel briserait le domaine (stockage plein
    // instantané). On ne refuse que si on peut LIRE l'usage ; sur erreur de
    // lecture (getDomainDiskUsageGB < 0), on procède (best-effort) et le serveur
    // tranchera.
    if ($maxSizeBytes > 0) {
        $currentGB = $api->getDomainDiskUsageGB($domain, $daToken);
        if ($currentGB > (float) $psettings['quota_gb']) {
            $l = _sm_lang($params);
            logActivity(sprintf(
                'SmarterMail [ChangePackage] REFUSED service #%s (%s): block quota %d GB < usage %.2f GB.',
                $params['serviceid'] ?? '?', $domain, (int) $psettings['quota_gb'], $currentGB
            ));
            return sprintf(
                $l['err_quota_below_usage']
                    ?? 'Changement refusé : le quota du nouveau forfait (%1$d Go) est inférieur à '
                        . 'l\'utilisation actuelle (%2$s Go). Réduisez l\'utilisation ou choisissez un '
                        . 'forfait supérieur.',
                (int) $psettings['quota_gb'], number_format($currentGB, 2)
            );
        }
    }

    // ── Appliquer les limites au serveur (merge partiel) ──────────────────────
    $resp = $api->setDomainSettings($domain, [
        'userLimit'  => $maxUsers,
        'maxSize'    => $maxSizeBytes,
        'outgoingIP' => $outIPValue,
    ], $saToken);

    if (!($resp['success'] ?? false)) {
        logActivity('SmarterMail [ChangePackage] setDomainSettings failed for ' . $domain
            . ': ' . _sm_apiError($resp));
        return sprintf(
            _sm_lang($params)['err_change_package'] ?? 'Erreur lors de l\'application du nouveau forfait : %s',
            _sm_apiError($resp)
        );
    }

    logActivity(sprintf(
        'SmarterMail [ChangePackage] service #%s (%s): limits applied — userLimit=%d, maxSize=%s.',
        $params['serviceid'] ?? '?', $domain, $maxUsers,
        $maxSizeBytes > 0 ? (round($maxSizeBytes / (1024 * 1024 * 1024)) . ' GB (block)') : 'unlimited'
    ));
    return 'success';
}


// =============================================================================
//  ENDPOINT AJAX — VÉRIFICATION DNS
// =============================================================================

/**
 * Handler des appels AJAX checkdns / refreshdns depuis le tableau de bord.
 *
 * Retourne du JSON et termine la requête (exit) — ne passe PAS par le
 * rendu de template Smarty.
 *
 * RÉPONSE JSON (succès) :
 *   {
 *     "ok": true,
 *     "data": {
 *       "spf":          { "status": "ok|err|na", ... },
 *       "dkim_dns":     { "dnsValid": true, ... },
 *       "autodiscover": { "status": "ok|warn|err|na", ... },
 *       "dmarc":        { "status": "ok|err|na", ... },
 *       "checked_at":   1234567890
 *     },
 *     "checked_at_iso": "2026-04-29 12:34:56"
 *   }
 *
 * RÉPONSE JSON (échec) :
 *   { "ok": false, "error": "<message>" }
 *
 * @param array $params         Paramètres WHMCS du service
 * @param bool  $forceRefresh   true (refreshdns) = bypass cache 5 min
 * @return array                Toujours exit() — ne retourne rien à WHMCS
 */
function _sm_handleDnsAjax(array $params, bool $forceRefresh): array
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    // Initialiser la connexion DA pour récupérer les données DKIM côté SM.
    // Si le domaine n'est pas prêt, on retourne quand même un statut DNS
    // partiel — DKIM sera marqué comme N/A mais SPF/Autodiscover/DMARC
    // restent vérifiables.
    $domain = strtolower(trim((string) ($params['domain'] ?? '')));
    if ($domain === '') {
        echo json_encode(['ok' => false, 'error' => 'no_domain']);
        exit;
    }

    // (P1.3) Cooldown anti-martèlement sur refreshdns. Chaque rafraîchissement
    // FORCÉ déclenche jusqu'à ~6 requêtes DNS live (SPF / Autodiscover / DMARC /
    // DKIM / MX / …), potentiellement lentes. Sans throttle, un client qui spamme
    // le bouton « Actualiser » peut saturer les workers PHP. On limite un
    // rafraîchissement forcé à 1 / 20 s / service ; au-delà, on rétrograde vers
    // une lecture cache (réponse valide, pas d'erreur : l'utilisateur voit
    // simplement le dernier état connu).
    if ($forceRefresh) {
        $serviceId = (int) ($params['serviceid'] ?? 0);
        if ($serviceId > 0 && session_status() === PHP_SESSION_ACTIVE) {
            $ckey = 'sm_dns_refresh_' . $serviceId;
            $last = (int) ($_SESSION[$ckey] ?? 0);
            $now  = time();
            if ($last > 0 && ($now - $last) < 20) {
                $forceRefresh = false; // dans la fenêtre de cooldown → cache
            } else {
                $_SESSION[$ckey] = $now;
            }
        }
    }

    // Récupération du selector + publicKey DKIM côté SmarterMail.
    // _sm_checkDkimDns n'a besoin QUE de ces 2 champs pour faire la
    // requête DNS — on évite donc le full state machine du dashboard.
    $smDkim = [];
    try {
        $init = _sm_initDomainAdmin($params);
        if (!isset($init['error'])) {
            $domSettings = $init['api']->getDomainSettings($init['token']);
            $dkimRaw     = $domSettings['domainKeysSettings'] ?? [];
            // Clé active prioritaire, fallback sur clé pending (rollover)
            $smDkim['selector']  = trim((string) (
                $dkimRaw['selector']
                    ?? $dkimRaw['pending']['selector']
                    ?? ''
            ));
            $smDkim['publicKey'] = trim((string) (
                $dkimRaw['publicKey']
                    ?? $dkimRaw['pending']['publicKey']
                    ?? ''
            ));
        }
    } catch (\Throwable $e) {
        // Non bloquant : DKIM sera marqué non vérifié, mais SPF/Auto/DMARC OK
        logActivity('SmarterMail [dns-ajax] init DA : ' . $e->getMessage());
    }

    try {
        $data = _sm_collectDnsStatus($domain, $params, $smDkim, $forceRefresh);
        echo json_encode([
            'ok'             => true,
            'data'           => $data,
            'checked_at_iso' => date('Y-m-d H:i:s', $data['checked_at'] ?? time()),
        ]);
    } catch (\Throwable $e) {
        logActivity('SmarterMail [dns-ajax] : ' . $e->getMessage());
        echo json_encode(['ok' => false, 'error' => 'dns_check_failed']);
    }
    exit;
}


// =============================================================================
//  ESPACE CLIENT — PAGE D'ACCUEIL
// =============================================================================

/**
 * Retourne le message de succès « flash » (PRG) à afficher après une action
 * réussie, d'après ?smok=<action> ajouté à l'URL de redirection. Whitelist
 * stricte : seul un code d'action connu produit un message (localisé côté
 * serveur), jamais de contenu arbitraire. Chaîne vide si absent/inconnu.
 *
 * @param array $lang Table de langue courante
 * @return string     Message localisé ou ''
 */
function _sm_flashMessage(array $lang): string
{
    $key = trim((string) ($_GET['smok'] ?? ''));
    if ($key === '') return '';
    $allowed = [
        'createuser', 'saveuser', 'savepassword', 'saveautoresponder', 'deleteuser',
        'createredirect', 'saveredirect', 'deleteredirect',
        'adddomainalias', 'deletedomainalias', 'toggledkim',
    ];
    if (!in_array($key, $allowed, true)) return '';
    return (string) ($lang['flash_' . $key] ?? '');
}

/**
 * Symbole de devise à afficher dans l'espace client. Utilise la devise du CLIENT
 * (via son service), avec repli sur la devise par défaut WHMCS puis « $ ». Ainsi
 * un revendeur en €/£/etc. voit son propre symbole sans configuration.
 *
 * @param array $params Paramètres WHMCS (serviceid requis)
 * @return string       Ex. « $ », « € », « £ »
 */
function _sm_currencySymbol(array $params): string
{
    try {
        $sid = (int) ($params['serviceid'] ?? 0);
        $cur = null;
        if ($sid > 0) {
            $curId = (int) Capsule::table('tblhosting')
                ->join('tblclients', 'tblhosting.userid', '=', 'tblclients.id')
                ->where('tblhosting.id', $sid)
                ->value('tblclients.currency');
            if ($curId > 0) {
                $cur = Capsule::table('tblcurrencies')->where('id', $curId)->first();
            }
        }
        if (!$cur) {
            $cur = Capsule::table('tblcurrencies')->where('default', 1)->first();
        }
        if ($cur) {
            $sym = trim((string) ($cur->prefix ?? ''));
            if ($sym === '') $sym = trim((string) ($cur->suffix ?? ''));
            if ($sym !== '') return $sym;
        }
    } catch (\Throwable $e) {
        // Non bloquant — repli ci-dessous
    }
    return '$';
}

/**
 * Id de la devise WHMCS du CLIENT propriétaire du service (repli : devise par
 * défaut, id 1). Sert à lire le bon tarif produit (tblpricing.currency) pour un
 * estimé cohérent avec la facture, quelle que soit la devise du client.
 *
 * @param array $params Paramètres du module (doit contenir 'serviceid').
 * @return int Id de devise (> 0). Repli : 1 (devise par défaut WHMCS).
 */
function _sm_clientCurrencyId(array $params): int
{
    try {
        $sid = (int) ($params['serviceid'] ?? 0);
        if ($sid > 0) {
            $curId = (int) Capsule::table('tblhosting')
                ->join('tblclients', 'tblhosting.userid', '=', 'tblclients.id')
                ->where('tblhosting.id', $sid)
                ->value('tblclients.currency');
            if ($curId > 0) {
                return $curId;
            }
        }
    } catch (\Throwable $e) {
        // Non bloquant — repli ci-dessous
    }
    return 1; // Devise par défaut WHMCS
}

/**
 * Correspondance nameservers → onglet du guide DNS (cpanel / plesk / clientspace).
 *
 * REVENDEURS : remplacez ces nameservers par LES VÔTRES pour que l'onglet du
 * guide se pré-sélectionne selon les NS du domaine du client. Tout NS non listé
 * ici → onglet « générique » (instructions universelles, toujours valides). Ceci
 * n'affecte QUE l'onglet pré-sélectionné — aucune conséquence fonctionnelle.
 *
 * @return array<string,string[]>  ['cpanel'=>[...], 'plesk'=>[...], 'clientspace'=>[...]]
 */
function _sm_providerNameservers(): array
{
    // Réglage global du revendeur (page addon → Réglages globaux) s'il est défini ;
    // sinon valeurs par défaut (historique Astral, _sm_defaultNameservers()).
    // N'affecte QUE l'onglet pré-sélectionné du guide DNS (aucun effet fonctionnel).
    $ns = _sm_getGlobalSetting('provider_nameservers', _sm_defaultNameservers());
    return (is_array($ns) && $ns) ? $ns : _sm_defaultNameservers();
}

/**
 * Page d'accueil de l'espace client — Tableau de bord du service courriel.
 *
 * Appelé quand un client clique sur son service dans l'espace client WHMCS.
 * Cette fonction charge les données nécessaires et les passe au template Smarty.
 *
 * DONNÉES CALCULÉES POUR L'AFFICHAGE :
 *   - Utilisation disque en GB (lue depuis tblhosting.diskusage, déjà en MB)
 *   - Nombre de tranches facturées (ceil(usageGB / gbPerTier))
 *   - GB facturés (tiers * gbPerTier — ex: 3 tranches × 10 Go = 30 Go facturés)
 *   - Estimation du prix mensuel (tiers × prix_base_produit)
 *   - Nombre d'utilisateurs et d'alias actifs
 *   - Disponibilité EAS et MAPI sur le domaine
 *
 * Le template correspondant est : templates/clientarea.tpl
 *
 * @param array $params Paramètres WHMCS
 * @return array        ['templatefile' => string, 'vars' => array]
 */
function smartermail_ClientArea(array $params): array
{
    // Config résolue (forfait si sélectionné, sinon options héritées). Utilisée
    // pour les défauts DMARC affichés ; ne lève jamais.
    $pkg = _sm_packageFromParams($params);

    // ── ROUTEUR CENTRAL ──────────────────────────────────────────────────────
    //
    // tabOverviewReplacementTemplate intercepte TOUTES les requêtes productdetails,
    // y compris celles avec customAction. On doit donc router ici plutôt que
    // de laisser WHMCS appeler les fonctions individuelles.
    //
    // Toutes les pages retournent tabOverviewReplacementTemplate pour éviter
    // les blocs WHMCS par défaut (informations d'hébergement, etc.).
    // ─────────────────────────────────────────────────────────────────────────

    // Whitelist explicite des actions autorisées avant tout traitement
    // SÉCURITÉ : Toute action non listée ici est silencieusement ignorée —
    // le tableau de bord s'affiche à la place. Cela empêche l'appel de
    // fonctions sensibles via manipulation d'URL ou injection de paramètre.
    $allowedActions = [
        'edituserpage', 'adduserpage',
        'createuser', 'saveuser', 'savepassword', 'saveautoresponder', 'deleteuser',
        'toggledkim',       // Activation / désactivation DKIM depuis l'espace client
        // ── Alias de domaine ─────────────────────────────────────────────
        // Gestion des alias de domaine (ex: « client.ca » → « client.com »)
        // depuis l'espace client. Limité par configoption17.
        'adddomainalias',   // Action POST : ajouter un alias de domaine
        'deletedomainalias',// Action POST : supprimer un alias de domaine
        // ── Redirections autonomes (alias sans boîte courriel) ────────────
        // Ces actions gèrent les alias qui pointent vers des adresses externes
        // et n'ont aucune boîte courriel associée dans SmarterMail.
        'addredirectpage',  // Page : formulaire d'ajout d'une redirection autonome
        'createredirect',   // Action POST : créer l'alias de redirection
        'editredirectpage', // Page : formulaire de modification d'une redirection autonome
        'saveredirect',     // Action POST : sauvegarder les modifications
        'deleteredirect',   // Action POST : supprimer l'alias de redirection
        // ── Vérifications DNS (AJAX) ─────────────────────────────────────
        // checkdns  : lit l'état courant (utilise le cache 5 min) — GET sans CSRF
        // refreshdns: force une nouvelle lecture DNS (bypass cache) — POST CSRF
        // Toutes deux retournent du JSON et terminent la requête (exit).
        'checkdns',
        'refreshdns',
        // ── Auto-login webmail (SSO) ─────────────────────────────────────
        // Génère un token d'auto-login et redirige (302) vers le webmail.
        'webmailsso',
    ];
    $rawAction    = trim($_GET['customAction'] ?? $_POST['customAction'] ?? '');
    $customAction = in_array($rawAction, $allowedActions, true) ? $rawAction : '';
    $sid          = (int) $params['serviceid'];

    // Convertit un retour templatefile en tabOverviewReplacementTemplate
    $toTab = function (array $r): array {
        if (isset($r['templatefile'])) {
            $tpl = $r['templatefile'];
            unset($r['templatefile'], $r['breadcrumb']);
            $r['tabOverviewReplacementTemplate'] = 'templates/' . $tpl;
        }
        return $r;
    };

    // ── Endpoints AJAX (JSON) ─────────────────────────────────────────────
    // checkdns / refreshdns retournent une réponse JSON et terminent la
    // requête (exit). Ne passent PAS par tabOverviewReplacementTemplate.
    //
    // SÉCURITÉ :
    //   - checkdns   : lecture cache, pas de CSRF requis (équivalent GET)
    //   - refreshdns : force la requête DNS live, CSRF requis (sinon un
    //                  attaquant pourrait amplifier les requêtes DNS de
    //                  notre serveur via une session client compromise).
    //   - Le domaine est celui du service WHMCS authentifié — aucune
    //     possibilité d'interroger le DNS d'un domaine arbitraire.
    if ($customAction === 'checkdns' || $customAction === 'refreshdns') {
        if ($customAction === 'refreshdns' && !_sm_checkCsrf()) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode(['error' => 'csrf']);
            exit;
        }
        return _sm_handleDnsAjax($params, $customAction === 'refreshdns');
    }

    // ── Auto-login webmail (SSO) par boîte ────────────────────────────────
    // Génère un token d'auto-login à usage unique pour la boîte demandée
    // (?ssouser=<partie locale>) et redirige (302) le navigateur vers son
    // webmail SmarterMail. Ouvre dans un nouvel onglet (target="_blank").
    //
    // GET sans CSRF, volontairement : l'action ne fait que connecter le client
    // à une boîte de SON PROPRE domaine (celui du service authentifié) ; le
    // token n'est jamais exposé au JS (redirection 302 côté serveur) et un
    // déclenchement inter-sites n'apporte rien à un attaquant — la redirection
    // est opaque dans le navigateur de la victime. En cas d'échec (SA
    // injoignable, domaine non prêt, boîte inexistante…), repli GRACIEUX vers la
    // page de connexion manuelle : le client saisit alors ses identifiants.
    if ($customAction === 'webmailsso') {
        // ssouser = partie locale du username de boîte (sans @domaine), même
        // règle que edituserpage. Vide = admin du domaine (chemin résiduel, non
        // lié dans l'UI) ; malformé = on ne devine pas → connexion manuelle.
        $ssoUser = trim((string) ($_GET['ssouser'] ?? ''));
        $ssoOk   = ($ssoUser === '' || preg_match('/^[a-z0-9._\-]+$/i', $ssoUser) === 1);
        $sso     = $ssoOk
            ? _sm_buildWebmailSsoUrl($params, $ssoUser)
            : ['error' => 'ssouser_invalide'];
        $target  = $sso['url']
            ?? ('https://' . ($params['serverhostname'] ?? '') . '/interface/root#/login');
        header('Location: ' . str_replace(["\r", "\n"], '', $target));
        exit;
    }

    // Pages d'affichage — dispatch vers la fonction existante
    $displayPages = [
        'edituserpage'     => 'smartermail_edituserpage',
        'adduserpage'      => 'smartermail_adduserpage',
        // ── Redirections autonomes ────────────────────────────────────────
        'addredirectpage'  => 'smartermail_addredirectpage',   // Formulaire ajout redirection
        'editredirectpage' => 'smartermail_editredirectpage',  // Formulaire modif redirection
    ];

    if (isset($displayPages[$customAction])) {
        return $toTab(($displayPages[$customAction])($params));
    }

    // Actions POST — exécuter + rediriger
    // Chaque action retourne 'success' ou un message d'erreur.
    // En cas d'erreur, la page d'erreur générique est affichée.
    // En cas de succès, l'utilisateur est redirigé (PRG pattern — Post/Redirect/Get).
    $actions = [
        'createuser'     => 'smartermail_createuser',
        'saveuser'       => 'smartermail_saveuser',
        'savepassword'   => 'smartermail_savepassword',
        'saveautoresponder' => 'smartermail_saveautoresponder',
        'deleteuser'     => 'smartermail_deleteuser',
        'toggledkim'     => 'smartermail_toggledkim',  // Active/désactive la signature DKIM du domaine
        // ── Alias de domaine ─────────────────────────────────────────────
        'adddomainalias'    => 'smartermail_adddomainalias',    // Ajoute un alias de domaine
        'deletedomainalias' => 'smartermail_deletedomainalias', // Supprime un alias de domaine
        // ── Redirections autonomes ────────────────────────────────────────
        // Les alias autonomes sont des alias SmarterMail dont TOUTES les cibles
        // sont externes au domaine (aucune boîte courriel locale impliquée).
        'createredirect' => 'smartermail_createredirect',  // Crée un alias de redirection
        'saveredirect'   => 'smartermail_saveredirect',    // Met à jour les cibles
        'deleteredirect' => 'smartermail_deleteredirect',  // Supprime l'alias complet
    ];

    if (isset($actions[$customAction])) {
        // ── Vérification CSRF ────────────────────────────────────────────
        // Toutes les actions de $actions sont mutatives (création,
        // modification, suppression). On exige donc un jeton CSRF valide
        // posté avec la requête. Sans cette protection, un site tiers
        // pourrait soumettre un formulaire auto-exécuté contre la session
        // WHMCS d'un client connecté pour, p. ex., supprimer une boîte
        // courriel, changer un mot de passe ou ajouter une redirection.
        //
        // Le jeton est placé dans le formulaire par les templates via
        // <input type="hidden" name="token" value="{$csrfToken}">.
        if (!_sm_checkCsrf()) {
            $l = _sm_lang($params);
            return [
                'tabOverviewReplacementTemplate' => 'templates/error',
                'vars' => [
                    'error' => $l['err_csrf'] ?? 'Jeton de sécurité invalide ou expiré. Veuillez recharger la page et réessayer.',
                ],
            ];
        }

        $result = ($actions[$customAction])($params);

        if ($result !== 'success') {
            // Préserver la saisie : quand une action possède un formulaire
            // source, on RE-REND ce formulaire pré-rempli avec une bannière
            // d'erreur inline, au lieu de la page d'erreur pleine page (qui
            // ferait perdre toute la saisie du client). Le message d'erreur est
            // transmis au renderer via $params['__sm_formError'] ; celui-ci
            // relit $_POST pour repeupler les champs. Les actions sans
            // formulaire à préserver (suppressions, toggles) conservent la page
            // d'erreur générique.
            $errorReturnPages = [
                'createuser'     => 'smartermail_adduserpage',
                'saveuser'       => 'smartermail_edituserpage',
                'createredirect' => 'smartermail_addredirectpage',
                'saveredirect'   => 'smartermail_editredirectpage',
                // savepassword : volontairement absent — son unique saisie (le mot
                // de passe) n'est de toute façon pas re-remplie, et re-rendre
                // edituserpage corromprait l'affichage EAS/alias (POST partiel).
            ];
            if (isset($errorReturnPages[$customAction])) {
                $params['__sm_formError'] = $result;
                $page = ($errorReturnPages[$customAction])($params);
                // Si le renderer lui-même bascule en page d'erreur (échec d'init,
                // domaine injoignable…), on n'a rien à pré-remplir → repli.
                if (($page['templatefile'] ?? '') !== 'error') {
                    return $toTab($page);
                }
            }
            return [
                'tabOverviewReplacementTemplate' => 'templates/error',
                'vars' => ['error' => '[' . htmlspecialchars($customAction) . '] ' . $result],
            ];
        }

        // Redirection post-action
        $username = trim($_POST['selectuser'] ?? '');
        $redir = 'clientarea.php?action=productdetails&id=' . $sid;

        // Après savepassword : retour vers edituserpage (le client est encore en mode édition)
        // Après saveuser     : retour vers la page principale du produit (tableau de bord)
        //                      → le client voit la confirmation visuelle de ses modifications
        if (($customAction === 'savepassword' || $customAction === 'saveautoresponder') && $username !== '') {
            $redir .= '&customAction=edituserpage&username=' . urlencode($username);
        }

        // Message de succès (flash PRG) : le code d'action est relu à l'arrivée
        // par _sm_flashMessage() et affiché en bannière verte.
        $redir .= '&smok=' . urlencode($customAction);

        header('Location: ' . str_replace(["\r", "\n"], '', $redir));
        exit;
    }

    // ── Tableau de bord principal (pas de customAction) ───────────────────

    $lang   = _sm_lang($params);
    // Message de succès (flash PRG) après une action réussie (?smok=<action>).
    $flashSuccess = _sm_flashMessage($lang);
    // $params['domain'] vient de WHMCS (tblhosting) — on le normalise par précaution
    $params['domain'] = strtolower(trim((string) ($params['domain'] ?? '')));
    $errTpl = fn($msg) => [
        'tabOverviewReplacementTemplate' => 'templates/clientarea',
        'vars' => ['error' => $msg, 'lang' => $lang],
    ];

    // ── Connexion DA (impersonification SA) ───────────────────────────────
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        // Domaine non configuré → message informatif dans clientarea.tpl
        if (!empty($init['domainNotReady'])) {
            return [
                'tabOverviewReplacementTemplate' => 'templates/clientarea',
                'vars' => [
                    'domain'         => $params['domain'],
                    'lang'           => $lang,
                    'serviceid'      => $params['serviceid'],
                    'domainNotReady' => true,
                    'error'          => null,
                ],
            ];
        }
        return $errTpl($init['error']);
    }

    $api     = $init['api'];
    $daToken = $init['token'];
    $saToken = $init['saToken'] ?? null;  // Pour getMailboxForwardList()
    $domain  = $params['domain'];

    // ── Données de facturation WHMCS ──────────────────────────────────────
    $cycleMap = [
        'Monthly'       => $lang['cycle_monthly']       ?? 'Monthly',
        'Quarterly'     => $lang['cycle_quarterly']     ?? 'Quarterly',
        'Semi-Annually' => $lang['cycle_semi_annually'] ?? 'Semi-Annually',
        'Annually'      => $lang['cycle_annually']      ?? 'Annually',
        'Biennially'    => $lang['cycle_biennially']    ?? 'Biennially',
        'Triennially'   => $lang['cycle_triennially']   ?? 'Triennially',
        'Free Account'  => $lang['cycle_free']          ?? 'Free Account',
        'One Time'      => $lang['cycle_one_time']      ?? 'One Time',
    ];
    $statusMap = [
        'Active'     => ['label' => $lang['status_active']     ?? 'Active',     'class' => 'success'],
        'Suspended'  => ['label' => $lang['status_suspended']  ?? 'Suspended',  'class' => 'warning'],
        'Terminated' => ['label' => $lang['status_terminated'] ?? 'Terminated', 'class' => 'danger'],
        'Cancelled'  => ['label' => $lang['status_cancelled']  ?? 'Cancelled',  'class' => 'danger'],
        'Pending'    => ['label' => $lang['status_pending']    ?? 'Pending',    'class' => 'info'],
    ];

    $svcStatus     = 'Active';
    $regDate       = '';
    $nextDueDate   = '';
    $billingCycle  = '';
    $svcAmount     = 0.0;
    $paymentMethod = '';
    $basePrice     = 0.0;

    // Utiliser \Throwable (pas \Exception) pour attraper aussi Error/TypeError (PHP 8)
    try {
        $svc = Capsule::table('tblhosting')
            ->where('id', $params['serviceid'])
            ->select('domainstatus', 'regdate', 'nextduedate',
                     'billingcycle', 'amount', 'paymentmethod', 'packageid')
            ->first();

        if ($svc) {
            // Whitelist des statuts valides — protège contre une valeur inattendue
            // de tblhosting.domainstatus qui serait injectée dans le template sans échappement.
            $allowedStatuses = ['Active', 'Suspended', 'Terminated', 'Cancelled', 'Pending', 'Fraud'];
            $rawStatus        = $svc->domainstatus ?? 'Active';
            $svcStatus        = in_array($rawStatus, $allowedStatuses, true) ? $rawStatus : 'Active';
            $regDate       = !empty($svc->regdate) ? date('Y-m-d', strtotime($svc->regdate)) : '';
            $nextDueDate   = !empty($svc->nextduedate) ? date('Y-m-d', strtotime($svc->nextduedate)) : '';
            $billingCycle  = $cycleMap[$svc->billingcycle ?? ''] ?? ($svc->billingcycle ?? '');
            $svcAmount     = (float) ($svc->amount ?? 0);

            // ── Libellé du mode de paiement ───────────────────────────────
            // WHMCS stocke dans tblhosting.paymentmethod le slug technique
            // du module de paiement (ex. "authorize", "stripe", "paypal"),
            // ce qui n'est pas convivial à afficher au client.
            //
            // Stratégie d'affichage :
            //   1) Mappage slug → clé de langue (lang/french.php /
            //      lang/english.php, préfixe 'pm_'). Les libellés visibles
            //      par le client sont donc traduits et faciles à modifier
            //      sans toucher au code.
            //   2) Sinon, on tente le "Display Name" configuré dans WHMCS
            //      (tblpaymentgateways.value où setting='name'), qui est le
            //      libellé que l'admin a personnalisé dans Setup → Payments.
            //   3) Sinon, fallback ucfirst sur le slug.
            $pmSlug = strtolower((string) ($svc->paymentmethod ?? ''));
            // Slug WHMCS → clé de langue. Étendre au besoin (ex. 'paypal'
            // => 'pm_paypal') et ajouter la clé correspondante dans les
            // fichiers de langue.
            $pmLangKeyMap = [
                'authorize'    => 'pm_credit_card',
                'authorizecim' => 'pm_credit_card',
                'authorizenet' => 'pm_credit_card',
            ];
            if ($pmSlug === '') {
                $paymentMethod = '';
            } elseif (isset($pmLangKeyMap[$pmSlug]) && !empty($lang[$pmLangKeyMap[$pmSlug]])) {
                $paymentMethod = $lang[$pmLangKeyMap[$pmSlug]];
            } else {
                // Fallback DB : displayname configuré dans WHMCS
                try {
                    $pmDisplay = Capsule::table('tblpaymentgateways')
                        ->where('gateway', $pmSlug)
                        ->where('setting', 'name')
                        ->value('value');
                } catch (\Throwable $e) {
                    $pmDisplay = null;
                }
                $paymentMethod = !empty($pmDisplay)
                    ? (string) $pmDisplay
                    : ucfirst(str_replace(['_', '-'], ' ', $pmSlug));
            }

            // Prix mensuel du produit — DANS la devise DU CLIENT (repli devise
            // par défaut). Auparavant figé sur currency=1 → estimé erroné pour un
            // client facturé dans une autre devise. On lit d'abord le tarif de SA
            // devise ; à défaut (produit non tarifé dans cette devise), repli id 1.
            $clientCurId = _sm_clientCurrencyId($params);
            $pricing = Capsule::table('tblpricing')
                ->where('relid', (int) $svc->packageid)
                ->where('type', 'product')
                ->where('currency', $clientCurId)
                ->value('monthly');
            if ($pricing === null && $clientCurId !== 1) {
                $pricing = Capsule::table('tblpricing')
                    ->where('relid', (int) $svc->packageid)
                    ->where('type', 'product')
                    ->where('currency', 1)
                    ->value('monthly');
            }
            $basePrice = (float) ($pricing ?? 0);
        }
    } catch (\Throwable $e) {
        // Non bloquant — les données de facturation seront vides mais la page s'affiche
        logActivity('SmarterMail ClientArea [billing] DB error: ' . $e->getMessage());
    }

    // ── Données SmarterMail — chaque appel dans son propre try-catch ──────
    $domainData = [];
    try {
        $domainData = $api->getDomainData($daToken);
    } catch (\Throwable $e) {
        logActivity('SmarterMail ClientArea [getDomainData] : ' . $e->getMessage());
    }

    $sizeMb  = (float) ($domainData['sizeMb'] ?? 0);
    $usageGB = round($sizeMb / 1024, 3);

    $gbPerTier      = max(1, (int) ($pkg['gb_per_tier'] ?? 10));
    // (Étape 2) Estimé calculé par la MÊME fonction pure que le hook de
    // facturation → l'estimé affiché au client correspond au montant réellement
    // facturé (modèle + quota). Sans réglage produit : identique à l'historique.
    $psettings      = $pkg;  // forfait résolu (= _sm_getProductSettings en legacy) → estimé = facture
    $charge         = _sm_computeBaseCharge($psettings, [
        'usageGB'       => $usageGB,
        'gbPerTier'     => $gbPerTier,
        'baseUnitPrice' => $basePrice,
    ]);
    $tiers          = max(1, (int) $charge['billedTiers']);
    $gbBilled       = $charge['billedGB'] ?: $gbPerTier;
    $estimatedPrice = round($charge['baseAmount'] + (float) ($charge['overageLine']['amount'] ?? 0), 2);

    // ── Utilisateurs + alias ──────────────────────────────────────────────
    // getUsers()      → liste complète (aliases, forwarding, etc.)
    // getUsersQuick() → même endpoint que l'UI SM, retourne bytesUsed par user
    // Les deux sont mergés dans la boucle d'enrichissement via userName.
    $users      = [];
    $usersQuick = [];   // indexé par userName (minuscules)
    $aliases    = [];
    try {
        $users      = $api->getUsers($daToken);
        $usersQuick = $api->getUsersQuick($daToken);
        $aliases    = $api->getAliases($daToken);
    } catch (\Throwable $e) {
        logActivity('SmarterMail ClientArea [getUsers/getAliases] : ' . $e->getMessage());
    }

    $domainLower = strtolower($domain);
    $aliasMap = [];
    foreach ($aliases as $alias) {
        $aliasName = trim((string) ($alias['userName'] ?? ''));
        if ($aliasName === '') continue;

        // Vérifier si aliasTargetList est présent dans la réponse de liste
        $targetList = [];
        if (array_key_exists('aliasTargetList', $alias) && is_array($alias['aliasTargetList'])) {
            $targetList = $alias['aliasTargetList'];
        }

        // Fallback : account-list-search ne retourne pas toujours aliasTargetList.
        // Dans ce cas, appel individuel GET /alias/{name} pour obtenir les cibles.
        if (empty($targetList)) {
            $detail     = $api->getAlias($aliasName, $daToken);
            $targetList = (array) ($detail['aliasTargetList'] ?? []);
        }

        foreach ($targetList as $rawTarget) {
            $target = strtolower(trim((string) $rawTarget));
            if ($target === '') continue;
            // Normaliser : ajouter le domaine si la cible n'a pas de @
            if (!str_contains($target, '@')) {
                $target .= '@' . $domainLower;
            }
            $aliasMap[$target][] = $aliasName;
        }
    }

    // ── EAS + MAPI — fetchés avant la boucle pour enrichir chaque user ─────
    //
    // SÉPARATION DES RESPONSABILITÉS :
    //   easSalesEnabled / mapiSalesEnabled (configoption14/15)
    //     → Contrôle si l'option est PROPOSÉE aux clients dans l'interface.
    //       C'est cette valeur qui pilote l'affichage des cases à cocher EAS/MAPI.
    //
    //   easPriceEnabled / mapiPriceEnabled (configoption2/3 > 0)
    //     → Contrôle si la FACTURATION EAS/MAPI est active.
    //       Utilisé pour calculer les coûts estimés dans le tableau de bord.
    //
    //   easEnabled / mapiEnabled (combinaison)
    //     → Décide si on récupère les listes EAS/MAPI depuis l'API SmarterMail.
    //       On fetch si la vente est activée OU si un prix est configuré
    //       (un admin peut avoir activé EAS sans le proposer à la vente).
    $easSalesEnabled  = $pkg['offer_eas'];
    $mapiSalesEnabled = $pkg['offer_mapi'];
    $easPriceEnabled  = ($pkg['price_eas'] > 0);
    $mapiPriceEnabled = ($pkg['price_mapi'] > 0);

    // On fetch les mailboxes si la vente est active ou si un prix est configuré
    // Disponibilité EAS/MAPI globale : si le serveur ne les propose pas, on masque
    // toute la section EAS/MAPI de l'espace client (défaut true → inchangé).
    $smEasMapiOk = (bool) _sm_getGlobalSetting('eas_mapi_available', true);
    $easEnabled  = $smEasMapiOk && ($easSalesEnabled  || $easPriceEnabled);
    $mapiEnabled = $smEasMapiOk && ($mapiSalesEnabled || $mapiPriceEnabled);

    $easMailboxes  = [];
    $mapiMailboxes = [];
    $easCount      = 0;
    $mapiCount     = 0;
    try {
        if ($easEnabled) {
            $easMailboxes = $api->getActiveSyncMailboxes($daToken);
            $easCount     = count($easMailboxes);
        }
        if ($mapiEnabled) {
            $mapiMailboxes = $api->getMapiMailboxes($daToken);
            $mapiCount     = count($mapiMailboxes);
        }
    } catch (\Throwable $e) {
        logActivity('SmarterMail ClientArea [EAS/MAPI] : ' . $e->getMessage());
    }

    // Enrichir chaque utilisateur
    foreach ($users as &$user) {
        $uEmail = strtolower((string) ($user['emailAddress'] ?? ($user['userName'] . '@' . $domain)));
        $user['email']    = $uEmail;
        $user['_aliases'] = $aliasMap[$uEmail] ?? [];


        // Forwarding — POST api/v1/settings/domain/get-mailbox-forward-list (DA only)
        $fwd     = '';
        $fwdList = [];
        try {
            $fwdData = $api->getMailboxForwardList($daToken, $user['userName'] ?? '', $domain, $saToken);
            $fwdList = array_values(array_filter(array_map('trim', $fwdData['forwardList'] ?? [])));
            if (!empty($fwdList)) {
                $fwd = implode(', ', $fwdList);
            }
        } catch (\Throwable $e) {
            // non bloquant
        }
        // _forwarding  = tableau  → foreach dans le template (une pill par adresse)
        // _forwardingStr = string → attribut data-fwd pour la recherche JS
        $user['_forwarding']    = $fwdList;
        $user['_forwardingStr'] = $fwd;

        // Statut boîte
        if (!($user['isEnabled'] ?? true)) {
            $user['_mailboxStatus'] = 'disabled';
        } elseif ($fwd !== '' && ((int) ($user['totalMailboxSize'] ?? 0)) === 0) {
            $user['_mailboxStatus'] = 'redirect';
        } else {
            $user['_mailboxStatus'] = 'active';
        }

        $last = (string) ($user['lastLogin'] ?? '');
        $user['_lastLogin'] = ($last === '' || str_contains($last, '0001'))
            ? '' : date('Y-m-d', strtotime($last));

        // Espace disque — bytesUsed vient de getUsersQuick() (account-search-quick).
        // C'est le même endpoint que l'UI SmarterMail, retourné en un seul appel.
        $userName        = strtolower((string) ($user['userName'] ?? ''));
        $quickData       = $usersQuick[$userName] ?? [];
        $sizeBytes       = (int) ($quickData['bytesUsed'] ?? 0);
        $user['_sizeGB'] = $sizeBytes > 0 ? round($sizeBytes / 1073741824, 3) : 0;
        // Unités affichées (tri reste sur _sizeGB en Go)
        $user['_sizeMo'] = $sizeBytes >= 1048576    ? (int) round($sizeBytes / 1048576)    : 0;
        $user['_sizeKo'] = $sizeBytes > 0           ? max(1, (int) round($sizeBytes / 1024)) : 0;

        // EAS / MAPI par boîte — lookup O(1) dans les maps indexées
        $user['_hasEas']  = isset($easMailboxes[$uEmail]);
        $user['_hasMapi'] = isset($mapiMailboxes[$uEmail]);

        // Chaînes pré-calculées pour le template (évite les modificateurs join/implode dans Smarty)
        $user['_aliasStr']  = implode(' ', $user['_aliases']);  // pour data-search
        $user['_searchStr'] = strtolower(
            $user['email'] . ' ' .
            $user['_aliasStr'] . ' ' .
            implode(' ', $user['_forwarding'])  // _forwarding est maintenant un tableau
        );
    }
    unset($user);

    // ── Exclure le Primary Admin de la liste client ───────────────────
    // Le compte admin secret (username stocké dans $params['username']) est
    // un compte de service interne — le client ne doit pas le voir ni le gérer.
    $primaryAdmin = strtolower(trim($params['username'] ?? ''));
    if ($primaryAdmin !== '') {
        $users = array_values(array_filter($users, function ($u) use ($primaryAdmin) {
            return strtolower((string) ($u['userName'] ?? '')) !== $primaryAdmin;
        }));
    }

    // ── Redirections autonomes (alias vers adresses externes) ─────────────
    //
    // DÉFINITION : un alias est dit « autonome » (standalone redirect) si
    //   TOUTES ses cibles sont des adresses externes au domaine (aucune boîte
    //   courriel locale n'est impliquée). Ex: bob@mondomaine.com → bob@gmail.com
    //
    // Ces adresses doivent apparaître dans la liste des comptes courriel
    // avec une icône distincte pour éviter la confusion avec les boîtes.
    //
    // ALGORITHME :
    //   1. Construire un set des adresses locales ($userEmailSet)
    //   2. Pour chaque alias dont TOUTES les cibles sont hors du set → autonome
    //   3. Ajouter comme entrée synthétique dans $users avec _isRedirectOnly=true
    //
    // SÉCURITÉ :
    //   - Les noms d'alias sont validés (pattern alphanumérique uniquement)
    //   - Les données proviennent de l'API interne, jamais directement du $_POST
    //   - Les adresses cibles ne sont affichées qu'après |escape dans le template
    $userEmailSet = [];
    foreach ($users as $_u) {
        // Indexer les adresses courriel locales pour un lookup O(1)
        $userEmailSet[strtolower((string) ($_u['email'] ?? ''))] = true;
    }

    $standaloneRedirects = [];
    foreach ($aliases as $_alias) {
        $_aliasName = strtolower(trim((string) ($_alias['userName'] ?? '')));
        if ($_aliasName === '') continue;

        // Récupérer la liste des cibles (peut nécessiter un appel individuel)
        $_targetList = [];
        if (array_key_exists('aliasTargetList', $_alias) && is_array($_alias['aliasTargetList'])) {
            $_targetList = $_alias['aliasTargetList'];
        }
        if (empty($_targetList)) {
            try {
                $_detail     = $api->getAlias($_aliasName, $daToken);
                $_targetList = (array) ($_detail['aliasTargetList'] ?? []);
            } catch (\Throwable $_e) {
                // Non bloquant — on ignore l'alias si le détail est inaccessible
                continue;
            }
        }

        // Vérifier si TOUTES les cibles sont externes (hors domaine local)
        $_hasTarget   = false;
        $_allExternal = true;
        foreach ($_targetList as $_rawTarget) {
            $_target = strtolower(trim((string) $_rawTarget));
            if ($_target === '') continue;
            // Normaliser : ajouter le domaine si la cible n'a pas de @
            if (!str_contains($_target, '@')) {
                $_target .= '@' . $domainLower;
            }
            $_hasTarget = true;
            if (isset($userEmailSet[$_target])) {
                // Cette cible est une boîte locale → alias lié à un compte existant
                $_allExternal = false;
                break;
            }
        }

        // Seulement les alias avec au moins une cible et 100 % externes
        if (!$_hasTarget || !$_allExternal) continue;

        // Construire les cibles normalisées pour l'affichage
        $_targetStrings = array_values(array_filter(array_map(
            fn($_t) => trim((string) $_t),
            $_targetList
        )));

        // Construire une entrée synthétique compatible avec le template
        $standaloneRedirects[] = [
            'email'            => $_aliasName . '@' . $domainLower,
            'userName'         => $_aliasName,
            'fullName'         => '',
            '_isRedirectOnly'  => true,                           // Indicateur principal
            '_targets'         => $_targetStrings,
            '_forwarding'      => $_targetStrings,                      // Tableau — une pill par adresse dans le template
            '_forwardingStr'   => implode(', ', $_targetStrings),        // String — attribut data-fwd pour la recherche JS
            '_aliases'         => [],
            '_aliasStr'        => '',
            '_sizeGB'          => 0.0,
            '_sizeMo'          => 0,
            '_sizeKo'          => 0,
            '_hasEas'          => false,
            '_hasMapi'         => false,
            '_mailboxStatus'   => 'redirect',
            '_lastLogin'       => '',
            // Chaîne de recherche : adresse source + toutes les destinations
            '_searchStr'       => strtolower(
                $_aliasName . '@' . $domainLower . ' ' .
                implode(' ', $_targetStrings)
            ),
        ];
    }
    unset($_alias, $_aliasName, $_targetList, $_rawTarget, $_target,
          $_hasTarget, $_allExternal, $_targetStrings, $_u, $userEmailSet);

    // Fusionner les redirections autonomes à la fin de la liste des utilisateurs
    // Elles s'affichent dans la même liste mais avec une icône différente
    $users = array_merge($users, $standaloneRedirects);

    // ── Décompte EAS / MAPI / Combiné avec coûts ─────────────────────────
    // On itère une fois sur les users déjà enrichis pour catégoriser :
    //   - easOnly    : EAS activé, MAPI non → facturé à easPrice
    //   - mapiOnly   : MAPI activé, EAS non → facturé à mapiPrice
    //   - combined   : EAS + MAPI tous les deux → facturé à bundlePrice (configoption4)
    $easPrice    = $pkg['price_eas'];
    $mapiPrice   = $pkg['price_mapi'];
    $bundlePrice = $pkg['price_bundle'];
    // Si bundlePrice = 0, on cumule les deux prix séparés
    $effectiveBundlePrice = $bundlePrice > 0 ? $bundlePrice : ($easPrice + $mapiPrice);

    $easOnlyCount  = 0;
    $mapiOnlyCount = 0;
    $combinedCount = 0;
    foreach ($users as $u) {
        $hasE = $u['_hasEas']  ?? false;
        $hasM = $u['_hasMapi'] ?? false;
        if ($hasE && $hasM)       $combinedCount++;
        elseif ($hasE)            $easOnlyCount++;
        elseif ($hasM)            $mapiOnlyCount++;
    }

    $easOnlyCost    = round($easOnlyCount  * $easPrice,             2);
    $mapiOnlyCost   = round($mapiOnlyCount * $mapiPrice,            2);
    $combinedCost   = round($combinedCount * $effectiveBundlePrice, 2);
    $totalProtoCost = round($easOnlyCost + $mapiOnlyCost + $combinedCost, 2);

    // ── Ajouter le coût des entrées "deleted" depuis mod_sm_proto_usage ───────
    //
    // Les protocoles en status=deleted ont été désactivés dans SmarterMail :
    // ils ne sont plus retournés par l'API live (getActiveSyncMailboxes, etc.)
    // et ne sont donc pas comptés dans easOnlyCount/mapiOnlyCount/combinedCount.
    // Pourtant, ces adresses SERONT facturées lors de la prochaine facture.
    // On les ajoute ici pour que le montant estimé soit fidèle à la réalité.
    //
    // IMPORTANT : les entrées grace/active sont déjà actives dans SM → comptées
    // par l'API live. Seul status=deleted est absent de l'API → à ajouter.
    _sm_transitionGraceToActive((int) $params['serviceid']);
    $protoDetail = _sm_getProtoUsageDetail(
        (int) $params['serviceid'],
        $easPrice,
        $mapiPrice,
        $bundlePrice
    );

    // ── FALLBACK LIVE : injection des mailboxes actives si la DB est vide ───
    //
    // PROBLÈME : _sm_getProtoUsageDetail() lit uniquement mod_sm_proto_usage.
    // Si le suivi d'utilisation a été activé APRÈS l'activation EAS/MAPI sur
    // des comptes existants, la table est vide → billingCombinedLines,
    // billingMapiLines et billingEasLines sont tous vides → le modal "Billing
    // Detail" affiche seulement "Le détail sera disponible après..." même si
    // des mailboxes EAS/MAPI sont bien actives.
    //
    // SOLUTION : quand la DB ne contient aucune ligne pour ce service ET que
    // l'API live retourne des mailboxes EAS/MAPI actives, on construit un
    // $protoDetail provisoire à partir des données live (status='active').
    //
    // Ce fallback est purement d'affichage — il ne modifie pas la DB et ne
    // déclenche aucune facturation. Les prix affichés sont identiques à ceux
    // utilisés pour la facturation réelle.
    //
    // SÉCURITÉ :
    //   - Les adresses proviennent de l'API SmarterMail (interne), pas du $_POST.
    //   - filter_var FILTER_VALIDATE_EMAIL filtre tout format inattendu.
    //   - Les prix sont castés en float depuis les configoptions (jamais du $_GET).
    if (empty($protoDetail) && ($easEnabled || $mapiEnabled)) {

        // Prix effectif bundle : si bundlePrice = 0, on cumule les deux prix
        $effectiveBundleFallback = $bundlePrice > 0
            ? $bundlePrice
            : ($easPrice + $mapiPrice);

        // Collecter toutes les adresses présentes dans les mailboxes live
        $liveEmails = array_unique(array_merge(
            array_keys($easMailboxes),
            array_keys($mapiMailboxes)
        ));

        foreach ($liveEmails as $liveEmail) {
            // Validation stricte du format courriel — rejet silencieux si invalide
            if (filter_var($liveEmail, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            $hasE = isset($easMailboxes[$liveEmail]);
            $hasM = isset($mapiMailboxes[$liveEmail]);

            // Construire la ligne de détail provisoire (même structure que
            // les lignes produites par _sm_getProtoUsageDetail)
            if ($hasE && $hasM) {
                $protoDetail[] = [
                    'email'      => $liveEmail,
                    'type'       => 'combined',
                    'status'     => 'active',   // Actif en live → pas de période grace
                    'deleted_at' => null,
                    'billed'     => false,       // Non encore facturé (fallback)
                    'price'      => $effectiveBundleFallback,
                ];
            } elseif ($hasE) {
                $protoDetail[] = [
                    'email'      => $liveEmail,
                    'type'       => 'eas',
                    'status'     => 'active',
                    'deleted_at' => null,
                    'billed'     => false,
                    'price'      => $easPrice,
                ];
            } elseif ($hasM) {
                $protoDetail[] = [
                    'email'      => $liveEmail,
                    'type'       => 'mapi',
                    'status'     => 'active',
                    'deleted_at' => null,
                    'billed'     => false,
                    'price'      => $mapiPrice,
                ];
            }
        }

        // Trier selon le même ordre que _sm_getProtoUsageDetail :
        // combined → mapi → eas, puis alphabétique
        usort($protoDetail, function ($a, $b) {
            $order = ['combined' => 0, 'mapi' => 1, 'eas' => 2];
            $diff  = ($order[$a['type']] ?? 9) <=> ($order[$b['type']] ?? 9);
            return $diff !== 0 ? $diff : strcmp($a['email'], $b['email']);
        });
    }
    // ── Fin du fallback live ─────────────────────────────────────────────────

    $deletedProtoCost = 0.0;
    foreach ($protoDetail as $line) {
        if ($line['status'] === 'deleted' && !$line['billed']) {
            $deletedProtoCost += (float) ($line['price'] ?? 0);
        }
    }
    $totalProtoCost = round($totalProtoCost + $deletedProtoCost, 2);

    // Coût total estimé = stockage + protocoles (live + deleted non encore facturés)
    $totalEstimated = round($estimatedPrice + $totalProtoCost, 2);

    // ── DKIM — via getDomainSettings() → GET api/v1/settings/domain/domain ─
    //
    // L'API SmarterMail expose deux champs distincts pour le DKIM :
    //
    //   enableDkimSigningDomainAdmin (niveau domaine, racine de la réponse)
    //     → true  : la signature DKIM est activée par l'admin de domaine
    //     → false : la signature DKIM est DÉSACTIVÉE (toggle "off")
    //     C'est CE champ qui reflète l'action du bouton toggle.
    //
    //   domainKeysSettings.isActive (dans le sous-objet domainKeysSettings)
    //     → true  : SmarterMail a vérifié que l'enregistrement DNS DKIM est
    //               présent et valide (validation interne SM, pas notre lookup)
    //     → false : la clé est générée MAIS le DNS n'a pas encore été validé
    //               par SmarterMail → état "Standby / Pending DNS"
    //
    // Les 4 états combinés :
    //
    //   État A — Pas de clé (domainKeysSettings vide ou sans publicKey)
    //     → $dkim = [] — toggle "Activer" seulement
    //
    //   État B — Clé présente + enableDkimSigningDomainAdmin = false
    //     → $dkim['status'] = 'disabled'
    //     → La clé existe mais la signature est éteinte par l'admin
    //     → Afficher les records DNS (en cas de réactivation) + toggle "Activer"
    //
    //   État C — Clé présente + enableDkimSigningDomainAdmin = true + isActive = false
    //     → $dkim['status'] = 'standby'
    //     → Clé générée, signature activée, mais DNS pas encore validé par SM
    //     → Afficher les records DNS pour que le client les configure
    //     → Indicateur "En attente de validation DNS"
    //
    //   État D — Clé présente + enableDkimSigningDomainAdmin = true + isActive = true
    //     → $dkim['status'] = 'active'
    //     → Signature DKIM pleinement active et DNS confirmé
    //
    $dkim        = [];
    $domSettings = [];
    try {
        $domSettings = $api->getDomainSettings($daToken);
        $dkimRaw     = $domSettings['domainKeysSettings'] ?? [];

        // enableDkimSigningDomainAdmin est à la RACINE de la réponse domain/domain,
        // pas dans le sous-objet domainKeysSettings.
        // On le lit depuis $domSettings directement.
        $dkimSigningEnabled = (bool) ($domSettings['enableDkimSigningDomainAdmin'] ?? false);

        // ── Lecture de la clé active et de la clé pending ────────────────
        //
        // SmarterMail distingue deux emplacements pour la clé DKIM :
        //
        //   domainKeysSettings.publicKey / .selector
        //     → Clé ACTIVE : validée par SM (DNS confirmé). Signe les courriels.
        //
        //   domainKeysSettings.pending.publicKey / .selector
        //     → Clé PENDING : générée (via CreateDkimRollover ou EnableDkim),
        //       mais DNS pas encore vérifié par SmarterMail. Ne signe pas encore.
        //       C'est l'état dans lequel se trouve une clé créée par rollover.
        //
        // On lit les deux pour couvrir tous les états. La clé à afficher au
        // client (pour le DNS guide + copier-coller) est :
        //   1. La clé active si elle existe (champs directs de domainKeysSettings)
        //   2. Sinon la clé pending (sous-objet domainKeysSettings.pending)
        //
        $activeKey     = trim((string) ($dkimRaw['publicKey'] ?? ''));
        $activeSelector= trim((string) ($dkimRaw['selector']  ?? ''));

        $pendingRaw    = $dkimRaw['pending'] ?? [];
        $pendingKey    = trim((string) ($pendingRaw['publicKey'] ?? ''));
        $pendingSelector= trim((string) ($pendingRaw['selector'] ?? ''));

        // Détermine si une clé existe (active OU pending)
        $hasActiveKey  = ($activeKey !== '' && $activeSelector !== '');
        $hasPendingKey = ($pendingKey !== '' && $pendingSelector !== '');

        if ($hasActiveKey || $hasPendingKey) {
            // ── Une clé existe (active ou pending) — déterminer le statut ──
            //
            // Priorité d'affichage :
            //   Si clé active disponible → on l'utilise (états B, C, D)
            //   Sinon clé pending seule  → on l'utilise (état E — rollover pending)
            //
            // Les 5 états DKIM :
            //
            //   État B — Clé active + enableDkimSigningDomainAdmin = false
            //     → 'disabled' — Clé présente, signature éteinte par l'admin
            //     → Toggle : "Activer" | Clé visible pour copier-coller
            //
            //   État C — Clé active + signing=true + isActive=false
            //     → 'standby' — Signature activée, DNS pas encore validé par SM
            //     → Toggle : "Désactiver" | Clé visible | Badge jaune
            //
            //   État D — Clé active + signing=true + isActive=true
            //     → 'active' — Tout est confirmé
            //     → Toggle : "Désactiver" | Badge vert
            //
            //   État E — Clé pending seule (rollover créé, active pas encore)
            //     → 'standby' — Même affichage que C : DNS à configurer
            //     → Toggle : "Désactiver" (enableDkimSigningDomainAdmin=true)
            //     → Clé et sélecteur du pending visibles pour copier-coller
            //     → Badge jaune "En attente de validation DNS"
            //
            if ($hasActiveKey) {
                // États B, C, D — clé active
                $displayKey      = $activeKey;
                $displaySelector = $activeSelector;
                $dkimIsActive    = (bool) ($dkimRaw['isActive'] ?? false);

                if (!$dkimSigningEnabled) {
                    $dkimStatus = 'disabled';   // État B
                } elseif (!$dkimIsActive) {
                    $dkimStatus = 'standby';    // État C
                } else {
                    $dkimStatus = 'active';     // État D
                }
            } else {
                // État E — clé pending uniquement (rollover en cours, pas encore active)
                // enableDkimSigningDomainAdmin=true car SM a accepté la demande
                // On traite comme "standby" : le client doit configurer le DNS
                $displayKey      = $pendingKey;
                $displaySelector = $pendingSelector;
                $dkimStatus      = 'standby';   // En attente de validation DNS
            }

            $dkim = [
                // 'enabled' pilote le toggle : true → montrer "Désactiver", false → "Activer"
                // Pour l'état E (pending rollover), enableDkimSigningDomainAdmin est true
                // car SM a accepté la création de la clé via CreateDkimRollover.
                'enabled'   => $dkimSigningEnabled || ($hasPendingKey && !$hasActiveKey),
                'status'    => $dkimStatus,
                'selector'  => $displaySelector,
                'publicKey' => $displayKey,
                'txtRecord' => 'v=DKIM1; k=rsa; p=' . $displayKey,
                // Indicateur supplémentaire : la clé vient du pending (rollover)
                // Utilisable par le template pour afficher un message spécifique si besoin
                'isPending' => !$hasActiveKey && $hasPendingKey,
            ];
        }
        // État A : aucune clé (ni active, ni pending) → $dkim reste []
    } catch (\Throwable $e) {
        logActivity('SmarterMail ClientArea [getDomainSettings/DKIM] : ' . $e->getMessage());
    }

    // ── Vérification DNS : DKIM ───────────────────────────────────────────
    // ── Vérifications DNS unifiées (SPF / DKIM / Autodiscover / DMARC) ────
    //
    // Toute la logique DNS est désormais dans lib/SmarterMailDnsCheck.php
    // qui passe par un cache de 4 h (table mod_sm_dns_cache).
    //
    // STRATÉGIE LAZY :
    //   On utilise $cacheOnly=true au render initial — la page n'attend JAMAIS
    //   une requête DNS live, même au premier chargement.
    //   Si le cache est vide pour une vérif, son status est 'loading'.
    //   Le template détecte $dnsNeedsLoad et déclenche un appel AJAX
    //   checkdns au DOMContentLoaded pour remplir le cache et mettre à jour
    //   les pills + mini-cartes en place.
    //
    // Le client peut aussi forcer un rafraîchissement à tout moment via le
    // bouton "Actualiser" → POST customAction=refreshdns + CSRF.
    $dnsStatus      = _sm_collectDnsStatus($domain, $params, $dkim, false, true);
    $dnsNeedsLoad   = !empty($dnsStatus['loading']);
    $dkimDnsValid   = (bool) ($dnsStatus['dkim_dns']['dnsValid'] ?? false);
    $spfMechanism   = (string) ($dnsStatus['spf']['expected'] ?? '');
    $spfValid       = ($dnsStatus['spf']['status'] ?? 'na') === 'ok';
    $spfFound       = (string) ($dnsStatus['spf']['found'] ?? '');
    $spfRecommended = (string) ($dnsStatus['spf']['recommended'] ?? '');

    // ── Détection de l'onglet DNS par défaut selon les NS du domaine ─────
    //
    // On regarde les serveurs de noms (NS) du domaine pour deviner quel panneau
    // de contrôle le client utilise, et pré-sélectionner l'onglet le plus pertinent.
    //
    // Mapping NS → onglet :
    //   cPanel    : ns3/ns4.astralinternet.com, ns3/ns4.hosting-management.com
    //   Plesk     : ns20/ns21.astralinternet.com
    //   Espace client : zone1/zone2/zone3.astralinternet.com
    //   Générique : tout autre NS (GoDaddy, Cloudflare, etc.)
    //
    // SÉCURITÉ : dns_get_record() est appelé avec @ pour supprimer les warnings
    // en cas d'échec (ex: domaine inexistant, timeout DNS). Si la détection
    // échoue, on bascule sur l'onglet "générique" — comportement sûr.
    $domainNsDefault = 'generic'; // Valeur de repli si détection impossible

    // Correspondance NS → onglet du guide DNS (personnalisable par revendeur :
    // voir _sm_providerNameservers). Sinon onglet « générique ».
    $nsMap = _sm_providerNameservers();

    try {
        // (P1.3) Récupérer les NS via le CACHE DNS partagé au lieu d'un lookup live
        // à CHAQUE rendu du dashboard (l'ancien @dns_get_record bloquait la page
        // 10-30 s si le résolveur était lent, en contradiction avec la stratégie
        // lazy documentée). La valeur NS est désormais mise en cache 4 h ; un seul
        // lookup live par période, et les échecs de résolution ne sont pas figés.
        $nsRecords = _sm_dnsLookup($domain, DNS_NS, 14400) ?? [];

        // Extraire et normaliser les noms de serveurs
        $nsNames = array_map('strtolower', array_column($nsRecords, 'target'));

        // Identifier l'onglet selon les NS trouvés (premier match gagne).
        foreach ($nsNames as $ns) {
            foreach ($nsMap as $tab => $list) {
                if (in_array($ns, $list, true)) { $domainNsDefault = $tab; break 2; }
            }
        }
    } catch (\Throwable $e) {
        // Non bloquant — la page s'affiche avec l'onglet générique par défaut
        logActivity('SmarterMail ClientArea [ns-lookup] : ' . $e->getMessage());
    }

    // ── Valeurs DKIM pré-calculées pour le guide de configuration DNS ─────
    // Ces valeurs sont utilisées à la fois dans la modale DKIM existante ET
    // dans le nouveau guide étape par étape (onglets DNS).
    $dkimHost     = !empty($dkim['selector']) ? $dkim['selector'] . '._domainkey.' . $domain : '';
    $dkimTxtValue = $dkim['txtRecord'] ?? (!empty($dkim['publicKey']) ? 'v=DKIM1; k=rsa; p=' . $dkim['publicKey'] : '');
    // Le mécanisme SPF à ajouter (sans le v=spf1 ... ~all — juste le mécanisme)
    $spfMechDisplay = $spfMechanism; // ex: "include:mail.server.com" ou "ip4:1.2.3.4"

    // ── Pré-groupement des lignes de facturation par type de protocole ────
    //
    // Smarty 3 ne supporte pas la syntaxe PHP {$array[] = $value} pour ajouter
    // des éléments à un tableau dans un template. On effectue donc le tri ici
    // en PHP avant de passer les données au template.
    //
    // Les trois groupes correspondent aux sections du modal de détail :
    //   - billingCombinedLines : adresses avec EAS + MAPI tous les deux
    //   - billingMapiLines     : adresses avec MAPI seulement
    //   - billingEasLines      : adresses avec EAS seulement
    $billingCombinedLines = array_values(array_filter(
        $protoDetail,
        fn($l) => ($l['type'] ?? '') === 'combined'
    ));
    $billingMapiLines = array_values(array_filter(
        $protoDetail,
        fn($l) => ($l['type'] ?? '') === 'mapi'
    ));
    $billingEasLines = array_values(array_filter(
        $protoDetail,
        fn($l) => ($l['type'] ?? '') === 'eas'
    ));

    // ── Alias de domaine ─────────────────────────────────────────────────
    //
    // Récupération de la liste des alias de domaine (ex: « client.ca »
    // redirige tout le courrier vers « client.com »).
    //
    // La fonctionnalité est conditionnelle à configoption17 > 0.
    // Si désactivée (0), on ne fait aucun appel API inutile et le bloc
    // n'apparaîtra pas dans le template (contrôle par $domainAliasMax).
    //
    // SÉCURITÉ : $domainAliasMax est casté en (int) et forcé ≥ 0 pour
    // éviter toute valeur négative qui contournerait la limite.
    // ─────────────────────────────────────────────────────────────────────
    $domainAliasMax  = max(0, (int) ($params['configoption17'] ?? 0));
    $domainAliases   = [];

    // Ne charger les alias que si la fonctionnalité est activée
    // Cela évite un appel API inutile quand configoption17 = 0
    if ($domainAliasMax > 0) {
        $domainAliases = $api->getDomainAliases($daToken);
    }

    return [
        'tabOverviewReplacementTemplate' => 'templates/clientarea',
        'vars' => [
            'domain'         => $domain,
            'lang'           => $lang,
            'flashSuccess'   => $flashSuccess,
            'usageGB'        => $usageGB,
            'gbPerTier'      => $gbPerTier,
            'gbBilled'       => $gbBilled,
            'tiers'          => $tiers,
            'basePrice'      => $basePrice,
            'estimatedPrice' => $estimatedPrice,
            'currencySymbol' => _sm_currencySymbol($params),
            // (Étape 4) Quota disque — jauge + bannière (quotaGb=0 → masqué)
            'quotaGb'            => (int) $charge['quota']['gb'],
            'quotaMode'          => (string) $charge['quota']['mode'],
            'quotaUsagePct'      => (float) $charge['quota']['usagePct'],
            'quotaOver'          => (bool) $charge['quota']['over'],
            'notifyThresholdPct' => (int) ($psettings['notify_threshold_pct'] ?? 90),
            'userCount'      => count($users),
            'aliasCount'     => count($aliases),
            'easCount'          => $easCount,
            'mapiCount'         => $mapiCount,
            'easOnlyCount'      => $easOnlyCount,
            'mapiOnlyCount'     => $mapiOnlyCount,
            'combinedCount'     => $combinedCount,
            'easOnlyCost'       => $easOnlyCost,
            'mapiOnlyCost'      => $mapiOnlyCost,
            'combinedCost'      => $combinedCost,
            'totalProtoCost'    => $totalProtoCost,
            'totalEstimated'    => $totalEstimated,
            // easEnabled/mapiEnabled = fetch actif (vente ou prix configuré)
            // easSalesEnabled/mapiSalesEnabled = option proposée aux clients (configoption14/15)
            'easEnabled'        => $easEnabled,
            'mapiEnabled'       => $mapiEnabled,
            'easSalesEnabled'   => $easSalesEnabled,   // Piloté par configoption14
            'mapiSalesEnabled'  => $mapiSalesEnabled,  // Piloté par configoption15
            'easPrice'          => $easPrice,
            'mapiPrice'         => $mapiPrice,
            'bundlePrice'       => $bundlePrice,
            'effectiveBundlePrice' => $effectiveBundlePrice,
            'svcStatus'      => $svcStatus,
            'svcStatusLabel' => $statusMap[$svcStatus]['label'] ?? $svcStatus,
            'svcStatusClass' => $statusMap[$svcStatus]['class'] ?? 'default',
            'regDate'        => $regDate,
            'nextDueDate'    => $nextDueDate,
            'billingCycle'   => $billingCycle,
            'svcAmount'      => $svcAmount,
            'paymentMethod'  => $paymentMethod,
            'users'          => $users,
            'aliases'        => $aliases,
            'dkim'           => $dkim,
            'dkimDnsValid'   => $dkimDnsValid,
            'dkimHost'       => $dkimHost,       // ex: "mail._domainkey.client.com"
            'dkimTxtValue'   => $dkimTxtValue,   // ex: "v=DKIM1; k=rsa; p=..."
            'spfMechanism'   => $spfMechanism,
            'spfMechDisplay' => $spfMechDisplay, // Mécanisme seul, pour le guide DNS
            'spfValid'       => $spfValid,
            'spfFound'       => $spfFound,
            'spfRecommended' => $spfRecommended,
            // Statut complet des 4 vérifications DNS (SPF/DKIM/Autodiscover/DMARC)
            // Utilisé par la grille 2×2 et les modales de détail.
            // Voir _sm_collectDnsStatus() dans lib/SmarterMailDnsCheck.php.
            'dnsStatus'      => $dnsStatus,
            // Drapeau "le cache est vide pour au moins une vérif" — le
            // template active alors un état 'loading' visuel et déclenche
            // un appel AJAX checkdns pour remplir le cache sans bloquer
            // la page. Voir clientarea.tpl (smCheckDnsLazy) pour le câblage.
            'dnsNeedsLoad'   => $dnsNeedsLoad,
            // Pré-calculs pour la modale Générateur DMARC :
            // - configoption22 : RUA suggéré par défaut
            // - configoption23 : politique suggérée
            'dmarcDefaults'  => [
                'rua'    => $pkg['dmarc_rua'],
                'policy' => $pkg['dmarc_policy'],
            ],
            'domainNsDefault'=> $domainNsDefault, // Onglet DNS actif par défaut: cpanel|plesk|clientspace|generic
            // ── Détail de facturation EAS/MAPI pour le popup (i) ──────────
            // On fait passer les lignes grace → active AVANT de lire le détail,
            // pour que le statut affiché au client soit toujours à jour sans
            // attendre le cron quotidien. L'appel est limité à ce service.
            'protoUsageDetail' => $protoDetail, // Calculé + transition grace→active déjà effectuée ci-dessus
            // ── Lignes de facturation pré-groupées par type ──────────────
            // Pré-calculé en PHP car Smarty 3 ne supporte pas {$array[] = $val}
            'billingCombinedLines' => $billingCombinedLines,
            'billingMapiLines'     => $billingMapiLines,
            'billingEasLines'      => $billingEasLines,
            'billingPeriod'  => _sm_getBillingPeriod((int) $params['serviceid']),
            'lockDays'       => max(1, (int) ($pkg['billing_threshold_days'] ?? 1)),
            'error'          => null,
            // Jeton CSRF — injecté par clientarea.tpl dans les formulaires
            // toggledkim / adddomainalias / deletedomainalias pour bloquer
            // les requêtes inter-sites contre la session du client connecté.
            'csrfToken'      => _sm_csrfToken(),
            // ── Alias de domaine ─────────────────────────────────────────
            // $domainAliasMax  : limite configurée (configoption17), 0 = désactivé
            // $domainAliases   : tableau d'alias retourné par l'API SmarterMail
            // Le template utilise $domainAliasMax pour afficher ou masquer le bloc
            // et pour empêcher l'ajout au-delà de la limite côté interface.
            'domainAliasMax'  => $domainAliasMax,
            'domainAliases'   => $domainAliases,
        ],
    ];
}


/**
 * Définit les boutons personnalisés affichés dans le menu "Actions" de l'espace client.
 *
 * IMPORTANT — TRADUCTION DES LIBELLÉS :
 *   Dans WHMCS, la CLÉ du tableau retourné par cette fonction est utilisée
 *   directement comme texte du bouton affiché au client. Elle ne passe par
 *   aucun système de traduction automatique. Si la clé est codée en dur dans
 *   une seule langue, le bouton reste dans cette langue quelle que soit la
 *   langue du compte client.
 *
 *   SOLUTION : on charge le fichier de langue du client via _sm_lang($params)
 *   et on utilise la clé 'action_btn_add_email' pour obtenir le libellé traduit.
 *   Fallback vers le français canadien si la clé est absente du fichier de langue.
 *
 * Clé   = Libellé traduit du bouton (affiché à l'utilisateur)
 * Valeur = Nom de la fonction à appeler (sans le préfixe "smartermail_")
 *
 * @param  array $params Paramètres WHMCS du service (inclut clientsdetails.language)
 * @return array         Tableau libellé traduit => action
 */
function smartermail_ClientAreaCustomButtonArray(array $params): array
{
    // Charger le fichier de langue correspondant à la langue du compte client.
    // _sm_lang() utilise $params['clientsdetails']['language'] avec fallback
    // vers la langue par défaut de WHMCS, puis vers l'anglais si introuvable.
    $lang = _sm_lang($params);

    return [
        // La clé DOIT être traduite — c'est elle qui s'affiche dans le menu Actions.
        // Fallback explicite en français canadien si la clé est absente du fichier de langue.
        ($lang['action_btn_add_email'] ?? 'Ajouter une adresse courriel') => 'adduserpage',
    ];
}

/**
 * Déclare TOUTES les fonctions autorisées depuis l'espace client.
 *
 * IMPORTANT : Toute fonction non listée ici sera refusée par WHMCS
 * avec une erreur "Not Authorized". C'est une mesure de sécurité pour
 * éviter qu'un client appelle des fonctions admin via manipulation d'URL.
 *
 * NOTE : Les clés de ce tableau sont de simples descriptions internes pour
 * la lisibilité du code — elles ne sont jamais affichées au client. On les
 * écrit en anglais pour cohérence avec les conventions WHMCS.
 *
 * Clé   = Description interne (non affiché, documentation uniquement)
 * Valeur = Nom de la fonction (sans le préfixe "smartermail_")
 *
 * @return array Tableau description => action
 */
function smartermail_ClientAreaAllowedFunctions(): array
{
    return [
        'Add email address'          => 'adduserpage',
        'Edit email address'         => 'edituserpage',
        'Create email address'       => 'createuser',
        'Save email address'         => 'saveuser',
        'Change password'            => 'savepassword',
        'Save auto-responder'        => 'saveautoresponder',
        'Delete email address'       => 'deleteuser',
        'Toggle DKIM signing'        => 'toggledkim',
        // ── Alias de domaine ─────────────────────────────────────────────
        'Add domain alias'           => 'adddomainalias',
        'Delete domain alias'        => 'deletedomainalias',
    ];
}


// =============================================================================
//  ESPACE CLIENT — TOGGLE DKIM
// =============================================================================

/**
 * Action : Active ou désactive la signature DKIM du domaine.
 *
 * Appelé via POST depuis l'espace client (bouton bascule dans la section DNS).
 * Le client peut activer ou désactiver DKIM sans intervention de l'admin.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  SÉCURITÉ
 * ─────────────────────────────────────────────────────────────────────────────
 *  1. L'action POST passe par _sm_initDomainAdmin() → token DA strictement
 *     limité au domaine du service WHMCS du client connecté.
 *  2. La valeur dkim_action est validée contre une whitelist ('enable'/'disable').
 *     Toute autre valeur est rejetée avec un message d'erreur — aucune
 *     exécution de code arbitraire n'est possible.
 *  3. Protection CSRF : le dispatcher smartermail_ClientArea() valide un
 *     jeton CSRF (champ hidden 'token' du formulaire, comparé à
 *     $_SESSION['CSRF']) AVANT d'invoquer cette fonction. Sans jeton
 *     valide, l'action est refusée avec err_csrf — un site tiers ne peut
 *     donc pas déclencher la bascule DKIM via la session du client.
 *  4. Le serviceid est celui du service WHMCS authentifié — le client ne
 *     peut pas agir sur le domaine d'un autre client.
 *
 * Variables $_POST attendues :
 *   - dkim_action : 'enable' ou 'disable' (whitelist stricte)
 *
 * @param array $params Paramètres WHMCS du service
 * @return string       'success' ou message d'erreur localisé
 */
function smartermail_toggledkim(array $params): string
{
    $lang = _sm_lang($params);

    // ── Validation stricte de l'action ────────────────────────────────────
    // On accepte UNIQUEMENT 'enable' ou 'disable' — rien d'autre.
    // strip_tags() + trim() pour nettoyer toute tentative d'injection.
    $rawAction  = strtolower(trim(strip_tags($_POST['dkim_action'] ?? '')));
    $validActions = ['enable', 'disable'];

    if (!in_array($rawAction, $validActions, true)) {
        // Action inconnue : journaliser et refuser sans révéler de détails
        logActivity('SmarterMail [toggledkim] Invalid action received: ' . var_export($rawAction, true)
            . ' | domain: ' . $params['domain'] . ' | service: ' . $params['serviceid']);
        return $lang['dkim_toggle_invalid_action'] ?? 'Action DKIM invalide.';
    }

    // ── Initialisation API — token Domain Admin via impersonification SA ──
    // _sm_initDomainAdmin garantit que le token est limité au bon domaine.
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        return $init['error'];
    }

    $api     = $init['api'];
    $daToken = $init['token'];
    $domain  = $params['domain'];

    // ── Exécution de l'action DKIM ────────────────────────────────────────
    if ($rawAction === 'enable') {
        // ── Activation DKIM avec fallback automatique rollover ─────────────
        //
        // Sur certains serveurs SmarterMail, EnableDkim échoue si DKIM n'a
        // jamais été initialisé sur le domaine. Dans ce cas, _sm_enableOrRolloverDkim()
        // tente CreateDkimRollover automatiquement pour générer la paire de clés.
        //
        // Comportement selon le résultat :
        //   rollover=false → EnableDkim a réussi → DKIM actif (ou pending DNS)
        //   rollover=true  → CreateDkimRollover utilisé → clé « pending »
        //                    Le client doit ajouter l'enregistrement DNS
        //                    L'espace client affichera la nouvelle clé au rechargement
        $dkimResult = _sm_enableOrRolloverDkim($api, $daToken, $domain);

        if (!$dkimResult['success']) {
            // Les deux méthodes ont échoué — informer le client
            logActivity('SmarterMail [toggledkim] DKIM enable failed (enable + rollover) for '
                . $domain . ': ' . ($dkimResult['error'] ?? 'unknown error'));
            return $lang['err_dkim_toggle_failed'] ?? 'Impossible de modifier le statut DKIM.';
        }

        // Succès — journaliser la méthode utilisée pour traçabilité
        if (!empty($dkimResult['rollover'])) {
            logActivity('SmarterMail [toggledkim] DKIM enabled via rollover for '
                . $domain . ' — selector: ' . ($dkimResult['selector'] ?? 'unknown'));
        }

        return 'success';

    } else {
        // ── Désactivation DKIM ────────────────────────────────────────────
        //
        // disableDkim() désactive la signature. Les enregistrements DNS existants
        // ne sont PAS supprimés automatiquement — le client doit les retirer
        // manuellement s'il le souhaite. Comportement sûr et réversible.
        //
        // Note : Le rollover n'a aucun sens pour la désactivation — on appelle
        // directement disableDkim() sans fallback.
        $resp = $api->disableDkim($daToken);

        if (!$resp['success']) {
            logActivity('SmarterMail [toggledkim] DKIM disable failed for '
                . $domain . ': ' . ($resp['error'] ?? 'unknown error'));
            return $lang['err_dkim_toggle_failed'] ?? 'Impossible de modifier le statut DKIM.';
        }

        return 'success';
    }
}


// =============================================================================
//  ESPACE CLIENT — ALIAS DE DOMAINE
// =============================================================================
//
//  Les alias de domaine permettent à un domaine de recevoir du courrier
//  adressé à un ou plusieurs autres noms de domaine. Par exemple, si le
//  domaine principal est « client.com » et que « client.ca » est configuré
//  comme alias de domaine, alors un courriel envoyé à « info@client.ca »
//  sera automatiquement livré dans la boîte « info@client.com ».
//
//  LIMITES :
//    - Le nombre maximal d'alias est contrôlé par configoption17.
//    - Si configoption17 = 0, la fonctionnalité est désactivée et les
//      actions POST sont rejetées même si le client forge la requête.
//
//  SÉCURITÉ :
//    - Toutes les validations sont effectuées côté serveur (PHP).
//    - Le nom de domaine alias est validé par regex contre l'injection.
//    - La limite est vérifiée en temps réel via l'API (pas de cache).
//    - Le token DA est limité au domaine du service WHMCS authentifié.
// =============================================================================

/**
 * Action POST : Ajouter un alias de domaine.
 *
 * Appelé via formulaire POST depuis l'espace client.
 * Valide le nom de domaine, vérifie la limite configoption17,
 * puis appelle l'API SmarterMail pour créer l'alias.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  SÉCURITÉ
 * ─────────────────────────────────────────────────────────────────────────────
 *  1. L'action POST passe par _sm_initDomainAdmin() → token DA strictement
 *     limité au domaine du service WHMCS du client connecté.
 *  2. Le nom du domaine alias est validé par regex stricte :
 *     - Uniquement lettres, chiffres, points et tirets
 *     - Au moins un point (structure domaine.tld)
 *     - Pas de double point, pas de tiret en début/fin de label
 *     - Longueur totale entre 4 et 253 caractères (RFC 1035)
 *  3. La limite configoption17 est vérifiée EN TEMPS RÉEL via l'API
 *     (pas de cache) pour empêcher le dépassement par requêtes concurrentes.
 *  4. Si configoption17 = 0, l'action est refusée immédiatement —
 *     la fonctionnalité est considérée désactivée.
 *  5. strip_tags() + trim() + strtolower() nettoient l'entrée utilisateur.
 *
 * Variables $_POST attendues :
 *   - domain_alias_name : nom de domaine alias (ex: « client.ca »)
 *
 * @param array $params Paramètres WHMCS du service
 * @return string       'success' ou message d'erreur localisé
 */
function smartermail_adddomainalias(array $params): string
{
    $lang = _sm_lang($params);

    // ── Vérifier que la fonctionnalité est activée (configoption17 > 0) ──
    // SÉCURITÉ : même si le bloc est masqué dans le template, un client
    // malveillant pourrait forger la requête POST. On vérifie ici.
    $maxAliases = max(0, (int) ($params['configoption17'] ?? 0));
    if ($maxAliases <= 0) {
        // Fonctionnalité désactivée — journaliser la tentative suspecte
        logActivity('SmarterMail [adddomainalias] Attempt while configoption17=0'
            . ' | domain: ' . ($params['domain'] ?? '') . ' | service: ' . $params['serviceid']);
        return $lang['err_domain_alias_disabled'] ?? 'Cette fonctionnalité n\'est pas activée.';
    }

    // ── Validation stricte du nom de domaine alias ───────────────────────
    // strip_tags() retire toute balise HTML injectée
    // trim() retire les espaces en début/fin
    // strtolower() normalise la casse (les domaines sont insensibles à la casse)
    $aliasName = strtolower(trim(strip_tags($_POST['domain_alias_name'] ?? '')));

    // Regex de validation de nom de domaine :
    //   ^                    → début de chaîne
    //   (?!.*\.\.)           → pas de double point (ex: « a..b.com » interdit)
    //   [a-z0-9]             → commence par une lettre ou un chiffre
    //   ([a-z0-9\-]*[a-z0-9])? → corps du label : lettres, chiffres, tirets (pas en fin)
    //   (\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+ → au moins un point suivi d'un label valide
    //   $                    → fin de chaîne
    // Longueur : 4 min (a.bc) — 253 max (RFC 1035)
    if (
        $aliasName === ''
        || strlen($aliasName) < 4
        || strlen($aliasName) > 253
        || !preg_match('/^(?!\.\.)(?!.*\.\.)[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+$/', $aliasName)
    ) {
        return $lang['err_domain_alias_invalid_name'] ?? 'Nom de domaine alias invalide.';
    }

    // ── Empêcher l'ajout d'un alias identique au domaine principal ───────
    // SÉCURITÉ : SmarterMail pourrait accepter ce cas et créer une boucle.
    // On le bloque explicitement côté PHP.
    $primaryDomain = strtolower(trim($params['domain'] ?? ''));
    if ($aliasName === $primaryDomain) {
        return $lang['err_domain_alias_same_as_primary'] ?? 'L\'alias ne peut pas être identique au domaine principal.';
    }

    // ── Initialisation API — tokens DA + SA ─────────────────────────────
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        return $init['error'];
    }

    $api     = $init['api'];
    $daToken = $init['token'];
    $saToken = $init['saToken'] ?? null;

    // ── Obtenir un token DA impersonifié via le SA ───────────────────────
    //
    // POURQUOI : L'ajout d'alias de domaine avec checkMx=false nécessite
    // un token qui combine DEUX choses :
    //   1. Le CONTEXTE DOMAINE (pour que SmarterMail sache à quel domaine
    //      ajouter l'alias — sans ça, erreur « Domain does not exist »)
    //   2. Les PRIVILÈGES SA (pour pouvoir contourner la vérification MX
    //      — sans ça, erreur « MX record does not match »)
    //
    // Le token DA direct (login credentials) a le contexte domaine mais
    // pas les privilèges SA. Le token SA brut a les privilèges mais pas
    // le contexte domaine.
    //
    // La solution : loginDomainAdmin(saToken, domain) crée un
    // « impersonateAccessToken » — un token DA généré par le SA qui
    // hérite des privilèges élevés de l'impersonification SA.
    // C'est exactement ce que fait l'interface admin de SmarterMail
    // quand un SA navigue dans les paramètres d'un domaine spécifique.
    //
    // SÉCURITÉ :
    //   - Le token impersonifié est limité au domaine spécifié
    //   - Il expire rapidement (JWT courte durée)
    //   - Le $saToken provient de _sm_initDomainAdmin qui l'obtient
    //     depuis les credentials serveur WHMCS (tblservers)
    // On utilise la variante « Full » : elle expose le code HTTP et l'erreur, ce
    // qui rend un échec d'impersonification diagnosticable directement depuis le
    // journal d'activité (404 = route déplacée par une MAJ SmarterMail,
    // 401/403 = privilège d'impersonification désactivé côté serveur).
    $impersonatedToken = null;
    $impersonationDiag = 'SA token missing';
    if ($saToken) {
        $full              = $api->loginDomainAdminFull($saToken, $params['domain']);
        $impersonatedToken = $full['token'] ?? null;
        $impersonationDiag = 'HTTP ' . ($full['code'] ?? '?')
            . ' — ' . ($full['error'] ?? 'response without impersonateAccessToken');
    }

    if ($impersonatedToken) {
        logActivity('SmarterMail [adddomainalias] SA→DA impersonation obtained via "'
            . ($full['via'] ?? '?') . '" for ' . $params['domain']
            . ' | service: ' . $params['serviceid']);
    }

    // ── Repli : l'impersonification n'est PAS indispensable ──────────────
    //
    // Elle ne sert qu'à contourner la vérification MX (voir addDomainAlias()).
    // Si elle est indisponible — p. ex. SmarterMail a déplacé la route
    // sysadmin/manage-domain, comme ce fut le cas pour l'impersonification
    // utilisateur — on NE bloque plus l'opération : on retombe sur le token DA
    // standard. SmarterMail appliquera alors sa vérification MX, qui réussit dès
    // que l'alias pointe bien vers ce serveur (le cas normal et attendu).
    $addToken   = $impersonatedToken ?: $daToken;
    $mxEnforced = ($impersonatedToken === null);

    if ($mxEnforced) {
        logActivity('SmarterMail [adddomainalias] SA→DA impersonation unavailable ('
            . $impersonationDiag . ') — falling back to the DA token; SmarterMail will enforce the '
            . 'MX check. domain=' . $params['domain']
            . ' | service: ' . $params['serviceid']);
    }

    // ── Vérifier la limite EN TEMPS RÉEL ─────────────────────────────────
    // La liste des alias est récupérée avec le token DA standard (lecture).
    $currentAliases = $api->getDomainAliases($daToken);
    if (count($currentAliases) >= $maxAliases) {
        return sprintf(
            $lang['err_domain_alias_limit_reached'] ?? 'Limite atteinte (%d alias maximum).',
            $maxAliases
        );
    }

    // ── Vérifier que l'alias n'existe pas déjà ──────────────────────────
    foreach ($currentAliases as $existing) {
        if (strtolower($existing['name'] ?? '') === $aliasName) {
            return $lang['err_domain_alias_already_exists'] ?? 'Cet alias de domaine existe déjà.';
        }
    }

    // ── Appel API — Création de l'alias ──────────────────────────────────
    // On utilise le token DA impersonifié (SA → DA) qui possède à la fois
    // le contexte du domaine ET les privilèges pour contourner checkMx.
    $resp = $api->addDomainAlias($aliasName, $addToken, false);

    if (!$resp['success']) {
        // Journaliser l'erreur API avec le maximum de détails pour le diagnostic.
        // Le code HTTP et la réponse complète permettent de distinguer :
        //   400 = paramètre invalide ou alias déjà existant côté SmarterMail
        //   401 = token expiré ou permissions insuffisantes
        //   404 = endpoint introuvable (version SmarterMail incompatible)
        //   0   = erreur réseau (timeout, DNS, SSL)
        logActivity('SmarterMail [adddomainalias] API failure for '
            . $params['domain'] . ' | alias=' . $aliasName
            . ' | MX check enforced: ' . ($mxEnforced ? 'yes' : 'no')
            . ' | HTTP ' . ($resp['code'] ?? '?')
            . ' | error: ' . ($resp['error'] ?? 'unknown')
            . ' | response: ' . json_encode($resp['data'] ?? null));

        // En repli DA, la cause de loin la plus probable est la vérification MX.
        // On donne alors un message ACTIONNABLE plutôt qu'un « contactez le
        // soutien technique » qui ne dit rien au client.
        if ($mxEnforced) {
            return sprintf(
                $lang['err_domain_alias_mx']
                    ?? 'Impossible d\'ajouter « %s ». Vérifiez que ses enregistrements MX pointent vers ce serveur de courriel, puis réessayez.',
                $aliasName
            );
        }
        return $lang['err_domain_alias_add_failed'] ?? 'Impossible d\'ajouter l\'alias de domaine.';
    }

    // Succès — journaliser l'ajout pour la traçabilité
    logActivity('SmarterMail [adddomainalias] Alias "' . $aliasName
        . '" added to domain ' . $params['domain']
        . ' | service: ' . $params['serviceid']);

    return 'success';
}


/**
 * Action POST : Supprimer un alias de domaine.
 *
 * Appelé via formulaire POST depuis l'espace client (bouton × sur le pill).
 * Le client doit confirmer la suppression via une modale JavaScript
 * avant que le formulaire ne soit soumis.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  SÉCURITÉ
 * ─────────────────────────────────────────────────────────────────────────────
 *  1. L'action POST passe par _sm_initDomainAdmin() → token DA strictement
 *     limité au domaine du service WHMCS du client connecté.
 *  2. Le nom du domaine alias est validé par la même regex que l'ajout.
 *  3. On vérifie que l'alias EXISTE RÉELLEMENT dans le domaine avant
 *     d'appeler l'API de suppression — cela empêche un client de forger
 *     une requête pour supprimer un alias d'un autre domaine.
 *  4. Si configoption17 = 0, l'action est refusée (fonctionnalité désactivée).
 *  5. strip_tags() + trim() + strtolower() nettoient l'entrée utilisateur.
 *
 * Variables $_POST attendues :
 *   - domain_alias_name : nom de domaine alias à supprimer (ex: « client.ca »)
 *
 * @param array $params Paramètres WHMCS du service
 * @return string       'success' ou message d'erreur localisé
 */
function smartermail_deletedomainalias(array $params): string
{
    $lang = _sm_lang($params);

    // ── Vérifier que la fonctionnalité est activée ───────────────────────
    // Même logique que pour l'ajout : si configoption17 = 0, refuser.
    $maxAliases = max(0, (int) ($params['configoption17'] ?? 0));
    if ($maxAliases <= 0) {
        logActivity('SmarterMail [deletedomainalias] Attempt while configoption17=0'
            . ' | domain: ' . ($params['domain'] ?? '') . ' | service: ' . $params['serviceid']);
        return $lang['err_domain_alias_disabled'] ?? 'Cette fonctionnalité n\'est pas activée.';
    }

    // ── Validation stricte du nom ────────────────────────────────────────
    $aliasName = strtolower(trim(strip_tags($_POST['domain_alias_name'] ?? '')));

    // Même regex de validation que pour l'ajout — cohérence des contrôles
    if (
        $aliasName === ''
        || strlen($aliasName) < 4
        || strlen($aliasName) > 253
        || !preg_match('/^(?!\.\.)(?!.*\.\.)[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+$/', $aliasName)
    ) {
        return $lang['err_domain_alias_invalid_name'] ?? 'Nom de domaine alias invalide.';
    }

    // ── Initialisation API — token Domain Admin ──────────────────────────
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        return $init['error'];
    }

    $api     = $init['api'];
    $daToken = $init['token'];

    // ── Vérifier que l'alias existe dans le domaine ──────────────────────
    // SÉCURITÉ : Empêche un client de forger une requête pour supprimer
    // un alias qui n'appartient pas à son domaine. Le token DA devrait
    // déjà limiter l'accès, mais cette vérification ajoute une couche
    // de défense en profondeur (defense in depth).
    $currentAliases = $api->getDomainAliases($daToken);
    $aliasFound     = false;

    foreach ($currentAliases as $existing) {
        if (strtolower($existing['name'] ?? '') === $aliasName) {
            $aliasFound = true;
            break;
        }
    }

    if (!$aliasFound) {
        // L'alias n'existe pas (ou n'appartient pas à ce domaine)
        return $lang['err_domain_alias_not_found'] ?? 'Alias de domaine introuvable.';
    }

    // ── Appel API — Suppression de l'alias ───────────────────────────────
    $resp = $api->deleteDomainAlias($aliasName, $daToken);

    if (!$resp['success']) {
        logActivity('SmarterMail [deletedomainalias] API failure for '
            . $params['domain'] . ' | alias=' . $aliasName
            . ' | error: ' . ($resp['error'] ?? 'unknown'));
        return $lang['err_domain_alias_delete_failed'] ?? 'Impossible de supprimer l\'alias de domaine.';
    }

    // Succès — journaliser la suppression pour la traçabilité
    logActivity('SmarterMail [deletedomainalias] Alias "' . $aliasName
        . '" removed from domain ' . $params['domain']
        . ' | service: ' . $params['serviceid']);

    return 'success';
}


// =============================================================================
//  ESPACE CLIENT — GESTION DES UTILISATEURS (BOÎTES COURRIEL)
// =============================================================================

/**
 * Page : Formulaire de création d'une nouvelle adresse courriel.
 *
 * Charge les paramètres du domaine pour savoir si EAS/MAPI sont disponibles
 * et afficher les options correspondantes dans le formulaire.
 *
 * Template : templates/adduser.tpl
 *
 * @param array $params Paramètres WHMCS
 * @return array        Données pour le template ou page d'erreur
 */
function smartermail_adduserpage(array $params): array
{
    // Config résolue (forfait sinon hérité) — critères mot de passe affichés.
    $pkg = _sm_packageFromParams($params);

    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        return ['templatefile' => 'error', 'vars' => ['error' => $init['error']]];
    }

    $api         = $init['api'];
    $daToken     = $init['token'];
    $lang        = _sm_lang($params);
    $domSettings = $api->getDomainSettings($daToken);

    $domain     = $params['domain'];
    $domainBase = strstr($domain, '.', true) ?: $domain;

    // Pré-remplissage après un échec de createuser (préserver la saisie). Le
    // mot de passe n'est volontairement PAS re-rempli (le client le re-saisit).
    $formError = (string) ($params['__sm_formError'] ?? '');
    $re        = $formError !== '';
    $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

    return [
        'templatefile' => 'adduser',
        'vars'         => [
            'domain'           => $domain,
            'domainBase'       => $domainBase,
            'lang'             => $lang,
            'serviceid'        => $params['serviceid'],
            'canEAS'           => $pkg['offer_eas'],   // offre EAS (forfait résolu, sinon hérité)
            'canMAPI'          => $pkg['offer_mapi'],  // offre MAPI (forfait résolu, sinon hérité)
            'currencySymbol'   => _sm_currencySymbol($params),
            'easPrice'         => $pkg['price_eas'],
            'mapiPrice'        => $pkg['price_mapi'],
            'bundlePrice'      => $pkg['price_bundle'],
            'lockDays'         => max(1, (int) ($pkg['billing_threshold_days'] ?? 1)),  // Seuil facturation EAS/MAPI
            'pwdMinLength'     => max(1, (int) $pkg['pwd_min_len']),
            'pwdRequireUpper'  => $pkg['pwd_require_upper'],
            'pwdRequireLower'  => $pkg['pwd_require_lower'],
            'pwdRequireNumber' => $pkg['pwd_require_digit'],
            'pwdRequireSpecial'=> $pkg['pwd_require_special'],
            // Jeton CSRF — injecté dans le <form> par adduser.tpl pour
            // que createuser puisse valider l'origine de la requête.
            'csrfToken'        => _sm_csrfToken(),
            // Saisie préservée après échec serveur (valeurs vides en affichage normal).
            'formError'        => $formError,
            'prefillUsername'  => $re ? (string) ($_POST['username'] ?? '') : '',
            'prefillSize'      => $re ? max(0, (int) ($_POST['mailboxsize_mb'] ?? 0)) : 0,
            'prefillEas'       => $re && isset($_POST['enable_eas']),
            'prefillMapi'      => $re && isset($_POST['enable_mapi']),
            'prefillFwdKeep'   => $re && isset($_POST['fwd_keep']),
            'prefillFwdDelete' => $re && isset($_POST['fwd_delete']),
            'prefillAliases'   => json_encode($re ? array_values(array_filter(array_map('strval', (array) ($_POST['aliases'] ?? [])))) : [], $jsonFlags),
            'prefillFwds'      => json_encode($re ? array_values(array_filter(array_map('strval', (array) ($_POST['fwd_list'] ?? [])))) : [], $jsonFlags),
        ],
    ];
}

/**
 * Action : Crée une nouvelle adresse courriel dans SmarterMail.
 *
 * Reçoit les données du formulaire adduser.tpl via $_POST et crée l'utilisateur.
 * Après création, active optionnellement EAS et/ou MAPI selon les cases cochées.
 *
 * Variables $_POST attendues :
 *   - username      : Partie avant le @ (ex: "jean")
 *   - password      : Mot de passe de la boîte
 *   - fullname      : Nom complet (optionnel)
 *   - mailboxsize_mb: Limite en MB (0 = illimité)
 *   - forward_to    : Adresse de redirection automatique (optionnel)
 *   - enable_eas    : "1" si EAS doit être activé (checkbox)
 *   - enable_mapi   : "1" si MAPI doit être activé (checkbox)
 *
 * @param array $params Paramètres WHMCS
 * @return string       "success" ou message d'erreur
 */
function smartermail_createuser(array $params): string
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) return $init['error'];

    $api     = $init['api'];
    $daToken = $init['token'];
    $domain  = $params['domain'];

    // ── Lecture et validation des entrées ─────────────────────────────────
    $username = strtolower(trim($_POST['username'] ?? ''));
    // _sm_decodePassword : voir helper. Préserve les caractères spéciaux
    // (&, <, >, ", ') que WHMCS pourrait avoir HTML-encodés.
    $password = _sm_decodePassword((string) ($_POST['password'] ?? ''));
    $sizeMB   = max(0, min(1048576, (int) ($_POST['mailboxsize_mb'] ?? 0))); // max 1 To
    // Plafond du forfait (max_mailbox_size_gb ; 0 = illimité) → borne la taille demandée
    // (client « 0 = illimité » devient le plafond du forfait). Legacy : max=0 → inchangé.
    $pkgMaxMb = ((int) _sm_packageFromParams($params)['max_mailbox_size_gb']) * 1024;
    if ($pkgMaxMb > 0) {
        $sizeMB = ($sizeMB > 0) ? min($sizeMB, $pkgMaxMb) : $pkgMaxMb;
    }

    if ($username === '') {
        $l = _sm_lang($params); return $l['err_user_required'] ?? 'Le nom d\'utilisateur est requis.';
    }
    // Validation du format : lettres, chiffres, points, tirets, underscores.
    // Doit commencer par une lettre ou un chiffre (pas de point ou tiret en premier).
    if (!preg_match('/^[a-z0-9][a-z0-9._\-]{0,63}$/i', $username)) {
        $l = _sm_lang($params);
        return $l['err_user_invalid_chars'] ?? 'Nom d\'utilisateur invalide. Caractères autorisés : lettres, chiffres, . - _ (doit commencer par une lettre ou un chiffre).';
    }
    if ($password === '') {
        $l = _sm_lang($params); return $l['err_pwd_required'] ?? 'Le mot de passe est requis.';
    }
    // (P1.5) Politique de mot de passe unifiée : longueur (configoption9) + complexité
    // (configoption10-12) + ne doit pas contenir username/domaine. Non contournable
    // par un POST direct (avant : longueur seule, défaut 6, complexité non vérifiée).
    $pwdErr = _sm_validateMailboxPassword($password, $username, $domain, $params);
    if ($pwdErr !== null) {
        return $pwdErr;
    }

    // Validation optionnelle de la redirection
    $forwardTo = trim($_POST['forward_to'] ?? '');
    if ($forwardTo !== '' && !filter_var($forwardTo, FILTER_VALIDATE_EMAIL)) {
        $l = _sm_lang($params);
        return $l['err_fwd_invalid'] ?? 'L\'adresse de redirection n\'est pas valide.';
    }

    // Construire le payload utilisateur (pas de fullName — retiré de l'interface)
    $userData = [
        'userName' => $username,
        'password' => $password,
        'securityFlags' => [
            'isDomainAdmin' => false,
        ],
    ];
    // maxMailboxSize va dans userData selon l'API SmarterMail
    $userData['maxMailboxSize'] = $sizeMB > 0 ? $sizeMB * 1024 * 1024 : 0;

    // Créer l'utilisateur dans SmarterMail
    $resp = $api->createUser($userData, null, $daToken);
    if (!$resp['success']) {
        $msg = $resp['error'] ?? '';
        if (str_contains($msg, 'NAME_IN_USE')) {
            $l = _sm_lang($params); return $l['err_user_exists'] ?? 'Une adresse courriel avec ce nom existe déjà.';
        }
        logActivity('SmarterMail [createuser] API error for ' . $username . '@' . $domain . ': ' . $msg);
        $l = _sm_lang($params); return $l['err_create_failed'] ?? 'Impossible de créer l\'adresse courriel.';
    }

    // Adresse courriel complète pour les appels post-création
    $email = $username . '@' . $domain;

    // ── Alias (non bloquants — l'utilisateur est déjà créé) ──────────────
    $aliases = array_filter(array_map('trim', (array) ($_POST['aliases'] ?? [])));
    foreach ($aliases as $aliasName) {
        if (!preg_match('/^[a-z0-9._\-]+$/i', $aliasName)) {
            logActivity('SmarterMail [createuser] Invalid alias skipped: ' . $aliasName . ' (domain: ' . $domain . ')');
            continue;
        }
        $api->createAlias([
            'name'            => strtolower($aliasName),
            'displayName'     => $aliasName,
            'allowSending'    => false,
            'hideFromGAL'     => false,
            'internalOnly'    => false,
            'aliasTargetList' => [$email],
        ], $daToken);
    }

    // ── Redirections (non bloquantes) ─────────────────────────────────────
    $rawFwdCreate = array_map('trim', (array) ($_POST['fwd_list'] ?? []));
    $fwdList = array_values(array_filter($rawFwdCreate, function($addr) {
        return $addr !== '' && filter_var($addr, FILTER_VALIDATE_EMAIL) !== false;
    }));
    if (!empty($fwdList)) {
        $api->setMailboxForwardList($daToken, $email, $fwdList, [
            'keepRecipients'   => !empty($_POST['fwd_keep']),
            'deleteOnForward'  => !empty($_POST['fwd_delete']),
            'spamForwardOption'=> 'None',
        ]);
    }

    // ── EAS si demandé (non bloquant) ─────────────────────────────────────
    // Même logique que saveuser : activer le niveau domaine via SA si nécessaire
    // avant d'activer par boîte, pour les domaines créés avant configoption14/15.
    if (!empty($_POST['enable_eas'])) {
        $saToken = $init['saToken'] ?? null;
        if ($saToken) {
            $domCurrent = $api->getDomainSettings($daToken);
            if (empty($domCurrent['enableActiveSyncAccountManagement'])) {
                $api->setDomainSettings($domain, ['enableActiveSyncAccountManagement' => true], $saToken);
            }
        }
        $easResp = $api->setActiveSyncEnabled($email, true, $daToken);

        // ── Enregistrer l'activation pour la facturation SEULEMENT si l'API a
        //    confirmé l'activation (P0.2). Ne jamais facturer un protocole que
        //    SmarterMail n'a pas réellement activé (échec réseau ou 200+success:false).
        $thresholdHours = max(1, (int) (_sm_packageFromParams($params)['billing_threshold_days'] ?? 1)) * 24; // Jours → heures
        if (($easResp['success'] ?? false) && $thresholdHours > 0) {
            _sm_recordProtoActivation((int) $params['serviceid'], $email, 'eas', $thresholdHours);
        } elseif (!($easResp['success'] ?? false)) {
            logActivity('SmarterMail [createuser] EAS activation NOT confirmed for ' . $email
                . ' — not billed: ' . _sm_apiError($easResp));
        }
    }

    // ── MAPI si demandé (non bloquant) ────────────────────────────────────
    if (!empty($_POST['enable_mapi'])) {
        $saToken = $saToken ?? ($init['saToken'] ?? null);
        if ($saToken) {
            $domCurrent = $domCurrent ?? $api->getDomainSettings($daToken);
            if (empty($domCurrent['enableMapiEwsAccountManagement'])) {
                $api->setDomainSettings($domain, ['enableMapiEwsAccountManagement' => true], $saToken);
            }
        }
        $mapiResp = $api->setMapiEnabled($email, true, $daToken);

        // ── Enregistrer l'activation MAPI SEULEMENT si l'API l'a confirmée (P0.2) ──
        $thresholdHours = $thresholdHours ?? (max(1, (int) (_sm_packageFromParams($params)['billing_threshold_days'] ?? 1)) * 24);
        if (($mapiResp['success'] ?? false) && $thresholdHours > 0) {
            _sm_recordProtoActivation((int) $params['serviceid'], $email, 'mapi', $thresholdHours);
        } elseif (!($mapiResp['success'] ?? false)) {
            logActivity('SmarterMail [createuser] MAPI activation NOT confirmed for ' . $email
                . ' — not billed: ' . _sm_apiError($mapiResp));
        }
    }

    return 'success';
}

/**
 * Page : Formulaire de modification d'une adresse courriel existante.
 *
 * Récupère les données actuelles de l'utilisateur depuis SmarterMail
 * pour pré-remplir le formulaire d'édition.
 *
 * L'utilisateur à modifier est identifié par $_POST['selectuser'] (username sans @).
 *
 * Template : templates/edituser.tpl
 *
 * @param array $params Paramètres WHMCS
 * @return array        Données pour le template ou page d'erreur
 */
function smartermail_edituserpage(array $params): array
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        return ['templatefile' => 'error', 'vars' => ['error' => $init['error']]];
    }

    $username = trim($_POST['selectuser'] ?? $_GET['username'] ?? '');
    if ($username === '' || !preg_match('/^[a-z0-9._\-]+$/i', $username)) {
        // Clé de langue : ce message s'affiche au CLIENT, dans sa langue.
        $l = _sm_lang($params);
        return ['templatefile' => 'error', 'vars' => [
            'error' => $l['err_user_required'] ?? 'User not specified or invalid.',
        ]];
    }

    $api     = $init['api'];
    $daToken = $init['token'];
    $domain  = $params['domain'];
    $email   = $username . '@' . $domain;

    // ── Données de la boîte ───────────────────────────────────────────────
    $userData      = $api->getUser($email, $daToken);
    $mailSettings  = $api->getUserMailSettings($email, $daToken);
    $easMailboxes  = $api->getActiveSyncMailboxes($daToken);
    $mapiMailboxes = $api->getMapiMailboxes($daToken);
    $domSettings   = $api->getDomainSettings($daToken);

    // Taille courante (bytes) — userData.currentMailboxSize ou mailSettings.totalMailboxSize
    $currentBytes  = (int) ($userData['currentMailboxSize'] ?? $mailSettings['totalMailboxSize'] ?? 0);
    // userData.maxMailboxSize (API post-user) OU userMailSettings.maxSize selon le contexte
    $maxBytes      = (int) ($userData['maxMailboxSize'] ?? $mailSettings['maxSize'] ?? 0);
    $currentMB     = round($currentBytes / (1024 * 1024), 2);
    $maxMBInput    = $maxBytes > 0 ? (int) round($maxBytes / (1024 * 1024)) : 0;

    // Pourcentage d'utilisation pour la barre de progression
    $usagePct = ($maxBytes > 0 && $currentBytes > 0)
        ? min(100, round($currentBytes / $maxBytes * 100, 1))
        : 0;

    // ── Alias pointant vers cet utilisateur ──────────────────────────────
    $allAliases  = $api->getAliases($daToken);
    $userAliases = [];
    $domainLower = strtolower($domain);

    foreach ($allAliases as $alias) {
        $aliasName  = trim((string) ($alias['userName'] ?? ''));
        if ($aliasName === '') continue;

        $targetList = [];
        if (array_key_exists('aliasTargetList', $alias) && is_array($alias['aliasTargetList'])) {
            $targetList = $alias['aliasTargetList'];
        }
        if (empty($targetList)) {
            $detail     = $api->getAlias($aliasName, $daToken);
            $targetList = (array) ($detail['aliasTargetList'] ?? []);
        }

        foreach ($targetList as $rawTarget) {
            $t = strtolower(trim((string) $rawTarget));
            if (!str_contains($t, '@')) $t .= '@' . $domainLower;
            if ($t === strtolower($email)) {
                $userAliases[] = $aliasName;
                break;
            }
        }
    }

    // ── Critères de mot de passe (via le forfait résolu, sinon hérité) ────
    $pkg               = _sm_packageFromParams($params);
    $pwdMinLength      = max(1, (int) $pkg['pwd_min_len']);
    $pwdRequireUpper   = $pkg['pwd_require_upper'];
    $pwdRequireLower   = $pkg['pwd_require_lower'];
    $pwdRequireNumber  = $pkg['pwd_require_digit'];
    $pwdRequireSpecial = $pkg['pwd_require_special'];

    // ── Forwarding actuel ─────────────────────────────────────────────────
    $fwdData   = $api->getMailboxForwardList($daToken, $username, $domain);
    $fwdList   = $fwdData['forwardList']    ?? [];
    $fwdKeep   = (bool)   ($fwdData['keepRecipients']  ?? false);
    $fwdDelete = (bool)   ($fwdData['deleteOnForward'] ?? false);
    $fwdSpam   = (string) ($fwdData['spamForwardOption'] ?? 'None');

    // ── Répondeur automatique (auto-responder) — token utilisateur requis ──
    // getAutoResponder renvoie NULL si l'impersonification échoue → carte en mode
    // dégradé (jamais un formulaire vide qui écraserait une config invisible).
    // wantHtml=true : on lit le corps en HTML pour un aller-retour fidèle (le message
    // affiché = ce qui est réellement stocké côté SmarterMail).
    $arData      = $api->getAutoResponder($daToken, $username, $domain, $init['saToken'] ?? null, true);
    $arAvailable = ($arData !== null);

    $arApiBody = (string) ($arData['body'] ?? '');
    _sm_arTrace('read.api.body', $arApiBody); // R1 — ce que SmarterMail renvoie (GET /true)
    // RÉCUPÉRATION des corps corrompus par l'ancien bug (POST échappé par la couche
    // d'assainissement d'entrée WHMCS, corrigé au save par _sm_whmcsInputDecode) : si le
    // corps stocké contient des balises ÉCHAPPÉES (« &lt;div&gt; »…), on décode UNE fois
    // pour retrouver le HTML réel — un ré-enregistrement le nettoie définitivement.
    // On NE décode pas un simple « prix &lt; 100 » (pas de nom de balise après « &lt; »).
    // À RETIRER une fois le parc de répondeurs assaini.
    if (preg_match('/&lt;\/?[a-z][a-z0-9]*/i', $arApiBody)) {
        $arApiBody = html_entity_decode($arApiBody, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        _sm_arTrace('read.recovered', $arApiBody); // R2 — après décodage de récupération
    }
    $ar = [
        'enabled'    => (bool)   ($arData['enabled'] ?? false),
        'subject'    => (string) ($arData['subject'] ?? ''),
        'body'       => _sm_sanitizeHtml($arApiBody),
        'external'   => (string) ($arData['externalReply'] ?? ''),
        'audience'   => (int)    ($arData['externalAudience'] ?? 0),
        'directOnly' => (bool)   ($arData['autoRespondOnDirectMailOnly'] ?? false),
        'useRange'   => (bool)   ($arData['useActiveDateRange'] ?? false),
        'startIso'   => _sm_arIsoForJs((string) ($arData['startDateUtc'] ?? '')),
        'endIso'     => _sm_arIsoForJs((string) ($arData['endDateUtc'] ?? '')),
        'isHtml'     => (bool)   ($arData['isHTML'] ?? false),
    ];
    _sm_arTrace('read.final', $ar['body']); // R3 — ce qui part vers l'éditeur
    // Transport lecture → éditeur INATTAQUABLE : le corps voyage en rawurlencode (alphabet
    // A-Za-z0-9-_.~% uniquement — aucun « <>&"' ») et le JS le décode via decodeURIComponent.
    // Résultat identique que l'auto-échappement Smarty soit actif ou non, nofilter honoré
    // ou non : il n'y a tout simplement RIEN à échapper dans ce qui traverse le template.
    $ar['bodyJs'] = rawurlencode($ar['body']);
    // Phase de validation : carte visible + sondes actives (interrupteur unique
    // _sm_arTraceOn(), actuellement forcé à vrai — voir sa doc pour regater ensuite).
    $arDebug = _sm_arTraceOn();

    // ── Nom du produit (pour le titre de page) ────────────────────────────
    $productName = Capsule::table('tblproducts')
        ->where('id', $params['pid'] ?? 0)
        ->value('name') ?? '';

    $pageTitle = trim($productName . ' - ' . $domain . ' : Gestion de l\'adresse "' . $email . '"');

    $domainBase = strstr($domain, '.', true) ?: $domain;

    // Pré-remplissage après un échec de saveuser (préserver la saisie du client) :
    // on surcharge les valeurs chargées de l'API par celles POSTées.
    $formError = (string) ($params['__sm_formError'] ?? '');
    // Message de succès (flash PRG) — ex. après savepassword (?smok=savepassword).
    $flashSuccess = _sm_flashMessage(_sm_lang($params));
    // État RÉEL des protocoles (source des champs cachés was_eas/was_mapi que
    // saveuser compare pour détecter un changement) — jamais surchargé.
    $easWas  = isset($easMailboxes[strtolower($email)]);
    $mapiWas = isset($mapiMailboxes[strtolower($email)]);
    // État AFFICHÉ (cases cochées) — surchargé par $_POST après un échec.
    $easEnabled  = $easWas;
    $mapiEnabled = $mapiWas;
    if ($formError !== '') {
        $maxMBInput  = max(0, (int) ($_POST['mailboxsize_mb'] ?? $maxMBInput));
        $easEnabled  = ($_POST['enable_eas']  ?? '') === '1';
        $mapiEnabled = ($_POST['enable_mapi'] ?? '') === '1';
        $fwdKeep     = isset($_POST['fwd_keep']);
        $fwdDelete   = isset($_POST['fwd_delete']);
        $userAliases = array_values(array_filter(array_map('strval', (array) ($_POST['aliases'] ?? []))));
        $fwdList     = array_values(array_filter(array_map('strval', (array) ($_POST['fwd_list'] ?? []))));
    }

    return [
        'templatefile' => 'edituser',
        'pagetitle'    => $pageTitle,
        'vars'         => [
            'productname'      => $productName,
            'domain'           => $domain,
            'domainBase'       => $domainBase,
            'lang'             => _sm_lang($params),
            'username'         => $username,
            'email'            => $email,
            // Bannière d'erreur inline (vide en affichage normal).
            'formError'        => $formError,
            'flashSuccess'     => $flashSuccess,
            'userData'         => $userData,
            'mailSettings'     => $mailSettings,
            'currentMB'        => $currentMB,
            'maxMBInput'       => $maxMBInput,
            'usagePct'         => $usagePct,
            'currentBytes'     => $currentBytes,
            'maxBytes'         => $maxBytes,
            'userAliases'      => $userAliases,
            'fwdList'          => $fwdList,
            'fwdKeep'          => $fwdKeep,
            'fwdDelete'        => $fwdDelete,
            'fwdSpam'          => $fwdSpam,
            'arAvailable'      => $arAvailable,
            'ar'               => $ar,
            'arDebug'          => $arDebug,
            'easEnabled'       => $easEnabled,
            'mapiEnabled'      => $mapiEnabled,
            'easWas'           => $easWas,
            'mapiWas'          => $mapiWas,
            'canEAS'           => $pkg['offer_eas'],   // offre EAS (forfait résolu, sinon hérité)
            'canMAPI'          => $pkg['offer_mapi'],  // offre MAPI (forfait résolu, sinon hérité)
            'currencySymbol'   => _sm_currencySymbol($params),
            'easPrice'         => $pkg['price_eas'],
            'mapiPrice'        => $pkg['price_mapi'],
            'bundlePrice'      => $pkg['price_bundle'],  // Prix combiné EAS+MAPI (forfait résolu)
            'lockDays'         => max(1, (int) ($pkg['billing_threshold_days'] ?? 1)),  // Seuil facturation EAS/MAPI
            'pwdMinLength'     => $pwdMinLength,
            'pwdRequireUpper'  => $pwdRequireUpper,
            'pwdRequireLower'  => $pwdRequireLower,
            'pwdRequireNumber' => $pwdRequireNumber,
            'pwdRequireSpecial'=> $pwdRequireSpecial,
            // Jeton CSRF — injecté dans les <form> par edituser.tpl
            // (saveuser, savepassword, deleteuser).
            'csrfToken'        => _sm_csrfToken(),
        ],
    ];
}

/**
 * Action : Change uniquement le mot de passe d'une adresse courriel.
 *
 * Séparé de saveuser() pour éviter d'écraser les autres paramètres
 * lors d'un changement de mot de passe depuis le modal dédié.
 *
 * Variables $_POST : selectuser, password
 */
function smartermail_savepassword(array $params): string
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) return $init['error'];

    $username = trim($_POST['selectuser'] ?? '');
    // _sm_decodePassword : par précaution sur $_POST aussi (au cas où un
    // middleware anti-XSS WHMCS encoderait les entrées). No-op si déjà brut.
    $password = _sm_decodePassword((string) ($_POST['password'] ?? ''));

    if ($username === '' || !preg_match('/^[a-z0-9._\-]+$/i', $username)) {
        $l = _sm_lang($params); return $l['err_user_required'] ?? 'Utilisateur non spécifié ou invalide.';
    }
    if ($password === '') {
        $l = _sm_lang($params); return $l['err_pwd_required'] ?? 'Le mot de passe est requis.';
    }
    $domain = $params['domain'];

    // (P1.5) Politique de mot de passe unifiée (longueur + complexité + username + domaine).
    $pwdErr = _sm_validateMailboxPassword($password, $username, $domain, $params);
    if ($pwdErr !== null) {
        return $pwdErr;
    }

    $api     = $init['api'];
    $daToken = $init['token'];
    $email   = $username . '@' . $domain;

    $resp = $api->updateUser($email, ['password' => $password], null, $daToken);
    if (!$resp['success']) {
        logActivity('SmarterMail [savepassword] Error for ' . $email . ': ' . _sm_apiError($resp));
        $l = _sm_lang($params); return $l['err_pwd_change_failed'] ?? 'Impossible de changer le mot de passe.';
    }
    return 'success';
}

/**
 * Normalise une date ISO 8601 (envoyée par le JS en UTC) vers « Y-m-d\TH:i:s\Z ».
 * Retourne NULL si la chaîne est vide ou non parsable.
 */
function _sm_arParseUtc(string $iso): ?string
{
    $iso = trim($iso);
    if ($iso === '') return null;
    try {
        $dt = new \DateTime($iso);
        $dt->setTimezone(new \DateTimeZone('UTC'));
        return $dt->format('Y-m-d\TH:i:s\Z');
    } catch (\Throwable $e) {
        return null;
    }
}

/**
 * Convertit une date renvoyée par l'API (ISO ou .NET) en ISO UTC propre pour le
 * JS ; chaîne vide si absente/invalide ou si c'est une sentinelle .NET
 * (DateTime.MinValue/MaxValue), pour ne pas afficher de fausse plage de dates.
 */
function _sm_arIsoForJs(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') return '';
    $ts = strtotime($raw);
    if ($ts === false) return '';
    $year = (int) gmdate('Y', $ts);
    if ($year <= 1 || $year >= 9999) return '';
    return gmdate('Y-m-d\TH:i:s\Z', $ts);
}

/**
 * Décode l'assainissement d'entrée de WHMCS. Le cœur WHMCS passe TOUT $_POST/$_GET par
 * htmlspecialchars (ENT_QUOTES) au démarrage, AVANT le code des modules : un corps HTML
 * envoyé par le navigateur (« <b>x</b> ») arrive donc TOUJOURS échappé (« &lt;b&gt;x&lt;/b&gt; »).
 * C'était LA cause du répondeur affiché en code — aucune de nos couches (éditeur, Smarty,
 * assainisseur, API) n'échappait : l'entrée était déjà échappée en amont.
 *
 * Sans risque par construction : si l'entrée n'est PAS échappée (installation qui ne
 * sanitize pas), il n'y a pas d'entités à décoder → no-op. Un « < » littéral tapé par
 * l'utilisateur est représenté « &lt; » par innerHTML, sur-échappé « &amp;lt; » par WHMCS,
 * et le décodage unique redonne exactement « &lt; » — la représentation HTML correcte.
 *
 * @param  string $value Valeur brute de $_POST.
 * @return string        Valeur telle qu'envoyée par le navigateur.
 */
function _sm_whmcsInputDecode(string $value): string
{
    if (class_exists('\\WHMCS\\Input\\Sanitize')
        && method_exists('\\WHMCS\\Input\\Sanitize', 'decode')) {
        $decoded = \WHMCS\Input\Sanitize::decode($value);
        if (is_string($decoded)) {
            return $decoded;
        }
    }
    // Repli : inverse exact de htmlspecialchars ENT_QUOTES (chirurgical — ne touche
    // que &amp; &lt; &gt; &quot; &#039;, contrairement à html_entity_decode).
    return htmlspecialchars_decode($value, ENT_QUOTES);
}

/**
 * Interrupteur UNIQUE du diagnostic répondeur (traces AR-TRACE + sondes navigateur
 * + relecture S5). Correctif « décodage entrée WHMCS » VALIDÉ le 2026-07-09 (traces
 * S0→S5 : couche WHMCS prouvée, round-trip stable, aucun empilement de div).
 *
 * Pour réactiver le diagnostic au besoin, ajouter dans configuration.php :
 *   define('SMARTERMAIL_DEBUG', true);
 *
 * @return bool
 */
function _sm_arTraceOn(): bool
{
    return defined('SMARTERMAIL_DEBUG') && SMARTERMAIL_DEBUG;
}

/**
 * Trace de diagnostic du répondeur (AR-TRACE) — voir _sm_arTraceOn(). Chaque valeur est
 * journalisée en rawurlencode → octets NON ambigus dans le journal d'activité :
 * « %3C » = vrai « < » ; « %26lt%3B » = « &lt; » échappé.
 *
 * @param string $stage          Étape (ex. save.post.raw).
 * @param string $data           Donnée à tracer.
 * @param bool   $alreadyEncoded true si $data est déjà encodée/lisible telle quelle.
 */
function _sm_arTrace(string $stage, string $data, bool $alreadyEncoded = false): void
{
    if (!_sm_arTraceOn()) {
        return;
    }
    $payload = $alreadyEncoded ? $data : rawurlencode($data);
    logActivity('SmarterMail [AR-TRACE] ' . $stage . ' | ' . substr($payload, 0, 600));
}

/**
 * Nettoie la liste d'attributs d'UNE balise : ne garde que ceux de l'allowlist, retire
 * les gestionnaires on*, neutralise href/src (javascript:/vbscript:/data: hors image) et
 * les styles dangereux. Utilisé par _sm_sanitizeHtml.
 *
 * @param  string $attrs   Le texte des attributs (ce qui suit le nom de balise).
 * @param  array  $allowed Attributs autorisés pour cette balise.
 * @return string          Attributs nettoyés, préfixés d'un espace (ou '').
 */
function _sm_sanitizeAttrs(string $attrs, array $allowed): string
{
    $attrs = trim($attrs);
    if ($attrs === '' || $attrs === '/') {
        return '';
    }
    if (!preg_match_all(
        '#([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?#s',
        $attrs, $mm, PREG_SET_ORDER
    )) {
        return '';
    }
    $out = '';
    foreach ($mm as $a) {
        $name = strtolower($a[1] ?? '');
        if ($name === '' || !in_array($name, $allowed, true)) {
            continue; // retire on*, id/class non listés, attributs Froala (fr-*), etc.
        }
        $val = $a[2] ?? '';
        if ($val !== '' && ($val[0] === '"' || $val[0] === "'")) {
            $val = substr($val, 1, -1);
        }
        if ($name === 'href' || $name === 'src') {
            $v = ltrim(html_entity_decode($val, ENT_QUOTES, 'UTF-8'));
            $isDataImg = ($name === 'src' && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#i', $v));
            if (!$isDataImg && preg_match('#^\s*(javascript|vbscript|data|file)\s*:#i', $v)) {
                continue; // protocole dangereux → attribut retiré
            }
        }
        if ($name === 'style' && preg_match('/expression\s*\(|javascript\s*:|vbscript\s*:|-moz-binding|behavior\s*:|@import|url\s*\(\s*["\']?\s*(?:javascript|data|vbscript)/i', $val)) {
            continue;
        }
        $val = str_replace('"', '&quot;', $val);
        $out .= ' ' . $name . '="' . $val . '"';
    }
    return $out;
}

/**
 * Assainit du HTML pour le répondeur : conserve une allowlist de balises/attributs de
 * mise en forme et SUPPRIME tout le reste (script, gestionnaires d'événements on*,
 * iframe/object/form, protocoles javascript:/vbscript:/data:, styles dangereux).
 * Permet du HTML riche SANS injection.
 *
 * IMPORTANT : implémentation SANS DOMDocument (100 % chaînes/regex). L'approche DOM
 * s'est révélée non portable — sur d'anciennes libxml (php-fpm de prod) elle ré-échappait
 * tout le corps (« <div> » → « &lt;div&gt; »), ce qui cassait le rendu HTML du répondeur.
 * Le comportement de cette version est identique en CLI et en prod (aucune dépendance libxml).
 *
 * @param  string $html
 * @return string
 */
function _sm_sanitizeHtml(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    // Balises autorisées → attributs autorisés (tout le reste est retiré).
    static $allowed = [
        'a' => ['href', 'title', 'target', 'rel', 'style'],
        'b' => ['style'], 'strong' => ['style'], 'i' => ['style'], 'em' => ['style'],
        'u' => ['style'], 's' => ['style'], 'strike' => ['style'], 'sub' => ['style'], 'sup' => ['style'],
        'p' => ['style', 'align'], 'div' => ['style', 'align'], 'span' => ['style'],
        'br' => [], 'hr' => ['style'],
        'ul' => ['style'], 'ol' => ['style', 'start', 'type'], 'li' => ['style'],
        'blockquote' => ['style'],
        'h1' => ['style'], 'h2' => ['style'], 'h3' => ['style'], 'h4' => ['style'],
        'h5' => ['style'], 'h6' => ['style'], 'pre' => ['style'],
        'font' => ['color', 'face', 'size', 'style'],
        'table' => ['style', 'border', 'cellpadding', 'cellspacing', 'width', 'align'],
        'thead' => ['style'], 'tbody' => ['style'], 'tr' => ['style'],
        'td' => ['style', 'colspan', 'rowspan', 'align', 'valign', 'width'],
        'th' => ['style', 'colspan', 'rowspan', 'align', 'valign', 'width'],
        'img' => ['src', 'alt', 'title', 'width', 'height', 'style'],
    ];

    // 1→3. Retirer les blocs dangereux AVEC leur contenu (script/style/iframe/object/…),
    //       leurs restes ouvrants/fermants, puis commentaires / PI / doctype / CDATA.
    //       (`?? $html` : si une regex échoue, on conserve la valeur précédente.)
    $patterns = [
        '#<(script|style|iframe|object|embed|form|svg|math|noscript|applet|template|head|title)\b[^>]*>.*?</\s*\1\s*>#is',
        '#</?\s*(script|style|iframe|object|embed|form|svg|math|noscript|applet|template|base|link|meta|title|head|body|html)\b[^>]*>#is',
        '#<!--.*?-->#s',
        '#<!\[CDATA\[.*?\]\]>#is',
        '#<\?.*?\?>#s',
        '#<!doctype[^>]*>#i',
    ];
    foreach ($patterns as $p) {
        $html = preg_replace($p, '', $html) ?? $html;
    }

    // 4. Allowlist de balises : strip_tags retire toute balise hors liste en CONSERVANT le
    //    contenu texte. Natif, fiable, SANS libxml (contrairement à DOMDocument).
    $tagList = '';
    foreach (array_keys($allowed) as $t) {
        $tagList .= '<' . $t . '>';
    }
    $html = strip_tags($html, $tagList);

    // 5. Nettoyer les attributs de chaque balise conservée (on*, protocoles, styles dangereux).
    $html = preg_replace_callback('#<(/?)([a-zA-Z][a-zA-Z0-9]*)\b([^>]*)>#s', function ($m) use ($allowed) {
        $tag = strtolower($m[2]);
        if ($m[1] === '/') {
            return '</' . $tag . '>';
        }
        if (!isset($allowed[$tag])) {
            return '<' . $tag . '>';
        }
        return '<' . $tag . _sm_sanitizeAttrs($m[3], $allowed[$tag]) . '>';
    }, $html);

    return is_string($html) ? trim($html) : '';
}

/**
 * Action : enregistre le répondeur automatique (réponse d'absence) d'une boîte.
 *
 * Endpoint « User only » → nécessite un token utilisateur (impersonification via
 * setAutoResponder). Séparé de saveuser : l'auth et les échecs ne doivent pas
 * contaminer l'enregistrement des autres réglages.
 *
 * $_POST : selectuser, ar_enabled, ar_subject, ar_body, ar_external, ar_audience
 *          (0/1/2), ar_use_range, ar_start / ar_end (ISO UTC), ar_direct_only.
 *
 * @return string "success" ou message d'erreur localisé.
 */
function smartermail_saveautoresponder(array $params): string
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) return $init['error'];

    $l        = _sm_lang($params);
    $username = trim($_POST['selectuser'] ?? '');
    if ($username === '' || !preg_match('/^[a-z0-9._\-]+$/i', $username)) {
        return $l['err_user_required'] ?? 'Utilisateur non spécifié ou invalide.';
    }
    $domain = $params['domain'];

    $enabled    = ($_POST['ar_enabled'] ?? '') === '1';

    // S0 — ce que le NAVIGATEUR affirme avoir envoyé (champ miroir ar_diag, rempli par le
    // JS en encodeURIComponent : alphabet URL-safe → traverse l'assainisseur WHMCS intact).
    // Comparé à S1, il mesure directement la couche WHMCS (et tout WAF éventuel).
    $diag = (string) ($_POST['ar_diag'] ?? '');
    if ($diag !== '') {
        _sm_arTrace('save.browser.claims', substr($diag, 0, 600), true);
    }
    $rawPost = (string) ($_POST['ar_body'] ?? '');
    _sm_arTrace('save.post.raw', $rawPost); // S1 — $_POST tel que reçu (assaini par WHMCS)

    // CŒUR DU CORRECTIF : WHMCS échappe TOUT $_POST (htmlspecialchars) avant le module —
    // le HTML de l'éditeur arrivait donc TOUJOURS en « &lt;div&gt; » et était stocké tel
    // quel dans SmarterMail, qui affichait le code. On décode cette couche (no-op si
    // l'entrée n'est pas échappée), PUIS on assainit le HTML réel.
    $decoded = _sm_whmcsInputDecode($rawPost);
    _sm_arTrace('save.post.decoded', $decoded); // S2 — après décodage de la couche WHMCS

    $subject = mb_substr(trim(strip_tags(_sm_whmcsInputDecode((string) ($_POST['ar_subject'] ?? '')))), 0, 200);
    // Assainissement : autorise le HTML de mise en forme, bloque l'injection (script,
    // on*, javascript:…). Le message est saisi via l'éditeur riche de l'espace client.
    $body    = _sm_sanitizeHtml(mb_substr($decoded, 0, 20000));
    _sm_arTrace('save.body.final', $body); // S3 — après assainissement (ce qu'on envoie)

    $audience   = (int) ($_POST['ar_audience'] ?? 0);
    $useRange   = ($_POST['ar_use_range'] ?? '') === '1';
    $directOnly = ($_POST['ar_direct_only'] ?? '') === '1';

    if ($audience < 0 || $audience > 2) $audience = 0;

    // Sujet + corps requis pour activer.
    if ($enabled && ($subject === '' || (trim(strip_tags($body)) === '' && stripos($body, '<img') === false))) {
        return $l['ar_err_content_required'] ?? 'Le sujet et le message sont requis pour activer le répondeur.';
    }
    // Message UNIQUE : la réponse externe est TOUJOURS identique au corps (le champ
    // « réponse externe » distinct a été retiré de l'interface — un seul message).
    $external = $body;

    // Plage de dates active (facultative).
    $startUtc = null; $endUtc = null;
    if ($useRange) {
        $startUtc = _sm_arParseUtc((string) ($_POST['ar_start'] ?? ''));
        $endUtc   = _sm_arParseUtc((string) ($_POST['ar_end'] ?? ''));
        if ($startUtc === null || $endUtc === null) {
            return $l['ar_err_dates_invalid'] ?? 'Les dates de la plage active sont invalides.';
        }
        if (strtotime($startUtc) >= strtotime($endUtc)) {
            return $l['ar_err_dates_order'] ?? 'La date de début doit précéder la date de fin.';
        }
    }

    // SmarterMail (éditeur Froala) traite TOUJOURS le corps comme du HTML — il n'y a pas de
    // mode « texte » dans son interface. On envoie donc toujours isHTML=true ; le corps est
    // du HTML déjà assaini. Fini la détection fragile (regex/strip_tags).
    $isHtml = true;

    $settings = [
        'enabled'                     => $enabled,
        'isHTML'                      => $isHtml,
        'subject'                     => $subject,
        'body'                        => $body,
        'externalReply'               => $external,
        'externalAudience'            => $audience,
        'autoRespondOnDirectMailOnly' => $directOnly,
        'useActiveDateRange'          => $useRange,
    ];
    if ($useRange) {
        $settings['startDateUtc'] = $startUtc;
        $settings['endDateUtc']   = $endUtc;
    }

    $resp = $init['api']->setAutoResponder(
        $init['token'], $username, $settings, $domain, $init['saToken'] ?? null
    );
    _sm_arTrace('save.api.result', 'code=' . ($resp['code'] ?? '?')
        . ' ok=' . (int) ($resp['success'] ?? false), true); // S4

    // S5 — RELECTURE immédiate (diagnostic uniquement) : ce que SmarterMail a réellement
    // stocké, sans devoir ouvrir le webmail. Boucle fermée en un seul enregistrement.
    if (_sm_arTraceOn()) {
        $chk = $init['api']->getAutoResponder($init['token'], $username, $domain, $init['saToken'] ?? null, true);
        _sm_arTrace('save.readback', 'isHTML=' . (int) ($chk['isHTML'] ?? -1)
            . ' body=' . rawurlencode(substr((string) ($chk['body'] ?? ''), 0, 400)), true);
    }

    if (!($resp['success'] ?? false)) {
        if (($resp['error'] ?? '') === 'USER_TOKEN_UNAVAILABLE') {
            logActivity('SmarterMail [saveautoresponder] User token unavailable for ' . $username . '@' . $domain);
            return $l['ar_err_token'] ?? 'Le répondeur automatique n\'est pas accessible pour cette boîte actuellement.';
        }
        logActivity('SmarterMail [saveautoresponder] Failure for ' . $username . '@' . $domain . ': ' . _sm_apiError($resp));
        return $l['ar_err_save'] ?? 'Impossible d\'enregistrer le répondeur automatique.';
    }
    return 'success';
}


function smartermail_saveuser(array $params): string
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) return $init['error'];

    $api     = $init['api'];
    $daToken = $init['token'];

    $username = trim($_POST['selectuser'] ?? '');
    $domain   = $params['domain'];

    // ── Validation ────────────────────────────────────────────────────────
    if ($username === '' || !preg_match('/^[a-z0-9._\-]+$/i', $username)) {
        $l = _sm_lang($params); return $l['err_user_required'] ?? 'Utilisateur non spécifié ou invalide.';
    }

    $email  = $username . '@' . $domain;
    $sizeMB = max(0, min(1048576, (int) ($_POST['mailboxsize_mb'] ?? 0))); // max 1 To (1 048 576 MB)
    // Plafond du forfait (max_mailbox_size_gb ; 0 = illimité). Legacy : max=0 → inchangé.
    $pkgMaxMb = ((int) _sm_packageFromParams($params)['max_mailbox_size_gb']) * 1024;
    if ($pkgMaxMb > 0) {
        $sizeMB = ($sizeMB > 0) ? min($sizeMB, $pkgMaxMb) : $pkgMaxMb;
    }

    // ── Profil utilisateur ────────────────────────────────────────────────
    // fullName : ordre des transformations volontaire :
    //   1. strip_tags    → retire les balises HTML injectées (<script>, etc.)
    //   2. html_entity_decode → restaure les caractères réels (« O&#039;Brien »
    //      → « O'Brien », « Café & Cie » → « Café & Cie ») au cas où WHMCS
    //      ou un middleware aurait encodé les entrées en transit.
    //   3. trim          → retire les espaces autour
    //   4. mb_substr     → limite à 100 caractères (limite SmarterMail)
    $userData = [
        'fullName' => mb_substr(
            trim(html_entity_decode(
                strip_tags($_POST['fullname'] ?? ''),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            )),
            0, 100
        ),
        'maxMailboxSize'  => $sizeMB > 0 ? $sizeMB * 1024 * 1024 : 0,
    ];
    // _sm_decodePassword : empêche & → &amp; (ou autres entités) côté serveur
    $newPassword = _sm_decodePassword((string) ($_POST['password'] ?? ''));
    if ($newPassword !== '') {
        // (P1.5) Politique complète (avant : longueur seule, contournable) — mêmes
        // règles que createuser/savepassword. $username/$domain = service authentifié.
        $pwdErr = _sm_validateMailboxPassword($newPassword, $username, $domain, $params);
        if ($pwdErr !== null) {
            return $pwdErr;
        }
        $userData['password'] = $newPassword;
    }

    $resp = $api->updateUser($email, $userData, null, $daToken);
    if (!$resp['success']) {
        logActivity('SmarterMail [saveuser] Error for ' . $email . ': ' . _sm_apiError($resp));
        $l = _sm_lang($params); return $l['err_save_failed'] ?? 'Impossible de sauvegarder les modifications.';
    }

    // ── EAS et MAPI — mise à jour seulement si l'offre est activée dans le produit ──
    //
    // LOGIQUE DE SÉCURITÉ :
    //   On ne touche à EAS/MAPI que si configoption14/15 = 'on' (offre activée).
    //   Cela empêche qu'un client manipule le POST pour activer des protocoles
    //   sur un produit qui ne les propose pas.
    //
    // COMPATIBILITÉ DOMAINES EXISTANTS :
    //   Les domaines créés avant l'ajout de configoption14/15 peuvent avoir
    //   enableActiveSyncAccountManagement = false au niveau du domaine dans SM.
    //   La méthode setActiveSyncEnabled() (par boîte) échoue silencieusement si
    //   cette permission domaine est désactivée. On s'assure donc d'activer la
    //   permission au niveau du domaine via le SA token AVANT d'activer par boîte.
    //   Cette activation domaine n'est déclenchée QUE si le client active le protocole
    //   (pas à chaque sauvegarde) pour minimiser les appels API superflus.
    $canEAS  = _sm_packageFromParams($params)['offer_eas'];
    $canMAPI = _sm_packageFromParams($params)['offer_mapi'];
    $saToken = $init['saToken'] ?? null;

    // ── Lire l'état PRÉCÉDENT pour détecter les transitions ON→OFF et OFF→ON ──
    // was_eas / was_mapi sont des champs cachés ajoutés par edituser.tpl.
    // Ils reflètent l'état EAS/MAPI au moment du chargement de la page.
    // Cette comparaison permet d'enregistrer précisément les activations/désactivations.
    $wasEas  = !empty($_POST['was_eas']);
    $wasMapiPrev = !empty($_POST['was_mapi']);
    $thresholdHours = max(1, (int) (_sm_packageFromParams($params)['billing_threshold_days'] ?? 1)) * 24; // Jours → heures

    if ($canEAS) {
        $easWanted = !empty($_POST['enable_eas']);

        // Si le client active EAS, s'assurer que le domaine l'autorise
        if ($easWanted && $saToken) {
            $domCurrent = $api->getDomainSettings($daToken);
            if (empty($domCurrent['enableActiveSyncAccountManagement'])) {
                $api->setDomainSettings($domain, [
                    'enableActiveSyncAccountManagement' => true,
                ], $saToken);
            }
        }

        $easResp = $api->setActiveSyncEnabled($email, $easWanted, $daToken);

        // ── Suivi d'utilisation : n'enregistrer le changement d'état QUE si l'API
        //    l'a confirmé (P0.2). Ainsi on ne facture pas une activation qui a
        //    échoué, et on ne stoppe pas la facturation sur une désactivation qui
        //    a échoué (le protocole serait resté actif côté serveur).
        if (($easResp['success'] ?? false) && $thresholdHours > 0) {
            if ($easWanted && !$wasEas) {
                // OFF → ON : début d'une nouvelle session
                _sm_recordProtoActivation((int) $params['serviceid'], $email, 'eas', $thresholdHours);
            } elseif (!$easWanted && $wasEas) {
                // ON → OFF : fin de session, calcul des minutes cumulées
                _sm_recordProtoDeactivation((int) $params['serviceid'], $email, 'eas');
            }
            // État inchangé → rien à enregistrer
        } elseif (!($easResp['success'] ?? false)) {
            logActivity('SmarterMail [saveuser] EAS change NOT confirmed for ' . $email
                . ' — billing tracking unchanged: ' . _sm_apiError($easResp));
        }
    }

    if ($canMAPI) {
        $mapiWanted = !empty($_POST['enable_mapi']);

        // Si le client active MAPI, s'assurer que le domaine l'autorise
        if ($mapiWanted && $saToken) {
            $domCurrent = $domCurrent ?? $api->getDomainSettings($daToken);
            if (empty($domCurrent['enableMapiEwsAccountManagement'])) {
                $api->setDomainSettings($domain, [
                    'enableMapiEwsAccountManagement' => true,
                ], $saToken);
            }
        }

        $mapiResp = $api->setMapiEnabled($email, $mapiWanted, $daToken);

        // ── Suivi d'utilisation MAPI : idem EAS, enregistrer seulement si l'API
        //    a confirmé le changement (P0.2).
        if (($mapiResp['success'] ?? false) && $thresholdHours > 0) {
            if ($mapiWanted && !$wasMapiPrev) {
                _sm_recordProtoActivation((int) $params['serviceid'], $email, 'mapi', $thresholdHours);
            } elseif (!$mapiWanted && $wasMapiPrev) {
                _sm_recordProtoDeactivation((int) $params['serviceid'], $email, 'mapi');
            }
        } elseif (!($mapiResp['success'] ?? false)) {
            logActivity('SmarterMail [saveuser] MAPI change NOT confirmed for ' . $email
                . ' — billing tracking unchanged: ' . _sm_apiError($mapiResp));
        }
    }

    // ── Gestion des alias ─────────────────────────────────────────────────
    $domainLower = strtolower($domain);
    $rawNew  = array_map('trim', (array) ($_POST['aliases']      ?? []));
    $rawOrig = array_map('trim', (array) ($_POST['orig_aliases'] ?? []));

    // Valider et nettoyer les noms d'alias (alphanumériques, . - _ uniquement)
    $filterAlias = fn($list) => array_values(array_filter(
        array_map('strtolower', $list),
        fn($a) => $a !== '' && preg_match('/^[a-z0-9._\-]+$/i', $a)
    ));

    $newAliases  = $filterAlias($rawNew);
    $origAliases = $filterAlias($rawOrig);

    $added   = array_diff($newAliases, $origAliases);
    $removed = array_diff($origAliases, $newAliases);

    // Retirer cet utilisateur des alias supprimés
    foreach ($removed as $aliasName) {
        $aliasData = $api->getAlias($aliasName, $daToken);

        // getAlias() retourne ['name'=>'boby', 'aliasTargetList'=>[...], ...]
        // Le champ s'appelle 'name' (pas 'userName' qui est pour la liste account-list-search)
        if (empty($aliasData) || empty($aliasData['name'])) {
            continue; // Alias introuvable — déjà supprimé ou inaccessible
        }

        $targets    = $aliasData['aliasTargetList'] ?? [];
        $newTargets = array_values(array_filter($targets, function ($t) use ($email, $domainLower) {
            $t = strtolower(trim((string) $t));
            if (!str_contains($t, '@')) $t .= '@' . $domainLower;
            return $t !== strtolower($email);
        }));

        if (empty($newTargets)) {
            // Cet utilisateur était la seule cible — supprimer l'alias entier
            $api->deleteAlias($aliasName, $daToken);
        } else {
            // D'autres cibles existent — retirer seulement cet utilisateur
            $safeAliasData = [
                'name'            => (string) ($aliasData['name'] ?? $aliasName),
                'displayName'     => (string) ($aliasData['displayName'] ?? $aliasName),
                'allowSending'    => (bool)   ($aliasData['allowSending']   ?? false),
                'hideFromGAL'     => (bool)   ($aliasData['hideFromGAL']    ?? false),
                'internalOnly'    => (bool)   ($aliasData['internalOnly']   ?? false),
                'aliasTargetList' => $newTargets,
            ];
            $api->updateAlias($aliasName, $safeAliasData, $daToken);
        }
    }

    // Ajouter cet utilisateur aux nouveaux alias.
    // Les échecs sont COLLECTÉS puis remontés à l'écran : auparavant le retour de
    // createAlias()/updateAlias() était ignoré, donc une erreur (typiquement
    // USER_ADD_ERROR_NAME_IN_USE) restait invisible — le client croyait l'ajout
    // réussi alors que rien n'avait été fait.
    $aliasErrors = [];
    foreach ($added as $aliasName) {
        $existing = $api->getAlias($aliasName, $daToken);
        if (!empty($existing)) {
            // L'alias existe : ajouter cet utilisateur à ses cibles
            $targets = $existing['aliasTargetList'] ?? [];
            if (!in_array($email, array_map('strtolower', $targets))) {
                $targets[] = $email;
                $safeExisting = [
                    'name'            => (string) ($existing['name'] ?? $aliasName),
                    'displayName'     => (string) ($existing['displayName'] ?? $aliasName),
                    'allowSending'    => (bool)   ($existing['allowSending']   ?? false),
                    'hideFromGAL'     => (bool)   ($existing['hideFromGAL']    ?? false),
                    'internalOnly'    => (bool)   ($existing['internalOnly']   ?? false),
                    'aliasTargetList' => $targets,
                ];
                $res = $api->updateAlias($aliasName, $safeExisting, $daToken);
                if (!($res['success'] ?? false)) {
                    $aliasErrors[] = $aliasName;
                    logActivity('SmarterMail [saveuser] Failed to update alias "'
                        . $aliasName . '" for ' . $email . ': ' . _sm_apiError($res));
                }
            }
        } else {
            // Créer un nouvel alias
            $res = $api->createAlias([
                'name'            => $aliasName,
                'displayName'     => $aliasName,
                'aliasTargetList' => [$email],
                'allowSending'    => false,
                'hideFromGAL'     => false,
                'internalOnly'    => false,
            ], $daToken);

            if (!($res['success'] ?? false)) {
                $aliasErrors[] = $aliasName;
                // NAME_IN_USE alors que getAlias() n'a rien trouvé = l'alias existe
                // mais reste illisible (nom piégé côté serveur). On NE tente PAS de
                // mise à jour à l'aveugle : sans ses cibles actuelles, on les écraserait.
                logActivity('SmarterMail [saveuser] Failed to create alias "'
                    . $aliasName . '" for ' . $email . ': ' . _sm_apiError($res));
            }
        }
    }

    // ── Mise à jour du forwarding ─────────────────────────────────────────
    if (isset($_POST['fwd_list']) || isset($_POST['fwd_updated'])) {
        $rawFwdList = array_map('trim', (array) ($_POST['fwd_list'] ?? []));
        $newFwdList = array_values(array_filter($rawFwdList, function($addr) {
            return $addr !== '' && filter_var($addr, FILTER_VALIDATE_EMAIL) !== false;
        }));
        $api->setMailboxForwardList($daToken, $email, $newFwdList, [
            'keepRecipients'    => !empty($_POST['fwd_keep']),
            'deleteOnForward'   => !empty($_POST['fwd_delete']),
            'spamForwardOption' => (function() {
                $allowed = ['None', 'Delete', 'MoveToJunk', 'NoProcessing'];
                $v = trim($_POST['fwd_spam'] ?? 'None');
                return in_array($v, $allowed, true) ? $v : 'None';
            })(),
        ]);
    }

    // Les autres réglages ont été enregistrés ; on signale uniquement les alias
    // en échec (sinon l'utilisateur croirait à tort que tout est passé).
    if (!empty($aliasErrors)) {
        return sprintf(
            $l['err_alias_save'] ?? 'Impossible d\'enregistrer le ou les alias : %s. Les autres modifications ont bien été enregistrées.',
            implode(', ', $aliasErrors)
        );
    }

    return 'success';
}


/**
 * Action : Supprime une adresse courriel du domaine.
 *
 * ⚠️  IRRÉVERSIBLE — Tous les courriels de la boîte sont supprimés.
 *
 * Variables $_POST attendues :
 *   - selectuser : Username à supprimer (sans @domaine)
 *
 * @param array $params Paramètres WHMCS
 * @return string       "success" ou message d'erreur
 */
function smartermail_deleteuser(array $params): string
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) return $init['error'];

    $api     = $init['api'];
    $daToken = $init['token'];

    $username = trim($_POST['selectuser'] ?? '');
    if ($username === '' || !preg_match('/^[a-z0-9._\-]+$/i', $username)) {
        $l = _sm_lang($params); return $l['err_user_required'] ?? 'Utilisateur non spécifié ou invalide.';
    }

    $domain  = $params['domain'];
    $email   = strtolower($username . '@' . $domain);

    // ── Supprimer les alias qui pointent vers cet utilisateur ─────────────
    // On récupère tous les alias du domaine, on identifie ceux dont la
    // liste de destinations contient uniquement cette adresse, et on les
    // supprime. Si un alias pointe vers plusieurs destinataires, on le laisse
    // intact (il peut servir d'autres utilisateurs).
    try {
        $allAliases  = $api->getAliases($daToken);
        $domainLower = strtolower($domain);

        foreach ($allAliases as $alias) {
            $aliasName  = trim((string) ($alias['userName'] ?? ''));
            if ($aliasName === '') continue;

            // Récupérer les cibles complètes si non incluses dans la liste
            $targetList = [];
            if (array_key_exists('aliasTargetList', $alias) && is_array($alias['aliasTargetList'])) {
                $targetList = $alias['aliasTargetList'];
            }
            if (empty($targetList)) {
                $detail     = $api->getAlias($aliasName, $daToken);
                $targetList = (array) ($detail['aliasTargetList'] ?? []);
            }

            // Normaliser les cibles
            $normalized = array_map(function($t) use ($domainLower) {
                $t = strtolower(trim((string) $t));
                return str_contains($t, '@') ? $t : $t . '@' . $domainLower;
            }, $targetList);
            $normalized = array_filter($normalized, fn($t) => strlen($t) > 3 && str_contains($t, '@'));

            // Supprimer l'alias seulement si sa seule cible est l'utilisateur supprimé
            if (count($normalized) === 1 && reset($normalized) === $email) {
                $api->deleteAlias($aliasName, $daToken);
            }
        }
    } catch (\Throwable $e) {
        // Non bloquant — la suppression de l'utilisateur continue
        logActivity('SmarterMail deleteuser [alias cleanup] : ' . $e->getMessage());
    }

    $resp = $api->deleteUser($username, $daToken);
    if (!$resp['success']) {
        logActivity('SmarterMail [deleteuser] Error for ' . $email . ': ' . _sm_apiError($resp));
        $l = _sm_lang($params); return $l['err_delete_failed'] ?? 'Impossible de supprimer le compte.';
    }

    // ── Marquer les enregistrements EAS/MAPI de l'adresse supprimée ───────
    // Si la boîte avait atteint le seuil de facturation ce mois-ci,
    // son enregistrement est marqué deleted_mailbox=1 pour apparaître sur
    // la prochaine facture avec la plage de dates d'utilisation.
    // Si le seuil n'était pas atteint, l'enregistrement est simplement supprimé.
    $thresholdHours = max(1, (int) (_sm_packageFromParams($params)['billing_threshold_days'] ?? 1)) * 24; // Jours → heures
    _sm_markMailboxProtoDeleted((int) $params['serviceid'], $email, $thresholdHours);

    return 'success';
}


// =============================================================================
//  BOUTONS PERSONNALISÉS ADMIN
// =============================================================================

/**
 * Déclare les boutons personnalisés visibles dans l'admin WHMCS.
 *
 * Ces boutons apparaissent dans :
 *   Admin → Clients → [client] → Services → [service] → Onglet "Module Commands"
 *
 * @return array Label du bouton => nom de la fonction (sans préfixe smartermail_)
 */
function smartermail_AdminCustomButtonArray(): array
{
    return [
        'Sync MAPI/EAS'       => 'syncprotousage',
        'Proto Usage Cleanup' => 'cleanprotousage',
    ];
}

/**
 * Synchronise les activations EAS/MAPI depuis SmarterMail vers mod_sm_proto_usage.
 *
 * UTILITÉ : Cette fonction est prévue pour les comptes EXISTANTS créés avant
 * l'installation du module de suivi d'utilisation. Sans cette synchronisation,
 * les boîtes ayant EAS/MAPI actif depuis longtemps n'auraient aucune entrée
 * dans mod_sm_proto_usage et ne seraient pas prises en compte dans le détail
 * de facturation ni dans le montant estimé du tableau de bord client.
 *
 * LOGIQUE :
 *   1. Connexion à SmarterMail via l'API
 *   2. Récupération de toutes les boîtes EAS actives du domaine
 *   3. Récupération de toutes les boîtes MAPI actives du domaine
 *   4. Pour chaque boîte active : INSERT dans mod_sm_proto_usage si absent
 *      → status = 'active' (pas 'grace' — ces boîtes sont actives depuis longtemps)
 *      → activated_at = début de la période de facturation courante
 *      → On ne touche PAS aux entrées existantes (INSERT IGNORE)
 *   5. Retourner un résumé des insertions effectuées
 *
 * IDEMPOTENTE : peut être appelée plusieurs fois sans créer de doublons.
 * Les entrées existantes ne sont pas modifiées.
 *
 * @param  array  $params Paramètres WHMCS du service
 * @return string Message de résultat affiché dans l'admin
 */
function smartermail_syncprotousage(array $params): string
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        // err_connection_prefix : %s = message d'erreur retourné par _sm_initDomainAdmin
        return sprintf(
            _sm_lang($params)['err_connection_prefix'] ?? 'Erreur de connexion : %s',
            $init['error']
        );
    }

    $api       = $init['api'];
    $daToken   = $init['token'];
    $domain    = $params['domain'];
    $serviceId = (int) $params['serviceid'];

    // Récupérer la période de facturation courante.
    // Un Free Account (billingcycle = 'Free Account') n'a pas de nextduedate valide —
    // ce n'est PAS une erreur : EAS/MAPI ne sont simplement pas facturés sur ce service.
    // On détecte le cas AVANT d'appeler _sm_getBillingPeriod pour afficher un message
    // informatif au lieu d'un message d'erreur.
    $billingCycle = strtolower(trim(
        Capsule::table('tblhosting')
            ->where('id', $serviceId)
            ->value('billingcycle') ?? ''
    ));
    if ($billingCycle === 'free account') {
        logActivity(sprintf(
            'SmarterMail [syncprotousage] Service #%d (%s): Free Account — EAS/MAPI tracking skipped (not billed).',
            $serviceId, $domain
        ));
        return _sm_lang($params)['info_free_account_skip']
            ?? 'Ce service est un Free Account — le suivi EAS/MAPI n\'est pas applicable (aucune facturation).';
    }

    $period = _sm_getBillingPeriod($serviceId);
    if (!$period['start']) {
        // Ici, ce n'est pas un Free Account — la date est vraiment manquante ou invalide.
        return _sm_lang($params)['err_billing_period']
            ?? 'Impossible de déterminer la période de facturation (nextduedate manquant ?).';
    }

    // Seuil en heures depuis configoption16
    $thresholdHours = max(1, (int) (_sm_packageFromParams($params)['billing_threshold_days'] ?? 1)) * 24;

    // activated_at = début de la période courante (on ne connaît pas la vraie date)
    // Pour les comptes existants, on assume qu'ils sont actifs depuis le début
    // de la période → toujours au-delà du seuil → status=active directement.
    $activatedAt = $period['start'] . ' 00:00:00';

    try {
        // Récupérer les listes EAS et MAPI depuis SmarterMail
        $easMailboxes  = $api->getActiveSyncMailboxes($daToken);
        $mapiMailboxes = $api->getMapiMailboxes($daToken);

        $insertedEas  = 0;
        $insertedMapi = 0;
        $skipped      = 0;

        // ── Synchroniser EAS ──────────────────────────────────────────────
        foreach (array_keys($easMailboxes) as $email) {
            $email = strtolower($email);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) continue;

            // Vérifier si une entrée existe déjà pour cette adresse/protocole/période
            $exists = Capsule::table('mod_sm_proto_usage')
                ->where('serviceid',    $serviceId)
                ->where('email',        $email)
                ->where('protocol',     'eas')
                ->where('period_start', $period['start'])
                ->exists();

            if ($exists) {
                $skipped++;
                continue;
            }

            // Insérer en status=active : actif depuis le début de la période
            // → le seuil est clairement dépassé pour ces comptes historiques
            Capsule::table('mod_sm_proto_usage')->insert([
                'serviceid'       => $serviceId,
                'email'           => $email,
                'protocol'        => 'eas',
                'status'          => 'active',
                'period_start'    => $period['start'],
                'threshold_hours' => $thresholdHours,
                'activated_at'    => $activatedAt,
                'deleted_at'      => null,
                'billed'          => 0,
            ]);
            $insertedEas++;
        }

        // ── Synchroniser MAPI ─────────────────────────────────────────────
        foreach (array_keys($mapiMailboxes) as $email) {
            $email = strtolower($email);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) continue;

            $exists = Capsule::table('mod_sm_proto_usage')
                ->where('serviceid',    $serviceId)
                ->where('email',        $email)
                ->where('protocol',     'mapi')
                ->where('period_start', $period['start'])
                ->exists();

            if ($exists) {
                $skipped++;
                continue;
            }

            Capsule::table('mod_sm_proto_usage')->insert([
                'serviceid'       => $serviceId,
                'email'           => $email,
                'protocol'        => 'mapi',
                'status'          => 'active',
                'period_start'    => $period['start'],
                'threshold_hours' => $thresholdHours,
                'activated_at'    => $activatedAt,
                'deleted_at'      => null,
                'billed'          => 0,
            ]);
            $insertedMapi++;
        }

        // ── Journal ───────────────────────────────────────────────────────
        $total = $insertedEas + $insertedMapi;
        logActivity(sprintf(
            'SmarterMail [syncprotousage] Domain %s (service #%d): %d EAS + %d MAPI inserted, %d already present.',
            $domain, $serviceId, $insertedEas, $insertedMapi, $skipped
        ));

        if ($total === 0 && $skipped === 0) {
            return sprintf(
                'Sync complete — No active EAS/MAPI protocol found for %s.',
                $domain
            );
        }

        return sprintf(
            'Sync complete — %d entry(ies) added (%d EAS, %d MAPI) · %d already present · Period: %s → %s.',
            $total,
            $insertedEas,
            $insertedMapi,
            $skipped,
            $period['start'],
            $period['end']
        );

    } catch (\Throwable $e) {
        logActivity('SmarterMail [syncprotousage] EXCEPTION (service #' . $serviceId . '): ' . $e->getMessage());
        // err_sync : %s = message d'exception PHP (pour diagnostic admin)
        return sprintf(
            _sm_lang($params)['err_sync'] ?? 'Erreur lors de la synchronisation : %s',
            $e->getMessage()
        );
    }
}


// =============================================================================
//  NETTOYAGE DB — BOUTON ADMIN "Nettoyage Proto Usage"
// =============================================================================

/**
 * Supprime les enregistrements mod_sm_proto_usage du service courant
 * si son statut est Cancelled, Fraud ou Terminated.
 *
 * Également utilisé comme déclencheur manuel du nettoyage GLOBAL
 * (tous les services inactifs) si l'admin appuie depuis n'importe quel
 * service — le nettoyage global est toujours sans danger car il cible
 * uniquement les services avec un statut terminal.
 *
 * @param  array  $params Paramètres WHMCS du service
 * @return string Message de résultat affiché dans l'admin
 */
function smartermail_cleanprotousage(array $params): string
{
    // Nettoyage global : tous les services annulés/résiliés/fraude
    // (pas seulement le service courant — l'admin utilise ce bouton
    //  pour déclencher la maintenance complète manuellement)
    $result = _sm_cleanProtoUsage(0);
    $l      = _sm_lang($params);

    if ($result['deleted'] === 0) {
        // msg_cleanup_none : aucun service inactif avec des données de suivi trouvé
        return $l['msg_cleanup_none'] ?? 'Nettoyage terminé — aucun enregistrement obsolète trouvé (aucun service Annulé/Fraude/Résilié avec des données de suivi).';
    }

    // msg_cleanup_done : %d[1] = enregistrements supprimés, %d[2] = services concernés
    return sprintf(
        $l['msg_cleanup_done'] ?? 'Nettoyage terminé — %d enregistrement(s) supprimé(s) pour %d service(s) avec statut inactif.',
        $result['deleted'],
        $result['services']
    );
}


// =============================================================================
//  TEST DE CONNEXION AU SERVEUR
// =============================================================================

/**
 * Teste la connexion au serveur SmarterMail depuis l'onglet de configuration.
 *
 * WHMCS affiche automatiquement un bouton "Test Connection" dans :
 *   Configuration → Serveurs → [Votre serveur] → Tester la connexion
 * dès que cette fonction est définie dans le module.
 *
 * ÉTAPES DE VALIDATION :
 *   1. Connexion SysAdmin avec les credentials configurés dans WHMCS
 *      → Vérifie que le serveur est joignable et que les credentials sont valides
 *   2. Récupération des infos système (version SmarterMail, nombre de domaines)
 *      → Vérifie que l'API répond correctement et que le compte SA a les droits attendus
 *
 * VALEUR DE RETOUR :
 *   ['success' => true]            → Bouton vert "Connection Successful" dans WHMCS
 *   ['success' => false,
 *    'error'   => 'message']       → Bouton rouge avec le message d'erreur affiché
 *
 * @param  array $params Paramètres WHMCS du serveur (hostname, username, password, etc.)
 * @return array         ['success' => bool, 'error' => string]
 */
function smartermail_TestConnection(array $params): array
{
    // ── Étape 1 : Connexion SysAdmin ──────────────────────────────────────
    $api     = SmarterMailApi::fromParams($params);
    $saToken = $api->loginSysAdminFromParams($params);

    if (!$saToken) {
        return [
            'success' => false,
            // err_test_connection_failed : mauvais identifiants, serveur injoignable,
            // port erroné ou SSL mal configuré — affiché dans le panneau admin WHMCS.
            'error'   => _sm_lang($params)['err_test_connection_failed']
                         ?? 'Connexion échouée : impossible de s\'authentifier avec les identifiants fournis. Vérifiez le nom d\'utilisateur, le mot de passe, le nom d\'hôte et le port.',
        ];
    }

    // ── Étape 2 : Vérification de l'accès SysAdmin à l'API ───────────────
    // getSystemInfo() essaie plusieurs endpoints selon la version de SmarterMail.
    // Si tous échouent avec 4xx, le compte n'a pas les droits SysAdmin.
    // Si le tableau retourné est vide mais sans erreur, le token SA fonctionne
    // mais le serveur ne retourne pas d'infos (version ancienne) — c'est OK.
    $info = $api->getSystemInfo($saToken);

    // ── Succès : construire un message informatif ─────────────────────────
    $version     = $info['productVersion']  ?? $info['version']      ?? null;
    $domainCount = $info['totalDomains']    ?? $info['domainCount']   ?? null;
    $edition     = $info['productEdition']  ?? $info['edition']       ?? null;

    // Chargement de la langue une seule fois pour les trois libellés de résumé.
    // Ces clés utilisent sprintf : lbl_version (%s), lbl_edition (%s),
    // lbl_domains_active (%d) — voir fichiers de langue pour les gabarits exacts.
    $l       = _sm_lang($params);
    $details = [];
    if ($version !== null) {
        $details[] = sprintf($l['lbl_version'] ?? 'Version : %s', $version);
    }
    if ($edition !== null) {
        $details[] = sprintf($l['lbl_edition'] ?? 'Édition : %s', $edition);
    }
    if ($domainCount !== null) {
        $details[] = sprintf($l['lbl_domains_active'] ?? '%d domaine(s) actif(s)', (int) $domainCount);
    }

    return [
        'success' => true,
        'error'   => empty($details) ? '' : implode(' — ', $details),
    ];
}



// =============================================================================
//  REDIRECTIONS AUTONOMES (alias sans boîte courriel)
// =============================================================================
//
//  Une « redirection autonome » est un alias SmarterMail dont TOUTES les cibles
//  sont des adresses externes au domaine (ex: bob@gmail.com). Il n'y a aucune
//  boîte courriel locale associée à ce nom.
//
//  POURQUOI ? Le client peut vouloir que bob@mondomaine.com transfère
//  automatiquement vers son adresse personnelle bob@gmail.com sans avoir
//  à payer pour une boîte courriel.
//
//  Les quatre fonctions ci-dessous gèrent le cycle de vie de ces redirections :
//    smartermail_addredirectpage()  → Affiche le formulaire d'ajout
//    smartermail_createredirect()   → Crée l'alias via l'API SmarterMail
//    smartermail_editredirectpage() → Affiche le formulaire de modification
//    smartermail_saveredirect()     → Met à jour les cibles via l'API
//    smartermail_deleteredirect()   → Supprime l'alias complet
//
//  SÉCURITÉ (vérifiée à chaque étape) :
//    - Nom d'alias validé : lettres, chiffres, . - _ uniquement (preg_match strict)
//    - Chaque adresse cible validée avec filter_var(FILTER_VALIDATE_EMAIL)
//    - Vérification que le nom n'entre pas en conflit avec une boîte existante
//    - Vérification que l'alias n'existe pas déjà avant création
//    - Le serviceid est celui de la session WHMCS du client authentifié
//    - Aucune donnée n'est directement insérée en DB sans validation préalable
//    - Les tokens API (saToken, daToken) sont obtenus via _sm_initDomainAdmin()
//      qui valide les droits d'accès via WHMCS

/**
 * Affiche le formulaire d'ajout d'une redirection autonome.
 *
 * Page affichée lorsque le client clique sur "+ Redirection".
 * Ne reçoit aucune donnée $_POST — GET seulement.
 *
 * Template utilisé : templates/addredirect.tpl
 *
 * @param array $params Paramètres WHMCS (domain, serviceid, etc.)
 * @return array        Tableau templatefile + vars pour WHMCS
 */
function smartermail_addredirectpage(array $params): array
{
    // Initialiser la connexion Domain Admin (requis pour vérifier les conflits)
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        return ['templatefile' => 'error', 'vars' => ['error' => $init['error']]];
    }

    $lang = _sm_lang($params);

    // Pré-remplissage après un échec de createredirect (préserver la saisie).
    // Le dispatcher pose $params['__sm_formError'] avant de re-rendre ; on relit
    // alors $_POST pour repeupler le champ alias et les cibles.
    $formError      = (string) ($params['__sm_formError'] ?? '');
    $prefillAlias   = $formError !== '' ? (string) ($_POST['aliasname'] ?? '') : '';
    $prefillTargets = $formError !== ''
        ? array_values(array_filter(array_map('strval', (array) ($_POST['targets'] ?? []))))
        : [];

    return [
        'templatefile' => 'addredirect',
        'vars'         => [
            'domain'    => $params['domain'],
            'serviceid' => $params['serviceid'],
            'lang'      => $lang,
            // Jeton CSRF — injecté dans le <form> par addredirect.tpl
            // pour que createredirect puisse valider l'origine.
            'csrfToken' => _sm_csrfToken(),
            // Saisie préservée après échec serveur (vide/[] en affichage normal).
            'formError'      => $formError,
            'prefillAlias'   => $prefillAlias,
            'prefillTargets' => json_encode($prefillTargets, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE),
        ],
    ];
}

/**
 * Action : Crée un alias de redirection autonome dans SmarterMail.
 *
 * Variables $_POST attendues :
 *   - aliasname   : Partie avant le @ (ex: "bob") — alphanumérique + . - _
 *   - targets[]   : Tableau d'adresses de destination (au moins une requise)
 *
 * SÉCURITÉ :
 *   - aliasname : preg_match strict, conflit boîte/alias vérifié via API
 *   - targets   : filter_var(FILTER_VALIDATE_EMAIL) sur chaque adresse
 *   - htmlspecialchars() sur tout affichage de données utilisateur
 *
 * @param array $params Paramètres WHMCS
 * @return string       "success" ou message d'erreur localisé
 */
function smartermail_createredirect(array $params): string
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) return $init['error'];

    $api     = $init['api'];
    $daToken = $init['token'];
    $lang    = _sm_lang($params);
    $domain  = strtolower(trim((string) ($params['domain'] ?? '')));

    // ── Validation : nom de l'alias ──────────────────────────────────────
    // Pattern identique à celui utilisé pour les noms d'utilisateur
    $aliasName = strtolower(trim((string) ($_POST['aliasname'] ?? '')));
    if ($aliasName === '' || !preg_match('/^[a-z0-9][a-z0-9._\-]*$/i', $aliasName)) {
        return $lang['err_redirect_invalid_name']
            ?? 'Nom de redirection invalide. Lettres, chiffres, . - _ seulement (doit commencer par une lettre ou un chiffre).';
    }

    // ── Validation : au moins une adresse cible ──────────────────────────
    $rawTargets = array_filter(array_map('trim', (array) ($_POST['targets'] ?? [])));
    if (empty($rawTargets)) {
        return $lang['err_redirect_target_required']
            ?? 'Au moins une adresse de destination est requise.';
    }

    // Valider chaque adresse cible avec FILTER_VALIDATE_EMAIL
    $validTargets = [];
    foreach ($rawTargets as $rawTarget) {
        if (!filter_var($rawTarget, FILTER_VALIDATE_EMAIL)) {
            return sprintf(
                $lang['err_redirect_invalid_target'] ?? 'Adresse de destination invalide : %s',
                htmlspecialchars($rawTarget, ENT_QUOTES, 'UTF-8')
            );
        }
        // Dédupliquer (insensible à la casse)
        $validTargets[strtolower($rawTarget)] = $rawTarget;
    }
    $validTargets = array_values($validTargets);

    // ── Vérifier conflit avec une boîte courriel existante ───────────────
    try {
        $existingUsers = $api->getUsers($daToken);
        foreach ($existingUsers as $existingUser) {
            if (strtolower((string) ($existingUser['userName'] ?? '')) === $aliasName) {
                return $lang['err_redirect_conflicts_mailbox']
                    ?? 'Ce nom est déjà utilisé par une boîte courriel.';
            }
        }

        // Vérifier conflit avec un alias existant
        $existingAliases = $api->getAliases($daToken);
        foreach ($existingAliases as $existingAlias) {
            if (strtolower((string) ($existingAlias['userName'] ?? '')) === $aliasName) {
                return $lang['err_redirect_alias_exists']
                    ?? 'Une redirection ou un alias avec ce nom existe déjà.';
            }
        }
    } catch (\Throwable $e) {
        logActivity('SmarterMail [createredirect] conflict check failed (service #'
            . $params['serviceid'] . '): ' . $e->getMessage());
        return $lang['err_create_failed']
            ?? 'Impossible de créer la redirection. Veuillez réessayer.';
    }

    // ── Créer l'alias dans SmarterMail ───────────────────────────────────
    // allowSending=false : la redirection ne peut pas envoyer au nom du domaine
    // hideFromGAL=false  : visible dans la liste d'adresses globale par défaut
    // internalOnly=false : accepte les courriels entrants de l'extérieur
    try {
        $aliasData = [
            'name'            => $aliasName,
            'displayName'     => $aliasName,
            'allowSending'    => false,
            'hideFromGAL'     => false,
            'internalOnly'    => false,
            'aliasTargetList' => $validTargets,
        ];
        $result = $api->createAlias($aliasData, $daToken);

        // L'API SmarterMail retourne success:false en cas d'erreur
        if (!empty($result['error']) || (isset($result['success']) && $result['success'] === false)) {
            logActivity('SmarterMail [createredirect] API error while creating '
                . $aliasName . '@' . $domain . ' (service #' . $params['serviceid'] . ')');
            return $lang['err_create_failed']
                ?? 'Impossible de créer la redirection. Veuillez réessayer.';
        }
    } catch (\Throwable $e) {
        logActivity('SmarterMail [createredirect] exception: ' . $e->getMessage());
        return $lang['err_create_failed']
            ?? 'Impossible de créer la redirection. Veuillez réessayer.';
    }

    return 'success';
}

/**
 * Affiche le formulaire de modification d'une redirection autonome.
 *
 * Reçoit le nom de l'alias en GET (?aliasname=bob), charge ses données
 * depuis l'API et les injecte dans le template editredirect.tpl.
 *
 * SÉCURITÉ :
 *   - aliasname validé par preg_match avant tout appel API
 *   - Les données API sont de confiance (source interne)
 *
 * @param array $params Paramètres WHMCS
 * @return array        Tableau templatefile + vars pour WHMCS
 */
function smartermail_editredirectpage(array $params): array
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) {
        return ['templatefile' => 'error', 'vars' => ['error' => $init['error']]];
    }

    $api     = $init['api'];
    $daToken = $init['token'];
    $lang    = _sm_lang($params);
    $domain  = strtolower(trim((string) ($params['domain'] ?? '')));

    // Valider le nom de l'alias reçu en GET
    // Fallback sur $_POST : après un échec de saveredirect (POST), l'alias
    // n'est plus dans $_GET mais dans le corps POST — nécessaire pour re-rendre
    // le bon formulaire pré-rempli.
    $aliasName = strtolower(trim((string) ($_GET['aliasname'] ?? $_POST['aliasname'] ?? '')));
    if ($aliasName === '' || !preg_match('/^[a-z0-9][a-z0-9._\-]*$/i', $aliasName)) {
        return [
            'templatefile' => 'error',
            'vars'         => ['error' => $lang['err_user_required'] ?? 'Alias non spécifié.', 'lang' => $lang],
        ];
    }

    // Pré-remplissage après un échec de saveredirect (préserver la saisie).
    $formError = (string) ($params['__sm_formError'] ?? '');

    if ($formError !== '') {
        // Utiliser les cibles POSTées (les modifications du client) SANS
        // re-solliciter l'API : l'alias existe forcément (la sauvegarde vient
        // d'échouer) et un nouvel appel API pourrait à son tour échouer et faire
        // perdre la saisie.
        $targets = array_values(array_filter(array_map('strval', (array) ($_POST['targets'] ?? []))));
    } else {
        // Charger les données de l'alias depuis l'API
        try {
            $aliasData = $api->getAlias($aliasName, $daToken);
            if (empty($aliasData) || empty($aliasData['name'])) {
                return [
                    'templatefile' => 'error',
                    'vars'         => ['error' => $lang['err_user_required'] ?? 'Alias introuvable.', 'lang' => $lang],
                ];
            }
            $targets = (array) ($aliasData['aliasTargetList'] ?? []);
        } catch (\Throwable $e) {
            logActivity('SmarterMail [editredirectpage] error loading alias '
                . $aliasName . ' (service #' . $params['serviceid'] . '): ' . $e->getMessage());
            return [
                'templatefile' => 'error',
                'vars'         => ['error' => $lang['err_connection'] ?? 'Le service courriel est temporairement indisponible.', 'lang' => $lang],
            ];
        }
    }

    return [
        'templatefile' => 'editredirect',
        'vars'         => [
            'domain'    => $domain,
            'serviceid' => $params['serviceid'],
            'lang'      => $lang,
            'aliasName' => $aliasName,
            // Bannière d'erreur inline (vide en affichage normal).
            'formError' => $formError,
            // JSON_HEX_TAG encode < et > en \u003C / \u003E — empêche une séquence
            // </script> dans une adresse de fermer prématurément le bloc <script>
            // du template. Les adresses sont validées par FILTER_VALIDATE_EMAIL,
            // mais cette protection défensive est préférable selon les standards OWASP.
            'targets'   => json_encode($targets, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE),
            // Jeton CSRF — injecté dans les <form> par editredirect.tpl
            // (saveredirect, deleteredirect).
            'csrfToken' => _sm_csrfToken(),
        ],
    ];
}

/**
 * Action : Sauvegarde les modifications d'une redirection autonome.
 *
 * Variables $_POST attendues :
 *   - aliasname   : Nom de l'alias existant (ne peut pas être modifié)
 *   - targets[]   : Nouveau tableau de destinations (au moins une requise)
 *
 * SÉCURITÉ :
 *   - aliasname validé par preg_match
 *   - Chaque target validé par filter_var(FILTER_VALIDATE_EMAIL)
 *   - Les champs non modifiables (allowSending, hideFromGAL, etc.)
 *     sont relus depuis l'API existante pour éviter toute manipulation
 *
 * @param array $params Paramètres WHMCS
 * @return string       "success" ou message d'erreur localisé
 */
function smartermail_saveredirect(array $params): string
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) return $init['error'];

    $api     = $init['api'];
    $daToken = $init['token'];
    $lang    = _sm_lang($params);

    // Valider le nom de l'alias
    $aliasName = strtolower(trim((string) ($_POST['aliasname'] ?? '')));
    if ($aliasName === '' || !preg_match('/^[a-z0-9][a-z0-9._\-]*$/i', $aliasName)) {
        return $lang['err_user_required'] ?? 'Alias non spécifié ou invalide.';
    }

    // Valider les adresses cibles
    $rawTargets = array_filter(array_map('trim', (array) ($_POST['targets'] ?? [])));
    if (empty($rawTargets)) {
        return $lang['err_redirect_target_required']
            ?? 'Au moins une adresse de destination est requise.';
    }

    $validTargets = [];
    foreach ($rawTargets as $rawTarget) {
        if (!filter_var($rawTarget, FILTER_VALIDATE_EMAIL)) {
            return sprintf(
                $lang['err_redirect_invalid_target'] ?? 'Adresse de destination invalide : %s',
                htmlspecialchars($rawTarget, ENT_QUOTES, 'UTF-8')
            );
        }
        // Dédupliquer
        $validTargets[strtolower($rawTarget)] = $rawTarget;
    }
    $validTargets = array_values($validTargets);

    // Relire l'alias existant pour conserver les champs non modifiables
    // (allowSending, hideFromGAL, internalOnly) — le client ne doit pas
    // pouvoir modifier ces options depuis l'espace client.
    try {
        $existingAlias = $api->getAlias($aliasName, $daToken);
        if (empty($existingAlias) || empty($existingAlias['name'])) {
            return $lang['err_user_required'] ?? 'Alias introuvable.';
        }

        // Mettre à jour uniquement la liste des cibles
        $aliasData = [
            'name'            => $aliasName,
            'displayName'     => (string) ($existingAlias['displayName'] ?? $aliasName),
            'allowSending'    => (bool)   ($existingAlias['allowSending']   ?? false),
            'hideFromGAL'     => (bool)   ($existingAlias['hideFromGAL']    ?? false),
            'internalOnly'    => (bool)   ($existingAlias['internalOnly']   ?? false),
            'aliasTargetList' => $validTargets,
        ];

        $result = $api->updateAlias($aliasName, $aliasData, $daToken);
        if (!empty($result['error']) || (isset($result['success']) && $result['success'] === false)) {
            logActivity('SmarterMail [saveredirect] API error for alias '
                . $aliasName . ' (service #' . $params['serviceid'] . ')');
            return $lang['err_save_failed']
                ?? 'Impossible de sauvegarder les modifications.';
        }
    } catch (\Throwable $e) {
        logActivity('SmarterMail [saveredirect] exception: ' . $e->getMessage());
        return $lang['err_save_failed']
            ?? 'Impossible de sauvegarder les modifications.';
    }

    return 'success';
}

/**
 * Action : Supprime une redirection autonome (alias complet).
 *
 * Variables $_POST attendues :
 *   - aliasname : Nom de l'alias à supprimer
 *
 * SÉCURITÉ :
 *   - aliasname validé par preg_match avant tout appel API
 *   - Uniquement des alias — deleteAlias() n'affecte pas les boîtes courriel
 *
 * @param array $params Paramètres WHMCS
 * @return string       "success" ou message d'erreur localisé
 */
function smartermail_deleteredirect(array $params): string
{
    $init = _sm_initDomainAdmin($params);
    if (isset($init['error'])) return $init['error'];

    $api     = $init['api'];
    $daToken = $init['token'];
    $lang    = _sm_lang($params);

    // Valider le nom de l'alias avant tout appel
    $aliasName = strtolower(trim((string) ($_POST['aliasname'] ?? '')));
    if ($aliasName === '' || !preg_match('/^[a-z0-9][a-z0-9._\-]*$/i', $aliasName)) {
        return $lang['err_user_required'] ?? 'Alias non spécifié ou invalide.';
    }

    try {
        $api->deleteAlias($aliasName, $daToken);
    } catch (\Throwable $e) {
        logActivity('SmarterMail [deleteredirect] exception while deleting '
            . $aliasName . ' (service #' . $params['serviceid'] . '): ' . $e->getMessage());
        return $lang['err_delete_failed']
            ?? 'Impossible de supprimer la redirection. Veuillez réessayer.';
    }

    return 'success';
}
