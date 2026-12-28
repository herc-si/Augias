---
title: Proposer le paiement en ligne
description: Permettre à vos clients de régler leurs factures par carte avec Stripe, ou avec PayPal, depuis l'e-mail ou la page de la facture.
sidebar_position: 6
---

# Proposer le paiement en ligne

Branchez votre compte Stripe, votre compte PayPal ou les deux : vos clients paient la facture depuis son e-mail, et le paiement s'enregistre tout seul.

:::info
Sur le service hébergé, le paiement en ligne est compris à partir de l'offre Solo. Voir [Votre abonnement](../getting-started/subscription.md).
:::

## Encaisser par carte avec Stripe

Sur le service hébergé, vous n'avez aucune clé à copier : vous créez votre compte Stripe depuis Augias.

1. Ouvrez `Paramètres` → `Moyens de paiement`.
2. Sous `Passerelles de paiement en ligne`, choisissez `Stripe Checkout`, puis `Configurer`.
3. Cliquez sur `Continuer avec Stripe`. Vous arrivez sur le site de Stripe, qui vous demande un numéro de téléphone, votre activité, votre pièce d'identité et votre IBAN.
4. À la fin, Stripe vous ramène dans Augias. Le moyen de paiement `Carte bancaire` est activé dès que Stripe accepte les cartes.

Si Stripe doit encore vérifier vos informations, Augias affiche `Encore une étape chez Stripe`. Cliquez sur `Continuer sur Stripe` pour compléter votre dossier, ou sur `Vérifier de nouveau` un peu plus tard. Vos clients ne voient pas ce moyen de paiement avant.

Le compte est le vôtre :

- l'argent de vos clients arrive directement sur votre compte Stripe, puis sur votre compte bancaire ;
- Stripe prélève [ses frais](https://stripe.com/fr/pricing) sur chaque paiement, et Augias ne prend aucune commission ;
- les remboursements, les versements et les litiges se gèrent dans votre tableau de bord Stripe : cliquez sur `Ouvrir mon tableau de bord Stripe` dans la fenêtre du moyen de paiement `Carte bancaire`.

## Brancher Stripe avec une clé

Si vous avez déjà un compte Stripe que vous voulez garder, ou si vous avez installé Augias vous-même, collez une clé. Sur le service hébergé, cliquez d'abord sur `J'ai déjà une clé Stripe`.

1. Ouvrez `Paramètres` → `Moyens de paiement`.
2. Dans la colonne `Passerelles de paiement`, sous `Passerelles de paiement en ligne`, choisissez `Stripe Checkout`, puis `Configurer`.
3. Donnez-lui un `Nom affiché`, que votre client lira au moment de payer, par exemple « Carte bancaire ».
4. Collez la `Clé secrète` de votre compte Stripe (`sk_live_…`), depuis le tableau de bord Stripe, ou une clé restreinte (`rk_live_…`) qui a l'écriture sur « Checkout Sessions ». Le lien d'aide de la fenêtre explique où la trouver.
5. Cochez `Activé`, puis `Enregistrer le moyen de paiement`.

Pour essayer sans argent réel, collez une clé de test (`sk_test_…`) : la page de paiement accepte alors les cartes de test de Stripe. Remplacez-la par la clé de production avant de facturer pour de vrai.

## Brancher PayPal

Il vous faut un compte PayPal professionnel.

1. Ouvrez l'[espace développeur PayPal](https://developer.paypal.com/dashboard/applications/live) et connectez-vous avec ce compte.
2. Dans `Apps & Credentials`, onglet `Live`, créez une application, puis copiez son `Client ID` et sa clé secrète.
3. Dans Augias, ouvrez `Paramètres` → `Moyens de paiement`, choisissez `PayPal`, puis `Configurer`.
4. Donnez-lui un `Nom affiché`, par exemple « PayPal », puis collez le `Client ID` et la `Clé secrète`.
5. Laissez `Mode test (bac à sable)` décoché, cochez `Activé`, puis `Enregistrer le moyen de paiement`.

Pour essayer sans argent réel, prenez les identifiants de l'onglet `Sandbox` et cochez `Mode test (bac à sable)`. Les deux vont ensemble : des identifiants de test sont refusés en mode réel, et inversement.

## Tester la connexion

Dans la fenêtre d'un moyen Stripe avec une clé, ou PayPal, `Tester la connexion` vérifie les identifiants saisis, avant même de les enregistrer. Rien n'est créé chez Stripe ou PayPal : ni paiement, ni session.

Sur un moyen déjà enregistré, la clé secrète n'est jamais réaffichée : laissez le champ vide pour garder celle enregistrée, que ce soit pour tester ou pour modifier le nom. N'y collez une clé que pour la remplacer.

- En vert, les identifiants de production fonctionnent : vos clients peuvent payer.
- En orange, la connexion marche, mais avec une clé de test ou le bac à sable : aucun vrai paiement ne passera.
- En rouge, le message dit ce qui ne va pas : clé fausse ou incomplète, clé publiable (`pk_…`) au lieu de la clé secrète, clé restreinte sans l'écriture sur « Checkout Sessions », identifiants PayPal de bac à sable en mode réel (ou l'inverse), application PayPal sans accès aux paiements.

## Modifier ou supprimer

La colonne `Moyens de paiement actifs` liste vos moyens de paiement, pour les modifier ou les supprimer. Un moyen qui a déjà servi à un paiement ne se supprime pas : décochez `Activé` pour ne plus le proposer. Sur téléphone, les deux colonnes deviennent les onglets `Passerelles` et `Actifs`.

## Voir les frais de Stripe

Stripe garde ses frais sur chaque paiement et vous verse le reste. Augias les affiche dans l'heure qui suit :

- sur la facture, dans le cadre `Frais de paiement en ligne` : ce que le client a payé, les frais, et le net que vous recevez ;
- dans `Paiements`, un tableau des mois de l'année et leur total : payé par vos clients, frais, net reçu ;
- dans [Ventes et achats](../using-augias/reports.md#ventes-et-achats) et sur le tableau de bord, le total des frais de l'année, déduit de ce qu'il vous `Reste`.

Votre chiffre d'affaires reste le montant payé par le client : c'est lui qui est inscrit dans vos livres. Les frais sont une dépense ; enregistrez la facture de Stripe dans vos achats, sous un fournisseur dont le nom contient « Stripe » : les rapports ne la déduisent pas une seconde fois. Pour un autre service de Stripe, [décochez la case prévue sur l'achat](../using-augias/reports.md#ventes-et-achats).

Si vous avez collé une clé restreinte, elle doit pouvoir lire les paiements. Sinon, les frais ne s'affichent pas ; les paiements, eux, passent normalement.

## Rembourser un client

Quand une facture a été payée par carte avec Stripe, son avoir propose `Rembourser sur la carte du client` : voir [Régler un avoir](./credit-notes.md#rembourser-sur-la-carte-du-client).

## Ce que voit le client

Dès qu'un moyen de paiement en ligne est activé, l'e-mail de la facture et sa page en ligne affichent `Payer maintenant`. Le client est envoyé sur la page de paiement de Stripe ou de PayPal, puis revient sur sa facture. Le paiement est enregistré et la facture passe au statut **Payée**, sans rien faire de votre côté.

Avec Stripe, le client paie par carte bancaire, Apple Pay ou Google Pay, avec l'authentification 3-D Secure quand sa banque la demande. La page de paiement reste ouverte une heure : passé ce délai, il repart de `Payer maintenant`.

Avec PayPal, il se connecte à son compte et approuve le paiement. L'argent n'est prélevé qu'à son retour sur Augias : s'il ferme la page de PayPal avant, rien ne lui est débité. Si sa carte est refusée, PayPal lui propose d'en choisir une autre.

Il arrive que PayPal retienne un paiement, pour le vérifier ou parce que vous devez l'accepter dans votre compte PayPal. Le paiement est alors **En attente** et la facture reste à régler. Augias interroge PayPal toutes les heures : la facture passe au statut **Payée** quand l'argent est libéré.

S'il revient sans payer, le paiement est enregistré comme annulé et la facture reste à régler.

Les espèces, le virement et l'avoir ne sont jamais proposés aux clients : c'est vous qui les enregistrez.

## Encaisser vous-même en ligne

En enregistrant un paiement depuis la facture, vous pouvez aussi choisir une passerelle en ligne et laisser `Traiter le paiement en ligne` coché, par exemple pour un client présent qui paie sur votre ordinateur ou votre téléphone : vous êtes envoyé sur la page de paiement, et c'est lui qui valide le 3-D Secure auprès de sa banque. Une carte donnée par téléphone ne passe pas : sa banque demanderait cette validation au client.

## Voir aussi

- [Enregistrer un paiement](./recording-a-payment.md)
- [Envoyer, imprimer et télécharger une facture](./sending-invoices.md)
