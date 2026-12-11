---
title: Facturation électronique (SUPER PDP)
description: Créer l'application SUPER PDP de votre installation, pour que les entreprises connectent leur compte en quelques clics.
sidebar_position: 10
---

# Facturation électronique (SUPER PDP)

Cette page s'adresse à la personne qui installe Augias. Sur le service hébergé, c'est déjà fait : suivez [Facturation électronique](../getting-started/electronic-invoicing.md).

Augias envoie les factures électroniques par [SUPER PDP](https://www.superpdp.tech), une plateforme agréée française (PA/PDP). Par défaut, chaque entreprise crée une application dans son propre compte SUPER PDP et colle son identifiant client et son secret dans Augias.

Si votre installation enregistre sa propre application auprès de SUPER PDP, les entreprises connectent plutôt leur compte. Elles sont envoyées sur SUPER PDP, où elles se connectent ou créent un compte, font vérifier l'entreprise et donnent l'accès à Augias. Elles ne copient jamais d'identifiants.

Cette étape est facultative. Sans application configurée, les réglages SUPER PDP demandent à chaque entreprise son identifiant client et son secret.

## Créer l'application sur SUPER PDP

1. Dans votre compte SUPER PDP, créez une application OAuth.
2. Donnez-lui comme adresse de redirection le retour SUPER PDP de votre installation :

   ```text
   https://votre-domaine-augias.example/electronic-invoicing/super-pdp/callback
   ```

   Le chemin est toujours `/electronic-invoicing/super-pdp/callback`. Le protocole et l'hôte sont ceux de l'adresse publique de votre installation.
3. Laissez les portées (scopes) vides, et copiez l'identifiant client et le secret.

:::info
Sur SUPER PDP, un compte de test (bac à sable) et un compte de production sont distincts. Les entreprises connectées par une application de test arrivent dans le bac à sable, et leurs factures ne partent nulle part pour de vrai.
:::

## Configurer Augias

Réglez deux variables d'environnement, puis redémarrez l'application :

| Variable | Description |
| --- | --- |
| `AUGIAS_SUPER_PDP_CLIENT_ID` | L'identifiant client de l'application. |
| `AUGIAS_SUPER_PDP_CLIENT_SECRET` | Le secret de l'application. |

Les deux doivent être renseignées pour que la connexion soit proposée aux entreprises. Si l'une est vide, les champs identifiant et secret reviennent.

Pour le paquet de distribution et les installations depuis les sources, ajoutez les valeurs au fichier `.env` à la racine de l'application :

```ini title=".env"
AUGIAS_SUPER_PDP_CLIENT_ID=votre-identifiant-client
AUGIAS_SUPER_PDP_CLIENT_SECRET=votre-secret
```

:::warning
Les jetons des entreprises connectées sont chiffrés avec le secret de l'application (`AUGIAS_APP_SECRET`). Si vous changez ce secret, chaque entreprise devra reconnecter son compte.
:::

## Serveur situé hors de l'Union européenne

Depuis le 20 décembre 2026, SUPER PDP n'accepte plus que les appels venant d'adresses IP situées dans l'Union européenne. Si votre serveur est ailleurs, en Suisse par exemple, faites passer ces appels par un relais (proxy HTTP) situé dans l'Union :

```ini title=".env"
AUGIAS_SUPER_PDP_PROXY=http://utilisateur:mot-de-passe@relais.exemple.fr:3128
```

Seuls les appels à SUPER PDP passent par ce relais ; le reste du trafic d'Augias sort directement. Les échanges restent chiffrés de bout en bout : le relais ne voit que le nom du serveur contacté. Limitez-le à la destination `api.superpdp.tech` et à l'adresse de votre serveur. Laissez la variable vide pour ne pas utiliser de relais.

Vérifiez où se situe votre adresse sortante avec [l'outil de MaxMind](https://www.maxmind.com/en/geoip-demo), celui qu'indique SUPER PDP.

## Laisser tourner le processus de fond

L'envoi des déclarations, la réception des factures et la mise à jour des statuts se font toutes les heures, par le [processus de fond](./distribution-package/cron-job-setup.md). Il garde aussi les connexions actives : un compte inutilisé pendant un an est déconnecté par SUPER PDP.

## Dépannage

### SUPER PDP refuse l'adresse de redirection

L'adresse de redirection de l'application SUPER PDP ne correspond pas exactement à celle qu'envoie Augias. Comparez le protocole, l'hôte et le chemin avec l'adresse publique de votre installation.

### Les champs identifiant et secret apparaissent encore

Les deux variables doivent être renseignées et non vides. Après les avoir changées, videz le cache de l'application avec `bin/console cache:clear`.
