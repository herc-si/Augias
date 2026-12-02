---
title: Le fichier des écritures comptables (FEC)
description: Télécharger le FEC d'un exercice, à remettre à l'administration fiscale en cas de contrôle.
sidebar_position: 8
---

# Le fichier des écritures comptables (FEC)

Le FEC reprend les écritures d'un exercice au format fixé par l'administration fiscale. Il est obligatoire pour une comptabilité tenue par informatique au réel ; un micro-entrepreneur n'y est pas tenu.

## Télécharger le FEC

Ouvrez `Comptabilité` → `Vue d'ensemble`. Le cadre `Fichier des écritures comptables (FEC)` liste chaque exercice qui a des écritures, le plus récent en tête :

- `Télécharger le FEC` donne le fichier de l'exercice ;
- `Notice descriptive` donne la notice qui l'accompagne.

Remettez toujours la notice avec le fichier : elle explique comment il est construit.

Le cadre est visible du propriétaire, des administrateurs et du comptable, voir [Équipe et rôles](../companies/team-and-roles.md). Le FEC de chaque exercice est aussi inclus dans l'[export complet de vos données](../using-augias/exporting-data.md).

## Ce que contient le fichier

- Le fichier est nommé `SIRENFECAAAAMMJJ`, d'après votre SIREN et la date de clôture de l'exercice.
- Les écritures de vos livres sont reprises en partie double, avec un plan de comptes fixe : banque ou caisse, ventes de prestations ou de marchandises, achats, charges et TVA. Elles sont numérotées dans l'ordre chronologique.
- Une activité libérale (BNC) en comptabilité de trésorerie reçoit le format qui lui est propre, avec la date et le mode de règlement de chaque écriture.

L'exercice suit le mois d'ouverture réglé dans votre comptabilité, voir [Mettre en place la comptabilité](./setting-up-accounting.md).

:::info
Les montants dans une autre devise que l'euro sont repris tels quels, sans conversion, et le fichier n'ouvre pas de compte par client ou fournisseur. Si votre expert-comptable a besoin d'un autre plan de comptes, il l'adaptera à l'import.
:::

## Voir aussi

- [Vos livres](./your-books.md)
- [Clôturer une période](./closing-a-period.md)
