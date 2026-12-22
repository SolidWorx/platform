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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\DependencyInjection\CompilerPass;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\TranslationFallbackPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Translation\Translator;
use function array_values;

#[CoversClass(TranslationFallbackPass::class)]
final class TranslationFallbackPassTest extends TestCase
{
    /**
     * @param list<string> $configured
     * @param list<string> $expected
     */
    #[TestWith([['%kernel.default_locale%'], ['%kernel.default_locale%', 'en'], 'fr'])]
    #[TestWith([['%kernel.default_locale%'], ['%kernel.default_locale%'], 'en'])]
    #[TestWith([['de', 'en', 'fr'], ['de', 'en', 'fr'], 'fr'])]
    public function testEnglishIsTheLastFallback(array $configured, array $expected, string $defaultLocale): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.default_locale', $defaultLocale);
        $container->register('translator.default', Translator::class)
            ->addMethodCall('setFallbackLocales', [$configured]);

        new TranslationFallbackPass()->process($container);

        self::assertSame([['setFallbackLocales', [$expected]]], array_values($container->getDefinition('translator.default')->getMethodCalls()));
    }

    public function testDoesNothingWithoutATranslator(): void
    {
        $container = new ContainerBuilder();

        new TranslationFallbackPass()->process($container);

        self::assertFalse($container->hasDefinition('translator.default'));
    }
}
