<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Unit\Service\Typography;

use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilder;
use Drupal\apex\Service\Form\Dimension\DimensionValueValidator;
use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\apex_typography\Service\Typography\TypographyFormBuilder;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Render\Element\Number;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * Tests the typography fields built on the shared dimension field builder.
 *
 * The module owns the numbers and the resolved values; the shared builder owns
 * the markup contract the admin JS reads. These tests pin the seam: the range
 * attributes must come from ApexTypographyDefaults, the two-screen-size fields
 * must share one unit, the unitless line height must stay OUT of a dimension
 * field, and every emitted input key must be a real config key.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(TypographyFormBuilder::class)]
#[Group('apex_typography')]
final class TypographyFormBuilderTest extends UnitTestCase {

  /**
   * The form builder under test.
   */
  private TypographyFormBuilder $formBuilder;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $translation = $this->getStringTranslationStub();

    // The real sanitizer: the clamp it performs is behavior under test here
    // (an out-of-range stored value must never reach the form), and the suite
    // has exactly one clamp implementation.
    $sanitizer = new CssDimensionSanitizer(
      $this->createMock(LoggerInterface::class),
    );

    $this->formBuilder = new TypographyFormBuilder(
      $this->createMock(DateFormatterInterface::class),
      $this->createMock(TimeInterface::class),
      new DimensionFieldBuilder($translation, $sanitizer),
      $sanitizer,
    );
    $this->formBuilder->setStringTranslation($translation);
  }

  /**
   * The base font size field advertises the module's own base bounds.
   */
  public function testBaseFieldCarriesTheBaseRange(): void {
    $field = $this->formBuilder->buildBaseFontSizeField(16.0, 'px');

    $bounds = ApexTypographyDefaults::PX_RANGES['base'];
    $attributes = $field['#attributes'];
    $this->assertSame($bounds['min'], $attributes['data-apex-dim-min-px']);
    $this->assertSame($bounds['max'], $attributes['data-apex-dim-max-px']);
    // The rem pair derives from the px pair, so a unit flip is lossless.
    $this->assertSame(
      (float) $bounds['max'] / ApexTypographyDefaults::BASE_FONT_SIZE,
      $attributes['data-apex-dim-max-rem'],
    );
    $this->assertSame(
      16.0,
      $field['inputs']['typography__base_size_value']['#default_value'],
    );
    $this->assertSame(
      'px',
      $field['inputs']['typography__base_size_unit']['#default_value'],
    );
  }

  /**
   * Display text gets the wider heading bounds, not the body-text ones.
   */
  public function testDisplayFieldsCarryTheHeadingRange(): void {
    $bounds = ApexTypographyDefaults::PX_RANGES['heading'];

    foreach ($this->displayFields() as $label => $field) {
      $this->assertSame(
        $bounds['min'],
        $field['#attributes']['data-apex-dim-min-px'],
        $label . ' must use the heading minimum.',
      );
      $this->assertSame(
        $bounds['max'],
        $field['#attributes']['data-apex-dim-max-px'],
        $label . ' must use the heading maximum.',
      );
    }
  }

  /**
   * Both screen sizes sit in one field behind a single unit select.
   *
   * They are stored against one "*_unit" key, so they have to convert and
   * clamp together; two separate fields would let the stored unit describe
   * only one of the two numbers.
   */
  public function testScreenSizesShareOneUnitSelect(): void {
    $field = $this->formBuilder->buildSiteNameFontSizeField(24.0, 32.0, 'rem');

    $inputs = $field['inputs'];
    $this->assertArrayHasKey('typography__site_name_font_size_sm', $inputs);
    $this->assertArrayHasKey('typography__site_name_font_size_lg', $inputs);
    $this->assertArrayHasKey('typography__site_name_unit', $inputs);

    $units = array_filter(
      array_keys($inputs),
      static fn (string|int $key): bool => str_ends_with((string) $key, '_unit'),
    );
    $this->assertCount(1, $units);
    $this->assertSame(
      'rem',
      $inputs['typography__site_name_unit']['#default_value'],
    );

    // Both values are marked for the shared behavior, so both convert.
    foreach (['sm', 'lg'] as $screen) {
      $this->assertSame(
        ['apex-admin-dim__value'],
        $inputs['typography__site_name_font_size_' . $screen]['#attributes']['class'],
      );
    }
  }

  /**
   * Line height stays outside the dimension field.
   *
   * Regression guard. While it lived inside the base font size field it was a
   * ".apex-admin-dim__value" like any other, so the admin behavior applied
   * the FONT SIZE bounds to it and clamped 1.5 up to the font-size minimum —
   * a unitless multiplier silently rewritten to a font size.
   */
  public function testLineHeightIsNotADimensionValue(): void {
    $field = $this->formBuilder->buildLineHeightField(1.5);

    $this->assertSame('number', $field['#type']);
    $this->assertSame(ApexTypographyDefaults::LINE_HEIGHT_MIN, $field['#min']);
    $this->assertSame(ApexTypographyDefaults::LINE_HEIGHT_MAX, $field['#max']);
    $this->assertSame(1.5, $field['#default_value']);
    // No dimension classes: the shared behavior must never see this input.
    $classes = $field['#attributes']['class'] ?? [];
    $this->assertNotContains('apex-admin-dim__value', $classes);

    // And it is not inside the base font size field either.
    $base = $this->formBuilder->buildBaseFontSizeField(16.0, 'px');
    $this->assertArrayNotHasKey('typography__line_height', $base['inputs']);
  }

  /**
   * The line height is bounded by the SERVER, not only by the browser.
   *
   * It was the last APEX numeric field with no server-side bound. The parent's
   * validateDimensionValue cannot supply one — it resolves the bound from a
   * DimensionFieldRange keyed by a px/rem unit select, and a unitless
   * multiplier has neither — so declaring '#element_validate' at all left this
   * field with nothing at all server-side, because core merges element defaults
   * with "+=" (FormBuilder::doBuildForm()) and never adds its own
   * validateNumber to a field that already wires one.
   *
   * Measured on dd.local before the fix: 10 typed into the visible field, Save
   * clicked, "The configuration options have been saved." reported, and 10.0
   * stored against a schema Range of 1.0-3.0 — no script needed, because that
   * site sets enable_html5_validation FALSE and core defaults it TRUE
   * (FormPreprocess.php:37). The browser half is not a guarantee anywhere.
   */
  public function testLineHeightIsValidatedServerSide(): void {
    $field = $this->formBuilder->buildLineHeightField(1.5);

    $this->assertContains(
      [Number::class, 'validateNumber'],
      $field['#element_validate'],
      'Core validateNumber is what enforces #min/#max server-side.'
    );
    // The decimal-preserving callback stays: without it a consumer reading the
    // value as an int truncates 1.5 to 1.
    $this->assertContains(
      [DimensionValueValidator::class, 'preserveFloatValue'],
      $field['#element_validate']
    );
  }

  /**
   * The step is an increment, never a validity grid.
   *
   * HTML's step attribute decides how far the spinner moves AND which typed
   * values are valid, and only the first is wanted — the same ruling the shared
   * DimensionFieldBuilder and apex-admin-dimension.js already carry. A grid of
   * 0.1 refuses an ordinary 1.75, and an invalid number element blocks
   * submission of the WHOLE theme-settings form, silently while '#states' hides
   * this field.
   *
   * A/B'd on dd.local with novalidate removed to reproduce a stock site: with
   * step="0.1" a stored 1.75 fired "invalid" on this field and the Save click
   * did not submit; with "any" the identical DOM submitted.
   *
   * This also keeps core's validateNumber to bounds only: its own guard skips
   * the step branch when '#step' is "any", so the server enforces exactly what
   * every other APEX numeric field enforces.
   */
  public function testLineHeightDeclaresNoValidityGrid(): void {
    $field = $this->formBuilder->buildLineHeightField(1.5);

    $this->assertSame('any', $field['#step']);
  }

  /**
   * A line height left out of range by the old bug is clamped, not emitted.
   *
   * Regression guard for the live failure this fix came from. The retired
   * module JS rewrote line height with the FONT SIZE bounds, so sites carry a
   * stored 10 against a 1-3 range. Emitting 10 verbatim makes the number
   * element invalid, so HTML5 validation blocks submission of the WHOLE theme
   * settings form; and because #states hides the field while fluid auto is on,
   * the browser cannot focus it to say why — the only symptom is "An invalid
   * form control with name='typography__line_height' is not focusable".
   *
   * Clamping is also the honest answer rather than a cosmetic one:
   * TypographyConfig::getLineHeight() already clamps, so a stored 10 is
   * rendering as 3 whatever the form chooses to display.
   *
   * @param float $stored
   *   The line height as stored in theme settings.
   * @param float $expected
   *   The value the field must emit.
   */
  #[DataProvider('providerLineHeights')]
  public function testLineHeightIsClampedIntoItsOwnRange(float $stored, float $expected): void {
    $field = $this->formBuilder->buildLineHeightField($stored);

    $this->assertSame($expected, $field['#default_value']);
    $this->assertGreaterThanOrEqual($field['#min'], $field['#default_value']);
    $this->assertLessThanOrEqual($field['#max'], $field['#default_value']);
  }

  /**
   * Provides stored line heights against the 1-3 range.
   *
   * @return array<string, array{float, float}>
   *   Test cases keyed by scenario.
   */
  public static function providerLineHeights(): array {
    return [
      // The exact value the live site had, written by the retired admin JS
      // clamping line height up to the font-size minimum of 10.
      'the font-size minimum the old JS wrote' => [10.0, 3.0],
      'above the ceiling' => [4.5, 3.0],
      'below the floor' => [0.5, 1.0],
      'the default is untouched' => [1.5, 1.5],
      'a boundary value is in range' => [3.0, 3.0],
    ];
  }

  /**
   * Every input key the form emits is a real config schema key.
   *
   * A renamed or mistyped key does not fail loudly — the field renders and the
   * value simply never reaches theme settings. This pins the whole set.
   */
  public function testEmittedKeysExistInTheConfigSchema(): void {
    $schema = $this->schemaMapping();

    $fields = $this->displayFields();
    $fields['base'] = $this->formBuilder->buildBaseFontSizeField(16.0, 'px');

    $keys = ['typography__line_height'];
    foreach ($fields as $field) {
      foreach (array_keys($field['inputs']) as $key) {
        if (is_string($key) && !str_starts_with($key, '#')) {
          $keys[] = $key;
        }
      }
    }

    foreach ($keys as $key) {
      $this->assertArrayHasKey(
        $key,
        $schema,
        'Form key ' . $key . ' has no config schema entry, so it cannot save.',
      );
    }
  }

  /**
   * Builds the site name and page title fields.
   *
   * @return array<string, array<string, mixed>>
   *   The two display-text fields keyed by a readable label.
   */
  private function displayFields(): array {
    return [
      'site name' => $this->formBuilder
        ->buildSiteNameFontSizeField(24.0, 32.0, 'px'),
      'page title' => $this->formBuilder
        ->buildPageTitleFontSizeField(28.0, 42.0, 'px'),
    ];
  }

  /**
   * Decodes the config schema mapping for the module's theme settings.
   *
   * @return array<string, array<string, mixed>>
   *   The schema mapping keyed by setting name.
   */
  private function schemaMapping(): array {
    $path = dirname(__DIR__, 5)
      . '/config/schema/apex_typography.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));

    return $decoded['apex_apex_typography.theme_settings']['mapping'] ?? [];
  }

}
