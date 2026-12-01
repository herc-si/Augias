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

use Augias\SaasBundle\Payment\Stripe\StripeApi;
use Augias\SaasBundle\Payment\Stripe\StripePlanSchedule;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Uid\Ulid;
use function array_shift;
use function parse_str;

#[CoversClass(StripePlanSchedule::class)]
final class StripePlanScheduleTest extends TestCase
{
    private const int PERIOD_START = 1_796_000_000;

    private const int PERIOD_END = 1_798_592_000;

    /** @var list<array{method: string, url: string, body: array<string, mixed>}> */
    private array $requests = [];

    private Plan $solo;

    private Subscription $subscription;

    protected function setUp(): void
    {
        $this->solo = new Plan()->setName('Solo')->setPlanId('price_solo')->setPrice(1000);
        $this->subscription = new Subscription()
            ->setPlan(new Plan()->setName('Entreprise')->setPlanId('price_business')->setPrice(2000))
            ->setStatus(SubscriptionStatus::ACTIVE)
            ->setSubscriptionId('sub_1')
            ->setStartDate(new DateTimeImmutable('@' . self::PERIOD_START))
            ->setEndDate(new DateTimeImmutable('@' . self::PERIOD_END));
        new ReflectionProperty(Subscription::class, 'id')->setValue($this->subscription, new Ulid());
    }

    /**
     * The plan paid for runs to the end of its period, the cheaper one
     * follows: no proration, so no credit HERC SI would have to account for.
     */
    public function testACheaperPlanFollowsTheEndOfThePeriodPaid(): void
    {
        $changesAt = $this->schedule([
            new JsonMockResponse(['id' => 'sub_1', 'schedule' => null, 'items' => ['data' => [['id' => 'si_1', 'price' => ['id' => 'price_business']]]]]),
            new JsonMockResponse(['id' => 'sub_sched_1', 'phases' => [['start_date' => self::PERIOD_START, 'end_date' => self::PERIOD_END]]]),
            new JsonMockResponse(['id' => 'sub_sched_1']),
        ])->atPeriodEnd($this->subscription, $this->solo);

        self::assertSame('POST', $this->requests[1]['method']);
        self::assertStringEndsWith('/v1/subscription_schedules', $this->requests[1]['url']);
        self::assertSame(['from_subscription' => 'sub_1'], $this->requests[1]['body']);

        self::assertStringEndsWith('/v1/subscription_schedules/sub_sched_1', $this->requests[2]['url']);
        $body = $this->requests[2]['body'];
        self::assertSame('release', $body['end_behavior']);
        self::assertSame([
            [
                'items' => [['price' => 'price_business', 'quantity' => '1']],
                'start_date' => (string) self::PERIOD_START,
                'end_date' => (string) self::PERIOD_END,
                'proration_behavior' => 'none',
            ],
            [
                'items' => [['price' => 'price_solo', 'quantity' => '1']],
                'iterations' => '1',
                'proration_behavior' => 'none',
            ],
        ], $body['phases']);

        self::assertEquals(new DateTimeImmutable('@' . self::PERIOD_END), $changesAt);
        self::assertSame($this->solo, $this->subscription->getPendingPlan());
        self::assertEquals($changesAt, $this->subscription->getPendingPlanChangeAt());
        // Still the plan paid for, until then.
        self::assertSame('price_business', $this->subscription->getPlan()->getPlanId());
        self::assertSame(SubscriptionStatus::ACTIVE, $this->subscription->getStatus());
    }

    /**
     * Free time pushes the next charge through trial_end; an update that left
     * it out would bill at once.
     */
    public function testFreeTimeGivenIsKept(): void
    {
        $this->schedule([
            new JsonMockResponse(['id' => 'sub_1', 'items' => ['data' => [['price' => ['id' => 'price_business']]]]]),
            new JsonMockResponse(['id' => 'sub_sched_1', 'phases' => [['start_date' => self::PERIOD_START, 'end_date' => self::PERIOD_END, 'trial_end' => self::PERIOD_END, 'metadata' => ['subscription_id' => 'x']]]]),
            new JsonMockResponse(['id' => 'sub_sched_1']),
        ])->atPeriodEnd($this->subscription, $this->solo);

        self::assertSame((string) self::PERIOD_END, $this->requests[2]['body']['phases'][0]['trial_end']);
        self::assertSame(['subscription_id' => 'x'], $this->requests[2]['body']['phases'][0]['metadata']);
    }

    public function testAChangeAlreadyWaitingIsReplaced(): void
    {
        $this->schedule([
            new JsonMockResponse(['id' => 'sub_1', 'schedule' => 'sub_sched_old', 'items' => ['data' => [['price' => ['id' => 'price_business']]]]]),
            new JsonMockResponse(['id' => 'sub_sched_old']),
            new JsonMockResponse(['id' => 'sub_sched_1', 'phases' => [['start_date' => self::PERIOD_START, 'end_date' => self::PERIOD_END]]]),
            new JsonMockResponse(['id' => 'sub_sched_1']),
        ])->atPeriodEnd($this->subscription, $this->solo);

        self::assertStringEndsWith('/v1/subscription_schedules/sub_sched_old/release', $this->requests[1]['url']);
        self::assertSame(['from_subscription' => 'sub_1'], $this->requests[2]['body']);
    }

    public function testCancellingTheChangeKeepsThePlanPaidFor(): void
    {
        $this->subscription->setPendingPlan($this->solo)->setPendingPlanChangeAt(new DateTimeImmutable('@' . self::PERIOD_END));

        $this->schedule([
            new JsonMockResponse(['id' => 'sub_1', 'schedule' => 'sub_sched_1']),
            new JsonMockResponse(['id' => 'sub_sched_1']),
        ])->cancel($this->subscription);

        self::assertStringEndsWith('/v1/subscription_schedules/sub_sched_1/release', $this->requests[1]['url']);
        self::assertNull($this->subscription->getPendingPlan());
        self::assertNull($this->subscription->getPendingPlanChangeAt());
        self::assertSame('price_business', $this->subscription->getPlan()->getPlanId());
    }

    /**
     * @param list<JsonMockResponse> $responses
     */
    private function schedule(array $responses): StripePlanSchedule
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): JsonMockResponse {
            $body = [];
            parse_str((string) ($options['body'] ?? ''), $body);
            $this->requests[] = ['method' => $method, 'url' => $url, 'body' => $body];

            return array_shift($responses) ?? self::fail('Unexpected request ' . $method . ' ' . $url);
        }, 'https://api.stripe.com/v1/');

        return new StripePlanSchedule(new StripeApi($client), $this->createStub(SubscriptionRepositoryInterface::class));
    }
}
