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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\Translator;
use function array_diff;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function basename;
use function dirname;
use function explode;
use function in_array;
use function is_file;
use function preg_match_all;
use function sort;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_word_count;

/**
 * Every language the platform ships holds every text, with the placeholders and plural forms intact.
 */
#[CoversNothing]
final class LanguageTest extends TestCase
{
    /**
     * The languages in the docs, by the locale of the files and the one an application would enable.
     * They only differ where Symfony ships its own texts for one country (`zh_CN`, `pt_BR`).
     */
    private const array LANGUAGES = [
        'ar' => 'ar',
        'bn' => 'bn',
        'de' => 'de',
        'es' => 'es',
        'fr' => 'fr',
        'hi' => 'hi',
        'id' => 'id',
        'it' => 'it',
        'ja' => 'ja',
        'ko' => 'ko',
        'nl' => 'nl',
        'pl' => 'pl',
        'pt' => 'pt_BR',
        'ru' => 'ru',
        'tr' => 'tr',
        'uk' => 'uk',
        'vi' => 'vi',
        'zh' => 'zh_CN',
        'zh_TW' => 'zh_TW',
    ];

    /**
     * Packages whose texts the platform's pages show. The platform fills in the languages they lack.
     */
    private const array PACKAGES = [
        'security' => ['symfony/security-core/Resources/translations'],
        'validators' => ['symfony/validator/Resources/translations', 'symfony/form/Resources/translations'],
        'SchebTwoFactorBundle' => ['scheb/2fa-bundle/Resources/translations'],
        'ResetPasswordBundle' => ['symfonycasts/reset-password-bundle/src/Resources/translations'],
        'VerifyEmailBundle' => ['symfonycasts/verify-email-bundle/src/Resources/translations'],
    ];

    /**
     * Symfony has hundreds of constraint messages; these are the ones the platform's forms can show.
     */
    private const array CONSTRAINT_MESSAGES = [
        'The CSRF token is invalid. Please try to resubmit the form.',
        'The password is invalid.',
        'The password strength is too low. Please use a stronger password.',
        'The selected choice is invalid.',
        'The values do not match.',
        'This form should not contain extra fields.',
        'This password has been leaked in a data breach, it must not be used. Please use another password.',
        'This value is not a valid email address.',
        'This value is not valid.',
        'This value is too long. It should have {{ limit }} character or less.|This value is too long. It should have {{ limit }} characters or less.',
        'This value should not be blank.',
        'Please enter a valid email address.',
        'Please select a valid country.',
    ];

    /**
     * Written for the developer, who sees it when the bundle is not configured.
     */
    private const array DEVELOPER_MESSAGES = [
        'Please update the request_password_repository configuration in config/packages/reset_password.yaml to point to your "request password repository" service.',
    ];

    public function testNoLanguageIsMissingFromThisTest(): void
    {
        $locales = array_map(static fn (string $file): string => explode('.', basename($file))[1], PlatformTranslator::files());

        self::assertSame([], array_values(array_diff(array_unique($locales), ['en', ...array_keys(self::LANGUAGES)])));
    }

    #[DataProvider('languages')]
    public function testEveryFileHoldsTheSameKeysAsTheEnglishOne(string $language): void
    {
        $problems = [];

        foreach (PlatformTranslator::files() as $english) {
            if (! str_contains($english, '.en.yaml')) {
                continue;
            }

            $file = str_replace('.en.yaml', '.' . $language . '.yaml', $english);
            self::assertFileExists($file);

            $domain = explode('.', basename($english))[0];
            $expected = array_keys(new YamlFileLoader()->load($english, 'en', $domain)->all($domain));
            $actual = array_keys(new YamlFileLoader()->load($file, $language, $domain)->all($domain));

            foreach (array_diff($expected, $actual) as $key) {
                $problems[] = $file . ' lacks ' . $key;
            }

            foreach (array_diff($actual, $expected) as $key) {
                // The validators file also holds the messages Symfony lacks.
                if ($domain !== 'validators' || ! in_array($key, self::CONSTRAINT_MESSAGES, strict: true)) {
                    $problems[] = $file . ' has the unknown key ' . $key;
                }
            }
        }

        self::assertSame([], $problems);
    }

    #[DataProvider('languages')]
    public function testEveryTextIsTranslatedAndKeepsItsPlaceholders(string $language): void
    {
        $translator = PlatformTranslator::create();
        $problems = [];

        $catalogue = $translator->getCatalogue($language);

        foreach ($catalogue->getDomains() as $domain) {
            self::assertIsString($domain);

            foreach ($catalogue->all($domain) as $key => $text) {
                $key = (string) $key;
                self::assertIsString($text);

                // The packages' texts are their own key.
                $english = $translator->getCatalogue('en')->get($key, $domain);
                $placeholders = $this->placeholders($text);

                if ($placeholders !== $this->placeholders($english)) {
                    $problems[] = sprintf('%s: "%s" changes the placeholders of "%s"', $key, $text, $english);
                }

                if ($text === '' || ($text === $english && str_word_count($english) > 3)) {
                    $problems[] = sprintf('%s: "%s" is not translated', $key, $text);
                }

                $plural = str_contains($english, '%count%') || str_contains($english, '{{ limit }}');

                if (! $plural && str_contains($text, '|')) {
                    $problems[] = sprintf('%s: "%s" has plural forms, but is never given a count', $key, $text);
                }

                if (str_contains($text, '|')) {
                    // Throws when the language needs a form that is not there.
                    for ($count = 0; $count <= 200; ++$count) {
                        $translator->trans($key, [
                            '%count%' => $count,
                        ], $domain, $language);
                    }
                }
            }
        }

        self::assertSame([], $problems);
    }

    #[DataProvider('languages')]
    public function testTheTextOfOtherPackagesIsTranslated(string $language): void
    {
        $locale = self::LANGUAGES[$language];
        $translator = $this->translatorWithPackages($language, $locale);
        $missing = [];

        foreach (array_keys(self::PACKAGES) as $domain) {
            $messages = $domain === 'validators' ? self::CONSTRAINT_MESSAGES : array_keys($translator->getCatalogue('en')->all($domain));
            self::assertNotSame([], $messages);

            foreach (array_diff($messages, self::DEVELOPER_MESSAGES) as $message) {
                if (! $this->isTranslated($translator->getCatalogue($locale), [$language, $locale], (string) $message, $domain)) {
                    $missing[] = $domain . ': ' . $message;
                }
            }
        }

        self::assertSame([], $missing);
    }

    /**
     * The packages build "2 hours" with a plural the language may need more forms of than they have.
     */
    #[DataProvider('languages')]
    public function testLinkLifetimesExistForEveryCount(string $language): void
    {
        $locale = self::LANGUAGES[$language];
        $translator = $this->translatorWithPackages($language, $locale);

        foreach (['ResetPasswordBundle', 'VerifyEmailBundle'] as $domain) {
            foreach (['minute', 'hour', 'day', 'month', 'year'] as $unit) {
                for ($count = 1; $count <= 120; ++$count) {
                    // Throws when a form is missing.
                    $text = $translator->trans(sprintf('%%count%% %1$s|%%count%% %1$ss', $unit), [
                        '%count%' => $count,
                    ], $domain, $locale);

                    self::assertNotSame('', $text);
                }
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function languages(): iterable
    {
        foreach (array_keys(self::LANGUAGES) as $language) {
            yield $language => [$language];
        }
    }

    /**
     * With the platform's files last, the order TranslationFallbackPass guarantees.
     */
    private function translatorWithPackages(string $language, string $locale): Translator
    {
        $translator = new Translator('en');
        $translator->setFallbackLocales(['en']);
        $translator->addLoader('xlf', new XliffFileLoader());
        $translator->addLoader('yml', new YamlFileLoader());
        $translator->addLoader('yaml', new YamlFileLoader());

        foreach (self::PACKAGES as $domain => $directories) {
            foreach (['en', $language, $locale] as $resource) {
                $this->addPackage($translator, $domain, $directories, $resource);
            }
        }

        foreach (PlatformTranslator::files() as $file) {
            [$domain, $fileLocale] = explode('.', basename($file));
            $translator->addResource('yaml', $file, $fileLocale, $domain);
        }

        return $translator;
    }

    /**
     * @param list<string> $directories
     */
    private function addPackage(Translator $translator, string $domain, array $directories, string $locale): void
    {
        foreach ($directories as $directory) {
            foreach (['xlf', 'yml'] as $format) {
                $file = sprintf('%s/vendor/%s/%s.%s.%s', dirname(__DIR__, 4), $directory, $domain, $locale, $format);

                if (is_file($file)) {
                    $translator->addResource($format, $file, $locale, $domain);
                }
            }
        }
    }

    /**
     * Whether the language itself has the text, rather than one it falls back to: English for all of
     * them, and Simplified Chinese for `zh_TW`.
     *
     * @param list<string> $locales
     */
    private function isTranslated(MessageCatalogueInterface $catalogue, array $locales, string $message, string $domain): bool
    {
        for ($current = $catalogue; $current instanceof MessageCatalogueInterface; $current = $current->getFallbackCatalogue()) {
            if (in_array($current->getLocale(), $locales, strict: true) && $current->defines($message, $domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/%\w+%|\{\{ \w+ \}\}/', $text, $matches);
        $placeholders = array_values(array_unique($matches[0]));
        sort($placeholders);

        return $placeholders;
    }
}
