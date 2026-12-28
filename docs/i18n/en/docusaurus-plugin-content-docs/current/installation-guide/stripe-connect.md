---
title: Card payments (Stripe Connect)
description: Connect your installation to Stripe Connect, so that companies open their Stripe account from Augias, with no key to copy.
sidebar_position: 11
---

# Card payments (Stripe Connect)

This page is for the person who installs Augias. To take card payments, see [Taking payments online](../invoices/online-payments.md).

By default, each company pastes the key of its own Stripe account. If your installation is a Stripe Connect platform, companies open their account on Stripe's site instead, from Augias, and copy no key.

This step is optional. For a single company, the key is simpler.

## What it does

- Each company has its own Stripe account, in France and in euros. Its clients' money goes there directly.
- The company pays Stripe's fees. Your installation takes no commission.
- The account is an Express one: the company signs in with a code received by text message or e-mail, without a password.
- The company refunds its clients from the credit note, in Augias, or from its Stripe dashboard, where it also handles disputes.

## Connect the installation

1. In your Stripe account, enable [Connect](https://dashboard.stripe.com/connect) and fill in your platform profile.
2. Copy that account's secret key, or create a restricted key with write access to accounts and account links (Accounts v2), "Checkout Sessions" and "Charges and Refunds", and read access to "PaymentIntents".
3. Give it to Augias through an environment variable:

   ```text
   AUGIAS_STRIPE_CONNECT_KEY=sk_live_…
   ```

4. Clear the application cache with `bin/console cache:clear`.

The `Continue with Stripe` button then appears in the `Stripe Checkout` window. With a test key (`sk_test_…`), Augias warns that no real payment will go through.

:::warning
This key acts for every connected company. If you remove it, their clients can no longer pay by card.
:::
