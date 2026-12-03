---
title: Taking payments online
description: Let your clients pay their invoices by card or PayPal from the invoice email or page.
sidebar_position: 6
---

# Taking payments online

Connect your Stripe or PayPal account: your clients pay the invoice by card from its email, and the payment records itself.

:::info
On the hosted service, online payments come with the Solo plan and above. See [Your subscription](../getting-started/subscription.md).
:::

## Add a gateway

1. Open `System` → `Payment Methods`.
2. In the `Payment Gateways` column, under `Online payment gateways`, pick for example `Stripe Checkout` or `PayPal Express Checkout`, then `Configure`.
3. Give it a `Display name`, seen only by you.
4. Paste your account's credentials. For Stripe: the `Secret key` (`sk_live_…`), from the Stripe dashboard, or a restricted key (`rk_live_…`) with write access to Checkout Sessions. For PayPal: the API username, password and signature (the "NVP/SOAP" credentials of your business account). The help link in the window says where to find them.
5. Tick `Enabled`, then `Save Payment Method`.

`Test (sandbox) mode` runs the gateway with test credentials and no real money: handy to try it out, to untick before charging for real.

The `Active Payment Methods` column lists your payment methods, to change or delete them. On a phone, the two columns become the `Marketplace` and `Active` tabs.

## What the client sees

As soon as an online payment method is enabled, the invoice email and its online page show `Pay Now`. The client goes to the Stripe or PayPal payment page, then comes back to the invoice. The payment is recorded and the invoice becomes **Paid**, with nothing to do on your side.

With Stripe, the client pays by card, Apple Pay or Google Pay, with 3-D Secure when their bank asks for it. With PayPal, they pay from their PayPal account, or by card without opening one.

If they come back without paying, the payment is recorded as cancelled and the invoice stays due.

A method ticked `Internal use only` is never offered to clients: that is the case for cash and bank transfer, which you record yourself.

## Charging online yourself

When you record a payment from the invoice, you can also choose an online gateway and leave `Process payment online` ticked, for example for a card given over the phone: you are taken to the payment page.

## See also

- [Recording a payment](./recording-a-payment.md)
- [Sending, printing, and downloading invoices](./sending-invoices.md)
