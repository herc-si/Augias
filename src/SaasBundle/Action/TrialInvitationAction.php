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

namespace Augias\SaasBundle\Action;

use Augias\SaasBundle\Gift\TrialInvitations;
use Augias\UserBundle\Action\Register;
use Augias\UserBundle\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where a trial invitation link lands.
 *
 * Signed in, the invitation is kept with the account at once, for the next
 * company it creates. Not signed in, the code waits in the session for the
 * sign-up or sign-in that follows (TrialInvitationLoginListener). Either way
 * nothing is used up until a company exists.
 *
 * Public: the page is for people who have no account yet.
 */
final class TrialInvitationAction extends AbstractController
{
    public const string SESSION_KEY = 'saas_trial_invitation';

    public function __construct(
        private readonly TrialInvitations $invitations,
    ) {
    }

    public function __invoke(Request $request, string $code): Response
    {
        $invitation = $this->invitations->usable($code);

        if ($invitation === null) {
            return $this->render('@AugiasSaas/trial_invitation/invalid.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
        }

        $user = $this->getUser();

        if ($user instanceof User) {
            $this->invitations->claim($user, $invitation);
            $this->addFlash('success', 'saas.invitation.claimed');

            return $this->redirectToRoute('_create_company');
        }

        $request->getSession()->set(self::SESSION_KEY, $invitation->getCode());
        // Signing up is open to whoever holds the link, even while it is closed to the public.
        $request->getSession()->set(Register::OPENED_BY_INVITATION, true);

        return $this->render('@AugiasSaas/trial_invitation/landing.html.twig', [
            'invitation' => $invitation,
        ]);
    }
}
