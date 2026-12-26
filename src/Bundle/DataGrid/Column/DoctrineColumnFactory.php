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

namespace SolidWorx\Platform\DataGridBundle\Column;

use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Pentiminax\UX\DataTables\Column\AbstractColumn;
use Pentiminax\UX\DataTables\Column\BooleanColumn;
use Pentiminax\UX\DataTables\Column\DateColumn;
use Pentiminax\UX\DataTables\Column\MoneyColumn;
use Pentiminax\UX\DataTables\Column\NumberColumn;
use Pentiminax\UX\DataTables\Column\PropertyNameHumanizer;
use Pentiminax\UX\DataTables\Column\TextColumn;
use ReflectionNamedType;
use Stringable;
use function preg_match;
use function ucfirst;

/**
 * Builds a column list from Doctrine mapping metadata.
 *
 * Upstream auto-detects columns only from #[DataTableColumn] attributes or
 * from API Platform metadata, so a plain Doctrine entity would otherwise render
 * no columns at all.
 *
 * Fields whose name says they hold a secret get no column: every column's value is sent to the
 * browser and exported. A grid that needs one declares it in configureColumns().
 */
final readonly class DoctrineColumnFactory
{
    private const string SECRET_FIELD = '/password|passphrase|passcode|secret|token|credential|(api|private)_?key|(backup|recovery|auth)_?code/i';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param class-string $entityClass
     *
     * @return list<AbstractColumn>
     */
    public function createForEntity(string $entityClass): array
    {
        $metadata = $this->entityManager->getClassMetadata($entityClass);
        $humanizer = new PropertyNameHumanizer();

        $columns = [];

        foreach ($metadata->getFieldNames() as $fieldName) {
            if (preg_match(self::SECRET_FIELD, $fieldName) === 1) {
                continue;
            }

            if (! $this->isReadable($metadata, $fieldName)) {
                continue;
            }

            $column = $this->createFieldColumn($metadata, $fieldName, $humanizer->humanize($fieldName));

            if ($metadata->isIdentifier($fieldName)) {
                // An identifier is useful to display and to order by, but a
                // free-text search across it produces no meaningful matches.
                $column->searchable(searchable: false);
            }

            $columns[] = $column;
        }

        foreach ($metadata->getAssociationNames() as $associationName) {
            if (! $metadata->isSingleValuedAssociation($associationName)) {
                // A collection cannot be ordered or searched in one statement.
                continue;
            }

            if (! $this->isReadable($metadata, $associationName)) {
                continue;
            }

            $targetClass = $metadata->getAssociationTargetClass($associationName);

            if (! is_a($targetClass, Stringable::class, allow_string: true)) {
                continue;
            }

            $columns[] = TextColumn::new($associationName, $humanizer->humanize($associationName));
        }

        return $columns;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function createFieldColumn(ClassMetadata $metadata, string $fieldName, string $title): AbstractColumn
    {
        return match ($metadata->getTypeOfField($fieldName)) {
            Types::BOOLEAN => BooleanColumn::new($fieldName, $title),
            Types::INTEGER, Types::SMALLINT, Types::BIGINT, Types::FLOAT => NumberColumn::new($fieldName, $title),
            // Upstream assumes an integer number of cents; a decimal holds whole units.
            Types::DECIMAL => MoneyColumn::new($fieldName, $title)->storedAsCents(storedAsCents: false),
            default => $this->holdsADate($metadata, $fieldName)
                ? DateColumn::new($fieldName, $title)
                : TextColumn::new($fieldName, $title),
        };
    }

    /**
     * Reads the property's PHP type rather than the Doctrine type name, so every date and time
     * mapping is a date column: DBAL's own, mutable or immutable, and application types such as
     * the platform's UTC date type.
     *
     * @param ClassMetadata<object> $metadata
     */
    private function holdsADate(ClassMetadata $metadata, string $fieldName): bool
    {
        $reflection = $metadata->getReflectionClass();

        if (! $reflection->hasProperty($fieldName)) {
            return false;
        }

        $type = $reflection->getProperty($fieldName)->getType();

        return $type instanceof ReflectionNamedType
            && ! $type->isBuiltin()
            && is_a($type->getName(), DateTimeInterface::class, allow_string: true);
    }

    /**
     * The default row mapper reads values through the property accessor, so a
     * field with no public reader would map to null on every row.
     *
     * @param ClassMetadata<object> $metadata
     */
    private function isReadable(ClassMetadata $metadata, string $property): bool
    {
        $reflection = $metadata->getReflectionClass();

        foreach (['get' . ucfirst($property), 'is' . ucfirst($property), 'has' . ucfirst($property), $property] as $method) {
            if ($reflection->hasMethod($method) && $reflection->getMethod($method)->isPublic()) {
                return true;
            }
        }

        return $reflection->hasProperty($property) && $reflection->getProperty($property)->isPublic();
    }
}
