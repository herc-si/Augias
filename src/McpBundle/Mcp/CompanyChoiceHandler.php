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

namespace Augias\McpBundle\Mcp;

use Augias\CoreBundle\Entity\Company;
use Augias\McpBundle\Security\McpOAuthAuthenticator;
use Augias\McpBundle\Security\ReachableCompanies;
use Mcp\Capability\Registry\ReferenceHandler;
use Mcp\Capability\RegistryInterface;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Request;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Request\ListToolsRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\Result\ListToolsResult;
use Mcp\Schema\Tool;
use Mcp\Server\Handler\Request\CallToolHandler;
use Mcp\Server\Handler\Request\RequestHandlerInterface;
use Mcp\Server\Session\SessionInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\HttpFoundation\RequestStack;
use function array_map;
use function array_values;
use function count;
use function implode;
use function is_array;
use function is_string;
use function sprintf;

/**
 * One connection for all the companies of a person (Rémi, 26/12/2026): Claude
 * refuses a second connector with the same address, so somebody with two
 * companies could only ever link one.
 *
 * Every tool then asks which company it is for, and a call that does not say
 * is refused with the list, never run on one picked for it: an invoice must
 * not leave from the wrong company. The company itself was opened on
 * authentication ({@see McpOAuthAuthenticator}); here it is only checked.
 *
 * With a single company to reach, nothing is asked and the server's own
 * handlers answer.
 *
 * @implements RequestHandlerInterface<mixed>
 *
 * @see \Augias\McpBundle\Tests\Functional\AllCompaniesTest
 */
#[AutoconfigureTag('mcp.request_handler')]
final readonly class CompanyChoiceHandler implements RequestHandlerInterface
{
    public const string ARGUMENT = 'company';

    private CallToolHandler $calls;

    public function __construct(
        #[Autowire(service: 'mcp.registry')]
        private RegistryInterface $registry,
        #[AutowireLocator('mcp.tool')]
        ContainerInterface $tools,
        #[Autowire(service: 'monolog.logger.mcp')]
        LoggerInterface $logger,
        #[Autowire(param: 'mcp.pagination_limit')]
        private int $pageSize,
        private RequestStack $requestStack,
        private ReachableCompanies $reachableCompanies,
    ) {
        $this->calls = new CallToolHandler($registry, new ReferenceHandler($tools), $logger);
    }

    public function supports(Request $request): bool
    {
        return ($request instanceof CallToolRequest || $request instanceof ListToolsRequest) && count($this->companies()) > 1;
    }

    public function handle(Request $request, SessionInterface $session): Response | Error
    {
        if ($request instanceof ListToolsRequest) {
            $page = $this->registry->getTools($this->pageSize, $request->cursor);

            return new Response($request->getId(), new ListToolsResult(array_values(array_map($this->askingCompany(...), $page->references)), $page->nextCursor));
        }

        \assert($request instanceof CallToolRequest);

        $arguments = $request->arguments;
        $name = $arguments[self::ARGUMENT] ?? null;
        unset($arguments[self::ARGUMENT]);

        $company = is_string($name) ? $this->reachableCompanies->named($this->companies(), $name) : null;

        if (! $company instanceof Company) {
            return $this->refuse($request, sprintf(
                '%s This connection covers several companies, and nothing was done. Call the tool again with "%s" set to one of: %s. If the user did not say which one, ask them.',
                is_string($name) ? sprintf('No single company is called "%s".', $name) : 'Say which company this is for.',
                self::ARGUMENT,
                $this->choices(),
            ));
        }

        // Several calls in one request, for different companies: only the
        // first one's is open.
        if ($company->getId()->toRfc4122() !== $this->requestStack->getMainRequest()?->attributes->get(McpOAuthAuthenticator::ATTR_COMPANY_ID)) {
            return $this->refuse($request, 'One request can only be about one company: send this call on its own. Nothing was done.');
        }

        return $this->calls->handle(new CallToolRequest($request->name, $arguments)->withId($request->getId())->withMeta($request->getMeta()), $session);
    }

    private function askingCompany(Tool $tool): Tool
    {
        $schema = $tool->inputSchema;
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];

        $schema['properties'] = [
            self::ARGUMENT => [
                'type' => 'string',
                'description' => sprintf('The company this is for, by name or id: %s. Ask the user when they did not say which one.', $this->choices()),
            ],
            ...$properties,
        ];
        $schema['required'] = [self::ARGUMENT, ...($schema['required'] ?? [])];

        return new Tool($tool->name, $tool->title, $schema, $tool->description, $tool->annotations, $tool->icons, $tool->meta, $tool->outputSchema);
    }

    private function choices(): string
    {
        return implode(', ', array_map(
            static fn (Company $company): string => sprintf('"%s" (%s)', $company->getName(), $company->getId()->toRfc4122()),
            $this->companies(),
        ));
    }

    /**
     * @return Response<CallToolResult>
     */
    private function refuse(CallToolRequest $request, string $why): Response
    {
        return new Response($request->getId(), CallToolResult::error([new TextContent($why)]));
    }

    /**
     * @return list<Company>
     */
    private function companies(): array
    {
        $companies = $this->requestStack->getMainRequest()?->attributes->get(McpOAuthAuthenticator::ATTR_COMPANIES);

        return is_array($companies) ? $companies : [];
    }
}
