import {translate} from '@docusaurus/Translate';

// The grid on sale in the hosted version (console, saas_plan), and the
// prices of the terms of service, article 5. Change all three together.

export const SIGN_UP = 'https://app.augias.herc-si.fr/register';

export type Plan = {
  name: string;
  monthly: string;
  yearly: string;
  pitch: string;
  highlights: string[];
  recommended?: boolean;
  trial?: boolean;
};

export function plans(): Plan[] {
  return [
    {
      name: 'Découverte',
      monthly: '3 €',
      yearly: '30 €',
      trial: true,
      pitch: translate({id: 'pricing.plan.decouverte.pitch', message: 'Pour démarrer : devis, factures et facturation électronique, pilotables depuis votre assistant IA, avec le support.'}),
      highlights: [
        translate({id: 'pricing.plan.decouverte.h1', message: '50 factures par mois'}),
        translate({id: 'pricing.plan.decouverte.h2', message: 'Devis et clients sans limite'}),
        translate({id: 'pricing.plan.decouverte.h3', message: 'Facturation électronique (hors période d’essai)'}),
        translate({id: 'pricing.plan.decouverte.h4', message: 'Accès pour les agents IA (MCP)'}),
        translate({id: 'pricing.plan.decouverte.h5', message: '20 questions à l’assistant intégré pendant l’essai'}),
      ],
    },
    {
      name: 'Solo',
      monthly: '10 €',
      yearly: '100 €',
      recommended: true,
      pitch: translate({id: 'pricing.plan.solo.pitch', message: 'Pour les indépendants : paiement en ligne, factures récurrentes et assistant intégré.'}),
      highlights: [
        translate({id: 'pricing.plan.solo.h1', message: '250 factures par mois'}),
        translate({id: 'pricing.plan.solo.h2', message: 'Paiement en ligne par vos clients'}),
        translate({id: 'pricing.plan.solo.h3', message: 'Factures récurrentes'}),
        translate({id: 'pricing.plan.solo.h4', message: 'Assistant intégré : 200 questions par mois'}),
        translate({id: 'pricing.plan.solo.h5', message: 'Lecture automatique des factures PDF de vos fournisseurs'}),
      ],
    },
    {
      name: 'Entreprise',
      monthly: '20 €',
      yearly: '200 €',
      pitch: translate({id: 'pricing.plan.entreprise.pitch', message: 'Pour les équipes : relances automatiques, votre marque sur les documents, API et champs personnalisés.'}),
      highlights: [
        translate({id: 'pricing.plan.entreprise.h1', message: 'Factures sans limite'}),
        translate({id: 'pricing.plan.entreprise.h2', message: '5 utilisateurs'}),
        translate({id: 'pricing.plan.entreprise.h3', message: 'Relances automatiques, votre marque, API REST'}),
        translate({id: 'pricing.plan.entreprise.h4', message: 'Assistant intégré : 400 questions par mois'}),
      ],
    },
    {
      name: 'Agence',
      monthly: '40 €',
      yearly: '400 €',
      pitch: translate({id: 'pricing.plan.agence.pitch', message: 'Tout ce que comprend Entreprise, pour plusieurs sociétés et une équipe sans limite.'}),
      highlights: [
        translate({id: 'pricing.plan.agence.h1', message: '5 sociétés sur un abonnement'}),
        translate({id: 'pricing.plan.agence.h2', message: 'Utilisateurs sans limite'}),
        translate({id: 'pricing.plan.agence.h3', message: 'Tout Entreprise compris'}),
        translate({id: 'pricing.plan.agence.h4', message: 'Assistant intégré : 800 questions par mois'}),
      ],
    },
  ];
}
