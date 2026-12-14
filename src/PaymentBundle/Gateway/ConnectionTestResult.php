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

namespace Augias\PaymentBundle\Gateway;

/**
 * What a connection test found, said with a message to translate under
 * payment.connection_test.
 */
final readonly class ConnectionTestResult
{
    public const string SUCCESS = 'success';

    /** It works, but with test keys: no client can really pay. */
    public const string WARNING = 'warning';

    public const string DANGER = 'danger';

    /**
     * @param array<string, string> $parameters
     */
    private function __construct(
        public string $level,
        public string $message,
        public array $parameters = [],
    ) {
    }

    public static function passed(string $message): self
    {
        return new self(self::SUCCESS, 'payment.connection_test.' . $message);
    }

    public static function warned(string $message): self
    {
        return new self(self::WARNING, 'payment.connection_test.' . $message);
    }

    /**
     * @param array<string, string> $parameters
     */
    public static function failed(string $message, array $parameters = []): self
    {
        return new self(self::DANGER, 'payment.connection_test.' . $message, $parameters);
    }

    /**
     * @return array{level: string, message: string, parameters: array<string, string>}
     */
    public function toArray(): array
    {
        return ['level' => $this->level, 'message' => $this->message, 'parameters' => $this->parameters];
    }
}
