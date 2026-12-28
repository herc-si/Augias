---
title: Politique de confidentialité
description: Quelles données Augias traite, à quel titre, avec qui, et pendant combien de temps.
---

# Politique de confidentialité

Dernière mise à jour : 28 décembre 2026

## 1. Deux rôles qu'il faut distinguer

Cette distinction commande tout le reste.

**HERC SI est responsable de traitement** pour les données qui servent à vous fournir le service : votre compte, votre abonnement, vos échanges avec le support, les journaux techniques.

**HERC SI est sous-traitant**, au sens de l'article 28 du RGPD, pour les données que **vous saisissez sur vos propres clients** : leurs noms, adresses, coordonnées, factures et paiements. De ces données, **vous êtes le responsable de traitement**. HERC SI ne les traite que sur votre instruction, pour faire fonctionner le service, et à aucune autre fin. Les conditions de cette sous-traitance figurent en [annexe](#annexe--conditions-de-sous-traitance-article-28-du-rgpd).

Concrètement : c'est à vous d'avoir une base légale pour traiter les données de vos clients, de les informer, et de répondre à leurs demandes. Le service vous en donne les moyens techniques.

## 2. Données traitées

### En tant que responsable de traitement

| Catégorie | Données | Pourquoi |
|---|---|---|
| Compte utilisateur | adresse électronique, mot de passe (empreinte), nom affiché, langue, préférences | vous identifier et vous donner accès |
| Sécurité du compte | secret d'authentification à deux facteurs, demandes de réinitialisation de mot de passe, jetons d'API et d'accès MCP avec leur historique d'utilisation, numéro de téléphone mobile si vous le donnez (facultatif) | protéger le compte et vous permettre d'en auditer les accès ; vous joindre en cas de problème de sécurité, par exemple pour confirmer par SMS une réinitialisation de la double authentification. Le numéro n'est jamais imprimé sur vos documents ni utilisé à d'autres fins |
| Connexions | date, adresse électronique saisie, résultat (réussite, échec, second facteur refusé, déconnexion), adresse IP et navigateur | vous permettre de repérer un accès que vous ne reconnaissez pas, et à votre entreprise de voir qui accède à ses livres |
| Entreprise | raison sociale, devise, identifiants fiscaux, régime comptable | paramétrer l'application |
| Abonnement | plan, statut, dates, consommation des quotas | exécuter le contrat et facturer |
| Invitations | adresse électronique des personnes que vous invitez dans votre équipe | leur ouvrir un accès |
| Journaux techniques | adresse IP, date, page consultée, agent utilisateur, erreurs applicatives | sécurité, diagnostic de panne |
| Journal de l'assistant intégré | qui l'a utilisé, quand, quel outil il a appelé, ce qui a été proposé, confirmé ou annulé, le modèle utilisé, le volume de texte traité et la durée des dictées ; ni les questions ni les réponses | rendre compte de l'usage de l'assistant, des quotas et de son coût, retrouver l'origine d'une modification |
| Journal des applications connectées | les outils appelés en votre nom par une application que vous avez autorisée (Claude, par exemple) : l'application, l'outil, la date, et si l'appel a échoué ; ni les paramètres ni les réponses | vous permettre de vérifier ce qu'une application fait en votre nom, retrouver l'origine d'une modification |
| Conversation avec l'assistant | les questions posées et les réponses, le temps de la session | permettre à l'assistant de suivre la conversation |
| Question dictée | l'enregistrement de la voix | la transcrire en texte |
| Journal de vos consultations | les dossiers que vous ouvrez — facture, devis, avoir, client, facture d'achat — avec leur nom et la date | vous permettre de retrouver ce que vous avez consulté ; ce journal est le vôtre et n'est visible que de vous |
| Demandes de support | le message que vous rédigez, l'adresse de la personne qui l'envoie, la durée d'accès choisie, l'intervenant de HERC SI qui la prend en charge, les dates, et le compte rendu d'intervention | vous assister à votre demande, et garder la trace de chaque accès ouvert à HERC SI |

### En tant que sous-traitant, pour votre compte

Les données de vos clients et de votre activité : clients et contacts (nom, adresse électronique, adresses postales), devis, factures, factures récurrentes, avoirs, encaissements et remboursements, taxes et remises, produits du catalogue, relances, écritures comptables et **pièces justificatives que vous téléversez**, factures fournisseurs et factures électroniques reçues, notifications.

Ces contenus sont libres : leur nature exacte dépend de ce que vous y saisissez. Si vous y déposez des données sensibles au sens de l'article 9 du RGPD, c'est votre décision et votre responsabilité. Le service n'est pas certifié pour l'hébergement de données de santé : n'y enregistrez pas de telles données (article 9 des [conditions générales](./conditions-generales.md)).

## 3. Bases légales

- **Exécution du contrat** (article 6.1.b) : fourniture du service, gestion du compte et de l'abonnement, facturation.
- **Obligation légale** (article 6.1.c) : conservation des pièces comptables et fiscales de HERC SI.
- **Intérêt légitime** (article 6.1.f) : sécurité du service, prévention des inscriptions automatisées, diagnostic des erreurs, défense des droits de HERC SI.

Aucun traitement de prospection n'est effectué sans consentement distinct.

## 4. Hébergement et destinataires

Les données sont hébergées par **Infomaniak Network SA**, Genève, dans ses centres de données **en Suisse**.

La Suisse n'est pas membre de l'Union européenne, mais la Commission européenne y reconnaît un niveau de protection adéquat (décision 2000/518/CE, confirmée en janvier 2024). L'hébergement y est donc un transfert permis par l'article 45 du RGPD, sans garantie supplémentaire à prévoir.

Sous-traitants ultérieurs, au jour de cette mise à jour :

| Sous-traitant | Rôle | Données concernées | Localisation |
|---|---|---|---|
| Infomaniak Network SA | hébergement de l'application et de la base, envoi des courriers électroniques (SMTP) | l'ensemble des données ; pour le SMTP, les destinataires et le contenu des messages envoyés | Suisse |
| Scaleway SAS (Generative APIs), RCS Paris 433 115 904, 8 rue de la Ville-l'Évêque, 75008 Paris | traitement par intelligence artificielle des questions posées à l'assistant intégré et des factures PDF de fournisseurs importées, et transcription des questions dictées, **uniquement si le propriétaire de l'entreprise a activé l'assistant** | la question, et les données de l'entreprise nécessaires pour y répondre (clients, documents, montants) ; le texte des factures PDF de fournisseurs importées, avec l'identité et les coordonnées qui y figurent ; l'enregistrement de la voix pour une question dictée. Selon Scaleway, ces données ne sont pas utilisées pour entraîner les modèles et les éditeurs des modèles n'y ont pas accès | France (centre de données à Paris) |
| Stripe Payments Europe, Limited | encaissement des abonnements, par carte ou prélèvement SEPA | nom, adresse électronique et adresse de facturation du Client, moyen de paiement ; HERC SI ne reçoit ni les numéros de carte ni les coordonnées bancaires | Irlande, avec des transferts hors de l'Union décrits sous ce tableau |
| SUPER G SAS (service SUPER PDP), RCS Paris 853 322 915, 6 rue de la Dhuis, 75020 Paris | plateforme agréée de facturation électronique : transmission et réception des factures électroniques, e-reporting, lorsque vous connectez votre compte | les factures et avoirs transmis ou reçus, avec l'identité et les coordonnées des parties qui y figurent | France (plateforme hébergée par SUPER G, à Paris). Les échanges passent par EU PROXY, le relais que SUPER PDP exploite pour les serveurs situés hors de l'Union européenne, comme celui du service, en Suisse ; ce relais est hébergé en France, chez Scaleway |
| Annuaire des entreprises (API de l'État, `recherche-entreprises.api.gouv.fr`) | recherche d'une entreprise pour préremplir une fiche client ou fournisseur | le nom ou le numéro SIREN que vous saisissez dans la recherche ; le SIREN ou le SIRET du fournisseur lu dans une facture que vous importez ou recevez par la plateforme de facturation électronique | France |
| Base Adresse Nationale (service de géocodage de l'IGN, `data.geopf.fr`) | recherche d'une adresse française pour remplir la rue, le code postal et la ville d'une adresse | ce que vous saisissez dans la recherche d'adresse ; la demande part du serveur d'Augias, sans votre adresse IP | France |

**Stripe agit aussi pour son propre compte.** Pour l'encaissement, Stripe traite les données pour HERC SI, comme sous-traitant. Pour ses propres finalités, Stripe est **responsable de traitement distinct** : prévention et détection de la fraude, maîtrise des risques financiers et de sécurité, lutte contre le blanchiment et vérification d'identité, gestion des abonnements, amélioration de ses produits, y compris par l'entraînement de modèles d'intelligence artificielle. Ces traitements relèvent de la [politique de confidentialité de Stripe](https://stripe.com/fr/privacy), et non de la présente politique.

**Votre propre compte Stripe.** Si vous choisissez d'encaisser vos clients par carte en ouvrant un compte Stripe depuis Augias, Augias demande à Stripe la création d'un compte, sans lui transmettre votre nom, celui de votre entreprise ni votre adresse électronique. Vous donnez ces informations directement à Stripe, sur son site, et concluez avec Stripe votre propre contrat. Les paiements de vos clients arrivent sur votre compte Stripe : HERC SI ne les encaisse pas.

**Transferts hors de l'Union.** Stripe transfère des données à Stripe, LLC, aux États-Unis, et peut en transférer à ses autres sociétés et à ses sous-traitants dans d'autres pays. Ces transferts reposent sur le cadre de protection des données UE–États-Unis (Data Privacy Framework), auquel Stripe, LLC est certifiée, et sur les clauses contractuelles types de la Commission européenne (décision d'exécution (UE) 2021/914), intégrées à l'[accord de traitement des données de Stripe](https://stripe.com/legal/dpa).

**Site public.** Les pages de `augias.herc-si.fr` (accueil, tarifs et documentation) sont servies par GitHub Pages, un service de GitHub, Inc., aux États-Unis. Aucune donnée de votre compte ni de votre entreprise n'y figure. Quand vous consultez ces pages, GitHub enregistre votre adresse IP, [pour des raisons de sécurité selon GitHub](https://docs.github.com/en/pages/getting-started-with-github-pages/about-github-pages) ; HERC SI n'a pas accès à ces enregistrements, et GitHub n'en publie pas la durée. Pour les transferts hors de l'Union, GitHub s'appuie sur les clauses contractuelles types de la Commission européenne et déclare adhérer au cadre de protection des données UE–États-Unis : voir sa [déclaration de confidentialité](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).

Aucune donnée n'est vendue, louée ni cédée. La télémétrie que le logiciel libre peut émettre vers son éditeur amont **est désactivée sur le service hébergé**.

## 5. Durées de conservation

| Donnée | Durée |
|---|---|
| Compte et données de l'entreprise | toute la durée du contrat |
| Données après la fin du contrat | **quatre-vingt-dix jours** (article 10 des conditions générales), pour vous permettre de les exporter, puis suppression en production |
| Sauvegardes | **trois mois au plus** : une sauvegarde par nuit, gardée sept jours, puis une par semaine pendant quatre semaines, puis une par mois pendant trois mois. Une donnée supprimée en production disparaît donc des sauvegardes au plus tard trois mois après |
| Factures émises par HERC SI | dix ans, article L123-22 du code de commerce |
| Journal des connexions au compte | **90 jours**, puis suppression automatique. Il est consultable depuis votre compte, et pour votre entreprise depuis la page des utilisateurs |
| Journaux techniques du serveur | **12 mois**, puis suppression automatique |
| Journal des erreurs de l'application (message, emplacement dans le code, nombre d'occurrences), conservé sur le serveur et lu par l'exploitant | **90 jours** après la dernière occurrence, puis suppression automatique |
| Journal de vos consultations | **90 jours**, puis suppression automatique |
| Journal de l'assistant intégré | **12 mois**, puis suppression automatique |
| Journal des applications connectées | **12 mois**, puis suppression automatique |
| Conversation avec l'assistant | le temps de la session : effacée à la déconnexion, par « Nouvelle conversation » ou à la désactivation de l'assistant |
| Enregistrement d'une question dictée | non conservé par HERC SI : transmis pour transcription, puis supprimé |
| Demandes de support et leurs comptes rendus | aussi longtemps que le compte de l'entreprise ; supprimées avec elle |
| Demandes de réinitialisation de mot de passe | quelques heures, jusqu'à expiration du lien |

## 6. Sécurité

Les mesures effectivement en place :

- **Mots de passe** conservés sous forme d'empreinte calculée par un algorithme de hachage lent choisi automatiquement par la plateforme, jamais en clair.
- **Authentification à deux facteurs** disponible, par application d'authentification ou par courrier électronique.
- **Cloisonnement entre entreprises** appliqué au niveau de la couche d'accès aux données, et non laissé à la vigilance de chaque écran : une requête ne peut pas atteindre les données d'une autre entreprise même si un identifiant est deviné.
- **Jetons d'API et MCP** révocables à tout moment, avec un historique d'utilisation consultable.
- **Journal des connexions** : chaque tentative de connexion à votre compte, réussie ou non, est consultable depuis votre compte pendant 90 jours, avec sa date, son adresse IP et son navigateur.
- **Accès du support sur demande uniquement** : HERC SI n'entre dans votre entreprise que si son propriétaire ou un administrateur l'a demandé depuis l'application, pour la durée qu'il a choisie, en lecture seule, sous le nom de l'intervenant et jamais sous celui d'un de vos utilisateurs. Un bandeau le signale à chaque membre de l'entreprise pendant toute la durée de l'accès, qui peut être refermé à tout moment.
- **Journal des consultations par HERC SI** : toute lecture de vos données dans le cadre de l'exploitation ou du support est inscrite dans votre propre dossier, avec sa date, son auteur et son motif. Le relevé vous est communiqué sur demande, et il figure dans l'export de vos données.
- **Chiffrement des échanges** entre votre navigateur et le service.
- **Sauvegardes chiffrées et conservées hors du serveur** : chaque nuit, les données sont sauvegardées, chiffrées sur le serveur, puis copiées sur un équipement de stockage exploité par HERC SI, en France. La clé qui permet de les relire n'est conservée ni sur le serveur ni sur cet équipement. Avant chiffrement, chaque sauvegarde est restaurée à blanc pour vérifier qu'elle est exploitable.

## 7. Vos droits

Vous disposez des droits d'accès, de rectification, d'effacement, de limitation, d'opposition et de portabilité prévus aux articles 15 à 22 du RGPD.

Pour la **portabilité**, l'application intègre un export complet des données de votre entreprise, disponible depuis votre compte sans avoir à en faire la demande.

Pour les autres droits, écrivez à [privacy-augias@herc-si.fr](mailto:privacy-augias@herc-si.fr). Une réponse vous parvient dans un délai d'un mois.

Vous pouvez introduire une réclamation auprès de la **Commission nationale de l'informatique et des libertés** (CNIL), 3 place de Fontenoy, 75007 Paris — [cnil.fr](https://www.cnil.fr).

:::note Si vous êtes le client d'un utilisateur d'Augias
Si vos données figurent dans Augias parce qu'une entreprise vous a facturé, c'est à **cette entreprise** qu'il faut adresser votre demande : elle en est le responsable de traitement. HERC SI la lui transmettra sans y répondre directement.
:::

## 8. Traceurs

Le service dépose un **cookie de session**, strictement nécessaire à votre connexion, et un cookie de préférence si vous demandez à rester connecté. Ni l'un ni l'autre ne requiert de consentement.

La page d'inscription demande au navigateur un court calcul anti-robot (ALTCHA, logiciel libre exécuté par le service lui-même) : il ne dépose aucun cookie et ne contacte aucun service tiers.

Aucun cookie publicitaire ni de mesure d'audience n'est utilisé sur l'application.

Le site public (`augias.herc-si.fr`, accueil, tarifs et documentation) ne dépose aucun cookie, n'enregistre aucun traceur de mesure dans votre navigateur et ne charge ni script, ni police de caractères, ni image depuis un autre site ; sa recherche s'exécute dans votre navigateur.

**Mesure d'audience du site public.** HERC SI compte les visites de ce site, et seulement de ce site, avec GoatCounter, un logiciel libre installé sur son propre serveur, en Suisse. Pour chaque page vue, le compteur reçoit l'adresse et le titre de la page et, à l'arrivée sur le site, la page d'où vous venez ou l'étiquette du lien que vous avez suivi. Il en tire des statistiques anonymes : nombre de visites par page, provenance, pays, navigateur et système.

- Votre adresse IP et l'identification de votre navigateur servent à ne pas compter deux fois la même visite et à déduire le pays. Elles restent en mémoire huit heures au plus et ne sont jamais enregistrées.
- Les statistiques sont conservées **vingt-quatre mois**, puis supprimées automatiquement. Elles ne sont ni transmises à un tiers, ni rapprochées des comptes du service.
- Cette mesure sert exclusivement à HERC SI à connaître la fréquentation de son site. Elle ne suit personne d'un site à l'autre et ne demande donc pas de consentement.
- Pour ne pas être compté, activez dans votre navigateur le signal « Ne pas me pister » (*Do Not Track*) ou *Global Privacy Control* : le site les respecte et n'envoie alors rien.

## 9. Modification

Toute modification substantielle de cette politique est notifiée aux clients avant son entrée en vigueur.

---

## Annexe — Conditions de sous-traitance (article 28 du RGPD)

Cette annexe vaut accord de sous-traitance entre le Client, responsable de traitement, et HERC SI, sous-traitant, pour les données que le Client traite au moyen du service.

**Objet et durée.** Fourniture du service Augias, pour la durée du contrat.

**Nature et finalité.** Héberger, conserver, afficher, calculer, transmettre et supprimer les données saisies par le Client, aux seules fins de faire fonctionner les fonctionnalités du service.

**Catégories de personnes concernées.** Les clients, contacts, fournisseurs et collaborateurs du Client.

**Catégories de données.** Celles que l'article 2 énumère au titre de la sous-traitance : identité et coordonnées, documents commerciaux et comptables, paiements, pièces justificatives. Le service n'est pas conçu pour des données sensibles au sens de l'article 9 du RGPD.

**Instructions.** HERC SI ne traite les données que sur instruction documentée du Client, l'usage du service valant instruction. Si une instruction paraît constituer une violation du RGPD, HERC SI en informe le Client. Aucun transfert de données hors de l'Union européenne n'a lieu en dehors de ceux que l'article 4 décrit, sauf obligation légale dont HERC SI informerait le Client au préalable, si la loi le permet.

**Confidentialité.** Les personnes autorisées à accéder aux données sont tenues à une obligation de confidentialité.

**Sécurité.** HERC SI met en œuvre les mesures décrites à l'article 6.

**Sous-traitance ultérieure.** Le Client autorise les sous-traitants énumérés à l'article 4. Tout ajout est notifié avant sa mise en œuvre et le Client peut s'y opposer, la résiliation étant alors ouverte sans frais. Un sous-traitant qui ne sert qu'une fonction que le Client active lui-même, comme le service d'intelligence artificielle de Scaleway pour l'assistant intégré, n'est mis en œuvre pour une entreprise qu'après cette activation par son propriétaire, qui vaut autorisation écrite ; il cesse de l'être dès la désactivation. HERC SI impose à ses sous-traitants des obligations de protection des données équivalentes à celles de la présente annexe et demeure responsable envers le Client de leur exécution.

**Assistance.** HERC SI assiste le Client, dans la mesure du possible, pour répondre aux demandes d'exercice de droits, pour la notification des violations de données et, le cas échéant, pour les analyses d'impact.

**Violation de données.** HERC SI notifie au Client toute violation de données le concernant **dans les 48 heures après en avoir pris connaissance**, avec les éléments dont il dispose : nature de la violation, données et personnes concernées, conséquences probables, mesures prises ou proposées. Les éléments manquants sont communiqués à mesure qu'ils sont connus.

**Sort des données.** Au terme du contrat, selon le choix du Client, les données lui sont restituées par l'export intégré ou supprimées, dans les délais prévus à l'article 5.

**Audit.** HERC SI met à disposition les informations nécessaires pour démontrer le respect de l'article 28 et permet la réalisation d'audits, dans des conditions à convenir et aux frais du Client.

**Accès administrateur.** HERC SI n'accède aux données d'un Client que lorsque l'exploitation l'exige ou à la demande expresse du Client. **Il n'existe pas de fonction permettant à HERC SI de se connecter sous l'identité d'un utilisateur.**

**Accès du support.** Le propriétaire ou un administrateur de l'entreprise peut ouvrir depuis l'application une demande de support, qui précise son objet et la durée pendant laquelle HERC SI peut consulter l'entreprise ; cette demande vaut instruction documentée au sens de l'article 28. L'accès n'est ouvert qu'à l'intervenant de HERC SI qui prend la demande en charge, sous sa propre identité ; il est limité à la lecture — aucune donnée ne peut être modifiée, envoyée ni exportée — ; il est signalé sur chaque page aux membres de l'entreprise, révocable à tout moment, et se referme de lui-même à son échéance. Chaque page consultée est inscrite au journal des consultations, et l'intervention se clôt par un compte rendu adressé au Client et conservé avec sa demande.

**Journal des consultations.** Chaque lecture des données d'un Client par HERC SI est inscrite dans un journal conservé **dans la base du Client** : date, personne qui a consulté, motif. Le Client en obtient le relevé **sur demande**, et ce journal est compris dans l'export intégré de ses données, qu'il déclenche lui-même. Il est conservé aussi longtemps que le compte.
