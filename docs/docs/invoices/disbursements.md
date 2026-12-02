---
title: Refacturer des débours
description: Refacturer à l'euro près une somme avancée pour un client, sans qu'elle compte dans votre chiffre d'affaires.
sidebar_position: 13
---

# Refacturer des débours

Un débours est une somme que vous payez au nom et pour le compte de votre client, puis que vous lui refacturez à l'euro près : une taxe, des frais de dossier, un billet acheté à son nom. Ce n'est pas une vente : il n'entre ni dans votre chiffre d'affaires, ni dans la base de TVA.

:::warning
Pour être un débours, la dépense doit être faite sur mandat du client, la facture du fournisseur doit être établie **à son nom**, et vous refacturez exactement le montant payé (CGI, art. 267-II-2°). Sinon, c'est une vente comme une autre : facturez-la sur une ligne ordinaire.
:::

## Ajouter un débours sur une facture

Dans le formulaire de facture, ajoutez une ligne pour la somme avancée et cochez `Débours`. La ligne ne porte aucune taxe (`Pas de taxe sur un débours`), et elle n'entre ni dans la remise en pourcentage ni dans les taxes de la facture.

Une même facture peut mêler vos honoraires et des débours.

## Joindre le justificatif

Une fois la facture enregistrée, sa fiche affiche le cadre `Note de débours`. Pour chaque ligne de débours, joignez la facture du fournisseur avec `Joindre` (un PDF ou une image, 10 Mo au plus). Elle part avec l'e-mail de la facture, et le client la retrouve sur sa copie en ligne.

Tant que le justificatif manque, la fiche rappelle que, sans lui, le débours compte comme une vente. Un justificatif se retire tant que la facture est modifiable ; ensuite, joignez le bon document à côté.

## Ce que reçoit le client

Les débours ne figurent pas sur la facture elle-même : ils sont repris sur une **note de débours** à part, numérotée d'après la facture (`ND-` suivi du numéro de la facture). La facture renvoie à la note et rappelle le montant avancé. La note part avec l'e-mail de la facture, se télécharge depuis la fiche avec `Note de débours (PDF)`, et s'affiche sur la copie en ligne du client.

La facture électronique ne transmet que les honoraires : la note de débours n'est pas une facture et ne passe pas par la plateforme. Une facture qui ne porte que des débours reste à 0 et n'est pas envoyée électroniquement.

## Le paiement

Le client règle facture et note en un seul paiement, que vous enregistrez sur la facture. Dans vos livres, la part des débours est retirée de la recette, et le libellé de l'écriture indique le montant retiré. Un paiement partiel est réparti au prorata entre honoraires et débours.

## Voir aussi

- [Créer une facture](./creating-an-invoice.md)
- [Enregistrer un paiement](./recording-a-payment.md)
- [Vos livres](../accounting/your-books.md)
