---
title: Recettes et dépenses d'abord
description: Tenir ses recettes et ses dépenses quand on est professionnel de santé libéral, sans facture aux patients.
sidebar_position: 9
---

# Recettes et dépenses d'abord

Ce mode s'adresse aux professionnels de santé libéraux : infirmiers, kinésithérapeutes, orthophonistes, pédicures-podologues… Payés par l'Assurance maladie, les mutuelles et les patients, ils tiennent des recettes et des dépenses, pas des factures.

:::info
Augias ne remplace pas votre logiciel de soins : la feuille de soins et la télétransmission restent dans votre logiciel agréé.
:::

:::warning[Pas sur le service en ligne]
Ce mode n'existe que si vous installez Augias vous-même. Le nom d'un patient, ou son numéro de dossier, peut être une donnée de santé, et héberger ces données pour quelqu'un d'autre demande une certification (hébergeur de données de santé, HDS) que le service en ligne n'a pas. N'y enregistrez aucune donnée de santé.

Si votre installation est chez un hébergeur, il doit être certifié HDS. Vérifiez aussi où vont vos sauvegardes, et ce que vous envoyez à l'assistant.
:::

## Choisir ce mode

- À la création du compte ou d'une société, répondez `Je suis professionnel de santé libéral` à `Votre activité`. Augias choisit aussi le régime `France — Profession libérale au réel (BNC, déclaration 2035)` et ne facture pas de TVA : le `Motif d'exonération` est celui des soins (article 261, 4-1° du CGI).
- Pour une société qui existe déjà, ouvrez `Paramètres`, changez `Votre activité`, puis choisissez le `Régime fiscal` dans l'onglet `Comptabilité`. Changer d'activité ne change ni le régime, ni le `Motif d'exonération` : choisissez `Soins d'un professionnel de santé` dans le même onglet.

Vos soins exonérés ne sont pas déclarés dans l'e-reporting. Vos achats à des entreprises étrangères le sont toujours. Si vous avez aussi une activité qui n'est pas du soin, demandez à votre comptable quel motif choisir : il vaut pour toute la société.

## Ce qui change

- Le menu commence par `Recettes`, `Dépenses`, `Factures d'achat` et la banque. Vos factures, avoirs, paiements et clients sont regroupés sous `Facturation`.
- L'accueil montre les recettes et les dépenses du mois, ce qui reste, et les lignes de banque à traiter.
- Le bouton de création propose d'abord une recette, une dépense ou un relevé bancaire.

Les devis et le catalogue quittent le menu. Rien n'est supprimé : repassez sur `Je facture des clients` pour les retrouver.

## Enregistrer une recette

1. Dans le menu, ouvrez `Recettes`, puis ajoutez une écriture.
2. Saisissez la date où l'argent est arrivé, le montant et qui a payé : Assurance maladie, mutuelle, patient.
3. Pour le règlement d'un patient, mettez dans `Pièce justificative` son numéro de dossier ou de facture dans votre logiciel de soins.

Comptez une ligne par virement de l'Assurance maladie ou d'une mutuelle, et une ligne par règlement de patient. Deux regroupements sont admis :

- les paiements en espèces de moins de 76 € chacun, en un total par jour, si vous gardez le détail ;
- les chèques, en un total par remise en banque, si vous gardez le bordereau avec le nom des payeurs.

### Pourquoi une référence et pas un nom

Le livre des recettes doit permettre de retrouver qui a payé. Un professionnel tenu au secret peut remplacer le nom par une référence à un autre document, à condition de donner l'identité à l'administration fiscale si elle la demande. L'administration ne peut pas demander la nature des soins. La règle est dans la [doctrine fiscale sur les obligations comptables](https://bofip.impots.gouv.fr/bofip/4809-PGP.html). Gardez donc le détail dans votre logiciel de soins.

:::warning
N'écrivez jamais le nom d'un patient, ni dans le libellé, ni dans une pièce jointe.
:::

## Enregistrer une dépense

Ouvrez `Dépenses`, puis `Nouvelle dépense`. Joignez le justificatif : sur un téléphone, vous pouvez le photographier. Une facture de fournisseur saisie dans `Factures d'achat` entre seule dans les dépenses quand vous enregistrez son paiement : ne la saisissez pas deux fois.

## Classer pour la déclaration 2035

Chaque écriture a une `Rubrique`, qui dit où elle va dans la déclaration 2035 : `Achats`, `Véhicule`, `Cotisations sociales obligatoires`, `Honoraires rétrocédés`… Des exemples accompagnent chaque choix.

- Une recette est classée d'office dans `Recettes`.
- Le paiement d'une facture d'achat reprend la dernière rubrique utilisée pour ce fournisseur.
- Une écriture laissée `À classer` peut être complétée plus tard, tant que sa période n'est pas clôturée.

Trois rubriques restent hors du résultat : `Personnel, non déductible` (prélèvement pour soi, impôt sur le revenu, capital d'emprunt), `Matériel à amortir` (plus de 500 € hors taxes) et `Hors recettes` (apport personnel, emprunt reçu).

:::tip
Un prélèvement de l'Urssaf mélange plusieurs rubriques : cotisations obligatoires, CSG déductible, CSG non déductible, formation professionnelle. Saisissez une écriture par part, d'après votre échéancier.
:::

## Classer une opération depuis la banque

L'essentiel de votre argent circule sans facture : virements de l'assurance maladie, cotisations, carburant. [Importez votre relevé](./importing-bank-statements.md), puis traitez chaque opération dans la liste `Comptabilité` → `Banque` :

1. Choisissez la rubrique. Pour une rentrée d'argent, `Recettes` est déjà choisi.
2. Indiquez qui a payé, ou qui a été payé.
3. Cliquez sur `Enregistrer la recette` ou `Enregistrer la dépense`.

L'opération suivante de la même personne ou du même organisme arrive avec sa rubrique et son nom déjà remplis : un clic suffit. `Annuler` retire l'écriture de vos livres, tant qu'ils ne sont pas clôturés à cette date.

Pour un prélèvement à répartir entre plusieurs rubriques, comme celui de l'Urssaf, saisissez vos écritures à la main puis cliquez sur `Écarter`.

:::warning
Pour le paiement d'un patient, écrivez son numéro de dossier ou de facture, jamais son nom. Augias ne recopie pas les noms du relevé dans vos recettes.
:::

## Lire la page Déclaration 2035

Ouvrez `Comptabilité` → `Déclaration 2035`. Vos recettes et vos dépenses de l'année y sont rangées par ligne et par case, comme sur la page 2035-A du formulaire de 2026. Un avertissement signale ce qui reste à classer, avec son montant. `Exporter en CSV` télécharge un fichier CSV pour votre comptable.

:::warning
Cette page aide à préparer la déclaration, elle ne l'envoie pas. Le résultat affiché ne tient pas compte des corrections de la page 2035-B : amortissement du matériel, part privée de la voiture ou du téléphone, barème kilométrique, plafonds Madelin, exonérations. Augias ne calcule pas non plus vos cotisations. Faites vérifier la déclaration par votre comptable ou votre association de gestion.
:::

## Voir aussi

- [Vos livres](./your-books.md)
- [Importer des relevés bancaires](./importing-bank-statements.md)
