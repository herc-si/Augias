---
title: Your subscription
description: Choose a plan, change plans, manage the payment method and cancel on the hosted service.
sidebar_position: 3
---

# Your subscription

On the hosted service, each company has its own subscription. It is managed in `Settings` → `Subscription`.

## The Subscription page

The `Current plan` box shows:

- the plan and its price, with a status badge: `Trial`, `Subscribed`, `Active`, `Past due`…;
- the start date;
- depending on the case, `Trial ends`, `First payment` or `Next renewal`.

At the bottom of the box are three buttons: `Change plan`, `Manage payment method` and `Cancel subscription`.

## Plans

The plan sets your quotas (invoices per month, users, companies covered) and the features available: online payments, recurring invoices, automated reminders, built-in assistant, API, and so on. The `Change plan` page shows what each plan includes. Electronic invoicing is included in every plan.

Each plan is paid monthly or yearly. Yearly costs less: the page shows the saving.

When a feature isn't part of your plan, its page says so and offers the plan that includes it.

## During the trial

A new account starts with a 30-day trial of the Découverte plan, no card needed. The page shows the days left. The trial also comes with 20 questions to the [built-in assistant](../ai/assistant.md), which the Découverte plan does not have afterwards.

To subscribe, click `Change plan`, choose a plan and its billing period, then save your payment method on Stripe's secure payment page. Augias first asks for your SIREN if you haven't entered it yet: the subscription invoice is made out to your company.

Subscribing during the trial doesn't cut it short: the first payment is taken when it ends. The badge turns to `Subscribed`, and the `First payment` date is shown.

:::info
Until a payment method is saved, electronic invoicing can't be connected. Everything else is available.
:::

### When the trial ends

Without a subscription, the application closes at the end of the trial and shows `Your trial has ended`. Exporting your data stays open. Choose a plan to get back in: your data is untouched.

## Changing plans

Click `Change plan`, pick the billing period (`Monthly` or `Yearly`), then the plan. Augias sums up what changes before you confirm.

- **A higher plan** takes effect immediately. The prorated amount for the current period is charged straight away, less what is left of your current plan.
- **A lower plan**, such as going from yearly to monthly, applies at the end of the period already paid. Nothing is charged until then. A `Plan change scheduled` banner shows the date, with a `Cancel change` button.

## Payment method and invoices

`Manage payment method` opens Stripe's customer portal, where you replace your card.

Each payment comes with an invoice from HERC SI, the publisher of the service, made out to your company. It is sent to you as an electronic invoice.

### Payment declined

If a payment is declined, a `Payment declined` banner appears. Stripe retries over the following days, and you keep access meanwhile. Click `Change card` to update your payment method and avoid an interruption.

## Cancelling

As with everything about the subscription, only the company's owner can cancel. Click `Cancel subscription`, then confirm.

- The subscription stays active until the end of the period already paid. Nothing more is charged, and the current period isn't refunded.
- During the trial, the subscription ends with the trial and nothing is charged.
- Until the subscription ends, you can change your mind with `Resume subscription`.

### After the subscription ends

The application is no longer accessible, but your data stays available for export for ninety days, time to get it back or subscribe again. Before it is deleted, you are given a full archive of your company: invoices and credit notes as PDFs, receipts and accounting entries.

:::warning
After that, the data is deleted for good, invoices included. You must keep your invoices for 10 years: [export them](../using-augias/exporting-data.md) before they are deleted.
:::

## Several companies

A plan that covers several companies also applies to the companies you create afterwards, while there is room. Each keeps its own data. A company covered by another's subscription says so on its `Subscription` page; that subscription is managed from the company that holds it.

Such a plan is for someone who manages these companies themselves: their own, or their clients'. Independent businesses can't share it to split the price: each takes its own plan.

Do you manage more of them, as an accounting firm does? [Ask for a plan that fits](https://www.herc-si.fr/#contact), saying how many companies you have.

### Managing only your clients' companies

You do the invoicing of craftspeople or small businesses, and your own company's is done elsewhere? During the setup, when asked `What do you want to manage in Augias?`, choose `Only my clients' companies`.

- Your company is there for the subscription: the invoices from Augias are in its name. It has no invoices or books, and **does not count** among the companies of the plan. With Agence, you therefore manage 5 client companies.
- You land on `My client companies`, where you add and open each company.
- During the trial, you can create one client company. For more, choose the Agence plan.

To manage your own company too later on, click `Manage my company too`: it then takes a place in the plan. The other way round, a company that is still empty is switched to this mode from its `Subscription` page.

:::warning
Subscribe with your own company, not a client's: the invoices from Augias would be in their name, and the subscription would leave with them.
:::

### Your accountant runs your company

An accounting firm can create your company under its subscription and invite you to it. Ask for the `Administrator` role: it is what lets you take the company over if the firm's subscription ends.

**The firm hands ownership over to you.** Its subscription still covers the company for 30 days. Nothing changes for you until then. The date is shown at the top of every page and sent to you by email. On the `Subscription` page, click `Choose a plan` before that date.

**The firm's subscription ends.** The company stays open for 30 days if it has an administrator other than its owner. The administrators are told by email. On the `Subscription` page, one of them clicks `Take over this company`. They become its owner and choose a plan. The former owner stays on as an administrator. They get an email, as do the other administrators.

If the firm is still on its trial, these 30 days don't apply: the company closes when the trial ends.

After that, the company closes, but you can still choose a plan and export your data until it is deleted.

## Related

- [Creating your account](./signing-up.md)
- [Exporting data](../using-augias/exporting-data.md)
- [Terms and conditions](/legal/conditions-generales) (in French)
