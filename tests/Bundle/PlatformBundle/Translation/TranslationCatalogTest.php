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

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use SplFileInfo;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use function array_filter;
use function array_keys;
use function array_map;
use function count;
use function dirname;
use function explode;
use function file_get_contents;
use function implode;
use function in_array;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strrpos;
use function substr;
use function trim;

/**
 * Keeps every user-facing string of the bundles in the translation files.
 *
 * Text aimed at developers (the profiler panel, exceptions, console commands) stays in English and
 * is not checked.
 */
#[CoversNothing]
final class TranslationCatalogTest extends TestCase
{
    /**
     * The domains a template may name: ours, and those of the packages whose text we show.
     */
    private const array DOMAINS = [
        SolidWorxPlatformBundle::TRANSLATION_DOMAIN,
        'SchebTwoFactorBundle',
    ];

    /**
     * Attributes, and component props, whose value is read by the user.
     */
    private const string TEXT_ATTRIBUTES = 'title|subtitle|description|note|status|label|alt|placeholder|aria-label';

    public function testEveryKeyIsDefinedOnceAcrossTheBundles(): void
    {
        $translator = PlatformTranslator::create();
        $defined = 0;

        foreach (PlatformTranslator::directories() as $directory) {
            $file = $directory . '/' . SolidWorxPlatformBundle::TRANSLATION_DOMAIN . '.en.yaml';
            $defined += count(new YamlFileLoader()->load($file, 'en')->all('messages'));
        }

        self::assertCount($defined, $translator->getCatalogue('en')->all(SolidWorxPlatformBundle::TRANSLATION_DOMAIN));
    }

    public function testNoTextIsTranslatedTwice(): void
    {
        $keys = [];
        $duplicates = [];

        foreach (PlatformTranslator::create()->getCatalogue('en')->all(SolidWorxPlatformBundle::TRANSLATION_DOMAIN) as $key => $text) {
            self::assertIsString($text);

            if (isset($keys[$text])) {
                $duplicates[] = $key . ' repeats ' . $keys[$text];
            }

            $keys[$text] = $key;
        }

        self::assertSame([], $duplicates, 'Reuse the key that already has the text.');
    }

    public function testEveryTranslatedLiteralNamesADomainAndExists(): void
    {
        $catalogue = PlatformTranslator::create()->getCatalogue('en');
        $problems = [];
        $checked = 0;

        foreach ($this->templates() as $name => $source) {
            preg_match_all('/([\'"])([^\'"]+)\1\|trans\b/', $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($matches as $match) {
                $key = $match[2][0];
                $domain = $this->domainOf(substr($source, $match[0][1] + strlen($match[0][0])));
                ++$checked;

                if (! in_array($domain, self::DOMAINS, strict: true)) {
                    $problems[] = $name . ': "' . $key . '" is translated without a platform domain';
                } elseif ($domain === SolidWorxPlatformBundle::TRANSLATION_DOMAIN && ! $catalogue->defines($key, $domain)) {
                    $problems[] = $name . ': "' . $key . '" is not in the catalog';
                }
            }
        }

        foreach ($this->sources('.php') as $name => $source) {
            preg_match_all('/(?:trans|TranslatableMessage|label)\(\s*\'([a-z0-9_]+(?:\.[a-z0-9_]+)+)\'/', $source, $matches);

            foreach ($matches[1] as $key) {
                ++$checked;

                // A controller that reports what a constraint would.
                $domain = str_starts_with($key, 'solidworx_platform.') ? 'validators' : SolidWorxPlatformBundle::TRANSLATION_DOMAIN;

                if (! $catalogue->defines($key, $domain)) {
                    $problems[] = $name . ': "' . $key . '" is not in the catalog';
                }
            }

            preg_match_all('/essage(?:\'\s*=>|:|\s*=)\s*\'([^\']+)\'/', $source, $matches);

            foreach ($matches[1] as $key) {
                if (str_starts_with($key, 'solidworx_platform.') && ! $catalogue->defines($key, 'validators')) {
                    $problems[] = $name . ': "' . $key . '" is not in the validators catalog';
                }
            }
        }

        self::assertGreaterThan(100, $checked);
        self::assertSame([], $problems);
    }

    public function testTemplatesHoldNoUntranslatedText(): void
    {
        $problems = [];

        foreach ($this->templates() as $name => $source) {
            $markup = (string) preg_replace(['/\{\{.*?\}\}/s', '/\{%.*?%\}/s', '/<(script|style)\b.*?<\/\1>/s'], '', $source);

            preg_match_all('/\s(?:' . self::TEXT_ATTRIBUTES . ')="([^"]*)"/', $markup, $attributes);

            // A `>` in a quoted attribute (a Stimulus action, a Twig arrow function) must not end the tag.
            $text = (string) preg_replace('/<(?:[^<>"\']|"[^"]*"|\'[^\']*\')*+>/', "\n", $markup);

            foreach ([...$attributes[1], ...explode("\n", $text)] as $candidate) {
                $candidate = trim((string) preg_replace('/&\w+;/', '', $candidate));

                if (preg_match('/\p{L}{2,}/u', $candidate) === 1) {
                    $problems[] = $name . ': ' . $candidate;
                }
            }
        }

        self::assertSame([], $problems);
    }

    public function testEveryKeyIsUsed(): void
    {
        $code = implode("\n", [...$this->templates(), ...$this->sources('.php')]);
        $unused = [];

        foreach ([SolidWorxPlatformBundle::TRANSLATION_DOMAIN, 'validators'] as $domain) {
            foreach (array_keys(PlatformTranslator::create()->getCatalogue('en')->all($domain)) as $key) {
                $key = (string) $key;

                // A notice is named in the middle: `'account_notice.' . $notice . '.subject'`.
                if (preg_match('/^account_notice\.(\w+)\./', $key, $notice) === 1 && str_contains($code, "'" . $notice[1] . "'")) {
                    continue;
                }

                // The last part of a key may be built at runtime: `'licensing.addons.status.' ~ state`.
                if (! str_contains($code, "'" . $key . "'") && ! str_contains($code, "'" . substr($key, 0, (int) strrpos($key, '.') + 1) . "'")) {
                    $unused[] = $key;
                }
            }
        }

        self::assertSame([], $unused);
    }

    /**
     * The domain argument of the `trans` call `$rest` starts with, or null without one.
     */
    private function domainOf(string $rest): ?string
    {
        if (preg_match('/^(\((?:[^()]++|(?1))*\))/', $rest, $call) !== 1) {
            return null;
        }

        return preg_match('/,\s*\'(\w+)\'\s*\)$/', $call[1], $domain) === 1 ? $domain[1] : null;
    }

    /**
     * The shipped templates without their comments, which show how an application uses them.
     *
     * @return array<string, string>
     */
    private function templates(): array
    {
        return array_map(
            static fn (string $source): string => (string) preg_replace('/\{#.*?#\}/s', '', $source),
            array_filter($this->sources('.twig'), static fn (string $name): bool => ! str_contains($name, 'DataCollector'), ARRAY_FILTER_USE_KEY),
        );
    }

    /**
     * @return array<string, string>
     */
    private function sources(string $extension): array
    {
        $root = dirname(__DIR__, 4) . '/src/Bundle';
        $sources = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && str_ends_with($file->getFilename(), $extension)) {
                $sources[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }

        return $sources;
    }
}
