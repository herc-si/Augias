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

namespace Augias\ClientBundle\Validator\Constraints;

use Augias\ClientBundle\Repository\ClientRepository;
use Augias\InvoiceBundle\DTO\InvoiceFormDTO;
use Augias\QuoteBundle\DTO\QuoteFormDTO;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use function is_string;

/**
 * @see \Augias\ClientBundle\Tests\Validator\Constraints\UniqueClientNameValidatorTest
 */
final class UniqueClientNameValidator extends ConstraintValidator
{
    public function __construct(
        private readonly ClientRepository $clientRepository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof UniqueClientName) {
            throw new UnexpectedTypeException($constraint, UniqueClientName::class);
        }

        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        // Two people may share a name: see the rule on Client.
        $form = $this->context->getObject();

        if (($form instanceof InvoiceFormDTO || $form instanceof QuoteFormDTO) && ! $form->newClientIsCompany) {
            return;
        }

        if ([] !== $this->clientRepository->findBusinessesNamed(['name' => $value, 'isCompany' => true])) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ value }}', $value)
                ->addViolation();
        }
    }
}
