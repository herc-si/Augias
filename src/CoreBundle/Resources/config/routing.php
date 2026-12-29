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

use Augias\ClientBundle\Action\Intervention\ClientPhoto;
use Augias\CoreBundle\Action\AccessLog;
use Augias\CoreBundle\Action\CancelCompanyClosure;
use Augias\CoreBundle\Action\Category\Add as CategoryAdd;
use Augias\CoreBundle\Action\Category\Edit as CategoryEdit;
use Augias\CoreBundle\Action\Category\Index as CategoryIndex;
use Augias\CoreBundle\Action\Category\QuickAdd as CategoryQuickAdd;
use Augias\CoreBundle\Action\Configuration;
use Augias\CoreBundle\Action\CreateCompany;
use Augias\CoreBundle\Action\CspReport;
use Augias\CoreBundle\Action\DeleteCompany;
use Augias\CoreBundle\Action\DownloadActivityProof;
use Augias\CoreBundle\Action\Search;
use Augias\CoreBundle\Action\SearchSuggestions;
use Augias\CoreBundle\Action\SelectCompany;
use Augias\CoreBundle\Action\TemplatePreviewAction;
use Augias\CoreBundle\Action\ViewBilling;
use Augias\CoreBundle\Action\WebManifest;
use Augias\CoreBundle\Export\Action\DownloadExport;
use Augias\CoreBundle\Export\Action\ListExports;
use Augias\CoreBundle\Export\Action\RequestExport;
use Augias\InvoiceBundle\Action\DisbursementNote\ClientView as DisbursementNoteClientView;
use Augias\InvoiceBundle\Action\DisbursementReceipt\ClientDownload;
use Augias\QuoteBundle\Action\ClientAnswer;
use Symfony\Bundle\FrameworkBundle\Controller\RedirectController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routingConfigurator): void {
    $routingConfigurator
        ->add('_home', '/')
        ->controller([RedirectController::class, 'redirectAction'])
        ->defaults(
            [
                'route' => '_dashboard',
                'permanent' => true,
            ]
        );

    $routingConfigurator
        ->add('_view_quote_external', '/view/quote/{uuid}.{_format}')
        ->controller([ViewBilling::class, 'quoteAction'])
        ->defaults(['_format' => 'html'])
        ->requirements(['uuid' => '[a-zA-Z0-9-]{36}', '_format' => 'html|pdf']);

    // Under the client's link, so the public path that opens the quote takes
    // the answer too.
    $routingConfigurator
        ->add('_view_quote_answer', '/view/quote/{uuid}/answer')
        ->controller(ClientAnswer::class)
        ->methods(['POST'])
        ->requirements(['uuid' => '[a-zA-Z0-9-]{36}']);

    $routingConfigurator
        ->add('_view_invoice_external', '/view/invoice/{uuid}.{_format}')
        ->controller([ViewBilling::class, 'invoiceAction'])
        ->defaults(['_format' => 'html'])
        ->requirements(['uuid' => '[a-zA-Z0-9-]{36}', '_format' => 'html|pdf']);

    // Under the client's copy, so the public path that already opens the copy
    // opens this too; the action checks the receipt belongs to that invoice.
    $routingConfigurator
        ->add('_view_invoice_disbursement_note_external', '/view/invoice/{uuid}/disbursement-note.pdf')
        ->controller(DisbursementNoteClientView::class)
        ->methods(['GET'])
        ->requirements(['uuid' => '[a-zA-Z0-9-]{36}']);

    $routingConfigurator
        ->add('_view_invoice_receipt_external', '/view/invoice/{uuid}/receipt/{id}')
        ->controller(ClientDownload::class)
        ->methods(['GET'])
        ->requirements(['uuid' => '[a-zA-Z0-9-]{36}', 'id' => '[0-9A-HJKMNP-TV-Z]{26}']);

    $routingConfigurator
        ->add('_view_invoice_photo_external', '/view/invoice/{uuid}/photo/{id}/{size}')
        ->controller(ClientPhoto::class)
        ->methods(['GET'])
        ->requirements(['uuid' => '[a-zA-Z0-9-]{36}', 'id' => '[0-9A-HJKMNP-TV-Z]{26}', 'size' => 'full|thumbnail']);

    // What a phone installs, named after the instance, see WebManifest.
    $routingConfigurator
        ->add('_web_manifest', '/manifest.webmanifest')
        ->controller(WebManifest::class)
        ->methods(['GET']);

    // The CSP's report-uri, see CspReport.
    $routingConfigurator
        ->add('_csp_report', '/csp-report')
        ->controller(CspReport::class)
        ->methods(['POST']);

    $routingConfigurator
        ->add('_select_company', '/select-company')
        ->controller(SelectCompany::class);

    $routingConfigurator
        ->add('_switch_company', '/select-company/{id}')
        ->controller([SelectCompany::class, 'switchCompany']);

    $routingConfigurator
        ->add('_create_company', '/create-company')
        ->controller(CreateCompany::class);

    $routingConfigurator
        ->add('_delete_company', '/delete-company')
        ->controller(DeleteCompany::class)
        ->methods(['POST'])
    ;

    $routingConfigurator
        ->add('_cancel_company_closure', '/cancel-company-closure')
        ->controller(CancelCompanyClosure::class)
        ->methods(['POST'])
    ;

    $routingConfigurator
        ->add('_search', '/search')
        ->controller(Search::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_search_suggestions', '/search/suggestions')
        ->controller(SearchSuggestions::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_export_list', '/profile/exports')
        ->controller(ListExports::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_export_request', '/profile/exports')
        ->controller(RequestExport::class)
        ->methods(['POST']);

    $routingConfigurator
        ->add('_export_download', '/profile/exports/{id}/download')
        ->controller(DownloadExport::class)
        ->methods(['GET']);

    // Where you have been. Every install has it: it answers a question a
    // person asks about their own work, not one about a deployment.
    $routingConfigurator
        ->add('_document_activity_proof', '/activity/{id}/proof')
        ->controller(DownloadActivityProof::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_configuration', '/configuration')
        ->controller(Configuration::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_access_log', '/access-log')
        ->controller(AccessLog::class)
        ->methods(['GET']);

    // One list of categories for purchases and the catalogue alike; the two
    // used to have a settings screen each. See CoreBundle\Entity\Category.
    $routingConfigurator
        ->add('_categories_index', '/categories')
        ->controller(CategoryIndex::class);

    $routingConfigurator
        ->add('_categories_add', '/categories/add')
        ->controller(CategoryAdd::class);

    $routingConfigurator
        ->add('_categories_edit', '/categories/edit/{id}')
        ->controller(CategoryEdit::class);

    // The "+" beside a category dropdown, answered in JSON.
    $routingConfigurator
        ->add('_categories_quick_add', '/categories/quick-add')
        ->controller(CategoryQuickAdd::class)
        ->methods(['POST']);

    // A design template rendered with sample data, for the settings gallery.
    $routingConfigurator
        ->add('_template_preview', '/settings/templates/preview/{slug}')
        ->controller(TemplatePreviewAction::class)
        ->requirements(['slug' => '[a-z0-9-_]+'])
        ->methods(['GET']);
};
