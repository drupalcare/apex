<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Unit;

use Drupal\apex_region_backgrounds\RegionBackgroundsDefaults;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift for region background settings.
 *
 * The single source of truth for the behavior-neutral defaults is
 * RegionBackgroundsDefaults. Three sites derive from it: the
 * RegionBackgroundSettings value-object constructor, the read-defaults in
 * RegionBackgroundSettingsLoader, and the form-builder #default_value
 * fallbacks. This module has no config schema (settings are flat theme-
 * setting keys), so the guarded invariant is that a default-constructed
 * value object exposes exactly the canonical constants.
 *
 * @group apex_region_backgrounds
 */
#[Group('apex_region_backgrounds')]
final class RegionBackgroundsDefaultsDriftTest extends UnitTestCase {

  /**
   * The value-object default must equal its owner constant.
   *
   * @param string $property
   *   The value-object property name.
   * @param mixed $ownerConstant
   *   The canonical value from RegionBackgroundsDefaults.
   */
  #[DataProvider('defaultsProvider')]
  public function testValueObjectDefaultMatchesOwnerConstant(
    string $property,
    mixed $ownerConstant,
  ): void {
    $settings = new RegionBackgroundSettings('apex_page');
    self::assertSame(
      $ownerConstant,
      $settings->{$property},
      sprintf(
        'Ctor default for %s drifted from its owner constant.',
        $property,
      ),
    );
  }

  /**
   * Data provider mapping each property to its owner constant.
   *
   * @return array<string, array{string, int|string}>
   *   Test cases.
   */
  public static function defaultsProvider(): array {
    return [
      'colorOpacity' => [
        'colorOpacity',
        RegionBackgroundsDefaults::COLOR_OPACITY,
      ],
      'gradientAngle' => [
        'gradientAngle',
        RegionBackgroundsDefaults::GRADIENT_ANGLE,
      ],
      'gradientOpacity2' => [
        'gradientOpacity2',
        RegionBackgroundsDefaults::GRADIENT_OPACITY_2,
      ],
      'imageSize' => [
        'imageSize',
        RegionBackgroundsDefaults::IMAGE_SIZE,
      ],
      'imagePositionX' => [
        'imagePositionX',
        RegionBackgroundsDefaults::IMAGE_POSITION_X,
      ],
      'imagePositionY' => [
        'imagePositionY',
        RegionBackgroundsDefaults::IMAGE_POSITION_Y,
      ],
      'imageRepeat' => [
        'imageRepeat',
        RegionBackgroundsDefaults::IMAGE_REPEAT,
      ],
      'blendMode' => [
        'blendMode',
        RegionBackgroundsDefaults::BLEND_MODE,
      ],
    ];
  }

}
