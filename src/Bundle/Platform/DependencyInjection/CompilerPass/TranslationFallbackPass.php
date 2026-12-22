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

namespace SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass;

use Override;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use function in_array;
use function is_array;

/**
 * Makes English the last fallback locale of the translator.
 *
 * The platform's strings are translation keys, and it only ships them in English. Symfony falls
 * back to the application's default locale, so without this an application whose default locale is
 * not English shows raw keys for every string it has not translated.
 */
final class TranslationFallbackPass implements CompilerPassInterface
{
    private const string LOCALE = 'en';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (! $container->hasDefinition('translator.default')) {
            return;
        }

        $translator = $container->getDefinition('translator.default');

        foreach ($translator->getMethodCalls() as $call) {
            if (! is_array($call) || ($call[0] ?? null) !== 'setFallbackLocales') {
                continue;
            }

            $locales = is_array($call[1] ?? null) ? ($call[1][0] ?? null) : null;

            if (! is_array($locales) || in_array(self::LOCALE, (array) $container->getParameterBag()->resolveValue($locales), strict: true)) {
                return;
            }

            $translator->removeMethodCall('setFallbackLocales');
            $translator->addMethodCall('setFallbackLocales', [[...$locales, self::LOCALE]]);

            return;
        }
    }
}
