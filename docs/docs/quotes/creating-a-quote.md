---
title: Créer un devis
description: Établir un devis dans Augias et l'envoyer à un client.
sidebar_position: 1
---

# Créer un devis

Pour créer un devis, ouvrez `Ventes` → `Devis` dans le menu latéral, puis cliquez sur `Créer un devis`. Vous pouvez aussi partir de la fiche d'un client, avec `Créer un devis`.

## Choisir le client

Indiquez à qui s'adresse le devis :

- `Client existant` : choisissez un client dans la liste.
- `Nouveau client` : créez-le sur place. Indiquez son nom, s'il s'agit d'une entreprise ou d'un particulier (avec son SIRET pour une entreprise), puis le nom et l'adresse e-mail du contact. Le client est enregistré avec le devis.

Les contacts du client cochés sous `Envoyer le devis à :` recevront le devis par e-mail.

## Numéro, objet et validité

Le devis reçoit son numéro dès sa création. C'est le suivant dans la série des devis, `DEV-0001-2026` par défaut (voir [Numérotation des documents](../invoices/numbering.md)). Si un autre devis a pris ce numéro pendant la saisie, le vôtre reçoit le suivant et un message vous le dit.

L'`Objet` dit en quelques mots sur quoi porte le devis. Il s'affiche au-dessus des lignes.

`Valable jusqu'au` fixe la durée de l'offre. Passé cette date, le client ne peut plus accepter le devis depuis son lien, et le PDF l'indique. Laissé vide, le devis reste valable jusqu'à la réponse du client. Pensez à accorder cette date avec vos conditions, si elles mentionnent une durée de validité.

## Lignes

Un devis compte au moins une ligne. Cliquez sur `Ajouter un article` pour en ajouter. Chaque ligne comprend une description, un prix, une quantité, une unité et une taxe, comme sur une facture (voir [Créer une facture](../invoices/creating-an-invoice.md#lignes)). Les totaux se mettent à jour pendant la saisie.

Le champ `Remise` s'applique au devis entier, en pourcentage ou en montant.

## Conditions et notes

Dépliez `Conditions & Notes` en bas du formulaire :

- `Conditions` : ce que le client doit savoir (délai de paiement, acompte, rétractation…). Ce texte figure sur le devis. Un nouveau devis s'ouvre avec vos [conditions par défaut](../invoices/default-terms.md), celles des professionnels ou celles des particuliers selon le client.
- `Notes` : pour vous seul, elles ne figurent pas sur le devis.

## Enregistrer

En bas du formulaire :

| Bouton | Effet |
| --- | --- |
| `Enregistrer comme brouillon` | Enregistre le devis au statut **Brouillon**. Vous pourrez encore le modifier. |
| `Enregistrer et envoyer au client` | Envoie le devis par e-mail aux contacts choisis. Il passe **En attente**. |
| `Finaliser sans envoyer` | Dans le menu à côté du bouton d'envoi : le devis passe **En attente** sans que le client reçoive quoi que ce soit. Vous l'enverrez plus tard avec `Envoyer au client`. |

L'e-mail contient le devis en PDF et un lien pour le consulter en ligne. Le client peut y répondre directement, voir [Suivre un devis](./following-up-a-quote.md).

:::info
L'envoi demande une adresse e-mail vérifiée. Tant que la vôtre ne l'est pas, le bouton d'envoi est désactivé.
:::

## Voir aussi

- [Suivre un devis](./following-up-a-quote.md)
- [Factures d'acompte](../invoices/deposit-invoices.md)
- [Conditions par défaut](../invoices/default-terms.md)
