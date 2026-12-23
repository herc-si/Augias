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

namespace Augias\DataGridBundle\Tests\Filter;

use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Enum\ClientStatus;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Export\Enum\ExportFormat;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\DataGridBundle\Attributes\AsDataGrid;
use Augias\DataGridBundle\Export\GridExporter;
use Augias\DataGridBundle\Filter\SearchFilter;
use Augias\DataGridBundle\Source\ORMSource;
use Augias\UserBundle\Entity\UserInvitation;
use Augias\UserBundle\Test\Factory\UserFactory;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use function array_map;
use function basename;
use function dirname;
use function glob;
use function sort;

#[CoversClass(SearchFilter::class)]
#[Group('functional')]
final class SearchFilterTest extends KernelTestCase
{
    use DoctrineTestTrait;

    /**
     * Run against PostgreSQL in CI, which refuses a LIKE on anything but text.
     */
    #[DataProvider('grids')]
    public function testEveryGridCanBeSearched(string $grid): void
    {
        // The API token lists are those of the signed-in user.
        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $export = self::getContainer()->get(GridExporter::class)->export(
            $grid,
            ExportFormat::Json,
            ['book' => LedgerBook::Revenue->value],
            '',
            'introuvable',
            [],
        );

        self::assertJsonStringEqualsJsonString('[]', $export);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function grids(): iterable
    {
        foreach (glob(dirname(__DIR__, 3) . '/*/DataGrid/*.php') ?: [] as $file) {
            /** @var class-string $class */
            $class = 'Augias\\' . basename(dirname($file, 2)) . '\\DataGrid\\' . basename($file, '.php');

            foreach (new ReflectionClass($class)->getAttributes(AsDataGrid::class) as $attribute) {
                $name = $attribute->newInstance()->name;

                yield $name => [$name];
            }
        }
    }

    public function testFindsTextWhateverItsCase(): void
    {
        $this->createClients('Burger Queen', 'Tricatel');

        self::assertSame(['Burger Queen'], $this->search('bURGER'));
        self::assertSame([], $this->search('introuvable'));
    }

    public function testFindsTextWhateverItsAccents(): void
    {
        $this->createClients('Client Témoin', 'ÉLECTRICITÉ Garçon', 'Cœur de ville');

        self::assertSame(['Client Témoin'], $this->search('temoin'));
        self::assertSame(['Client Témoin'], $this->search('TÉMOIN'));
        self::assertSame(['ÉLECTRICITÉ Garçon'], $this->search('electricité garcon'));
        self::assertSame(['Cœur de ville'], $this->search('coeur'));
    }

    public function testWildcardsAreCharactersToFind(): void
    {
        $this->createClients('Remise 10% SARL', 'Remise 100 SARL');

        self::assertSame(['Remise 10% SARL'], $this->search('10%'));
        self::assertSame([], $this->search('10_ SARL!'));
    }

    public function testAnEmptySearchLeavesTheListWhole(): void
    {
        $this->createClients('Burger Queen', 'Tricatel');

        self::assertSame(['Burger Queen', 'Tricatel'], $this->search(''));
    }

    public function testAnAssociationIsJoinedOnceAndNotRequired(): void
    {
        $builder = $this->builder(UserInvitation::class);

        new SearchFilter(['email', 'invitedBy.email', 'invitedBy.mobile', 'created'])->filter($builder, 'remi');

        self::assertSame(
            'SELECT d FROM ' . UserInvitation::class . ' d LEFT JOIN d.invitedBy invitedBy'
            . " WHERE SEARCHABLE(d.email) LIKE :q ESCAPE '!' OR SEARCHABLE(invitedBy.email) LIKE :q ESCAPE '!' OR SEARCHABLE(invitedBy.mobile) LIKE :q ESCAPE '!'",
            $builder->getDQL(),
        );
    }

    private function createClients(string ...$names): void
    {
        foreach ($names as $name) {
            ClientFactory::createOne(['company' => $this->company, 'name' => $name, 'website' => 'https://example.org', 'status' => ClientStatus::Active, 'archived' => null]);
        }
    }

    /**
     * @return list<string|null>
     */
    private function search(string $value): array
    {
        $builder = $this->builder(Client::class);

        new SearchFilter(['name', 'website', 'created'])->filter($builder, $value);

        $names = array_map(static fn (Client $client): ?string => $client->getName(), $builder->getQuery()->getResult());
        sort($names);

        return $names;
    }

    /**
     * @param class-string $entity
     */
    private function builder(string $entity): QueryBuilder
    {
        return $this->em->getRepository($entity)->createQueryBuilder(ORMSource::ALIAS);
    }
}
