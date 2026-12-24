<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Augias\AppRequirements;
use Augias\CoreBundle\AugiasCoreBundle;
use Augias\CoreBundle\Search\DoctrineEventSubscriberDecorator;
use Augias\MailerBundle\Mime\PlainTextConverter;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\UX\StimulusBundle\Helper\StimulusHelper;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $containerConfigurator): void {
    $parameters = $containerConfigurator->parameters();

    $parameters->set('env(AUGIAS_DATABASE_URL)', 'sqlite:///%env(AUGIAS_CONFIG_DIR)%/db/augias.db');

    $parameters->set('env(AUGIAS_LOCALE)', 'en');
    $parameters->set('env(AUGIAS_APP_SECRET)', null);
    $parameters->set('env(AUGIAS_INSTALLED)', null);
    $parameters->set('env(AUGIAS_APPLICATION_URL)', '');
    $parameters->set('env(AUGIAS_CUSTOM_DOMAIN_DNS_RECORD)', '');
    $parameters->set('env(AUGIAS_SAAS_SUPPORT_URL)', '');
    // Where an account holder who lost both their phone and their backup codes
    // writes to have their second factor reset. Empty by default: a self-hosted
    // install has no one to write to, and the line is left out.
    $parameters->set('env(AUGIAS_SAAS_SUPPORT_EMAIL)', '');
    // Hosts this deployment answers on for its own purposes. They are served
    // rather than refused as unknown, and no tenant may claim one as a custom
    // domain. Empty by default: a self-hosted install has none.
    $parameters->set('env(AUGIAS_RESERVED_HOSTS)', '');
    // Regular expressions, as framework.trusted_hosts takes them. Empty by
    // default, which trusts the Host header — the Symfony default, and the only
    // safe one when the deployment shape is unknown.
    $parameters->set('env(AUGIAS_TRUSTED_HOSTS)', '');
    // Tables this instance does not map and must not drop. Empty by default:
    // an ordinary install owns every table in its database.
    $parameters->set('env(AUGIAS_PRESERVED_TABLES)', '');
    $parameters->set('env(AUGIAS_SESSION_NAME)', 'AUGIAS_APP');
    $parameters->set('env(AUGIAS_RUNTIME)', null);
    $parameters->set('env(AUGIAS_ALLOW_REGISTRATION)', '0');
    $parameters->set('env(AUGIAS_OAUTH_CLIENT_GOOGLE_CLIENT_ID)', null);
    $parameters->set('env(AUGIAS_OAUTH_CLIENT_GOOGLE_CLIENT_SECRET)', null);
    // The OAuth application registered with SUPER PDP, for companies to
    // connect their account to instead of pasting credentials. Empty, each
    // company brings its own.
    $parameters->set('env(AUGIAS_SUPER_PDP_CLIENT_ID)', '');
    $parameters->set('env(AUGIAS_SUPER_PDP_CLIENT_SECRET)', '');
    // The Stripe key of the Connect platform, for companies to open their own
    // Stripe account from Augias instead of pasting a key: only used for that,
    // and apart from the one that collects the subscriptions. Empty, each
    // company brings its own key.
    $parameters->set('env(AUGIAS_STRIPE_CONNECT_KEY)', '');
    // Where the calls to SUPER PDP go. A server outside the European Union
    // sets https://euproxy.superpdp.tech: SUPER PDP filters its address out
    // of the API from 20/12/2026. Empty, the API itself.
    $parameters->set('env(AUGIAS_SUPER_PDP_API_URL)', '');
    // The registration page's proof of work (RegistrationChallenge): what a
    // browser spends on it. Lowered in the test environment only.
    // Measured on 17/11/2026: about two seconds on a desktop, started as soon as
    // the form gets focus, so mostly done while the address is typed.
    $parameters->set('augias.registration_challenge.cost', 3000);
    $parameters->set('augias.registration_challenge.counter_min', 4000);
    $parameters->set('augias.registration_challenge.counter_max', 8000);

    $parameters->set('env(AUGIAS_MAILER_DSN)', 'null://null');
    $parameters->set('env(AUGIAS_MAILER_SENDER)', 'Augias <no-reply@localhost>');

    // Translation provider DSN (e.g. crowdin://PROJECT_ID:API_TOKEN@default). Empty by
    // default: the provider is only contacted by the translation:push / translation:pull
    // commands, so self-hosted installs need no configuration.
    $parameters->set('env(AUGIAS_TRANSLATION_DSN)', '');
    $parameters->set('env(AUGIAS_MESSENGER_DSN)', 'doctrine://default?queue_name=async');
    $parameters->set('env(AUGIAS_PLATFORM)', null);

    $parameters->set('env(AUGIAS_MEILISEARCH_URL)', '');
    $parameters->set('env(AUGIAS_MEILISEARCH_API_KEY)', '');
    $parameters->set('env(AUGIAS_MEILISEARCH_PREFIX)', 'augias_%env(AUGIAS_ENV)%_');

    $parameters->set('env(AUGIAS_MCP_ACCESS_TOKEN_TTL)', 'P1D');
    $parameters->set('env(AUGIAS_MCP_REFRESH_TOKEN_TTL)', 'P90D');
    $parameters->set('env(AUGIAS_MCP_AUTH_CODE_TTL)', 'PT10M');

    // The currency a new company starts in, and the ones offered (comma-
    // separated; empty offers every supported currency). See CurrencyPolicy.
    $parameters->set('env(AUGIAS_DEFAULT_CURRENCY)', 'EUR');
    $parameters->set('env(AUGIAS_CURRENCIES)', '');

    // Shown on every page of an instance that is not the one clients use, e.g.
    // "TEST". Empty: nothing shows.
    $parameters->set('env(AUGIAS_INSTANCE_LABEL)', '');

    // No default collector. Augias has none of its own, and inheriting the
    // upstream project's would send an operator's installation figures to a
    // third party they never chose. Empty means telemetry is off whatever else
    // is configured; an operator who wants it names their own collector.
    $parameters->set('env(AUGIAS_TELEMETRY_URL)', '');
    $parameters->set('env(AUGIAS_ENABLE_TELEMETRY)', '0'); // default OFF; '1' enables
    $parameters->set('env(AUGIAS_INSTALL_TYPE)', '');       // '' → auto-detect (docker vs manual)

    if ($containerConfigurator->env() === 'test') {
        $parameters->set('env(AUGIAS_CONFIG_DIR)', param('kernel.project_dir') . '/var/cache/test/config');
        $parameters->set('env(AUGIAS_ATTACHMENTS_DIR)', param('kernel.project_dir') . '/var/cache/test/attachments');
        // A proof of work the tests can solve in a few milliseconds.
        $parameters->set('augias.registration_challenge.cost', 1);
        $parameters->set('augias.registration_challenge.counter_min', 1);
        $parameters->set('augias.registration_challenge.counter_max', 5);
    } else {
        $parameters->set('env(AUGIAS_CONFIG_DIR)', param('kernel.project_dir') . '/config/env');
        // Supporting documents, on disk rather than in the database: they are
        // whole PDFs and photographs, and a backup that has to carry them
        // inside every dump is a backup nobody runs. Overridable because the
        // directory that holds six years of accounting records is exactly the
        // kind of thing an install wants on its own volume.
        $parameters->set('env(AUGIAS_ATTACHMENTS_DIR)', param('kernel.project_dir') . '/var/attachments');
    }

    $parameters->set('application_version', AugiasCoreBundle::VERSION);

    $services = $containerConfigurator->services();

    $services->alias(StimulusHelper::class, 'stimulus.helper');

    // The default signs cursors with the application secret and refuses an empty
    // one. Twig and the serializer both build it, so the installer, which runs
    // before there is a secret, would not start. No list here uses cursors.
    $services->alias('pagerfanta.cursor_encoder', 'pagerfanta.cursor_encoder.base64_json');
    $services->set(AppRequirements::class)
        ->autowire(true);

    $services->set(DoctrineEventSubscriberDecorator::class)->arg('$inner', service('.inner'))->arg('$toggle', service(ToggleInterface::class))
        ->decorate('meilisearch.search_indexer_subscriber')
        ->tag('doctrine.event_listener', ['event' => 'postPersist'])
        ->tag('doctrine.event_listener', ['event' => 'postUpdate'])
        ->tag('doctrine.event_listener', ['event' => 'preRemove']);

    // The plain-text part of an email without a text template, made from its
    // HTML: see PlainTextConverter.
    $services->set('twig.mime_body_renderer', BodyRenderer::class)
        ->args([service('twig'), [], service(PlainTextConverter::class)]);
};
