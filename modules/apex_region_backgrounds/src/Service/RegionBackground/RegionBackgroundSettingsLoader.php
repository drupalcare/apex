<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Service\RegionBackground;

use Drupal\apex_region_backgrounds\RegionBackgroundsDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Default implementation of the settings loader.
 *
 * Reads flat-key theme settings via the core theme settings provider —
 * the same pattern `apex_color` uses for its `color__{region}_{attr}`
 * keys. The key namespace is `region_backgrounds__{region}__{property}`.
 *
 * The supported region list is a hardcoded constant rather than a
 * runtime discovery so a rename or removal in `apex.regions.yml`
 * fails loudly during code review instead of silently skipping
 * regions at runtime.
 *
 * @package Drupal\apex_region_backgrounds\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionBackgroundSettingsLoader implements RegionBackgroundSettingsLoaderInterface {

  /**
   * Top-level regions that deliberately get NO background settings.
   *
   * `overlay_login` hosts the Login Overlay block and nothing else, and that
   * block owns the overlay's appearance in its own configuration
   * (`overlay_color`, `overlay_opacity`, `panel_max_width`, `z_index`), so a
   * Backgrounds tab would be a second source of truth. The exclusion makes
   * any leftover value inert.
   *
   * `overlay_search` keeps its tab: that region is general purpose and may
   * hold search or any other blocks, so nothing else owns its background.
   *
   * This is the only sanctioned departure from the derivation rule below;
   * RegionRosterDriftTest subtracts exactly this list.
   *
   * @var array<int, string>
   */
  /**
   * The prefix every key this module stores starts with.
   *
   * `{module suffix}__`, the same derivation SettingsKeyPrefix applies to
   * every other APEX module.
   */
  public const KEY_PREFIX = 'region_backgrounds__';

  public const EXCLUDED_REGIONS = [
    'overlay_login',
  ];

  /**
   * Regions that get a Backgrounds tab.
   *
   * Matches the accordions built by
   * `Drupal\apex_theme_settings\Service\Settings\RegionFormStructureBuilder`:
   * every `type: wrapper` or standalone `type: individual` with
   * `group: null` that has a `shell_outer` layer, plus `apex_page`, MINUS
   * self::EXCLUDED_REGIONS.
   *
   * @var array<int, string>
   */
  public const SUPPORTED_REGIONS = [
    'apex_page',
    'overlay_search',
    'highlight',
    'header',
    'nav_primary',
    'nav_offcanvas',
    'hero',
    'top_container',
    'messages',
    'title',
    'breadcrumb',
    'content_above',
    'main_container',
    'content_below',
    'bottom_container',
    'footer_container',
    'nav_footer',
    'copyright',
  ];

  /**
   * Allowed CSS `background-size` tokens.
   *
   * @var array<int, string>
   */
  public const ALLOWED_SIZE = ['cover', 'contain', 'auto'];

  /**
   * Allowed CSS `background-repeat` tokens.
   *
   * @var array<int, string>
   */
  public const ALLOWED_REPEAT = [
    'no-repeat',
    'repeat',
    'repeat-x',
    'repeat-y',
  ];

  /**
   * Allowed CSS `background-blend-mode` tokens.
   *
   * Curated subset of the full 16-value spec; esoteric modes (difference,
   * exclusion, hard-light, color-dodge, color-burn) are excluded.
   *
   * @var array<int, string>
   */
  public const ALLOWED_BLEND_MODE = [
    'normal',
    'multiply',
    'screen',
    'overlay',
    'soft-light',
    'luminosity',
    'color',
  ];

  /**
   * Constructs a RegionBackgroundSettingsLoader.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function supportedRegionIds(): array {
    return self::SUPPORTED_REGIONS;
  }

  /**
   * {@inheritdoc}
   */
  public function load(
    string $regionId,
    string $themeName,
  ): RegionBackgroundSettings {
    return new RegionBackgroundSettings(
      regionId: $regionId,
      colorHex: $this->readString(
        $regionId,
        'color_hex',
        $themeName,
      ),
      colorOpacity: $this->readPercent(
        $regionId,
        'color_opacity',
        $themeName,
        RegionBackgroundsDefaults::COLOR_OPACITY,
      ),
      gradientOn: $this->readBool(
        $regionId,
        'gradient_on',
        $themeName,
      ),
      gradientAngle: $this->readInt(
        $regionId,
        'gradient_angle',
        $themeName,
        RegionBackgroundsDefaults::GRADIENT_ANGLE,
        0,
        360,
      ),
      gradientColor2: $this->readString(
        $regionId,
        'gradient_color_2',
        $themeName,
      ),
      gradientOpacity2: $this->readPercent(
        $regionId,
        'gradient_opacity_2',
        $themeName,
        RegionBackgroundsDefaults::GRADIENT_OPACITY_2,
      ),
      imageFileUri: $this->readString(
        $regionId,
        'image_file_uri',
        $themeName,
      ),
      imageSize: $this->readEnum(
        $regionId,
        'image_size',
        $themeName,
        self::ALLOWED_SIZE,
        RegionBackgroundsDefaults::IMAGE_SIZE,
      ),
      imagePositionX: $this->readPercent(
        $regionId,
        'image_position_x',
        $themeName,
        RegionBackgroundsDefaults::IMAGE_POSITION_X,
      ),
      imagePositionY: $this->readPercent(
        $regionId,
        'image_position_y',
        $themeName,
        RegionBackgroundsDefaults::IMAGE_POSITION_Y,
      ),
      imageRepeat: $this->readEnum(
        $regionId,
        'image_repeat',
        $themeName,
        self::ALLOWED_REPEAT,
        RegionBackgroundsDefaults::IMAGE_REPEAT,
      ),
      blendMode: $this->readEnum(
        $regionId,
        'blend_mode',
        $themeName,
        self::ALLOWED_BLEND_MODE,
        RegionBackgroundsDefaults::BLEND_MODE,
      ),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function loadAll(string $themeName): array {
    $out = [];
    foreach (self::SUPPORTED_REGIONS as $regionId) {
      $out[$regionId] = $this->load($regionId, $themeName);
    }
    return $out;
  }

  /**
   * Reads a string theme setting.
   *
   * @param string $regionId
   *   Region id.
   * @param string $property
   *   The flat-key property suffix.
   * @param string $themeName
   *   The theme to read from.
   *
   * @return string
   *   Trimmed string value or empty string when unset.
   */
  private function readString(
    string $regionId,
    string $property,
    string $themeName,
  ): string {
    $value = $this->themeSettingsProvider->getSetting(
      self::settingKey($regionId, $property),
      $themeName,
    );
    return is_string($value) ? trim($value) : '';
  }

  /**
   * Reads a boolean theme setting.
   *
   * @param string $regionId
   *   Region id.
   * @param string $property
   *   The flat-key property suffix.
   * @param string $themeName
   *   The theme to read from.
   *
   * @return bool
   *   Boolean cast of the value, FALSE by default.
   */
  private function readBool(
    string $regionId,
    string $property,
    string $themeName,
  ): bool {
    $value = $this->themeSettingsProvider->getSetting(
      self::settingKey($regionId, $property),
      $themeName,
    );
    return (bool) $value;
  }

  /**
   * Reads an integer theme setting, clamped to the given bounds.
   *
   * @param string $regionId
   *   Region id.
   * @param string $property
   *   The flat-key property suffix.
   * @param string $themeName
   *   The theme to read from.
   * @param int $default
   *   Default value when unset.
   * @param int $min
   *   Minimum allowed value (inclusive).
   * @param int $max
   *   Maximum allowed value (inclusive).
   *
   * @return int
   *   The clamped integer value.
   */
  private function readInt(
    string $regionId,
    string $property,
    string $themeName,
    int $default,
    int $min,
    int $max,
  ): int {
    $value = $this->themeSettingsProvider->getSetting(
      self::settingKey($regionId, $property),
      $themeName,
    );
    if ($value === NULL || $value === '') {
      return $default;
    }
    $int = (int) $value;
    return max($min, min($max, $int));
  }

  /**
   * Reads a percent integer (0..100).
   *
   * @param string $regionId
   *   Region id.
   * @param string $property
   *   The flat-key property suffix.
   * @param string $themeName
   *   The theme to read from.
   * @param int $default
   *   Default value when unset.
   *
   * @return int
   *   The clamped 0..100 integer.
   */
  private function readPercent(
    string $regionId,
    string $property,
    string $themeName,
    int $default,
  ): int {
    return $this->readInt(
      $regionId,
      $property,
      $themeName,
      $default,
      0,
      100,
    );
  }

  /**
   * Reads an enum string theme setting.
   *
   * @param string $regionId
   *   Region id.
   * @param string $property
   *   The flat-key property suffix.
   * @param string $themeName
   *   The theme to read from.
   * @param array<int, string> $allowed
   *   The allowed string values.
   * @param string $default
   *   Default value when unset or out of range.
   *
   * @return string
   *   The stored value when valid, else the default.
   */
  private function readEnum(
    string $regionId,
    string $property,
    string $themeName,
    array $allowed,
    string $default,
  ): string {
    $value = $this->readString($regionId, $property, $themeName);
    return in_array($value, $allowed, TRUE) ? $value : $default;
  }

  /**
   * Builds a flat-key name for one region / property pair.
   *
   * @param string $regionId
   *   Region id.
   * @param string $property
   *   Property suffix.
   *
   * @return string
   *   The full setting key, e.g. `region_backgrounds__header__color_hex`.
   */
  public static function settingKey(
    string $regionId,
    string $property,
  ): string {
    return self::KEY_PREFIX . $regionId . '__' . $property;
  }

}
