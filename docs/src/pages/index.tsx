import type {ReactNode} from 'react';
import clsx from 'clsx';
import Link from '@docusaurus/Link';
import useBaseUrl from '@docusaurus/useBaseUrl';
import Layout from '@theme/Layout';
import Heading from '@theme/Heading';
import {translate} from '@docusaurus/Translate';
import {plans, SIGN_UP} from '@site/src/lib/plans';

import styles from './index.module.css';

// The home page speaks to tradespeople and freelancers. What concerns those
// who install Augias themselves is on logiciel-libre.tsx.

const IMPOTS = 'https://www.impots.gouv.fr/professionnel/questions/franchise-en-base-micro-entrepreneur-ou-auto-entrepreneur-suis-je-concerne';

function Check(): ReactNode {
  return (
    <svg className={styles.check} width="20" height="20" viewBox="0 0 20 20" aria-hidden="true">
      <path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

// A sample invoice, drawn rather than photographed: it stays sharp on a phone
// and follows the language of the page.
function SampleInvoice(): ReactNode {
  const lines = [
    {label: translate({id: 'homepage.sample.line1', message: 'Chauffe-eau 200 L, fourni et posé'}), quantity: '1', price: translate({id: 'homepage.sample.price1', message: '780,00 €'})},
    {label: translate({id: 'homepage.sample.line2', message: 'Main-d’œuvre'}), quantity: '4 h', price: translate({id: 'homepage.sample.price2', message: '192,00 €'})},
    {label: translate({id: 'homepage.sample.line3', message: 'Déplacement'}), quantity: '1', price: translate({id: 'homepage.sample.price3', message: '35,00 €'})},
  ];
  const total = translate({id: 'homepage.sample.total', message: '1 007,00 €'});
  const states = [
    {title: translate({id: 'homepage.sample.state1', message: 'Déposée sur la plateforme'}), detail: translate({id: 'homepage.sample.state1.detail', message: 'dès l’émission'})},
    {title: translate({id: 'homepage.sample.state2', message: 'Reçue par votre client'}), detail: translate({id: 'homepage.sample.state2.detail', message: 'sans rien imprimer'})},
    {title: translate({id: 'homepage.sample.state3', message: 'Payée'}), detail: translate({id: 'homepage.sample.state3.detail', message: '{total} au livre des recettes'}, {total})},
  ];

  return (
    <div className={styles.sample} role="group" aria-label={translate({id: 'homepage.sample.label', message: 'Exemple de facture'})}>
      <div className={styles.paper}>
        <div className={styles.paperHead}>
          <div>
            <strong>Martin Plomberie</strong>
            <span>12 rue des Lilas, 69003 Lyon</span>
            <span>{translate({id: 'homepage.sample.vat', message: 'TVA non applicable, article 293 B du CGI'})}</span>
          </div>
          <div className={styles.paperNumber}>
            <strong>{translate({id: 'homepage.sample.invoice', message: 'Facture'})}</strong>
            <span>FACT-0042</span>
          </div>
        </div>
        <p className={styles.paperFor}>
          {translate({id: 'homepage.sample.for', message: 'Pour'})} <strong>Boulangerie Lemoine</strong>
        </p>
        {lines.map((line) => (
          <div className={styles.paperLine} key={line.label}>
            <span>{line.label}</span>
            <span>{line.quantity}</span>
            <span>{line.price}</span>
          </div>
        ))}
        <div className={styles.paperTotal}>
          <span>{translate({id: 'homepage.sample.toPay', message: 'Total à payer'})}</span>
          <span>{total}</span>
        </div>
      </div>
      <ol className={styles.states}>
        {states.map((state) => (
          <li key={state.title}>
            <span className={styles.stateMark}><Check /></span>
            <span><strong>{state.title}</strong><span>{state.detail}</span></span>
          </li>
        ))}
      </ol>
    </div>
  );
}

function Hero(): ReactNode {
  return (
    <header className={styles.hero}>
      <div className={clsx(styles.wrap, styles.heroGrid)}>
        <div>
          <Heading as="h1" className={styles.heroTitle}>
            {translate({id: 'homepage.hero.title', message: 'Vos devis et vos factures, prêts pour la facture électronique'})}
          </Heading>
          <p className={styles.heroLead}>
            {translate({id: 'homepage.hero.lead', message: 'Pour les artisans, les indépendants et les petites entreprises. Vous faites le devis, votre client l’accepte en ligne, la facture part au bon format.'})}
          </p>
          <div className={styles.actions}>
            <Link className={clsx(styles.cta, styles.ctaLight)} href={SIGN_UP}>
              {translate({id: 'homepage.cta.trial', message: 'Essayer 30 jours gratuitement'})}
            </Link>
            <Link className={styles.heroLink} to="/tarifs">
              {translate({id: 'homepage.hero.pricing', message: 'Voir les tarifs'})}
            </Link>
          </div>
          <p className={styles.heroNote}>
            {translate({id: 'homepage.hero.note', message: 'Sans carte bancaire. Ensuite à partir de 3 € par mois.'})}
          </p>
        </div>
        <SampleInvoice />
      </div>
    </header>
  );
}

function Law(): ReactNode {
  return (
    <section className={styles.tinted}>
      <div className={styles.wrap}>
        <Heading as="h2" className={styles.title}>
          {translate({id: 'homepage.law.title', message: 'Vous êtes concerné, même en micro‑entreprise'})}
        </Heading>
        <p className={styles.lead}>
          {translate({id: 'homepage.law.lead', message: 'Même si vous ne facturez pas la TVA. Un PDF envoyé par e-mail ne suffira plus entre professionnels : la facture devra passer par une plateforme agréée.'})}
        </p>
        <div className={styles.dates}>
          <div className={clsx(styles.date, styles.dateNow)}>
            <span>{translate({id: 'homepage.law.receive.when', message: 'Depuis le 1er septembre 2026'})}</span>
            <Heading as="h3">{translate({id: 'homepage.law.receive.title', message: 'Recevoir'})}</Heading>
            <p>{translate({id: 'homepage.law.receive.text', message: 'Toutes les entreprises doivent pouvoir recevoir les factures électroniques de leurs fournisseurs.'})}</p>
          </div>
          <div className={styles.date}>
            <span>{translate({id: 'homepage.law.send.when', message: 'À partir du 1er septembre 2027'})}</span>
            <Heading as="h3">{translate({id: 'homepage.law.send.title', message: 'Envoyer'})}</Heading>
            <p>{translate({id: 'homepage.law.send.text', message: 'Les petites entreprises et les micro-entrepreneurs devront envoyer les leurs, et déclarer leurs ventes aux particuliers.'})}</p>
          </div>
        </div>
        <p className={styles.text}>
          {translate({id: 'homepage.law.augias', message: 'Augias s’occupe des deux avec SUPER PDP, une plateforme agréée française. Vous pouvez commencer dès maintenant.'})}{' '}
          <Link to="/getting-started/electronic-invoicing">{translate({id: 'homepage.law.more', message: 'Comment ça marche'})}</Link>
          {' · '}
          <Link href={IMPOTS}>{translate({id: 'homepage.law.official', message: 'Vérifier sur impots.gouv.fr'})}</Link>
        </p>
      </div>
    </section>
  );
}

function Uses(): ReactNode {
  const uses = [
    {
      title: translate({id: 'homepage.uses.quote.title', message: 'Le devis accepté en ligne'}),
      text: translate({id: 'homepage.uses.quote.text', message: 'Votre client l’ouvre sur son téléphone et l’accepte. Vous gardez la trace de son accord.'}),
    },
    {
      title: translate({id: 'homepage.uses.invoice.title', message: 'La facture en un clic'}),
      text: translate({id: 'homepage.uses.invoice.text', message: 'Elle reprend le devis. Vous ne retapez rien et la numérotation se suit toute seule.'}),
    },
    {
      title: translate({id: 'homepage.uses.books.title', message: 'Le livre des recettes à jour'}),
      text: translate({id: 'homepage.uses.books.text', message: 'Chaque paiement y est inscrit. Vous suivez vos plafonds de micro-entrepreneur et ce que vous aurez à déclarer.'}),
    },
    {
      title: translate({id: 'homepage.uses.bank.title', message: 'Votre relevé de banque relié'}),
      text: translate({id: 'homepage.uses.bank.text', message: 'Vous importez le fichier de votre banque. Augias propose la facture qui correspond, vous confirmez.'}),
    },
    {
      title: translate({id: 'homepage.uses.card.title', message: 'Payé par carte'}),
      text: translate({id: 'homepage.uses.card.text', message: 'Votre client règle depuis la facture, avec votre compte Stripe ou PayPal. À partir de l’offre Solo.'}),
    },
    {
      title: translate({id: 'homepage.uses.purchases.title', message: 'Vos achats au même endroit'}),
      text: translate({id: 'homepage.uses.purchases.text', message: 'Les factures de vos fournisseurs arrivent par la plateforme, prêtes à payer et à classer.'}),
    },
  ];

  return (
    <section>
      <div className={styles.wrap}>
        <Heading as="h2" className={styles.title}>
          {translate({id: 'homepage.uses.title', message: 'Moins de soirées à faire des papiers'})}
        </Heading>
        <div className={styles.uses}>
          {uses.map((use) => (
            <div className={styles.use} key={use.title}>
              <Heading as="h3">{use.title}</Heading>
              <p>{use.text}</p>
            </div>
          ))}
        </div>
        <figure className={styles.screen}>
          <picture>
            <source media="(max-width: 640px)" srcSet={useBaseUrl('/img/home/invoices-phone.webp')} width={780} height={1560} />
            <img
              src={useBaseUrl('/img/home/invoices.webp')}
              width={2340}
              height={1463}
              loading="lazy"
              alt={translate({id: 'homepage.screen.alt', message: 'La liste des factures dans Augias : brouillon, en attente, payée ou en retard'})}
            />
          </picture>
          <figcaption>
            {translate({id: 'homepage.screen.caption', message: 'Vos factures en un coup d’œil : brouillon, en attente, payée ou en retard. Données d’exemple.'})}
          </figcaption>
        </figure>
      </div>
    </section>
  );
}

function Prices(): ReactNode {
  return (
    <section className={styles.tinted}>
      <div className={styles.wrap}>
        <Heading as="h2" className={styles.title}>
          {translate({id: 'homepage.prices.title', message: 'Le prix affiché est le prix payé'})}
        </Heading>
        <p className={styles.lead}>
          {translate({id: 'homepage.prices.lead', message: 'La facture électronique est comprise dans toutes les offres. Vous changez d’offre ou vous arrêtez quand vous voulez.'})}
        </p>
        <div className={styles.plans}>
          {plans().map((plan) => (
            <div className={clsx(styles.plan, plan.recommended && styles.planRecommended)} key={plan.name}>
              <Heading as="h3">{plan.name}</Heading>
              <p className={styles.planPrice}>
                <strong>{plan.monthly}</strong>{translate({id: 'pricing.perMonth', message: '/mois'})}
              </p>
              <p className={styles.planYearly}>
                {translate({id: 'pricing.orYearly', message: 'ou {price} par an, soit 2 mois offerts'}, {price: plan.yearly})}
              </p>
              <ul>
                {plan.highlights.slice(0, 3).map((highlight) => <li key={highlight}>{highlight}</li>)}
              </ul>
            </div>
          ))}
        </div>
        <div className={styles.actions}>
          <Link className={clsx(styles.cta, styles.ctaPrimary)} href={SIGN_UP}>
            {translate({id: 'homepage.cta.trial', message: 'Essayer 30 jours gratuitement'})}
          </Link>
          <Link to="/tarifs">{translate({id: 'homepage.prices.compare', message: 'Comparer les offres en détail'})}</Link>
        </div>
        <p className={styles.small}>
          {translate({id: 'homepage.prices.vat', message: 'TVA non applicable, article 293 B du CGI. Carte bancaire ou prélèvement SEPA.'})}
        </p>
      </div>
    </section>
  );
}

function Trust(): ReactNode {
  return (
    <section>
      <div className={clsx(styles.wrap, styles.trust)}>
        <div>
          <Heading as="h2" className={styles.title}>
            {translate({id: 'homepage.data.title', message: 'Vos données restent à vous'})}
          </Heading>
          <ul className={styles.points}>
            <li><Check /><span>{translate({id: 'homepage.data.export', message: 'Vous exportez vos données quand vous le voulez.'})}</span></li>
            <li><Check /><span>{translate({id: 'homepage.data.after', message: 'Après un arrêt, elles sont gardées 90 jours pour que vous puissiez les récupérer.'})}</span></li>
            <li><Check /><span>{translate({id: 'homepage.data.publisher', message: 'Augias est édité et hébergé par HERC SI, entreprise française.'})}</span></li>
            <li>
              <Check />
              <span>
                {translate({id: 'homepage.data.free', message: 'C’est un logiciel libre : son code est public.'})}{' '}
                <Link to="/logiciel-libre">{translate({id: 'homepage.data.selfHost', message: 'L’installer chez vous'})}</Link>
              </span>
            </li>
          </ul>
        </div>
        <div className={styles.accountant}>
          <Heading as="h2">{translate({id: 'homepage.accountant.title', message: 'Vous êtes comptable ?'})}</Heading>
          <p>
            {translate({id: 'homepage.accountant.text', message: 'Un seul abonnement couvre 5 sociétés, avec un accès pour chaque client. Pour les entreprises au réel, vous téléchargez le FEC de chaque exercice. Au-delà de 5 sociétés, nous faisons une offre à votre taille.'})}
          </p>
          <Link href="https://www.herc-si.fr/#contact">
            {translate({id: 'homepage.accountant.link', message: 'Demander une offre pour mon cabinet'})}
          </Link>
        </div>
      </div>
    </section>
  );
}

function Questions(): ReactNode {
  const questions = [
    {
      q: translate({id: 'homepage.faq.trial.q', message: 'Puis-je essayer la facture électronique pendant l’essai ?'}),
      a: translate({id: 'homepage.faq.trial.a', message: 'La connexion à la plateforme demande un moyen de paiement enregistré. Le reste de l’offre Découverte s’essaie sans carte bancaire.'}),
    },
    {
      q: translate({id: 'homepage.faq.consumers.q', message: 'Mes clients sont des particuliers. Ça change quoi ?'}),
      a: translate({id: 'homepage.faq.consumers.a', message: 'Ils reçoivent leur facture par e-mail ou sur papier, comme avant. Une fois connecté à la plateforme, Augias déclare ces ventes à l’administration pour vous.'}),
    },
    {
      q: translate({id: 'homepage.faq.start.q', message: 'J’ai déjà des factures ailleurs. Je recommence à zéro ?'}),
      a: translate({id: 'homepage.faq.start.a', message: 'Non. Vous choisissez votre premier numéro pour continuer votre numérotation, et vous importez vos clients depuis un fichier.'}),
    },
    {
      q: translate({id: 'homepage.faq.stop.q', message: 'Comment j’arrête ?'}),
      a: translate({id: 'homepage.faq.stop.a', message: 'Depuis votre compte, à tout moment. Vous gardez l’accès jusqu’à la fin du mois ou de l’année déjà payés.'}),
    },
  ];

  return (
    <section className={styles.tinted}>
      <div className={styles.wrap}>
        <Heading as="h2" className={styles.title}>{translate({id: 'homepage.faq.title', message: 'Vos questions'})}</Heading>
        <div className={styles.questions}>
          {questions.map((question) => (
            <div key={question.q}>
              <Heading as="h3">{question.q}</Heading>
              <p>{question.a}</p>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

export default function Home(): ReactNode {
  return (
    <Layout
      title={translate({id: 'homepage.meta.title', message: 'Devis, factures et facture électronique pour artisans et indépendants'})}
      description={translate({id: 'homepage.meta.description', message: 'Augias, le logiciel de devis et factures des artisans, indépendants et micro-entrepreneurs, prêt pour la facture électronique. 30 jours d’essai sans carte bancaire, puis dès 3 € par mois.'})}>
      <div className={styles.page}>
        <Hero />
        <main>
          <Law />
          <Uses />
          <Prices />
          <Trust />
          <Questions />
          <section className={styles.closing}>
            <div className={styles.wrap}>
              <Heading as="h2">{translate({id: 'homepage.closing.title', message: 'Faites votre premier devis ce soir'})}</Heading>
              <Link className={clsx(styles.cta, styles.ctaLight)} href={SIGN_UP}>
                {translate({id: 'homepage.closing.cta', message: 'Créer mon compte'})}
              </Link>
            </div>
          </section>
        </main>
      </div>
    </Layout>
  );
}
