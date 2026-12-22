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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation;

use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use function basename;
use function dirname;
use function explode;
use function glob;

/**
 * A translator holding the catalogs the bundles really ship, so a unit test asserts on the text a
 * user reads and fails on a key that does not exist.
 */
final class PlatformTranslator
{
    public static function create(): Translator
    {
        $translator = new Translator('en');
        $translator->addLoader('yaml', new YamlFileLoader());

        foreach (self::files() as $file) {
            [$domain, $locale] = explode('.', basename($file));
            $translator->addResource('yaml', $file, $locale, $domain);
        }

        return $translator;
    }

    /**
     * The translation directories, for the test kernels that do not register the platform bundles.
     *
     * @return list<string>
     */
    public static function directories(): array
    {
        return self::glob(dirname(__DIR__, 4) . '/src/Bundle/*/Resources/translations');
    }

    /**
     * @return list<string>
     */
    public static function files(): array
    {
        $files = [];

        foreach (self::directories() as $directory) {
            $files = [...$files, ...self::glob($directory . '/*.yaml')];
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private static function glob(string $pattern): array
    {
        $paths = glob($pattern);

        return $paths === false ? [] : $paths;
    }
}
