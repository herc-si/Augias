---
title: Créer votre compte
description: S'inscrire sur le service hébergé, vérifier son adresse et terminer la mise en route.
sidebar_position: 1
---

# Créer votre compte

Le service hébergé vous évite d'installer Augias : il suffit de créer un compte pour commencer à facturer. Les nouveaux comptes démarrent par un essai gratuit de 30 jours, sans carte bancaire.

## S'inscrire

Sur la page `S'inscrire`, renseignez :

- `Adresse e-mail` : celle de votre compte, où partent le lien de vérification et les alertes.
- `Mot de passe` : au moins 12 caractères qui mêlent majuscules, minuscules et chiffres, ou une phrase de quelques mots.
- `Téléphone mobile`, facultatif : pour que nous puissions vous joindre en cas de problème de sécurité sur votre compte. Il n'est jamais imprimé sur vos documents.

Cochez ensuite la case d'acceptation des [conditions générales](/legal/conditions-generales) et de la politique de confidentialité, puis cliquez sur `S'inscrire`.

:::info
Le service est réservé aux professionnels et pensé pour la France. Au cours de la mise en route, il vous demande le SIREN de votre entreprise.
:::

## Vérifier votre adresse e-mail

Augias vous envoie aussitôt un e-mail **« Confirmez votre adresse e-mail »**. Tant que vous n'avez pas cliqué sur son lien, l'application reste fermée. Pour un lien expiré ou un e-mail introuvable, voir [Vérifier son adresse e-mail](../using-augias/email-verification.md).

## La mise en route

L'adresse vérifiée, Augias vous guide en cinq étapes, `Mise en route`. Les deux premières sont obligatoires. Si vous fermez la page, vous reprenez plus tard là où vous vous étiez arrêté.

### 1. Votre société

Saisissez le `Nom de la société`, tel qu'il doit figurer sur vos factures et vos devis, et la `Devise` (l'euro par défaut).

Si vous avez installé Augias vous-même, indiquez aussi `Votre activité` (le service en ligne ne pose pas cette question). Un professionnel de santé libéral (infirmier, kiné, orthophoniste…) est payé par l'Assurance maladie et les mutuelles, sans facture à ses patients : Augias lui montre d'abord ses recettes, ses dépenses et sa banque. Voir [Recettes et dépenses d'abord](../accounting/income-and-expenses.md).

Sur le service hébergé, répondez aussi à `Que voulez-vous gérer dans Augias ?`. Si vous tenez seulement la facturation de vos clients, et pas celle de votre société, choisissez `Seulement les sociétés de mes clients` : la mise en route se limite alors à votre société, son identité et la sécurité. Voir [Gérer seulement les sociétés de ses clients](./subscription.md#gérer-seulement-les-sociétés-de-ses-clients).

### 2. Votre entreprise

Saisissez votre `SIREN` et cliquez sur `Rechercher` : Augias complète le reste depuis l'annuaire des entreprises de l'État. Vérifiez puis corrigez au besoin :

- le `SIRET` de l'établissement qui facture, en général votre siège ;
- la `TVA` : `Franchise en base (pas de TVA facturée)` ou `Je facture la TVA`, avec votre `Numéro de TVA intracommunautaire`, calculé depuis le SIREN ;
- l'adresse.

Si vous êtes micro-entrepreneur, cochez aussi la tenue du livre des recettes et choisissez `Votre activité principale` : le taux de cotisations en dépend.

Ces informations figurent sur vos factures et servent à la facturation électronique. Elles ne suffisent pas à l'activer : c'est l'étape suivante.

:::tip
Une entreprise en diffusion partielle n'a ni nom ni adresse dans l'annuaire public. Augias le signale : complétez ces champs à la main.
:::

### 3. Connectez la facturation électronique

La facturation électronique n'est active qu'une fois votre compte SUPER PDP connecté. Sans lui, vos factures ne partent pas en facture électronique et celles de vos fournisseurs n'arrivent pas dans Augias. Les recevoir est obligatoire depuis le 1er septembre 2026.

Cliquez sur `Connecter mon compte SUPER PDP` : vous créez votre compte, ou vous vous connectez à celui que vous avez déjà. SUPER PDP vérifie votre identité (préparez une pièce d'identité du dirigeant), puis vous autorisez Augias et revenez à la mise en route. Pendant l'essai, ajoutez d'abord un moyen de paiement, voir [Pendant l'essai](#pendant-lessai).

Pour passer cette étape, cliquez sur `Plus tard`. Tant que le compte n'est pas connecté, un bandeau `La facturation électronique n'est pas active` reste en haut du tableau de bord. Le détail est dans [Facturation électronique](./electronic-invoicing.md).

### 4. Vos documents

Ajoutez votre `Logo`, votre `IBAN`, votre `BIC` et le `Nom de la banque`. Ils s'impriment sur vos factures et vos devis : sans IBAN, vos clients ne savent pas où vous payer. Pour passer cette étape, cliquez sur `Plus tard`. Vous retrouverez ces champs dans les paramètres, voir [Coordonnées bancaires](../companies/bank-details.md).

### 5. Protégez votre compte

Cette étape est facultative, mais recommandée : un code donné par une application d'authentification (Google Authenticator, Microsoft Authenticator, Aegis…) s'ajoute à votre mot de passe. Cliquez sur `Configurer la double authentification`, scannez le QR code, puis saisissez le code affiché. Gardez vos codes de secours en lieu sûr. Pour passer cette étape, cliquez sur `Plus tard` : elle vous attend dans la liste du tableau de bord. Le détail est dans [Authentification à deux facteurs](../using-augias/two-factor-authentication.md).

## Ensuite : quelques réglages

À la fin de la mise en route, vous arrivez sur le tableau de bord. Le cadre `Quelques réglages à effectuer` liste ce qui reste à faire, comme `Activez la facturation électronique`, `Activez la double authentification`, `Ajoutez un taux de taxe` ou `Créez votre premier client`. Chaque ligne mène à la page concernée. Une fois tout terminé, ou si vous n'en voulez plus, `Masquer la liste` la retire du tableau de bord.

Pour facturer :

1. [Créez un client](../managing-clients/create-new-client.md).
2. Établissez un [devis](../quotes/creating-a-quote.md) ou directement une [facture](../invoices/creating-an-invoice.md).
3. Si ce n'est pas déjà fait, connectez votre compte [SUPER PDP](./electronic-invoicing.md) : sans lui, rien ne part en facture électronique.

## Pendant l'essai

L'essai vous donne l'offre Découverte pendant 30 jours. Vous pouvez facturer normalement, avec une exception : la facturation électronique ne se connecte qu'une fois un moyen de paiement enregistré. Le nombre de jours restants est affiché dans `Paramètres` → `Abonnement`. C'est aussi là que vous choisissez votre offre, voir [Votre abonnement](./subscription.md).

## Voir aussi

- [Votre abonnement](./subscription.md)
- [Demander de l'aide](../using-augias/asking-for-help.md)
