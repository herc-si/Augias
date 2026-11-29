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

namespace Augias\SaasBundle\EventSubscriber;

use Augias\SaasBundle\Action\TrialInvitationAction;
use Augias\SaasBundle\Gift\TrialInvitations;
use Augias\UserBundle\Action\Register;
use Augias\UserBundle\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use function is_string;

/**
 * Keeps with the account the invitation followed before signing up or in.
 *
 * Sign-up logs the new account in, so this one listener covers both. From
 * then on the invitation no longer depends on the session: the address is
 * often confirmed on another device, and the company created after that.
 */
#[AsEventListener(LoginSuccessEvent::class)]
final readonly class TrialInvitationLoginListener
{
    public function __construct(
        private TrialInvitations $invitations,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $request = $event->getRequest();

        if (! $request->hasSession()) {
            return;
        }

        $session = $request->getSession();
        $session->remove(Register::OPENED_BY_INVITATION);
        $code = $session->get(TrialInvitationAction::SESSION_KEY);
        $user = $event->getUser();

        if (! is_string($code) || ! $user instanceof User) {
            return;
        }

        $session->remove(TrialInvitationAction::SESSION_KEY);
        $invitation = $this->invitations->usable($code);

        if ($invitation !== null) {
            $this->invitations->claim($user, $invitation);
        }
    }
}
