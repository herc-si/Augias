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

namespace Augias\CoreBundle\Tests;

use Augias\CoreBundle\Form\Extension\FeatureRestrictedExtension as NoopFeatureRestrictedExtension;
use Augias\CoreBundle\Form\Extension\FormHelpExtension;
use Augias\CoreBundle\Form\Type\ImageUploadType;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\MoneyBundle\Currency\CurrencyScale;
use Augias\MoneyBundle\Form\Extension\MoneyExtension;
use Augias\MoneyBundle\Form\Type\CurrencyType;
use Augias\MoneyBundle\Form\Type\HiddenMoneyType;
use Augias\SettingsBundle\Form\Extension\TrialRestrictedExtension;
use Augias\SettingsBundle\SystemConfig;
use Doctrine\DBAL\Exception;
use Faker\Factory;
use Faker\Generator;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery as M;
use Money\Currency;
use Symfony\Bridge\Doctrine\Form\DoctrineOrmExtension;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Extension\Validator\Type\FormTypeValidatorExtension;
use Symfony\Component\Form\FormBuilder;
use Symfony\Component\Form\FormExtensionInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormTypeExtensionInterface;
use Symfony\Component\Form\FormTypeGuesserInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;

abstract class FormTestCase extends KernelTestCase
{
    use DoctrineTestTrait;
    use MockeryPHPUnitIntegration;

    protected Generator $faker;

    protected FormBuilder $builder;

    protected EventDispatcherInterface $dispatcher;

    protected FormFactoryInterface $factory;

    /**
     * @throws Exception
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->faker = Factory::create();

        $this->factory = Forms::createFormFactoryBuilder()
            ->addExtensions($this->getInternalExtension())
            ->addTypeExtensions($this->getTypeExtensions())
            ->addTypes($this->getTypes())
            ->addTypeGuessers($this->getTypeGuessers())
            ->getFormFactory();

        $this->dispatcher = M::mock(EventDispatcherInterface::class);
        $this->builder = new FormBuilder(null, null, $this->dispatcher, $this->factory);
    }

    /**
     * Get registered form extensions.
     *
     * @return array<FormTypeExtensionInterface>
     */
    protected function getTypeExtensions(): array
    {
        $validator = M::mock(ValidatorInterface::class);

        $validator
            ->shouldReceive('validate')
            ->zeroOrMoreTimes()
            ->andReturn(new ConstraintViolationList());

        $systemConfig = M::mock(SystemConfig::class);

        $systemConfig
            ->shouldReceive('getCurrency')
            ->zeroOrMoreTimes()
            ->andReturn(new Currency('USD'));

        return [
            new FormHelpExtension(),
            new MoneyExtension($systemConfig, new CurrencyScale()),
            new FormTypeValidatorExtension($validator),
            new TrialRestrictedExtension(),
            new NoopFeatureRestrictedExtension(),
        ];
    }

    /**
     * Get registered form types.
     *
     * @return list<FormTypeInterface>
     */
    protected function getTypes(): array
    {
        $validator = M::mock(ValidatorInterface::class);
        $validator
            ->shouldReceive('validate')
            ->zeroOrMoreTimes()
            ->andReturn(new ConstraintViolationList());

        return [
            new ImageUploadType($validator),
            new CurrencyType('en'),
        ];
    }

    /**
     * @param string|FormInterface $form
     * @param array<string, mixed> $formData
     * @param array<string, mixed> $formOptions
     */
    protected function assertFormData($form, array $formData, mixed $object, array $formOptions = []): void
    {
        self::assertNotEmpty($formData);

        if (! $form instanceof FormInterface) {
            $form = $this->factory->create($form, $object, $formOptions);
        }

        // submit the data to the form directly
        $form->submit($formData);

        self::assertTrue($form->isSynchronized());
        self::assertEquals($object, $form->getData());

        $view = $form->createView();
        $children = $view->children;

        foreach (array_keys($formData) as $key) {
            self::assertArrayHasKey($key, $children);
        }
    }

    /**
     * @return array<FormExtensionInterface>
     * @throws Exception
     */
    private function getInternalExtension(): array
    {
        $type = new EntityType($this->registry);
        $moneyType = new HiddenMoneyType(new CurrencyScale());

        return array_merge([
            new PreloadedExtension([$type, $moneyType, new BaseEntityAutocompleteType($this->createStub(UrlGeneratorInterface::class))], []),
            new DoctrineOrmExtension($this->registry),
        ], $this->getExtensions());
    }

    abstract public function testSubmit(): void;

    /**
     * @return array<FormExtensionInterface>
     */
    protected function getExtensions(): array
    {
        return [];
    }

    /**
     * @return array<FormTypeGuesserInterface>
     */
    protected function getTypeGuessers(): array
    {
        return [];
    }
}
