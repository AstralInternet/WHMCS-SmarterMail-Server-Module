---
title: Plans and global settings
description: How to build SmarterMail plans in WHMCS — every field and what it implies for billing, customers and deliverability — the global settings, and ready-to-use plan examples.
---

# Plans and global settings

A SmarterMail product in WHMCS has **a single module setting: its plan**. Everything that defines the offer lives in the plan: how it is billed, the disk and mailbox limits, which protocols customers may enable and at what price, which DNS records the client area checks, and what happens on termination.

Plans are managed in **Addons → SmarterMail — Plans**. Several products can share the same plan: change the plan once and every product that uses it follows, for new and existing services alike.

This page covers:

- [Managing plans](#managing-plans)
- the four sections of a plan: [Quota and limits](#quota-and-limits), [MAPI and EAS protocols](#mapi-and-eas-protocols), [DNS](#dns), [Server](#server)
- the [Global settings](#global-settings), shared by all plans
- [Plan examples](#plan-examples), ready to copy

> **All administration screens are in English.** The client area is shown in French or English, following each customer's language.

## Managing plans

The **Plans** tab lists your plans with their billing type, maximum disk space, maximum mailbox size and the number of products that use each one.

![The list of plans](img/plans-list.png)

- **Create a plan** opens an empty plan. Give it a name your team will recognise (customers never see it), fill in the sections, and click **Create the plan**.
- **Edit** opens an existing plan. Changes apply immediately to every product that uses it. Disk limits, the mailbox cap and the outbound IP are pushed to SmarterMail the next time a service is created or changes product; billing settings apply from the next invoice.
- The **delete** button is disabled while a product still uses the plan: choose another plan on those products first. A product without a plan can no longer be provisioned or billed.
- **Expand all / Collapse all** opens or closes the four sections of the editor at once.

## Quota and limits

The first section defines **what is billed** and **how far customers can go**.

![Plan editor — Quota and limits](img/plan-editor-quota.png)

| Field | Default | What it does, and what it implies |
|---|---|---|
| **Plan name** | — | Internal name, shown in the plan list and in the product's *Plan* menu. |
| **Billing type** | Usage-based | **Usage-based**: the product's monthly price is charged **once per started tranche** of disk space used, up to the maximum disk space. **Flat**: the product's price, unchanged, whatever the usage. In both cases the maximum disk space is applied in SmarterMail. See [Billing model](billing.md). |
| **Billing tranche (GB)** | `10` | *Usage-based only.* The size of one billing increment. With `10` and a product price of $6.00, a domain using 21 GB pays 3 tranches, $18.00. Smaller tranches follow usage more closely; larger ones give customers more predictable invoices. |
| **Maximum disk space (GB)** | `0` | `0` = unlimited. Otherwise, applied in SmarterMail as the domain's size limit, so SmarterMail refuses new mail beyond it. In usage-based mode, it also **caps the invoice**: a customer is never billed beyond the tranches it contains. |
| **Max disk space per mailbox (GB)** | `0` | `0` = unlimited. The largest size a customer can give one mailbox. A mailbox requested as "unlimited" in the client area gets this size. |
| **Number of email accounts** | `0` | `0` = unlimited. The number of mailboxes the domain may hold, enforced when the customer creates one. Use it to build tiered offers (5, 10, 25 mailboxes…). |
| **Number of domain aliases** | `0` | `0` = the feature is **hidden** from the client area. Otherwise, how many [domain aliases](client-area.md#domain-aliases) the customer may add (another domain name delivering into the same mailboxes, e.g. `example.ca` → `example.com`). The limit is enforced by the server, not just the page. |

> The **price** itself is not in the plan: it is the product's monthly price, on the product's *Pricing* tab. For a usage-based plan, enter the price of **one tranche**.

## MAPI and EAS protocols

This section decides whether customers can turn on **ActiveSync (EAS)**, used by phones and tablets to synchronise mail, calendar and contacts, and **MAPI/Exchange**, used by Outlook in Exchange mode. It also sets what each one costs.

![Plan editor — MAPI and EAS protocols](img/plan-editor-protocols.png)

| Field | Default | What it does, and what it implies |
|---|---|---|
| **Offer ActiveSync (EAS) to clients** | ticked | Ticked: the EAS checkbox appears when a customer creates or edits a mailbox. Unticked: hidden; only you can enable EAS, directly in SmarterMail. |
| **Offer MAPI/Exchange to clients** | ticked | Same, for MAPI. |
| **EAS price / mailbox / month** | `0.00` | Added to the invoice for each mailbox with EAS enabled. `0` = EAS is free. |
| **MAPI price / mailbox / month** | `0.00` | Added for each mailbox with MAPI enabled. `0` = MAPI is free. |
| **Combined EAS+MAPI / month** | `0.00` | A discounted rate for a mailbox that has **both**. It **replaces** the two separate prices. `0` = the two prices are added up. |
| **Billing threshold (days)** | `0` | How long a protocol must have been enabled during the billing period before it is billed. `0` = bill what is enabled at the moment the invoice is created. |

**Offering and pricing are independent.** The *Offer* boxes control what customers **see**; the prices control what is **billed**. For example:

- offered, price `0`: a free feature customers turn on themselves;
- offered, price set: a paid add-on in self-service, the most common setup;
- not offered, price set: a paid add-on that you enable on request, directly in SmarterMail. It is billed all the same.

**What the billing threshold implies.** Read this before setting it above `0`:

- **Time is cumulative.** Enabled 12 hours, disabled, then enabled again for 12 hours = 1 day: billable with a threshold of `1`. A short trial below the threshold is not billed.
- **Billed once per period**, however many times the customer turns the protocol on and off.
- **Deleting the mailbox does not avoid the charge.** A mailbox that crossed the threshold, then was deleted, still appears on the next invoice with its dates of use.
- Customers see the rule in the mailbox form ("*If deactivated within 1 day(s), no charge applies*") and a **Grace period in progress** label in their billing detail until the threshold is reached.

> This section disappears from the editor, and EAS/MAPI disappear from the client area, when the [global setting](#global-settings) *The SmarterMail server offers EAS / MAPI* is unticked. The prices you entered are kept.

## DNS

The client area checks each customer's DNS records and shows a green or red status for **SPF, DKIM, Autodiscover and DMARC**, with the exact records to add. This section tells it what to expect.

![Plan editor — DNS](img/plan-editor-dns.png)

### SPF

| Field | Default | What it does |
|---|---|---|
| **Primary SPF mechanism** | *(empty)* | The mechanism customers must add to their SPF record, e.g. `include:spf.mail.example.net` or `ip4:203.0.113.25`. It is the one shown and recommended in the client area. |
| **Secondary SPF mechanisms** | *(empty)* | Other mechanisms also **accepted as valid**, separated by commas. They are never shown to customers. |

SPF is valid when the domain's record contains the primary mechanism **or** any secondary one. Use secondary mechanisms during a **migration** or with **several outbound servers**, so customers who still have the old value are not flagged as broken.

### Autodiscover

Autodiscover lets Outlook, Apple Mail and phones configure themselves from the email address alone. The client area checks two records: a **CNAME** (or A) on `autodiscover.<domain>` and an **SRV** record `_autodiscover._tcp.<domain>` on port 443.

| Field | Default | What it does |
|---|---|---|
| **Autodiscover host** | *(empty)* | The expected target of `autodiscover.<domain>`. Empty = the **Hostname** of the WHMCS server entry. |
| **Autodiscover SRV target** | *(empty)* | The expected target of the SRV record (port 443). Empty = the same Hostname. |

### DMARC

| Field | Default | What it does |
|---|---|---|
| **Check / suggest DMARC** | ticked | Shows the DMARC card and checks the `_dmarc.<domain>` record. Untick it for products where DMARC is out of scope: a missing record then no longer shows as a problem. |
| **Suggested DMARC policy** | `none` | The policy pre-selected in the customer's DMARC builder. `none` = monitor only (the safe start), `quarantine` = suspicious mail goes to spam, `reject` = suspicious mail is refused. |

### DKIM

DKIM has no plan setting. The module tries to enable DKIM signing when the domain is created, and each customer can turn it on or off from the client area, which then displays the record to publish. See [Client area → DNS records](client-area.md#dns-records).

## Server

How the domain is created on SmarterMail, and what happens on termination.

![Plan editor — Server](img/plan-editor-server.png)

| Field | Default | What it does, and what it implies |
|---|---|---|
| **Domains path** | `C:\SmarterMail\Domains\` | Where the domain's files are stored on the SmarterMail server. The domain name is appended (`…\Domains\example.com`). It must be a valid path **on that server**, otherwise *Create* fails. On a **Linux** SmarterMail server, enter a path starting with `/`, usually `/var/lib/smartermail/domains/` (the domain then goes to `…/domains/example.com`). |
| **Outbound IP** | `default` | The IP address used to send this domain's mail. `default` = the server's default address. Enter a specific IP when you sell **dedicated sending IPs** (remember to include it in the SPF mechanism). |
| **Delete the mail data on termination** | ticked | On *Terminate*: ticked, the domain **and all its mail** are deleted from SmarterMail; unticked, the domain is removed but its **files stay on disk**, for your own archiving or a grace period. Those files keep using disk space until you delete them. |

## Global settings

The **Global settings** tab holds the settings shared by every plan.

![Global settings](img/global-settings.png)

### The SmarterMail server offers EAS / MAPI

Untick it if your SmarterMail licence does not include ActiveSync or MAPI. The EAS/MAPI section then disappears from the plan editor and from the client area everywhere. Plan prices are kept, in case you enable it again later.

### Password policy (all mailboxes)

The rules applied whenever a customer creates a mailbox or changes its password, for **all plans**: **Minimum length** and whether an **uppercase letter**, a **lowercase letter**, a **digit** or a **special character** is required. The client area shows these rules live, and also refuses a password that contains the address's user name or the domain name.

> **Keep it identical to SmarterMail's.** SmarterMail applies its own password requirements, set by the system administrator in SmarterMail. If the two differ, a password accepted by the client area can be refused by SmarterMail, or the reverse.

### Name servers (pre-selects the DNS guide tab)

The client area's [DNS guide](client-area.md#dns-guide) has a tab for **cPanel**, **Plesk**, your **own DNS manager** (*Client Area*) and **any other provider**. When a customer opens it, the module looks at the domain's NS records and opens the matching tab. List here, one per line, the name servers of each of your platforms.

These lists only choose which tab opens first; they have no other effect. Clear a list to return to the default values, and replace the defaults with your own name servers.

## Plan examples

The examples below cover the most common offers. Build them in **Addons → SmarterMail — Plans**, then link each one to a product. The invoice amounts are calculated as described in [Billing model](billing.md).

### Example 1: business email, billed on usage

A domain pays for the storage it uses, with protocols as paid options.

| Section | Field | Value |
|---|---|---|
| Quota and limits | Billing type | Usage-based |
| | Billing tranche (GB) | `10` |
| | Maximum disk space (GB) | `100` |
| | Max disk space per mailbox (GB) | `25` |
| | Number of email accounts | `0` (unlimited) |
| | Number of domain aliases | `2` |
| MAPI and EAS | Offer EAS / Offer MAPI | ticked / ticked |
| | EAS / MAPI / Combined | `2.00` / `3.00` / `4.50` |
| | Billing threshold (days) | `1` |
| DNS | Primary SPF mechanism | `include:spf.mail.example.net` |
| | Check / suggest DMARC | ticked, policy `none` |
| Product | Monthly price | **$6.00** (one 10 GB tranche) |

A customer using **21 GB** with three mailboxes (one with EAS and MAPI, one with EAS only, one without) receives:

| Invoice line | Amount |
|---|---|
| Email hosting: 21.00 GB used · 3 tranches of 10 GB × $6.00 | $18.00 |
| EAS + MAPI/Exchange: 1 mailbox × $4.50 | $4.50 |
| ActiveSync (EAS): 1 mailbox × $2.00 | $2.00 |
| **Total** | **$24.50** |

The storage line never exceeds 10 tranches ($60.00), because the domain cannot store more than 100 GB.

### Example 2: starter plan at a flat price

A simple, predictable offer for small businesses, with no paid options.

| Section | Field | Value |
|---|---|---|
| Quota and limits | Billing type | Flat |
| | Maximum disk space (GB) | `10` |
| | Max disk space per mailbox (GB) | `2` |
| | Number of email accounts | `5` |
| | Number of domain aliases | `0` (feature hidden) |
| MAPI and EAS | Offer EAS / Offer MAPI | unticked / unticked |
| | Prices | `0.00` |
| Product | Monthly price | **$4.99** |

Every invoice is $4.99. SmarterMail refuses new mail once the domain reaches 10 GB, and the client area refuses a sixth mailbox. Customers do not see the EAS and MAPI options.

### Example 3: premium plan, Exchange included

Outlook in Exchange mode and phone sync included in the price, for a higher flat fee.

| Section | Field | Value |
|---|---|---|
| Quota and limits | Billing type | Flat |
| | Maximum disk space (GB) | `50` |
| | Max disk space per mailbox (GB) | `10` |
| | Number of email accounts | `10` |
| | Number of domain aliases | `1` |
| MAPI and EAS | Offer EAS / Offer MAPI | ticked / ticked |
| | EAS / MAPI / Combined | `0.00` / `0.00` / `0.00` |
| DNS | Suggested DMARC policy | `quarantine` |
| Product | Monthly price | **$19.99** |

Customers enable EAS and MAPI on any mailbox themselves, at no extra cost; the invoice stays at $19.99.

### Example 4: MAPI on request

You want to bill Outlook/Exchange, but keep control over who gets it. Start from example 1 and change:

| Field | Value |
|---|---|
| Offer MAPI/Exchange to clients | unticked |
| MAPI price / mailbox / month | `3.00` |

Customers no longer see the MAPI checkbox and must ask you. When you enable MAPI on a mailbox directly in SmarterMail, the next invoice bills it like any other MAPI mailbox. For a mailbox that already had a protocol before you installed the module, use **Sync MAPI/EAS** on the service so that its usage is tracked from the start of the period (see [Administration](admin.md#module-commands)).

### Example 5: moving to a new outbound server

You are replacing `mail-old.example.net` with `mail.example.net`. During the transition, customers who have not updated their SPF record yet should not see a red status.

| Field | Value |
|---|---|
| Primary SPF mechanism | `include:spf.mail.example.net` |
| Secondary SPF mechanisms | `include:spf.mail-old.example.net, ip4:198.51.100.10` |

The client area recommends only the new mechanism, but accepts either one as valid. Empty the secondary field once the migration is finished.

### Usage-based or flat?

| | Usage-based | Flat |
|---|---|---|
| Invoice | Follows real storage, by tranche | Always the same |
| Maximum disk space | Optional; caps both storage and invoice | Usually set: it is what the customer buys |
| Best for | Growing businesses, archival use, large mailboxes | Small packages, resellers who sell a fixed price |
| What to explain to customers | The tranche size and price | The storage limit |

Both types can offer EAS and MAPI at a price, for free, or not at all.
