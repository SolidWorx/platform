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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\DependencyInjection;

use Pentiminax\UX\DataTables\PentiminaxDataTablesBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\DataGridBundle\Column\DoctrineColumnFactory;
use SolidWorx\Platform\DataGridBundle\DataProvider\KeysetDataProviderFactory;
use SolidWorx\Platform\DataGridBundle\DependencyInjection\SolidWorxPlatformDataGridExtension;
use SolidWorx\Platform\DataGridBundle\Grid\AbstractDataGrid;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(SolidWorxPlatformDataGridExtension::class)]
final class SolidWorxPlatformDataGridExtensionTest extends TestCase
{
    public function testDefaultParametersAreSet(): void
    {
        $container = new ContainerBuilder();

        new SolidWorxPlatformDataGridExtension([])->load([], $container);

        $this->assertSame('IS_AUTHENTICATED_FULLY', $container->getParameter('solidworx_platform_datagrid.security.default_permission'));
        $this->assertTrue($container->getParameter('solidworx_platform_datagrid.responsive'));
        $this->assertTrue($container->getParameter('solidworx_platform_datagrid.column_control'));
        $this->assertTrue($container->getParameter('solidworx_platform_datagrid.export.enabled'));
        $this->assertSame(['csv', 'xlsx'], $container->getParameter('solidworx_platform_datagrid.export.formats'));
        $this->assertSame(5000, $container->getParameter('solidworx_platform_datagrid.bulk.max_selection'));
        $this->assertTrue($container->getParameter('solidworx_platform_datagrid.column_chooser'));
        $this->assertTrue($container->getParameter('solidworx_platform_datagrid.keyboard'));
        $this->assertTrue($container->getParameter('solidworx_platform_datagrid.card_layout'));
        $this->assertSame('comfortable', $container->getParameter('solidworx_platform_datagrid.density'));
        $this->assertFalse($container->getParameter('solidworx_platform_datagrid.preferences.enabled'));
    }

    public function testRawSectionOverridesDefaults(): void
    {
        $container = new ContainerBuilder();

        new SolidWorxPlatformDataGridExtension([
            'responsive' => false,
        ])->load([], $container);

        $this->assertFalse($container->getParameter('solidworx_platform_datagrid.responsive'));
    }

    public function testDataTablesDefaultsArePrepended(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new DataTablesStubExtension());

        new SolidWorxPlatformDataGridExtension([
            'page_length' => 50,
            'length_menu' => [50, 100],
            'table_class' => 'table',
        ])->prepend($container);

        $config = $container->getExtensionConfig('data_tables');

        $this->assertSame([
            'style_framework' => 'bs5',
            'options' => [
                'pageLength' => 50,
                'lengthMenu' => [50, 100],
            ],
            'table_attributes' => [
                'class' => 'table',
            ],
            'edit_modal' => [
                'template' => '@PentiminaxDataTables/modal/bs5/edit_modal.html.twig',
                'body_template' => '@PentiminaxDataTables/modal/bs5/_form_body.html.twig',
            ],
        ], $config[0]);
    }

    public function testPrependIsSkippedWhenTheDataTablesExtensionIsAbsent(): void
    {
        $container = new ContainerBuilder();

        new SolidWorxPlatformDataGridExtension([])->prepend($container);

        $this->assertSame([], $container->getExtensionConfig('data_tables'));
    }

    public function testAbstractDataGridIsAutoconfiguredWithTheColumnFactory(): void
    {
        $container = new ContainerBuilder();

        new SolidWorxPlatformDataGridExtension([])->load([], $container);

        $instanceOf = $container->getAutoconfiguredInstanceof();

        $this->assertArrayHasKey(AbstractDataGrid::class, $instanceOf);

        $definition = $instanceOf[AbstractDataGrid::class];
        $this->assertInstanceOf(ChildDefinition::class, $definition);

        $calls = [];

        foreach ($definition->getMethodCalls() as $call) {
            $this->assertIsArray($call);
            [$method, $arguments] = $call;
            $this->assertIsString($method);
            $this->assertIsArray($arguments);
            $this->assertCount(1, $arguments);
            $this->assertInstanceOf(Reference::class, $arguments[0]);
            $calls[$method] = (string) $arguments[0];
        }

        $this->assertSame([
            'setColumnFactory' => DoctrineColumnFactory::class,
            'setKeysetDataProviderFactory' => KeysetDataProviderFactory::class,
        ], $calls);
    }

    /**
     * Pins the stub's alias to the real bundle's, rather than to a literal, so a future
     * upstream rename cannot make this whole test class pass while asserting nothing.
     */
    public function testStubExtensionAliasMatchesTheRealDataTablesBundle(): void
    {
        $extension = new PentiminaxDataTablesBundle()->getContainerExtension();

        $this->assertInstanceOf(ExtensionInterface::class, $extension);
        $this->assertSame($extension->getAlias(), new DataTablesStubExtension()->getAlias());
    }
}

final class DataTablesStubExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
    }

    public function getAlias(): string
    {
        return 'data_tables';
    }
}
