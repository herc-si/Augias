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

namespace Augias\UserBundle\Tests\Onboarding;

use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Onboarding\Journey\SetupStep;
use Augias\UserBundle\Onboarding\RefusedFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\Forms;

#[CoversClass(RefusedFields::class)]
final class RefusedFieldsTest extends TestCase
{
    public function testItNamesTheFieldAndTheReasonWithoutTheValue(): void
    {
        $form = Forms::createFormFactory()->createBuilder()->add('iban', TextType::class)->getForm();
        $form->submit(['iban' => 'FR00SECRET']);
        $form->get('iban')->addError(new FormError('"FR00SECRET" is not valid.', '{{ value }} is not valid.', ['{{ value }}' => 'FR00SECRET']));

        $user = new User();
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('notice')->with('Setup step refused', [
            'user_id' => $user->getId()?->toString(),
            'step' => 'documents',
            'refused' => [['field' => 'iban', 'reason' => '{{ value }} is not valid.']],
        ]);

        new RefusedFields($logger)->log($user, SetupStep::Documents, $form);
    }
}
