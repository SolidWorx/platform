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
use function dirname;
use function str_replace;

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

    /**
     * @param list<string> $files
     */
    #[TestWith([['{platform}', '/vendor/ResetPasswordBundle.ar.xlf', '/app/ResetPasswordBundle.ar.yaml']])]
    #[TestWith([['/vendor/ResetPasswordBundle.ar.xlf', '{platform}', '/app/ResetPasswordBundle.ar.yaml']])]
    public function testCorrectedPackageTextsWinWhateverTheOrderOfTheBundles(array $files): void
    {
        $platform = dirname(__DIR__, 5) . '/src/Bundle/Platform/Resources/translations/ResetPasswordBundle.ar.yaml';
        self::assertFileExists($platform);

        $container = new ContainerBuilder();
        $container->register('translator.default', Translator::class)
            ->setArguments([null, null, 'en', [], [
                'resource_files' => [
                    'ar' => str_replace('{platform}', $platform, $files),
                ],
            ]]);

        new TranslationFallbackPass()->process($container);

        self::assertSame([
            'resource_files' => [
                'ar' => ['/vendor/ResetPasswordBundle.ar.xlf', $platform, '/app/ResetPasswordBundle.ar.yaml'],
            ],
        ], $container->getDefinition('translator.default')->getArgument(4));
    }

    public function testDoesNothingWithoutATranslator(): void
    {
        $container = new ContainerBuilder();

        new TranslationFallbackPass()->process($container);

        self::assertFalse($container->hasDefinition('translator.default'));
    }
}
