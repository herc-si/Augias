---
title: Client list
description: Browse, search, filter, and archive clients in Augias.
sidebar_position: 1
---

# Client list

The `Clients` page (`Clients` in the sidebar, or `/clients`) is the entry point for everything client-related — viewing the list of clients you bill, finding a specific client, and archiving the ones you no longer work with.

![The Clients list with stats row, Active/Archived tabs, and a populated grid](/img/en/managing-clients/client-list-active.png)

## What's on the page

The top row shows four at-a-glance stats for the current company:

- `Active Clients` — count of clients you currently bill.
- `Archived Clients` — count of clients you've archived.
- `Total Contacts` — sum of contacts across all clients.
- `Outstanding Balance` — total unpaid amount across all your clients' invoices.

Below the stats are two tabs:

- `Active` — clients available for new quotes and invoices.
- `Archived` — clients hidden from quote/invoice creation but kept for historical records.

Each tab shows its own grid with the same columns: `Name`, `Role`, `Total Balance`, `Outstanding Balance`, and `Created`. The list is searchable (search box above the grid), and you can filter by currency or by date range using the `Filters` button on the right. Click the column-toggle icon next to it to hide or show columns, including `Website` and `Currency`, which start hidden.

Click a row to open the client's page. The two icons at the right of every row are `View` (eye icon) — opens the client's detail page — and `Edit` (pencil icon) — opens the same form used to create the client.

## On a phone

The table gives way to one line per client: the name, what you have invoiced and, where there is any, what is left unpaid. Tap the line to open the client; the `⋮` menu lets you edit, archive or delete. The checkboxes, the sorting and the column choice are only offered on a wider screen. Every list in Augias follows this layout.

## Creating a client

Click `Add Client` at the top right. See [Creating a client](./create-new-client.md) for the full form walkthrough.

## Archiving a client

Archiving keeps a client's history (quotes, invoices, payments, contacts, addresses) but hides them from the list of clients you can pick when creating new quotes or invoices.

1. On the `Active` tab, tick the checkbox next to one or more clients in the list.
2. Click the `Archive` batch action that appears in the toolbar above the grid.

Archived clients move to the `Archived` tab. They no longer count toward the `Active Clients` stat, and they don't appear in the client picker on new quotes/invoices. Their recurring invoices stop going out for as long as they are archived.

:::info
Archiving is a soft action — nothing is deleted. You can restore an archived client at any time, and all their invoices, quotes, and payments remain visible from the dashboard and reports.
:::

## Restoring an archived client

Switch to the `Archived` tab, tick the client(s), and use the `Activate` batch action. The clients move back to `Active` and become available for new work again.

## Deleting a client

Deletion is permanent and available from both the `Active` and `Archived` tabs — you don't need to archive a client before deleting them.

1. Tick the client(s) to remove on either tab.
2. Click the `Delete` batch action.

:::danger
Deleting a client is fully cascading: every quote, invoice, recurring invoice, payment, contact, address, and credit balance attached to the client is permanently deleted along with the client record. The client and all their history disappear from the dashboard, reports, and totals.

If you want to stop billing a client but keep their history for reporting and tax purposes, **archive** them instead. Only delete when you're certain you don't need any record of the relationship.
:::
