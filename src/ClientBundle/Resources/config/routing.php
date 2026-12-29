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

use Augias\ClientBundle\Action\Add;
use Augias\ClientBundle\Action\AddressSearch;
use Augias\ClientBundle\Action\Delete;
use Augias\ClientBundle\Action\Edit;
use Augias\ClientBundle\Action\Import;
use Augias\ClientBundle\Action\ImportTemplate;
use Augias\ClientBundle\Action\Index;
use Augias\ClientBundle\Action\Intervention\Add as AddIntervention;
use Augias\ClientBundle\Action\Intervention\Bill as BillIntervention;
use Augias\ClientBundle\Action\Intervention\ChooseClient;
use Augias\ClientBundle\Action\Intervention\Delete as DeleteIntervention;
use Augias\ClientBundle\Action\Intervention\Edit as EditIntervention;
use Augias\ClientBundle\Action\Intervention\Index as InterventionIndex;
use Augias\ClientBundle\Action\Intervention\Photo as InterventionPhoto;
use Augias\ClientBundle\Action\Intervention\SharePhoto;
use Augias\ClientBundle\Action\Intervention\View as ViewIntervention;
use Augias\ClientBundle\Action\TownsOfPostcode;
use Augias\ClientBundle\Action\View;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routingConfigurator): void {
    $routingConfigurator
        ->add('_clients_index', '/')
        ->controller(Index::class);

    $routingConfigurator
        ->add('_clients_add', '/add')
        ->controller(Add::class);

    $routingConfigurator
        ->add('_clients_import', '/import')
        ->controller(Import::class)
        ->methods(['GET', 'POST']);

    $routingConfigurator
        ->add('_clients_import_template', '/import/clients.csv')
        ->controller(ImportTemplate::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_clients_addresses', '/addresses')
        ->controller(AddressSearch::class)
        ->defaults(['_company_scope' => false])
        ->methods(['GET']);

    $routingConfigurator
        ->add('_clients_towns', '/towns/{postcode}')
        ->controller(TownsOfPostcode::class)
        ->requirements(['postcode' => '\d{5}'])
        // Public data, the same in every company: no company to pick first.
        ->defaults(['_company_scope' => false])
        ->methods(['GET']);

    $routingConfigurator
        ->add('_clients_edit', '/edit/{id}')
        ->controller(Edit::class);

    $routingConfigurator
        ->add('_clients_view', '/view/{id}')
        ->controller(View::class);

    $routingConfigurator
        ->add('_clients_delete', '/delete/{id}')
        ->controller(Delete::class)
        ->methods(['DELETE', 'POST']);

    $routingConfigurator
        ->add('_clients_intervention_add', '/{id}/interventions/add')
        ->controller(AddIntervention::class)
        ->methods(['GET', 'POST']);

    $routingConfigurator
        ->add('_clients_intervention_index', '/interventions')
        ->controller(InterventionIndex::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_clients_intervention_new', '/interventions/new')
        ->controller(ChooseClient::class)
        ->methods(['GET', 'POST']);

    $routingConfigurator
        ->add('_clients_intervention_view', '/interventions/{id}')
        ->controller(ViewIntervention::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_clients_intervention_edit', '/interventions/{id}/edit')
        ->controller(EditIntervention::class)
        ->methods(['GET', 'POST']);

    $routingConfigurator
        ->add('_clients_intervention_delete', '/interventions/{id}/delete')
        ->controller(DeleteIntervention::class)
        ->methods(['POST']);

    $routingConfigurator
        ->add('_clients_intervention_bill', '/interventions/{id}/invoice')
        ->controller(BillIntervention::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_clients_intervention_photo', '/interventions/photo/{id}/{size}')
        ->controller(InterventionPhoto::class)
        ->requirements(['size' => 'full|thumbnail'])
        ->methods(['GET']);

    $routingConfigurator
        ->add('_clients_intervention_photo_share', '/interventions/photo/{id}/share')
        ->controller(SharePhoto::class)
        ->methods(['POST']);
};
