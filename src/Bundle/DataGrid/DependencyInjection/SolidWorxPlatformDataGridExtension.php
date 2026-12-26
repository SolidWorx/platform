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

namespace SolidWorx\Platform\DataGridBundle\DependencyInjection;

use Override;
use SolidWorx\Platform\DataGridBundle\Column\DoctrineColumnFactory;
use SolidWorx\Platform\DataGridBundle\Config\DataGridConfiguration;
use SolidWorx\Platform\DataGridBundle\DataProvider\KeysetDataProviderFactory;
use SolidWorx\Platform\DataGridBundle\Grid\AbstractDataGrid;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Webmozart\Assert\Assert;

/**
 * @phpstan-import-type DataGridConfig from DataGridConfiguration
 */
final class SolidWorxPlatformDataGridExtension extends Extension implements PrependExtensionInterface
{
    /**
     * @var DataGridConfig|null
     */
    private ?array $config = null;

    /**
     * @param array<string, mixed> $rawSection The raw (unvalidated) `datagrid:` config section.
     */
    public function __construct(
        private readonly array $rawSection = []
    ) {
        Assert::allString(array_keys($rawSection));
    }

    #[Override]
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->getConfig();

        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->import('services.php');

        $container->setParameter('solidworx_platform_datagrid.responsive', $config['responsive']);
        $container->setParameter('solidworx_platform_datagrid.column_control', $config['column_control']);
        $container->setParameter('solidworx_platform_datagrid.security.default_permission', $config['security']['default_permission']);
        $container->setParameter('solidworx_platform_datagrid.export.enabled', $config['export']['enabled']);
        $container->setParameter('solidworx_platform_datagrid.export.formats', $config['export']['formats']);
        $container->setParameter('solidworx_platform_datagrid.bulk.max_selection', $config['bulk']['max_selection']);
        $container->setParameter('solidworx_platform_datagrid.column_chooser', $config['column_chooser']);
        $container->setParameter('solidworx_platform_datagrid.keyboard', $config['keyboard']);
        $container->setParameter('solidworx_platform_datagrid.card_layout', $config['card_layout']);
        $container->setParameter('solidworx_platform_datagrid.density', $config['density']);
        $container->setParameter('solidworx_platform_datagrid.preferences.enabled', $config['preferences']['enabled']);

        // Setter injection, so a grid subclass keeps a zero-argument constructor.
        $container->registerForAutoconfiguration(AbstractDataGrid::class)
            ->addMethodCall('setColumnFactory', [new Reference(DoctrineColumnFactory::class)])
            ->addMethodCall('setKeysetDataProviderFactory', [new Reference(KeysetDataProviderFactory::class)]);
    }

    #[Override]
    public function prepend(ContainerBuilder $container): void
    {
        if ($container->hasExtension('twig')) {
            $container->prependExtensionConfig('twig', [
                'paths' => [
                    __DIR__ . '/../templates' => 'DataGrid',
                ],
            ]);
        }

        if (! $container->hasExtension('data_tables')) {
            return;
        }

        $config = $this->getConfig();

        $container->prependExtensionConfig('data_tables', [
            // Tabler is Bootstrap 5. Set explicitly so the frontend does not
            // fall back to the plain DataTables theme.
            'style_framework' => 'bs5',
            'options' => [
                'pageLength' => $config['page_length'],
                'lengthMenu' => $config['length_menu'],
            ],
            'table_attributes' => [
                'class' => $config['table_class'],
            ],
            // Upstream defaults to its own DataTables-styled modal; use the
            // Bootstrap 5 variant it also ships, so the modal matches Tabler.
            'edit_modal' => [
                'template' => '@PentiminaxDataTables/modal/bs5/edit_modal.html.twig',
                'body_template' => '@PentiminaxDataTables/modal/bs5/_form_body.html.twig',
            ],
        ]);
    }

    /**
     * @return DataGridConfig
     */
    private function getConfig(): array
    {
        if ($this->config === null) {
            /** @var DataGridConfig $config */
            $config = new Processor()->process(
                new DataGridConfiguration()->getTreeBuilder()->buildTree(),
                [$this->rawSection],
            );

            $this->config = $config;
        }

        return $this->config;
    }
}
