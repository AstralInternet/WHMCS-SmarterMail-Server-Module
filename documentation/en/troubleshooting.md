---
title: Troubleshooting and FAQ
description: Solutions to the most common problems with the WHMCS SmarterMail module — installation, licence, provisioning, client area and billing — and answers to frequent questions.
---

# Troubleshooting and FAQ

Most problems leave a trace in **Utilities → Logs → Activity Log**, in lines starting with `SmarterMail`. Read them first: they usually name the cause.

## Installation and licence

### A blank page or an unrelated error after uploading the files

The **ionCube Loader** is missing or does not match your PHP version. Check *Utilities → System → PHP Info* (search for "ionCube"), install the Loader for your exact PHP version, restart PHP, and reload the page. See [Requirements](installation.md#1-requirements).

### The SmarterMail — Plans addon does not appear in the Addons menu

Activate it in *Configuration → System Settings → Addon Modules*, then click **Configure** and tick your administrator role. See [Activate the addon](installation.md#5-activate-the-addon).

### The product's Plan menu is empty or does not load

- The menu lists the plans created in *Addons → SmarterMail — Plans*: create one first.
- If the *Module Settings* tab stays on *Choose a module to load configuration settings*, WHMCS may be waiting for you to confirm your admin password (it asks for it on sensitive pages). Reload the product page, confirm your password if asked, then open the tab again.
- Always select the plan explicitly, then save the product.

### Activation fails

The message names the cause: unknown key, key for another product, key bound to another server, suspended or revoked key. See the table in [Activate your licence](installation.md#6-activate-your-licence). To move a key to another WHMCS, click **Réinitialiser le lien serveur** (*Reset the server binding*) in your Astral360 client area.

### The badge reads "Status unknown"

The module has not been able to reach `activation.astral360.com` for more than 14 days, or the answer could not be read. Check that the WHMCS server can open outbound HTTPS connections to it (firewall, proxy). The module keeps working normally in the meantime.

### The Update button does not appear

- The licence must be **active** and the new version must fall **within your update window**. If the badge reads *Out of support*, renew to get the new version.
- If a message reads *Automatic update unavailable: …*, the server lacks a requirement (PHP `zip`, `curl` or `openssl` extension, or write access to the module folders). Install the missing piece or [update manually](installation.md#manual-update).
- Click ⟳ (*Check for updates now*) to refresh the status without waiting for the daily cron.

### The update is refused

The error message explains why, and nothing has been changed. The usual causes are:

- the archive could not be downloaded: the authorisation is tied to the WHMCS server's public IP. With several outbound IP addresses, [update manually](installation.md#manual-update);
- the archive failed the signature or content check: try again later, or download it from your client area and update manually.

## Provisioning

### Create fails

| Message or log line | Cause and fix |
|---|---|
| The product has no plan | Choose a plan in the product's *Module Settings* tab. |
| The domain already exists | The domain is already on the SmarterMail server (another customer, an old service, or a manual creation). Remove it from SmarterMail or use another domain. |
| Authentication error, HTTP 401 | Wrong system administrator user name or password on the WHMCS server entry, or an account with two-factor authentication or a pending password change. |
| Connection error, timeout | Wrong hostname or port, the *Secure* box does not match (HTTPS vs HTTP), or a firewall blocks the WHMCS server. Use **Test Connection** on the server entry. |
| Error about the domain path | The plan's *Domains path* does not exist on the SmarterMail server, or SmarterMail cannot write to it. On a Linux server, also check that the plan does not still contain a Windows path (`C:\…`). |

### Test Connection fails

Check, in this order: the **Hostname** resolves from the WHMCS server; the **port** (443 with *Secure* ticked, 9998 without); the SmarterMail web interface answers on that address; the account is a **system administrator** without two-factor authentication.

## Client area

### DNS statuses stay red after the customer fixed the records

DNS changes can take up to 24–48 hours to propagate, and the module keeps results for a few minutes. Click **Refresh** on the DNS card. Then check the record with a public DNS lookup tool: the module sees what the Internet sees.

### SmarterMail refuses a password that the client area accepted

The module's [password policy](configuration.md#password-policy-all-mailboxes) is looser than SmarterMail's own requirements. Make both identical.

### A domain alias is refused

SmarterMail only accepts an alias whose **MX records already point to your mail server**. Have the customer update the alias domain's MX records, wait for propagation, then add the alias again.

### Some features say "not available right now", or statistics stay at 0

The auto-responder, the usage statistics, live protocol billing and some domain alias operations require the module to open a session as the **domain administrator**. If the activity log contains `DA token unavailable` or `DA impersonation failed`:

1. check that the account set on the WHMCS server entry is a SmarterMail **system administrator** with full rights and no two-factor authentication;
2. check that the domain's hidden administrator (the *Username* on the service page) still exists in SmarterMail, and was not deleted or renamed;
3. click **Change Password** on the service page to set that administrator's password again from WHMCS.

### "Open webmail" asks the customer to sign in

Automatic sign-in failed (the log explains why). The customer can sign in to webmail with the mailbox's address and password.

## Billing

### The disk usage on the invoice is wrong

The invoice uses the usage stored by the **daily cron**. Check that the WHMCS cron runs every day (*Utilities → System → Automation Status*), then use **Refresh Now** under *Metric Statistics* on the service page to compare with SmarterMail.

### EAS or MAPI is not billed

- The protocol's price is `0` in the plan.
- The plan has a billing threshold and the protocol has not reached it yet: the customer sees *Grace period in progress*.
- The protocol was enabled before the module was installed: run **Sync MAPI/EAS** on the service.

### The invoice keeps the product price, without usage detail

The product has no plan, or its plan could not be read. The activity log contains a line explaining it. Choose a plan on the product.

### A customer was billed for a protocol they turned off

Expected if the protocol had been enabled longer than the billing threshold during the period: the line shows the date it was disabled. See [The billing threshold](billing.md#the-billing-threshold).

## Frequently asked questions

**Does the module work before it is activated, or after my update window ends?**
Yes. Activation only gives access to updates. Every feature works without it, and your plans and invoices are never affected.

**Can I connect several SmarterMail servers?**
Yes. Add each server in WHMCS, put them in a server group, and point your products to the group.

**In which languages is the client area available?**
French and English, following each customer's language in WHMCS. For another language, copy `lang/english.php` under the WHMCS name of that language (for example `spanish.php`) and translate it; customers whose language has no file see English. The administration is in English.

**Can customers see or use the hidden domain administrator?**
No. It is used only by the module. Customers sign in with their own mailboxes.

**Can I change a plan that products already use?**
Yes. Billing and client-area settings apply immediately; disk limits, the mailbox cap and the outbound IP are applied to a domain at *Create* and *Change Package*.

**Does the update touch my database, plans or invoices?**
No. An update only replaces the module's files. Back up your database anyway, as you would before any change.

**Where is my licence key?**
In your [Astral360 client area](https://clients.astralinternet.com/), on your licence's page, and in the email sent when the licence was set up.
