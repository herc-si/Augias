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

namespace Augias\UserBundle\Action\Member;

use Augias\UserBundle\Exception\MembershipRuleViolation;
use Augias\UserBundle\Manager\MembershipManager;
use Augias\UserBundle\Repository\MembershipRepository;
use Augias\UserBundle\Security\AccountSecurity;
use Augias\UserBundle\Security\CompanyAccess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Resets the second factor of a colleague who lost their phone and their
 * backup codes, so they need not write to support (Rémi, 02/12/2026). For
 * an owner or an administrator, over someone whose role they could give,
 * who belongs to this company alone (MembershipManager), and on their own
 * password: a session left open is not enough to do it.
 */
final class ResetMemberSecondFactor extends AbstractController
{
    use MemberActionTrait;

    public function __construct(
        private readonly CompanyAccess $access,
        private readonly MembershipRepository $memberships,
        private readonly MembershipManager $manager,
        private readonly AccountSecurity $accountSecurity,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request, string $id): RedirectResponse
    {
        $actor = $this->guard($request, 'member_second_factor_' . $id);
        $member = $this->target($actor, $id);

        return $this->attempt(function () use ($request, $actor, $member): void {
            $this->manager->assertMayResetSecondFactor($actor, $member);

            $me = $actor->getUser();
            if (! $this->passwordHasher->isPasswordValid($me, (string) $request->request->get('password'))) {
                throw new MembershipRuleViolation('users.members.error.wrong_password');
            }

            $this->accountSecurity->secondFactorResetByColleague($member->getUser(), $me, (string) $actor->getCompany()->getName());
        }, 'users.members.second_factor_reset_done');
    }
}
