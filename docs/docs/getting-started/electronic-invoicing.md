---
title: Facturation électronique
description: Connecter votre plateforme, envoyer et recevoir des factures électroniques, déclarer vos ventes aux particuliers, et quoi faire en cas d'erreur.
sidebar_position: 2
---

# Facturation électronique

Envoyez et recevez vos factures par voie électronique, déclarez vos ventes aux particuliers, et sachez quoi faire quand un message d'erreur s'affiche.

Le type choisi sur la fiche du client, `Professionnel` ou `Particulier`, décide de ce que fait Augias :

| Client | Ce que fait Augias | Ce que vous faites |
| --- | --- | --- |
| Professionnel avec SIREN ou SIRET | Dépose la facture sur la plateforme dès l'émission | Vérifier le SIREN avant d'émettre, puis suivre le statut |
| Professionnel sans SIREN ni SIRET | Rien : ni facture électronique, ni déclaration | Ajouter le SIREN s'il est français, et envoyer la facture par e-mail |
| Particulier | Déclare la vente à l'administration fiscale, si vous l'avez activé | Envoyer la facture par e-mail ou sur papier |

## Ce que dit la loi

Vous êtes concerné même si vous êtes micro-entrepreneur et que vous ne facturez pas la TVA.

| Vous êtes | Recevoir les factures de vos fournisseurs | Envoyer vos factures aux professionnels | Déclarer vos ventes aux particuliers |
| --- | --- | --- | --- |
| Auto-entrepreneur (micro-entrepreneur) | Obligatoire depuis le 1er septembre 2026 | Obligatoire à partir du 1er septembre 2027 | Obligatoire à partir du 1er septembre 2027 |
| Petite ou moyenne entreprise | Obligatoire depuis le 1er septembre 2026 | Obligatoire à partir du 1er septembre 2027 | Obligatoire à partir du 1er septembre 2027 |
| Grande entreprise ou entreprise de taille intermédiaire | Obligatoire depuis le 1er septembre 2026 | Obligatoire depuis le 1er septembre 2026 | Obligatoire depuis le 1er septembre 2026 |

Vous pouvez envoyer et déclarer dès maintenant, sans attendre 2027.

Sur impots.gouv.fr :

- [À partir de quand suis-je concerné ?](https://www.impots.gouv.fr/professionnel/questions/partir-de-quand-suis-je-concerne-par-la-reforme-de-la-facturation)
- [Franchise en base, micro-entrepreneur : suis-je concerné ?](https://www.impots.gouv.fr/professionnel/questions/franchise-en-base-micro-entrepreneur-ou-auto-entrepreneur-suis-je-concerne)
- [Mes clients sont à la fois des entreprises et des particuliers](https://www.impots.gouv.fr/professionnel/questions/mes-clients-sont-la-fois-des-entreprises-et-des-particuliers-par-quel)

:::info
Vos ventes à des entreprises étrangères devront aussi être déclarées, à partir du 1er septembre 2027 pour une PME ou une micro-entreprise : voir [Vendre à des entreprises étrangères](#vendre-à-des-entreprises-étrangères). Vos achats à des fournisseurs étrangers aussi, sauf les importations de biens : voir [Acheter à des entreprises étrangères](#acheter-à-des-entreprises-étrangères).
:::

## Connecter SUPER PDP

Augias passe par [SUPER PDP](https://www.superpdp.tech), une plateforme agréée française. L'étape `Activez la facturation électronique` du tableau de bord ouvre un assistant qui fait tout dans l'ordre :

1. Saisissez votre SIREN : la raison sociale, le SIRET, le numéro de TVA et l'adresse viennent de l'annuaire des entreprises. Cliquez sur `Enregistrer`.
2. Sur SUPER PDP, connectez-vous ou créez le compte de l'entreprise, puis donnez l'accès à Augias.
3. Attendez la vérification de l'entreprise. Augias vous prévient par e-mail quand elle est terminée ; aucune facture ne part avant.

Sur le service hébergé, la connexion demande un moyen de paiement enregistré. Si vous hébergez Augias vous-même, voir d'abord [Facturation électronique (SUPER PDP)](../installation-guide/super-pdp.md) dans le guide d'installation.

## Choisir ce qui est activé

Connecter SUPER PDP suffit pour recevoir. Envoyer et déclarer se règlent à part, dans `Paramètres`, onglet `Factures` :

| Vous voulez | SUPER PDP connecté | `Facture électronique` | `Déclarer mes ventes aux particuliers (e-reporting)` |
| --- | --- | --- | --- |
| Recevoir les factures de vos fournisseurs | Oui | Sans effet | Sans effet |
| Envoyer vos factures aux professionnels | Oui | Activé | Sans effet |
| Déclarer vos ventes aux particuliers | Oui | Sans effet | Activé |

- Les trois déclarations (ventes aux particuliers, ventes et achats avec des entreprises étrangères) sont activées dès l'ouverture du compte. Vous pouvez les désactiver jusqu'à la date où elles deviennent obligatoires pour votre entreprise : le 1er septembre 2027 pour une PME ou une micro-entreprise, le 1er septembre 2026 pour une entreprise de taille intermédiaire ou une grande entreprise, selon l'annuaire des entreprises. Cette date passée, elles restent activées.
- L'assistant active l'envoi. Si vous connectez SUPER PDP depuis `Paramètres` → `Facturation électronique`, l'envoi reste comme il était.
- Envoi désactivé, la facture est émise normalement et peut partir par e-mail, mais rien n'est déposé. Aucun message d'erreur ne s'affiche.
- Une facture émise avant l'activation ne part pas toute seule : ouvrez-la, puis `⋮ Plus d'actions`, `Envoyer la facture électronique`.
- Pour tout arrêter, y compris la réception, supprimez le fournisseur dans `Facturation électronique`. Son accès est aussi retiré sur SUPER PDP.

## Suivre une facture envoyée

`Envoyer au client` et `Émettre sans e-mail` déposent tous les deux la facture sur la plateforme. L'e-mail n'est qu'une copie.

Le cadre `Facturation électronique` de la facture affiche son historique. Augias le met à jour toutes les heures ; `Synchroniser maintenant` évite d'attendre.

| Statut | Ce que cela veut dire | Que faire |
| --- | --- | --- |
| `Déposée`, `Émise par la plateforme`, `Reçue par la plateforme du client` | La facture est en route | Rien |
| `Mise à disposition du client`, `Prise en charge` | Le client peut la lire ou la traite | Rien |
| `Approuvée`, `Approuvée partiellement` | Le client l'accepte, en tout ou en partie | Attendre le paiement ; si c'est partiel, voir l'écart avec lui |
| `Suspendue` | Il manque une information, par exemple une référence de commande | Demander au client ce qu'il attend |
| `En litige` | Le client conteste un point et donne son motif | Régler le désaccord ; au besoin, établir un avoir |
| `Refusée` | Le client ne paiera pas cette facture. C'est définitif | Lire le motif, puis établir un avoir, et une nouvelle facture si la vente tient toujours |
| `Rejetée`, `Irrecevable`, `Invalide` | Une plateforme a écarté la facture | Voir [Corriger une facture](#corriger-une-facture) |
| `Paiement transmis` | Le client indique avoir payé | Vérifier la banque, puis enregistrer le paiement |
| `Encaissée` | Le paiement reçu a été signalé | Rien, c'est terminé |

Beaucoup de clients ne répondent jamais sur la plateforme : une facture qui reste `Mise à disposition du client` n'est pas en erreur.

## Corriger une facture

Une facture déposée ne se modifie pas et ne s'annule pas : elle se corrige par un [avoir](../invoices/credit-notes.md).

| Situation | Que faire |
| --- | --- |
| L'envoi a échoué, rien n'a été déposé | Corriger la fiche du client ou le compte, puis renvoyer la même facture |
| Le client l'a reçue, et elle est fausse, en litige ou refusée | `⋮ Plus d'actions`, `Établir un avoir`, puis refaire une facture si la vente tient toujours |
| Elle a été déposée, puis rejetée par une plateforme | Augias ne la dépose pas une seconde fois. Lire le motif, puis [demander de l'aide](../using-augias/asking-for-help.md) avant d'établir un avoir |

## Vendre à des particuliers

Un particulier ne reçoit pas de facture électronique. Vous lui envoyez sa facture par e-mail ou sur papier, et Augias déclare la vente : c'est l'e-reporting.

1. Dans `Paramètres`, onglet `Factures`, vérifiez que `Déclarer mes ventes aux particuliers (e-reporting)` est activé. C'est le cas d'office pour un compte ouvert depuis décembre 2026.
2. Sur la fiche du client, choisissez `Particulier`. Aucun SIREN n'est demandé.
3. Émettez la facture et envoyez-la au client. Augias la déclare dans l'heure.

Seules les ventes faites à partir du jour de l'activation sont déclarées. Trois mois avant la date d'obligation, Augias vous rappelle d'activer la déclaration si vous vendez à des particuliers ; la date passée, le rappel devient une alerte.

Le suivi est décrit dans [Suivre l'e-reporting](../accounting/e-reporting.md).

## Vendre à des entreprises étrangères

Une entreprise établie hors de France ne reçoit pas de facture électronique par la plateforme. Vous lui envoyez sa facture par e-mail, et Augias déclare la vente.

1. Dans `Paramètres`, onglet `Factures`, vérifiez que `Déclarer mes ventes aux entreprises étrangères (e-reporting)` est activé.
2. Sur la fiche du client, choisissez `Entreprise` et indiquez une adresse avec son pays. Dans l'Union européenne, ajoutez son numéro de TVA intracommunautaire.
3. Émettez la facture et envoyez-la au client. Augias la déclare dans l'heure.

Ce réglage est indépendant de celui des particuliers. Là aussi, seules les ventes faites à partir du jour de l'activation sont déclarées, et Augias vous prévient à l'approche de la date d'obligation.

La Guadeloupe, la Martinique et La Réunion comptent comme la France : un client qui y est établi reçoit une facture électronique.

## Acheter à des entreprises étrangères

Un fournisseur établi hors de France ne vous envoie pas de facture électronique par la plateforme. C'est vous, l'acheteur, qui déclarez l'achat.

1. Dans `Paramètres`, onglet `Factures`, vérifiez que `Déclarer mes achats auprès d'entreprises étrangères (e-reporting)` est activé.
2. Sur la fiche du fournisseur, indiquez une adresse avec son pays. Dans l'Union européenne, ajoutez son numéro de TVA intracommunautaire.
3. Saisissez l'achat avec le numéro et la date de la facture du fournisseur, puis validez-le. Augias le déclare dans l'heure.

Sont déclarés les services et les biens achetés dans l'Union européenne. Les importations, les brouillons et les paiements ne le sont pas. Voir [Suivre l'e-reporting](../accounting/e-reporting.md).

## Recevoir les factures de vos fournisseurs

Les factures envoyées par la plateforme arrivent seules dans vos achats. Vous pouvez y répondre :

- **Accepter** : la réponse est définitive. Payer un achat resté sans réponse vaut aussi acceptation.
- **Mettre en litige** : un motif est obligatoire et la facture reste ouverte.
- **Refuser** : un motif est obligatoire et la réponse est définitive.

Quand vous enregistrez le paiement, Augias le signale au fournisseur.

## Dépannage

Si la facture n'est pas partie, corrigez la cause, puis renvoyez la même : `⋮ Plus d'actions`, `Envoyer la facture électronique`.

### L'annuaire de la facturation électronique ne connaît pas ce client

La facture est partie : ne la renvoyez pas. Mais le client ne reçoit aucun statut, et son paiement ne peut pas lui être signalé. Envoyez-lui le PDF par e-mail et vérifiez son SIREN. Après un paiement, Augias recherche son adresse pendant un mois.

Si le client vous communique son adresse de facturation électronique (par exemple `0225:123456789`), ajoutez-la à sa fiche, sous `Autres identifiants`, avec le type `Adresse électronique`.

### Le client n'est pas joignable par la facturation électronique

La facture n'est pas partie. Corrigez le SIREN ou l'adresse électronique sur la fiche du client, puis renvoyez-la.

### SUPER PDP n'a pas encore vérifié l'identité de l'entreprise

Attendez : Augias vérifie toutes les heures. Renvoyez ensuite les factures en échec. Si cela dure, [demandez de l'aide](../using-augias/asking-for-help.md).

### SUPER PDP a refusé de lier ces identifiants à l'entreprise

Aucune facture ne peut partir. [Demandez de l'aide](../using-augias/asking-for-help.md).

### SUPER PDP ne reconnaît plus l'accès donné à Augias

L'accès a été retiré sur SUPER PDP, ou le compte est resté inutilisé un an. Dans `Facturation électronique`, ouvrez SUPER PDP, cliquez sur `Connecter le compte`, puis renvoyez les factures en échec. Pour passer à un autre compte, cliquez sur `Reconnecter`.

### SUPER PDP n'a pas ouvert la connexion

Le message reprend la réponse de SUPER PDP. S'il a refusé le SIREN de l'entreprise, Augias a déjà réessayé sans lui. Vous pouvez utiliser Augias dès maintenant et connecter SUPER PDP plus tard, depuis le tableau de bord. D'ici là, vos factures ne partent pas par facturation électronique. Si cela persiste, écrivez à l'assistance.

### Cette connexion à SUPER PDP a expiré ou a déjà servi

Vous êtes revenu de SUPER PDP plus d'une heure après avoir quitté Augias, dans un autre navigateur, ou vous avez rechargé la page de retour. Recommencez depuis `Facturation électronique`.

### Impossible de générer ou d'envoyer le document Factur-X

Vérifiez les données de votre entreprise, du client et des lignes, puis renvoyez la facture. Si l'échec persiste, [demandez de l'aide](../using-augias/asking-for-help.md).

### La facture électronique était déjà sur la plateforme

Rien à faire : elle n'a pas été déposée deux fois.

### Elle ne porte que des débours

Rien à faire : une note de débours n'est pas une facture et ne passe pas par la plateforme.
