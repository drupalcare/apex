<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Unit;

use Drupal\apex_overlay_search\ApexOverlaySearchDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift for apex_overlay_search settings.
 *
 * ApexOverlaySearchDefaults is the single source of truth. The form
 * (#default_value) and the page-attachments drupalSettings fallbacks read
 * those constants; this test asserts the config-schema default_value literals
 * stay in lockstep with them.
 *
 * @group apex_overlay_search
 */
#[Group('apex_overlay_search')]
final class OverlaySearchDefaultsDriftTest extends UnitTestCase {

  /**
   * Decoded config schema mapping keyed by setting name.
   *
   * @var array<string, array<string, mixed>>
   */
  private array $schema;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $path = __DIR__ . '/../../../config/schema/apex_overlay_search.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    $this->schema = $decoded['apex_apex_overlay_search.theme_settings']['mapping'];
  }

  /**
   * Every schema default_value must equal its owner constant.
   *
   * @param string $settingName
   *   The theme-settings key.
   * @param mixed $ownerConstant
   *   The canonical value from ApexOverlaySearchDefaults.
   */
  #[DataProvider('defaultsProvider')]
  public function testSchemaDefaultMatchesOwnerConstant(string $settingName, mixed $ownerConstant): void {
    self::assertArrayHasKey($settingName, $this->schema);
    self::assertArrayHasKey('default_value', $this->schema[$settingName]);
    self::assertSame(
      $ownerConstant,
      $this->schema[$settingName]['default_value'],
      sprintf('Schema default for %s drifted from its owner constant.', $settingName),
    );
  }

  /**
   * The stored unit may only be one the form offers and the overlay parses.
   *
   * The form offers px/rem and the overlay's parseCssValueToPx() understands
   * only those; the schema, which validates config imports, must not admit
   * another unit.
   *
   * @param string $settingName
   *   The unit setting key.
   */
  #[DataProvider('unitSettingsProvider')]
  public function testUnitChoicesAreLimitedToPxAndRem(string $settingName): void {
    self::assertArrayHasKey($settingName, $this->schema);
    self::assertSame(
      ['px', 'rem'],
      $this->schema[$settingName]['constraints']['Choice']['choices'] ?? [],
      sprintf('%s admits a unit the form cannot set.', $settingName),
    );
  }

  /**
   * Every dimension field maps to a declared px range, and the range is sane.
   *
   * Only the px pair is declared; an unmapped category or inverted range
   * would leave a field with no usable bounds.
   */
  public function testEveryDimensionFieldHasUsablePxBounds(): void {
    foreach (ApexOverlaySearchDefaults::FIELD_CATEGORIES as $name => $category) {
      self::assertArrayHasKey(
        $category,
        ApexOverlaySearchDefaults::PX_RANGES,
        sprintf('%s maps to undeclared category %s.', $name, $category),
      );

      $range = ApexOverlaySearchDefaults::dimensionRange($name);
      self::assertGreaterThanOrEqual(0, $range->minPx);
      self::assertGreaterThan($range->minPx, $range->maxPx);
      // The rem pair is the same limit in another unit, so a unit flip is
      // lossless.
      self::assertSame((float) ($range->minPx / $range->rootPx), $range->minRem);
      self::assertSame((float) ($range->maxPx / $range->rootPx), $range->maxRem);
    }
  }

  /**
   * Every dimension Range is the union across units, pinned to PX_RANGES.
   *
   * PX_RANGES owns the fact; the schema restates it because YAML cannot read
   * a PHP constant. It is pinned to the union, not the px pair: a schema
   * constraint cannot see the sibling _unit key, and a px minimum of 100 would
   * reject the module's own default once flipped to rem (1100px is 68.75rem).
   * apex_width's px-pair convention does not transfer since its minima are 0.
   */
  public function testSchemaRangeIsTheUnionAcrossUnits(): void {
    foreach (array_keys(ApexOverlaySearchDefaults::FIELD_CATEGORIES) as $name) {
      $key = $name . '_value';
      self::assertArrayHasKey($key, $this->schema);

      $declared = $this->schema[$key]['constraints']['Range'] ?? NULL;
      self::assertIsArray($declared, sprintf('%s declares no Range.', $key));

      $range = ApexOverlaySearchDefaults::dimensionRange($name);
      self::assertSame(
        $range->minFor('rem'),
        (float) ($declared['min'] ?? NAN),
        sprintf('%s: schema min is not the rem minimum.', $key),
      );
      self::assertSame(
        $range->maxFor('px'),
        (float) ($declared['max'] ?? NAN),
        sprintf('%s: schema max is not the px maximum.', $key),
      );

      // The union must be wider than either unit's own pair; a copied px
      // minimum would fail this.
      self::assertLessThanOrEqual($range->minFor('px'), (float) $declared['min']);
      self::assertGreaterThanOrEqual($range->maxFor('rem'), (float) $declared['max']);
    }
  }

  /**
   * The module's own default survives a flip of the unit dropdown.
   *
   * The shared admin JS converts a stored px value when the site builder picks
   * rem, and the result is measured against this schema on save and import.
   */
  public function testTheStoredDefaultsPassTheSchemaInEitherUnit(): void {
    $cases = [
      'overlay_search__content_max_width' => ApexOverlaySearchDefaults::CONTENT_MAX_WIDTH_VALUE,
      'overlay_search__content_max_height' => ApexOverlaySearchDefaults::CONTENT_MAX_HEIGHT_VALUE,
      'overlay_search__content_margin_top' => ApexOverlaySearchDefaults::CONTENT_MARGIN_TOP_VALUE,
    ];

    foreach ($cases as $name => $px) {
      if (!is_string($name)) {
        continue;
      }
      $declared = $this->schema[$name . '_value']['constraints']['Range'];
      $range = ApexOverlaySearchDefaults::dimensionRange($name);
      $rem = $px / $range->rootPx;

      foreach ([$px, $rem] as $value) {
        self::assertGreaterThanOrEqual((float) $declared['min'], $value);
        self::assertLessThanOrEqual((float) $declared['max'], $value);
      }
    }
  }

  /**
   * Data provider listing the unit settings.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function unitSettingsProvider(): array {
    return [
      'max_width' => ['overlay_search__content_max_width_unit'],
      'max_height' => ['overlay_search__content_max_height_unit'],
      'margin_top' => ['overlay_search__content_margin_top_unit'],
    ];
  }

  /**
   * Data provider mapping each setting to its owner constant.
   *
   * @return array<string, array{string, mixed}>
   *   Test cases.
   */
  public static function defaultsProvider(): array {
    return [
      'use_default_trigger' => [
        'overlay_search__use_default_trigger',
        ApexOverlaySearchDefaults::USE_DEFAULT_TRIGGER,
      ],
      'custom_triggers' => [
        'overlay_search__custom_triggers',
        ApexOverlaySearchDefaults::CUSTOM_TRIGGERS,
      ],
      'trigger_svg' => [
        'overlay_search__trigger_svg',
        ApexOverlaySearchDefaults::TRIGGER_SVG,
      ],
      'animation_duration' => [
        'overlay_search__animation_duration',
        ApexOverlaySearchDefaults::ANIMATION_DURATION,
      ],
      'close_on_escape' => [
        'overlay_search__close_on_escape',
        ApexOverlaySearchDefaults::CLOSE_ON_ESCAPE,
      ],
      'close_on_outside_click' => [
        'overlay_search__close_on_outside_click',
        ApexOverlaySearchDefaults::CLOSE_ON_OUTSIDE_CLICK,
      ],
      'focus_trap' => [
        'overlay_search__focus_trap',
        ApexOverlaySearchDefaults::FOCUS_TRAP,
      ],
      'announce_to_screen_readers' => [
        'overlay_search__announce_to_screen_readers',
        ApexOverlaySearchDefaults::ANNOUNCE_TO_SCREEN_READERS,
      ],
      'return_focus_on_close' => [
        'overlay_search__return_focus_on_close',
        ApexOverlaySearchDefaults::RETURN_FOCUS_ON_CLOSE,
      ],
      'auto_focus_input' => [
        'overlay_search__auto_focus_input',
        ApexOverlaySearchDefaults::AUTO_FOCUS_INPUT,
      ],
      'content_max_width_value' => [
        'overlay_search__content_max_width_value',
        ApexOverlaySearchDefaults::CONTENT_MAX_WIDTH_VALUE,
      ],
      'content_max_width_unit' => [
        'overlay_search__content_max_width_unit',
        ApexOverlaySearchDefaults::CONTENT_MAX_WIDTH_UNIT,
      ],
      'content_max_height_value' => [
        'overlay_search__content_max_height_value',
        ApexOverlaySearchDefaults::CONTENT_MAX_HEIGHT_VALUE,
      ],
      'content_max_height_unit' => [
        'overlay_search__content_max_height_unit',
        ApexOverlaySearchDefaults::CONTENT_MAX_HEIGHT_UNIT,
      ],
      'content_margin_top_value' => [
        'overlay_search__content_margin_top_value',
        ApexOverlaySearchDefaults::CONTENT_MARGIN_TOP_VALUE,
      ],
      'content_margin_top_unit' => [
        'overlay_search__content_margin_top_unit',
        ApexOverlaySearchDefaults::CONTENT_MARGIN_TOP_UNIT,
      ],
      'z_index' => [
        'overlay_search__z_index',
        ApexOverlaySearchDefaults::Z_INDEX,
      ],
      'background_opacity' => [
        'overlay_search__background_opacity',
        ApexOverlaySearchDefaults::BACKGROUND_OPACITY,
      ],
    ];
  }

}
