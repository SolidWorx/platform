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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Doctrine\Type;

use const DATE_ATOM;
use Carbon\CarbonImmutable;
use Carbon\Doctrine\DateTimeImmutableType as CarbonDateTimeImmutableType;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\UTCDateTypePass;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\UTCDateTimeType;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\UTCDate\Entity\UTCDateEvent;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\UTCDate\UTCDateTestKernel;
use Symfony\Component\Filesystem\Filesystem;
use function assert;
use function date_default_timezone_get;
use function date_default_timezone_set;
use function sys_get_temp_dir;

/**
 * Stores and reads back an instant through a real kernel while PHP's default timezone is not UTC.
 *
 * Booting the platform bundle replaces date types in DBAL's global type registry. Each test runs
 * in its own process so that does not reach other tests: on PostgreSQL, a `timestamp` column is
 * read back as datetime_immutable, so a leaked UTC type makes plain datetime columns look changed.
 */
#[CoversClass(UTCDateTimeType::class)]
#[CoversClass(UTCDateTypePass::class)]
#[CoversClass(SolidWorxPlatformBundle::class)]
#[RequiresPhpExtension('pdo_sqlite')]
#[RunTestsInSeparateProcesses]
final class UTCDateTimeTypeKernelTest extends TestCase
{
    private const array CARBON_TYPES = [
        Types::DATETIME_IMMUTABLE => CarbonDateTimeImmutableType::class,
    ];

    private string $timezone;

    private ?UTCDateTestKernel $kernel = null;

    #[Override]
    protected function setUp(): void
    {
        new Filesystem()->remove(sys_get_temp_dir() . UTCDateTestKernel::TMP_DIR);

        $this->timezone = date_default_timezone_get();
        // UTC+13 in December: a reading in this timezone is 13 hours off.
        date_default_timezone_set('Pacific/Auckland');
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        date_default_timezone_set($this->timezone);

        // The hydrated class is global: put back the default.
        UTCDateTimeType::setDateClass(DateTimeImmutable::class);
    }

    public function testTheUtcTypeWinsOverTheApplicationsCarbonMappingAndHydratesCarbon(): void
    {
        $em = $this->bootEntityManager([
            'doctrine' => [
                'types' => [
                    'utc_date_class' => CarbonImmutable::class,
                ],
            ],
        ], self::CARBON_TYPES);

        $read = $this->roundTrip($em, '2026-12-24 14:00:00');

        self::assertInstanceOf(CarbonImmutable::class, $read);
        self::assertSame('2026-12-24T14:00:00+00:00', $read->format(DATE_ATOM));
        self::assertSame('UTC', $read->getTimezone()->getName());
    }

    public function testTheUtcTypeHydratesDateTimeImmutableByDefault(): void
    {
        $em = $this->bootEntityManager([], self::CARBON_TYPES);

        $read = $this->roundTrip($em, '2026-12-24 14:00:00');

        self::assertSame(DateTimeImmutable::class, $read::class);
        self::assertSame('2026-12-24T14:00:00+00:00', $read->format(DATE_ATOM));
    }

    /**
     * @param array<string, mixed> $platform
     * @param array<string, string> $dbalTypes
     */
    private function bootEntityManager(array $platform, array $dbalTypes): EntityManagerInterface
    {
        $this->kernel = new UTCDateTestKernel($platform, $dbalTypes);
        $this->kernel->boot();

        $em = $this->kernel->getContainer()->get('doctrine.orm.entity_manager');
        assert($em instanceof EntityManagerInterface);

        new SchemaTool($em)->createSchema([$em->getClassMetadata(UTCDateEvent::class)]);

        return $em;
    }

    /**
     * @param non-empty-string $utc
     */
    private function roundTrip(EntityManagerInterface $em, string $utc): DateTimeImmutable
    {
        $em->persist(new UTCDateEvent(new DateTimeImmutable($utc, new DateTimeZone('UTC'))));
        $em->flush();
        $em->clear();

        $stored = $em->getConnection()->fetchOne('SELECT occurred_at FROM utc_date_event');
        self::assertSame($utc, $stored, 'The instant is stored in UTC.');

        $event = $em->getRepository(UTCDateEvent::class)->findOneBy([]);
        self::assertInstanceOf(UTCDateEvent::class, $event);

        return $event->occurredAt;
    }
}
