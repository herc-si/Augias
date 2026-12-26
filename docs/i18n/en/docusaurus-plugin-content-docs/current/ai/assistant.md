---
title: Built-in assistant
description: Ask about your business by text or voice, and have Augias's assistant prepare quotes, invoices and records for you.
sidebar_position: 1
---

# Built-in assistant

The assistant answers questions about your company and prepares changes when you ask. Every change is shown to you before it is made.

## Opening the assistant

Click `Assistant` in the top bar. On a phone, tap the round button at the bottom right of the screen.

A window opens over the page. It stays open as you move from page to page, with the conversation and whatever you were typing. To close it, click the cross or press Escape.

Type your question and press Enter, or click `Ask`. Use Shift+Enter for a new line. `New conversation` clears the exchange and starts again.

## Turning the assistant on

The assistant starts off. Only the company's **owner** can turn it on: the first time they open it, they are told what is sent and to whom, then click `Turn the assistant on`.

Other members see "The assistant is not turned on for this company" until the owner has done so. The owner can turn it off at any time with the `Turn the assistant off` link under the input. This applies to the whole company and clears the current conversation.

:::info
Your questions, the company data needed to answer them (clients, documents, amounts) and the text of the [supplier PDF invoices](../accounting/supplier-invoices.md#from-an-ordinary-pdf) you import are processed by Scaleway's AI service in Paris. Scaleway does not use them to train the models, and the model makers have no access to them. See the [privacy policy](/legal/politique-de-confidentialite) (in French).
:::

## Asking a question

The assistant reads the open company's data to answer. A few examples:

- "Who owes me money, and since when?"
- "What is my turnover this quarter?"
- "Which e-invoices did I receive this week?"
- "What do I still owe my suppliers?"
- "How much is left this year, after purchases and contributions?"

It follows your role in the company: it reads nothing you could not open yourself.

## Asking how to do something

The assistant also searches this documentation. Ask it for example:

- "How do I cancel an invoice I have already sent?"
- "Where do I change the logo on my invoices?"
- "What does the Overdue status mean?"

It answers from the pages it finds and gives the link to the one it used. If the documentation does not cover it, it says so.

On the hosted service, if you ask for something your plan does not include, or a limit is reached, it tells you and gives the link to the plans.

## Working out a sum

The assistant also works out the sums of a job or a quote: measurements, an area, how many rolls or tins to order, a selling price from a purchase price and a margin. For example: "Pool of 8 m by 4, 1.20 m to 1.80 m deep, rolls of 1.65 m by 25 m, 10 % waste: how many rolls? Purchase price €600 a roll, markup 1.4."

Under its answer, a **Détail du calcul** (working) lists every step ("fond : 8 × 4 = 32"), so you can check where each figure comes from. It also says what it counted or left out. The figures come from you or from the catalogue: when it lacks a measurement, the size of a roll or what you want counted (the water or the lining), it asks you rather than guessing. If you tell it to go on without, it takes a usual value and presents it as an assumption to confirm.

For a selling price, it takes the product's own from the catalogue. For an item without one, it applies your **usual markup**: a coefficient (1.4 for 40 % more) set in **Settings → Quotes → Usual markup**. Without it, it asks you for the coefficient.

:::warning
The assistant is an AI model: it can be wrong. Check an important figure on the matching screen before relying on it.
:::

## Checking the setup

Ask "Is my company set up properly?" or "Am I ready to invoice?". The assistant goes through your settings one by one: name, address, SIREN, SIRET, VAT number, contact details, logo, currency, IBAN, regime and VAT, numbering, default terms, payment methods and electronic invoicing. It says first what is missing, then what is advised, each with a link to the screen where it is set.

When your SIREN or SIRET is set, it also compares your settings with the French [companies register](https://annuaire-entreprises.data.gouv.fr/): the establishment exists and is trading, the SIRET belongs to the SIREN, the name, postcode and town match, the VAT number is the one the SIREN gives, the activity start date is the same. For a sole trader in partial diffusion, the name and street are not public: the assistant says so rather than calling them wrong. It does not correct your identity itself: the **Electronic invoicing** screen takes it from the register.

## Making a change

Ask for what you want done, for example "Add Consulting to the catalogue at €80 an hour" or "Create a quote for Dupont, 3 hours of consulting". Before creating anything, the assistant shows a card detailing what will be done: the client's name, every line, the amounts, the unit.

- `Confirm` makes the change, then the assistant reports on it.
- `Cancel` does nothing.
- Asking something else leaves the proposed change unmade.

One request, one card: if you ask for several things at once (a category, an item, a client and their quote, for example), the card lists them all with their details, and one confirmation makes them all. Nothing is created before. The assistant can:

- create, change or duplicate a quote or an invoice, turn a quote into an invoice, create a deposit invoice: documents it creates stay drafts;
- add or change a catalogue item or a category;
- create or change a client, a supplier or a contact, add an address or a tax identifier;
- send a quote, an invoice or a reminder, record a payment;
- enter a purchase as a draft, confirm it, record its payment to the supplier. For example: "Enter a €120 purchase from Papeterie Martin, invoice F-118 of 2 December";
- prepare or change a draft [credit note](../invoices/credit-notes.md), full or partial, then issue or send it. A credit note never exceeds what was invoiced;
- enter a [supplier's credit note](../accounting/supplier-invoices.md), and change it while it is a draft;
- delete a draft (invoice, quote, credit note, purchase), or a client or supplier **with no document at all**;
- change the company's contact details (e-mail, phone, address), its currency, IBAN, BIC and bank name, the default terms of invoices and quotes, the usual markup. The SIRET, VAT number, logo, regime, VAT, numbering and electronic invoicing are set on their own screens: the assistant gives you the link.

If a client already has that name, the assistant uses that record; tell it if this is someone else. Nor does it make again a quote or an invoice identical to a draft less than an hour old: ask it to duplicate the draft if you want a copy.

Sending, a payment, issuing a credit note, confirming a purchase, a deletion or a change to the company's settings are not mixed with other changes: they have a card of their own. Several of the same kind, such as three reminders or three drafts to delete, go on one card. A deletion is final: the card says which documents or records it is about. A purchase whose invoice is [already recorded](../accounting/supplier-invoices.md#an-invoice-already-recorded) is refused.

It deletes nothing else, does not set off or refund a credit note, does not answer your suppliers, and does not touch tax rates or the books: it explains how to do it in Augias. A member whose role does not allow changing documents, such as an accountant, cannot have the assistant change anything, even by confirming. Only the owner and administrators can have it change the company's settings.

:::tip
Look at the amounts on the card above all: that is where a misunderstanding shows, such as €0.80 instead of €80.
:::

## Speaking to the assistant

Tap the microphone button next to `Ask`, speak, then tap it again to finish. Your question is written out and sent automatically. A recording stops by itself after 30 seconds.

The first time, your browser asks permission to use the microphone. Speech is transcribed by Scaleway in Paris, like typed questions; HERC SI does not keep the recording. A change asked for by voice also goes through the confirmation card.

## Questions per month

On the hosted service, each plan includes a number of questions per month for the company. Reading a supplier's PDF invoice counts as one question. The count is shown under the input, for example "12 / 200 questions this month". Once it is reached, the assistant says so and is back on the first day of the next month. The Découverte plan does not include the assistant.

During the 30-day trial, you have 20 questions in all to try it, for example "3 / 20 questions with the trial". They do not start over with a new month. To go on afterwards, choose the Solo plan or above.

## Self-hosted

The assistant only appears once the administrator has configured it: nothing goes to a third-party service otherwise. There is no question limit. It is set with environment variables, like any Augias variable (the `.env` file at the application root for the distribution package):

| Variable | Purpose |
|---|---|
| `AUGIAS_ASSISTANT_BASE_URL` | The address of an OpenAI-compatible API, without `/chat/completions`: Scaleway, Infomaniak, Mistral, or a local model served by Ollama. |
| `AUGIAS_ASSISTANT_API_KEY` | That API's key. |
| `AUGIAS_ASSISTANT_MODEL` | The model's name. It must be able to call tools and, to read PDF invoices, to answer in a JSON schema. |
| `AUGIAS_ASSISTANT_TRANSCRIPTION_URL` | Optional: the full address of an OpenAI-compatible transcription service (`…/audio/transcriptions`). Without it, there is no microphone. |
| `AUGIAS_ASSISTANT_TRANSCRIPTION_MODEL` | The transcription model, for example `whisper-large-v3`. |

The microphone only works over HTTPS: browsers do not allow it elsewhere.

## See also

- [MCP server](./mcp-server.mdx): connect an outside AI agent, such as Claude, to Augias.
