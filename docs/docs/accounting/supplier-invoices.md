---
title: Enregistrer les factures fournisseurs
description: Enregistrer les factures et les avoirs de vos fournisseurs, saisis à la main ou lus dans leur fichier.
sidebar_position: 6
---

# Enregistrer les factures fournisseurs

Enregistrez les factures de vos fournisseurs pour connaître ce que vous devez et la TVA que vous pouvez déduire. Dans le menu latéral, ouvrez `Facturation`, cliquez sur `Factures d'achat`, puis sur `Ajouter une facture`.

Les factures que vos fournisseurs envoient par la plateforme de facturation électronique arrivent seules, sans rien à saisir. Pour les autres, importez le fichier du fournisseur ou saisissez la facture.

## Depuis un fichier Factur-X

Beaucoup de fournisseurs envoient déjà un PDF `Factur-X` : un PDF d'apparence ordinaire qui contient les données de la facture.

1. En haut de la page `Ajouter une facture`, dans le cadre `Importer la facture du fournisseur`, choisissez le PDF du fournisseur (ou le fichier XML de la facture seul).
2. Cliquez sur `Importer`.

Augias lit dans la facture elle-même le fournisseur, le numéro, les dates d'émission et d'échéance, le total et la TVA ; rien n'est deviné. Le fournisseur est retrouvé par son SIREN ou son numéro de TVA, puis par son nom, ou créé.

La facture s'ouvre en brouillon pour que vous la vérifiiez, avec le fichier joint. Enregistrez-la, puis validez-la comme toute facture fournisseur. Le fichier du fournisseur reste accessible depuis la page de la facture, avec `Voir la facture du fournisseur`.

## Depuis un PDF ordinaire

Si l'[assistant](../ai/assistant.md) est activé pour votre entreprise, le même cadre lit aussi les PDF qui ne sont pas des Factur-X. Choisissez le fichier et cliquez sur `Importer`.

L'assistant cherche dans le texte du PDF le fournisseur, le numéro, les dates, le total et la TVA. Augias ne garde que ce qui est bien écrit dans la facture : une valeur introuvable reste vide, à vous de la compléter. La facture s'ouvre en brouillon, avec le fichier joint.

:::warning
L'assistant peut se tromper, par exemple prendre un montant pour un autre. Comparez le brouillon avec le fichier avant d'enregistrer.
:::

Le texte du PDF est envoyé au service d'IA de l'assistant, et chaque lecture compte pour une question du mois. Un Factur-X, lui, est lu par Augias sans rien envoyer.

Un scan ou une photo ne contient pas de texte et ne peut pas être lu : saisissez la facture à la main et joignez-y le fichier.

## La fiche du fournisseur

À l'import, Augias complète la fiche du fournisseur, sans toucher à ce qui y est déjà :

- **fournisseur français** : avec le SIREN, le SIRET ou le numéro de TVA écrit sur la facture, Augias cherche l'entreprise dans l'annuaire de l'État et reprend son SIRET, son numéro de TVA et son adresse. Si la facture ne donne que le SIREN, ce sont ceux du siège ;
- **fournisseur étranger** : le numéro de TVA et l'adresse viennent de la facture. Il n'a pas de SIRET.

Une facture reçue par la plateforme de facturation électronique complète aussi la fiche d'un fournisseur français, avec l'annuaire de l'État. S'il ne répond pas, la facture arrive quand même, et la fiche se complète à la facture suivante.

La fiche d'un fournisseur qui est aussi votre client n'est pas modifiée.

## Une facture déjà enregistrée

Si vous importez une facture déjà enregistrée, Augias ne crée pas de second achat : il ouvre celui qui existe. Une facture est reconnue à son fournisseur, son numéro et sa date. Augias joint le fichier si l'achat n'en avait pas et complète la fiche du fournisseur ; les montants de l'achat ne changent pas.

À la saisie à la main, l'achat est enregistré, et sa page vous avertit qu'un autre porte le même numéro, avec un lien pour le voir. Si c'est la même facture, supprimez l'un des deux s'il est en brouillon, sinon annulez-le.

Un achat annulé ne compte pas : sa facture peut être importée de nouveau.

## Saisie à la main

Remplissez le formulaire : le fournisseur (choisissez-le ou tapez un nouveau nom), le numéro et les dates de la facture, le total et, si vous facturez la TVA, son montant et la nature de l'achat, bien ou service.

## Supprimer ou annuler un achat

Un achat en brouillon se supprime : ouvrez-le, cliquez sur `Supprimer` et confirmez. Son fichier joint est supprimé avec lui.

Un achat validé ne se supprime pas, il s'annule avec `Annuler` et reste dans la liste. Remis en brouillon, il ne peut pas non plus être supprimé s'il a un paiement, un avoir ou une écriture dans vos livres. Une facture reçue par la plateforme de facturation électronique se refuse auprès du fournisseur.

## Joindre la facture du fournisseur

Gardez le PDF ou la photo de la facture avec l'achat :

- **pendant la saisie** : choisissez le fichier dans `Facture du fournisseur`, en bas du formulaire, puis enregistrez ;
- **plus tard**, même si l'achat est déjà payé : ouvrez l'achat, choisissez le fichier sous `Joindre la facture du fournisseur`, puis cliquez sur `Joindre`.

Le fichier est un PDF ou une image de 10 Mo au plus, un seul par achat. `Voir la facture du fournisseur` l'ouvre. Pour en changer, ouvrez `Remplacer le fichier joint`, choisissez un autre fichier et cliquez sur `Remplacer` : l'ancien est supprimé. Il fait partie de l'export de votre entreprise.

Une facture reçue par la plateforme de facturation électronique a déjà son fichier d'origine, qui ne se remplace pas.

## Date de réception

Chaque facture d'achat porte une `Date de réception` : le jour où elle vous est parvenue. La liste des factures d'achat est classée sur cette date, de la plus récente à la plus ancienne. Cliquez sur l'en-tête d'une autre colonne pour la classer autrement.

- Une facture saisie à la main ou importée depuis un fichier prend la date du jour. Modifiez-la dans le formulaire si la facture est arrivée plus tôt.
- Une facture reçue par la plateforme de facturation électronique prend le jour où Augias l'a reçue.

La date de réception ne change ni la date d'émission ni le moment où la TVA se déduit.

## Les avoirs fournisseurs

Un avoir de votre fournisseur annule tout ou partie d'un achat. Il s'enregistre comme une facture, avec la `Nature` `Avoir`, et apparaît dans la même liste.

### Ce qu'Augias fait seul

Un avoir reçu par la plateforme de facturation électronique désigne la facture qu'il corrige. Augias retrouve l'achat correspondant et y impute l'avoir, que l'avoir arrive avant ou après la facture :

- **l'achat n'est pas encore payé** : son solde baisse du montant de l'avoir. S'il ne reste rien à payer, l'achat passe `Soldé par avoir` : vous ne payez pas une facture que le fournisseur a reprise ;
- **l'achat est déjà payé** : l'avoir reste à utiliser, puisque c'est le fournisseur qui vous doit de l'argent ;
- **l'avoir dépasse ce qui reste dû** : l'achat est soldé, et le reste de l'avoir reste à utiliser.

Un avoir importé depuis son fichier, ou saisi à la main avec son `Achat corrigé`, est imputé de la même façon une fois validé.

### Utiliser un avoir

Sur la page d'un avoir qui n'est pas entièrement utilisé, le cadre `Utiliser l'avoir` propose deux choix :

1. `Imputé sur un achat` : choisissez un achat de ce fournisseur encore à payer, et le montant. Le solde de l'achat baisse d'autant.
2. `Remboursé par le fournisseur` : le fournisseur vous a rendu l'argent. Indiquez le montant et la date.

Quand rien ne reste, l'avoir passe `Soldé`. Le cadre `Utilisation de l'avoir` liste ce qui a été fait ; la page de l'achat liste les avoirs imputés dessus.

### Dans vos livres

- Une imputation n'écrit rien : l'achat sera simplement payé moins, et c'est ce paiement qui compte.
- Un remboursement entre au registre des achats comme une rentrée d'argent, avec la part de TVA de l'avoir, qui n'est plus déductible.
- Si la TVA de l'achat a été déduite dès réception (biens, ou fournisseur ayant opté pour les débits), l'avoir reprend sa part de TVA à sa propre date.

Quand un trimestre reprend plus de TVA qu'il n'en déduit, la déclaration de TVA le porte en `TVA antérieurement déduite à reverser`.

:::info
Les avoirs reçus avant cette version, restés dans les documents reçus, sont classés par votre hébergeur. Ils ne désignent pas de facture : imputez-les vous-même depuis leur page.
:::

## Acheter à une entreprise étrangère sans TVA

Quand une entreprise établie à l'étranger vous facture sans TVA (un logiciel acheté en Irlande, une prestation d'un consultant américain, du matériel venu d'Allemagne), c'est à vous de déclarer cette TVA : c'est l'autoliquidation. Elle est due et déductible sur la même déclaration, donc vous ne payez rien de plus, mais elle doit y figurer.

Augias le fait seul dès qu'un achat remplit ces conditions :

- le fournisseur est une entreprise sans SIREN, avec une adresse hors de France ;
- la facture ne porte pas de TVA : laissez `Dont TVA` vide ;
- c'est un service, ou un bien acheté dans l'Union européenne. Les biens venus d'ailleurs sont des importations, dont la TVA passe par la douane.

Choisissez le taux dans `Taux de la TVA autoliquidée` ; sans choix, Augias prend 20 %. La déclaration de TVA porte alors la TVA due en `TVA due sur achats à des entreprises étrangères (autoliquidée)` ou en `TVA due sur acquisitions intracommunautaires (autoliquidée)` pour des biens, et la même somme en `TVA déductible`. Ces achats ne comptent pas dans votre chiffre d'affaires. Si l'achat est annulé, les deux sont repris.

### En franchise de TVA

Même sans facturer de TVA, vous devez celle des services achetés à une entreprise établie à l'étranger qui ne vous en a pas facturé, et vous ne pouvez pas la déduire.

Le formulaire ne vous pose la question que pour un fournisseur établi à l'étranger :

- `Achat de` : un service ou des biens ;
- `La facture du fournisseur comporte-t-elle de la TVA ?` : répondez `Oui` et recopiez le montant de TVA de la facture, ou `Non`.

Beaucoup de fournisseurs étrangers facturent la TVA française à une entreprise sans numéro de TVA intracommunautaire : répondez `Oui`, vous n'avez rien à déclarer. Pour un service sans TVA, Augias vous prévient à l'enregistrement du montant dû, au taux de 20 % (un autre taux se choisit sous `Un autre taux que 20 % ?`). Pour la période de l'achat, la page `Déclarations` affiche alors une déclaration de TVA qui ne porte que cette TVA due. Elle se dépose sur un formulaire 3310-CA3, pour le mois de l'achat.

Les biens achetés dans l'Union européenne ne sont pas concernés tant que ces achats restent sous 10 000 € par an. Augias ne suit pas ce seuil : au-delà, déclarez-les vous-même.

## Dépannage

### `Ce fichier ne contient pas de facture Factur-X lisible`

Le PDF ne porte pas de données de facture, et l'assistant, qui lit les PDF ordinaires, n'est pas disponible pour votre entreprise. Demandez à votre fournisseur s'il peut envoyer du Factur-X, qui deviendra la règle pour les entreprises françaises en septembre 2027, ou saisissez la facture à la main et [joignez-y le fichier](#joindre-la-facture-du-fournisseur).

### `Aucun texte n'a pu être lu dans ce PDF`

Le PDF est un scan, une photo, ou un fichier protégé. Demandez au fournisseur le PDF d'origine, celui que produit son logiciel, ou saisissez la facture à la main.
