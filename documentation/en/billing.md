---
title: Billing model
description: How the SmarterMail invoice is calculated in WHMCS — disk tranches, ActiveSync and MAPI per mailbox, the combined rate and the billing threshold — with worked examples.
---

# Billing model

Each time WHMCS creates an invoice that contains a SmarterMail service, the module recalculates that service's lines so the invoice reflects **actual usage** at that moment. Two things can be billed:

1. **storage**: the hosting line, adjusted to the disk space used (usage-based plans) or left at the product price (flat plans);
2. **protocols**: one line per protocol type, for the mailboxes that use ActiveSync (EAS) and/or MAPI/Exchange.

Everything is driven by the product's [plan](configuration.md). The module never writes to WHMCS invoice tables directly: it goes through WHMCS's own invoice API, so totals, taxes and credits stay consistent.

## Storage

### Usage-based plans

- Every day, the WHMCS cron asks SmarterMail for the domain's real disk usage and stores it on the service (see [The daily cron](admin.md#the-daily-cron)).
- On the invoice, the module divides that usage by the plan's **Billing tranche (GB)** and rounds **up**. A service always pays at least one tranche.
- If the plan has a **Maximum disk space**, the number of tranches is capped at the tranches it contains.
- The hosting line's amount becomes **tranches × the product's monthly price**, and a usage summary is added under its description.

**Example.** Product price $6.00, tranche 10 GB, maximum 100 GB.

| Disk used | Tranches billed | Hosting line |
|---|---|---|
| 0.4 GB | 1 | $6.00 |
| 10.0 GB | 1 | $6.00 |
| 21.0 GB | 3 | $18.00 |
| 99.9 GB | 10 | $60.00 |
| 100 GB and more | 10 (cap) | $60.00, and SmarterMail refuses new mail |

On the invoice:

```
Email Hosting — Business - example.com (12/10/2026 - 01/09/2027)
» 21.00 GB used · 3 Tier(s) of 10 GB × $6.00                       $18.00
```

### Flat plans

The hosting line keeps the product's price. The plan's maximum disk space is applied in SmarterMail as a hard limit, so the bill never depends on usage.

> **Set the product price to one tranche.** For a usage-based plan, the *Pricing* tab holds the price of **one** tranche, not the amount you expect to bill. The first invoice of a new order is usually one tranche, since a new domain uses almost no space.

## ActiveSync (EAS) and MAPI/Exchange

For each mailbox, the module knows whether EAS, MAPI or both are enabled. It adds **one line per protocol type**, listing the mailboxes concerned:

| Mailbox has | Billed on the line | At the plan's price |
|---|---|---|
| EAS only | `ActiveSync (EAS):` | *EAS price* |
| MAPI only | `MAPI/Exchange:` | *MAPI price* |
| EAS **and** MAPI | `EAS + MAPI/Exchange:` | *Combined EAS+MAPI*, which **replaces** the two separate prices |

- A line's amount is the number of mailboxes listed × the price.
- If a protocol's price is `0`, it is not billed (it can still be offered for free).
- If the combined price is `0`, a mailbox with both protocols appears on the EAS line **and** on the MAPI line.

**Example.** EAS $2.00, MAPI $3.00, combined $4.50; `alex@` has EAS and MAPI, `sales@` and `support@` have EAS only.

```
EAS + MAPI/Exchange:
- alex@example.com                                                  $4.50
ActiveSync (EAS):
- sales@example.com
- support@example.com                                               $4.00
```

The combined rate is a discount, not a sum: alex@ costs $4.50, not $2.00 + $3.00.

## The billing threshold

The plan's **Billing threshold (days)** avoids charging customers who only try a protocol.

### Threshold of 1 day or more

From the moment a customer enables EAS or MAPI in the client area, the module records how long it stays enabled during the billing period.

- A protocol is billed once it has been enabled for at least the threshold, **cumulatively**: 12 hours + 12 hours = 1 day.
- It is billed **once per period**, however many times it is switched on and off.
- A mailbox that crossed the threshold and was then **deleted** or had the protocol turned off is **still billed** on the next invoice, with the date it was disabled: `- bob@example.com (Disabled on 15-Jan-27)`. Deleting a mailbox before the invoice does not avoid the charge.
- Until the threshold is reached, the customer sees **Grace period in progress** in their billing detail.

### Threshold of 0

The invoice bills exactly the protocols that are enabled **at the moment it is created**, with no minimum duration.

### Protocols enabled outside the client area

A protocol you enabled yourself, directly in SmarterMail, is billed according to its state at the moment the invoice is created, then tracked like the others from then on. For mailboxes that already had EAS or MAPI before you installed the module, use **Sync MAPI/EAS** on the service so their usage is tracked from the start of the current period (see [Administration](admin.md#module-commands)).

## What customers see before the invoice

The client area shows an **estimate** calculated exactly like the invoice: storage tranches, each protocol, and the total. The ⓘ button next to *Amount* opens the detail, period by period:

![Billing detail in the client area](img/client-billing-detail.png)

The storage estimate and the invoice share the same calculation, so they agree for the same disk usage. The final amount depends on the usage recorded on the day the invoice is created.

## Special cases

| Situation | What happens |
|---|---|
| **The product has no plan** | The invoice keeps the product price, with no usage detail and no protocol lines. A line is written to the activity log. |
| **An invoice is cancelled** | The EAS/MAPI usage it billed becomes billable again and is picked up by the service's next invoice. |
| **SmarterMail is unreachable when the invoice is created** | Protocols tracked by the threshold are still billed from the module's records; storage uses the last usage recorded by the cron. |
| **The cron has not run for days** | The storage line uses the last recorded usage. Make sure the WHMCS cron runs daily. |
| **Taxes** | Protocol lines take the taxable status of the service's hosting line. |
| **Upgrade or downgrade** | The new product's plan applies from the next invoice; WHMCS handles the prorated upgrade invoice as usual. |

## Checking an invoice

To understand an amount, compare:

1. the **disk usage** recorded on the service (admin service page, *Metric Statistics*, or the customer's dashboard);
2. the plan's **tranche size**, **maximum disk space** and **prices**;
3. the protocols enabled on each mailbox (the customer's email account list shows EAS and MAPI badges).

The module writes its notable actions and every error to *Utilities → Logs → Activity Log*, prefixed with `SmarterMail`.
