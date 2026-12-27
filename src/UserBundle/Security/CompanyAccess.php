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

namespace Augias\UserBundle\Security;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\UserBundle\Entity\Membership;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyPermission;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Repository\MembershipRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Service\ResetInterface;
use function array_key_exists;
use function in_array;

/**
 * The role of whoever is signed in, in the company they have open.
 *
 * Read once per request: the voter asks it for every button a page draws.
 * Null when there is no one, no open company, or no membership in it — none
 * of which grants anything. A company scheduled for closure is read-only for
 * everyone in it, whatever their role.
 *
 * Someone who is not a member may still be inside on a {@see SupportPass}, the
 * leave a company gives the people running the service to come and help. They
 * have no role, and the pass decides what they may do.
 */
final class CompanyAccess implements ResetInterface
{
    /**
     * What a company being closed still allows: reading, taking the data out,
     * and the owner calling the closure off or seeing to the subscription.
     */
    private const array WHILE_CLOSING = [
        CompanyPermission::BillingRead,
        CompanyPermission::AccountingRead,
        CompanyPermission::Export,
        CompanyPermission::CloseCompany,
        CompanyPermission::ManageSubscription,
    ];

    /**
     * What a company that only pays for its owner's clients has none of: its
     * documents and its books are kept elsewhere.
     */
    private const array NOT_CLIENTS_ONLY = [
        CompanyPermission::BillingRead,
        CompanyPermission::BillingWrite,
        CompanyPermission::AccountingRead,
        CompanyPermission::AccountingWrite,
    ];

    /** Settings of documents and books it does not have. */
    private const array ROUTES_NOT_CLIENTS_ONLY = [
        '_einvoicing_providers',
        '_einvoicing_setup',
        '_einvoicing_setup_check',
        '_einvoicing_setup_connect',
        '_einvoicing_super_pdp_connect',
        '_payment_settings_index',
        '_settings_custom_fields',
        '_settings_custom_fields_create',
        '_settings_custom_fields_edit',
        '_tax_rates',
        '_tax_rates_add',
        '_tax_rates_standard',
        '_tax_rates_edit',
        '_template_preview',
    ];

    /** Its people, on a page every member sees. */
    private const string MEMBERS_ROUTE = '_users_list';

    /** @var array<string, Membership|null> */
    private array $memberships = [];

    /** @var array<string, SupportPass|null> */
    private array $passes = [];

    public function __construct(
        private readonly Security $security,
        private readonly CompanySelector $companySelector,
        private readonly MembershipRepository $repository,
        private readonly SupportAccess $supportAccess,
    ) {
    }

    public function role(): ?CompanyRole
    {
        return $this->membership()?->getRole();
    }

    /**
     * The signed-in member's own membership of the open company.
     */
    public function membership(): ?Membership
    {
        $user = $this->security->getUser();
        $companyId = $this->companySelector->getCompany();

        if (! $user instanceof User || ! $companyId instanceof Ulid || ! $user->getId() instanceof Ulid) {
            return null;
        }

        $key = $user->getId()->toBase32() . '|' . $companyId->toBase32();

        if (! array_key_exists($key, $this->memberships)) {
            $this->memberships[$key] = $this->repository->findOne($user, $companyId);
        }

        return $this->memberships[$key];
    }

    /**
     * The leave on which a non-member is inside the open company, if that is
     * how they are here. Never set for a member: belonging comes first.
     */
    public function pass(): ?SupportPass
    {
        if ($this->membership() instanceof Membership) {
            return null;
        }

        $user = $this->security->getUser();
        $companyId = $this->companySelector->getCompany();

        if (! $user instanceof User || ! $companyId instanceof Ulid || ! $user->getId() instanceof Ulid) {
            return null;
        }

        $key = $user->getId()->toBase32() . '|' . $companyId->toBase32();

        if (! array_key_exists($key, $this->passes)) {
            $this->passes[$key] = $this->supportAccess->passFor($user, $companyId);
        }

        return $this->passes[$key];
    }

    /**
     * Whether the open company is scheduled for closure — and so read-only.
     */
    public function isClosing(): bool
    {
        return $this->membership()?->getCompany()->isClosing() ?? false;
    }

    /**
     * Whether the open company only pays for those its owner looks after.
     */
    public function isClientsOnly(): bool
    {
        return $this->membership()?->getCompany()->isClientsOnly() ?? false;
    }

    /**
     * The right a page asks for, and the page itself where the company has no
     * use for it.
     */
    public function canOpen(string $route, CompanyPermission $permission): bool
    {
        if ($this->isClientsOnly()) {
            if (self::MEMBERS_ROUTE === $route) {
                return $this->role()?->can($permission) ?? false;
            }

            if (in_array($route, self::ROUTES_NOT_CLIENTS_ONLY, true)) {
                return false;
            }
        }

        return $this->can($permission);
    }

    public function can(CompanyPermission $permission): bool
    {
        if ($this->isClosing() && ! in_array($permission, self::WHILE_CLOSING, true)) {
            return false;
        }

        if ($this->isClientsOnly() && in_array($permission, self::NOT_CLIENTS_ONLY, true)) {
            return false;
        }

        $role = $this->role();

        if (null === $role) {
            return $this->pass()?->can($permission) ?? false;
        }

        return $role->can($permission);
    }

    public function reset(): void
    {
        $this->memberships = [];
        $this->passes = [];
    }
}
