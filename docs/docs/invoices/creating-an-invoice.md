---
title: Créer une facture
description: Créer une facture dans Augias et l'envoyer à un client.
sidebar_position: 1
---

# Créer une facture

Pour créer une facture, ouvrez `Facturation` → `Factures de vente` dans le menu latéral et cliquez sur `Créer une facture`.

![La liste des factures avec le bouton de création](/img/invoices/invoice-list.png)

## Choisir le client

Commencez par indiquer à qui s'adresse la facture. Deux possibilités :

- `Client existant` : choisir un client dans la liste ;
- `Nouveau client` : le créer sur place, en saisissant son nom, le nom du contact et son adresse e-mail. Le client est enregistré automatiquement.

![Le formulaire de facture en mode nouveau client, avec les champs du client et du contact](/img/invoices/create-invoice-new-client.png)

## En-tête de la facture

Le client choisi, renseignez l'en-tête :

| Champ | Obligatoire | Description |
| --- | --- | --- |
| **Objet** | Non | En quelques mots, ce sur quoi porte la facture. Il s'affiche au-dessus des lignes. Repris du devis ou de la facture récurrente d'origine. |
| **Date de facture** | Oui | La date d'émission. Aujourd'hui par défaut. |
| **Date d'échéance** | Non | La date limite de paiement, remplie d'office : 30 jours après la date de facture, ou le délai écrit dans vos conditions (« Paiement à 45 jours »). Changez-la ou videz-la si besoin. |
| **Date de livraison** | Non | Si les biens sont livrés, ou le service rendu, à une autre date que celle de la facture. Laissez vide sinon : la facture l'imprime quand elle est remplie. |
| **Remise** | Non | Une remise sur toute la facture : saisissez une valeur et choisissez `%` pour un pourcentage, ou le symbole de la devise pour un montant. |

La facture n'a pas encore de numéro : il lui est attribué à la finalisation, dans la suite réglée dans les paramètres. Un brouillon affiche `Numéro attribué à la finalisation`.

![Le formulaire de facture avec l'en-tête et la section des lignes vide](/img/invoices/create-invoice-form.png)

## Lignes

Une facture compte au moins une ligne. Les lignes s'ouvrent une fois le client choisi, puisqu'elles se chiffrent dans sa devise ; cliquez sur `Ajouter un article` pour en ajouter. `Ajouter une note` insère une ligne de texte seul, sans montant, par exemple pour séparer deux parties de la facture.

Pour reprendre un bien ou un service enregistré, choisissez-la dans `Depuis le catalogue…`, voir [Votre catalogue](../catalog/your-catalogue.md).

Chaque ligne comporte :

| Champ | Description |
| --- | --- |
| **Description** | Le bien ou le service facturé. Plusieurs lignes de texte possibles. |
| **Prix** | Le prix unitaire. |
| **Quantité** | `1` par défaut. Jusqu'à six décimales, pour facturer exactement des fractions d'heure, une consommation ou un poids. |
| **Unité** | Ce que compte la quantité : `Unité`, `Heure`, `Jour`, `Mois`, `Kilogramme`, `Litre`, `Mètre` ou `Forfait`. Reprise de l'article quand vous l'ajoutez depuis le catalogue. Le PDF l'affiche après la quantité, et la facture électronique la transmet. |
| **TVA** | Le taux de la ligne. Si vous facturez la TVA, une nouvelle ligne s'ouvre avec votre taux normal ; choisissez-en un autre si besoin. Aucun taux n'est mis d'office pour un professionnel établi à l'étranger. Les taux se gèrent dans `Système` → `Taux de taxe`. |
| **Nature** | `Bien` ou `Service`, les deux boutons sous la description. Une nouvelle ligne prend celle de votre `Activité principale`, un article du catalogue la sienne. Elle fixe quand la TVA est due et, en micro-entreprise, à quel chiffre d'affaires la vente compte : voir [Vos livres](../accounting/your-books.md#ventes-et-prestations-sur-une-même-facture). |
| **Débours** | L'interrupteur à côté de la nature, pour une somme avancée au nom du client et refacturée à l'euro près, sans taxe. Voir [Refacturer des débours](./disbursements.md). |

La colonne **Total** et le cadre **Totaux** à droite se mettent à jour pendant la saisie.

Une fois la facture enregistrée, sa page rappelle la nature de chaque ligne par une étiquette `Bien` ou `Service` à côté de la description. Le PDF et la page que voit le client ne la montrent pas.

:::info
La taxe s'applique ligne par ligne, et non à la facture entière. Chaque ligne peut avoir son propre taux. Si une ligne n'a pas de TVA alors que vous la facturez, Augias vous le signale avant d'émettre la facture.
:::

## Conditions et notes

Cliquez sur **Conditions & Notes** en bas du formulaire pour déplier cette section facultative.

![La section Conditions & Notes dépliée](/img/invoices/create-invoice-terms-notes.png)

- **Conditions** : vos conditions de paiement. Ce texte figure sur la facture et le client le voit. Une nouvelle facture s'ouvre avec vos [conditions par défaut](./default-terms.md), rédigées pour un professionnel ou pour un particulier selon le client choisi.
- **Notes** : des notes pour vous seul. Elles n'apparaissent **pas** sur la facture ni sur le PDF.

## Enregistrer la facture

En bas du formulaire :

| Bouton | Effet |
| --- | --- |
| **Enregistrer comme brouillon** | Enregistre la facture sans l'envoyer, au statut **Brouillon**. Vous pourrez la modifier puis la finaliser plus tard. |
| **Enregistrer et envoyer au client** | Émet la facture (elle prend son numéro et passe **En attente**), la transmet par facturation électronique si le client est concerné, et l'envoie par e-mail aux contacts choisis (à ceux du client si aucun n'est coché). |
| **Émettre sans e-mail** | Dans le menu à côté du bouton d'envoi : émet la facture et la transmet par facturation électronique si le client est concerné, sans e-mail. Vous pourrez l'envoyer par e-mail plus tard. |

Avant d'émettre, Augias affiche un récapitulatif : la facture prendra son numéro définitif et ne pourra plus être modifiée, et elle partira par facturation électronique, par e-mail (avec les adresses), ou les deux.

:::info Émettre, c'est transmettre
Pour un client professionnel (case **Entreprise** cochée, SIREN ou SIRET renseigné), émettre une facture, c'est la déposer sur la plateforme de facturation électronique : c'est cette copie qui fait foi. Augias la transmet donc dès l'émission, quel que soit le bouton utilisé, et ne la dépose jamais deux fois. L'e-mail reste une copie pour le client. Il faut que la facturation électronique soit activée et un compte [SUPER PDP](../getting-started/electronic-invoicing.md) connecté.
:::

:::tip
Gardez le brouillon tant que vous travaillez sur la facture. Une fois émise, une facture se corrige par un [avoir](./credit-notes.md).
:::
