<?php

declare(strict_types=1);

/*
 * This file is part of SolidWorx Platform project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\SoftDelete;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Attributes\Trashable;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableType;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeleteRegistry;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\SoftDeletableItem;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity\UnlistedSoftDeletableItem;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\NotSoftDeletableTrashable;

#[CoversClass(SoftDeleteRegistry::class)]
#[CoversClass(SoftDeletableType::class)]
#[CoversClass(Trashable::class)]
final class SoftDeleteRegistryTest extends TestCase
{
    public function testTheTrashableAttributeRegistersAType(): void
    {
        $registry = $this->registry([SoftDeletableItem::class]);

        $type = $registry->get('solidworx_platform_tests_bundle_platformbundle_fixtures_entity_softdeletableitem');

        $this->assertInstanceOf(SoftDeletableType::class, $type);
        $this->assertSame(SoftDeletableItem::class, $type->class);
        $this->assertSame('Items', $type->label);
        $this->assertSame('tabler:box', $type->icon);
        $this->assertSame('name', $type->displayProperty);
        $this->assertSame(10, $type->retentionDays);
        $this->assertSame(10, $registry->retentionDays($type));
    }

    public function testAnEntityWithoutTheAttributeIsNotListed(): void
    {
        $registry = $this->registry([UnlistedSoftDeletableItem::class, SoftDeletableItem::class]);

        $this->assertCount(1, $registry->all());
    }

    public function testATypeWithoutRetentionUsesTheDefault(): void
    {
        $type = new SoftDeletableType(SoftDeletableItem::class, 'Items');

        $this->assertSame(45, $this->registry([], 45)->retentionDays($type));
    }

    public function testTheAttributeOnAClassThatIsNotSoftDeletableThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('does not implement');

        $this->registry([NotSoftDeletableTrashable::class])->all();
    }

    public function testTheTypesAreReadOnce(): void
    {
        $factory = self::createMock(ClassMetadataFactory::class);
        $factory->expects($this->once())->method('getAllMetadata')->willReturn([new ClassMetadata(SoftDeletableItem::class)]);
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getMetadataFactory')->willReturn($factory);

        $registry = new SoftDeleteRegistry($entityManager, 30);
        $registry->all();
        $registry->all();
    }

    /**
     * @param list<class-string> $classes
     */
    private function registry(array $classes, int $defaultRetentionDays = 30): SoftDeleteRegistry
    {
        $factory = self::createStub(ClassMetadataFactory::class);
        $factory->method('getAllMetadata')->willReturn(array_map(static fn (string $class): ClassMetadata => new ClassMetadata($class), $classes));
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getMetadataFactory')->willReturn($factory);

        return new SoftDeleteRegistry($entityManager, $defaultRetentionDays);
    }
}
