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

namespace Augias\CoreBundle\Company;

use Augias\CoreBundle\Entity\Company;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Something the owner should know before confirming a closure, shown in the
 * closure dialog: what becomes of the subscription, of the electronic
 * invoicing account. Each bundle that holds something outside Augias on the
 * company's behalf says so here, without the dialog knowing of it.
 */
#[AutoconfigureTag(self::TAG)]
interface ClosureWarning
{
    public const string TAG = 'augias.closure_warning';

    /** The owner is about to ask for the closure: deleted thirty days on. */
    public const string CLOSURE = 'closure';

    /**
     * The owner is about to cancel the subscription: the company is deleted
     * ninety days after it ends.
     */
    public const string SUBSCRIPTION_END = 'subscription_end';

    /**
     * @return array{template: string, context: array<string, mixed>}|null the fragment to show, or null when there is nothing to say
     */
    public function warningFor(Company $company, string $occasion = self::CLOSURE): ?array;
}
