---
title: Suivre l'e-reporting
description: Voir ce qu'Augias déclare de vos ventes aux particuliers et à l'étranger, et ce que votre plateforme en a transmis à l'administration fiscale.
sidebar_position: 7
---

# Suivre l'e-reporting

Une vente à un particulier ou à une entreprise étrangère ne passe pas par la facture électronique : elle est déclarée. Augias transmet chaque vente, avoir, encaissement et remboursement à votre plateforme de facturation électronique. La plateforme les envoie à l'administration fiscale selon le calendrier de votre régime de TVA.

Dans le menu latéral, ouvrez `Comptabilité`, puis `E-reporting`.

:::info
L'e-reporting passe par votre plateforme. Tant qu'aucune n'est branchée, la page affiche `Aucune plateforme branchée` : cliquez sur `Choisir une plateforme`. Voir [Facturation électronique](../getting-started/electronic-invoicing.md).
:::

## Activer la déclaration

Dans `Paramètres`, onglet `Factures`, activez ce qui vous concerne, puis enregistrez :

- `Déclarer mes ventes aux particuliers (e-reporting)` ;
- `Déclarer mes ventes aux entreprises étrangères (e-reporting)`.

Les deux réglages sont indépendants. Seules les ventes faites à partir de ce jour sont déclarées.

Pour une PME ou une micro-entreprise, la déclaration devient obligatoire le 1er septembre 2027. D'ici là, vous êtes libre de l'activer ou non. Si vous faites de telles ventes sans l'avoir activée, Augias affiche un rappel trois mois avant cette date, puis une alerte une fois la date passée.

## Ce qui est déclaré

### Ventes aux particuliers

Ce qui fait d'une vente une vente à un particulier, c'est le type de client choisi sur sa fiche : `Particulier`. Voir [Créer un client](../managing-clients/create-new-client.md).

Augias déclare :

- chaque facture émise à un particulier ;
- chaque avoir qui s'y rapporte, et chaque remboursement ;
- chaque encaissement sur une facture d'un particulier.

### Ventes aux entreprises étrangères

Est concerné un client de type `Entreprise`, sans SIREN ni SIRET, dont l'adresse est hors de France. La Guadeloupe, la Martinique et La Réunion comptent comme la France.

Augias déclare une à une chaque facture et chaque avoir. Un encaissement n'est déclaré que pour des services facturés avec de la TVA française : dans les autres cas, il n'y a rien à déclarer.

### Paiements des factures électroniques

Pour une facture partie par la facture électronique, Augias signale aussi à la plateforme qu'elle a été payée (`Facture payée (B2B)`). De même, quand vous payez une facture d'achat reçue par la plateforme, il le signale (`Achat payé (B2B)`).

### Quand

Seuls les documents établis après le branchement de la plateforme et l'activation de la déclaration sont déclarés. Augias dépose ce qui reste à déclarer toutes les heures. Pour ne pas attendre, cliquez sur `Synchroniser maintenant`.

Sur la page d'une facture ou d'un avoir adressé à un particulier ou à une entreprise étrangère, un cadre `E-reporting` indique où en est sa déclaration : `Déclarée le …`, `Sera déclarée lors du prochain passage, dans l'heure.`, `Non déclarée` et la raison, ou le message d'erreur si le dépôt a échoué.

## Période en cours

Le cadre `Période en cours` montre ce que la plateforme transmettra à la prochaine échéance, d'après ce qu'Augias lui a déclaré jusqu'ici :

- `Ventes` : montant HT et TVA par jour et par catégorie (`Biens`, `Services`…), et le nombre de factures et d'avoirs déclarés un à un.
- `Encaissements` : montant encaissé TTC par jour et par taux de TVA.

Si la plateforme ne répond pas, le cadre affiche `La plateforme n'a pas pu être interrogée :` suivi de sa réponse.

## Déclarations transmises

Le cadre `Déclarations transmises` liste ce que la plateforme a envoyé à l'administration fiscale, avec la période et l'état : `Envoyée à l'administration`, `Reçue`, `Acceptée`, `Rejetée` ou `Illisible`. Il est mis à jour toutes les heures.

La plateforme envoie une déclaration à la fin de chaque période. Avant la première échéance, le cadre reste vide.

:::warning
Une déclaration `Rejetée` ou `Illisible` n'a pas été prise en compte par l'administration. Augias vous prévient une fois par une alerte. Voyez avec votre plateforme ce qui a été refusé.
:::

## Ce qu'Augias a déclaré

Le cadre `Ce qu'Augias a déclaré` liste chaque dépôt : sa date, sa nature (`Vente`, `Avoir`, `Encaissement`, `Remboursement`…), le document concerné et son état, `Déposé` ou `Échec`.

Un dépôt en échec est retenté toutes les heures, ou tout de suite avec `Synchroniser maintenant`.

## Dépannage

### il manque le numéro de TVA intracommunautaire du client

Il est obligatoire pour déclarer une vente à une entreprise de l'Union européenne. Ajoutez-le sur la fiche du client : la facture part au passage suivant.

### la TVA doit être déclarée en euros

La facture est dans une autre devise et porte de la TVA française, qu'Augias ne sait pas convertir. [Demandez de l'aide](../using-augias/asking-for-help.md). Une facture en devise sans TVA est déclarée normalement.

## Voir aussi

- [Déclarer votre chiffre d'affaires](./declaring-your-turnover.md)
- [Avoirs](../invoices/credit-notes.md)
