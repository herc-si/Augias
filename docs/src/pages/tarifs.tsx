import type {ReactNode} from 'react';
import clsx from 'clsx';
import Link from '@docusaurus/Link';
import Layout from '@theme/Layout';
import Heading from '@theme/Heading';
import {translate} from '@docusaurus/Translate';

import styles from './tarifs.module.css';

// The grid on sale in the hosted version (console, saas_plan), and the
// prices of the terms of service, article 5. Change all three together.

const SIGN_UP = 'https://app.augias.herc-si.fr/register';

type Value = boolean | string;

type Plan = {
  name: string;
  monthly: string;
  yearly: string;
  pitch: string;
  highlights: string[];
  recommended?: boolean;
  trial?: boolean;
};

const unlimited = () => translate({id: 'pricing.value.unlimited', message: 'Illimité'});

function plans(): Plan[] {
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

// One row per right, values in the order of plans(): Découverte, Solo,
// Entreprise, Agence.
function rows(): {label: string; values: Value[]}[] {
  return [
    {label: translate({id: 'pricing.row.invoices', message: 'Factures par mois'}), values: ['50', '250', unlimited(), unlimited()]},
    {label: translate({id: 'pricing.row.quotes', message: 'Devis'}), values: [true, true, true, true]},
    {label: translate({id: 'pricing.row.clients', message: 'Clients'}), values: [unlimited(), unlimited(), unlimited(), unlimited()]},
    {
      label: translate({id: 'pricing.row.einvoicing', message: 'Facturation électronique'}),
      values: [translate({id: 'pricing.value.outsideTrial', message: 'Oui, hors période d’essai'}), true, true, true],
    },
    {label: translate({id: 'pricing.row.mcp', message: 'Accès pour les agents IA (MCP)'}), values: [true, true, true, true]},
    {label: translate({id: 'pricing.row.support', message: 'Support'}), values: [true, true, true, true]},
    {label: translate({id: 'pricing.row.users', message: 'Utilisateurs'}), values: ['1', '1', '5', unlimited()]},
    {label: translate({id: 'pricing.row.companies', message: 'Sociétés couvertes'}), values: ['1', '1', '1', '5']},
    {label: translate({id: 'pricing.row.onlinePayments', message: 'Paiement en ligne'}), values: [false, true, true, true]},
    {label: translate({id: 'pricing.row.recurring', message: 'Factures récurrentes'}), values: [false, true, true, true]},
    {label: translate({id: 'pricing.row.assistant', message: 'Assistant IA (questions par mois)'}), values: [false, '200', '400', '800']},
    // Read by the assistant, one question each: Factur-X is read on every plan.
    {label: translate({id: 'pricing.row.pdfReading', message: 'Lecture automatique des factures PDF de vos fournisseurs'}), values: [false, true, true, true]},
    {label: translate({id: 'pricing.row.reminders', message: 'Relances automatiques'}), values: [false, false, true, true]},
    {label: translate({id: 'pricing.row.branding', message: 'Votre marque sur les documents'}), values: [false, false, true, true]},
    {label: translate({id: 'pricing.row.templates', message: 'Modèles de documents'}), values: [false, false, true, true]},
    {label: translate({id: 'pricing.row.customFields', message: 'Champs personnalisés'}), values: [false, false, true, true]},
    {label: translate({id: 'pricing.row.api', message: 'API REST'}), values: [false, false, true, true]},
  ];
}

function Cell({value}: {value: Value}): ReactNode {
  if (value === true) {
    return <span className={styles.yes} aria-label={translate({id: 'pricing.value.included', message: 'Inclus'})}>✓</span>;
  }
  if (value === false) {
    return <span className={styles.no} aria-label={translate({id: 'pricing.value.notIncluded', message: 'Non inclus'})}>—</span>;
  }
  return <>{value}</>;
}

function PlanCard({plan}: {plan: Plan}): ReactNode {
  return (
    <div className={clsx(styles.card, plan.recommended && styles.cardRecommended)}>
      {plan.recommended && (
        <span className={styles.badge}>{translate({id: 'pricing.recommended', message: 'Recommandé'})}</span>
      )}
      <Heading as="h2" className={styles.planName}>{plan.name}</Heading>
      <p className={styles.price}>
        <span className={styles.amount}>{plan.monthly}</span>
        <span className={styles.period}>{translate({id: 'pricing.perMonth', message: '/mois'})}</span>
      </p>
      <p className={styles.yearly}>
        {translate(
          {id: 'pricing.orYearly', message: 'ou {price} par an, soit 2 mois offerts'},
          {price: plan.yearly},
        )}
      </p>
      <p className={styles.pitch}>{plan.pitch}</p>
      <ul className={styles.highlights}>
        {plan.highlights.map((h) => (
          <li key={h}>{h}</li>
        ))}
      </ul>
      <Link className={clsx('button', plan.recommended ? 'button--primary' : 'button--secondary', styles.cta)} href={SIGN_UP}>
        {plan.trial
          ? translate({id: 'pricing.cta.trial', message: 'Essayer 30 jours gratuitement'})
          : translate({id: 'pricing.cta.choose', message: 'Créer un compte'})}
      </Link>
      {plan.trial && (
        <p className={styles.trialNote}>{translate({id: 'pricing.trialNote', message: 'Sans carte bancaire'})}</p>
      )}
    </div>
  );
}

export default function Pricing(): ReactNode {
  const list = plans();

  return (
    <Layout
      title={translate({id: 'pricing.meta.title', message: 'Tarifs'})}
      description={translate({id: 'pricing.meta.description', message: 'Les tarifs de la version hébergée d’Augias : de 3 € à 40 € par mois, 30 jours d’essai gratuit sans carte bancaire, facturation électronique comprise.'})}>
      <header className={styles.header}>
        <div className="container">
          <Heading as="h1" className={styles.title}>
            {translate({id: 'pricing.title', message: 'Des tarifs simples, sans engagement'})}
          </Heading>
          <p className={styles.subtitle}>
            {translate({id: 'pricing.subtitle', message: 'La version hébergée par HERC SI, entreprise française. Commencez par 30 jours d’essai gratuit sur l’offre Découverte, sans carte bancaire, et changez d’offre quand vous voulez.'})}
          </p>
        </div>
      </header>

      <main className="container">
        <section className={styles.grid}>
          {list.map((plan) => (
            <PlanCard key={plan.name} plan={plan} />
          ))}
        </section>

        <p className={styles.vat}>
          {translate({id: 'pricing.vat', message: 'Prix en euros. TVA non applicable, article 293 B du code général des impôts : le prix affiché est le prix payé. Paiement par carte bancaire ou prélèvement SEPA.'})}
        </p>

        <section className={styles.compare}>
          <Heading as="h2">{translate({id: 'pricing.compare.title', message: 'Comparer les offres'})}</Heading>
          <div className={styles.tableWrap}>
            <table className={styles.table}>
              <thead>
                <tr>
                  <th scope="col"><span className={styles.srOnly}>{translate({id: 'pricing.compare.feature', message: 'Fonctionnalité'})}</span></th>
                  {list.map((plan) => (
                    <th scope="col" key={plan.name}>{plan.name}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                <tr>
                  <th scope="row">{translate({id: 'pricing.row.monthly', message: 'Prix au mois'})}</th>
                  {list.map((plan) => <td key={plan.name}>{plan.monthly}</td>)}
                </tr>
                <tr>
                  <th scope="row">{translate({id: 'pricing.row.yearly', message: 'Prix à l’année'})}</th>
                  {list.map((plan) => <td key={plan.name}>{plan.yearly}</td>)}
                </tr>
                {rows().map((row) => (
                  <tr key={row.label}>
                    <th scope="row">{row.label}</th>
                    {row.values.map((value, i) => (
                      <td key={list[i].name}><Cell value={value} /></td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>

        <section className={styles.faq}>
          <Heading as="h2">{translate({id: 'pricing.faq.title', message: 'Bon à savoir'})}</Heading>

          <Heading as="h3">{translate({id: 'pricing.faq.trial.q', message: 'Comment se passe l’essai ?'})}</Heading>
          <p>
            {translate({id: 'pricing.faq.trial.a', message: 'Trente jours gratuits sur l’offre Découverte, sans moyen de paiement à fournir, une fois par utilisateur. La connexion à la plateforme de facturation électronique s’ouvre dès que vous souscrivez une offre. À la fin de l’essai, l’accès est suspendu jusqu’à la souscription ; vos données sont conservées.'})}
          </p>

          <Heading as="h3">{translate({id: 'pricing.faq.quota.q', message: 'Que se passe-t-il si j’atteins un quota ?'})}</Heading>
          <p>
            {translate({id: 'pricing.faq.quota.a', message: 'Augias vous le signale et propose l’offre qui le lève. Rien n’est facturé en plus et rien n’est supprimé : l’action est simplement refusée jusqu’au changement d’offre.'})}
          </p>

          <Heading as="h3">{translate({id: 'pricing.faq.companies.q', message: 'Et si je gère plus de 5 sociétés ?'})}</Heading>
          <p>
            {translate({id: 'pricing.faq.companies.a', message: 'C’est le cas de beaucoup de cabinets comptables : nous vous proposons une offre selon le nombre de sociétés.'})}{' '}
            <Link href="https://www.herc-si.fr/#contact">{translate({id: 'pricing.faq.companies.link', message: 'Demander une offre adaptée'})}</Link>
          </p>

          <Heading as="h3">{translate({id: 'pricing.faq.cancel.q', message: 'Puis-je résilier ?'})}</Heading>
          <p>
            {translate({id: 'pricing.faq.cancel.a', message: 'À tout moment, depuis votre compte. La résiliation prend effet à la fin de la période en cours, mois ou année, jusqu’à laquelle vous gardez l’accès.'})}
          </p>

          <Heading as="h3">{translate({id: 'pricing.faq.selfHost.q', message: 'Et si j’installe Augias moi-même ?'})}</Heading>
          <p>
            {translate({id: 'pricing.faq.selfHost.a', message: 'Augias est un logiciel libre sous licence MIT : l’installer sur votre serveur est gratuit, sans quota. Ces tarifs ne concernent que la version hébergée.'})}{' '}
            <Link to="/installation-guide">{translate({id: 'pricing.faq.selfHost.link', message: 'Guide d’installation'})}</Link>
          </p>

          <p className={styles.terms}>
            {translate({id: 'pricing.terms', message: 'Le détail fait foi dans les'})}{' '}
            <Link to="/legal/conditions-generales">{translate({id: 'pricing.terms.link', message: 'conditions générales'})}</Link>.
          </p>
        </section>
      </main>
    </Layout>
  );
}
