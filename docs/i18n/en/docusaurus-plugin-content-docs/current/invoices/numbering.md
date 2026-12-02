---
title: Document numbering
description: Set the numbers of invoices, quotes and credit notes, and carry on the series of your previous software.
sidebar_position: 10
---

# Document numbering

Every invoice, quote and credit note has a number made of a prefix, a number and a suffix. Each of the three document types has its own series, set separately.

## Default numbers

A new company numbers its documents like this, with nothing to set:

| Document     | First number |
|--------------|--------------|
| Invoice      | `FACT-0001-2026` |
| Quote        | `DEV-0001-2026` |
| Credit note  | `AV-0001-2026` |

The number goes up by one with each document, and the year is the current one. If these numbers suit you, there is nothing to do.

:::note
A company created before these settings existed keeps its numbers as they were. Its invoices and credit notes carry on with no leading zeros (`FACT-12-2026`), and its quotes keep what they had (no prefix until now).
:::

## Setting the numbering

1. Open `Settings`, then the `Invoices`, `Quotes` or `Credit notes` tab.
2. Under `Numbering Scheme`, change the fields described below.
3. Check the number shown after `Example:`. The next document will get that number.
4. Click `Save Settings`.

- **`ID Prefix`**: printed before the number, for example `INV-`.
- **`ID Suffix`**: printed after the number, for example `-{year}`.
- **`First number`**: the number the series starts at. See [Carrying on the numbering of another software](#carrying-on-the-numbering-of-another-software).
- **`Number of digits`**: zeros are added in front of the number up to this length. With 4, the first number reads `0001`. With 1, no zeros are added. A longer number is never cut: `9999` is followed by `10000`.

To have no prefix or no suffix, **empty the field**. An empty field prints nothing: the default does not come back.

`{year}` is replaced by the current year when the number is given. Use it in the prefix or the suffix, never the year typed as digits: `-2026` would still read `-2026` in January. For example, the prefix `INV-{year}-` gives `INV-2026-0001`.

## When the year changes

You choose what happens on 1 January with the **`Start again at 1 every year`** box:

- **Unticked** (the default): the number carries on. `FACT-0143-2026` is followed by `FACT-0144-2027`: only the year changes.
- **Ticked**: the number starts again at 1. `FACT-0143-2026` is followed by `FACT-0001-2027`.

Both are allowed by law: the series stays continuous within each year.

:::warning
To start again at 1, the year must be part of the number: put `{year}` in the prefix or the suffix. Without the year, `FACT-0001` would exist twice. In that case the page shows a warning and numbering carries on.
:::

With the box ticked, the first number only counts for the very first year: your previous series carries on until 31 December, then starts again at 1.

## Carrying on the numbering of another software

If you invoiced with another software before Augias, your series must carry on instead of starting again at 1. For example, if your last invoice was `INV-2026-0142`:

1. In the `Invoices` tab, enter `INV-{year}-` in `ID Prefix` and empty `ID Suffix`.
2. Enter `143` in `First number` and `4` in `Number of digits`.
3. Check that the example reads `INV-2026-0143`, then save.

Do the same in the `Quotes` and `Credit notes` tabs if you carry on those series too.

:::warning
Set the first number **before** you finalise your first invoice in Augias. The field only counts while no document of that type has been numbered. After that it becomes read-only and shows the last number issued, because French law requires one continuous, chronological series: the numbers never go back and leave no gap.
:::

## When a document gets its number

- An **invoice** gets its number when it is finalised. A draft has no number, so a draft you drop leaves no gap in the series.
- A **credit note** gets its number when it is issued.
- A **quote** gets its number as soon as it is created.

## Changing the prefix during the year

Augias finds the last number by reading the documents that carry the current prefix and suffix. With a new prefix it finds none, and starts again from the first number. Only change the prefix if you really mean to start a new series.

## Numbering strategy

Keep `Auto Increment` under `Numbering Strategy`. It is the only strategy that gives a continuous series, and the only one that uses the first number and the number of digits. The others (random number, timestamp, technical identifiers) can serve as an internal reference, not as an invoice number. For credit notes, only a continuous series is offered.

## See also

- [Invoice statuses](./invoice-statuses.md)
- [Credit notes](./credit-notes.md)
