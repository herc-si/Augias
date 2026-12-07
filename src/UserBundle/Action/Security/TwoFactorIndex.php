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

namespace Augias\UserBundle\Action\Security;

use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Security\EmailCodePolicy;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

class TwoFactorIndex extends AbstractController
{
    public function __construct(
        private readonly EmailCodePolicy $emailCodePolicy,
    ) {
    }

    /**
     * @return array<string, scalar>
     */
    #[Template('@AugiasUser/Security/TwoFactor/index.html.twig')]
    public function __invoke(): array
    {
        $user = $this->getUser();

        return [
            // Where the email code does not count, the app is the only second factor.
            'recommendAuthenticatorApp' => $user instanceof User && ! $this->emailCodePolicy->isAccepted() && ! $user->isTotpAuthenticationEnabled(),
        ];
    }
}
