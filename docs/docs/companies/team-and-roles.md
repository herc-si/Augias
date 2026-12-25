---
title: Équipe et rôles
description: Inviter des collaborateurs ou votre comptable, et choisir ce que chacun peut faire.
sidebar_position: 7
---

# Équipe et rôles

Invitez un associé, un collaborateur ou votre comptable dans votre entreprise, et donnez à chacun un rôle qui fixe ce qu'il peut voir et faire.

## Les rôles

| Rôle | Ce qu'il permet |
| --- | --- |
| **Propriétaire** | Tous les droits, y compris gérer l'abonnement, fermer l'entreprise et en transférer la propriété. |
| **Administrateur** | Tout sauf l'abonnement et la fermeture de l'entreprise : paramètres, membres, facturation, comptabilité. |
| **Facturation** | Clients, devis, factures, avoirs, paiements et achats. Consulte la comptabilité sans la modifier. Pas de paramètres. |
| **Comptable** | Consulte tout, tient la comptabilité et exporte les données. Ne crée ni ne modifie aucun document. |

Une entreprise a toujours un seul propriétaire : celui qui l'a créée, jusqu'à ce qu'il transfère la propriété.

## Inviter quelqu'un

Le propriétaire et les administrateurs peuvent inviter.

1. Ouvrez `Système` → `Utilisateurs`, puis cliquez sur `Inviter un utilisateur`.
2. Saisissez l'`Adresse e-mail` de la personne et choisissez son `Rôle dans l'entreprise`.
3. Cliquez sur `Envoyer l'invitation`.

La personne reçoit un e-mail avec un lien valable 7 jours. Si elle a déjà un compte Augias, l'entreprise s'ajoute à ses entreprises ; sinon, elle crée son compte depuis le lien. Tant qu'elle n'a pas accepté, l'invitation est dans l'onglet `Invitations en attente`, où `Renvoyer l'invitation` envoie un nouvel e-mail.

:::info
Sur le service hébergé, le nombre d'utilisateurs dépend de votre offre. Voir [Votre abonnement](../getting-started/subscription.md).
:::

## Changer un rôle ou retirer un accès

Dans l'onglet `Utilisateurs actifs`, la colonne `Rôle` se change directement dans la liste. `Retirer` enlève l'accès de la personne à l'entreprise : son compte n'est pas supprimé, et elle garde ses autres entreprises.

Un administrateur ne peut ni donner ni retirer le rôle de propriétaire.

## Réinitialiser la double authentification d'un membre

Un membre qui a perdu son téléphone et ses codes de secours ne peut plus se connecter. Le propriétaire, ou un administrateur pour les rôles qu'il peut attribuer, choisit `Réinitialiser la double authentification` sur sa ligne, puis confirme avec **son propre mot de passe**.

L'application, les codes de secours et les appareils de confiance du membre sont effacés. Il en est prévenu par e-mail. Il se connecte ensuite avec son seul mot de passe, jusqu'à ce qu'il configure une nouvelle application depuis son profil.

:::warning
Assurez-vous que c'est bien lui qui le demande, de vive voix ou au téléphone : la réinitialisation ouvre son compte à quiconque connaît son mot de passe.
:::

Le bouton n'apparaît pas pour un compte qui appartient aussi à d'autres entreprises : sa double authentification ne se réinitialise que par l'assistance, voir [Plus de téléphone ni de codes de secours](../using-augias/two-factor-authentication.md#plus-de-téléphone-ni-de-codes-de-secours). Personne ne réinitialise la sienne depuis cette page.

## Transférer la propriété

Le propriétaire peut choisir `Rendre propriétaire` sur un autre membre. Il devient alors administrateur. C'est le préalable pour qu'il puisse quitter l'entreprise.

Si l'entreprise est couverte par l'abonnement d'un cabinet, le nouveau propriétaire a 30 jours pour choisir sa propre offre. Et si cet abonnement s'arrête, un administrateur peut devenir propriétaire sans transfert. Voir [Votre cabinet gère votre société](../getting-started/subscription.md#votre-cabinet-gère-votre-société).

## Quitter une entreprise

Un membre qui n'est pas propriétaire peut `Quitter l'entreprise` depuis la même page. Il n'y aura plus accès, sauf nouvelle invitation.

## Voir aussi

- [Passer d'une entreprise à l'autre](./switching-between-companies.md)
- [Fermer une entreprise](./deleting-a-company.md)
