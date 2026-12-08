<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\ElectronicInvoicingBundle\Form\Type;

use Augias\ElectronicInvoicingBundle\Form\DataTransformer\SwitchedOnSinceTransformer;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * A switch that keeps the day it was switched on: saving the settings again
 * leaves that day alone, switching off and on again starts from today.
 *
 * @extends AbstractType<string>
 */
final class EReportingSwitchType extends AbstractType
{
    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new SwitchedOnSinceTransformer($this->clock));
    }

    #[Override]
    public function getParent(): string
    {
        return CheckboxType::class;
    }
}
