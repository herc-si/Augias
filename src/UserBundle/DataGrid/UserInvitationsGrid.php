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

namespace Augias\UserBundle\DataGrid;

use Augias\DataGridBundle\Attributes\AsDataGrid;
use Augias\DataGridBundle\Grid;
use Augias\DataGridBundle\GridBuilder\Action\Action;
use Augias\DataGridBundle\GridBuilder\Batch\BatchAction;
use Augias\DataGridBundle\GridBuilder\Column\Column;
use Augias\DataGridBundle\GridBuilder\Column\PhoneSlot;
use Augias\DataGridBundle\GridBuilder\Column\RelativeDateColumn;
use Augias\DataGridBundle\GridBuilder\Column\StatusColumn;
use Augias\DataGridBundle\GridBuilder\Column\StringColumn;
use Augias\UserBundle\Entity\UserInvitation;
use Augias\UserBundle\Enum\InvitationStatus;
use Augias\UserBundle\Repository\UserInvitationRepository;
use Override;

#[AsDataGrid(name: 'user_invitations', title: 'User Invitations')]
final class UserInvitationsGrid extends Grid
{
    public function entityFQCN(): string
    {
        return UserInvitation::class;
    }

    /**
     * @return Column[]
     */
    #[Override]
    public function columns(): array
    {
        return [
            StringColumn::new('email')
                ->phone(PhoneSlot::Title)
                ->label('user.invitation.grid.email'),
            RelativeDateColumn::new('created')
                ->label('user.invitation.grid.invited'),
            RelativeDateColumn::new('expiresAt')
                ->phone(PhoneSlot::Detail, 'datagrid.phone.expires')
                ->label('user.invitation.grid.expires'),
            StatusColumn::new('status')
                ->phone(PhoneSlot::Status)
                ->label('user.invitation.grid.status')
                ->statusMap([
                    InvitationStatus::Pending->value => 'warning',
                    InvitationStatus::Expired->value => 'danger',
                ])
                ->formatValue(static fn (mixed $value, UserInvitation $invitation): string => $invitation->isExpired()
                    ? InvitationStatus::Expired->value
                    : $invitation->getStatus()->value),
            StringColumn::new('invitedBy.email')
                ->label('user.invitation.grid.invited_by'),
        ];
    }

    /**
     * @return Action[]
     */
    #[Override]
    public function actions(): array
    {
        return [
            Action::new('_user_resend_invite', ['id' => 'id'])
                ->label('Resend Invitation')
                ->icon('mail'),
            Action::new('_user_delete_invite', ['id' => 'id'])
                ->label('Delete')
                ->icon('trash')
                ->color('danger')
                ->confirm('Are you sure you want to delete this invitation?'),
        ];
    }

    #[Override]
    public function batchActions(): iterable
    {
        yield BatchAction::new('Delete')
            ->icon('trash')
            ->color('danger')
            ->confirm()
            ->confirmMessage('Are you sure you want to delete the selected invitation(s)?')
            ->action(static function (UserInvitationRepository $repository, array $selectedItems): void {
                $repository->deleteInvitations($selectedItems);
            });
    }
}
