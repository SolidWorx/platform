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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Grid;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use LogicException;
use Override;
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Column\AbstractColumn;
use Pentiminax\UX\DataTables\Column\TextColumn;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\DataGridBundle\Column\DoctrineColumnFactory;
use SolidWorx\Platform\DataGridBundle\Grid\AbstractDataGrid;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Entity\Client;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\ClientDataGrid;
use function array_map;
use function iterator_to_array;

/**
 * `DoctrineColumnFactory` is final, so this builds a real one over an
 * in-memory SQLite entity manager and asserts against the columns it really
 * produces for the `Client` fixture.
 */
#[CoversClass(className: AbstractDataGrid::class)]
final class AbstractDataGridTest extends TestCase
{
    private DoctrineColumnFactory $columnFactory;

    #[Override]
    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/../Fixtures/Entity'], isDevMode: true);
        $config->enableNativeLazyObjects(nativeLazyObjects: true);

        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ], $config);

        $this->columnFactory = new DoctrineColumnFactory(new EntityManager($connection, $config));
    }

    public function testColumnsFallBackToDoctrineDetection(): void
    {
        $grid = new ClientDataGrid();
        $grid->setColumnFactory($this->columnFactory);

        $names = $this->columnNames($grid);

        $this->assertContains('companyName', $names);
    }

    public function testDeclaredColumnsWinOverDoctrineDetection(): void
    {
        $grid = new #[AsDataTable(dataClass: Client::class)] class() extends AbstractDataGrid {
            #[Override]
            public function configureColumns(): iterable
            {
                return [TextColumn::new('companyName')];
            }
        };
        $grid->setColumnFactory($this->columnFactory);

        $this->assertSame(['companyName'], $this->columnNames($grid));
    }

    public function testAGridWithoutAnEntityHasNoColumns(): void
    {
        $grid = new class() extends AbstractDataGrid {
        };

        $this->assertSame([], $this->columnNames($grid));
    }

    public function testAMissingColumnFactoryIsReported(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('setColumnFactory()');

        iterator_to_array(new ClientDataGrid()->configureColumns());
    }

    /**
     * @return list<string>
     */
    private function columnNames(AbstractDataGrid $grid): array
    {
        return array_map(
            static fn (AbstractColumn $column): string => $column->getName(),
            iterator_to_array($grid->configureColumns(), preserve_keys: false),
        );
    }
}
