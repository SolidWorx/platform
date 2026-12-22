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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Money\Twig;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Money\MoneyFormatter;
use SolidWorx\Platform\PlatformBundle\Money\Twig\MoneyExtension;
use SolidWorx\Platform\PlatformBundle\Money\Twig\MoneyRuntime;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(MoneyExtension::class)]
#[CoversClass(MoneyRuntime::class)]
final class MoneyExtensionTest extends TestCase
{
    public function testMoneyFilterFormatsForTheGivenLocale(): void
    {
        $twig = $this->twig([
            'en' => '{{ price|money("en_US") }}',
            'de' => '{{ price|money("de_DE") }}',
            'whole' => '{{ price|money("en_US", true) }}',
            'none' => '[{{ missing|money }}]',
        ]);
        $price = Money::of('1234.5', 'EUR');

        self::assertSame('€1,234.50', $twig->render('en', [
            'price' => $price,
        ]));
        self::assertSame("1.234,50\u{00A0}€", $twig->render('de', [
            'price' => $price,
        ]));
        self::assertSame('€1,235', $twig->render('whole', [
            'price' => Money::of('1235', 'EUR'),
        ]));
        self::assertSame('[]', $twig->render('none', [
            'missing' => null,
        ]));
    }

    /**
     * @param array<string, string> $templates
     */
    private function twig(array $templates): Environment
    {
        $twig = new Environment(new ArrayLoader($templates));
        $twig->addExtension(new MoneyExtension());
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            MoneyRuntime::class => static fn (): MoneyRuntime => new MoneyRuntime(new MoneyFormatter()),
        ]));

        return $twig;
    }
}
