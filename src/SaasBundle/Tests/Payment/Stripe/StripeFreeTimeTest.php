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

namespace Augias\SaasBundle\Tests\Payment\Stripe;

use Augias\SaasBundle\Gift\GiftRefused;
use Augias\SaasBundle\Payment\Stripe\StripeApi;
use Augias\SaasBundle\Payment\Stripe\StripeFreeTime;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Integration\PaymentIntegrationInterface;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use function parse_str;

#[CoversClass(StripeFreeTime::class)]
final class StripeFreeTimeTest extends TestCase
{
    private const int PERIOD_END = 1_800_000_000;

    /** @var list<array{string, string, array<string, mixed>}> */
    private array $requests = [];

    public function testTheNextPaymentMovesBackByTheTimeOfferedOnTopOfThePaidPeriod(): void
    {
        $subscription = $this->subscription();

        [$previous, $next] = $this->freeTime(['status' => 'active'])->pushBack($subscription, new DateInterval('P14D'), $this->latest());

        self::assertSame(self::PERIOD_END, $previous->getTimestamp());
        self::assertSame(self::PERIOD_END + 14 * 86400, $next->getTimestamp());
        self::assertSame(['POST', 'subscriptions/sub_1', ['trial_end' => (string) (self::PERIOD_END + 14 * 86400), 'proration_behavior' => 'none']], $this->requests[1]);
        // Shown at once as Stripe now holds it: subscribed, first payment later.
        self::assertSame(SubscriptionStatus::TRIAL, $subscription->getStatus());
        self::assertSame($next->getTimestamp(), $subscription->getEndDate()->getTimestamp());
    }

    public function testASubscriptionAlreadyInAStripeTrialIsCountedFromItsEnd(): void
    {
        $trialEnd = self::PERIOD_END - 86400;

        [$previous, $next] = $this->freeTime(['status' => 'trialing', 'trial_end' => $trialEnd])->pushBack($this->subscription(), new DateInterval('P1M'), $this->latest());

        self::assertSame($trialEnd, $previous->getTimestamp());
        self::assertEquals($previous->add(new DateInterval('P1M')), $next);
    }

    public function testACancelledSubscriptionIsLeftToTheCustomer(): void
    {
        $this->expectRefusal(GiftRefused::CANCELLED, ['status' => 'active', 'cancel_at_period_end' => true]);
    }

    public function testASubscriptionWhosePaymentFailedIsRefused(): void
    {
        $this->expectRefusal(GiftRefused::BILLING_STATE, ['status' => 'past_due']);
    }

    public function testMoreThanStripeAllowsIsRefusedWithoutWritingAnything(): void
    {
        try {
            $this->freeTime(['status' => 'active'])->pushBack($this->subscription(), new DateInterval('P1D'), new DateTimeImmutable('@' . self::PERIOD_END));
            self::fail('Refused expected.');
        } catch (GiftRefused $e) {
            self::assertSame(GiftRefused::TOO_LONG, $e->getMessage());
        }

        self::assertCount(1, $this->requests);
    }

    /**
     * @param array<string, mixed> $remote
     */
    private function expectRefusal(string $reason, array $remote): void
    {
        try {
            $this->freeTime($remote)->pushBack($this->subscription(), new DateInterval('P7D'), $this->latest());
            self::fail('Refused expected.');
        } catch (GiftRefused $e) {
            self::assertSame($reason, $e->getMessage());
        }

        self::assertCount(1, $this->requests, 'Nothing is written to Stripe.');
    }

    private function latest(): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . (self::PERIOD_END + 400 * 86400));
    }

    private function subscription(): Subscription
    {
        return new Subscription()
            ->setPlan(new Plan()->setName('Solo')->setPlanId('price_solo')->setPrice(999))
            ->setStatus(SubscriptionStatus::ACTIVE)
            ->setStartDate(new DateTimeImmutable('@' . (self::PERIOD_END - 30 * 86400)))
            ->setEndDate(new DateTimeImmutable('@' . self::PERIOD_END))
            ->setSubscriptionId('sub_1');
    }

    /**
     * @param array<string, mixed> $remote
     */
    private function freeTime(array $remote): StripeFreeTime
    {
        $remote += ['id' => 'sub_1', 'current_period_end' => self::PERIOD_END];
        $requests = &$this->requests;

        $api = new StripeApi(new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests, $remote): JsonMockResponse {
            $path = substr((string) parse_url($url, PHP_URL_PATH), strlen('/v1/'));
            parse_str((string) ($options['body'] ?? ''), $body);
            $requests[] = [$method, $path, $body];

            return new JsonMockResponse($remote);
        }, 'https://api.stripe.com/v1/'));

        return new StripeFreeTime($api, new SubscriptionManager(
            $this->createStub(SubscriptionRepositoryInterface::class),
            $this->createStub(PlanRepositoryInterface::class),
            $this->createStub(PaymentIntegrationInterface::class),
        ));
    }
}
