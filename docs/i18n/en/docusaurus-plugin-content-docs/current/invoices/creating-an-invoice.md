---
title: Creating an invoice
description: Create a new invoice in Augias and send it to a client.
sidebar_position: 1
---

# Creating an invoice

To create a new invoice, go to `Sales` → `Invoices` in the sidebar and click `Create Invoice`.

![The invoice list with the Create Invoice button](/img/en/invoices/invoice-list.png)

## Choose a client

The first step is selecting who the invoice is for. Augias offers two modes:

- **Existing** — choose a client already in your contacts list from the dropdown.
- **NewClient** — create a new client on the spot by entering their name, contact name, and email address. The new client is saved to your contacts automatically.

![The create invoice form with NewClient mode selected, showing Client Name, First Name, Last Name, and Email fields](/img/en/invoices/create-invoice-new-client.png)

## Invoice details

With the client set, fill in the invoice header fields:

| Field | Required | Description |
| --- | --- | --- |
| **Subject** | No | In a few words, what the invoice is about. It is shown above the lines. Carried over from the quote or recurring invoice it comes from. |
| **Invoice date** | Yes | The date the invoice is issued. Defaults to today. |
| **Due Date** | No | The payment deadline, filled in for you: 30 days after the invoice date, or the delay written in your terms ("Payment within 45 days"). Change it or clear it if needed. |
| **Delivery date** | No | When the goods are delivered, or the service carried out, on a day other than the invoice date. Leave it empty otherwise: the invoice prints it when it is filled in. |
| **Discount** | No | An invoice-wide discount — enter a value and choose `%` for a percentage or your currency symbol for a fixed amount. |

The invoice has no number yet: it is given one when it is finalised, in the series set in the settings. A draft shows `Numbered when finalised`.

![The create invoice form showing the header fields and an empty line items section](/img/en/invoices/create-invoice-form.png)

## Line items

Every invoice needs at least one line item. The lines open once the client is chosen, since they are priced in the client's currency; click `Add Item` to add more. `Add a note` inserts a line of text alone, with no amount, for instance to separate two parts of the invoice.

To reuse saved goods or a saved service, pick it in `From the catalogue…`, see [Your catalogue](../catalog/your-catalogue.md).

Each line item has these fields:

| Field | Description |
| --- | --- |
| **Description** | The goods or the service billed. Supports multiple lines. |
| **Price** | The unit price. |
| **Qty** | The quantity. Defaults to `1`. Fractional quantities are supported to six decimal places, so you can bill part-hours, metered usage or weights exactly. |
| **Unit** | What the quantity counts: `Unit`, `Hour`, `Day`, `Month`, `Kilogram`, `Litre`, `Metre` or `Flat rate`. Filled in from the catalogue item when you add one. The PDF shows it after the quantity (`3 h`, `2 d`), and the electronic invoice carries it. |
| **Tax** | The rate of this line. If you charge VAT, a new line opens with your standard rate; choose another one if needed. No rate is filled in for a business established abroad. Tax rates are managed in `Settings` → `Tax Rates`. |
| **Supply** | `Goods` or `Service`, the two buttons under the description. A new line takes your `Main activity`'s, a catalogue item its own. It sets when the VAT falls due and, in a micro-entreprise, which turnover the sale counts towards: see [Your books](../accounting/your-books.md#sales-and-services-on-one-invoice). |
| **Disbursement** | The switch beside the supply, for money advanced in the client's name and re-billed at cost, with no tax. See [Re-billing disbursements](./disbursements.md). |

The **Total** column and the **Summary** panel on the right update in real time as you type.

Once the invoice is saved, its page shows each line's supply with a `Goods` or `Service` tag beside the description. The PDF and the page the client sees do not show it.

:::info
Tax is applied per line item, not to the invoice as a whole. Different lines can carry different tax rates. If a line carries no VAT although you charge it, Augias tells you before the invoice is issued.
:::

## Terms and notes

Click **Terms & Notes** at the bottom of the form to expand this optional section.

![The Terms & Notes section expanded, showing Terms and Notes text areas](/img/en/invoices/create-invoice-terms-notes.png)

- **Terms** — payment terms or conditions. This text appears on the invoice and is visible to the client. A new invoice opens with your [default terms](./default-terms.md), worded for a business client or a private individual depending on the client you choose.
- **Notes** — internal notes for your own records. Notes are **not** visible to the client and do not appear on the invoice or PDF.

## Saving the invoice

Click the dropdown arrow next to `Save as Draft` to see all save options:

![The save dropdown showing Save as Draft, Publish, and Save and Send options](/img/en/invoices/create-invoice-save-options.png)

| Option | What it does |
| --- | --- |
| **Save as Draft** | Saves the invoice without sending it. Status is set to **Draft**. You can edit and issue it later. |
| **Save and send to the client** | Issues the invoice (it gets its number and becomes **Pending**), sends it through electronic invoicing when the client is concerned, and emails it to the selected contacts (the client's contacts if none is ticked). |
| **Issue without email** | In the menu next to the send button: issues the invoice and sends it through electronic invoicing when the client is concerned, without email. You can email it later. |

Before issuing, Augias shows a summary: the invoice gets its final number and can no longer be edited, and it leaves through electronic invoicing, by email (with the addresses), or both.

:::info Issuing is sending
For a business client (**Company** ticked, SIREN or SIRET filled in), issuing an invoice is depositing it on the electronic invoicing platform: that copy is the one that counts. Augias therefore sends it as soon as it is issued, whichever button you use, and never deposits it twice. The email remains a copy for the client. Electronic invoicing must be turned on and a [SUPER PDP](../getting-started/electronic-invoicing.md) account connected.
:::

:::tip
Use **Save as Draft** while you're still working on an invoice. Once issued, an invoice is corrected with a [credit note](./credit-notes.md).
:::
