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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\DependencyInjection\CompilerPass;

use Carbon\Doctrine\DateTimeImmutableType as CarbonDateTimeImmutableType;
use Carbon\Doctrine\DateTimeType as CarbonDateTimeType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\UTCDateTypePass;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\UTCDateTimeType;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(UTCDateTypePass::class)]
final class UTCDateTypePassTest extends TestCase
{
    public function testReplacesTheApplicationsMappingOfTheImmutableDateTypes(): void
    {
        $container = $this->container(true, [
            'datetime_immutable' => [
                'class' => CarbonDateTimeImmutableType::class,
            ],
            'datetime' => [
                'class' => CarbonDateTimeType::class,
            ],
        ]);

        new UTCDateTypePass()->process($container);

        self::assertSame([
            'datetime_immutable' => [
                'class' => UTCDateTimeType::class,
            ],
            'datetime' => [
                'class' => CarbonDateTimeType::class,
            ],
            'datetimetz_immutable' => [
                'class' => UTCDateTimeType::class,
            ],
        ], $container->getParameter('doctrine.dbal.connection_factory.types'));
    }

    public function testLeavesTheMappingAloneWhenTheUtcTypeIsOff(): void
    {
        $types = [
            'datetime_immutable' => [
                'class' => CarbonDateTimeImmutableType::class,
            ],
        ];
        $container = $this->container(false, $types);

        new UTCDateTypePass()->process($container);

        self::assertSame($types, $container->getParameter('doctrine.dbal.connection_factory.types'));
    }

    public function testDoesNothingWithoutDoctrineBundle(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('solidworx_platform.doctrine.types.enable_utc_date', true);

        new UTCDateTypePass()->process($container);

        self::assertFalse($container->hasParameter('doctrine.dbal.connection_factory.types'));
    }

    /**
     * @param array<string, array{class: string}> $types
     */
    private function container(bool $enabled, array $types): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('solidworx_platform.doctrine.types.enable_utc_date', $enabled);
        $container->setParameter('doctrine.dbal.connection_factory.types', $types);

        return $container;
    }
}
