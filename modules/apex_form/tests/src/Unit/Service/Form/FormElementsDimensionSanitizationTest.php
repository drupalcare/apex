<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit\Service\Form;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilder;
use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex\Service\Security\CssKeywordSanitizer;
use Drupal\apex_form\Service\Form\FormElementsFormBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\TranslationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Proves the form-element CSS sinks allowlist units and border styles.
 *
 * Border/padding dimensions and the border-style keyword all originate in
 * untrusted theme-settings config and are concatenated into inline custom
 * properties by resolveValues(). Each dimension is routed through the
 * canonical CssDimensionSanitizer (px/rem only, clamped), and the border
 * style is allowlisted to the known keyword set. A hostile value must fall
 * back to the default and never reach the stylesheet.
 *
 * @group apex_form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FormElementsFormBuilder::class)]
#[Group('apex_form')]
final class FormElementsDimensionSanitizationTest extends TestCase {

  /**
   * Builds the service with a stubbed set of theme settings.
   *
   * @param array<string, mixed> $settings
   *   Map of setting key to stored value.
   *
   * @return \Drupal\apex_form\Service\Form\FormElementsFormBuilder
   *   The service under test.
   */
  private function buildService(array $settings): FormElementsFormBuilder {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed
        => $settings[$key] ?? NULL,
    );

    $sanitizer = new CssDimensionSanitizer(new NullLogger());

    $service = new FormElementsFormBuilder(
      $provider,
      $sanitizer,
      // Only resolveValues() is under test; a bare translation mock suffices.
      new DimensionFieldBuilder(
        $this->createMock(TranslationInterface::class),
        $sanitizer,
      ),
      new CssKeywordSanitizer(),
      // The color fieldset is never built here.
      $this->createMock(ColorFieldBuilderInterface::class),
    );
    // getIntSetting()/getStringSetting() read the provider held by
    // ThemeSettingsProviderTrait, which is separate from the constructor
    // argument; inject the mock through the trait's setter.
    $service->setThemeSettingsProvider($provider);

    return $service;
  }

  /**
   * A hostile border-width unit is rejected; the default is used instead.
   *
   * @param string $unit
   *   The injection payload stored as the border-width unit.
   * @param string $needle
   *   A fragment that must never appear in the resolved value.
   */
  #[DataProvider('hostileUnitProvider')]
  public function testHostileDimensionUnitIsRejected(
    string $unit,
    string $needle,
  ): void {
    $values = $this->buildService([
      'form__border_width_value' => 3,
      'form__border_width_unit' => $unit,
    ])->resolveValues('apex_theme');

    self::assertStringNotContainsString($needle, $values['border_width']);
    // Falls back to the known-safe default border width.
    self::assertSame('1px', $values['border_width']);
  }

  /**
   * Provides hostile unit payloads that must be blocked.
   *
   * @return array<string, array{string, string}>
   *   Test cases: [payload unit, forbidden needle].
   */
  public static function hostileUnitProvider(): array {
    return [
      'rule breakout' => ['px;}html{display:none}', 'display:none'],
      'declaration injection' => ['px;position:fixed', 'position:fixed'],
      'disallowed unit' => ['vw', 'vw'],
    ];
  }

  /**
   * A hostile border-style keyword falls back to the default.
   */
  public function testHostileBorderStyleIsRejected(): void {
    $values = $this->buildService([
      'form__border_style' => 'solid;}html{display:none}',
    ])->resolveValues('apex_theme');

    self::assertStringNotContainsString('display:none', $values['border_style']);
    self::assertSame('solid', $values['border_style']);
  }

  /**
   * An out-of-range dimension number is clamped to the field ceiling.
   */
  public function testOversizeDimensionIsClamped(): void {
    $values = $this->buildService([
      'form__border_radius_value' => 9999,
      'form__border_radius_unit' => 'px',
    ])->resolveValues('apex_theme');

    self::assertSame('50px', $values['border_radius']);
  }

  /**
   * Valid px/rem dimensions and a known border style pass through.
   */
  public function testValidValuesAreEmitted(): void {
    $values = $this->buildService([
      'form__border_width_value' => 2,
      'form__border_width_unit' => 'px',
      'form__border_style' => 'dashed',
      'form__padding_inline_value' => 1,
      'form__padding_inline_unit' => 'rem',
    ])->resolveValues('apex_theme');

    self::assertSame('2px', $values['border_width']);
    self::assertSame('dashed', $values['border_style']);
    self::assertSame('1rem', $values['padding_x']);
  }

}
