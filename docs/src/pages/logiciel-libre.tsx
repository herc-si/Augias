import type {ReactNode} from 'react';
import Link from '@docusaurus/Link';
import Layout from '@theme/Layout';
import HomepageFeatures from '@site/src/components/HomepageFeatures';
import Heading from '@theme/Heading';
import {translate} from '@docusaurus/Translate';

import styles from './logiciel-libre.module.css';

function FreeSoftwareHeader() {
  return (
    <header className={styles.heroBanner}>
      <div className={styles.heroGradient} aria-hidden="true" />
      <div className="container">
        <div className={styles.heroInner}>
          <span className={styles.heroEyebrow}>{translate({id: 'freeSoftware.hero.eyebrow', message: "Logiciel libre"})}</span>
          <Heading as="h1" className={styles.heroTitle}>
            {translate({id: 'freeSoftware.hero.title', message: "Augias sur votre serveur,"})}{' '}
            <span className={styles.heroTitleAccent}>{translate({id: 'freeSoftware.hero.titleAccent', message: "gratuitement."})}</span>
          </Heading>
          <p className={styles.heroSubtitle}>{translate({id: 'freeSoftware.hero.subtitle', message: "Le code d’Augias est public, sous licence MIT. Vous pouvez le lire, le modifier et l’installer chez vous, sans quota ni abonnement."})}</p>
          <div className={styles.buttons}>
            <Link className="button button--primary button--lg" to="/installation-guide">
              {translate({id: 'freeSoftware.hero.signUp', message: "Guide d’installation"})}
            </Link>
            <Link className="button button--secondary button--lg" to="/intro">
              {translate({id: 'freeSoftware.hero.docs', message: "Lire la documentation"})}
            </Link>
          </div>
          <p className={styles.heroNote}>
            {translate({id: 'freeSoftware.hero.trial', message: "Vous préférez ne rien installer ?"})}{' '}
            <Link to="/tarifs">{translate({id: 'freeSoftware.hero.pricing', message: "Voir la version hébergée"})}</Link>
            {' · '}
            <Link href="https://github.com/herc-si/Augias">{translate({id: 'freeSoftware.hero.code', message: "Lire le code"})}</Link>
          </p>
          <div className={styles.heroBadges}>
            <span className={styles.heroBadge}>
              <span className={styles.heroBadgeDot} /> {translate({id: 'freeSoftware.badge.mit', message: "Licence MIT"})}
            </span>
            <span className={styles.heroBadge}>
              <span className={styles.heroBadgeDot} /> {translate({id: 'freeSoftware.badge.selfHost', message: "Auto-hébergeable"})}
            </span>
            <span className={styles.heroBadge}>
              <span className={styles.heroBadgeDot} /> Symfony 8 + PHP 8.4
            </span>
          </div>
        </div>
      </div>
    </header>
  );
}

export default function FreeSoftware(): ReactNode {
  return (
    <Layout
      title={translate({id: 'freeSoftware.meta.title', message: "Un logiciel libre, à installer chez vous"})}
      description={translate({id: 'freeSoftware.meta.description', message: "Augias est un logiciel de facturation libre, sous licence MIT : installez-le gratuitement sur votre serveur, sans quota."})}>
      <FreeSoftwareHeader />
      <main>
        <HomepageFeatures />
      </main>
    </Layout>
  );
}
