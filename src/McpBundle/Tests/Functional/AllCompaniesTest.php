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

use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\McpBundle\Entity\ConsentGrant;
use Augias\McpBundle\Entity\McpAccessToken;
use Augias\McpBundle\Entity\McpToolCall;
use Augias\McpBundle\Entity\OAuthClient;
use Augias\McpBundle\Mcp\CompanyChoiceHandler;
use Augias\McpBundle\Mcp\JsonRpcMessages;
use Augias\McpBundle\OAuth\ConsentService;
use Augias\McpBundle\Repository\ConsentGrantRepository;
use Augias\McpBundle\Security\McpOAuthAuthenticator;
use Augias\McpBundle\Security\ReachableCompanies;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use function json_decode;
use function json_encode;

/**
 * One connection for all the companies of a person: each call says which, and
 * none is ever run on a company picked for it.
 */
#[CoversClass(CompanyChoiceHandler::class)]
#[CoversClass(JsonRpcMessages::class)]
#[CoversClass(McpOAuthAuthenticator::class)]
#[CoversClass(ReachableCompanies::class)]
#[Group('functional')]
final class AllCompaniesTest extends WebTestCase
{
    use EnsureApplicationInstalled;
    use IssuesAccessToken;

    private KernelBrowser $client;

    private string $jwt;

    private ?string $session = null;

    private User $user;

    private Company $other;

    public function testEachToolAsksForTheCompanyAndItsListIsGiven(): void
    {
        $this->connect();

        foreach ($this->send('tools/list')['result']['tools'] as $tool) {
            self::assertContains('company', $tool['inputSchema']['required'], $tool['name']);
            self::assertStringContainsString('Martin Plomberie', $tool['inputSchema']['properties']['company']['description']);
        }
    }

    public function testACallIsMadeInTheCompanyItNames(): void
    {
        $this->connect();

        self::assertStringContainsString('Martin Plomberie', $this->call('get_company_info', ['company' => 'martin plomberie']));
        self::assertStringContainsString($this->company->getName(), $this->call('get_company_info', ['company' => $this->company->getId()->toRfc4122()]));

        $this->call('create_resource', ['company' => 'Martin Plomberie', 'resource' => 'client', 'data' => ['name' => 'Client of the second', 'siret' => '73282932000074']]);

        self::getContainer()->get(CompanySelector::class)->reset();
        $client = $this->em()->getRepository(Client::class)->findOneBy(['name' => 'Client of the second']);
        self::assertInstanceOf(Client::class, $client);
        self::assertTrue($this->other->getId()->equals($client->getCompany()->getId()));

        // The journal follows the company of the call, not of the token.
        $last = $this->em()->getRepository(McpToolCall::class)->findOneBy(['tool' => 'create_resource']);
        self::assertTrue($this->other->getId()->equals($last?->getCompany()->getId()));
    }

    public function testACallThatNamesNoCompanyOrAnUnknownOneIsRefused(): void
    {
        $this->connect();
        $foreign = new Company();
        $foreign->setName('Somebody else');
        $this->em()->persist($foreign);
        $this->em()->flush();

        foreach ([[], ['company' => 'Nowhere'], ['company' => 'Somebody else'], ['company' => $foreign->getId()->toRfc4122()]] as $arguments) {
            $answer = $this->send('tools/call', ['name' => 'get_company_info', 'arguments' => (object) $arguments]);
            self::assertTrue($answer['result']['isError']);
            self::assertStringContainsString('Martin Plomberie', $answer['result']['content'][0]['text']);
            self::assertStringNotContainsString('currency', $answer['result']['content'][0]['text']);
        }
    }

    public function testNothingIsAskedOfSomeoneWithASingleCompany(): void
    {
        $this->connect(several: false);

        foreach ($this->send('tools/list')['result']['tools'] as $tool) {
            self::assertArrayNotHasKey('company', (array) ($tool['inputSchema']['properties'] ?? []));
        }

        self::assertStringContainsString($this->company->getName(), $this->call('get_company_info', []));
    }

    public function testAConnectionMadeForOneCompanyStaysInIt(): void
    {
        $this->connect(all: false);

        self::assertNotContains('company', $this->send('tools/list')['result']['tools'][0]['inputSchema']['required'] ?? []);
        self::assertStringNotContainsString('Martin Plomberie', $this->call('get_company_info', []));
    }

    public function testACompanyLeftIsNoLongerReached(): void
    {
        $this->connect();
        $user = $this->em()->find(User::class, $this->user->getId());
        $user->removeCompany($this->em()->find(Company::class, $this->company->getId()));
        $this->em()->flush();

        // The one the connection was made from is gone: the other goes on.
        self::assertStringContainsString('Martin Plomberie', $this->call('get_company_info', []));
    }

    public function testTheLatestAgreementIsTheOneFollowed(): void
    {
        $this->connect();
        $em = $this->em();
        $token = $em->getRepository(McpAccessToken::class)->findOneBy([]);
        $client = $em->find(OAuthClient::class, $token->getOAuthClient()->getId());
        $user = $em->find(User::class, $this->user->getId());
        $first = $em->find(Company::class, $this->company->getId());
        $second = $em->find(Company::class, $this->other->getId());
        $consents = self::getContainer()->get(ConsentService::class);

        $consents->remember($client, $user, $first, ['mcp:read'], false);
        self::ensureLater();
        $consents->remember($client, $user, $second, ['mcp:read'], false);
        self::ensureLater();
        $consents->remember($client, $user, $first, ['mcp:read'], false, true);

        $grant = self::getContainer()->get(ConsentGrantRepository::class)->findGrantForClientUser($client, $user);
        self::assertInstanceOf(ConsentGrant::class, $grant);
        self::assertTrue($first->getId()->equals($grant->getCompany()->getId()));
        self::assertTrue($grant->coversAllCompanies());
    }

    public function testTheConnectionIsShownAndRevokedFromAnyCompany(): void
    {
        $this->connect();
        $this->client->loginUser($this->em()->find(User::class, $this->user->getId()));
        $this->client->request('GET', '/select-company/' . $this->other->getId());

        $page = $this->client->request('GET', '/profile/connected-apps');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('All your companies', $page->filter('.row-cards')->text());

        $this->client->submit($page->filter('form[action*="/revoke"]')->form());
        self::assertResponseRedirects();
        $this->em()->clear();
        self::getContainer()->get(CompanySelector::class)->reset();
        self::assertTrue($this->em()->getRepository(McpAccessToken::class)->findOneBy([])?->isRevoked());
    }

    private static function ensureLater(): void
    {
        // The dates are kept to the second.
        \sleep(1);
    }

    private function connect(bool $several = true, bool $all = true): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->disableReboot();

        $em = $this->em();
        $companies = [$em->find(Company::class, $this->company->getId())];

        if ($several) {
            $this->other = new Company();
            // Sixteen letters: as long as an id in binary, which it was taken for.
            $this->other->setName('Martin Plomberie');
            $em->persist($this->other);
            $em->flush();
            $companies[] = $this->other;
        }

        $user = UserFactory::createOne(['companies' => $companies]);
        self::assertInstanceOf(User::class, $user);
        $this->user = $user;
        $this->jwt = $this->accessToken($user, ['mcp:read', 'mcp:write']);

        $em->getConnection()->executeStatement('UPDATE mcp_access_token SET all_companies = ' . ($all ? 'true' : 'false'));
        $em->clear();

        $this->send('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'claude-ai', 'version' => '0.1.0']]);
        $this->session = $this->client->getResponse()->headers->get('Mcp-Session-Id');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function call(string $tool, array $arguments): string
    {
        $answer = $this->send('tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);
        self::assertFalse($answer['result']['isError'] ?? null, (string) json_encode($answer));

        return $answer['result']['content'][0]['text'];
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function send(string $method, array $params = []): array
    {
        // As between two requests: making a company opens it.
        self::getContainer()->get(CompanySelector::class)->reset();
        $this->client->request('POST', '/_mcp', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->jwt,
            ...(null === $this->session ? [] : ['HTTP_MCP_SESSION_ID' => $this->session]),
        ], content: (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]));

        self::assertResponseIsSuccessful();

        return (array) json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }
}
