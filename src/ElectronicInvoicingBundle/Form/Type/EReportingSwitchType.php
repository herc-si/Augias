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
use Augias\ElectronicInvoicingBundle\Reform\EReportingObligation;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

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
        private readonly EReportingObligation $obligation,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new SwitchedOnSinceTransformer($this->clock, $this->obligation->isRequired()));
    }

    /**
     * From the date the law sets for the company the box is ticked and greyed
     * out. Disabled in the page only: a disabled field is not submitted, and the
     * transformer keeps it on.
     */
    #[Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        if ($this->obligation->isRequired()) {
            $view->vars['attr']['disabled'] = 'disabled';
        }
    }

    #[Override]
    public function getParent(): string
    {
        return CheckboxType::class;
    }
}
