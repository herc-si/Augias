---
title: Numérotation des documents
description: Régler les numéros des factures, des devis et des avoirs, et reprendre la suite de votre ancien logiciel.
sidebar_position: 10
---

# Numérotation des documents

Chaque facture, devis ou avoir porte un numéro composé d'un préfixe, d'un nombre et d'un suffixe. Les trois types de documents ont chacun leur suite de numéros, réglée à part.

## Les numéros par défaut

Une nouvelle entreprise numérote ses documents ainsi, sans rien régler :

| Document | Premier numéro |
|----------|----------------|
| Facture  | `FACT-0001-2026` |
| Devis    | `DEV-0001-2026` |
| Avoir    | `AV-0001-2026` |

Le nombre suit la suite d'un document à l'autre et l'année est celle du jour. Si ces numéros vous conviennent, vous n'avez rien à faire.

:::note
Une entreprise créée avant l'arrivée de ces réglages garde ses numéros tels qu'ils étaient. Ses factures et ses avoirs continuent sans zéros devant (`FACT-12-2026`), et ses devis gardent ce qu'ils avaient (aucun préfixe jusque-là).
:::

## Régler la numérotation

1. Ouvrez `Paramètres`, puis l'onglet `Factures`, `Devis` ou `Avoirs`.
2. Sous `Schéma de numérotation`, modifiez les champs décrits ci-dessous.
3. Vérifiez le numéro affiché après `Exemple :`. C'est celui que portera le prochain document.
4. Cliquez sur `Enregistrer les paramètres`.

- **`Préfixe de l'identifiant`** : imprimé avant le nombre, par exemple `FACT-`.
- **`Suffixe de l'identifiant`** : imprimé après le nombre, par exemple `-{year}`.
- **`Premier numéro`** : le nombre par lequel la suite commence. Voir [Reprendre la numérotation d'un autre logiciel](#reprendre-la-numérotation-dun-autre-logiciel).
- **`Nombre de chiffres`** : le nombre est complété par des zéros jusqu'à cette longueur. Avec 4, le premier numéro s'écrit `0001`. Avec 1, aucun zéro n'est ajouté. Un nombre plus long n'est jamais coupé : après `9999` vient `10000`.

Pour ne mettre ni préfixe ni suffixe, **videz le champ**. Un champ vide n'imprime rien : la valeur par défaut ne revient pas.

`{year}` est remplacé par l'année en cours au moment où le numéro est attribué. Utilisez-le dans le préfixe ou dans le suffixe, jamais l'année écrite en chiffres : `-2026` resterait `-2026` en janvier. Par exemple, le préfixe `FACT-{year}-` donne `FACT-2026-0001`.

## Au changement d'année

Vous choisissez ce qui se passe au 1er janvier, avec la case **`Repartir à 1 chaque année`** :

- **Décochée** (par défaut) : le nombre continue. Après `FACT-0143-2026` vient `FACT-0144-2027` : seule l'année change.
- **Cochée** : le nombre reprend à 1. Après `FACT-0143-2026` vient `FACT-0001-2027`.

Les deux choix respectent la loi : la suite reste continue au sein de chaque année.

:::warning
Pour repartir à 1, l'année doit faire partie du numéro : mettez `{year}` dans le préfixe ou le suffixe. Sans l'année, `FACT-0001` existerait deux fois. Dans ce cas, la page affiche un avertissement et la numérotation continue.
:::

Avec la case cochée, le premier numéro ne sert que pour la toute première année : votre ancienne suite continue jusqu'au 31 décembre, puis repart à 1.

## Reprendre la numérotation d'un autre logiciel

Si vous facturiez avec un autre logiciel avant Augias, votre suite de numéros doit continuer sans recommencer à 1. Par exemple, si votre dernière facture portait le numéro `FACT-2026-0142` :

1. Dans l'onglet `Factures`, mettez `FACT-{year}-` dans `Préfixe de l'identifiant` et videz `Suffixe de l'identifiant`.
2. Indiquez `143` dans `Premier numéro` et `4` dans `Nombre de chiffres`.
3. Vérifiez que l'exemple affiche `FACT-2026-0143`, puis enregistrez.

Faites de même dans les onglets `Devis` et `Avoirs` si vous reprenez aussi ces suites.

:::warning
Réglez le premier numéro **avant** de finaliser votre première facture dans Augias. Le champ ne sert que tant qu'aucun document de ce type n'a reçu de numéro. Ensuite, il passe en lecture seule et indique le dernier numéro émis, car la loi impose une suite continue et chronologique : on ne revient pas en arrière et on ne laisse pas de trou.
:::

## Quand un document reçoit son numéro

- Une **facture** reçoit son numéro quand elle est finalisée. Un brouillon n'a pas de numéro : un brouillon abandonné ne laisse donc pas de trou dans la suite.
- Un **avoir** reçoit son numéro quand il est émis.
- Un **devis** reçoit son numéro dès sa création.

## Changer de préfixe en cours d'année

Augias retrouve le dernier numéro en lisant les documents qui portent le préfixe et le suffixe actuels. Avec un nouveau préfixe, il n'en trouve aucun et repart du premier numéro. Changez de préfixe uniquement si vous voulez vraiment commencer une nouvelle suite.

## Stratégie de numérotation

Gardez `Incrémentation automatique` dans `Stratégie de numérotation`. C'est la seule stratégie qui donne une suite continue, et la seule qui tient compte du premier numéro et du nombre de chiffres. Les autres (nombre aléatoire, horodatage, identifiants techniques) peuvent servir de référence interne, mais pas de numéro de facture. Pour les avoirs, seule une suite continue est proposée.

## Voir aussi

- [Statuts des factures](./invoice-statuses.md)
- [Avoirs](./credit-notes.md)
