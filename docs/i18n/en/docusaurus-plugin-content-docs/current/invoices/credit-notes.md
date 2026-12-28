---
title: Credit notes
description: Correct an issued invoice with a credit note, settle it by offset or refund, and send it to the client.
sidebar_position: 10
---

# Credit notes

A credit note corrects an invoice that has already been issued: a cancellation, a return, a rebate, a commercial gesture or a mistake. It has its own number, is kept like an invoice, and is settled either by setting it against an invoice or by refunding the client.

## Why a credit note rather than a cancellation

An issued invoice cannot be withdrawn: it took its number in a sequence that must stay unbroken, and the client has received it. To cancel it, even before any payment, you raise a credit note against it. Only a draft can be cancelled or edited freely.

When an [accounting regime](../accounting/setting-up-accounting.md) is set up, Augias enforces this: a pending or overdue invoice can no longer be cancelled or edited, and the message points to the credit note.

## Raise a credit note from an invoice

This is the most common case.

1. Open the invoice. It must be pending, overdue or paid.
2. In the `⋮ More Actions` menu, click `Raise a credit note`.

The form opens already filled in: the client, the invoice under `Invoice being credited`, the reason `Cancellation`, the invoice's lines and its discount. Adjust the lines to credit only part of the invoice.

:::info[The original invoice discount]
A credit note grants no discount: it carries over the one the invoice already had, to give back what was actually invoiced. An invoice of €1,000 excl. VAT with 10% off cost the client €1,080 incl. VAT; a credit note without the discount would give back €1,200.

It is not typed: the form shows it on one line, `Original invoice discount`. A percentage applies as it is to the lines credited; a fixed amount is shared out over the lines credited (crediting half the invoice takes half the discount). Disbursements are never discounted.
:::

## Raise a credit note from the credit notes list

A credit note always says what it corrects: an invoice or, for a global rebate, the set of invoices it covers.

1. In the sidebar, open `Sales` → `Credit Notes`, then click `Create Credit Note`.
2. Choose the client, then the `Reason`: `Cancellation`, `Return`, `Rebate`, `Commercial gesture` or `Error correction`.
3. In `Invoice being credited`, choose the invoice being corrected. Only the client's issued invoices are offered: pending, overdue or paid.

   Once the invoice is chosen, a summary shows it: number and status, date, total, `Still owed` and `Already credited` by issued credit notes, so it is not credited twice. The `Copy the invoice lines` button copies its lines as invoiced; then remove what you do not credit.
4. Add one line per item credited.

### A global rebate over several invoices

For an end-of-year rebate, or a discount on every invoice of a period, choose `Several invoices (global rebate)` in `Invoice being credited`. Then fill in `Invoices issued from` and `to`: the period the invoices concerned were issued in. It is required, and is shown on the credit note and in its electronic version.

:::info[Why the period is required]
A credit note changes an invoice: it must refer to it precisely. Only a global rebate may refer to a set of invoices rather than a single one, by giving the period they were issued in.
:::

:::warning[A gesture with no sale is not a credit note]
A commercial gesture that relates to no sale, such as compensation, does not reduce your turnover and carries no VAT. It is not a credit note: record it as an expense.
:::

The credit note's terms are filled in with the credit notes' text, not the invoices'. See [Default terms](./default-terms.md#credit-notes).

## Save or issue

At the bottom of the form:

- `Save draft` keeps the credit note editable. A draft has no number yet.
- `Issue` gives it its number and fixes it.
- `Issue and send` does the same, then emails it to the chosen contacts.

The number follows the prefix and suffix set under `Settings`, `Credit notes` tab (by default `AV-`, then the number, then the year).

:::warning
An issued credit note can no longer be edited or deleted: it is kept like an invoice. If it is wrong, raise another one.
:::

When issued, the credit note's amount is added to the [client's credit](../managing-clients/client-credit.md).

If the `Invoice being credited` is pending or overdue, the credit note is set against it at once, for at most what is still owed:

- it covers everything still owed: the invoice moves to **Credited**, and reminders stop;
- it covers part of it: the invoice stays pending, with its balance lowered by that much;
- it exceeds what is still owed: the rest stays on the client's credit.

An invoice already paid is left alone: the credit note stays on the client's credit, to refund or to deduct later.

## Settle a credit note

The page of an issued credit note shows a `Settlement` box with what is `Still owed`. To record what was done with it:

1. Choose `How`:
   - `Set against an invoice`: the amount is deducted from what the client owes on another of their invoices. Choose that invoice. Once nothing is owed on it, it moves to **Credited** (or **Paid** if it had also received a payment).
   - `Refunded`: you gave the money back to the client. No invoice to choose.
2. Enter the `Amount`, at most what is still owed, the `Date` and, if needed, `Notes`.
3. Click `Record`.

### Refund the client's card

If the credited invoice was paid by card through Stripe, the page of the issued credit note shows `Refund the client's card`. Check the amount, then click `Refund now`: Stripe gives the money back on the card, and the refund is recorded on the credit note and in your books. Do not fill in the settlement form as well.

- A refund cannot be undone.
- You can give back only part of it, never more than the client paid by card.
- Stripe keeps its fee on the original payment.
- If Stripe refuses, nothing is given back or recorded, and Augias says why.

With a restricted key, give it write access to "Charges and Refunds" at Stripe. A refund already made in your Stripe dashboard is recorded with the kind `Refunded`, as above.

### Use a credit note on a new invoice

A credit note left on the client's credit comes off an invoice when it is settled. On the invoice, click `Record a payment`: the payment page shows the client's `Open credit notes`. Click `Use the credit notes`: they are set against the invoice, oldest first, for at most what is still owed. If something is left to pay, the payment page comes back to record it; otherwise the invoice moves to **Paid**.

Do not pay with the `Credit` method what comes from a credit note: Augias refuses it, since the credit note would stay open and could be refunded a second time.

A credit note can be settled in several goes. When nothing is still owed, it moves to `Settled`. Each settlement is deducted from the client's credit.

:::info
In your books, a refund is money going out: it is recorded on the date entered. An offset is not recorded on its own, since the payment that follows is simply smaller. See [Your books](../accounting/your-books.md).
:::

## Electronic invoicing

A credit note to a French business client (with a SIREN or a SIRET) is a corrective invoice: it goes through the electronic invoicing platform, like an invoice. When electronic invoicing is on, Augias sends it by itself when it is issued, as a Factur-X naming the original invoice.

The credit note page shows the statuses the platform returns. If sending failed, the `Send the electronic credit note` button tries again.

A credit note to a private individual is not sent: it goes into e-reporting. See [Electronic invoicing](../getting-started/electronic-invoicing.md).

## Send a credit note

If you did not send it when issuing, open the credit note and click `Send to the client`. The button only appears when the credit note has at least one contact. The PDF is attached to the email and names the invoice being credited.

## Find credit notes

- `Sales` → `Credit Notes`, in the sidebar, lists every credit note with its status: `Draft`, `Issued` or `Settled`.
- The `Credit Notes` tab on a client's page lists theirs.

## See also

- [Invoice statuses](./invoice-statuses.md)
- [Client credit](../managing-clients/client-credit.md)
