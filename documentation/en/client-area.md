---
title: Client area
description: What the customer can do from WHMCS — manage mailboxes, aliases and domain aliases, and follow the live DNS deliverability guide.
---

# Client area

From the service page in the WHMCS client area, the customer self-manages everything about their email domain. What appears depends on your [product configuration](configuration.md) (e.g. whether EAS/MAPI checkboxes and the domain-alias block are shown).

## Dashboard

The landing page summarises the domain: mailbox count, disk usage, and a **DNS guide** with a green/red status pill per record. Each check uses the values set in the product's plan (*DNS* section).

| Check | What's verified | Driven by |
|---|---|---|
| **MX** | The domain's MX points at the mail host | the server hostname |
| **SPF** | Primary **or** any secondary SPF mechanism is present | *Primary* + *Secondary SPF mechanisms* |
| **Autodiscover** | `autodiscover.{domain}` (CNAME/A) and `_autodiscover._tcp` (SRV :443) | *Autodiscover host* + *SRV target* (fallback: server hostname) |
| **DMARC** | `_dmarc.{domain}` TXT exists (only when enabled) | *Check / suggest DMARC* |

Each card shows the **exact record to copy** and a generator where relevant (notably the **DMARC generator**, pre-filled with the plan's suggested policy).

## Mailboxes

The mailbox manager lists every address with its EAS/MAPI status. Customers can:

- **Create** an address — password (with a generator), display name, disk quota, optional forwarding, and — if you offer them — the **EAS** and **MAPI** checkboxes. The plan's *Number of email accounts* cap is enforced here.
- **Edit** an address — change the password, display name, disk quota, and toggle EAS/MAPI (when offered).
- **Delete** an address.

> Password fields show the password policy set in *Global settings*, and the module enforces it when the password is saved. SmarterMail also applies its own policy, so keep the two in sync (see [Product configuration → Password policy](configuration.md#password-policy)).

## Aliases

An alias forwards mail for one address to one or more destinations. Customers can:

- **View** all aliases and their destinations.
- **Create** an alias — multiple destinations, with send / GAL / internal options.
- **Edit** / **Delete** an alias.

## Domain aliases

Shown **only when the plan's *Number of domain aliases* is greater than 0.** A domain alias lets the primary domain's mailboxes also receive mail addressed to another domain (e.g. `client.ca` delivered into `client.com`). The customer can add up to the configured maximum; the limit is enforced server-side.

## What customers can't do

Provisioning-level actions (creating/suspending/terminating the **domain** itself) are admin-only — see [Admin & automation](admin.md). Customers manage **inside** their domain (mailboxes, aliases, DNS), not the domain's lifecycle.
