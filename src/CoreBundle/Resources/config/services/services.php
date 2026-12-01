<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Augias\AppMode;
use Augias\CoreBundle\AugiasCoreBundle;
use Augias\CoreBundle\Contracts\EmailVerificationGateInterface;
use Augias\CoreBundle\Contracts\PaidSubscriptionGateInterface;
use Augias\CoreBundle\DummyData\DummyDataLoader;
use Augias\CoreBundle\Email\NullEmailVerificationGate;
use Augias\CoreBundle\Export\Serializer\ExportSerializer;
use Augias\CoreBundle\Feature\NullUpgradePromptProvider;
use Augias\CoreBundle\Feature\UpgradePromptProvider;
use Augias\CoreBundle\Form\Extension\FeatureRestrictedExtension;
use Augias\CoreBundle\Routing\Loader\AbstractDirectoryLoader;
use Augias\CoreBundle\Search\DatabaseSearchService;
use Augias\CoreBundle\Search\MultiSearchService;
use Augias\CoreBundle\Search\SearchBackendInterface;
use Augias\CoreBundle\Search\SearchQueryParser;
use Augias\CoreBundle\Search\ToggledSearchBackend;
use Augias\CoreBundle\Storage\DocumentStorage;
use Augias\CoreBundle\Subscription\NullPaidSubscriptionGate;
use Augias\CoreBundle\Templates\BillingDocumentType;
use Augias\CoreBundle\Templates\BillingTemplateRegistry;
use Augias\CoreBundle\Translation\Extractor\MenuLabelExtractor;
use Augias\CoreBundle\Twig\Extension\FeatureExtension;
use Augias\CoreBundle\Twig\Extension\FrenchFirstOfMonthExtension;
use Gedmo\Timestampable\TimestampableListener;
use Mpociot\VatCalculator\VatCalculator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Serializer\Encoder\CsvEncoder;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Encoder\XmlEncoder;
use Symfony\Component\Serializer\Serializer as SymfonySerializer;
use Symfony\Component\Uid\Command\GenerateUlidCommand;
use Symfony\Component\Uid\Command\GenerateUuidCommand;
use Symfony\Component\Uid\Command\InspectUlidCommand;
use Symfony\Component\Uid\Command\InspectUuidCommand;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;
use function Symfony\Component\DependencyInjection\Loader\Configurator\env;
use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $containerConfigurator, ContainerBuilder $container): void {
    $services = $containerConfigurator->services();

    $services
        ->defaults()
        ->autowire()
        ->autoconfigure()
        ->private()
        ->bind('$projectDir', param('kernel.project_dir'))
        ->bind('$cacheDir', param('kernel.cache_dir'))
        ->bind('$installed', env('AUGIAS_INSTALLED'))
        ->bind('$applicationUrl', env('AUGIAS_APPLICATION_URL'))
        ->bind('$reservedHosts', env('csv:AUGIAS_RESERVED_HOSTS'))
        ->bind('$vault', service('secrets.vault'))
    ;

    $services
        ->load(AugiasCoreBundle::NAMESPACE . '\\', dirname(__DIR__, 3))
        // Export/Serializer/Normalizer is excluded so the normalizers there are NOT
        // registered as global `serializer.normalizer` services. They are loaded
        // inline as fresh instances inside the dedicated export Serializer below
        // (see augias.core.export.serializer) so they never pollute the API
        // Platform normalizer chain.
        ->exclude([
            dirname(__DIR__, 3) . '/{DependencyInjection,Entity,Resources,Tests,Export/Serializer/Normalizer}',
            dirname(__DIR__, 3) . '/Storage/StoredDocument.php',
            dirname(__DIR__, 3) . '/Twig/Extension/FeatureExtension.php',
            dirname(__DIR__, 3) . '/Form/Extension/FeatureRestrictedExtension.php',
        ]);

    // The no-op FeatureExtension shadows three SaaS-only Twig function names so
    // self-hosted templates can call them safely. SaaS deployments register the
    // real implementations from Augias\SaasBundle\Twig\FeatureExtension —
    // registering both would duplicate the function names and trigger a Twig
    // "function already defined" error at compile time. The same pattern applies
    // to FeatureRestrictedExtension: SaasBundle ships the real form-extension and
    // CoreBundle ships a no-op so the `feature_gated` form option remains valid.
    //
    // The check reads the `app_mode` container parameter rather than
    // $_ENV['AUGIAS_PLATFORM']: the kernel resolves the mode itself (see
    // Augias\Kernel::prepareContainer()), and test kernels select a mode by
    // constructor argument without ever writing to $_ENV.
    if (AppMode::from($container->getParameter('app_mode')) !== AppMode::SAAS) {
        $services->set(FeatureExtension::class);
        $services->set(FeatureRestrictedExtension::class);
    }

    // Where supporting documents are written: a path, not a service.
    $services
        ->set(DocumentStorage::class)
        ->arg('$root', env('AUGIAS_ATTACHMENTS_DIR'));

    $services
        ->load(AugiasCoreBundle::NAMESPACE . '\\Action\\', dirname(__DIR__, 3) . '/Action')
        ->autowire(true)
        ->tag('controller.service_arguments');

    $services
        ->load(AugiasCoreBundle::NAMESPACE . '\\Export\\Action\\', dirname(__DIR__, 3) . '/Export/Action')
        ->autowire(true)
        ->tag('controller.service_arguments');

    $services->set(NullEmailVerificationGate::class);
    $services->alias(
        EmailVerificationGateInterface::class,
        NullEmailVerificationGate::class,
    );

    $services->set(NullUpgradePromptProvider::class);
    $services->alias(
        UpgradePromptProvider::class,
        NullUpgradePromptProvider::class,
    );

    $services->set(NullPaidSubscriptionGate::class);
    $services->alias(
        PaidSubscriptionGateInterface::class,
        NullPaidSubscriptionGate::class,
    );

    // Design template slugs are discovered from the filesystem so a new
    // template directory is picked up without any code changes.
    $services->set(BillingTemplateRegistry::class)
        ->arg('$templateDirectories', [
            BillingDocumentType::Invoice->value => '%kernel.project_dir%/src/InvoiceBundle/Resources/views/Templates',
            BillingDocumentType::Quote->value => '%kernel.project_dir%/src/QuoteBundle/Resources/views/Templates',
        ]);

    $services
        ->set(TimestampableListener::class)
        ->tag('doctrine.event_subscriber')
    ;

    $services->set(CssToInlineStyles::class);

    $services
        ->set(AbstractDirectoryLoader::class)
        ->lazy()
        ->abstract()
        ->arg('$locator', service('file_locator'))
        ->arg('$kernel', service('kernel'));

    $services->set(VatCalculator::class);

    // Custom translation extractor for menu-builder labels. KnpMenu `addChild()` calls
    // carry no `->trans()`/constraint tokens, so Symfony's PhpAstExtractor skips them;
    // this extractor surfaces those labels to `translation:extract`.
    $services->set(MenuLabelExtractor::class)
        ->tag('translation.extractor', ['alias' => 'menu']);

    $services->set(GenerateUlidCommand::class);

    // After the Intl extension, whose format_date and format_datetime it takes
    // over: Twig keeps the last filter of a name, and the extensions are added
    // by descending priority.
    $services->set(FrenchFirstOfMonthExtension::class)
        ->autoconfigure(false)
        ->tag('twig.extension', ['priority' => -1000]);
    $services->set(GenerateUuidCommand::class);
    $services->set(InspectUlidCommand::class);
    $services->set(InspectUuidCommand::class);

    $services->set(DummyDataLoader::class)
        ->arg('$loaders', tagged_iterator('augias.dummy_data_loader'));

    $services->set(MultiSearchService::class)
        ->arg('$formatters', tagged_iterator('augias.search.result_formatter'))
        ->arg('$indexPrefix', env('AUGIAS_MEILISEARCH_PREFIX'));

    $services->set(DatabaseSearchService::class)
        ->arg('$formatters', tagged_iterator('augias.search.result_formatter'));

    $services->alias(SearchBackendInterface::class, ToggledSearchBackend::class);

    $services->set(SearchQueryParser::class)
        ->arg('$formatters', tagged_iterator('augias.search.result_formatter'));

    // Dedicated encoder chain for the export feature. The export pipeline does its
    // own value normalisation (GridRowExtractor / EntityRowNormalizer produce flat
    // associative arrays), so the inner Serializer is wired with NO normalizers and
    // fresh encoder instances. Reusing the global `serializer.encoder.*` services or
    // the global `serializer.normalizer.object` would cause Symfony's Serializer
    // constructor to call setSerializer() on the shared instance and silently
    // replace the API Platform serializer reference — breaking JSON-LD output.
    $services->set('augias.core.export.serializer', SymfonySerializer::class)->arg('$normalizers', [])->arg('$encoders', [
        inline_service(JsonEncoder::class),
        inline_service(CsvEncoder::class),
        inline_service(XmlEncoder::class),
    ]);

    $services->set(ExportSerializer::class)->arg('$inner', service('augias.core.export.serializer'));
};
