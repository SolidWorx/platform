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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Money\Doctrine;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Money\PricedItem;
use function getenv;
use function is_string;

/**
 * Uses an in-memory SQLite database, or the database in `PLATFORM_TEST_DATABASE_URL` (for example
 * `mysql://root@127.0.0.1/platform_test` or `postgresql://postgres@127.0.0.1/platform_test`).
 */
#[CoversClass(Money::class)]
final class MoneyEmbeddableTest extends TestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/../../../../../src/Bundle/Platform/Money', __DIR__ . '/../../Fixtures/Money'], true);
        $config->enableNativeLazyObjects(true);

        $url = getenv('PLATFORM_TEST_DATABASE_URL');
        $params = is_string($url) && $url !== '' ? new DsnParser([
            'mysql' => 'pdo_mysql',
            'postgresql' => 'pdo_pgsql',
        ])->parse($url) : [
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ];

        $this->em = new EntityManager(DriverManager::getConnection($params, $config), $config);

        $schemaTool = new SchemaTool($this->em);
        $classes = [$this->em->getClassMetadata(PricedItem::class)];
        $schemaTool->dropSchema($classes);
        $schemaTool->createSchema($classes);
    }

    public function testMoneyRoundTripsThroughTheDatabase(): void
    {
        $item = new PricedItem(Money::ofMinor(123456, 'ZAR'), Money::ofMinor(1234, 'KWD'));
        $this->em->persist($item);
        $this->em->flush();
        $id = $item->id;
        $this->em->clear();

        $loaded = $this->em->find(PricedItem::class, $id);

        self::assertInstanceOf(PricedItem::class, $loaded);
        self::assertTrue($loaded->price->equals(Money::ofMinor(123456, 'ZAR')));
        self::assertTrue($loaded->deposit->equals(Money::ofMinor(1234, 'KWD')));
        self::assertSame('1234.56', $loaded->price->getAmount());
    }

    public function testExtremeAmountsSurvive(): void
    {
        $item = new PricedItem(Money::ofMinor(PHP_INT_MAX, 'JPY'), Money::ofMinor(PHP_INT_MIN, 'JPY'));
        $this->em->persist($item);
        $this->em->flush();
        $id = $item->id;
        $this->em->clear();

        $loaded = $this->em->find(PricedItem::class, $id);

        self::assertInstanceOf(PricedItem::class, $loaded);
        self::assertSame(PHP_INT_MAX, $loaded->price->getAmountMinor());
        self::assertSame(PHP_INT_MIN, $loaded->deposit->getAmountMinor());
    }

    public function testColumnsAreABigintAndAFixedWidthCurrency(): void
    {
        $metadata = $this->em->getClassMetadata(PricedItem::class);

        self::assertSame('bigint', $metadata->getFieldMapping('price.amountMinor')->type);
        self::assertSame('price_amount_minor', $metadata->getColumnName('price.amountMinor'));
        self::assertSame('price_currency', $metadata->getColumnName('price.currency'));

        $currency = $this->em->getConnection()->createSchemaManager()->introspectTableByUnquotedName('priced_item')->getColumn('price_currency');

        self::assertSame(3, $currency->getLength());
        self::assertTrue($currency->getFixed());
    }

    public function testStoredValuesAreIntegersAndCodes(): void
    {
        $this->em->persist(new PricedItem(Money::ofMinor(1050, 'ZAR'), Money::zero('ZAR')));
        $this->em->flush();

        $row = $this->em->getConnection()->fetchAssociative('SELECT price_amount_minor, price_currency FROM priced_item');

        self::assertIsArray($row);
        self::assertIsNumeric($row['price_amount_minor']);
        self::assertSame(1050, (int) $row['price_amount_minor']);
        self::assertSame('ZAR', $row['price_currency']);
    }
}
