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

namespace Augias\UserBundle\DTO;

use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Security\MobileNumber;
use EmailChecker\Constraints as EmailChecker;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueEntity(['email'], message: 'user.email.taken', entityClass: User::class, repositoryMethod: 'findByEmailInEveryCompany')]
final class Registration
{
    #[
        Assert\NotBlank,
        Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT),
        EmailChecker\NotThrowawayEmail(message: 'Disposable or temporary email addresses are not allowed. Please use a permanent email address.'),
    ]
    public ?string $email = null;

    #[
        Assert\NotBlank(message: 'user.password.not_blank'),
        Assert\Length(
            min: 8,
            max: 4096,
            // max length allowed by Symfony for security reasons
            minMessage: 'user.password.min_length',
        ),
        Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_WEAK, message: 'user.password.weak')]
    public ?string $plainPassword = null;

    /**
     * Optional: for HERC SI to reach the holder about the account's
     * security, never printed (MobileNumber).
     */
    #[Assert\Regex(pattern: MobileNumber::PATTERN, message: 'user.mobile.invalid')]
    public ?string $mobile = null;

    #[Assert\IsTrue(message: 'user.register.accept_terms')]
    public ?bool $acceptTerms = null;
}
