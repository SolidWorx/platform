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

namespace SolidWorx\Platform\PlatformBundle\Twig\Components;

use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Controller\Trash\ManageTrash;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableType;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeleteRegistry;
use SolidWorx\Platform\PlatformBundle\SoftDelete\TrashManager;
use SolidWorx\Platform\PlatformBundle\SoftDelete\TrashRow;
use Stringable;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\PropertyAccess\Exception\ExceptionInterface as PropertyAccessException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;
use function array_map;
use function array_values;
use function implode;
use function is_scalar;
use function is_string;

/**
 * The trash: the soft-deleted items of every registered type, who deleted them and when, with the
 * actions to restore an item or delete it for good.
 *
 * Drop it on any page: `<twig:Platform:Trash />`, or `<twig:Platform:Trash type="app_entity_client" />`
 * for one type. It lists the items of the tenant in scope only, shows an action only when the voter
 * attribute of the type allows it for that item, and shows nothing for a type the user may neither
 * restore nor purge.
 */
#[AsTwigComponent(
    name: 'Platform:Trash',
    template: '@Ui/components/Trash.html.twig',
)]
final class Trash
{
    /**
     * The key of the one type to show; every type when empty.
     */
    public ?string $type = null;

    public int $limit = 100;

    public function __construct(
        private readonly SoftDeleteRegistry $registry,
        private readonly TrashManager $trash,
        private readonly Security $security,
        private readonly PropertyAccessorInterface $propertyAccessor,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return list<array{type: SoftDeletableType, key: string, rows: list<TrashRow>}>
     */
    #[ExposeInTemplate]
    public function getGroups(): array
    {
        $groups = [];

        foreach ($this->registry->all() as $key => $type) {
            if (! in_array($this->type, [null, '', $key], strict: true)) {
                continue;
            }

            if (! $this->security->isGranted($type->restoreAttribute) && ! $this->security->isGranted($type->purgeAttribute)) {
                continue;
            }

            $groups[] = [
                'type' => $type,
                'key' => $key,
                'rows' => array_map(fn (SoftDeletableInterface $item): TrashRow => $this->row($type, $item), $this->trash->items($type, $this->limit)),
            ];
        }

        return $groups;
    }

    #[ExposeInTemplate]
    public function getCsrfTokenId(): string
    {
        return ManageTrash::CSRF_TOKEN_ID;
    }

    private function row(SoftDeletableType $type, SoftDeletableInterface $item): TrashRow
    {
        $id = $this->entityManager->getClassMetadata($type->class)->getIdentifierValues($item);

        return new TrashRow(
            $item,
            implode('-', array_map(static fn (mixed $value): string => $value instanceof Stringable || is_scalar($value) ? (string) $value : '', array_values($id))),
            $this->name($type, $item),
            $this->security->isGranted($type->restoreAttribute, $item),
            $this->security->isGranted($type->purgeAttribute, $item),
        );
    }

    private function name(SoftDeletableType $type, SoftDeletableInterface $item): string
    {
        try {
            $value = $this->propertyAccessor->getValue($item, $type->displayProperty);
        } catch (PropertyAccessException) {
            $value = null;
        }

        if (is_string($value) || $value instanceof Stringable) {
            return (string) $value;
        }

        return $item instanceof Stringable ? (string) $item : '';
    }
}
