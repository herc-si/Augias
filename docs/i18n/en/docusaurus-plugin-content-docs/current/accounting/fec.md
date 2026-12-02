---
title: The accounting entries file (FEC)
description: Download a financial year's FEC, to hand to the tax authorities during an audit.
sidebar_position: 8
---

# The accounting entries file (FEC)

The FEC (*fichier des écritures comptables*) holds a financial year's entries in the format set by the French tax authorities. It is required for computerised books under the *réel* regimes; a micro-entrepreneur does not have to produce one.

## Downloading the FEC

Open `Accounting` → `Overview`. The `Accounting entries file (FEC)` panel lists each financial year that has entries, the latest first:

- `Download the FEC` gives the year's file;
- `Descriptive notice` gives the notice that goes with it.

Always hand over the notice with the file: it explains how the file is built.

The panel is shown to the owner, administrators and the accountant, see [Team and roles](../companies/team-and-roles.md). Each year's FEC is also part of the [full export of your data](../using-augias/exporting-data.md).

## What the file holds

- The file is named `SIRENFECYYYYMMDD`, after your SIREN and the year's closing date.
- The entries in your books are written in double entry, with a fixed chart of accounts: bank or cash, sales of services or goods, purchases, expenses and VAT. They are numbered in date order.
- A liberal profession (BNC) on a cash basis gets the format meant for it, with the date and method of settlement of each entry.

The financial year follows the opening month set in your accounting, see [Setting up accounting](./setting-up-accounting.md).

:::info
Amounts in a currency other than the euro are carried as they are, without conversion, and the file opens no account per client or supplier. If your accountant needs another chart of accounts, they will map it on import.
:::

## See also

- [Your books](./your-books.md)
- [Closing a period](./closing-a-period.md)
