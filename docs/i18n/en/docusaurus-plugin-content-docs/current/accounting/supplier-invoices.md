---
title: Recording supplier invoices
description: Record the invoices and credit notes your suppliers send you, typed in or read from their file.
sidebar_position: 6
---

# Recording supplier invoices

Record the invoices your suppliers send you so that what you owe, and the VAT you can deduct, are known. In the sidebar, open `Purchases` → `Purchase Invoices`, then click `Add Bill`.

Invoices your suppliers send through the electronic invoicing platform arrive on their own and need no typing. For the others, import the supplier's file or type the invoice in.

## From a Factur-X file

Many suppliers already send a `Factur-X` PDF: an ordinary-looking PDF with the invoice's data embedded in it.

1. At the top of the `Add Bill` page, in the `Import the supplier's invoice` box, choose the supplier's PDF (or the invoice's XML file on its own).
2. Click `Import`.

Augias reads the supplier, the invoice number, the issue and due dates, the total and the VAT from the invoice itself, and nothing is guessed. The supplier is matched to an existing one by its SIREN or VAT number, then by its name, or created.

The bill opens as a draft for you to check, with the file attached. Save it, then confirm it as you would any bill. The supplier's file stays available from the bill's page, under `See the supplier's invoice`.

## From an ordinary PDF

If the [assistant](../ai/assistant.md) is turned on for your company, the same box also reads PDFs that are not Factur-X. Choose the file and click `Import`.

The assistant looks in the PDF's text for the supplier, the number, the dates, the total and the VAT. Augias keeps only what is really written in the invoice: a value that cannot be found stays empty for you to fill in. The bill opens as a draft, with the file attached.

:::warning
The assistant can be wrong, for example by taking one amount for another. Compare the draft with the file before saving.
:::

The PDF's text is sent to the assistant's AI service, and each reading counts as one of the month's questions. A Factur-X is read by Augias itself, and nothing is sent.

A scan or a photo holds no text and cannot be read: type the invoice in and attach the file to it.

## The supplier's record

On import, Augias completes the supplier's record, without changing what is already there:

- **French supplier**: with the SIREN, SIRET or VAT number written on the invoice, Augias looks the company up in the State's register and takes its SIRET, VAT number and address. When the invoice only gives the SIREN, they are the head office's;
- **foreign supplier**: the VAT number and the address come from the invoice. There is no SIRET.

An invoice received through the e-invoicing platform completes a French supplier's record too, from the State's register. If the register does not answer, the invoice still arrives, and the record is completed at the next one.

The record of a supplier who is also your client is not changed.

## An invoice already recorded

If you import an invoice that is already recorded, Augias does not create a second purchase: it opens the existing one. An invoice is recognised by its supplier, its number and its date. Augias attaches the file if the purchase had none and completes the supplier's record; the purchase's amounts do not change.

When you type an invoice in, the purchase is saved, and its page warns you that another one has the same number, with a link to it. If it is the same invoice, delete one of the two if it is a draft, otherwise cancel it.

A cancelled purchase does not count: its invoice can be imported again.

## Typed in

Fill in the form: the supplier (pick one or type a new name), the invoice number and dates, the total and, if you charge VAT, the VAT amount and whether it is goods or services.

## Deleting or cancelling a purchase

A draft purchase can be deleted: open it, click `Delete` and confirm. Its attached file is deleted with it.

A confirmed purchase is not deleted but cancelled, with `Cancel`, and stays in the list. Back to draft, it still cannot be deleted if it has a payment, a credit note or an entry in your books. An invoice received through the e-invoicing platform is refused to the supplier instead.

## Attaching the supplier's invoice

Keep the PDF or the photo of the invoice with the purchase:

- **while entering it**: choose the file in `Supplier's invoice`, at the bottom of the form, then save;
- **later**, even if the purchase is already paid: open the purchase, choose the file under `Attach the supplier's invoice`, then click `Attach`.

The file is a PDF or an image of 10 MB at most, one per purchase. `See the supplier's invoice` opens it. To change it, open `Replace the attached file`, choose another file and click `Replace`: the previous one is deleted. It is part of your company's export.

An invoice received through the electronic invoicing platform already has its original file, which cannot be replaced.

## Received date

Every bill carries a `Received on` date: the day it reached you. The purchase list is sorted on it, newest first. Click another column's header to sort it differently.

- A bill typed in or imported from a file takes today's date. Change it on the form if the invoice arrived earlier.
- A bill received through the electronic invoicing platform takes the day Augias received it.

The received date changes neither the issue date nor when the VAT is deducted.

## Supplier credit notes

A credit note from your supplier cancels all or part of a purchase. It is recorded like an invoice, with the `Kind` `Credit note`, and shows in the same list.

### What Augias does on its own

A credit note received through the electronic invoicing platform names the invoice it corrects. Augias finds the matching purchase and sets the credit note against it, whether the credit note arrives before or after the invoice:

- **the purchase is not paid yet**: its balance goes down by the credit note. When nothing is left to pay, the purchase is `Settled by credit note`: you do not pay an invoice the supplier took back;
- **the purchase is paid already**: the credit note stays to use, since the supplier owes you the money;
- **the credit note is more than is still owed**: the purchase is settled, and the rest of the credit note stays to use.

A credit note imported from its file, or typed in with its `Purchase corrected`, is set against it the same way once confirmed.

### Using a credit note

On the page of a credit note not used up, the `Use the credit note` box offers two choices:

1. `Set against a purchase`: pick a purchase from this supplier still to pay, and the amount. The purchase's balance goes down by as much.
2. `Refunded by the supplier`: the supplier paid you back. Give the amount and the date.

When nothing is left, the credit note is `Settled`. The `Use of the credit note` box lists what was done; the purchase's page lists the credit notes set against it.

### In your books

- Setting a credit note against a purchase writes nothing: the purchase is simply paid less, and that payment is what counts.
- A refund goes into the purchase register as money coming in, with the credit note's share of VAT, which is no longer deductible.
- When the purchase's VAT was deducted on receipt (goods, or a supplier who opted for debits), the credit note takes its share of VAT back on its own date.

When a quarter takes back more VAT than it deducts, the VAT return shows it as `VAT deducted before, to pay back`.

:::info
Credit notes received before this release, left among the documents received, are filed by your host. They name no invoice: set them against a purchase yourself from their page.
:::

## Buying from a business abroad without VAT

When a business established abroad bills you without VAT (software bought in Ireland, work from an American consultant, equipment from Germany), you account for that VAT yourself: this is the reverse charge. It is due and deductible on the same return, so you pay nothing more, but it has to be on it.

Augias does it on its own as soon as a purchase meets these conditions:

- the supplier is a business without a SIREN, with an address outside France;
- the invoice carries no VAT: leave `Of which VAT` empty;
- it is a service, or goods bought in the European Union. Goods from elsewhere are imports, whose VAT goes through customs.

Pick the rate in `Reverse-charge VAT rate`; without a choice, Augias uses 20%. The VAT return then shows the VAT due under `VAT due on purchases from businesses abroad (reverse charge)`, or `VAT due on goods bought in the EU (reverse charge)` for goods, and the same amount under `VAT paid to suppliers`. These purchases are not part of your turnover. If the purchase is cancelled, both are taken back.

### Under the VAT franchise

Even without charging VAT, you owe the VAT on services bought from a business established abroad that charged you none, and you cannot deduct it.

The form only asks about it for a supplier established abroad:

- `Purchase of`: a service or goods;
- `Does the supplier's invoice show VAT?`: answer `Yes` and copy the VAT amount from the invoice, or `No`.

Many suppliers abroad charge French VAT to a business without an EU VAT number: answer `Yes`, you have nothing to declare. For a service without VAT, Augias tells you on saving how much is owed, at 20% (another rate is picked under `A rate other than 20%?`). For the purchase's period, the `Declarations` page then shows a VAT return that carries only this VAT due. It is filed on a 3310-CA3 form, for the month of the purchase.

Goods bought in the European Union are not concerned while such purchases stay under €10,000 a year. Augias does not track this threshold: above it, declare them yourself.

## Troubleshooting

### `This file holds no readable Factur-X invoice`

The PDF carries no invoice data, and the assistant, which reads ordinary PDFs, is not available for your company. Ask your supplier whether they can send Factur-X, which becomes the rule for French businesses in September 2027, or type the invoice in and [attach the file](#attaching-the-suppliers-invoice) to it.

### `No text could be read in this PDF`

The PDF is a scan, a photo, or a protected file. Ask the supplier for the original PDF, the one their software produces, or type the invoice in.
