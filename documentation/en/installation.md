---
title: Installation
description: Get the module, install it, activate your licence, add the SmarterMail server in WHMCS, create the product, and schedule the usage cron.
---

# Installation

## 1. Requirements

- **WHMCS 8.0+**, **PHP 8.1 to 8.5**, with the **ionCube Loader** — the module ships encoded.
- A **SmarterMail 16+** server (Windows) with its **REST API v1** enabled.
- A SmarterMail **system administrator** (sysadmin) account — the module authenticates with it to create and manage domains.
- Your **activation key** `SMWM-…`, received with your purchase.

> **Check the ionCube Loader first.** It is the most common cause of failure, and its error message points nowhere useful. In WHMCS: **Utilities → System → PHP Info**, search for "ionCube". If it is missing, or its build does not match your PHP version, the module's files will not load and WHMCS will show an unrelated-looking error. Loaders are provided by ionCube: <https://www.ioncube.com/loaders.php>

## 2. Get the module

Sign in to **your client area at your provider**, open the service for the module, and click **« Télécharger le module »** *(the client-area buttons are labelled in French)*.

You get an archive named `smartermail-<version>-php<target>.zip`.

> The download link is **personal and valid for two minutes**: it is tied to the IP address you click from. Copying it elsewhere or saving it achieves nothing — just come back and click again.
>
> Downloads are only available **while your update window is open**. After it ends, the module you already installed keeps working with no limitation whatsoever, but you can no longer obtain an archive — including for a reinstall. Renewing restores access immediately.

## 3. Install the files

Unzip the archive **at the root of your WHMCS**. The paths inside are already correct:

```
modules/servers/smartermail/          the provisioning module
modules/addons/smartermail_billing/   the plan manager (and the Licence tab)
README.md                             link to this documentation
```

Then activate the addon: **Configuration → System Settings → Addon Modules** → activate **"SmarterMail — Plans"**, and tick the administrator roles that should have access.

> **The addon is not optional.** It carries the **Licence** tab where your key is entered. Without it the module runs, but cannot be activated — so it will never receive updates.

No database changes are required: the module's tables are created automatically on first use.

## 4. Activate your licence

Open **Addons → SmarterMail — Plans → Licence tab**, paste your `SMWM-…` key and click **Activate**.

The badge at the top of the page should switch to **"Active · updates until …"**.

| Message | What it means |
|---|---|
| **Unknown key** | a typing mistake — paste it rather than type it |
| **This key is still bound to another server** | a key is only active on **one installation at a time**. Use **« Réinitialiser le lien serveur »** in your client area, then try again |
| **Key suspended / revoked** | contact your provider |

Until the module is activated, **it works normally**: activation only governs access to updates.

## 5. Add the SmarterMail server in WHMCS

In WHMCS, go to **Configuration → System Settings → Servers** and **Add New Server**:

| Field | Value |
|---|---|
| **Name** | A label for this SmarterMail server |
| **Hostname** | Your SmarterMail server address, e.g. `mail.yourserver.com` |
| **Module** | `SmarterMail (Email Hosting)` |
| **Port** | `443` (HTTPS) or `9998` (SmarterMail's HTTP default) |
| **Secure** | Enabled if you use HTTPS |
| **Username** | The SmarterMail **sysadmin** account |
| **Password** | That sysadmin account's password |

The **Hostname** set here also serves as the default used by the client-area DNS guide for Autodiscover when you leave those plan fields empty — see [Product configuration → Autodiscover](configuration.md#autodiscover).

> The sysadmin account must not be subject to **two-factor authentication** or a **forced password change**: SmarterMail then issues a step token, which is rejected on every operation, and the module can do nothing at all. Also make sure its password satisfies the server's password policy.

## 6. Create the product

In **Configuration → System Settings → Products/Services**, create or edit a product:

1. **Module Settings tab** — pick `SmarterMail (Email Hosting)` and the server (or server group) from step 5.
2. **Plan** — the product's only module setting. Create the plan first in **Addons → SmarterMail — Plans** (rates, limits, protocols customers may enable, DNS values…), then select it here. A product without a plan can't be provisioned. **Every plan field and what it implies is documented in [Product configuration](configuration.md).**
3. **Pricing tab** — set the recurring price to your **price per GB tier** (see below).

> The monthly price you set is **not** a flat price — it is multiplied by the number of disk usage tiers the customer consumes. Example: a price of `$6.00` with *GB per billing tier* `= 10` bills a customer using 21 GB at `3 × $6.00 = $18.00`. See [Billing model](billing.md).

## 7. Schedule the usage cron

Usage-based billing relies on WHMCS calling the module's `UsageUpdate` function, which queries the SmarterMail API for each domain's real disk usage and writes it to `tblhosting.diskusage`.

- Make sure the **WHMCS system cron** is configured (the documented WHMCS cron).
- **Run it at least daily** so invoices reflect current usage.

Without the cron, `diskusage` stays at its last known value and invoices may bill stale usage.

> The same daily cron also checks your licence and whether an update is available. That check never fails loudly: unreachable server or lapsed licence, the module keeps working exactly as before.

## 8. Verify

- Place a test order (or use *Create* on a pending service). The domain should appear in SmarterMail with a hidden admin account.
- Open the service in the WHMCS client area — you should see the dashboard, the mailbox manager and the DNS guide.

If *Create* fails, the most common causes are: wrong sysadmin credentials, the REST API disabled on SmarterMail, or a firewall blocking the API port.

## 9. Update the module

The badge on the **Licence** tab tells you: **"Update 1.29.0 available"**. The check runs once a day with the cron; to check right away, click the ⟳ icon (*Check for updates now*) on the **Updates** line (from 2.0.1).

### In one click, from WHMCS (from version 1.29.0)

1. As a precaution, **back up your WHMCS database**. The update does not modify the database: it only replaces the module's files.
2. Open **Addons → SmarterMail — Plans → Licence tab** and click **Update**.
3. In the dialog that opens, tick **"I have backed up the WHMCS database."**, then click **Update**.
4. When it is done, the page reloads and confirms the installed version.

The module downloads the archive, verifies its **signature** (only an archive built and signed by the publisher is accepted — from 1.31.0), checks it **before** touching anything, keeps a copy of the current files, then replaces them. On any error, the original files are restored: the module is never left half-updated. The copy of the previous version is shown on the Licence tab (only the most recent one is kept, in the server's temporary directory, to save disk space).

For the button to work, PHP must be able to **write** to `modules/servers/smartermail/` and `modules/addons/smartermail_billing/`, and have the `zip` and `curl` extensions. Otherwise the dialog says so and nothing is changed: use the manual method.

> The download authorisation is bound to the WHMCS server's IP address. If that server reaches the Internet through several IP addresses, use the manual method.

### Manually

1. Download the new archive from your client area (step 2).
2. Unzip it at the root of your WHMCS, **over** the existing installation.
3. Reload the Licence tab: the installed version should have changed.

This is the only way to go from a 1.28.x version to 1.29.0, the first one with the button.

Either way, your settings, plans and services are untouched — only the module's files are replaced.

> If the badge reads **"Out of support"**, a newer version exists but your update window has ended. Renew to reach it. Your current installation keeps working with no limitation.
