---
title: Client area
description: What your customers can do from the WHMCS client area — dashboard, DNS checks and guide, mailboxes, aliases, forwarding, auto-responder, redirects, domain aliases and webmail.
---

# Client area

Customers manage their whole email domain from the service page of the WHMCS client area (*Services → their email service*). They never need to sign in to SmarterMail's administration.

The client area is displayed in **French or English**, following the language the customer chose in WHMCS. What appears depends on the product's [plan](configuration.md): protocol options, the domain alias block and the limits all come from it.

> Screenshots on this page come from a demonstration domain, `example.com`, using the plan of [example 1](configuration.md#example-1-business-email-billed-on-usage).

## Dashboard

The top of the page summarises the service.

![The customer's dashboard](img/client-dashboard.png)

**Statistics**

- **GB used**, and the storage price that results from it (for example *1 Tier of 10 GB × $6.00*).
- **Disk quota**: usage against the plan's maximum disk space, with a progress bar.
- The number of **email accounts** and **aliases**.
- For each protocol in use, the number of mailboxes and their monthly cost, then the **total protocols**.

**Service Information**

- Status, start date, billing cycle, next due date and payment method.
- **Amount**: the estimated monthly total, split into storage and protocols. The ⓘ button opens the **billing detail**, line by line, for the current period (see [Billing model](billing.md#what-customers-see-before-the-invoice)).

## DNS records

The DNS card checks the four records that decide whether the customer's mail is delivered and whether their mail apps configure themselves.

![The DNS records card](img/client-dns-card.png)

- The header shows one badge per record: green when it is correct, red when it is missing or wrong. **Refresh** checks again immediately; otherwise, results are kept for a few minutes.
- Each card states the result and what is expected:

| Card | What is checked | Set by |
|---|---|---|
| **SPF** | The domain's SPF record contains the required mechanism (or an accepted secondary one) | The plan's SPF fields |
| **DKIM** | DKIM signing is enabled in SmarterMail and its public key is published | The customer, with the switch on the card |
| **Autodiscover** | `autodiscover.<domain>` (CNAME or A) and `_autodiscover._tcp.<domain>` (SRV, port 443) point to the expected host | The plan's Autodiscover fields (or the server hostname) |
| **DMARC** | A `_dmarc.<domain>` record exists | The plan's DMARC fields |

**View / Configure** opens the details of every record, with copy buttons:

![The DNS records dialog](img/client-dns-records.png)

- **DKIM key**: the record name (`<selector>._domainkey.<domain>`) and the TXT value to publish. Once the record is in the DNS, SmarterMail validates it and starts signing.
- **SPF record**: the complete record to add. If the domain already has an SPF record, the dialog shows it and asks the customer to add the mechanism to it rather than create a second record.
- **Autodiscover**: the CNAME and SRV values, each with its status.
- **DMARC**: the current record and the **DMARC Builder**, which composes a record from a policy (pre-selected from the plan), a subdomain policy, alignment modes and a percentage.

The **DKIM switch** on the DKIM card turns signing on or off for the whole domain, after a confirmation.

## DNS guide

**How to configure your DNS records** opens step-by-step instructions tailored to where the customer's DNS is hosted:

![The DNS guide](img/client-dns-guide.png)

- Tabs for **cPanel**, **Plesk**, your **Client Area** (your own DNS manager) and **Other / Generic** (any registrar or DNS provider).
- The right tab opens by itself, based on the domain's name servers and the lists in [Global settings](configuration.md#name-servers-pre-selects-the-dns-guide-tab).
- Each tab gives the exact values for this domain, ready to copy, and covers the most common trap: never create a second SPF record.

## Email accounts

The list shows every address of the domain.

![The email account list](img/client-mailboxes.png)

- **Search** by address, alias or forwarding, sort by column, and choose how many lines per page.
- For each address: its **aliases**, **forwarding**, **storage** used, and the **EAS** / **MAPI/Exchange** badges.
- The icon tells a **mailbox** apart from a **standalone redirect**.
- **Manage** opens the address.
- **+ Email** creates a mailbox, **Redirect** creates a redirect. *Add an Email Address* is also available in the page's *Actions* menu.

### Creating a mailbox

![Creating a mailbox](img/client-add-mailbox.png)

| Field | What it does |
|---|---|
| **Email Address** | The part before `@`. Letters, digits, dots, hyphens and underscores. |
| **Password** and **Confirm** | Checked live against the [password policy](configuration.md#password-policy-all-mailboxes). The 🔀 button generates a strong password, and the 👁 button shows it. The password cannot contain the user name or the domain name. |
| **Aliases for this Address** | Other names delivering into this mailbox, e.g. `info@` into `alex@`. |
| **Forwarding** | Addresses that receive a copy of incoming mail. *Keep original sender and recipients* preserves the original headers; *Delete after forwarding* keeps no copy in the mailbox. |
| **Storage Limit (MB)** | The mailbox's size. `0` = unlimited, which becomes the plan's maximum mailbox size if the plan sets one. |
| **ActiveSync (EAS)** / **MAPI/Exchange** | Shown only if the plan offers them. The note below states the billing rule and, when both are ticked, the combined price and the saving. |

Creation is refused once the plan's number of email accounts is reached.

### Managing a mailbox

![Managing a mailbox](img/client-edit-mailbox.png)

- **Open webmail** signs the customer in to this mailbox's SmarterMail webmail, in a new tab, without typing a password.
- The **usage bar** shows the space used against the mailbox's limit.
- **Aliases**, **Forwarding** and **Settings** (size, EAS, MAPI) work as when creating the mailbox. Click **Save** to apply.
- **Auto-responder**: enable an out-of-office reply with a subject and message, choose whether to reply only to mail sent directly to the mailbox and which external senders receive it (none, known contacts or everyone, with an optional separate message), and optionally limit it to a date range.
- **Password** changes the mailbox password.
- **Delete** removes the mailbox and its mail, after a confirmation. If it had EAS or MAPI past the billing threshold, they still appear on the next invoice (see [Billing model](billing.md#the-billing-threshold)).

### Redirects

A redirect forwards mail sent to an address, without creating a mailbox. It can deliver to addresses of the domain and to external addresses.

![Creating a redirect](img/client-add-redirect.png)

Enter the **redirect name**, add one or more **destination addresses** (press Enter or **+** after each one), then click **Create Redirect**.

## Domain aliases

Shown only when the plan allows at least one domain alias. A domain alias makes the domain's mailboxes also receive mail sent to another domain name: with the alias `example.ca`, mail to `alex@example.ca` arrives in `alex@example.com`.

![The domain alias block](img/client-domain-aliases.png)

- The counter shows how many aliases are used against the plan's limit; the limit is enforced by the server.
- **+ Domain Alias** asks for the domain name.
- The alias domain's **MX records must already point to your mail server**: SmarterMail refuses the alias otherwise, and the customer sees a message asking them to fix their MX records first.

## What customers cannot do

Customers manage what is **inside** their domain: mailboxes, aliases, redirects and DNS. Creating, suspending or terminating the domain itself, changing the plan's limits or prices, and the server-level settings stay with you (see [Administration](admin.md)).

## Adapting the client area

The client-area templates (`modules/servers/smartermail/templates/*.tpl`, `.css`, `.js`) and language files (`modules/servers/smartermail/lang/english.php`, `french.php`) are delivered **unencoded**: you can adjust wording, colours or layout to match your brand.

> Updates replace these files. Keep a copy of your changes (or a diff) and apply them again after each update.
