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

namespace Augias\DataGridBundle\Tests\Export;

use Augias\DataGridBundle\Export\GridRowExtractor;
use Augias\DataGridBundle\GridBuilder\Column\StringColumn;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery as M;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Uid\Ulid;

#[CoversClass(GridRowExtractor::class)]
final class GridRowExtractorTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function testRowPrependsEntityIdAsBase58(): void
    {
        $ulid = new Ulid();
        $entity = new class($ulid) {
            public function __construct(
                public Ulid $id
            ) {
            }

            public function getName(): string
            {
                return 'Acme';
            }
        };

        $row = $this->makeExtractor($entity, [])->extract(
            [StringColumn::new('name')],
            $entity,
        );

        self::assertSame(['id', 'name'], array_keys($row));
        self::assertSame($ulid->toBase58(), $row['id']);
        self::assertSame('Acme', $row['name']);
    }

    public function testEntityIdIsPresentEvenWhenGridHasNoIdColumn(): void
    {
        $ulid = new Ulid();
        $entity = new class($ulid) {
            public function __construct(
                public Ulid $id
            ) {
            }
        };

        $row = $this->makeExtractor($entity, [])->extract([], $entity);

        self::assertArrayHasKey('id', $row);
        self::assertSame($ulid->toBase58(), $row['id']);
    }

    /**
     * A grid hands some labels over to be translated (a type, a status): the
     * export translates them instead of leaving the column empty.
     */
    public function testATranslatableLabelIsTranslated(): void
    {
        $entity = new class(new Ulid()) {
            public function __construct(
                public Ulid $id
            ) {
            }

            public function getType(): string
            {
                return 'service';
            }
        };

        $row = $this->makeExtractor($entity, [])->extract(
            [StringColumn::new('type')->formatValue(static fn (string $value): TranslatableMessage => new TranslatableMessage('catalog.type.' . $value))],
            $entity,
        );

        self::assertSame('Prestation', $row['type']);
    }

    /**
     * @param list<string> $associations
     */
    private function makeExtractor(object $entity, array $associations): GridRowExtractor
    {
        $metadata = M::mock(ClassMetadata::class);
        $metadata->shouldReceive('getIdentifierValues')
            ->with($entity)
            ->andReturn(['id' => $entity->id]);
        $metadata->shouldReceive('hasAssociation')
            ->andReturnUsing(static fn (string $name): bool => in_array($name, $associations, true));

        $manager = M::mock(ObjectManager::class);
        $manager->shouldReceive('getClassMetadata')
            ->with($entity::class)
            ->andReturn($metadata);

        $registry = M::mock(ManagerRegistry::class);
        $registry->shouldReceive('getManagerForClass')
            ->with($entity::class)
            ->andReturn($manager);

        $translator = new Translator('fr');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['catalog.type.service' => 'Prestation'], 'fr');

        return new GridRowExtractor(
            PropertyAccess::createPropertyAccessor(),
            $registry,
            $translator,
        );
    }
}
