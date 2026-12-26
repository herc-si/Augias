---
title: Electronic invoicing
description: Connect your platform, send and receive electronic invoices, report your sales to private individuals, and know what to do about an error.
sidebar_position: 2
---

# Electronic invoicing

Send and receive your invoices electronically, report your sales to private individuals, and know what to do when an error message appears.

The type chosen on the client's record, `Business` or `Private individual`, decides what Augias does:

| Client | What Augias does | What you do |
| --- | --- | --- |
| Business with a SIREN or SIRET | Deposits the invoice on the platform as soon as it is issued | Check the SIREN before issuing, then follow the status |
| Business without SIREN or SIRET | Nothing: no electronic invoice, no report | Add the SIREN if it is French, and send the invoice by email |
| Private individual | Reports the sale to the tax administration, if you switched it on | Send the invoice by email or on paper |

## What the law says

It applies to you even if you are a micro-entrepreneur and charge no VAT.

| You are | Receiving your suppliers' invoices | Sending your invoices to businesses | Reporting your sales to private individuals |
| --- | --- | --- | --- |
| A sole trader (micro-entrepreneur) | Required since 1 September 2026 | Required from 1 September 2027 | Required from 1 September 2027 |
| A small or medium-sized company | Required since 1 September 2026 | Required from 1 September 2027 | Required from 1 September 2027 |
| A large or mid-sized company | Required since 1 September 2026 | Required since 1 September 2026 | Required since 1 September 2026 |

You can send and report now, without waiting for 2027.

On impots.gouv.fr (in French):

- [From when am I concerned?](https://www.impots.gouv.fr/professionnel/questions/partir-de-quand-suis-je-concerne-par-la-reforme-de-la-facturation)
- [VAT exemption scheme, micro-entrepreneur: am I concerned?](https://www.impots.gouv.fr/professionnel/questions/franchise-en-base-micro-entrepreneur-ou-auto-entrepreneur-suis-je-concerne)
- [My clients are both businesses and private individuals](https://www.impots.gouv.fr/professionnel/questions/mes-clients-sont-la-fois-des-entreprises-et-des-particuliers-par-quel)

:::info
Your sales to businesses abroad will have to be reported too, from 1 September 2027 for a small or micro business: see [Selling to businesses abroad](#selling-to-businesses-abroad). So will your purchases from suppliers abroad, except imports of goods: see [Buying from businesses abroad](#buying-from-businesses-abroad).
:::

## Connecting SUPER PDP

Augias goes through [SUPER PDP](https://www.superpdp.tech), a French approved platform. The `Set up electronic invoicing` step of the dashboard opens an assistant that does everything in order:

1. Enter your SIREN: the name, SIRET, VAT number and address come from the company register. Click `Save`.
2. On SUPER PDP, sign in or create the company's account, then give Augias access.
3. Wait for the company to be verified. Augias emails you when it is done; no invoice goes out before.

On the hosted service, connecting requires a saved payment method. If you host Augias yourself, see [Electronic invoicing (SUPER PDP)](../installation-guide/super-pdp.md) in the installation guide first.

## Choosing what is switched on

Connecting SUPER PDP is enough to receive. Sending and reporting are set apart, in `Settings`, `Invoices` tab:

| You want to | SUPER PDP connected | `Electronic invoicing` | `Report my sales to private individuals (e-reporting)` |
| --- | --- | --- | --- |
| Receive your suppliers' invoices | Yes | No effect | No effect |
| Send your invoices to businesses | Yes | On | No effect |
| Report your sales to private individuals | Yes | No effect | On |

- The three reports (sales to private individuals, sales to and purchases from businesses abroad) are switched on when the account is opened. You can switch them off until the date they become compulsory for your company: 1 September 2027 for a small or micro business, 1 September 2026 for a mid-sized or large company, as the company register gives it. After that date they stay on.
- The assistant switches sending on. If you connect SUPER PDP from `Settings` → `Electronic Invoicing`, sending stays as it was.
- With sending off, the invoice is issued as usual and can go by email, but nothing is deposited. No error message appears.
- An invoice issued before sending was switched on does not go by itself: open it, then `⋮ More Actions`, `Send Electronic Invoice`.
- To stop everything, receiving included, delete the provider in `Electronic Invoicing`. Its access is withdrawn on SUPER PDP too.

## Following an invoice you sent

`Send to the client` and `Issue without email` both deposit the invoice on the platform. The email is only a copy.

The invoice's `Electronic Invoicing` card shows its history. Augias updates it every hour; `Synchronise now` saves waiting.

| Status | What it means | What to do |
| --- | --- | --- |
| `Submitted`, `Sent by the platform`, `Received by the client's platform` | The invoice is on its way | Nothing |
| `Made available to the client`, `Acknowledged` | The client can read it or is processing it | Nothing |
| `Approved`, `Partly approved` | The client accepts it, in whole or in part | Wait for the payment; if partly, settle the difference with them |
| `On hold` | Something is missing, such as an order reference | Ask the client what they need |
| `Disputed` | The client contests a point and gives a reason | Settle it; raise a credit note if needed |
| `Refused` | The client will not pay this invoice. This is final | Read the reason, then raise a credit note, and a new invoice if the sale still stands |
| `Rejected`, `Inadmissible`, `Invalid` | A platform turned the invoice down | See [Correcting an invoice](#correcting-an-invoice) |
| `Payment sent` | The client says they have paid | Check the bank, then record the payment |
| `Payment received` | The payment you received has been signalled | Nothing, it is over |

Many clients never answer on the platform: an invoice that stays `Made available to the client` is not in error.

## Correcting an invoice

A deposited invoice cannot be edited or cancelled: it is corrected by a [credit note](../invoices/credit-notes.md).

| Situation | What to do |
| --- | --- |
| Sending failed, nothing was deposited | Correct the client's record or the account, then send the same invoice again |
| The client received it, and it is wrong, disputed or refused | `⋮ More Actions`, `Raise a credit note`, then a new invoice if the sale still stands |
| It was deposited, then rejected by a platform | Augias does not deposit it a second time. Read the reason, then [ask for help](../using-augias/asking-for-help.md) before raising a credit note |

## Selling to private individuals

A private individual receives no electronic invoice. You send theirs by email or on paper, and Augias reports the sale: this is e-reporting.

1. In `Settings`, `Invoices` tab, check that `Report my sales to private individuals (e-reporting)` is on. It is from the start for an account opened since December 2026.
2. On the client's record, choose `Private individual`. No SIREN is asked for.
3. Issue the invoice and send it to the client. Augias reports it within the hour.

Only sales made from the day you switch it on are reported. Three months before it becomes required, Augias reminds you to switch reporting on if you sell to private individuals; past the date, the reminder becomes an alert.

Following it up is described in [Following e-reporting](../accounting/e-reporting.md).

## Selling to businesses abroad

A business established outside France does not receive an electronic invoice through the platform. You send it the invoice by e-mail, and Augias reports the sale.

1. In `Settings`, `Invoices` tab, check that `Report my sales to businesses abroad (e-reporting)` is on.
2. On the client's record, choose `Business` and give an address with its country. Inside the European Union, add its EU VAT number.
3. Issue the invoice and send it to the client. Augias reports it within the hour.

This switch is separate from the one for private individuals. Here too, only sales made from the day you switch it on are reported, and Augias tells you when the date it becomes required comes near.

Guadeloupe, Martinique and Réunion count as France: a client established there receives an electronic invoice.

## Buying from businesses abroad

A supplier established outside France does not send you an electronic invoice through the platform. You, the buyer, report the purchase.

1. In `Settings`, `Invoices` tab, check that `Report my purchases from businesses abroad (e-reporting)` is on.
2. On the supplier's record, give an address with its country. Inside the European Union, add their EU VAT number.
3. Enter the purchase with the number and date of the supplier's invoice, then validate it. Augias reports it within the hour.

Services and goods bought inside the European Union are reported. Imports, drafts and payments are not. See [Following e-reporting](../accounting/e-reporting.md).

## Receiving your suppliers' invoices

Invoices sent through the platform arrive in your purchases by themselves. You can answer them:

- **Accept**: the answer is final. Paying a purchase left unanswered also accepts it.
- **Dispute**: a reason is required and the invoice stays open.
- **Refuse**: a reason is required and the answer is final.

When you record the payment, Augias tells the supplier.

## Troubleshooting

If the invoice did not go, correct the cause, then send the same one again: `⋮ More Actions`, `Send Electronic Invoice`.

### The e-invoicing directory does not list this client

The invoice was sent: do not send it again. But the client receives no status, and their payment cannot be signalled to them. Email them the PDF and check their SIREN. After a payment, Augias looks for their address for a month.

If the client gives you its e-invoicing address (for example `0225:123456789`), add it to its record, under `Other identifiers`, with the type `Adresse électronique`.

### The client cannot be reached by electronic invoicing

The invoice was not sent. Correct the SIREN or the electronic address on the client's record, then send it again.

### SUPER PDP has not verified the company's identity yet

Wait: Augias checks every hour. Then send the failed invoices again. If it lasts, [ask for help](../using-augias/asking-for-help.md).

### SUPER PDP refused to link these credentials to the company

No invoice can be sent. [Ask for help](../using-augias/asking-for-help.md).

### SUPER PDP no longer recognises the access given to Augias

Access was withdrawn on SUPER PDP, or the account went unused for a year. In `Electronic Invoicing`, open SUPER PDP, click `Connect the account`, then send the failed invoices again. To switch to another account, click `Connect again`.

### SUPER PDP did not open the connection

The message repeats SUPER PDP's answer. If it refused the company's SIREN, Augias has already tried again without it. You can use Augias right away and connect SUPER PDP later, from the dashboard. Until then, your invoices are not sent electronically. If it keeps happening, contact support.

### This SUPER PDP connection has expired or was already used

You came back from SUPER PDP more than an hour after leaving Augias, came back in another browser, or reloaded the return page. Start again from `Electronic Invoicing`.

### Could not build or send the Factur-X document

Check the details of your company, the client and the lines, then send the invoice again. If it keeps failing, [ask for help](../using-augias/asking-for-help.md).

### The electronic invoice was already on the platform

Nothing to do: it was not deposited twice.

### It carries nothing but disbursements

Nothing to do: a disbursement note is not an invoice and does not go through the platform.
