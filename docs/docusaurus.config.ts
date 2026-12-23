import {themes as prismThemes} from 'prism-react-renderer';
import type {Config} from '@docusaurus/types';
import type * as Preset from '@docusaurus/preset-classic';
import {outline} from './src/components/LegalIdentity/outline';

const config: Config = {
  title: 'Augias',
  tagline: 'Facturation libre pour les indépendants et les petites entreprises',
  favicon: 'img/favicon.ico',

  future: {
    v4: true,
  },

  // The docs are one subpath of the project's own domain; the Helm repository
  // is another, published to /charts/ by release.yml onto the same Pages site.
  url: 'https://augias.herc-si.fr',
  baseUrl: '/docs/',

  // The host serves every docs page at its trailing-slash URL and 307-redirects
  // the bare form. Without this, Docusaurus emits the bare URL in internal links,
  // canonical tags and the sitemap, so every page redirects and its canonical
  // points at a redirect. Keep this aligned with the host.
  trailingSlash: true,

  organizationName: 'Augias',
  projectName: 'Augias',

  // The publisher's address, contact address and telephone number belong on
  // the published legal notice, not in a public repository: they come from the
  // environment of the build that publishes the site (.github/workflows/docs.yml)
  // and are empty everywhere else. See src/components/LegalIdentity. The phone
  // number goes out as the outlines of its digits, never as text: harvesters
  // read the pages and the configuration every page's JavaScript carries.
  customFields: {
    legalIdentity: {
      address: process.env.AUGIAS_LEGAL_ADDRESS ?? '',
      email: process.env.AUGIAS_LEGAL_EMAIL ?? '',
      phone: outline(process.env.AUGIAS_LEGAL_PHONE ?? ''),
    },
    // The visit counter of the published site, empty everywhere else: a copy of
    // the site built by someone else does not report its visits to us.
    // See src/clientModules/visit-counter.ts.
    visitCounterUrl: process.env.AUGIAS_VISIT_COUNTER_URL ?? '',
  },

  onBrokenLinks: 'throw',
  markdown: {
    hooks: {
      onBrokenMarkdownLinks: 'throw',
    },
  },

  headTags: [
    // Docusaurus emits og:title/description/image/url/locale but not og:type or
    // og:site_name, which leaves the Open Graph card incomplete for crawlers.
    {
      tagName: 'meta',
      attributes: {
        property: 'og:type',
        content: 'website',
      },
    },
    {
      tagName: 'meta',
      attributes: {
        property: 'og:site_name',
        content: 'Augias',
      },
    },
  ],

  // French is the default: pages keep their URLs, in French. English is the
  // second locale, served under /en/ from i18n/en/.
  i18n: {
    defaultLocale: 'fr',
    locales: ['fr', 'en'],
    localeConfigs: {
      fr: {label: 'Français', htmlLang: 'fr-FR'},
      en: {label: 'English', htmlLang: 'en'},
    },
  },

  clientModules: [
    require.resolve('./src/clientModules/external-link-tracker.ts'),
    require.resolve('./src/clientModules/visit-counter.ts'),
  ],

  presets: [
    [
      'classic',
      {
        docs: {
          sidebarPath: './sidebars.ts',
          routeBasePath: '/',
          editUrl:
            'https://github.com/herc-si/Augias/edit/main/docs/',
        },
        blog: false,
        theme: {
          // The fonts are served by the site itself: from Google, every visit
          // would hand the visitor's address over to it.
          customCss: [
            require.resolve('@fontsource-variable/inter/index.css'),
            require.resolve('@fontsource-variable/jetbrains-mono/index.css'),
            require.resolve('@fontsource-variable/jost/index.css'),
            './src/css/custom.css',
          ],
        },
        sitemap: {
          changefreq: 'weekly',
          priority: 0.5,
          // The search and 404 routes are noindex utility pages. Listing them
          // in the sitemap asks crawlers to index pages we tell them to skip.
          createSitemapItems: async ({defaultCreateSitemapItems, ...rest}) => {
            const items = await defaultCreateSitemapItems(rest);
            return items.filter(
              (item) => !/\/(search|404)\/?$/.test(new URL(item.url).pathname),
            );
          },
        },
      } satisfies Preset.Options,
    ],
  ],

  themeConfig: {
    image: 'img/augias-social-card.png',
    colorMode: {
      defaultMode: 'light',
      respectPrefersColorScheme: true,
    },
    navbar: {
      // No title: the logo already says Augias, and the first item reads
      // « Documentation ».
      logo: {
        alt: 'Logo Augias',
        src: 'img/logo.png',
        // The logo is the A and the word: 1040 × 320, not a square.
        width: 104,
        height: 32,
      },
      items: [
        {
          type: 'docSidebar',
          sidebarId: 'docsSidebar',
          position: 'left',
          label: 'Documentation',
        },
        {
          to: '/tarifs',
          label: 'Tarifs',
          position: 'left',
        },
        {
          type: 'localeDropdown',
          position: 'right',
        },
        {
          href: 'https://app.augias.herc-si.fr/login',
          label: 'Se connecter',
          position: 'right',
          className: 'navbar-login',
        },
        {
          href: 'https://app.augias.herc-si.fr/register',
          label: 'Créer un compte',
          position: 'right',
          className: 'navbar-signup',
        },
      ],
    },
    footer: {
      style: 'dark',
      links: [
        {
          title: 'Documentation',
          items: [
            {
              label: 'Créer votre compte',
              to: '/getting-started/signing-up',
            },
            {
              label: 'Bien démarrer',
              to: '/intro',
            },
            {
              label: 'Devis',
              to: '/quotes/creating-a-quote',
            },
            {
              label: 'Entreprises',
              to: '/companies/overview',
            },
            {
              label: 'Facturation électronique',
              to: '/getting-started/electronic-invoicing',
            },
            {
              label: 'Installation',
              to: '/installation-guide',
            },
          ],
        },
        {
          title: 'Communauté',
          items: [
            {
              label: 'Discussions GitHub',
              href: 'https://github.com/herc-si/Augias/discussions',
            },
            {
              label: 'Signaler un problème',
              href: 'https://github.com/herc-si/Augias/issues',
            },
          ],
        },
        {
          title: 'Plus',
          items: [
            {
              label: 'Tarifs',
              to: '/tarifs',
            },
            {
              label: 'Logiciel libre',
              to: '/logiciel-libre',
            },
            {
              label: 'GitHub',
              href: 'https://github.com/herc-si/Augias',
            },
            {
              label: 'Mentions légales',
              to: '/legal/mentions-legales',
            },
            {
              label: 'Conditions générales',
              to: '/legal/conditions-generales',
            },
            {
              label: 'Politique de confidentialité',
              to: '/legal/politique-de-confidentialite',
            },
          ],
        },
      ],
      // HERC SI publishes Augias and hosts the service: its logo, white on the dark footer.
      logo: {
        alt: 'HERC SI, éditeur d’Augias',
        src: 'img/herc-si-logo-blanc.svg',
        href: '/legal/mentions-legales',
        width: 136,
        height: 40,
      },
      copyright: `Copyright © ${new Date().getFullYear()} Augias, édité par HERC SI. Construit avec Docusaurus.`,
    },
    prism: {
      theme: prismThemes.github,
      darkTheme: prismThemes.dracula,
      additionalLanguages: ['bash', 'php', 'yaml', 'json', 'nginx', 'apacheconf', 'docker', 'ini'],
    },
  } satisfies Preset.ThemeConfig,

  plugins: [
    [
      require.resolve('@easyops-cn/docusaurus-search-local'),
      {
        hashed: true,
        language: ['fr', 'en'],
        indexBlog: false,
        docsRouteBasePath: '/',
        highlightSearchTermsOnTargetPage: true,
        explicitSearchResultPath: true,
      },
    ],
  ],
};

export default config;
