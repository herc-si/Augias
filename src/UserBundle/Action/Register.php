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

use Augias\UserBundle\DTO\Registration;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Entity\UserInvitation;
use Augias\UserBundle\Form\Type\RegisterType;
use Augias\UserBundle\Repository\UserInvitationRepository;
use Augias\UserBundle\Repository\UserRepository;
use Augias\UserBundle\Security\MobileNumber;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use function assert;

final class Register extends AbstractController
{
    /**
     * Set in the session by a page that may open sign-up while it is closed to
     * the public: a trial invitation, handed to someone on purpose.
     */
    public const string OPENED_BY_INVITATION = 'registration_opened_by_invitation';

    public function __construct(
        private readonly UserPasswordHasherInterface $userPasswordHasher,
        private readonly UserInvitationRepository $invitationRepository,
        private readonly UserRepository $userRepository,
        private readonly Security $security,
        private readonly ToggleInterface $toggle,
        private readonly TranslatorInterface $translator,
        // Submissions per address: the proof of work makes each one cost, this caps how many.
        #[Autowire(service: 'limiter.registration')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $invitation = null;

        if ($request->query->has('invitation')) {
            $invitationId = $request->query->getString('invitation');

            if (! Ulid::isValid($invitationId, Ulid::FORMAT_BASE_32)) {
                throw $this->createNotFoundException('Invitation is not valid');
            }

            $invitation = $this->invitationRepository->find(Ulid::fromString($invitationId));

            if (! $invitation instanceof UserInvitation) {
                throw $this->createNotFoundException('Invitation is not valid');
            }

            if ($invitation->isExpired()) {
                $this->invitationRepository->save($invitation->markExpired());

                throw $this->createNotFoundException('Invitation is not valid');
            }
        }

        $openedByInvitation = $request->hasSession() && $request->getSession()->get(self::OPENED_BY_INVITATION) === true;

        if (! $request->query->has('invitation') && ! $openedByInvitation && ! $this->toggle->isActive('allow_registration')) {
            throw $this->createNotFoundException('Registration is disabled');
        }

        $form =
            $invitation instanceof UserInvitation ?
                $this->createForm(RegisterType::class, null, ['email' => $invitation->getEmail()]) :
                $this->createForm(RegisterType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && ! $this->limiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            $form->addError(new FormError($this->translator->trans('security.register.too_many_attempts')));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            assert($data instanceof Registration);

            $user = new User();
            $user->setEmail($invitation instanceof UserInvitation ? $invitation->getEmail() : $data->email);
            $mobile = MobileNumber::normalize($data->mobile);
            if ($mobile !== '') {
                $user->setMobile($mobile);
            }
            $user->setPassword($data->plainPassword);

            // If invited, add to existing company
            if ($invitation instanceof UserInvitation) {
                $user->addCompany($invitation->getCompany(), $invitation->getRole());
            }

            // For regular users, company will be created during onboarding

            $user->setPassword($this->userPasswordHasher->hashPassword($user, $user->getPassword()));
            $user->setEnabled(true);

            try {
                $this->userRepository->save($user);
            } catch (UniqueConstraintViolationException) {
                // The form was sent twice at once: the other request created
                // the account between our check and this one.
                $this->addFlash('info', 'security.register.already_created');

                return $this->redirectToRoute('_login_main');
            }

            // Once the member exists: deleting flushes, and the company already
            // holds a membership whose user has to be known to Doctrine.
            if ($invitation instanceof UserInvitation) {
                $this->invitationRepository->delete($invitation);
            }

            // Auto-login and redirect
            // OnboardingLoginListener will handle post-login redirect:
            // - Invited users: Skip onboarding (they have a company)
            // - Regular users: Redirect to onboarding
            return $this->security->login($user, 'security.authenticator.form_login.main', 'main');
        }

        return $this->render('@AugiasUser/Security/register.html.twig', ['form' => $form]);
    }
}
