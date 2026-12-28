<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\UserBundle\Tests\Onboarding\Form\Step;

use Augias\CoreBundle\Company\CareProfile;
use Augias\CoreBundle\Tests\FormTestCase;
use Augias\UserBundle\Onboarding\Form\Step\CompanySetupStep;
use Override;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Component\Form\PreloadedExtension;

final class CompanySetupStepTest extends FormTestCase
{
    private bool $service = false;

    #[Override]
    protected function getExtensions(): array
    {
        $toggle = $this->createStub(ToggleInterface::class);
        $toggle->method('isActive')->willReturnCallback(fn (): bool => $this->service);

        return [new PreloadedExtension([new CompanySetupStep($toggle, new CareProfile($toggle))], [])];
    }

    public function testTheServiceAsksWhatIsManaged(): void
    {
        self::assertFalse($this->factory->create(CompanySetupStep::class)->has('clientsOnly'));

        $this->service = true;
        self::assertTrue($this->factory->create(CompanySetupStep::class)->has('clientsOnly'));
    }

    public function testTheServiceDoesNotOfferTheHealthProfile(): void
    {
        self::assertTrue($this->factory->create(CompanySetupStep::class)->has('workflow'));

        $this->service = true;
        self::assertFalse($this->factory->create(CompanySetupStep::class)->has('workflow'));
    }

    public function testSubmit(): void
    {
        $formData = [
            'test' => [
                'companyName' => 'Acme Corporation',
                'companyCurrency' => 'USD',
            'workflow' => 'invoicing',
            ],
        ];

        $this->assertFormData($this->factory->createNamed('test')->add('test', CompanySetupStep::class), $formData, $formData);
    }

    public function testSubmitWithoutData(): void
    {
        $formData = [
            'test' => [
                'companyName' => '',
                'companyCurrency' => '',
            'workflow' => null,
            ],
        ];

        $this->assertFormData($this->factory->createNamed('test')->add('test', CompanySetupStep::class), $formData, $formData);
    }
}
