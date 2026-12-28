---
title: Paiement par carte (Stripe Connect)
description: Relier votre installation à Stripe Connect, pour que les entreprises ouvrent leur compte Stripe depuis Augias, sans clé à copier.
sidebar_position: 11
---

# Paiement par carte (Stripe Connect)

Cette page s'adresse à la personne qui installe Augias. Pour encaisser par carte, suivez [Proposer le paiement en ligne](../invoices/online-payments.md).

Par défaut, chaque entreprise colle la clé de son propre compte Stripe. Si votre installation est une plateforme Stripe Connect, les entreprises ouvrent plutôt leur compte sur le site de Stripe, depuis Augias, et ne copient aucune clé.

Cette étape est facultative. Pour une seule entreprise, la clé est plus simple.

## Ce qui est prévu

- Chaque entreprise a son propre compte Stripe, en France et en euros. L'argent de ses clients y arrive directement.
- L'entreprise paie les frais de Stripe. Votre installation ne prend aucune commission.
- Le compte est de type Express : l'entreprise s'y connecte avec un code reçu par SMS ou par e-mail, sans mot de passe.
- L'entreprise rembourse ses clients depuis l'avoir, dans Augias, ou depuis son tableau de bord Stripe, où elle gère aussi ses litiges.

## Relier l'installation

1. Dans votre compte Stripe, activez [Connect](https://dashboard.stripe.com/connect) et remplissez le profil de votre plateforme.
2. Copiez la clé secrète de ce compte, ou créez une clé restreinte qui a l'écriture sur les comptes et les liens de compte (Accounts v2), « Checkout Sessions » et « Charges and Refunds », et la lecture sur « PaymentIntents ».
3. Donnez-la à Augias par une variable d'environnement :

   ```text
   AUGIAS_STRIPE_CONNECT_KEY=sk_live_…
   ```

4. Videz le cache de l'application avec `bin/console cache:clear`.

Le bouton `Continuer avec Stripe` apparaît alors dans la fenêtre de `Stripe Checkout`. Avec une clé de test (`sk_test_…`), Augias prévient qu'aucun vrai paiement ne passera.

:::warning
Cette clé agit au nom de toutes les entreprises reliées. Si vous la retirez, leurs clients ne peuvent plus payer par carte.
:::
