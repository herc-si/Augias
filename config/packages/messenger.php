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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Augias\CoreBundle\Export\Message\RequestCompanyExport;
use Augias\CoreBundle\Telemetry\Message\SendTelemetryMessage;
use Augias\CronBundle\Messenger\ScheduledTaskJournalMiddleware;
use Augias\InvoiceBundle\Message\SendInvoiceReminderMessage;
use Augias\SaasBundle\Message\SendAnnouncementEmail;
use Augias\SaasBundle\Message\SendOnboardingEmailMessage;

return App::config([
    'framework' => [
        'messenger' => [
            'transports' => [
                // Failure transport - always uses Doctrine for reliability
                'failed' => [
                    'dsn' => 'doctrine://default?queue_name=failed',
                ],
                // Main async transport - uses env variable with fallback to Doctrine (set in services.php)
                // This single transport handles all async messages
                // Scale by running multiple workers: bin/console messenger:consume async --limit=100
                'async' => [
                    'dsn' => env('AUGIAS_MESSENGER_DSN'),
                    'retry_strategy' => [
                        'max_retries' => 3,
                        'delay' => 1000, // 1 second initial delay
                        'multiplier' => 2, // Exponential backoff
                        'max_delay' => 60000, // Max 60 seconds between retries
                        'jitter' => 0.1, // 10% random jitter to prevent thundering herd
                    ],
                ],
            ],
            'routing' => [
                // Route onboarding emails through the async transport so the hourly
                // scheduler returns quickly and Messenger's retry strategy handles
                // transient mailer failures.
                SendOnboardingEmailMessage::class => ['async'],
                // One message per recipient of a service announcement: the operator's
                // request returns at once, and each address is retried on its own.
                SendAnnouncementEmail::class => ['async'],
                // Route invoice reminder dispatch through the async transport for the same
                // reason: the hourly cron command must return quickly (seconds), not block
                // while sending one SMTP email per qualifying invoice.  Without this routing
                // the handler runs synchronously and a slow/unreachable mail server causes
                // the hourly cron to run for minutes and overlap the next one.
                SendInvoiceReminderMessage::class => ['async'],
                // Full company data exports are long-running and email the user on completion,
                // so they must run out-of-band from the HTTP request that triggered them.
                RequestCompanyExport::class => ['async'],
                // Telemetry signals must be fire-and-forget — routing them through the async
                // transport keeps the triggering web request fast and lets the worker drain
                // them out-of-band. The handler swallows all errors and always acks, so a
                // slow or unreachable Insights server never blocks the app or retries.
                SendTelemetryMessage::class => ['async'],
            ],
            // Configure default bus
            'default_bus' => 'messenger.bus.default',
            'buses' => [
                'messenger.bus.default' => [
                    'middleware' => [
                        // Each run of a scheduled task, for the operator console.
                        ['id' => ScheduledTaskJournalMiddleware::class],
                    ],
                ],
            ],
            // Configure failure transport
            'failure_transport' => 'failed',
        ],
    ],
]);
