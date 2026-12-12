<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\apex_form\Service\Form\FormElementsFormBuilderInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex_form\Traits\FormSchemaTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards the single-source-of-truth contract for form-element defaults.
 *
 * The same default is stated in three places that cannot reference each other:
 * the PHP constants on FormElementsFormBuilderInterface (the owner, used as the
 * runtime fallback), the config schema default_value, and the theme's install
 * settings YAML. This test fails when any copy drifts.
 *
 * @package Drupal\apex_form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversNothing]
#[Group('apex_form')]
#[Group('apex')]
final class FormElementsDefaultsDriftTest extends UnitTestCase {

  use FormSchemaTrait;
  use MonorepoRootTrait;

  /**
   * Canonical defaults, keyed by config key.
   *
   * The constants are the owner; this map only names which constant governs
   * which config key.
   *
   * @return array<string, string|int>
   *   Config key mapped to the value its constant declares.
   */
  private static function canonicalDefaults(): array {
    return [
      'form__border_width_value' =>
        FormElementsFormBuilderInterface::DEFAULT_BORDER_WIDTH,
      'form__border_width_unit' =>
        FormElementsFormBuilderInterface::DEFAULT_BORDER_WIDTH_UNIT,
      'form__border_style' =>
        FormElementsFormBuilderInterface::DEFAULT_BORDER_STYLE,
      'form__border_radius_value' =>
        FormElementsFormBuilderInterface::DEFAULT_BORDER_RADIUS,
      'form__border_radius_unit' =>
        FormElementsFormBuilderInterface::DEFAULT_BORDER_RADIUS_UNIT,
      'form__padding_inline_value' =>
        FormElementsFormBuilderInterface::DEFAULT_PADDING_X,
      'form__padding_inline_unit' =>
        FormElementsFormBuilderInterface::DEFAULT_PADDING_X_UNIT,
      'form__padding_block_value' =>
        FormElementsFormBuilderInterface::DEFAULT_PADDING_Y,
      'form__padding_block_unit' =>
        FormElementsFormBuilderInterface::DEFAULT_PADDING_Y_UNIT,
    ];
  }

  /**
   * Asserts two declarations of the same default agree.
   *
   * Numeric defaults are compared as floats: the schema declares float while
   * the constants and theme YAML are whole numbers (12 vs 12.0).
   *
   * @param string|int $expected
   *   The canonical value from the constants.
   * @param mixed $actual
   *   The value found in the derived copy.
   * @param string $message
   *   Assertion message.
   */
  private static function assertSameDefault(
    string|int $expected,
    mixed $actual,
    string $message,
  ): void {
    if (is_int($expected)) {
      self::assertIsNumeric($actual, $message);
      self::assertSame((float) $expected, (float) $actual, $message);
      return;
    }
    self::assertSame($expected, $actual, $message);
  }

  /**
   * Every schema default_value matches the constant that owns it.
   */
  public function testSchemaMatchesConstants(): void {
    $mapping = $this->formSchema();

    foreach (self::canonicalDefaults() as $key => $expected) {
      self::assertArrayHasKey(
        $key,
        $mapping,
        sprintf('Schema is missing key "%s".', $key),
      );
      self::assertArrayHasKey(
        'default_value',
        $mapping[$key],
        sprintf('Schema key "%s" has no default_value.', $key),
      );
      self::assertSameDefault(
        $expected,
        $mapping[$key]['default_value'],
        sprintf(
          'Default drift for "%s": the schema default_value does not match '
          . 'FormElementsFormBuilderInterface.',
          $key,
        ),
      );
    }
  }

  /**
   * Every value the theme seeds matches the constant that owns it.
   */
  public function testThemeInstallSettingsMatchConstants(): void {
    $path = self::requireMonorepoRoot()
      . '/themes/apex_theme/config/install/apex_theme.settings.yml';
    if (!file_exists($path)) {
      self::markTestSkipped('apex_theme is not present in this checkout.');
    }

    $settings = Yaml::decode((string) file_get_contents($path));
    self::assertIsArray($settings);

    foreach (self::canonicalDefaults() as $key => $expected) {
      self::assertArrayHasKey(
        $key,
        $settings,
        sprintf(
          'apex_theme does not seed "%s"; a fresh install would fall back to '
          . 'the runtime default instead of the shipped one.',
          $key,
        ),
      );
      self::assertSameDefault(
        $expected,
        $settings[$key],
        sprintf(
          'Default drift for "%s": apex_theme.settings.yml does not match '
          . 'FormElementsFormBuilderInterface.',
          $key,
        ),
      );
    }
  }

}
