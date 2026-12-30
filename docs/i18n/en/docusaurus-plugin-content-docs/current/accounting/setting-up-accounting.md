---
title: Setting up accounting
description: Choose your tax regime so Augias can keep your books and work out what you owe.
sidebar_position: 1
---

# Setting up accounting

Accounting is off until you pick a tax regime. The regime decides which books you have to keep, which turnover limits apply to you, and how your contributions are worked out — so nothing else in this section does anything until it is set.

Open `Accounting` → `Overview` in the sidebar. Until a regime is chosen the page shows `Accounting is not set up yet` and a `Go to settings` button.

## Choose a regime

In the sidebar, open `Settings` → `Accounting`.

`Tax regime` is the only field that matters to begin with. Three regimes are available:

- `France — Micro-entreprise` — cash-basis bookkeeping: a revenue book, a purchase register for resale activities, and turnover declared to URSSAF.
- `France — Réel normal` — cash-basis bookkeeping with VAT, declared on the CA3. Contributions are assessed on profit, which Augias does not compute.
- `France — Liberal profession taxed on profit (BNC, form 2035)` — income and expenses on the day the money moves. Augias lays the year out on the lines of form 2035-A, without computing contributions. See [Income and expenses first](./income-and-expenses.md).

As a micro-entrepreneur, check the `Main activity` too: it sets the contribution rate and defaults to `Services (BNC)`. A craftsman comes under `Services (BIC)`, a shopkeeper under `Sale of goods`.

### You let on Airbnb or Booking

As a micro-entrepreneur, choose `Classified holiday let` or `Unclassified holiday let`. For 2026 receipts:

| | Classified | Unclassified |
| --- | --- | --- |
| `Regime ceiling` | €83,600 | €15,000 |
| Contributions computed | 6% | none |

- Classified let: nothing is owed to Urssaf up to €23,000 of receipts in the year. The year you exceed it, only the part above is declared: €10,000 in the first quarter then €15,000 in the second make €2,000 to declare. Augias works this out and warns you as you get close.
- The years after, all the receipts count. Tick `Short lets: threshold already exceeded in an earlier year` in the accounting settings.
- Urssaf measures this threshold over the whole tax household, long lets included. Augias only knows this company's short-let receipts: add the others yourself.
- Since 2026, an unclassified let no longer has access to the micro-social scheme. Above €15,000 it falls under the furnished letting regime on actual profit (depreciation, full tax return), which Augias does not keep.
- Record the rent **before** the platform's commission, and the commission as a purchase.
- If you offer hotel-like services (breakfast, regular cleaning, linen, reception), VAT may apply: Augias does not watch that threshold for lets. Ask an accountant.

The remaining fields have working defaults, so you can save and come back to them later.

## When a regime is required

If you charge VAT (`Not liable for VAT` is unticked) and you invoice private customers, you have to choose a regime before you can record their payments.

French law treats any software that records payments outside the books as a cash register, and requires cash registers to be certified (article 286 of the French tax code). Augias is not a certified cash register. Once your books are kept in Augias, every payment you record goes into the revenue book straight away, without anyone having to do it by hand, and the obligation no longer applies.

Until a regime is chosen:

- a client saved with no company name, which marks them as a private customer, is refused;
- recording a payment from an existing private customer is refused, on the payment screen, through the API and through MCP;
- the `Attention Required` card on the dashboard shows `Books to keep`.

Customers paying online are not turned away.

:::info
This does not apply if you are not liable for VAT (franchise en base), or if all your customers are businesses.
:::

## Fields on the Accounting tab

| Field | What it does |
|---|---|
| `Tax regime` | Decides which books you keep, which limits apply and how your contributions are worked out. |
| `Main activity` | Used as the default for entries created automatically: `Sale of goods`, `Services (BIC)`, `Services (BNC)`, `Classified holiday let` or `Unclassified holiday let`. You can change it on any individual entry. |
| `Start of activity` | Used to scale a first, partial year's limits down pro rata, and to work out how long ACRE runs. |
| `Declaration frequency` | `Monthly` or `Quarterly`. Also the rhythm your books are closed on. |
| `Not liable for VAT` | Suppresses VAT on invoices and quotes, and prints the legal wording below on them. |
| `Reason for the exemption` | `Franchise en base` (article 293 B) or `Care given by a health professional` (article 261, 4-1°). It decides the wording printed and the code on the electronic invoice. Not on the online service, where it is always the franchise. |
| `VAT exemption wording` | Printed on every invoice and quote while you are not liable for VAT. |
| `Flat-rate income tax option` | Pay income tax as a percentage of turnover alongside your contributions, instead of on your annual return. |
| `ACRE relief` | Reduces the social contribution rate for the first months of activity. |
| `Pension fund` | `SSI` or `CIPAV`. The two charge different rates on the same BNC turnover. |

:::info
`Main activity` is a default, not a constraint. A business that sells goods *and* bills for services records the activity per entry. Its services are measured against their own ceiling, and its total turnover against that of the sale of goods.
:::

:::warning
`ACRE relief` needs a `Start of activity` date to work out how long the relief runs. Leave the date blank and the relief cannot be applied.
:::

## What changes once a regime is set

- `Accounting` → `Overview` shows your turnover for the year, your books, and the period you are currently in.
- Every payment you record from now on writes itself into the right book. See [Your books](./your-books.md).
- Turnover is compared with the limits of your regime once a day, and you are told the first time you approach or pass one. See [Declaring your turnover](./declaring-your-turnover.md).

## Taking in documents from before

Invoices, credit notes, payments and supplier invoices recorded in Augias *before* you set a regime are not in your books yet. While some from the current financial year are missing, the `Accounting` page says so and offers `Review and take in`. You can also open the page at any time with `Take in earlier documents`, at the bottom of the regime card.

1. Pick the day to start from. It defaults to the first day of your current financial year. It cannot be on or before the date your books are locked to.
2. Click `Show` to list the entries that would be added, with their date, book, document and amount.
3. Click `Add these entries` to write them into your books.

Each entry goes into the period its date falls in, as if it had been written on the day. Anything already in your books is left alone, so running it twice adds nothing.

:::note
This only covers what was recorded in Augias. Money received outside it — before you started using Augias, or never entered here — still has to be added by hand: see [Adding an entry by hand](./your-books.md#adding-an-entry-by-hand).
:::

## Related

- [Your books](./your-books.md)
- [Closing a period](./closing-a-period.md)
- [Setting up tax rates](../taxes/tax-rates.md)
