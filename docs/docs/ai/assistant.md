---
title: Assistant intégré
description: Poser des questions sur votre activité, à l'écrit ou à la voix, et faire préparer devis, factures et fiches par l'assistant d'Augias.
sidebar_position: 1
---

# Assistant intégré

L'assistant répond à vos questions sur votre entreprise et prépare des modifications à votre demande. Chaque modification vous est montrée avant d'être faite.

## Ouvrir l'assistant

Cliquez sur `Assistant` dans la barre du haut. Sur téléphone, touchez le bouton rond en bas à droite de l'écran.

Une fenêtre s'ouvre par-dessus la page. Elle reste ouverte quand vous changez de page, avec la conversation et le texte en cours de saisie. Pour la fermer, cliquez sur la croix ou appuyez sur Échap.

Tapez votre question puis appuyez sur Entrée, ou cliquez sur `Demander`. Pour aller à la ligne, utilisez Maj+Entrée. `Nouvelle conversation` efface l'échange et repart de zéro.

## Activer l'assistant

L'assistant est désactivé au départ. Seul le **propriétaire** de l'entreprise peut l'activer : à la première ouverture, il voit ce qui est envoyé et à qui, puis clique sur `Activer l'assistant`.

Les autres membres voient le message « L'assistant n'est pas activé pour cette entreprise » tant que le propriétaire ne l'a pas fait. Le propriétaire peut le désactiver à tout moment avec le lien `Désactiver l'assistant`, sous le champ de saisie. Cela vaut pour toute l'entreprise et efface la conversation en cours.

:::info
Vos questions, les données de l'entreprise nécessaires pour y répondre (clients, documents, montants) et le texte des [factures PDF de fournisseurs](../accounting/supplier-invoices.md#depuis-un-pdf-ordinaire) que vous importez sont traités par le service d'IA de Scaleway, à Paris. Scaleway ne s'en sert pas pour entraîner les modèles, et les éditeurs des modèles n'y ont pas accès. Voir la [politique de confidentialité](/legal/politique-de-confidentialite).
:::

## Poser une question

L'assistant lit les données de l'entreprise ouverte pour répondre. Quelques exemples :

- « Qui me doit de l'argent, et depuis quand ? »
- « Quel est mon chiffre d'affaires du trimestre ? »
- « Quelles factures électroniques ai-je reçues cette semaine ? »
- « Que me reste-t-il à payer à mes fournisseurs ? »
- « Combien me reste-t-il cette année, achats et cotisations déduits ? »

Il respecte votre rôle dans l'entreprise : il ne lit rien que vous ne pourriez pas ouvrir vous-même.

## Demander comment faire

L'assistant cherche aussi dans cette documentation. Demandez-lui par exemple :

- « Comment annuler une facture déjà envoyée ? »
- « Où changer le logo sur mes factures ? »
- « À quoi sert le statut En retard ? »

Il répond d'après les pages trouvées et donne le lien de celle qu'il a utilisée. Si la documentation n'en parle pas, il le dit.

Sur le service hébergé, si votre demande porte sur une fonction que votre offre ne comprend pas, ou si une limite est atteinte, il vous le dit et donne le lien vers les offres.

## Faire un calcul

L'assistant fait aussi les calculs d'un chantier ou d'un devis : un métré, une surface, le nombre de rouleaux ou de pots à commander, un prix de vente à partir d'un prix d'achat et d'une marge. Par exemple : « Piscine de 8 m sur 4, profondeur de 1,20 m à 1,80 m, rouleaux de 1,65 m sur 25 m, 10 % de chutes : combien de rouleaux ? Prix d'achat 600 € le rouleau, coefficient 1,4. »

Sous sa réponse, un **Détail du calcul** reprend chaque étape (« fond : 8 × 4 = 32 »), pour que vous puissiez vérifier d'où vient chaque chiffre. Il dit aussi ce qu'il a compté ou laissé de côté. Les chiffres viennent de vous ou du catalogue : s'il lui manque une dimension, la taille d'un rouleau ou ce que vous voulez compter (l'eau ou le revêtement), il vous le demande au lieu de le deviner. Si vous lui dites de continuer sans, il prend une valeur courante et la présente comme une hypothèse à confirmer.

Pour un prix de vente, il reprend celui du produit au catalogue. Pour un article qui n'en a pas, il applique votre **marge habituelle** : un coefficient (1,4 pour 40 % de plus) à régler dans **Réglages → Devis → Marge habituelle**. Sans ce réglage, il vous demande le coefficient.

:::warning
L'assistant est un modèle d'intelligence artificielle : il peut se tromper. Vérifiez un chiffre important dans l'écran correspondant avant de vous en servir.
:::

## Vérifier le paramétrage

Demandez « Ma société est-elle bien paramétrée ? » ou « Suis-je prêt à facturer ? ». L'assistant relit vos réglages point par point : nom, adresse, SIREN, SIRET, numéro de TVA, coordonnées, logo, devise, IBAN, régime et TVA, numérotation, conditions par défaut, moyens de paiement et facturation électronique. Il dit d'abord ce qui manque, puis ce qui est conseillé, avec pour chacun le lien vers l'écran où le régler.

Quand votre SIREN ou votre SIRET est renseigné, il compare aussi vos réglages avec l'[annuaire des entreprises](https://annuaire-entreprises.data.gouv.fr/) : l'établissement existe et est en activité, le SIRET appartient bien au SIREN, le nom, le code postal et la commune correspondent, le numéro de TVA est celui qui découle du SIREN, la date de début d'activité est la même. Pour un entrepreneur individuel en diffusion partielle, le nom et la rue ne sont pas publics : l'assistant le dit au lieu de les déclarer faux. Il ne corrige pas votre identité lui-même : l'écran **Facturation électronique** la reprend de l'annuaire.

## Faire une modification

Demandez ce que vous voulez faire, par exemple « Ajoute au catalogue Conseil à 80 € de l'heure » ou « Crée un devis pour Dupont, 3 heures de conseil ». Avant de créer quoi que ce soit, l'assistant affiche une carte qui détaille ce qui sera fait : le nom du client, chaque ligne, les montants, l'unité.

- `Confirmer` fait la modification, puis l'assistant vous en rend compte.
- `Annuler` ne fait rien.
- Poser une autre question abandonne la modification proposée.

Une demande, une seule carte : si vous demandez plusieurs choses à la fois (une catégorie, un article, un client et son devis, par exemple), la carte les liste toutes, avec leurs détails, et une confirmation les fait toutes. Rien n'est créé avant. L'assistant peut :

- créer, modifier ou dupliquer un devis ou une facture, transformer un devis en facture, créer une facture d'acompte : les documents créés restent en brouillon ;
- ajouter ou modifier un article du catalogue, une catégorie ;
- créer ou modifier un client, un fournisseur ou un contact, ajouter une adresse ou un identifiant fiscal ;
- envoyer un devis, une facture ou une relance, enregistrer un paiement ;
- saisir un achat en brouillon, le valider, enregistrer son paiement au fournisseur. Par exemple : « Saisis un achat de 120 € chez Papeterie Martin, facture F-118 du 2 décembre » ;
- préparer ou modifier un [avoir](../invoices/credit-notes.md) en brouillon, total ou partiel, puis l'émettre ou l'envoyer. Un avoir ne dépasse jamais ce qui a été facturé ;
- saisir l'[avoir d'un fournisseur](../accounting/supplier-invoices.md#les-avoirs-fournisseurs), et le modifier tant qu'il est en brouillon ;
- supprimer un brouillon (facture, devis, avoir, achat), ou un client ou un fournisseur **sans aucun document** ;
- modifier les coordonnées de l'entreprise (e-mail, téléphone, adresse), sa devise, son IBAN, son BIC et le nom de sa banque, les conditions par défaut des factures et des devis, la marge habituelle. Le SIRET, le numéro de TVA, le logo, le régime, la TVA, la numérotation et la facturation électronique se règlent dans leurs écrans : l'assistant vous en donne le lien.

Si un client porte déjà ce nom, l'assistant reprend sa fiche ; dites-lui s'il s'agit d'une autre personne. Il ne refait pas non plus un devis ou une facture identique à un brouillon de moins d'une heure : demandez-lui de le dupliquer si vous voulez une copie.

Un envoi, un paiement, l'émission d'un avoir, la validation d'un achat, une suppression ou un changement des réglages de l'entreprise ne se mélangent pas aux autres modifications : ils ont leur propre carte. Plusieurs du même genre, comme trois relances ou trois brouillons à supprimer, vont sur une seule carte. Une suppression est définitive : la carte indique chaque document ou fiche concernés. Un achat dont la facture est [déjà enregistrée](../accounting/supplier-invoices.md#une-facture-déjà-enregistrée) est refusé.

Il ne supprime rien d'autre, n'impute et ne rembourse pas un avoir, ne répond pas à vos fournisseurs et ne touche ni aux taux de taxe, ni aux livres comptables : il vous explique comment le faire dans Augias. Un membre dont le rôle ne permet pas de modifier les documents, comme un comptable, ne peut rien faire faire à l'assistant, même en confirmant. Seuls le propriétaire et les administrateurs peuvent lui faire changer les réglages de l'entreprise.

:::tip
Regardez surtout les montants sur la carte : c'est là qu'une erreur de compréhension se voit, par exemple 0,80 € au lieu de 80 €.
:::

## Parler à l'assistant

Touchez le bouton micro à côté de `Demander`, parlez, puis touchez-le à nouveau pour terminer. Votre question est transcrite et envoyée automatiquement. Un enregistrement s'arrête de lui-même au bout de 30 secondes.

La première fois, le navigateur vous demande l'autorisation d'utiliser le micro. La voix est transcrite par Scaleway, à Paris, comme les questions écrites ; HERC SI ne conserve pas l'enregistrement. Une modification demandée à la voix passe, elle aussi, par la carte de confirmation.

## Questions par mois

Sur le service hébergé, chaque offre comprend un nombre de questions par mois pour l'entreprise. La lecture d'une facture PDF de fournisseur compte pour une question. Le compteur est affiché sous le champ de saisie, par exemple « 12 / 200 questions ce mois-ci ». Une fois le nombre atteint, l'assistant le dit et reprend le premier jour du mois suivant. L'offre Découverte ne comprend pas l'assistant.

Pendant les 30 jours d'essai, vous avez 20 questions en tout pour l'essayer, par exemple « 3 / 20 questions offertes avec l'essai ». Elles ne se renouvellent pas au changement de mois. Pour continuer ensuite, choisissez l'offre Solo ou une offre supérieure.

## En auto-hébergé

L'assistant n'apparaît que si l'administrateur l'a configuré : rien ne part vers un service tiers sinon. Il n'y a pas de limite de questions. Il se règle par des variables d'environnement, comme toute variable d'Augias (fichier `.env` à la racine de l'application pour le paquet de distribution) :

| Variable | Rôle |
|---|---|
| `AUGIAS_ASSISTANT_BASE_URL` | L'adresse d'une API compatible OpenAI, sans `/chat/completions` : Scaleway, Infomaniak, Mistral, ou un modèle local servi par Ollama. |
| `AUGIAS_ASSISTANT_API_KEY` | La clé de cette API. |
| `AUGIAS_ASSISTANT_MODEL` | Le nom du modèle. Il doit savoir appeler des outils et, pour lire les factures PDF, répondre selon un schéma JSON. |
| `AUGIAS_ASSISTANT_TRANSCRIPTION_URL` | Facultatif : l'adresse complète d'un service de transcription compatible OpenAI (`…/audio/transcriptions`). Sans elle, pas de micro. |
| `AUGIAS_ASSISTANT_TRANSCRIPTION_MODEL` | Le modèle de transcription, par exemple `whisper-large-v3`. |

Le micro ne fonctionne qu'en HTTPS : les navigateurs ne l'autorisent pas ailleurs.

## Voir aussi

- [Serveur MCP](./mcp-server.mdx) : relier un agent d'IA externe, comme Claude, à Augias.
