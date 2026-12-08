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

namespace Augias\TaxBundle\Tests\Form\Type;

use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\Test\TypeTestCase;
use function array_map;
use function array_values;

#[AllowMockObjectsWithoutExpectations]
final class TaxIdentifierTypeTest extends TypeTestCase
{
    public function testALabelTheListDoesNotHaveIsShownAndKept(): void
    {
        $identifier = new TaxIdentifier()->setLabel('KvK')->setValue('12345678');
        $form = $this->factory->create(TaxIdentifierType::class, $identifier, ['labels' => TaxIdentifierType::OTHER_LABELS]);
        $label = $form->createView()['label'];

        self::assertSame('KvK', $label->vars['value']);
        self::assertSame([...TaxIdentifierType::OTHER_LABELS, 'KvK'], $this->choices($label->vars['choices']));

        $form->submit(['label' => 'KvK', 'value' => '87654321']);

        self::assertTrue($form->isSynchronized());
        self::assertSame('KvK', $identifier->getLabel());
        self::assertSame('87654321', $identifier->getValue());
    }

    public function testAnyOtherHasTheListAsItIs(): void
    {
        foreach ([null, new TaxIdentifier(), new TaxIdentifier()->setLabel('RCS')] as $identifier) {
            $form = $this->factory->create(TaxIdentifierType::class, $identifier, ['labels' => TaxIdentifierType::OTHER_LABELS]);

            self::assertSame(TaxIdentifierType::OTHER_LABELS, $this->choices($form->createView()['label']->vars['choices']));
        }
    }

    /**
     * @param array<ChoiceView> $choices
     *
     * @return list<string>
     */
    private function choices(array $choices): array
    {
        return array_values(array_map(static fn (ChoiceView $choice): string => $choice->value, $choices));
    }
}
