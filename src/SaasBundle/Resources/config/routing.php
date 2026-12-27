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

use Augias\SaasBundle\Action\AbandonCompanyAction;
use Augias\SaasBundle\Action\BillingPortalAction;
use Augias\SaasBundle\Action\CancelDowngradeAction;
use Augias\SaasBundle\Action\CancelSubscriptionAction;
use Augias\SaasBundle\Action\ChangePlanAction;
use Augias\SaasBundle\Action\ChoosePlanAction;
use Augias\SaasBundle\Action\ClientCompaniesAction;
use Augias\SaasBundle\Action\ConfirmPlanChangeAction;
use Augias\SaasBundle\Action\CoverCompanyAction;
use Augias\SaasBundle\Action\ResumeSubscriptionAction;
use Augias\SaasBundle\Action\SelectPlanAction;
use Augias\SaasBundle\Action\SubscriptionOverviewAction;
use Augias\SaasBundle\Action\SwitchClientsOnlyAction;
use Augias\SaasBundle\Action\TakeOverCompanyAction;
use Augias\SaasBundle\Controller\PaymentSuccess;
use Augias\SaasBundle\Controller\SubscribeController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routingConfigurator): void {
    $routingConfigurator->add('billing_index', '/')
        ->controller(SubscriptionOverviewAction::class)
        ->methods(['GET']);

    $routingConfigurator->add('saas_client_companies', '/companies')
        ->controller(ClientCompaniesAction::class)
        ->methods(['GET']);

    $routingConfigurator->add('saas_clients_only_switch', '/companies/own')
        ->controller(SwitchClientsOnlyAction::class)
        ->methods(['POST']);

    $routingConfigurator->add('saas_payment_success', '/payment/success')
        ->controller(PaymentSuccess::class);

    $routingConfigurator->add('saas_subscription_checkout', '/subscription/activate')
        ->controller(SubscribeController::class);

    $routingConfigurator->add('saas_billing_portal', '/subscription/payment-method')
        ->controller(BillingPortalAction::class)
        ->methods(['GET']);

    $routingConfigurator->add('saas_subscription_plans', '/subscription/plans')
        ->controller(SelectPlanAction::class)
        ->methods(['GET']);

    $routingConfigurator->add('saas_subscription_choose', '/subscription/plans/choose')
        ->controller(ChoosePlanAction::class)
        ->methods(['POST']);

    $routingConfigurator->add('saas_subscription_change', '/subscription/change')
        ->controller(ChangePlanAction::class)
        ->methods(['GET']);

    $routingConfigurator->add('saas_subscription_change_confirm', '/subscription/change/confirm')
        ->controller(ConfirmPlanChangeAction::class)
        ->methods(['POST']);

    $routingConfigurator->add('saas_subscription_cancel', '/subscription/cancel')
        ->controller(CancelSubscriptionAction::class)
        ->methods(['GET', 'POST']);

    $routingConfigurator->add('saas_subscription_resume', '/subscription/resume')
        ->controller(ResumeSubscriptionAction::class)
        ->methods(['POST']);

    $routingConfigurator->add('saas_company_abandon', '/subscription/abandon')
        ->controller(AbandonCompanyAction::class)
        ->methods(['POST']);

    $routingConfigurator->add('saas_subscription_cancel_downgrade', '/subscription/cancel-downgrade')
        ->controller(CancelDowngradeAction::class)
        ->methods(['POST']);

    $routingConfigurator->add('saas_company_take_over', '/subscription/take-over')
        ->controller(TakeOverCompanyAction::class)
        ->methods(['POST']);

    $routingConfigurator->add('saas_subscription_cover', '/subscription/cover')
        ->controller(CoverCompanyAction::class)
        ->methods(['POST']);
};
