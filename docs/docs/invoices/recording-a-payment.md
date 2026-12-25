---
title: Enregistrer un paiement
description: Noter le règlement d'une facture, en entier ou en partie, et suivre ce qui reste à encaisser.
sidebar_position: 5
---

# Enregistrer un paiement

Quand un client vous règle par virement, chèque ou espèces, enregistrez le paiement sur sa facture : son solde baisse, et la facture passe au statut **Payée** une fois réglée en entier.

## Enregistrer le règlement

1. Ouvrez la facture, finalisée ou en retard.
2. Cliquez sur `Enregistrer un paiement`.
3. Choisissez le moyen de paiement : `Espèces` et `Virement bancaire` existent dès la création de l'entreprise.
4. Saisissez le `Montant du paiement`. Il est prérempli avec le solde : pour un règlement partiel, saisissez la somme reçue.
5. Indiquez `Payé le` : le jour où l'argent est arrivé, aujourd'hui par défaut. C'est la date retenue dans vos livres ; elle ne peut pas être dans le futur.
6. Au besoin, ajoutez une `Référence` (numéro de chèque, libellé du virement) et des `Notes`, qui ne sont visibles que de vous.
7. Validez.

Pour un règlement partiel, la facture reste **En attente** avec le solde restant ; vous enregistrerez la suite de la même façon.

:::info
Le montant ne peut pas dépasser le solde de la facture. Un trop-perçu se gère en [crédit client](../managing-clients/client-credit.md).
:::

## Avoirs et crédit client

Si le client a des avoirs ouverts, la page de paiement propose `Utiliser les avoirs` : chaque avoir est imputé sur la facture et garde trace de ce qu'il a réglé. Enregistrez ensuite le paiement de ce qui reste. Voir [Avoirs](./credit-notes.md#régler-un-avoir).

Le moyen `Crédit` utilise le [crédit client](../managing-clients/client-credit.md), par exemple les paiements d'une facture annulée.

:::warning
Si votre entreprise est assujettie à la TVA, le paiement d'un particulier ne peut être enregistré que si votre comptabilité est tenue dans Augias (CGI, art. 286). Voir [Mettre en place la comptabilité](../accounting/setting-up-accounting.md).
:::

## La liste des paiements

Le menu `Paiements` liste tous les paiements reçus, avec en tête le `Total reçu`, les paiements de `Ce mois-ci`, ceux `En attente` et ceux qui ont `Échoué`. Pour chaque paiement : N° de facture, Client, Moyen, Statut, Date de règlement, Message, Montant et date de création.

## Voir aussi

- [Proposer le paiement en ligne](./online-payments.md)
- [Les statuts d'une facture](./invoice-statuses.md)
- [Relances de paiement](./payment-reminders.md)
