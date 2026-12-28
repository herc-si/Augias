---
title: Taking payments online
description: Let your clients pay their invoices by card with Stripe, or with PayPal, from the invoice email or page.
sidebar_position: 6
---

# Taking payments online

Connect your Stripe account, your PayPal account or both: your clients pay the invoice from its email, and the payment records itself.

:::info
On the hosted service, online payments come with the Solo plan and above. See [Your subscription](../getting-started/subscription.md).
:::

## Take cards with Stripe

On the hosted service, there is no key to copy: you open your Stripe account from Augias.

1. Open `Settings` → `Payment Methods`.
2. Under `Online payment gateways`, pick `Stripe Checkout`, then `Configure`.
3. Click `Continue with Stripe`. You land on Stripe's site, which asks for a phone number, your business details, your identity document and your IBAN.
4. At the end, Stripe brings you back to Augias. The `Bank card` payment method is turned on as soon as Stripe accepts cards.

If Stripe still has to check your details, Augias shows `One more step at Stripe`. Click `Continue on Stripe` to complete your file, or `Check again` a little later. Your clients do not see this payment method before then.

The account is yours:

- your clients' money goes straight to your Stripe account, then to your bank account;
- Stripe takes [its fees](https://stripe.com/fr/pricing) on each payment, and Augias takes no commission;
- refunds, payouts and disputes are handled in your Stripe dashboard: click `Open my Stripe dashboard` in the window of the `Bank card` payment method.

## Connect Stripe with a key

If you already have a Stripe account you want to keep, or if you installed Augias yourself, paste a key. On the hosted service, first click `I already have a Stripe key`.

1. Open `Settings` → `Payment Methods`.
2. In the `Payment Gateways` column, under `Online payment gateways`, pick `Stripe Checkout`, then `Configure`.
3. Give it a `Display name`, which your client reads when paying, for example "Card".
4. Paste your Stripe account's `Secret key` (`sk_live_…`), from the Stripe dashboard, or a restricted key (`rk_live_…`) with write access to Checkout Sessions. The help link in the window says where to find it.
5. Tick `Enabled`, then `Save Payment Method`.

To try it without real money, paste a test key (`sk_test_…`): the payment page then accepts Stripe's test cards. Replace it with the live key before charging for real.

## Connect PayPal

You need a PayPal Business account.

1. Open the [PayPal developer dashboard](https://developer.paypal.com/dashboard/applications/live) and sign in with that account.
2. In `Apps & Credentials`, on the `Live` tab, create an application, then copy its `Client ID` and secret key.
3. In Augias, open `Settings` → `Payment Methods`, pick `PayPal`, then `Configure`.
4. Give it a `Display name`, for example "PayPal", then paste the `Client ID` and the `Secret key`.
5. Leave `Test (sandbox) mode` off, tick `Enabled`, then `Save Payment Method`.

To try it without real money, take the credentials from the `Sandbox` tab and turn on `Test (sandbox) mode`. The two go together: test credentials are refused in live mode, and the other way round.

## Testing the connection

In the window of a Stripe method with a key, or of a PayPal one, `Test the connection` checks the credentials typed, even before they are saved. Nothing is created at Stripe or PayPal: no payment, no session.

On a method already saved, the secret key is never shown again: leave the field empty to keep the saved one, to test or to change the name. Paste a key there only to replace it.

- Green: the live credentials work, your clients can pay.
- Orange: the connection works, but with a test key or the sandbox: no real payment will go through.
- Red: the message says what is wrong: a wrong or incomplete key, the publishable key (`pk_…`) instead of the secret one, a restricted key without write access to "Checkout Sessions", sandbox PayPal credentials in live mode (or the other way round), a PayPal app without access to payments.

## Change or delete

The `Active Payment Methods` column lists your payment methods, to change or delete them. A method already used for a payment cannot be deleted: untick `Enabled` to stop offering it. On a phone, the two columns become the `Marketplace` and `Active` tabs.

## See Stripe's fees

Stripe keeps its fee on each payment and pays you the rest. Augias shows it within the hour:

- on the invoice, in the `Online payment fees` box: what the client paid, the fee, and the net you receive;
- under `Payments`, a table of the months of the year and their total: paid by your clients, fees, net received;
- in [Sales and purchases](../using-augias/reports.md#sales-and-purchases) and on the dashboard, the year's total of the fees, taken off what is `Left`.

Your revenue is still the amount the client paid: that is what goes into your books. The fee is an expense; record Stripe's invoice in your purchases, under a supplier whose name contains "Stripe": the reports do not deduct it a second time. For another Stripe service, [untick the box on the purchase](../using-augias/reports.md#sales-and-purchases).

If you pasted a restricted key, it must be allowed to read payments. Otherwise the fees are not shown; payments still go through.

## Refund a client

When an invoice was paid by card through Stripe, its credit note offers `Refund the client's card`: see [Settle a credit note](./credit-notes.md#refund-the-clients-card).

## What the client sees

As soon as an online payment method is enabled, the invoice email and its online page show `Pay Now`. The client goes to Stripe's or PayPal's payment page, then comes back to the invoice. The payment is recorded and the invoice becomes **Paid**, with nothing to do on your side.

With Stripe, the client pays by card, Apple Pay or Google Pay, with 3-D Secure when their bank asks for it. The payment page stays open for an hour: after that, they start again from `Pay Now`.

With PayPal, they sign in to their account and approve the payment. The money is only taken once they are back on Augias: if they close PayPal's page before that, they are not charged. If their card is declined, PayPal lets them choose another.

PayPal sometimes holds a payment, to review it or because you have to accept it in your PayPal account. The payment is then **Pending** and the invoice stays due. Augias asks PayPal every hour: the invoice becomes **Paid** once the money is released.

If they come back without paying, the payment is recorded as cancelled and the invoice stays due.

Cash, bank transfer and credit are never offered to clients: you record them yourself.

## Charging online yourself

When you record a payment from the invoice, you can also choose an online gateway and leave `Process payment online` ticked, for example for a client in front of you who pays on your computer or phone: you are taken to the payment page, and they confirm 3-D Secure with their bank themselves. A card given over the phone won't go through: the bank would ask the client for that confirmation.

## See also

- [Recording a payment](./recording-a-payment.md)
- [Sending, printing, and downloading invoices](./sending-invoices.md)
