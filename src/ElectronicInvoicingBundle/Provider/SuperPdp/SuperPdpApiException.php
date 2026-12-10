<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\ElectronicInvoicingBundle\Provider\SuperPdp;

use RuntimeException;
use Throwable;
use function str_contains;

/**
 * Thrown when the SuperPDP API rejects a request. Carries the `http_ko`
 * payload (see https://api.superpdp.tech/openapi/superpdp.json) so callers
 * can surface a meaningful message without depending on this class's
 * internals.
 */
final class SuperPdpApiException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly ?int $apiCode = null,
        ?Throwable $previous = null,
        private readonly ?int $httpStatus = null,
        private readonly ?string $oauthError = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getApiCode(): ?int
    {
        return $this->apiCode;
    }

    /**
     * 403 is what SUPER PDP answers on every route but the session one while
     * the company behind the credentials is not verified.
     */
    public function isForbidden(): bool
    {
        return 403 === $this->httpStatus;
    }

    /**
     * The Peppol network has no one at the client's address to take an
     * e-invoice: "pre-check: receiver address <0225:000000001> does not
     * accept this document <busdox-docid-qns::…>" (test instance,
     * 06/10/2026). The client's situation, not a fault of Augias.
     */
    public function isReceiverUnreachable(): bool
    {
        return str_contains($this->getMessage(), 'does not accept this document');
    }

    /** The credentials themselves were refused. */
    public function isUnauthorized(): bool
    {
        return 401 === $this->httpStatus;
    }

    /**
     * The token endpoint refused the code or refresh token itself: spent,
     * expired, or revoked by the company on SUPER PDP. Only connecting again
     * gets a new one; retrying never will.
     */
    public function isInvalidGrant(): bool
    {
        return 'invalid_grant' === $this->oauthError;
    }
}
