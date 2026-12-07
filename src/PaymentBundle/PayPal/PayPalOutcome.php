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

namespace Augias\PaymentBundle\PayPal;

use Augias\PaymentBundle\Entity\Payment;
use function is_array;
use function is_string;
use function sprintf;

/**
 * What became of the money, kept in the payment's details for
 * {@see PayPalStatusAction}.
 */
enum PayPalOutcome: string
{
    case Captured = 'captured';
    case Pending = 'pending';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    public const string DETAIL_ORDER = 'paypal_order_id';

    public const string DETAIL_APPROVAL = 'paypal_approval_url';

    public const string DETAIL_ATTEMPT = 'paypal_attempt';

    public const string DETAIL_CAPTURE = 'paypal_capture_id';

    public const string DETAIL_STATUS = 'paypal_status';

    /**
     * The capture inside an order: an order can be COMPLETED with a capture
     * that was declined, so only the capture tells.
     *
     * @param array<string, mixed> $order
     *
     * @return array<string, mixed>|null
     */
    public static function captureIn(array $order): ?array
    {
        $capture = $order['purchase_units'][0]['payments']['captures'][0] ?? null;

        return is_array($capture) ? $capture : null;
    }

    /**
     * @param array<string, mixed> $capture
     */
    public static function record(Payment $payment, array $capture): self
    {
        $status = is_string($capture['status'] ?? null) ? $capture['status'] : '';
        $outcome = match ($status) {
            'COMPLETED', 'PARTIALLY_REFUNDED' => self::Captured,
            'DECLINED', 'FAILED', 'REFUNDED' => self::Failed,
            default => self::Pending,
        };

        $details = self::detailsOf($payment);
        $details[self::DETAIL_STATUS] = $outcome->value;

        if (is_string($capture['id'] ?? null)) {
            $details[self::DETAIL_CAPTURE] = $capture['id'];
        }

        $payment->setDetails($details);

        if (self::Captured !== $outcome) {
            $reason = $capture['status_details']['reason'] ?? null;
            $payment->setMessage(is_string($reason) ? sprintf('PayPal: %s (%s)', $status, $reason) : sprintf('PayPal: %s', $status));
        }

        return $outcome;
    }

    public function note(Payment $payment, ?string $message = null): void
    {
        $payment->setDetails([...self::detailsOf($payment), self::DETAIL_STATUS => $this->value]);

        if (null !== $message) {
            $payment->setMessage($message);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function detailsOf(Payment $payment): array
    {
        $details = $payment->getDetails();

        return is_array($details) ? $details : [];
    }
}
