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

namespace Augias\SaasBundle\CustomPlan;

use RuntimeException;

/**
 * A plan made to measure that cannot be given to this company as it stands.
 * The message is a translation key of the console's.
 */
final class CustomPlanRefused extends RuntimeException
{
    public const string COMPANIES = 'custom_plan.error.companies';

    public const string PRICE = 'custom_plan.error.price';

    public const string TOO_FEW = 'custom_plan.error.too_few';

    public const string NOT_BILLED = 'custom_plan.error.not_billed';

    public const string COVERED = 'custom_plan.error.covered';

    public const string CANCELLED = 'custom_plan.error.cancelled';

    public const string YEARLY = 'custom_plan.error.yearly';

    public const string SAME = 'custom_plan.error.same';

    public const string NO_MODEL = 'custom_plan.error.no_model';

    public const string STRIPE = 'custom_plan.error.stripe';
}
