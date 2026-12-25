---
title: Recording a payment
description: Record an invoice's payment, in full or in part, and follow what is still to be collected.
sidebar_position: 5
---

# Recording a payment

When a client pays you by bank transfer, cheque or cash, record the payment on their invoice: its balance goes down, and the invoice becomes **Paid** once it is settled in full.

## Record the payment

1. Open the invoice, finalised or overdue.
2. Click `Record a payment`.
3. Choose the payment method: `Cash` and `Bank transfer` exist from the moment the company is created.
4. Enter the `Payment Amount`. It is filled in with the balance: for a part payment, enter the amount received.
5. Set `Paid on`: the day the money came in, today by default. It is the date your books record, and it cannot be in the future.
6. If needed, add a `Reference` (cheque number, transfer label) and `Notes`, seen only by you.
7. Confirm.

After a part payment, the invoice stays **Pending** with the remaining balance; record the rest the same way.

:::info
The amount cannot exceed the invoice's balance. An overpayment is handled as [client credit](../managing-clients/client-credit.md).
:::

## Credit notes and client credit

If the client has open credit notes, the payment page offers `Use the credit notes`: each credit note is set against the invoice and keeps track of what it settled. Then record the payment of what remains. See [Credit notes](./credit-notes.md#settle-a-credit-note).

The `Credit` method uses the [client credit](../managing-clients/client-credit.md), for example the payments of a cancelled invoice.

:::warning
If your company charges VAT, a payment from a private individual can only be recorded once your books are kept in Augias (French tax code, art. 286). See [Setting up accounting](../accounting/setting-up-accounting.md).
:::

## The payment list

The `Payments` menu lists every payment received, headed by the `Total Received`, the payments of `This Month`, those `Pending` and those that `Failed`. For each payment: Invoice #, Client, Method, Status, Completed Date, Message, Amount and the date it was created.

## See also

- [Taking payments online](./online-payments.md)
- [Invoice statuses](./invoice-statuses.md)
- [Payment reminders](./payment-reminders.md)
