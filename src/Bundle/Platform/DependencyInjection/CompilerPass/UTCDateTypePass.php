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

namespace SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass;

use Doctrine\DBAL\Types\Types;
use Override;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\UTCDateTimeType;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use function is_array;

/**
 * Makes the platform's UTC date type win over the application's `doctrine.dbal.types` mapping.
 *
 * The bundle overrides the types at boot, but DoctrineBundle's connection factory registers the
 * configured types later, when it creates the first connection. A mapping such as
 * `datetime_immutable: Carbon\Doctrine\DateTimeImmutableType` would then replace the UTC type, and
 * dates would be read back in PHP's default timezone.
 *
 * Rewriting the parameter here, before DoctrineBundle's RegisterDbalTypePass (priority -10) reads
 * it, puts the UTC type in every place the bundle registers types: the global registry and the
 * type provider of each connection. To hydrate Carbon, set `platform.doctrine.types.utc_date_class`.
 */
final class UTCDateTypePass implements CompilerPassInterface
{
    public const array TYPES = [Types::DATETIME_IMMUTABLE, Types::DATETIMETZ_IMMUTABLE];

    private const string TYPES_PARAMETER = 'doctrine.dbal.connection_factory.types';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (! $container->hasParameter(self::TYPES_PARAMETER)) {
            return;
        }

        if (! $container->hasParameter('solidworx_platform.doctrine.types.enable_utc_date')
            || $container->getParameter('solidworx_platform.doctrine.types.enable_utc_date') !== true) {
            return;
        }

        $types = $container->getParameter(self::TYPES_PARAMETER);
        if (! is_array($types)) {
            return;
        }

        foreach (self::TYPES as $name) {
            $types[$name] = [
                'class' => UTCDateTimeType::class,
            ];
        }

        $container->setParameter(self::TYPES_PARAMETER, $types);
    }
}
