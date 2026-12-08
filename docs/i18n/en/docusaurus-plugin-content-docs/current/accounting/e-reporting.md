---
title: Following e-reporting
description: See what Augias reports of your sales to private individuals and abroad, and what your platform has sent the tax administration.
sidebar_position: 7
---

# Following e-reporting

A sale to a private individual or to a business abroad does not go through electronic invoicing: it is reported. Augias sends every sale, credit note, payment and refund to your electronic invoicing platform, which sends them to the tax administration on the schedule of your VAT regime.

In the sidebar, open `Accounting`, then `E-reporting`.

:::info
E-reporting goes through your platform. Until one is connected, the page shows `No platform connected`: click `Choose a platform`. See [Electronic invoicing](../getting-started/electronic-invoicing.md).
:::

## Switching reporting on

In `Settings`, `Invoices` tab, switch on what applies to you, then save:

- `Report my sales to private individuals (e-reporting)`;
- `Report my sales to businesses abroad (e-reporting)`.

The two switches are separate. Only sales made from that day are reported.

For a small or micro business, reporting becomes required on 1 September 2027. Until then, it is up to you. If you make such sales with reporting off, Augias shows a reminder three months before that date, then an alert once it is past.

## What is reported

### Sales to private individuals

What makes a sale one to a private individual is the client type chosen on their record: `Private individual`. See [Creating a client](../managing-clients/create-new-client.md).

Augias reports:

- every invoice issued to a private individual;
- every credit note against one, and every refund;
- every payment received on a private individual's invoice.

### Sales to businesses abroad

This covers a client of type `Business`, with no SIREN or SIRET, whose address is outside France. Guadeloupe, Martinique and Réunion count as France.

Augias reports every invoice and credit note one by one. A payment is reported only for services invoiced with French VAT: otherwise there is nothing to report.

### Payments of electronic invoices

For an invoice that went out by electronic invoicing, Augias also tells the platform it was paid (`Invoice paid (B2B)`), and likewise when you pay a purchase invoice received through the platform (`Purchase paid (B2B)`).

### When

Only documents issued after the platform was connected and reporting switched on are reported. Augias files what is waiting every hour; click `Synchronise now` not to wait.

On the page of an invoice or credit note to a private individual or a business abroad, an `E-reporting` card says where its report stands: `Reported on …`, `Will be reported on the next run, within the hour.`, `Not reported` and why, or the error message if filing failed.

## Current period

The `Current period` card shows what the platform will send at the next deadline, from what Augias has reported so far:

- `Sales`: amount excluding VAT and VAT, per day and category (`Goods`, `Services`…), and the number of invoices and credit notes reported one by one.
- `Payments`: amount received including VAT, per day and VAT rate.

If the platform does not answer, the card shows `The platform could not be reached:` followed by its reply.

## Declarations sent

The `Declarations sent` card lists what the platform sent the tax administration, with the period and status: `Sent to the administration`, `Received`, `Accepted`, `Rejected` or `Unreadable`. It is updated every hour.

The platform sends a declaration at the end of each period; until the first deadline, the card stays empty.

:::warning
A `Rejected` or `Unreadable` declaration was not taken into account by the administration. Augias tells you once, with an alert. Check with your platform what was refused.
:::

## What Augias reported

The `What Augias reported` card lists each filing: its date, kind (`Sale`, `Credit note`, `Payment`, `Refund`…), the document concerned and its status, `Filed` or `Failed`.

A failed filing is tried again every hour, or right away with `Synchronise now`.

## Troubleshooting

### the client's EU VAT number is missing

It is required to report a sale to a business in the European Union. Add it on the client's record: the invoice goes out on the next run.

### VAT has to be reported in euros

The invoice is in another currency and carries French VAT, which Augias cannot convert. [Ask for help](../using-augias/asking-for-help.md). An invoice in another currency without VAT is reported as usual.

## See also

- [Declaring your turnover](./declaring-your-turnover.md)
- [Credit notes](../invoices/credit-notes.md)
