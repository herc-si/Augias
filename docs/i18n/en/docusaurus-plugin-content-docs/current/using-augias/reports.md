---
title: Reading the reports
description: "Aged receivables, revenue per client, sales and purchases: who owes you what, what each client brought in, and what is left."
sidebar_position: 8
---

# Reading the reports

The `Reports` page, in the menu, answers three questions: who owes you money and since when, what each client brought in over a year, and what is left once your purchases are paid. The figures are read straight from your invoices, credit notes and payments: they are up to date every time you open the page.

## Aged receivables

The `Aged receivables` tab lists, client by client, what is left to pay on the invoices you issued, sorted by how late each invoice is on its due date:

| Column | What it holds |
|---|---|
| `Not due` | Invoices whose due date has not passed, or that have no due date. |
| `1 to 30 days late`, `31 to 60 days late`, `61 to 90 days late` | Late invoices, by the number of days since the due date. |
| `Over 90 days` | The oldest debts, shown in red. |
| `Total` | Everything the client owes you. |

The client who owes you the most comes first. Click their name to open their page and find the invoices concerned.

:::info
Only what is left to pay counts: a partly paid invoice appears for its balance only. Drafts and paid invoices do not appear.
:::

## Revenue per client

The `Revenue per client` tab covers one calendar year, chosen among the last four.

| Column | What it holds |
|---|---|
| `Invoices` | How many invoices were issued in the year. |
| `Invoiced excl. tax` | Their amount before tax and without disbursements. |
| `Credit notes excl. tax` | The credit notes issued in the year, on the same basis. |
| `Net excl. tax` | Invoiced minus credit notes. Clients are ranked on this column. |
| `Received incl. tax` | The payments taken in the year, tax included. |

An invoice counts for the year of its invoice date, a payment for the year it was recorded. Drafts and cancelled invoices do not count, and settling an invoice from the [client's credit](../managing-clients/client-credit.md) is not money received.

:::note
If you invoice in several currencies, each report shows one table per currency: amounts in different currencies are never added together.
:::

## Sales and purchases

The `Sales and purchases` tab answers "what did I really earn?": month by month over a calendar year, what you sold, what you spent, what you owe on your sales, and what you have `Left`, with the year's total. A negative figure left shows in red.

Two bases to choose from:

| Basis | Sales | Purchases |
|---|---|---|
| `By payment` | The money received from your clients, on the payment's date, credit note refunds deducted. | The money paid to your suppliers, on the payment's date, refunds received deducted. |
| `By invoice` | The invoices issued, paid or not, on their date, credit notes deducted. | The purchases received, on the supplier invoice's date, credit notes deducted. |

An invoice not paid yet shows `By invoice`, not `By payment`. `By payment` is the basis of a micro-entreprise and of your bank account: it is the one that opens by default.

Sales are counted before tax and without disbursements. A payment counts for the share before tax of its invoice. Drafts and cancelled documents do not count.

The `Purchases and expenses` column holds your supplier invoices and the expenses you wrote in your books yourself (a train ticket, a subscription with no invoice in Augias). It counts them without the VAT you reclaim; [under the VAT franchise](../accounting/supplier-invoices.md#under-the-vat-franchise) you reclaim none, and they are counted as paid.

The `Stripe fees` column shows as soon as Stripe kept fees on your clients' payments, on the day of each payment. The invoice Stripe sends you is for the same money: when you record it in your purchases, Augias takes it off the `Purchases and expenses` column, up to the fees already counted, and says so under the table. It recognises it by the supplier's name, which must contain "Stripe".

For a Stripe invoice for another service, untick `This invoice is for the Stripe fees already counted` on the purchase: it then counts in full. If it holds both the fees and another service, leave the box ticked: only the fees already counted are taken off. The box only shows when the supplier is Stripe, and can be changed at any time with `Edit` in the purchase list, even once the purchase is paid; it is also on an expense written by hand in your books. A bank line paid to Stripe always counts in full, since Stripe keeps its fees before paying you out.

The `Contributions and tax` column shows as soon as your [declarations](../accounting/declaring-your-turnover.md) cost you something:

| What is counted | Where the amount comes from |
|---|---|
| Social contributions, training levy and flat income-tax payment of each period | The declaration you filed; until you do, what Augias computes on the sales already recorded, marked `(estimate)`. |
| Under the VAT franchise, the VAT owed on services bought abroad | The period's VAT return: you pay it and cannot reclaim it. |

A period's amount is spread over its months by their sales, since it is owed on them, even though you pay it once the period is over. Under the table, the `of which … estimated` line gives the part not declared yet.

:::note
Income tax without the flat payment is not counted: it depends on your whole household. Nor is the VAT of a company liable to it: it is neither a sale nor an expense.
:::

The dashboard repeats the current year's totals in the `Sales and purchases` card, by payment.

## A client's statement of account

The statement of account lists, for one client, everything that moved what they owe you, in date order, with the balance after each line. Open the client's page, then the `⋮` menu and `Statement of account`.

| Movement | Effect on the balance |
|---|---|
| Invoice issued | Raises what the client owes you (`Debit`). |
| Payment received | Lowers it (`Credit`), whatever it was paid with. |
| Credit note issued | Lowers it (`Credit`). |
| Refund of a credit note | Raises it again (`Debit`). |

Choose `All` for the whole history, or a year: the statement then starts with the `Balance brought forward`, what was owed before 1 January. A negative balance means you owe the client money.

`Download as PDF` produces the statement under your name, to attach to a reminder or to send at year end.

:::info
Drafts and cancelled invoices do not appear. A credit note set against an invoice has no line of its own: it already lowered the balance when it was issued.
:::

## Export

The `Export as CSV` button downloads the report on screen, ready to open in a spreadsheet.

## Related

- [Exporting your data](./exporting-data.md)
