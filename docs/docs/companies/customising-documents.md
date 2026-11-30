---
title: Personnaliser vos documents
description: Choisir un modèle pour vos factures et devis, régler votre couleur de marque et ajouter un pied de page à chaque page.
sidebar_position: 5
---

# Personnaliser vos documents

Donnez à vos factures, devis et avoirs l'image de votre entreprise : un modèle, votre logo, votre couleur et un pied de page sur chaque page. Ouvrez `Paramètres`, onglet `Design`.

## Logo et coordonnées

Le logo, le nom, l'adresse, l'e-mail et le téléphone imprimés sur les documents viennent de l'onglet `Société` des paramètres. C'est là que vous déposez votre logo. Il figure sur les factures, les devis, les avoirs et les notes de débours.

## Choisir un modèle

Sous `Modèle de facture & devis`, choisissez l'un des modèles. Chaque carte en montre un aperçu ; cliquez dessus pour l'ouvrir en grand avec des données d'exemple. Le modèle s'applique aux PDF de vos factures et devis, aux e-mails qui les envoient et à la page que le client ouvre depuis le lien.

Le modèle `Augias`, aux couleurs de l'application, est celui par défaut : c'est lui qu'utilisent vos documents tant que vous n'en choisissez pas un autre. Il porte toutes les mentions des autres modèles et reprend votre couleur de marque si vous en avez réglé une.

Les avoirs gardent une mise en page à eux, assortie aux factures qu'ils corrigent.

:::info
Sur le service hébergé, le modèle `Augias` est inclus dans toutes les offres. Le choix d'un autre modèle fait partie des offres qui incluent les modèles personnalisés. En auto-hébergement, tous les modèles sont toujours disponibles.
:::

## Couleur de marque

Saisissez votre couleur en code hexadécimal, par exemple `#1e4976`, dans `Couleur de marque`. Elle colore les lignes du total et du solde, le titre des conditions et le bouton de paiement sur tous les modèles, ainsi que le titre des avoirs. Le texte posé dessus passe seul en blanc ou en foncé pour rester lisible.

Laissez le champ vide pour garder les couleurs propres à chaque modèle.

## Pied de page

Le `Pied de page` est un texte répété au bas de chaque page, jusqu'à 400 caractères. C'est la place de ce que la loi française demande aux factures au-delà de l'essentiel : forme juridique et capital, numéro d'immatriculation, pénalités de retard, indemnité forfaitaire de recouvrement.

La page réserve la place du pied de page : un texte long ne déborde jamais sur le contenu.

Vos coordonnées bancaires ne vont pas dans le pied de page : elles ont leur place dans l'onglet `Société` et s'impriment près des totaux des factures que vos clients doivent encore payer. Voir [Coordonnées bancaires](./bank-details.md).

## Dépannage

### Ma couleur ne s'affiche pas

La valeur doit être un code couleur hexadécimal : `#` suivi de trois ou six caractères parmi `0` à `9` et `a` à `f`, comme `#1e4976` ou `#fc0`. Toute autre valeur est ignorée et les couleurs du modèle s'appliquent.

### Le modèle choisi n'est pas utilisé

Sur le service hébergé, le modèle ne s'applique que tant que votre offre inclut les modèles personnalisés. Si votre offre a changé, les documents reprennent le modèle `Augias` jusqu'à ce que vous choisissiez une offre qui les inclut.
