---
title: Proposer le paiement en ligne
description: Permettre à vos clients de régler leurs factures par carte ou PayPal depuis l'e-mail ou la page de la facture.
sidebar_position: 6
---

# Proposer le paiement en ligne

Branchez votre compte Stripe ou PayPal : vos clients paient la facture par carte depuis son e-mail, et le paiement s'enregistre tout seul.

:::info
Sur le service hébergé, le paiement en ligne est compris à partir de l'offre Solo. Voir [Votre abonnement](../getting-started/subscription.md).
:::

## Ajouter une passerelle

1. Ouvrez `Système` → `Moyens de paiement`.
2. Dans la colonne `Passerelles de paiement`, sous `Passerelles de paiement en ligne`, choisissez par exemple `Stripe Checkout` ou `PayPal Express Checkout`, puis `Configurer`.
3. Donnez-lui un `Nom affiché`, qui ne sert qu'à vous.
4. Collez les identifiants de votre compte. Pour Stripe : la `Clé secrète` (`sk_live_…`), depuis le tableau de bord Stripe, ou une clé restreinte (`rk_live_…`) qui a l'écriture sur « Checkout Sessions ». Pour PayPal : le nom d'utilisateur, le mot de passe et la signature API (identifiants « NVP/SOAP » de votre compte professionnel). Le lien d'aide de la fenêtre explique où les trouver.
5. Cochez `Activé`, puis `Enregistrer le moyen de paiement`.

`Mode test (bac à sable)` fait fonctionner la passerelle avec des identifiants de test, sans argent réel : pratique pour essayer, à décocher avant de facturer pour de vrai.

La colonne `Moyens de paiement actifs` liste vos moyens de paiement, pour les modifier ou les supprimer. Sur téléphone, les deux colonnes deviennent les onglets `Marketplace` et `Actifs`.

## Ce que voit le client

Dès qu'un moyen de paiement en ligne est activé, l'e-mail de la facture et sa page en ligne affichent `Payer maintenant`. Le client est envoyé sur la page de paiement de Stripe ou de PayPal, puis revient sur sa facture. Le paiement est enregistré et la facture passe au statut **Payée**, sans rien faire de votre côté.

Avec Stripe, le client paie par carte bancaire, Apple Pay ou Google Pay, avec l'authentification 3-D Secure quand sa banque la demande. Avec PayPal, il paie depuis son compte PayPal ou par carte sans en ouvrir un.

S'il revient sans payer, le paiement est enregistré comme annulé et la facture reste à régler.

Un moyen coché `Usage interne uniquement` n'est jamais proposé aux clients : c'est le cas des espèces et du virement, que vous enregistrez vous-même.

## Encaisser vous-même en ligne

En enregistrant un paiement depuis la facture, vous pouvez aussi choisir une passerelle en ligne et laisser `Traiter le paiement en ligne` coché, par exemple pour une carte donnée par téléphone : vous êtes envoyé sur la page de paiement.

## Voir aussi

- [Enregistrer un paiement](./recording-a-payment.md)
- [Envoyer, imprimer et télécharger une facture](./sending-invoices.md)
