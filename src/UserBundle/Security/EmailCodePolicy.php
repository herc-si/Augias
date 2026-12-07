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

namespace Augias\UserBundle\Security;

use Augias\AppMode;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Whether a code by email counts as a second factor. Not where Augias is
 * offered as a service: a stolen mailbox would hold both the reset link and
 * the code (Rémi, 22/11/2026). Only an authenticator app does there.
 *
 * A self-hosted install leaves it to whoever runs it.
 *
 * The app itself is nobody's obligation: it was one on the service until
 * 07/12/2026, and is now offered by the setup journey and the dashboard's
 * checklist.
 *
 * @see \Augias\UserBundle\Tests\Security\EmailCodeOutsideTheServiceTest
 */
final readonly class EmailCodePolicy
{
    public function __construct(
        #[Autowire(param: 'app_mode')]
        private string $appMode,
    ) {
    }

    public function isAccepted(): bool
    {
        return AppMode::SAAS->value !== $this->appMode;
    }
}
