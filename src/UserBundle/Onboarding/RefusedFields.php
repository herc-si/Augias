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

namespace Augias\UserBundle\Onboarding;

use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Onboarding\Journey\SetupStep;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;

/**
 * Says in the log which fields of a setup step were refused, and why: the
 * message is otherwise only on the person's screen, and whoever helps them
 * cannot tell a mistyped IBAN from a logo in the wrong format (07/12/2026).
 *
 * Never what was typed: the message template, without its parameters, which
 * may hold the value or the name of the file.
 *
 * @see \Augias\UserBundle\Tests\Onboarding\RefusedFieldsTest
 */
#[WithMonologChannel('onboarding')]
final readonly class RefusedFields
{
    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param FormInterface<mixed> $form
     */
    public function log(User $user, SetupStep $step, FormInterface $form): void
    {
        $refused = [];

        foreach ($form->getErrors(true) as $error) {
            if ($error instanceof FormError) {
                $refused[] = [
                    'field' => $error->getOrigin()?->getName() ?? '',
                    'reason' => $error->getMessageTemplate(),
                ];
            }
        }

        $this->logger->notice('Setup step refused', [
            'user_id' => $user->getId()?->toString(),
            'step' => $step->value,
            'refused' => $refused,
        ]);
    }
}
