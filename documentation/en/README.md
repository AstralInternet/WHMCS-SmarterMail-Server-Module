---
title: SmarterMail Email Hosting for WHMCS — Documentation
description: Sell and automate SmarterMail email hosting from WHMCS — reusable plans, usage-based billing, ActiveSync/MAPI add-ons, customer self-service and DNS deliverability checks. Version 2.0.1.
---

# SmarterMail Email Hosting for WHMCS

> A WHMCS **provisioning module** by [Astral360](https://astral360.com/whmcs-smartermail/) that turns a SmarterMail server into a fully automated email hosting product. **Current version: 2.0.1.**

Your customers order email hosting in WHMCS, the domain is created on SmarterMail, and from then on they manage their own mailboxes, aliases, redirects and DNS from the WHMCS client area. Each month, the invoice follows real disk usage and the ActiveSync/MAPI add-ons actually in use. You do no manual work in SmarterMail.

![The customer's dashboard in the WHMCS client area](img/client-dashboard.png)

[**Buy a licence**](https://clients.astralinternet.com/store/module-de-licence/whmcs-smartermail-module) · [Installation guide](installation.md) · [Plans and examples](configuration.md)

## Features

| | |
|---|---|
| **Automatic provisioning** | *Create*, *Suspend*, *Unsuspend*, *Terminate* and *Change Package* drive the SmarterMail domain in step with WHMCS: orders, overdue invoices, upgrades and cancellations. |
| **Reusable plans** | Each product points to a **plan**, built in a dedicated addon: billing type, limits, protocols and their prices, DNS checks and termination behaviour. Change a plan once, and every product that uses it follows. |
| **Usage-based or flat billing** | Bill by **tranche of disk space** actually used (e.g. $6 per started 10 GB), or at a flat price with a hard storage limit. |
| **ActiveSync (EAS) and MAPI/Exchange add-ons** | Billed **per mailbox**, with a discounted combined rate and an optional trial threshold, so a brief test is never charged. |
| **Customer self-service** | Mailboxes (password, quota, aliases, forwarding, auto-responder, EAS/MAPI), redirects, domain aliases and one-click **webmail** access, all from the client area. |
| **Deliverability guide** | Live checks of **SPF, DKIM, Autodiscover and DMARC**, records ready to copy, step-by-step instructions for cPanel, Plesk or any DNS provider, and a DMARC builder. |
| **Bilingual client area** | French or English, following each customer's language. The administration is in English. |
| **One-click updates** | From WHMCS, with signature verification and automatic rollback on error. |

## How it works

```
 WHMCS order ──► module ──► SmarterMail REST API ──► domain + hidden domain administrator
      │                                                   │
      │   daily cron: real disk usage ◄───────────────────┘
      ▼
 invoice = product price × disk tranches  +  EAS / MAPI per mailbox
```

1. **You** create a [plan](configuration.md) in *Addons → SmarterMail — Plans*, then a WHMCS product that uses it.
2. **On order**, *Create* adds the domain to SmarterMail with a hidden domain-administrator account that the module uses for everything that follows.
3. **The customer** manages the domain from the client area: see [Client area](client-area.md).
4. **Each day**, the WHMCS cron records the domain's disk usage. **On each invoice**, the module recalculates the hosting line and adds one line per mailbox that uses EAS or MAPI: see [Billing model](billing.md).

## Requirements at a glance

| Component | Requirement |
|---|---|
| WHMCS | 8.0 or later (developed and tested on WHMCS 9.0) |
| PHP | 8.1 to 8.5, with the **ionCube Loader** (the module is encoded) |
| SmarterMail | 16 or later, on Windows or Linux, REST API enabled, a system administrator account |
| ActiveSync / MAPI | Only if your SmarterMail licence includes them |
| Network | The WHMCS server reaches your SmarterMail server (port 443 or 9998) and, for licence checks and updates, `activation.astral360.com` and `whmcs-smartermail.cdn.astral360.com` over HTTPS |

Full details: [Installation → Requirements](installation.md#1-requirements).

## Documentation

| Page | What you will find |
|---|---|
| [Installation](installation.md) | Buying, downloading, installing, activating the licence, connecting the server, creating the product, the cron, the first test, updates |
| [Plans and global settings](configuration.md) | Every plan field and what it implies, the global settings, and **ready-to-use plan examples** |
| [Billing model](billing.md) | How each invoice is calculated, with worked examples |
| [Client area](client-area.md) | Everything your customers can do, screen by screen |
| [Administration and automation](admin.md) | The service lifecycle, the module commands, the cron and the logs |
| [Troubleshooting and FAQ](troubleshooting.md) | Common errors and how to fix them |

## Quick start

1. [Buy a licence](https://clients.astralinternet.com/store/module-de-licence/whmcs-smartermail-module) and download the module from your [client area](https://clients.astralinternet.com/).
2. Copy the `modules` folder into the root of your WHMCS, then activate the **SmarterMail — Plans** addon.
3. Enter your `SMWM-…` key in the addon's **Licence** tab.
4. Add your SmarterMail server in *Configuration → System Settings → Servers*.
5. Create a plan in *Addons → SmarterMail — Plans*.
6. Create a product, choose the **SmarterMail (Email Hosting)** module and your plan, then set the price.
7. Place a test order and open the service in the client area.

Each step is detailed in the [installation guide](installation.md).

## Support

Questions, bug reports or feature requests: open a ticket from your [Astral360 client area](https://clients.astralinternet.com/). Please mention your module version (shown in the **Licence** tab) and, for errors, the matching lines from *Utilities → Logs → Activity Log*.
