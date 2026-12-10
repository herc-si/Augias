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

namespace Augias\CoreBundle\Action;

use const JSON_THROW_ON_ERROR;
use const PHP_URL_PATH;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use function array_is_list;
use function is_array;
use function is_scalar;
use function json_decode;
use function mb_substr;
use function parse_url;
use function strlen;

/**
 * Where browsers send what the Content-Security-Policy refused (its
 * report-uri). It lets a stricter policy run in Report-Only first: anything
 * it would break shows up in the log before it breaks for anyone.
 *
 * Public and unauthenticated, as browsers send reports without cookies:
 * the body is size-capped, only a few known fields are kept, each truncated,
 * and the page's address loses its query string, which can carry tokens.
 */
#[WithMonologChannel('csp')]
final readonly class CspReport
{
    private const int MAX_BODY = 16_384;

    private const array FIELDS = [
        // report-uri (application/csp-report)
        'document-uri', 'violated-directive', 'effective-directive', 'blocked-uri', 'source-file', 'line-number', 'disposition', 'script-sample',
        // Reporting API (application/reports+json)
        'documentURL', 'effectiveDirective', 'blockedURL', 'sourceFile', 'lineNumber', 'sample',
    ];

    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $body = $request->getContent();
        if ($body === '' || strlen($body) > self::MAX_BODY) {
            return new Response(null, Response::HTTP_NO_CONTENT);
        }

        try {
            $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new Response(null, Response::HTTP_NO_CONTENT);
        }

        $reports = is_array($data) && array_is_list($data) ? $data : [$data];
        foreach ($reports as $report) {
            $fields = $this->fields($report);
            if ($fields !== []) {
                $this->logger->warning('CSP violation', $fields);
            }
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @return array<string, string>
     */
    private function fields(mixed $report): array
    {
        if (! is_array($report)) {
            return [];
        }

        $report = $report['csp-report'] ?? $report['body'] ?? [];
        if (! is_array($report)) {
            return [];
        }

        $fields = [];
        foreach (self::FIELDS as $name) {
            if (isset($report[$name]) && is_scalar($report[$name])) {
                $value = mb_substr((string) $report[$name], 0, 200);
                if ($name === 'document-uri' || $name === 'documentURL') {
                    $value = (string) (parse_url($value, PHP_URL_PATH) ?? '');
                }

                $fields[$name] = $value;
            }
        }

        return $fields;
    }
}
