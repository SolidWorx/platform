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

namespace SolidWorx\Platform\PlatformBundle\SoftDelete;

use InvalidArgumentException;
use SolidWorx\Platform\PlatformBundle\Attributes\Trashable;
use SolidWorx\Platform\PlatformBundle\SoftDelete\Permission\TrashPermission;
use function is_a;
use function preg_replace;
use function sprintf;
use function strtolower;
use function trim;

/**
 * A soft-deletable entity class the trash lists.
 *
 * Built from the {@see Trashable} attribute on the entity by the {@see SoftDeleteRegistry}.
 */
final readonly class SoftDeletableType
{
    /**
     * @param class-string<SoftDeletableInterface> $class
     * @param string $label what the trash calls the type, translated by the application (`Clients`)
     * @param string $icon a `ux_icon()` name
     * @param string $displayProperty the property shown as the name of an item; the id when it has none
     * @param string $restoreAttribute the voter attribute asked before an item is restored
     * @param string $purgeAttribute the voter attribute asked before an item is deleted for good
     * @param int|null $retentionDays days in the trash before `platform:trash:purge` deletes it; null uses the platform default
     */
    public function __construct(
        public string $class,
        public string $label,
        public string $icon = 'tabler:trash',
        public string $displayProperty = 'name',
        public string $restoreAttribute = TrashPermission::RESTORE,
        public string $purgeAttribute = TrashPermission::PURGE,
        public ?int $retentionDays = null,
    ) {
        if (! is_a($class, SoftDeletableInterface::class, allow_string: true)) {
            throw new InvalidArgumentException(sprintf('"%s" cannot be listed in the trash: it does not implement %s.', $class, SoftDeletableInterface::class));
        }
    }

    /**
     * A short identifier that is safe in a URL: the class name in lower case with `_` for the separators.
     */
    public function key(): string
    {
        return trim(strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '_', $this->class)), '_');
    }
}
