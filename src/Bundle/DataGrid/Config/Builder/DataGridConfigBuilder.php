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

namespace SolidWorx\Platform\DataGridBundle\Config\Builder;

use Webmozart\Assert\Assert;

/**
 * PHP fluent builder for the `datagrid:` configuration section.
 *
 * Usage:
 *
 *     use SolidWorx\Platform\DataGridBundle\Config\Builder\DataGridConfigBuilder;
 *
 *     return DataGridConfigBuilder::create()
 *         ->enabled()
 *         ->pageLength(50)
 *         ->defaultPermission('ROLE_ADMIN')
 *         ->build();
 */
final class DataGridConfigBuilder
{
    private ?bool $enabled = null;

    private ?int $pageLength = null;

    /**
     * @var list<int>|null
     */
    private ?array $lengthMenu = null;

    private ?string $tableClass = null;

    private ?string $defaultPermission = null;

    /**
     * @var list<'csv'|'xlsx'>|null
     */
    private ?array $exportFormats = null;

    private ?int $maxBulkSelection = null;

    private ?bool $preferences = null;

    private ?string $density = null;

    private function __construct()
    {
    }

    public static function create(): self
    {
        return new self();
    }

    public function enabled(bool $enabled = true): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function pageLength(int $pageLength): self
    {
        Assert::greaterThan($pageLength, 0);

        $this->pageLength = $pageLength;

        return $this;
    }

    /**
     * @param list<int> $lengthMenu
     */
    public function lengthMenu(array $lengthMenu): self
    {
        Assert::allGreaterThan($lengthMenu, 0);

        $this->lengthMenu = $lengthMenu;

        return $this;
    }

    public function tableClass(string $tableClass): self
    {
        Assert::stringNotEmpty($tableClass);

        $this->tableClass = $tableClass;

        return $this;
    }

    public function defaultPermission(string $attribute): self
    {
        Assert::stringNotEmpty($attribute);

        $this->defaultPermission = $attribute;

        return $this;
    }

    /**
     * @param list<'csv'|'xlsx'> $formats
     */
    public function exportFormats(array $formats): self
    {
        Assert::allInArray($formats, ['csv', 'xlsx']);

        $this->exportFormats = $formats;

        return $this;
    }

    /**
     * The most rows one bulk action may change; a larger selection is refused.
     */
    public function maxBulkSelection(int $rows): self
    {
        Assert::greaterThan($rows, 0);

        $this->maxBulkSelection = $rows;

        return $this;
    }

    /**
     * Save each user's column visibility and row density per grid.
     */
    public function preferences(bool $enabled = true): self
    {
        $this->preferences = $enabled;

        return $this;
    }

    /**
     * @param 'comfortable'|'compact' $density the row density a grid starts with
     */
    public function density(string $density): self
    {
        Assert::inArray($density, ['comfortable', 'compact']);

        $this->density = $density;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $config = [];

        if ($this->enabled !== null) {
            $config['enabled'] = $this->enabled;
        }

        if ($this->pageLength !== null) {
            $config['page_length'] = $this->pageLength;
        }

        if ($this->lengthMenu !== null) {
            $config['length_menu'] = $this->lengthMenu;
        }

        if ($this->tableClass !== null) {
            $config['table_class'] = $this->tableClass;
        }

        if ($this->defaultPermission !== null) {
            $config['security'] = [
                'default_permission' => $this->defaultPermission,
            ];
        }

        if ($this->exportFormats !== null) {
            $config['export'] = [
                'formats' => $this->exportFormats,
            ];
        }

        if ($this->preferences !== null) {
            $config['preferences'] = [
                'enabled' => $this->preferences,
            ];
        }

        if ($this->density !== null) {
            $config['density'] = $this->density;
        }

        if ($this->maxBulkSelection !== null) {
            $config['bulk'] = [
                'max_selection' => $this->maxBulkSelection,
            ];
        }

        return $config;
    }
}
