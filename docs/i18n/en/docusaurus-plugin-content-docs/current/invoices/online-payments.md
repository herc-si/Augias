---
title: Taking payments online
description: Let your clients pay their invoices by card, with Stripe, from the invoice email or page.
sidebar_position: 6
---

# Taking payments online

Connect your Stripe account: your clients pay the invoice by card from its email, and the payment records itself.

:::info
On the hosted service, online payments come with the Solo plan and above. See [Your subscription](../getting-started/subscription.md).
:::

## Add a gateway

1. Open `System` → `Payment Methods`.
2. In the `Payment Gateways` column, under `Online payment gateways`, pick `Stripe Checkout`, then `Configure`. It is the only online gateway on offer for now.
3. Give it a `Display name`, seen only by you.
4. Paste your Stripe account's `Secret key` (`sk_live_…`), from the Stripe dashboard, or a restricted key (`rk_live_…`) with write access to Checkout Sessions. The help link in the window says where to find it.
5. Tick `Enabled`, then `Save Payment Method`.

To try it without real money, paste a test key (`sk_test_…`): the payment page then accepts Stripe's test cards. Replace it with the live key before charging for real.

The `Active Payment Methods` column lists your payment methods, to change or delete them. On a phone, the two columns become the `Marketplace` and `Active` tabs.

## What the client sees

As soon as an online payment method is enabled, the invoice email and its online page show `Pay Now`. The client goes to Stripe's payment page, then comes back to the invoice. The payment is recorded and the invoice becomes **Paid**, with nothing to do on your side.

The client pays by card, Apple Pay or Google Pay, with 3-D Secure when their bank asks for it. The payment page stays open for an hour: after that, they start again from `Pay Now`.

If they come back without paying, the payment is recorded as cancelled and the invoice stays due.

Cash, bank transfer and credit are never offered to clients: you record them yourself.

## Charging online yourself

When you record a payment from the invoice, you can also choose an online gateway and leave `Process payment online` ticked, for example for a client in front of you who pays on your computer or phone: you are taken to the payment page, and they confirm 3-D Secure with their bank themselves. A card given over the phone won't go through: the bank would ask the client for that confirmation.

## See also

- [Recording a payment](./recording-a-payment.md)
- [Sending, printing, and downloading invoices](./sending-invoices.md)
