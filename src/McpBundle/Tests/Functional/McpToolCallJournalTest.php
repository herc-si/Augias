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

namespace Augias\McpBundle\Tests\Functional;

use Augias\CoreBundle\Entity\Company;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\McpBundle\Command\PurgeAssistantJournalCommand;
use Augias\McpBundle\Entity\McpToolCall;
use Augias\McpBundle\Mcp\Listener\McpAuditListener;
use Augias\McpBundle\Repository\McpToolCallRepository;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use function array_map;
use function json_encode;

/**
 * Which tools a connected application called, for whom, and whether they went
 * through: a burst of calls on preprod could not be told apart from an
 * intruder's (03/12/2026).
 */
#[CoversClass(PurgeAssistantJournalCommand::class)]
#[CoversClass(McpAuditListener::class)]
#[CoversClass(McpToolCallRepository::class)]
#[Group('functional')]
final class McpToolCallJournalTest extends WebTestCase
{
    use EnsureApplicationInstalled;
    use IssuesAccessToken;

    private KernelBrowser $client;

    private string $jwt;

    private ?string $session = null;

    public function testEachToolCallIsWrittenDownWithItsOutcome(): void
    {
        $member = $this->connect();

        $this->send('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'claude-ai', 'version' => '0.1.0']]);
        $this->session = $this->client->getResponse()->headers->get('Mcp-Session-Id');
        $this->send('tools/list', []);
        self::assertSame([], $this->calls(), 'Connecting and listing the tools is not using them.');

        $this->send('tools/call', ['name' => 'get_company_info', 'arguments' => (object) []]);
        self::assertStringContainsString('Augias', (string) $this->client->getResponse()->getContent());
        // Refused by the tool (no write scope), then unknown to the server.
        $this->send('tools/call', ['name' => 'delete_product', 'arguments' => ['id' => '01JBYEQCR7DJ2YW4EXP6FYJZCR']]);
        $this->send('tools/call', ['name' => 'no_such_tool', 'arguments' => (object) []]);

        self::assertSame([['get_company_info', false], ['delete_product', true], ['no_such_tool', true]], $this->calls());

        $call = $this->repository()->findOneBy(['tool' => 'get_company_info']);
        self::assertInstanceOf(McpToolCall::class, $call);
        self::assertSame('Claude', $call->getApplication());
        self::assertTrue($member->getId()?->equals($call->getUser()?->getId()));
        self::assertTrue($this->company->getId()->equals($call->getCompany()->getId()));

        // The member sees them; a colleague does not.
        $this->client->loginUser($this->em()->find(User::class, $member->getId()));
        $page = $this->client->request('GET', '/profile/connected-apps');
        self::assertResponseIsSuccessful();
        self::assertCount(3, $page->filter('#mcp-calls tbody tr'));
        self::assertCount(2, $page->filter('#mcp-calls .bg-red-lt'));

        $this->client->loginUser(UserFactory::createOne(['companies' => [$this->em()->find(Company::class, $this->company->getId())]]));
        self::assertCount(0, $this->client->request('GET', '/profile/connected-apps')->filter('#mcp-calls'));
    }

    public function testACallWithoutAValidTokenIsNobodys(): void
    {
        $this->connect();
        $this->jwt = 'not.a.token';
        $this->send('tools/call', ['name' => 'get_company_info', 'arguments' => (object) []]);

        self::assertResponseStatusCodeSame(401);
        self::assertSame([], $this->calls());
    }

    public function testCallsAreForgottenAfterAYear(): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $company = $em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        foreach (['old' => '-366 days', 'recent' => '-364 days'] as $tool => $when) {
            $em->persist(new McpToolCall($company, null, 'Claude', $tool, false, new DateTimeImmutable($when)));
        }

        $em->flush();

        $console = new Application(self::$kernel);
        $console->setAutoExit(false);
        self::assertSame(0, new ApplicationTester($console)->run(['command' => 'augias:mcp:purge-assistant-journal']));

        self::assertSame([['recent', false]], $this->calls());
    }

    private function connect(): User
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->disableReboot();
        $user = UserFactory::createOne(['companies' => [$this->em()->find(Company::class, $this->company->getId())]]);
        self::assertInstanceOf(User::class, $user);
        $this->jwt = $this->accessToken($user);

        return $user;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function send(string $method, array $params): void
    {
        $this->client->request('POST', '/_mcp', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->jwt,
            ...(null === $this->session ? [] : ['HTTP_MCP_SESSION_ID' => $this->session]),
        ], content: (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]));
    }

    /**
     * @return list<array{string, bool}>
     */
    private function calls(): array
    {
        return array_map(
            static fn (McpToolCall $call): array => [$call->getTool(), $call->hasFailed()],
            $this->repository()->findBy([], ['id' => 'ASC']),
        );
    }

    private function repository(): McpToolCallRepository
    {
        return self::getContainer()->get(McpToolCallRepository::class);
    }

    private function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }
}
