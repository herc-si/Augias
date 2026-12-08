---
title: Recording supplier invoices
description: Record the invoices and credit notes your suppliers send you, typed in or read from their Factur-X file.
sidebar_position: 6
---

# Recording supplier invoices

Record the invoices your suppliers send you so that what you owe, and the VAT you can deduct, are known. In the sidebar, open `Services`, click `Purchase Invoices`, then `Add Bill`.

Invoices your suppliers send through the electronic invoicing platform arrive on their own and need no typing. For the others, there are two ways in.

## From a Factur-X file

Many suppliers already send a `Factur-X` PDF: an ordinary-looking PDF with the invoice's data embedded in it.

1. At the top of the `Add Bill` page, in the `Import a Factur-X invoice` box, choose the supplier's PDF (or the invoice's XML file on its own).
2. Click `Import`.

Augias reads the supplier, the invoice number, the issue and due dates, the total and the VAT from the invoice itself, and nothing is guessed. The supplier is matched to an existing one by its SIREN or VAT number, then by its name, or created.

The bill opens as a draft for you to check, with the file attached. Save it, then confirm it as you would any bill. The supplier's file stays available from the bill's page, under `See the supplier's invoice`.

:::info
A PDF without embedded data, such as a scan or a photo of a receipt, cannot be read this way. Augias says so: type the invoice in and attach the file to it.
:::

## Typed in

Fill in the form: the supplier (pick one or type a new name), the invoice number and dates, the total and, if you charge VAT, the VAT amount and whether it is goods or services.

## Attaching the supplier's invoice

Keep the PDF or the photo of the invoice with the purchase:

- **while entering it**: choose the file in `Supplier's invoice`, at the bottom of the form, then save;
- **later**, even if the purchase is already paid: open the purchase, choose the file under `Attach the supplier's invoice`, then click `Attach`.

The file is a PDF or an image of 10 MB at most, one per purchase. `See the supplier's invoice` opens it. To change it, choose another file and click `Replace`: the previous one is deleted. It is part of your company's export.

An invoice received through the electronic invoicing platform already has its original file, which cannot be replaced.

## Received date

Every bill carries a `Received on` date: the day it reached you. The purchase list is sorted on it, newest first. Click another column's header to sort it differently.

- A bill typed in or imported from Factur-X takes today's date. Change it on the form if the invoice arrived earlier.
- A bill received through the electronic invoicing platform takes the day Augias received it.

The received date changes neither the issue date nor when the VAT is deducted.

## Supplier credit notes

A credit note from your supplier cancels all or part of a purchase. It is recorded like an invoice, with the `Kind` `Credit note`, and shows in the same list.

### What Augias does on its own

A credit note received through the electronic invoicing platform names the invoice it corrects. Augias finds the matching purchase and sets the credit note against it, whether the credit note arrives before or after the invoice:

- **the purchase is not paid yet**: its balance goes down by the credit note. When nothing is left to pay, the purchase is `Settled by credit note`: you do not pay an invoice the supplier took back;
- **the purchase is paid already**: the credit note stays to use, since the supplier owes you the money;
- **the credit note is more than is still owed**: the purchase is settled, and the rest of the credit note stays to use.

A credit note imported from its Factur-X, or typed in with its `Purchase corrected`, is set against it the same way once confirmed.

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

## Troubleshooting

### `This file holds no readable Factur-X invoice`

The PDF carries no invoice data. Ask your supplier whether they can send Factur-X, which becomes the rule for French businesses in September 2027, or type the invoice in and [attach the file](#attaching-the-suppliers-invoice) to it.
