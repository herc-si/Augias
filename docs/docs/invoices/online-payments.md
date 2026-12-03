---
title: Proposer le paiement en ligne
description: Permettre à vos clients de régler leurs factures par carte, avec Stripe, depuis l'e-mail ou la page de la facture.
sidebar_position: 6
---

# Proposer le paiement en ligne

Branchez votre compte Stripe : vos clients paient la facture par carte depuis son e-mail, et le paiement s'enregistre tout seul.

:::info
Sur le service hébergé, le paiement en ligne est compris à partir de l'offre Solo. Voir [Votre abonnement](../getting-started/subscription.md).
:::

## Ajouter une passerelle

1. Ouvrez `Système` → `Moyens de paiement`.
2. Dans la colonne `Passerelles de paiement`, sous `Passerelles de paiement en ligne`, choisissez `Stripe Checkout`, puis `Configurer`. C'est pour l'instant la seule passerelle en ligne proposée.
3. Donnez-lui un `Nom affiché`, qui ne sert qu'à vous.
4. Collez la `Clé secrète` de votre compte Stripe (`sk_live_…`), depuis le tableau de bord Stripe, ou une clé restreinte (`rk_live_…`) qui a l'écriture sur « Checkout Sessions ». Le lien d'aide de la fenêtre explique où la trouver.
5. Cochez `Activé`, puis `Enregistrer le moyen de paiement`.

Pour essayer sans argent réel, collez une clé de test (`sk_test_…`) : la page de paiement accepte alors les cartes de test de Stripe. Remplacez-la par la clé de production avant de facturer pour de vrai.

La colonne `Moyens de paiement actifs` liste vos moyens de paiement, pour les modifier ou les supprimer. Sur téléphone, les deux colonnes deviennent les onglets `Marketplace` et `Actifs`.

## Ce que voit le client

Dès qu'un moyen de paiement en ligne est activé, l'e-mail de la facture et sa page en ligne affichent `Payer maintenant`. Le client est envoyé sur la page de paiement de Stripe, puis revient sur sa facture. Le paiement est enregistré et la facture passe au statut **Payée**, sans rien faire de votre côté.

Le client paie par carte bancaire, Apple Pay ou Google Pay, avec l'authentification 3-D Secure quand sa banque la demande. La page de paiement reste ouverte une heure : passé ce délai, il repart de `Payer maintenant`.

S'il revient sans payer, le paiement est enregistré comme annulé et la facture reste à régler.

Les espèces, le virement et l'avoir ne sont jamais proposés aux clients : c'est vous qui les enregistrez.

## Encaisser vous-même en ligne

En enregistrant un paiement depuis la facture, vous pouvez aussi choisir une passerelle en ligne et laisser `Traiter le paiement en ligne` coché, par exemple pour un client présent qui paie sur votre ordinateur ou votre téléphone : vous êtes envoyé sur la page de paiement, et c'est lui qui valide le 3-D Secure auprès de sa banque. Une carte donnée par téléphone ne passe pas : sa banque demanderait cette validation au client.

## Voir aussi

- [Enregistrer un paiement](./recording-a-payment.md)
- [Envoyer, imprimer et télécharger une facture](./sending-invoices.md)
