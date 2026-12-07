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

namespace Augias\PaymentBundle\Tests\Listener;

use Augias\NotificationBundle\Notification\NotificationManager;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Event\PaymentCompleteEvent;
use Augias\PaymentBundle\Listener\PaymentReceivedListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaymentReceivedListener::class)]
final class PaymentReceivedListenerTest extends TestCase
{
    #[TestWith([PaymentStatus::Captured, 1])]
    #[TestWith([PaymentStatus::Pending, 0])]
    #[TestWith([PaymentStatus::Cancelled, 0])]
    #[TestWith([PaymentStatus::Failed, 0])]
    public function testOnlyMoneyReceivedIsAnnounced(PaymentStatus $status, int $sent): void
    {
        $notifications = $this->createMock(NotificationManager::class);
        $notifications->expects(self::exactly($sent))->method('sendNotification');

        new PaymentReceivedListener($notifications)->onPaymentCapture(new PaymentCompleteEvent(new Payment()->setStatus($status)));
    }
}
