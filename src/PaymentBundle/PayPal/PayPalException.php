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

namespace Augias\PaymentBundle\PayPal;

use RuntimeException;
use Throwable;

/**
 * A call to PayPal that did not go through: refused, or left unanswered.
 */
final class PayPalException extends RuntimeException
{
    /**
     * @param string|null $issue   PayPal's code for the refusal (INSTRUMENT_DECLINED…)
     * @param bool        $refused PayPal answered no: nothing was done. False when
     *                             the answer is missing, and it may have been done
     */
    public function __construct(
        string $message,
        public readonly ?string $issue = null,
        public readonly bool $refused = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
