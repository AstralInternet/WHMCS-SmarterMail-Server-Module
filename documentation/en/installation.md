---
title: Installation
description: Buy the module, download it, install it in WHMCS, activate the licence, connect the SmarterMail server, create the product and keep the module up to date.
---

# Installation

This guide takes you from purchase to a first working email account in about thirty minutes. Follow the steps in order: each one relies on the previous one.

| Step | Where | Time |
|---|---|---|
| [1. Requirements](#1-requirements) | your WHMCS and SmarterMail servers | 5 min |
| [2. Buy a licence](#2-buy-a-licence) | Astral360 store | 2 min |
| [3. Download the module](#3-download-the-module) | Astral360 client area | 1 min |
| [4. Install the files](#4-install-the-files) | WHMCS server | 2 min |
| [5. Activate the addon](#5-activate-the-addon) | WHMCS admin | 1 min |
| [6. Activate your licence](#6-activate-your-licence) | WHMCS admin | 1 min |
| [7. Add the SmarterMail server](#7-add-the-smartermail-server) | WHMCS admin | 3 min |
| [8. Create a plan](#8-create-a-plan) | WHMCS admin | 5 min |
| [9. Create the product](#9-create-the-product) | WHMCS admin | 5 min |
| [10. Check the cron](#10-check-the-cron) | WHMCS server | 1 min |
| [11. Test](#11-test) | WHMCS admin and client area | 5 min |

Keeping the module up to date is covered in [12. Updates](#12-updates).

## 1. Requirements

### WHMCS server

- **WHMCS 8.0 or later** (developed and tested on WHMCS 9.0).
- **PHP 8.1 to 8.5** with the **ionCube Loader** for that PHP version. A single archive covers all of these PHP versions.
- **The WHMCS system cron**, running at least once a day.
- **Outbound HTTPS** to `activation.astral360.com` (licence and update checks) and `whmcs-smartermail.cdn.astral360.com` (update downloads). Without it, the module keeps working, but it can neither activate nor update itself.
- For **one-click updates** only: the PHP `zip`, `curl` and `openssl` extensions, and write access for PHP to `modules/servers/smartermail/` and `modules/addons/smartermail_billing/`.

> **Check the ionCube Loader first.** It is the most common installation problem, and the error it causes does not mention it. In WHMCS, open *Utilities → System → PHP Info* and search for "ionCube". If it is missing, or does not match your PHP version, the module files cannot load and WHMCS shows an unrelated error or a blank page. Loaders are free: <https://www.ioncube.com/loaders.php>

### SmarterMail server

- **SmarterMail 16 or later**, on **Windows** or **Linux**, with its **REST API** reachable from the WHMCS server (HTTPS on port 443, or HTTP on port 9998 by default).
- A **system administrator** account, used by the module to create and manage domains. It must not be subject to **two-factor authentication** or a **forced password change**, and its password must satisfy the server's password policy.
- **ActiveSync (EAS)** and **MAPI/Exchange** add-ons in your SmarterMail licence, only if you want to sell them. Without them, untick one setting and the module hides these options everywhere: see [Global settings](configuration.md#global-settings).

## 2. Buy a licence

Buy the module from the Astral360 store:

**→ [Buy the WHMCS SmarterMail module](https://clients.astralinternet.com/store/module-de-licence/whmcs-smartermail-module)**

What you receive:

- an **activation key** in the form `SMWM-XXXXX-XXXXX-XXXXX-XXXXX`, shown in your client area and in the welcome email sent when your licence is set up;
- **one year of updates**, extended each time you renew;
- the **perpetual right to run** the installed version. If you do not renew, the module keeps working with no limitation; you simply stop receiving new versions.

A key is active on **one WHMCS installation at a time**. Use one licence per production WHMCS.

## 3. Download the module

1. Sign in to your **[Astral360 client area](https://clients.astralinternet.com/)**.
2. Open **Services** and select your *WHMCS SmarterMail module* licence.
3. The **Licence du module** panel shows your key, its status and the date until which updates are covered. Click **Télécharger le module** (*Download the module*).

> The client area at the Astral360 store is in French: **Télécharger le module** = *Download the module*, **Réinitialiser le lien serveur** = *Reset the server binding*, **Mises à jour couvertes jusqu'au** = *Updates covered until*.

You get an archive named `smartermail-2.0.1-php81.zip`. The `php81` suffix means "PHP 8.1 **and later**": the same archive works on PHP 8.1 to 8.5.

> The download link is **personal and valid for two minutes**, and it is tied to the IP address you click from. Saving the link or sending it to someone else achieves nothing: come back and click again.
>
> Downloads are available **while your update window is open**. After it ends, the installed module keeps working with no limitation, but you cannot download an archive again (not even to reinstall). Renewing restores access immediately.

## 4. Install the files

Extract the archive on your computer. It contains:

```
modules/
├── servers/smartermail/            the provisioning module
└── addons/smartermail_billing/     the plan manager and the Licence tab
README.md                           link to this documentation
manifest.json, manifest.json.sig    archive signature (used by one-click updates)
```

Copy the **`modules`** folder into the **root of your WHMCS installation** (where `configuration.php` lives), with FTP, SFTP or your control panel's file manager. Merge it with the existing `modules` folder; nothing else in WHMCS is touched. The `README.md` and `manifest.json*` files do not need to be uploaded.

The module creates its database tables itself on first use; there is nothing to import.

> **Linux servers:** make sure the copied files are readable by the user PHP runs as (typically the same owner as the rest of WHMCS). For one-click updates, PHP also needs write access to the two module folders.

## 5. Activate the addon

In WHMCS, go to **Configuration → System Settings → Addon Modules**, find **SmarterMail — Plans** and click **Activate**. Then click **Configure**, tick the administrator roles that may manage plans, and click **Save Changes**.

![Activating the SmarterMail — Plans addon](img/addon-activate.png)

The addon now appears under **Addons → SmarterMail — Plans**. It holds three tabs: **Plans**, **Global settings** and **Licence**.

> **The addon is required.** It contains the plan editor, without which no product can be provisioned, and the **Licence** tab, without which the module cannot be activated or updated. The version number displayed in *Addon Modules* is the addon's internal version; the module version is shown on the **Licence** tab.

## 6. Activate your licence

1. Open **Addons → SmarterMail — Plans → Licence**.
2. In **Activate the module**, paste your `SMWM-…` key (case and spaces do not matter) and click **Activate**.
3. The badge at the top right changes to **Active · updates until** followed by the end date of your update window.

![The Licence tab, activated and up to date](img/licence-up-to-date.png)

| Field | Meaning |
|---|---|
| **Installed version** | The module version running on this WHMCS |
| **Key** | Your key, partly masked |
| **Updates until** | The end of your update window |
| **Updates** | Whether a newer version exists. The ⟳ icon (*Check for updates now*) checks immediately instead of waiting for the daily cron; *Last checked* gives the time of the last successful check |
| **Last update** | The last update made from this page, and where the copy of the previous version's files is kept |

If activation fails, the message tells you why:

| Message | What to do |
|---|---|
| **Unknown key** | Check the key; paste it rather than typing it |
| **This key belongs to another product** | You entered a key for another Astral360 product |
| **This key is still bound to another server** | The key is active on another WHMCS. In your Astral360 client area, click **Réinitialiser le lien serveur** (*Reset the server binding*), then activate again |
| **This key is suspended / has been revoked** | Contact Astral360 support |

> **Activation only governs updates.** Before activation, or after your update window ends, every feature of the module keeps working. Neither your plans nor your customers' invoices are affected.

## 7. Add the SmarterMail server

Go to **Configuration → System Settings → Servers → Add New Server**. WHMCS 9 opens a simplified form: click **Go to Advanced Mode** to see every field, then fill in:

![Adding the SmarterMail server in WHMCS](img/server-add.png)

| Field | Value |
|---|---|
| **Name** | A label of your choice, e.g. `SmarterMail 01` |
| **Hostname** | The name customers' mail clients will use, e.g. `mail.example.net`. Used for API calls and, by default, as the expected Autodiscover target in the client area's DNS guide |
| **IP Address** | The server's IP address (informational) |
| **Module** | `SmarterMail (Email Hosting)` |
| **Username** | The SmarterMail **system administrator** account |
| **Password** | That account's password |
| **Secure** | Ticked for HTTPS (recommended) |
| **Port** | `443` with HTTPS (filled in automatically), or `9998` for SmarterMail's default HTTP port. Tick *Override with Custom Port* to use another one |

Click **Test Connection**: WHMCS should report a successful connection. Then click **Save Changes**.

Finally, create a **server group** (*Create New Group* on the same page), for example `SmarterMail`, and add the server to it. Products point to the group, which lets you add more SmarterMail servers later without touching your products.

## 8. Create a plan

The **plan** holds everything that defines your offer: billing type, disk and mailbox limits, which protocols customers may enable and at what price, DNS checks and termination behaviour. A product has only one module setting: its plan.

Open **Addons → SmarterMail — Plans**, click **Create a plan**, fill in the four sections and click **Create the plan**. Plans you create appear in the list, with the number of products that use each one.

![The list of plans](img/plans-list.png)

Every field, its default value and what it implies is documented in [Plans and global settings](configuration.md), along with [ready-to-use examples](configuration.md#plan-examples). While you are in the addon, also review the **Global settings** tab: the password policy and the name servers used by the DNS guide are set there.

## 9. Create the product

### Create the product

Go to **Configuration → System Settings → Products/Services → Create a New Product**:

- **Product Type**: *Shared Hosting*.
- **Product Group**: the group in which the product will be sold.
- **Product Name**: the name customers will see.
- **Module**: `SmarterMail (Email Hosting)`.
- **Create as Hidden**: leave it on while you test.

![Creating the product](img/product-create.png)

Click **Continue**.

### Module Settings tab

- **Module Name**: `SmarterMail (Email Hosting)`.
- **Server Group**: the group created in step 7.
- **Plan**: the plan created in step 8. Choose it explicitly in the list.
- **Metric Billing**: leave every metric **off**. The module already bills disk usage and EAS/MAPI through the plan. These metrics only show usage statistics on the service page; enabling them would add a second charge.
- Choose when WHMCS creates the account. **Automatically setup the product as soon as the first payment is received** suits most hosts.

![The product's Module Settings tab](img/product-module-settings.png)

> **No plan, no service.** A product without a plan cannot be provisioned: *Create* is refused with a message, and its invoices are left at the product price, without usage detail or EAS/MAPI lines. Every refusal is written to the activity log.

### Pricing tab

Choose **Recurring** and set the **monthly** price:

- for a **usage-based** plan, enter the price of **one disk tranche** (for example $6.00 per 10 GB), **not** the total you expect to bill. The invoice multiplies it by the number of tranches used;
- for a **flat** plan, enter the price of the offer.

![The product's Pricing tab](img/product-pricing.png)

The EAS and MAPI prices are not entered here: they come from the plan. Click **Save Changes**.

## 10. Check the cron

Usage-based billing relies on the **WHMCS system cron** (*Configuration → System Settings → Automation Settings* shows the exact command). Each day, the cron:

- asks SmarterMail for each domain's real disk usage and stores it on the service;
- checks your licence and whether an update is available.

Without the cron, the stored usage never changes and invoices bill stale values. See [Administration → The daily cron](admin.md#the-daily-cron).

## 11. Test

1. Place a test order for the product, or add an order from the admin (*Orders → Add New Order*), for a test domain.
2. On the service page (*Clients → the client → Products/Services*), click **Create** under **Module Commands** if the account was not created automatically. The message *Service Created Successfully* confirms it, and the domain now exists in SmarterMail.
3. Use **Login as Owner** on the client profile, open the service, and check that the dashboard, the email account list and the DNS guide appear.
4. Create a mailbox from the client area and sign in to webmail with **Open webmail**.

If *Create* fails, see [Troubleshooting](troubleshooting.md#create-fails).

When everything works, uncheck **Hidden** on the product so customers can order it.

## 12. Updates

When a new version is published, the **Licence** tab shows it: the badge changes to **Update X available**, and an **Update** button appears in the *Licence status* card. The check runs once a day with the cron; click ⟳ (*Check for updates now*) next to *Updates* to check right away.

![A new version is available](img/licence-update-available.png)

### One-click update

1. As a precaution, **back up your WHMCS database**. The update does not change the database; it only replaces the module's files.
2. Click **Update**.
3. In the dialog, tick **I have backed up the WHMCS database.** and click **Update**.
4. Keep the page open. When the update is done, the page reloads and shows *Update complete: version X is installed and active*.

![Confirming the update](img/licence-update-confirm.png)

What the module does during the update:

- it downloads the archive through a personal, short-lived link;
- it verifies the archive's **signature**: only an archive built and signed by the publisher is accepted, and any modified, added or missing file is refused;
- it checks every file **before** writing anything, then keeps a **copy of the current files** in the server's temporary directory (only the latest copy is kept, shown under *Last update*);
- it replaces the files. If anything goes wrong, the original files are put back: the module is never left half-updated.

If the button is replaced by a message such as *Automatic update unavailable: the PHP "zip" extension is missing*, use the manual method.

> The download authorisation is tied to the WHMCS server's public IP address. If your server reaches the Internet through several IP addresses (load balancer, proxy), use the manual method.

### Manual update

1. Download the new archive from your Astral360 client area ([step 3](#3-download-the-module)).
2. Copy its `modules` folder over the existing one, at the root of your WHMCS.
3. Reload the **Licence** tab: the installed version has changed.

Either way, your plans, settings, services and invoices are untouched.

> **Customised templates?** The client-area templates (`modules/servers/smartermail/templates/`) and language files (`modules/servers/smartermail/lang/`) are delivered unencoded so you can adapt them. An update replaces them: keep a copy of your changes and re-apply them after updating.

> If the badge reads **Out of support · updates until …**, a newer version exists but was released after the end of your update window. Renew to get it. Your installation keeps working with no limitation.

### Upgrading from version 1.x

Version 2.0 made the plan mandatory: the 23 individual product settings of version 1.x are gone, and the plan is now the product's only setting.

- The module moves each product's plan to the new setting automatically, the first time the addon page is opened after the update (or at the next daily cron).
- A product that had **no plan** in 1.x must be given one before its next order or invoice.
- Before updating, check two plan fields that version 1.x ignored and that now apply: **Delete the mail data on termination** and **Number of domain aliases**.
- Going back to 1.x is not supported once products have been saved in 2.x: restore your database backup instead.

### Moving to another WHMCS server

1. Copy the module to the new WHMCS (the plans and settings travel with your database).
2. In your Astral360 client area, click **Réinitialiser le lien serveur** (*Reset the server binding*).
3. Enter your key in the new installation's **Licence** tab.
