<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\CoreBundle\Tests\Action;

use Augias\ClientBundle\Repository\ClientRepository;
use Augias\CoreBundle\Action\SearchSuggestions;
use Augias\CoreBundle\Company\CompanySelector;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Ulid;

final class SearchSuggestionsTest extends TestCase
{
    private CompanySelector $companySelector;

    protected function setUp(): void
    {
        $this->companySelector = new CompanySelector($this->createStub(ManagerRegistry::class));
    }

    private function setCompany(): void
    {
        $prop = new ReflectionProperty(CompanySelector::class, 'companyId');
        $prop->setValue($this->companySelector, new Ulid());
    }

    private function makeAction(ClientRepository $repository): SearchSuggestions
    {
        return new SearchSuggestions($repository, $this->companySelector);
    }

    public function testReturnsEmptyWhenNoCompanyIsSet(): void
    {
        $repository = $this->createMock(ClientRepository::class);
        $repository->expects(self::never())->method('createQueryBuilder');

        $action = $this->makeAction($repository);
        $response = $action(new Request(['qualifier' => 'client', 'q' => 'acme']));

        self::assertSame('[]', $response->getContent());
    }

    public function testReturnsEmptyForUnknownQualifier(): void
    {
        $this->setCompany();

        $repository = $this->createMock(ClientRepository::class);
        $repository->expects(self::never())->method('createQueryBuilder');

        $action = $this->makeAction($repository);
        $response = $action(new Request(['qualifier' => 'unknown', 'q' => 'test']));

        self::assertSame('[]', $response->getContent());
    }

    public function testReturnsEmptyForMissingQualifier(): void
    {
        $this->setCompany();

        $repository = $this->createMock(ClientRepository::class);
        $repository->expects(self::never())->method('createQueryBuilder');

        $action = $this->makeAction($repository);
        $response = $action(new Request(['q' => 'test']));

        self::assertSame('[]', $response->getContent());
    }

    public function testClientQualifierQueriesRepository(): void
    {
        $this->setCompany();
        $names = ['Acme Corp', 'Acme Ltd'];

        $query = $this->createStub(Query::class);
        $query->method('getSingleColumnResult')->willReturn($names);

        $qb = $this->createStub(QueryBuilder::class);
        $qb->method('select')->willReturnSelf();
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('where')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('setMaxResults')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $repository = $this->createMock(ClientRepository::class);
        $repository->expects(self::once())
            ->method('createQueryBuilder')
            ->with('c')
            ->willReturn($qb);

        $action = $this->makeAction($repository);
        $response = $action(new Request(['qualifier' => 'client', 'q' => 'acme']));

        $data = json_decode((string) $response->getContent(), true);

        self::assertSame($names, $data);
    }

    public function testClientQualifierWithEmptyPartialReturnsAllMatches(): void
    {
        $this->setCompany();
        $names = ['Alpha Corp', 'Beta Inc'];

        $query = $this->createStub(Query::class);
        $query->method('getSingleColumnResult')->willReturn($names);

        $qb = $this->createStub(QueryBuilder::class);
        $qb->method('select')->willReturnSelf();
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('where')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('setMaxResults')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $repository = $this->createStub(ClientRepository::class);
        $repository->method('createQueryBuilder')->willReturn($qb);

        $action = $this->makeAction($repository);
        $response = $action(new Request(['qualifier' => 'client', 'q' => '']));

        $data = json_decode((string) $response->getContent(), true);

        self::assertSame($names, $data);
    }

    public function testResponseContentTypeIsJson(): void
    {
        $action = $this->makeAction($this->createStub(ClientRepository::class));
        $response = $action(new Request(['qualifier' => 'client', 'q' => '']));

        self::assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function testStatusQualifierReturnsEmpty(): void
    {
        $this->setCompany();

        $repository = $this->createMock(ClientRepository::class);
        $repository->expects(self::never())->method('createQueryBuilder');

        $action = $this->makeAction($repository);
        $response = $action(new Request(['qualifier' => 'status', 'q' => 'paid']));

        self::assertSame('[]', $response->getContent());
    }

    public function testRepositoryIsQueriedWithPartialAsLikePattern(): void
    {
        $this->setCompany();

        $query = $this->createStub(Query::class);
        $query->method('getSingleColumnResult')->willReturn([]);

        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('select')->willReturnSelf();
        $qb->method('andWhere')->willReturnSelf();
        $qb->expects(self::once())
            ->method('where')
            ->with("SEARCHABLE(c.name) LIKE :partial ESCAPE '!'")
            ->willReturnSelf();
        $qb->method('setMaxResults')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        // Without its accents or capitals, and wrapped in % wildcards
        $qb->expects(self::once())
            ->method('setParameter')
            ->with('partial', '%temoin%')
            ->willReturnSelf();

        $repository = $this->createStub(ClientRepository::class);
        $repository->method('createQueryBuilder')->willReturn($qb);

        $action = $this->makeAction($repository);
        $action(new Request(['qualifier' => 'client', 'q' => 'Témoin']));
    }

    public function testRepositoryIsLimitedToTenResults(): void
    {
        $this->setCompany();

        $query = $this->createStub(Query::class);
        $query->method('getSingleColumnResult')->willReturn([]);

        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('select')->willReturnSelf();
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('where')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $qb->expects(self::once())
            ->method('setMaxResults')
            ->with(10)
            ->willReturnSelf();

        $repository = $this->createStub(ClientRepository::class);
        $repository->method('createQueryBuilder')->willReturn($qb);

        $action = $this->makeAction($repository);
        $action(new Request(['qualifier' => 'client', 'q' => '']));
    }
}
