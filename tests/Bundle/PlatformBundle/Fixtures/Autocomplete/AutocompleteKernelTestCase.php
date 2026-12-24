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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Autocomplete;

use const JSON_THROW_ON_ERROR;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use function http_build_query;
use function is_array;
use function json_decode;
use function sys_get_temp_dir;

/**
 * Boots {@see AutocompleteTestKernel} on a fresh database holding two categories and their items:
 *
 *  - Alpha (1): Apple (1, A-1, #206bc4) and Avocado (2, A-2, green)
 *  - Beta (2): Banana (3, B-1, yellow) and Blueberry (4, B-2, an invalid colour)
 */
abstract class AutocompleteKernelTestCase extends TestCase
{
    private ?AutocompleteTestKernel $kernel = null;

    public static function setUpBeforeClass(): void
    {
        // The container is compiled once per run, from the current sources.
        new Filesystem()->remove(sys_get_temp_dir() . '/solidworx_autocomplete_test');
    }

    #[Override]
    protected function setUp(): void
    {
        $this->kernel = new AutocompleteTestKernel();
        $this->kernel->boot();

        $entityManager = $this->entityManager();
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $alpha = new Category(1, 'Alpha');
        $beta = new Category(2, 'Beta');

        foreach ([
            $alpha,
            $beta,
            new Item(1, 'Apple', $alpha, 'A-1', '#206bc4'),
            new Item(2, 'Avocado', $alpha, 'A-2', 'green'),
            new Item(3, 'Banana', $beta, 'B-1', 'yellow'),
            new Item(4, 'Blueberry', $beta, 'B-2', 'red; background: url(x)'),
        ] as $entity) {
            $entityManager->persist($entity);
        }

        $entityManager->flush();
        $entityManager->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    protected function formFactory(): FormFactoryInterface
    {
        $formFactory = $this->kernel()->getContainer()->get(AutocompleteTestKernel::FORM_FACTORY);
        $this->assertInstanceOf(FormFactoryInterface::class, $formFactory);

        return $formFactory;
    }

    protected function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->kernel()->getContainer()->get(AutocompleteTestKernel::ENTITY_MANAGER);
        $this->assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    protected function sections(): ItemSections
    {
        $sections = $this->kernel()->getContainer()->get(ItemSections::class);
        $this->assertInstanceOf(ItemSections::class, $sections);

        return $sections;
    }

    protected function item(int $id): Item
    {
        $item = $this->entityManager()->find(Item::class, $id);
        $this->assertInstanceOf(Item::class, $item);

        return $item;
    }

    /**
     * Calls the autocomplete endpoint of a field, as tom-select does.
     *
     * @param array<string, string> $query
     *
     * @return array<mixed>
     */
    protected function fetchResults(string $alias, array $query = []): array
    {
        $response = $this->kernel()->handle(Request::create('/autocomplete/' . $alias . '?' . http_build_query($query + [
            'query' => '',
        ])));

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode(), (string) $response->getContent());

        $json = json_decode((string) $response->getContent(), associative: true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);
        $this->assertIsArray($json['results'] ?? null);

        return $json['results'];
    }

    /**
     * The options of the results, whether they are grouped or not.
     *
     * @param array<mixed> $results
     *
     * @return list<array<mixed>>
     */
    protected static function optionsOf(array $results): array
    {
        $options = [];

        foreach (is_array($results['options'] ?? null) ? $results['options'] : $results as $option) {
            self::assertIsArray($option);
            $options[] = $option;
        }

        return $options;
    }

    private function kernel(): AutocompleteTestKernel
    {
        $this->assertInstanceOf(AutocompleteTestKernel::class, $this->kernel);

        return $this->kernel;
    }
}
