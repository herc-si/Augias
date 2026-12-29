---
title: Creating a quote
description: Draw up a quote in Augias and send it to a client.
sidebar_position: 1
---

# Creating a quote

To create a quote, open `Sales` → `Quotes` in the sidebar and click `Create Quote`. You can also start from a client's page, with `Create Quote`.

## Choose the client

Say who the quote is for:

- `Existing client`: pick a client from the list.
- `New client`: create it on the spot. Enter its name, whether it is a business or an individual (with its SIRET for a business), then the contact's name and email address. The client is saved with the quote.

The client's contacts ticked under `Send quote to:` will receive the quote by email.

## Number, subject and validity

A quote gets its number as soon as it is created: the next one in the quote series, `DEV-0001-2026` by default (see [Document numbering](../invoices/numbering.md)). If another quote took that number while you were filling in the form, yours gets the next one and a message tells you so.

The `Subject` says in a few words what the quote is about. It is shown above the lines.

`Valid until` sets how long the offer holds. After that date, the client can no longer accept the quote from its link, and the PDF says so. Left empty, the quote holds until the client answers. Keep this date in line with your terms if they mention a validity period.

## Lines

A quote has at least one line. Click `Add Item` to add more. Each line has a description, a price, a quantity, a unit and a tax, as on an invoice (see [Creating an invoice](../invoices/creating-an-invoice.md#line-items)). The totals update as you type.

The `Discount` field applies to the whole quote, as a percentage or an amount.

## Terms and notes

Expand `Terms & Notes` at the bottom of the form:

- `Terms`: what the client needs to know (payment terms, deposit, withdrawal period…). This text appears on the quote. A new quote opens with your [default terms](../invoices/default-terms.md), the business or the individual ones depending on the client.
- `Notes`: for you only, they don't appear on the quote.

## Saving

At the bottom of the form:

| Button | Effect |
| --- | --- |
| `Save as Draft` | Saves the quote as **Draft**. You can still edit it. |
| `Save and send to the client` | Emails the quote to the chosen contacts. It becomes **Pending**. |
| `Finalise without sending` | In the menu next to the send button: the quote becomes **Pending** without the client receiving anything. Send it later with `Send to the client`. |

The email has the quote attached as a PDF and a link to view it online, where the client can answer directly, see [Following up a quote](./following-up-a-quote.md).

:::info
Sending needs a verified email address. Until yours is verified, the send button is disabled.
:::

## Related

- [Following up a quote](./following-up-a-quote.md)
- [Billing a deposit](../invoices/deposit-invoices.md)
- [Default terms](../invoices/default-terms.md)
