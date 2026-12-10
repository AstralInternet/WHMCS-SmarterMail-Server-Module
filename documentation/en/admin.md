---
title: Administration and automation
description: The SmarterMail service lifecycle in WHMCS — create, suspend, unsuspend, terminate, change package — the module commands, the daily cron and the activity log.
---

# Administration and automation

This page covers what happens at the **domain** level: the actions WHMCS runs on SmarterMail through the module. Most run on their own, triggered by orders, overdue invoices, upgrades and cancellations; you can also run any of them by hand from the service page.

## The service page

Open a service from *Clients → the client → Products/Services*. The **Module Commands** row lists the module's actions.

![The service page in the WHMCS admin](img/admin-service.png)

- **Domain**: the customer's email domain, as created in SmarterMail.
- **Username / Password**: the **hidden domain administrator** that the module creates with the domain and uses for everything that follows. Customers never see it and never need it: they sign in to their own mailboxes. Do not change these fields by hand; use *Change Password* if needed.
- **Metric Statistics**: disk space, email addresses, aliases, ActiveSync and MAPI accounts, as last reported by SmarterMail. **Refresh Now** reads them again.

## Module commands

| Command | What the module does in SmarterMail | When WHMCS runs it automatically |
|---|---|---|
| **Create** | Checks that the domain does not exist yet, creates it with the plan's *Domains path* and *Outbound IP*, applies the mailbox cap and the maximum disk space, creates the hidden domain administrator and tries to enable DKIM. If a step fails, the domain is removed again. **Refused if the product has no plan.** | On a new order, according to the product's automatic setup option |
| **Suspend** | Disables the domain in SmarterMail: its users can no longer sign in. Nothing is deleted. | When an invoice is overdue, according to *Automation Settings* |
| **Unsuspend** | Enables the domain again. | When the overdue invoice is paid |
| **Terminate** | Deletes the domain. The plan's *Delete the mail data on termination* decides whether its files are deleted too. A domain already missing from SmarterMail does not block the termination. | After a cancellation request, or at the end of the term if configured |
| **Change Package** | Applies the new product's plan: mailbox cap, maximum disk space and outbound IP. | On an upgrade or downgrade |
| **Change Password** | Sets the hidden domain administrator's password to the value of the *Password* field. It does not affect customers' mailboxes. | When you change the password from the service page |
| **Sync MAPI/EAS** | Reads which mailboxes currently have EAS or MAPI in SmarterMail and starts tracking them from the beginning of the current billing period. Use it for domains or protocols that existed before the module was installed. Safe to run several times. | Never; run it by hand |
| **Proto Usage Cleanup** | Deletes the EAS/MAPI tracking records of services that are cancelled, terminated or marked as fraud, across the whole installation. | Never; run it by hand when you want to tidy up |

> **Terminate is final when the box is ticked.** With *Delete the mail data on termination* ticked in the plan, terminating removes the domain **and all its mail**. If you keep a grace period or archive mailboxes yourself, untick it and delete the files on the SmarterMail server once you are done.

## The daily cron

The module relies on the **WHMCS system cron**. Each day:

| Task | Effect |
|---|---|
| **Disk usage** | WHMCS asks the module for each active domain's real disk usage, read from SmarterMail and stored on the service. This is the figure the [invoice](billing.md) uses. |
| **Usage statistics** | WHMCS collects the metrics shown under *Metric Statistics*. |
| **Licence and updates** | The module checks its licence and whether a new version is available, at most every 12 hours. The result is shown on the **Licence** tab. A failure is never blocking: the module keeps working with the last known status. |
| **Housekeeping** | Products whose plan is still stored in the version 1.x setting are moved to the 2.x setting. |

If the cron does not run, the stored disk usage stops changing and invoices bill stale values. A missing or infrequent cron is the most common cause of "the disk usage on the invoice is wrong".

## The activity log

Every notable action and every error is written to **Utilities → Logs → Activity Log**, prefixed with `SmarterMail`, for example:

```
SmarterMail [toggledkim] DKIM enabled via rollover for example.com — selector: aj8DF56DD380597BE
SmarterMail: module updated 2.0.0 → 2.0.1 (11 file(s); backup of the previous installation: …)
SmarterMail [plans] Product #212: plan #1 moved to the "Plan" setting
```

Start there when something does not behave as expected. For detailed API traffic, enable *Utilities → Logs → Module Log* temporarily: requests and responses exchanged with SmarterMail are recorded there.

## Where each setting applies

| Moment | What the module reads |
|---|---|
| **Create** | Plan: *Domains path*, *Outbound IP*, *Number of email accounts*, *Maximum disk space* |
| **Change Package** | The new product's plan: *Number of email accounts*, *Maximum disk space*, *Outbound IP* |
| **Terminate** | Plan: *Delete the mail data on termination* |
| **Daily cron** | SmarterMail's live disk usage |
| **Invoice** | Plan: *Billing type*, *Billing tranche*, *Maximum disk space*, protocol prices, *Billing threshold*; the product's price |
| **Client area** | Plan: protocol offers, number of domain aliases, maximum mailbox size, DNS fields; global settings: password policy, name servers |

Editing a plan does not rewrite domains that already exist in SmarterMail: limits and the outbound IP are applied at *Create* and *Change Package*. Billing and client-area settings apply immediately.

## Administrators and permissions

- The **SmarterMail — Plans** addon is visible to the admin roles ticked in *Configuration → System Settings → Addon Modules → Configure*.
- The module's administration screens, messages and log entries are in **English**. Invoices and the client area follow each customer's language.
