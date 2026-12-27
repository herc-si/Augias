---
title: Votre abonnement
description: Choisir une offre, changer d'offre, gérer le moyen de paiement et résilier sur le service hébergé.
sidebar_position: 3
---

# Votre abonnement

Sur le service hébergé, chaque entreprise a son abonnement. Il se gère dans `Paramètres` → `Abonnement`.

## La page Abonnement

Le cadre `Plan actuel` affiche :

- l'offre et son prix, avec un badge d'état : `Essai`, `Abonné`, `Actif`, `En retard`… ;
- la date de démarrage ;
- selon le cas, la `Fin de l'essai`, le `Premier paiement` ou le `Prochain renouvellement`.

En bas du cadre, trois boutons : `Changer de plan`, `Gérer le moyen de paiement` et `Résilier l'abonnement`.

## Les offres

L'offre fixe vos quotas (factures par mois, utilisateurs, sociétés couvertes) et les fonctionnalités ouvertes : paiement en ligne, factures récurrentes, relances automatiques, assistant intégré, API, etc. La page `Changer de plan` montre ce que comprend chaque offre. La facturation électronique est incluse dans toutes les offres.

Chaque offre se paie au mois ou à l'année. L'annuel revient moins cher : la page indique l'économie réalisée.

Si une fonctionnalité n'est pas comprise dans votre offre, la page correspondante le signale et propose de passer à l'offre qui la contient.

## Pendant l'essai

Un nouveau compte démarre par 30 jours d'essai de l'offre Découverte, sans carte bancaire. La page affiche les jours restants. L'essai comprend aussi 20 questions à l'[assistant intégré](../ai/assistant.md), que l'offre Découverte n'a pas ensuite.

Pour vous abonner, cliquez sur `Changer de plan`, choisissez une offre et sa période, puis enregistrez votre moyen de paiement sur la page de paiement sécurisée de Stripe. Augias vous demande d'abord votre SIREN si vous ne l'avez pas encore saisi : la facture d'abonnement est établie au nom de votre entreprise.

S'abonner pendant l'essai ne raccourcit pas l'essai : le premier prélèvement a lieu à sa fin. Le badge passe à `Abonné`, et la date du `Premier paiement` s'affiche.

:::info
Tant qu'aucun moyen de paiement n'est enregistré, la facturation électronique ne peut pas être connectée. Tout le reste est disponible.
:::

### À la fin de l'essai

Sans abonnement, l'application se ferme à la fin de l'essai et affiche `Votre essai est terminé`. L'export de vos données reste ouvert. Choisissez une offre pour retrouver l'accès : vos données sont intactes.

## Changer d'offre

Cliquez sur `Changer de plan`, choisissez la période (`Mensuel` ou `Annuel`) puis l'offre. Augias récapitule ce qui change avant de confirmer.

- **Une offre supérieure** prend effet immédiatement. Le prorata de la période en cours est prélevé aussitôt, déduction faite de ce qui reste de l'offre actuelle.
- **Une offre inférieure**, comme le passage de l'annuel au mensuel, s'applique à la fin de la période déjà payée. Rien n'est facturé d'ici là. Un bandeau `Changement de plan programmé` rappelle la date, avec un bouton `Annuler le changement`.

## Moyen de paiement et factures

`Gérer le moyen de paiement` ouvre l'espace client de Stripe, où vous remplacez votre carte.

Chaque prélèvement donne lieu à une facture de HERC SI, l'éditeur du service, établie au nom de votre entreprise. Elle vous est envoyée en facture électronique.

### Paiement refusé

Si un prélèvement est refusé, un bandeau `Paiement refusé` s'affiche. Stripe réessaie dans les jours qui suivent, et vous gardez l'accès d'ici là. Cliquez sur `Changer de carte` pour mettre à jour votre moyen de paiement et éviter l'interruption.

## Résilier

Comme pour tout ce qui touche à l'abonnement, seul le propriétaire de l'entreprise peut résilier. Cliquez sur `Résilier l'abonnement`, puis confirmez.

- L'abonnement reste actif jusqu'à la fin de la période déjà payée. Rien n'est plus prélevé, et la période en cours n'est pas remboursée.
- Pendant l'essai, l'abonnement prend fin avec l'essai et rien n'est prélevé.
- Jusqu'à la fin de l'abonnement, vous pouvez changer d'avis avec `Reprendre l'abonnement`.

### Après la fin de l'abonnement

L'application n'est plus accessible, mais vos données restent disponibles à l'export pendant quatre-vingt-dix jours, le temps de les récupérer ou de vous réabonner. Avant leur suppression, une archive complète de votre entreprise vous est remise : factures et avoirs en PDF, justificatifs et écritures comptables.

:::warning
Après ce délai, les données sont supprimées définitivement, factures comprises. Vous devez conserver vos factures pendant 10 ans : [exportez-les](../using-augias/exporting-data.md) avant la suppression.
:::

## Plusieurs sociétés

Une offre qui couvre plusieurs sociétés s'applique aussi aux sociétés que vous créez ensuite, tant qu'il reste de la place. Chacune garde ses propres données. Une société couverte par l'abonnement d'une autre l'indique sur sa page `Abonnement`. Cet abonnement se gère depuis la société qui le porte.

Une telle offre est faite pour une personne qui gère elle-même ces sociétés : les siennes, ou celles de ses clients. Des entreprises indépendantes ne peuvent pas la partager pour en diviser le prix : chacune prend sa propre offre.

Vous en gérez davantage, comme un cabinet comptable ? [Demandez une offre adaptée](https://www.herc-si.fr/#contact) en indiquant le nombre de sociétés.

### Gérer seulement les sociétés de ses clients

Vous tenez la facturation d'artisans ou de petites entreprises, et celle de votre société est faite ailleurs ? À la mise en route, à la question `Que voulez-vous gérer dans Augias ?`, choisissez `Seulement les sociétés de mes clients`.

- Votre société sert à l'abonnement : les factures d'Augias sont à son nom. Elle n'a ni factures, ni comptabilité, et **ne compte pas** dans les sociétés de l'offre. Avec Agence, vous gérez donc 5 sociétés clientes.
- Vous arrivez sur `Mes sociétés clientes`, d'où vous ajoutez et ouvrez chaque société.
- Pendant l'essai, vous pouvez créer une société cliente. Pour les suivantes, choisissez l'offre Agence.

Pour gérer aussi votre société plus tard, cliquez sur `Gérer aussi ma société` : elle prend alors une place dans l'offre. À l'inverse, une société encore vide se passe dans ce mode depuis sa page `Abonnement`.

:::warning
Prenez l'abonnement avec votre propre société, pas avec celle d'un client : les factures d'Augias seraient à son nom, et l'abonnement partirait avec lui.
:::

### Votre cabinet gère votre société

Un cabinet peut créer votre société sous son abonnement et vous y inviter. Demandez-lui le rôle `Administrateur` : c'est lui qui permet de reprendre la société si l'abonnement du cabinet s'arrête.

**Le cabinet vous transfère la propriété.** Son abonnement couvre encore la société pendant 30 jours. Rien ne change pour vous d'ici là. La date s'affiche en haut de chaque page et vous est envoyée par e-mail. Sur la page `Abonnement`, cliquez sur `Choisir une offre` avant cette date.

**L'abonnement du cabinet s'arrête.** La société reste ouverte pendant 30 jours si elle a un administrateur autre que le propriétaire. Les administrateurs sont prévenus par e-mail. Sur la page `Abonnement`, l'un d'eux clique sur `Reprendre cette entreprise`. Il en devient propriétaire et choisit une offre. L'ancien propriétaire reste administrateur. Il reçoit un e-mail, comme les autres administrateurs.

Si le cabinet est encore en période d'essai, ces 30 jours ne s'appliquent pas : la société se ferme à la fin de l'essai.

Passé ce délai, la société se ferme, mais vous pouvez toujours choisir une offre et exporter vos données jusqu'à leur suppression.

## Voir aussi

- [Créer votre compte](./signing-up.md)
- [Exporter vos données](../using-augias/exporting-data.md)
- [Conditions générales](/legal/conditions-generales)
