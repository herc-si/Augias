---
title: Electronic invoicing (SUPER PDP)
description: Create your installation's SUPER PDP application, so that companies connect their account in a few clicks.
sidebar_position: 10
---

# Electronic invoicing (SUPER PDP)

This page is for the person who installs Augias. On the hosted service it is already done: follow [Electronic invoicing](../getting-started/electronic-invoicing.md).

Augias sends electronic invoices through [SUPER PDP](https://www.superpdp.tech), a French approved platform (PA/PDP). By default, each company creates an application in its own SUPER PDP account and pastes its client ID and secret into Augias.

If your installation registers its own application with SUPER PDP, companies connect their account instead. They are sent to SUPER PDP, where they sign in or create an account, have the company verified, and give Augias access. They never copy credentials.

This step is optional. With no application configured, the SUPER PDP settings ask each company for its client ID and secret.

## Create the application on SUPER PDP

1. In your SUPER PDP account, create an OAuth application.
2. Set its redirect URL to the SUPER PDP callback of your installation:

   ```text
   https://your-augias-domain.example/electronic-invoicing/super-pdp/callback
   ```

   The path is always `/electronic-invoicing/super-pdp/callback`. The scheme and host must be the public URL of your installation.
3. Leave the scopes empty, and copy the client ID and client secret.

:::info
A sandbox account and a production account are separate on SUPER PDP. Companies connected through a sandbox application land in the sandbox, and their invoices go nowhere real.
:::

## Configure Augias

Set two environment variables, then restart the application:

| Variable | Description |
| --- | --- |
| `AUGIAS_SUPER_PDP_CLIENT_ID` | The client ID of the application. |
| `AUGIAS_SUPER_PDP_CLIENT_SECRET` | The client secret of the application. |

Both must be set for companies to be offered the connection. Leaving either empty brings back the client ID and secret fields.

For the distribution package and source installs, add the values to `.env` at the root of the application:

```ini title=".env"
AUGIAS_SUPER_PDP_CLIENT_ID=your-client-id
AUGIAS_SUPER_PDP_CLIENT_SECRET=your-client-secret
```

:::warning
The tokens of connected companies are encrypted with the application secret (`AUGIAS_APP_SECRET`). If you change that secret, every company has to connect its account again.
:::

## A server outside the European Union

From 20 December 2026, SUPER PDP only accepts calls from IP addresses located in the European Union. If your server is elsewhere, in Switzerland for instance, send those calls through a relay (HTTP proxy) inside the Union:

```ini title=".env"
AUGIAS_SUPER_PDP_PROXY=http://user:password@relay.example.com:3128
```

Only the calls to SUPER PDP go through the relay; the rest of Augias's traffic goes out directly. The exchanges stay encrypted end to end: the relay only sees the name of the server contacted. Restrict it to the destination `api.superpdp.tech` and to your server's address. Leave the variable empty to use no relay.

Check where your outgoing address is located with [MaxMind's tool](https://www.maxmind.com/en/geoip-demo), the one SUPER PDP points to.

## Keep the background worker running

Filing reports, receiving invoices and updating statuses happen every hour, through the [background worker](./distribution-package/cron-job-setup.md). It also keeps connections alive: SUPER PDP disconnects an account left unused for a year.

## Troubleshooting

### SUPER PDP refuses the redirect URL

The redirect URL set on the SUPER PDP application does not exactly match the one Augias sends. Check the scheme, host and path against the public URL of your installation.

### The client ID and secret fields still appear

Both variables must be set and non-empty. After changing them, clear the application cache with `bin/console cache:clear`.
