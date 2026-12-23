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
use Symfony\Component\DependencyInjection\Definition;
use function array_find_key;
use function array_search;
use function array_splice;
use function array_values;
use function basename;
use function dirname;
use function in_array;
use function is_array;
use function is_string;
use function str_starts_with;

/**
 * Makes English the last fallback locale of the translator, and the platform's texts for other
 * packages win over the packages' own.
 *
 * The platform's strings are translation keys, and it ships them in a limited set of languages.
 * Symfony falls back to the application's default locale, so without this an application whose
 * default locale is not one of them shows raw keys for every string it has not translated.
 *
 * The platform also corrects texts of the bundles in `PACKAGES`. Of two files with the same text the
 * last one wins, which would otherwise depend on the order of the application's `bundles.php`.
 */
final class TranslationFallbackPass implements CompilerPassInterface
{
    private const string LOCALE = 'en';

    private const array PACKAGES = ['SchebTwoFactorBundle', 'ResetPasswordBundle', 'VerifyEmailBundle'];

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (! $container->hasDefinition('translator.default')) {
            return;
        }

        $translator = $container->getDefinition('translator.default');

        $this->loadAfterPackages($translator);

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

    /**
     * Moves the platform's files to just behind the packages', so the application's still win.
     */
    private function loadAfterPackages(Definition $translator): void
    {
        $options = $translator->getArguments()[4] ?? null;

        if (! is_array($options) || ! is_array($options['resource_files'] ?? null)) {
            return;
        }

        $directory = dirname(__DIR__, 2) . '/Resources/translations/';

        foreach ($options['resource_files'] as $locale => $files) {
            if (! is_array($files)) {
                continue;
            }

            foreach (self::PACKAGES as $domain) {
                $own = $directory . $domain . '.' . $locale . '.yaml';
                $position = array_search($own, $files, strict: true);
                // The first other file of the domain is the package's: bundles come before the application.
                $package = array_find_key($files, static fn (mixed $file): bool => is_string($file) && $file !== $own && str_starts_with(basename($file), $domain . '.'));

                if ($position === false || $package === null || $position > $package) {
                    continue;
                }

                array_splice($files, (int) $package + 1, 0, [$own]);
                unset($files[$position]);
                $files = array_values($files);
            }

            $options['resource_files'][$locale] = $files;
        }

        $translator->replaceArgument(4, $options);
    }
}
