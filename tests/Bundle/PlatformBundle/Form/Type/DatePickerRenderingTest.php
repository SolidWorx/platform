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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Form\Type;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRangePreset;
use SolidWorx\Platform\PlatformBundle\Form\Type\DatePickerType;
use SolidWorx\Platform\PlatformBundle\Form\Type\DateRangePickerType;
use SolidWorx\Platform\PlatformBundle\Form\Type\TimePickerType;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\DatePickerContextFactory;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Profile\ProfileTestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\HttpKernel\KernelInterface;
use Twig\Environment;
use function restore_exception_handler;
use function substr_count;

/**
 * Renders the three picker widgets through the platform form theme and the real Twig runtime.
 */
#[CoversNothing]
final class DatePickerRenderingTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testTheDatePickerIsARealInputWithAHiddenCalendarButton(): void
    {
        $html = $this->render();

        $this->assertMatchesRegularExpression('~<input type="text" id="form_due" name="form\[due\]"[^>]*data-solidworx--platform--date-picker-target="input"~', $html);
        $this->assertStringContainsString('data-controller="solidworx--platform--date-picker"', $html);
        $this->assertStringContainsString('data-solidworx--platform--date-picker-mode-value="date"', $html);
        $this->assertStringContainsString('data-solidworx--platform--date-picker-date-pattern-value="M/d/y"', $html);
        $this->assertStringContainsString('aria-label="Choose a date"', $html);
        $this->assertStringContainsString('role="grid"', $html);
        $this->assertStringContainsString('aria-label="Previous month"', $html);
        $this->assertStringContainsString('placeholder="12/31/2026"', $html);
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'aria-haspopup="dialog"') + substr_count($html, 'aria-haspopup="listbox"'));
    }

    public function testTheRangePickerRendersBothEndsAndThePresets(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('name="form[period][start]"', $html);
        $this->assertStringContainsString('name="form[period][end]"', $html);
        $this->assertStringContainsString('aria-label="Start date"', $html);
        $this->assertStringContainsString('data-solidworx--platform--date-picker-target="end"', $html);
        $this->assertStringContainsString('aria-label="Choose dates"', $html);
        $this->assertStringContainsString('>This week</button>', $html);
        $this->assertStringContainsString('data-start="2026-03-09" data-end="2026-03-15"', $html);
    }

    public function testTheTimePickerOffersAListOfTimes(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('name="form[at]"', $html);
        $this->assertStringContainsString('role="listbox"', $html);
        $this->assertStringContainsString('data-solidworx--platform--date-picker-time-pattern-value="HH:mm"', $html);
        $this->assertStringContainsString('aria-label="Choose a time"', $html);
    }

    private function render(): string
    {
        self::bootKernel();

        $context = DatePickerContextFactory::create('en_US', 'Europe/London');
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new PreloadedExtension([new DatePickerType($context), new TimePickerType($context), new DateRangePickerType($context)], []))
            ->getFormFactory();

        $form = $factory->createBuilder(FormType::class)
            ->add('due', DatePickerType::class)
            ->add('at', TimePickerType::class)
            ->add('period', DateRangePickerType::class, [
                'presets' => [DateRangePreset::ThisWeek],
            ])
            ->getForm();

        $twig = self::getContainer()->get('twig');
        $this->assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate("{% form_theme form '@SolidWorxPlatform/Form/theme.html.twig' %}{{ form_widget(form) }}")->render([
            'form' => $form->createView(),
        ]);
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new ProfileTestKernel('test', debug: true);
    }
}
