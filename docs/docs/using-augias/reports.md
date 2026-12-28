---
title: Consulter les rapports
description: "La balance âgée, le chiffre d'affaires par client, les ventes et achats et le relevé de compte : qui vous doit quoi, ce que chaque client vous a rapporté et ce qu'il vous reste."
sidebar_position: 8
---

# Consulter les rapports

La page `Rapports`, dans le menu, répond à trois questions : qui vous doit de l'argent et depuis quand, ce que chaque client vous a rapporté sur une année, et ce qu'il vous reste une fois vos achats payés. Les chiffres sont lus directement dans vos factures, vos avoirs et vos paiements : ils sont à jour à chaque ouverture de la page.

## Balance âgée

L'onglet `Balance âgée` liste, client par client, ce qui reste à payer sur vos factures émises, réparti selon le retard de chaque facture sur son échéance :

| Colonne | Ce qu'elle contient |
|---|---|
| `Non échu` | Les factures dont l'échéance n'est pas passée, ou qui n'ont pas d'échéance. |
| `1 à 30 j de retard`, `31 à 60 j de retard`, `61 à 90 j de retard` | Les factures en retard, selon le nombre de jours écoulés depuis l'échéance. |
| `Plus de 90 j` | Les retards les plus anciens, affichés en rouge. |
| `Total` | Tout ce que le client vous doit. |

Le client qui vous doit le plus est en tête. Cliquez sur son nom pour ouvrir sa fiche et retrouver les factures concernées.

:::info
Seul le reste à payer compte : une facture réglée en partie n'apparaît que pour son solde. Les brouillons et les factures payées n'apparaissent pas.
:::

## Chiffre d'affaires par client

L'onglet `Chiffre d'affaires par client` porte sur une année civile, à choisir parmi les quatre dernières.

| Colonne | Ce qu'elle contient |
|---|---|
| `Factures` | Le nombre de factures émises dans l'année. |
| `Facturé HT` | Leur montant hors taxes et hors débours. |
| `Avoirs HT` | Les avoirs émis dans l'année, sur la même base. |
| `Net HT` | Le facturé moins les avoirs. Les clients sont classés sur cette colonne. |
| `Encaissé TTC` | Les paiements reçus dans l'année, toutes taxes comprises. |

Une facture compte pour l'année de sa date de facture, un paiement pour l'année où il a été enregistré. Les brouillons et les factures annulées ne comptent pas, et un règlement imputé sur le [crédit du client](../managing-clients/client-credit.md) n'est pas un encaissement.

:::note
Si vous facturez dans plusieurs devises, chaque rapport affiche un tableau par devise : des montants en devises différentes ne sont jamais additionnés.
:::

## Ventes et achats

L'onglet `Ventes et achats` répond à « qu'est-ce que j'ai vraiment gagné ? » : mois par mois, sur une année civile, ce que vous avez vendu, ce que vous avez dépensé, ce que vous devez sur vos ventes, et ce qu'il vous `Reste`, avec le total de l'année. Un reste négatif est affiché en rouge.

Deux bases de calcul au choix :

| Base | Ventes | Achats |
|---|---|---|
| `Selon les paiements` | L'argent reçu de vos clients, à la date du paiement, remboursements d'avoirs déduits. | L'argent payé à vos fournisseurs, à la date du paiement, remboursements reçus déduits. |
| `Selon les factures` | Les factures émises, payées ou non, à leur date, avoirs déduits. | Les achats reçus, à la date de la facture du fournisseur, avoirs déduits. |

Une facture pas encore payée apparaît `Selon les factures`, pas `Selon les paiements`. `Selon les paiements` est la base d'une micro-entreprise et celle de votre compte en banque : c'est celle qui s'ouvre par défaut.

Les ventes sont comptées hors taxes et hors débours. Un paiement compte pour la part hors taxes de sa facture. Les brouillons et les documents annulés ne comptent pas.

La colonne `Achats et frais` reprend vos factures fournisseurs et les dépenses que vous avez saisies vous-même dans vos livres (un billet de train, un abonnement sans facture dans Augias). Elle les compte hors de la TVA que vous récupérez ; [en franchise de TVA](../accounting/supplier-invoices.md#en-franchise-de-tva), vous ne la récupérez pas, et ils sont comptés tels que payés.

La colonne `Frais Stripe` apparaît dès que Stripe a gardé des frais sur les paiements de vos clients, au jour de chaque paiement. La facture que Stripe vous adresse porte sur le même argent : quand vous l'enregistrez dans vos achats, Augias la retire de la colonne `Achats et frais`, à hauteur des frais déjà comptés, et l'écrit sous le tableau. Il la reconnaît au nom du fournisseur, qui doit contenir « Stripe ».

Pour une facture de Stripe qui porte sur un autre service, décochez `Cette facture correspond aux frais Stripe déjà comptés` sur l'achat : elle compte alors en entier. Si elle regroupe les frais et un autre service, laissez la case cochée : seuls les frais déjà comptés sont retirés. La case n'apparaît que lorsque le fournisseur est Stripe, et se corrige à tout moment avec `Modifier` dans la liste des achats, même une fois l'achat payé ; elle existe aussi sur une dépense saisie à la main dans vos livres. Une ligne de banque payée à Stripe compte toujours en entier, puisque Stripe retient ses frais avant de vous verser l'argent.

La colonne `Cotisations et impôt` apparaît dès que vos [déclarations](../accounting/declaring-your-turnover.md) vous coûtent quelque chose :

| Ce qui est compté | D'où vient le montant |
|---|---|
| Cotisations sociales, contribution à la formation et versement libératoire de chaque période | La déclaration que vous avez transmise ; tant qu'elle ne l'est pas, ce qu'Augias calcule sur les ventes déjà enregistrées, marqué `(estimé)`. |
| En franchise de TVA, la TVA due sur les services achetés à l'étranger | La déclaration de TVA de la période : vous la payez sans pouvoir la récupérer. |

Le montant d'une période est réparti sur ses mois selon leurs ventes, puisque c'est sur elles qu'il est dû, même si vous le payez une fois la période finie. Sous le tableau, la ligne `dont … estimés` donne la part qui n'est pas encore déclarée.

:::note
L'impôt sur le revenu sans versement libératoire n'est pas compté : il dépend de tout votre foyer. La TVA d'une entreprise qui y est soumise ne l'est pas non plus : elle n'est ni une vente ni une dépense.
:::

Le tableau de bord reprend les totaux de l'année en cours dans la carte `Ventes et achats`, calculés selon les paiements.

## Relevé de compte d'un client

Le relevé de compte liste, pour un client, tout ce qui a fait varier ce qu'il vous doit, par date, avec le solde après chaque ligne. Ouvrez la fiche du client, puis le menu `⋮` et `Relevé de compte`.

| Mouvement | Effet sur le solde |
|---|---|
| Facture émise | Augmente ce que le client vous doit (`Débit`). |
| Paiement reçu | Le diminue (`Crédit`), quel que soit le moyen de paiement. |
| Avoir émis | Le diminue (`Crédit`). |
| Remboursement d'un avoir | L'augmente de nouveau (`Débit`). |

Choisissez `Tout` pour l'historique complet, ou une année : le relevé commence alors par le `Solde reporté`, ce qui était dû avant le 1er janvier. Un solde négatif signifie que vous devez de l'argent au client.

`Télécharger en PDF` produit le relevé à vos couleurs, à joindre à une relance ou à envoyer en fin d'année.

:::info
Les brouillons et les factures annulées n'apparaissent pas. Un avoir imputé sur une facture n'a pas de ligne à part : il a déjà diminué le solde au moment où il a été émis.
:::

## Exporter

Le bouton `Exporter en CSV` télécharge le rapport affiché, prêt à ouvrir dans un tableur.

## Voir aussi

- [Exporter vos données](./exporting-data.md)
