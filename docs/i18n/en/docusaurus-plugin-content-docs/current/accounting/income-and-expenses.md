---
title: Income and expenses first
description: Keep your income and expenses as a self-employed health professional, without invoicing patients.
sidebar_position: 9
---

# Income and expenses first

This mode is for self-employed health professionals: nurses, physiotherapists, speech therapists, podiatrists… Paid by the health insurance, mutual funds and patients, they keep income and expenses rather than invoices.

:::info
Augias does not replace your care software: care claims and their transmission stay in your approved software.
:::

:::warning[Not on the online service]
This mode only exists when you install Augias yourself. A patient's name, or their file number, can be health data, and hosting that data for someone else takes a certification (health data hosting, HDS) the online service does not have. Do not record any health data there.

If your installation runs at a hosting provider, that provider must be HDS certified. Also check where your backups go, and what you send to the assistant.
:::

## Choosing this mode

- When you create the account or a company, answer `I am a self-employed health professional` to `Your activity`. Augias also picks the `France — Liberal profession taxed on profit (BNC, form 2035)` regime and charges no VAT: the `Reason for the exemption` is the one for care (article 261, 4-1° of the CGI).
- For an existing company, open `Settings`, change `Your activity`, then pick the `Tax regime` on the `Accounting` tab. Changing the activity changes neither the regime nor the `Reason for the exemption`: pick `Care given by a health professional` on the same tab.

Your exempt care is not declared through e-reporting. Your purchases from businesses abroad still are. If you also have an activity that is not care, ask your accountant which reason to pick: it applies to the whole company.

## What changes

- The menu starts with `Income`, `Expenses`, purchase invoices and the bank. Your invoices, credit notes, payments and clients are grouped under `Invoicing`.
- The home page shows this month's income and expenses, what is left, and the bank lines to process.
- The create button offers income, an expense or a bank statement first.

Quotes and the catalogue leave the menu. Nothing is deleted: switch back to `I invoice clients` to find them again.

## Recording income

1. In the menu, open `Income`, then add an entry.
2. Enter the date the money arrived, the amount and who paid: health insurance, mutual fund, patient.
3. For a patient's payment, put their file or invoice number in your care software in `Supporting document`.

Count one line per transfer from the health insurance or a mutual fund, and one line per patient's payment. Two groupings are allowed:

- cash payments under €76 each, as one total per day, if you keep the detail;
- cheques, as one total per bank deposit, if you keep the slip with the payers' names.

### Why a reference and not a name

The income book must make it possible to find who paid. A professional bound by secrecy may replace the name with a reference to another document, on condition of giving the identity to the tax office if it asks. The tax office cannot ask what care was given. The rule is in the [tax guidance on bookkeeping duties](https://bofip.impots.gouv.fr/bofip/4809-PGP.html) (in French). So keep the detail in your care software.

:::warning
Never write a patient's name, neither in the label nor in an attachment.
:::

## Recording an expense

Open `Expenses`, then `New expense`. Attach the receipt: on a phone you can take a picture of it. A supplier invoice entered as a purchase invoice goes into the expenses by itself when you record its payment: do not enter it twice.

## Filing entries for form 2035

Every entry has a `Heading`, which says where it goes on form 2035: `Purchases`, `Vehicle`, `Compulsory social contributions`, `Fees passed on`… Each choice comes with examples.

- Income is filed under `Receipts` by default.
- The payment of a purchase invoice takes the last heading used for that supplier.
- An entry left `To be filed` can be completed later, as long as its period is not closed.

Three headings stay out of the result: `Personal, not deductible` (money taken for yourself, income tax, loan capital), `Equipment to write off` (over €500 before tax) and `Not income` (own money paid in, loan received).

:::tip
A URSSAF payment mixes several headings: compulsory contributions, deductible CSG, non-deductible CSG, training levy. Write one entry per part, from your payment schedule.
:::

## Filing an operation from the bank page

Most of your money moves with no invoice: transfers from the health insurance, contributions, fuel. [Import your statement](./importing-bank-statements.md), then deal with each operation in the `Accounting` → `Bank` list:

1. Choose the heading. For money in, `Receipts` is already chosen.
2. Say who paid, or who was paid.
3. Click `Record the income` or `Record the expense`.

The next operation of the same party comes with its heading and name already filled in: one click is enough. `Undo` takes the entry back out of your books, as long as they are not closed on that date.

For a payment to split between several headings, such as URSSAF's, write your entries by hand, then click `Set aside`.

:::warning
For a patient's payment, write their file or invoice number, never their name. Augias does not copy the names on the statement into your income.
:::

## Reading the Form 2035 page

Open `Accounting` → `Form 2035`. Your income and expenses for the year are laid out by line and box, as on page 2035-A of the 2026 form. A warning shows what is still to be filed, with its amount. `Export as CSV` downloads a CSV file for your accountant.

:::warning
This page helps prepare the return, it does not send it. The result shown leaves out the corrections of page 2035-B: writing equipment off, private use of the car or telephone, mileage scale, Madelin ceilings, exemptions. Augias does not compute your contributions either. Have the return checked by your accountant or management association.
:::

## See also

- [Your books](./your-books.md)
- [Importing bank statements](./importing-bank-statements.md)
