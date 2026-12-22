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

namespace Augias\UserBundle\Action;

use Augias\CoreBundle\Response\FlashResponse;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Entity\UserInvitation;
use Augias\UserBundle\Repository\UserInvitationRepository;
use Augias\UserBundle\Repository\UserRepository;
use Generator;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Uid\Ulid;

/**
 * @see \Augias\UserBundle\Tests\Action\AcceptInvitationTest
 */
final readonly class AcceptInvitation
{
    public function __construct(
        private UserInvitationRepository $repository,
        private UserRepository $userRepository,
        private RouterInterface $router,
        private Security $security,
    ) {
    }

    public function __invoke(string $id): RedirectResponse
    {
        if (! Ulid::isValid($id, Ulid::FORMAT_BASE_32)) {
            throw new NotFoundHttpException('Invitation is not valid');
        }

        $invitation = $this->repository->findFromLink(Ulid::fromString($id));

        if (! $invitation instanceof UserInvitation) {
            throw new NotFoundHttpException('Invitation is not valid');
        }

        if ($invitation->isExpired()) {
            $this->repository->save($invitation->markExpired());

            throw new NotFoundHttpException('Invitation is not valid');
        }

        $existingUser = $this->userRepository->findOneBy(['email' => $invitation->getEmail()]);

        if ($existingUser instanceof User) {
            $existingUser->addCompany($invitation->getCompany(), $invitation->getRole());
            $this->userRepository->save($existingUser);

            $this->repository->delete($invitation);

            // Signed in as the person invited: straight into the company.
            if ($this->security->getUser()?->getUserIdentifier() === $existingUser->getUserIdentifier()) {
                return new class($this->router->generate('_switch_company', ['id' => $invitation->getCompany()->getId()])) extends RedirectResponse implements FlashResponse {
                    public function getFlash(): Generator
                    {
                        yield FlashResponse::FLASH_SUCCESS => 'users.invitation.accept.joined';
                    }
                };
            }

            $route = $this->router->generate('_login_main');

            return new class($route) extends RedirectResponse implements FlashResponse {
                public function getFlash(): Generator
                {
                    yield FlashResponse::FLASH_SUCCESS => 'users.invitation.accept.success';
                }
            };
        }

        $route = $this->router->generate('_register', ['invitation' => $invitation->getId()]);

        return new RedirectResponse($route);
    }
}
