---
title: Product configuration
description: A SmarterMail product has one setting, its plan. What each plan field does, and what it implies for billing, customers and deliverability.
---

# Product configuration — the plan

A SmarterMail product has **a single Module Setting: its plan** (Configuration → Products/Services → your product → *Module Settings* → **Plan**). Everything else — rates, disk and mailbox limits, DNS checks, termination — is defined in the **plan**, created in **Addons → SmarterMail — Plans**. Several products can share the same plan.

This page documents each plan field **and its implication** — what choosing a value actually does to billing, to what customers can do, and to deliverability checks. Fields are named by the exact label the plan editor shows.

> **No plan, no service.** A product without a plan cannot be provisioned: *Create* is refused with a message. Its invoices are left at the product price, with no usage detail and no EAS/MAPI lines, and an entry is written to the activity log. A plan used by a product cannot be deleted.

> **Upgrading from 1.x.** Up to 1.x, the product had 23 individual settings and the plan was the 24th. In 2.0 those 23 settings are gone and the plan is the only one. The module moves each product's plan into it automatically the first time the addon page is opened after the update (or at the next daily cron). A product that had no plan must be given one.

---

## Billing

Plan section *Quota and limits*. These fields define *what* is billed; the [Billing model](billing.md) explains *how* the invoice is assembled.

| Field | Default | What it does — and the implication |
|---|---|---|
| **Billing type** | Usage-based | **Usage-based** — the product's recurring price is charged **once per started tranche** of disk usage, capped at the maximum space. **Flat** — the product's price as is; the maximum space is enforced by SmarterMail, which refuses anything beyond. |
| **Billing tranche (GB)** | `10` | *(Usage-based only.)* Size of one disk-usage increment. *Implication:* with `10` and a `$6.00` price, a customer at 21 GB is billed 3 tranches = `$18.00`, shown as *"21.00 GB used of 30 GB billed"*. Smaller tranches = finer granularity but more line jumps. |
| **Maximum disk space (GB)** | `0` | `0` = unlimited. Pushed to SmarterMail as the domain's size limit. *Implication:* in usage-based mode it also caps billing — a customer is never billed beyond it. |

> The recurring **price** lives on the product's *Pricing* tab, not in the plan — the plan only sets the **tranche size, the limits and the add-on rates**.

## Limits

Same section, *Quota and limits*.

| Field | Default | What it does — and the implication |
|---|---|---|
| **Max disk space per mailbox (GB)** | `0` | `0` = unlimited. Caps the size a customer can give a mailbox; an "unlimited" request from the client area becomes this cap. |
| **Number of email accounts** | `0` | `0` = unlimited. Mailbox cap for the domain, enforced when creating mailboxes — lets you build tiered offers (e.g. a "5 mailboxes" product). |
| **Number of domain aliases** | `0` | How many **domain aliases** the customer may add from the client area. A domain alias lets the primary domain's mailboxes also receive mail addressed to **another domain name** (e.g. `client.ca` → `client.com`). *Implication:* `0` **hides the feature entirely**; `N > 0` lets the customer add up to N. The limit is enforced server-side (PHP), so it can't be bypassed from the browser. |

---

## EAS / MAPI protocols

Plan section *MAPI and EAS protocols*. The section is hidden when **Plans → Global settings** says your SmarterMail licence doesn't include ActiveSync/MAPI: the offers are then hidden everywhere, and the prices are kept.

| Field | Default | What it does — and the implication |
|---|---|---|
| **Offer ActiveSync (EAS) to clients** | on | **on** → the EAS checkbox appears when a customer creates/edits a mailbox; **off** → it's hidden and only an admin can enable EAS (via SmarterMail or the WHMCS admin). |
| **Offer MAPI/Exchange to clients** | on | Same, for MAPI. |
| **EAS price / mailbox / month** | `0.00` | Monthly fee added **per mailbox that has EAS enabled** (one invoice line each). `0` = EAS isn't billed. |
| **MAPI price / mailbox / month** | `0.00` | Monthly fee per mailbox with MAPI (Outlook Exchange mode) enabled. `0` = MAPI isn't billed. |
| **Combined EAS+MAPI / month** | `0.00` | Discounted rate when a mailbox has **both** EAS and MAPI. *Implication:* it **replaces** the two separate prices (no stacking). `0` = bill the two separate prices even when combined. |

> **Why offering is separate from price:** you can *offer EAS for free* (offered, price `0`), or *bill EAS without letting customers self-enable it* (not offered, price set, admin enables it manually). The offering toggles control **UI visibility**; the prices control **billing**.

## EAS / MAPI billing threshold

| Field | Default | What it does |
|---|---|---|
| **Billing threshold (days)** | `0` | Minimum **cumulative** days a protocol must have been enabled within the billing period before it is billed for that month. |

**Implications — read before changing:**

- **Cumulative time.** Enabled 12 h + disabled + re-enabled 12 h = 1 day → billable at threshold `1`. Brief trials under the threshold are **not** billed.
- **Idempotent.** A mailbox/protocol is billed **once per period**, even if toggled on/off many times.
- **Deleted mailboxes still bill.** If a mailbox crossed the threshold and is then deleted, it is **still billed** on the next invoice with the active date range (*"Active from DD-MMM to DD-MMM"*) — so a customer can't avoid the charge by enabling, using, then deleting.
- **`0` = live billing.** Bills on the **state at invoice time** (whatever is enabled the moment the invoice is generated).

---

## DNS

Plan section *DNS*. The client-area DNS guide checks the customer's records and shows a green/red status for each.

### SPF

| Field | Default | What it does |
|---|---|---|
| **Primary SPF mechanism** | *(blank)* | The mechanism the customer **should add** (e.g. `include:mail.example.com` or `ip4:1.2.3.4`). This is the one **shown and recommended** in the DNS guide. |
| **Secondary SPF mechanisms** | *(blank)* | Additional mechanisms **accepted as valid**, comma-separated (e.g. `include:old-mail.server.com, ip4:203.0.113.5`). |

SPF is considered **valid** if the **primary OR any secondary** mechanism is found in the customer's DNS. Only the primary is displayed; secondaries are used **for validation only**. Use them during **migrations / multi-server** setups so both old and new sending hosts validate while the customer transitions.

### Autodiscover

The dashboard verifies two records so Outlook / Apple Mail auto-configure: **CNAME/A** `autodiscover.{domain}` and **SRV** `_autodiscover._tcp.{domain}` on port **443**.

| Field | Default | What it does — and the implication |
|---|---|---|
| **Autodiscover host** | *(blank)* | Target expected for `autodiscover.{domain}`. **Blank → the WHMCS server Hostname.** Override only when Autodiscover should point at another name (e.g. a dedicated `mail.example.com`). |
| **Autodiscover SRV target** | *(blank)* | Target expected for the SRV record (port 443 is forced). Blank → the WHMCS server Hostname. |

### DMARC

| Field | Default | What it does — and the implication |
|---|---|---|
| **Check / suggest DMARC** | on | Shows the DMARC mini-card and checks the `_dmarc.{domain}` TXT record. Turn **off** for products where DMARC compliance is out of scope — a missing DMARC then won't flag the customer as having a problem. |
| **Suggested DMARC policy** | `none` | Policy pre-selected in the DMARC generator. **`none`** = observation only (safest to start); **`quarantine`** = suspicious mail goes to spam; **`reject`** = blocked outright. |

---

## Server

Plan section *Server* — how the domain is created on SmarterMail.

| Field | Default | What it does — and the implication |
|---|---|---|
| **Domains path** | `C:\SmarterMail\Domains\` | Where the domain's files live on the Windows server. The domain name is appended (`…\Domains\client.com\`). *Implication:* must be a valid path on **that** server; a wrong path makes *Create* fail. |
| **Outbound IP** | `default` | The IP used to send this domain's outbound mail. Keep `default` for the server's default IP; set a specific IP when you sell **dedicated sending IPs** (affects SPF/reputation). |

## Termination

Same section, *Server*.

| Field | Default | What it does — and the implication |
|---|---|---|
| **Delete the mail data on termination** | on | On *Terminate*: **on** removes the domain **and all its mail/data** from SmarterMail; **off** removes the domain but **leaves the files on disk**. *Implication:* turn it off when you do your own archival or want a grace window before manual deletion — but those files keep using disk until you remove them. A product without a plan always keeps the files. |

---

## Password policy

Not per plan: one policy for the whole server, in **Plans → Global settings → Password policy (all mailboxes)** — *Minimum length*, *Require an uppercase letter*, *Require a lowercase letter*, *Require a digit*, *Require a special character*. The client area shows these rules and enforces them when a mailbox password is set or changed.

> **Keep it in sync with SmarterMail.** SmarterMail enforces its **own** password rules (Admin → Configuration → Password Requirements). If the two differ, customers will pass the client-area check and then be rejected by SmarterMail (or vice-versa). Use the **same values** on both sides.
