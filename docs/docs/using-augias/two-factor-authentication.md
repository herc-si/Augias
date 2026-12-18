---
title: Authentification à deux facteurs
description: Protéger votre compte Augias par une seconde vérification à la connexion.
sidebar_position: 2
---

# Authentification à deux facteurs

L'authentification à deux facteurs ajoute une seconde vérification après le mot de passe. Même si quelqu'un connaît votre mot de passe, il lui faut encore votre téléphone ou votre messagerie pour se connecter.

:::info Sur le service hébergé
L'application d'authentification y est facultative, mais recommandée : votre IBAN figure sur vos factures. La mise en route vous la propose ; si vous choisissez `Plus tard`, elle reste dans la liste `Quelques réglages à effectuer` du tableau de bord. Un appareil marqué de confiance ne vous redemande le code que tous les 30 jours. Le code par e-mail n'y est pas proposé, car une messagerie piratée donnerait à la fois le lien de réinitialisation du mot de passe et le code.
:::

## Ouvrir les réglages

Cliquez sur votre avatar en haut à droite, choisissez `Profil`, puis `Authentification à deux facteurs` dans la navigation de la page. L'adresse directe est `/profile/2fa`.

## Choisir une méthode

Augias propose deux méthodes indépendantes. Vous pouvez activer l'une, l'autre ou les deux.

### Par e-mail

Augias vous envoie un code à 6 chiffres à chaque connexion, à l'adresse e-mail de votre compte.

Cliquez sur `Activer` sous **Authentification par e-mail**. Le badge à côté de la méthode passe à `Activé`.

### Par application d'authentification (TOTP)

Vous générez les codes à 6 chiffres dans une application comme Google Authenticator, Authy ou toute application compatible TOTP, sans connexion internet une fois configurée.

1. Cliquez sur `Activer` sous **Application d'authentification**. La fenêtre **Configurer l'application d'authentification** s'ouvre.
2. Ouvrez votre application et scannez le QR code affiché. Si vous ne pouvez pas le scanner, cliquez sur `Impossible de scanner ? Saisissez-le manuellement` pour afficher la clé secrète et tapez-la dans l'application.
3. L'application affiche un code à 6 chiffres. Saisissez-le dans le champ `Saisissez le code à 6 chiffres depuis votre application`.
4. Cliquez sur `Vérifier et activer`.

## Codes de secours

Quand vous activez une méthode, Augias génère une série de codes de secours à usage unique, pour le jour où vous n'avez plus accès à votre téléphone ou à votre messagerie.

La partie **Codes de secours** indique combien il en reste. Vous pouvez :

- **Voir les codes** : afficher les codes restants ;
- **Télécharger** : les enregistrer dans un fichier texte (`augias-backup-codes-AAAA-MM-JJ.txt`), à garder en lieu sûr ;
- **Régénérer les codes** : invalider tous les codes existants et en créer une nouvelle série.

:::warning
Chaque code de secours ne sert qu'une fois. Régénérer les codes invalide définitivement ceux que vous n'avez pas utilisés.
:::

## Se connecter avec la double authentification

Après le mot de passe, une page de vérification s'affiche. Saisissez le code à 6 chiffres reçu par e-mail ou affiché par votre application.

Cochez `Ne plus demander le code sur cet appareil pendant 30 jours` sur un ordinateur personnel que vous utilisez souvent : votre mot de passe vous sera toujours demandé, mais plus le code, pendant 30 jours.

La case `Rester connecté 7 jours (ni mot de passe ni code)` de la page de connexion va plus loin : pendant 7 jours, vous revenez dans Augias sans rien saisir. Ne la cochez que sur un appareil qui n'est qu'à vous.

### Avec un code de secours

Si vous n'avez plus votre téléphone, saisissez sur la page de vérification l'un de vos codes de secours (de la forme `A1B2C3-D4E5F6`) à la place du code à 6 chiffres. Reconfigurez ensuite votre application d'authentification sur votre nouveau téléphone.

### Plus de téléphone ni de codes de secours

Si vous travaillez à plusieurs dans une entreprise, demandez au propriétaire ou à un administrateur : il peut [réinitialiser votre double authentification](../companies/team-and-roles.md#réinitialiser-la-double-authentification-dun-membre) depuis la page de l'équipe, à condition que votre compte n'appartienne qu'à cette entreprise.

Sinon, sur le service hébergé, écrivez à [contact@herc-si.fr](mailto:contact@herc-si.fr) **depuis l'adresse e-mail de votre compte**. Indiquez :

- le SIRET (ou le SIREN) de votre entreprise ;
- le nom d'un de vos clients, tel que vous l'avez saisi dans Augias ;
- si vous avez déjà émis une facture, le numéro et le montant TTC de la dernière.

Si un téléphone mobile figure sur votre [profil](./user-profile.md), nous pouvons aussi vous envoyer un SMS pour confirmer la demande.

Après vérification, votre double authentification est réinitialisée et vous en êtes prévenu par e-mail. Vous vous connectez alors avec votre mot de passe, puis vous configurez de nouveau une application d'authentification depuis votre profil.

:::warning
Une demande envoyée depuis une autre adresse que celle du compte est refusée, même si vous indiquez que c'est votre nouvelle adresse : c'est ce qui empêche quelqu'un d'autre de se faire passer pour vous.
:::

## Appareils de confiance

Si vous avez fait confiance à un appareil à la connexion, la partie **Appareil de confiance** apparaît dans les réglages. Cliquez sur `Révoquer la confiance` pour que la double authentification soit de nouveau demandée sur cet appareil.

## Désactiver la double authentification

Cliquez sur `Désactiver` à côté de la méthode à couper. Si vous désactivez toutes les méthodes, vos codes de secours sont effacés aussi.

## Voir aussi

- [Votre profil](./user-profile.md)
- [Connexion avec Google](../integrations/google-oauth.md)
