<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Service\RegionBackground;

use Drupal\apex_region_backgrounds\RegionBackgroundsDefaults as Defaults;
use Drupal\Component\Utility\Color;

/**
 * Immutable value object holding one region's background settings.
 *
 * @package Drupal\apex_region_backgrounds\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final readonly class RegionBackgroundSettings {

  /**
   * Constructs a RegionBackgroundSettings value object.
   *
   * @param string $regionId
   *   The machine name of the region.
   * @param string $colorHex
   *   Base / gradient-stop-1 color hex (`#RRGGBB`) or empty.
   * @param int $colorOpacity
   *   Base / gradient-stop-1 opacity percent (0..100).
   * @param bool $gradientOn
   *   TRUE when the "Create gradient" checkbox is checked.
   * @param int $gradientAngle
   *   Gradient angle in degrees (0..360).
   * @param string $gradientColor2
   *   Gradient stop 2 hex, or empty string.
   * @param int $gradientOpacity2
   *   Gradient stop 2 opacity percent (0..100).
   * @param string $imageFileUri
   *   Stream-wrapper URI of the uploaded image, or empty string.
   * @param string $imageSize
   *   CSS background-size token (`cover`, `contain`, `auto`).
   * @param int $imagePositionX
   *   Horizontal focal point percent (0..100).
   * @param int $imagePositionY
   *   Vertical focal point percent (0..100).
   * @param string $imageRepeat
   *   CSS background-repeat token.
   * @param string $blendMode
   *   CSS background-blend-mode token.
   */
  public function __construct(
    public string $regionId,
    public string $colorHex = '',
    public int $colorOpacity = Defaults::COLOR_OPACITY,
    public bool $gradientOn = FALSE,
    public int $gradientAngle = Defaults::GRADIENT_ANGLE,
    public string $gradientColor2 = '',
    public int $gradientOpacity2 = Defaults::GRADIENT_OPACITY_2,
    public string $imageFileUri = '',
    public string $imageSize = Defaults::IMAGE_SIZE,
    public int $imagePositionX = Defaults::IMAGE_POSITION_X,
    public int $imagePositionY = Defaults::IMAGE_POSITION_Y,
    public string $imageRepeat = Defaults::IMAGE_REPEAT,
    public string $blendMode = Defaults::BLEND_MODE,
  ) {}

  /**
   * Returns TRUE when a background color is configured.
   */
  public function hasColor(): bool {
    return self::isValidHex($this->colorHex);
  }

  /**
   * Returns TRUE when the color paints as a solid (opaque) layer.
   *
   * Gated on ::hasGradient() (whether a gradient is actually drawn), not the
   * raw `$gradientOn` toggle: ::hasGradient() also requires two valid stops,
   * so with the box ticked but no second color all three color predicates
   * would be false and `RegionBackgroundCssService::buildDeclarations()`
   * would blank the region. An incomplete gradient simply does nothing.
   */
  public function hasSolidColor(): bool {
    return $this->hasColor()
      && !$this->hasGradient()
      && $this->colorOpacity >= 100;
  }

  /**
   * Returns TRUE when the color paints as a semi-transparent overlay.
   *
   * Gated on ::hasGradient() rather than the raw `$gradientOn` toggle, for
   * the reason spelled out on ::hasSolidColor().
   */
  public function hasColorOverlay(): bool {
    return $this->hasColor()
      && !$this->hasGradient()
      && $this->colorOpacity < 100;
  }

  /**
   * Returns TRUE when a two-stop gradient is configured.
   */
  public function hasGradient(): bool {
    return $this->gradientOn
      && self::isValidHex($this->colorHex)
      && self::isValidHex($this->gradientColor2);
  }

  /**
   * Returns TRUE when a background image is configured.
   */
  public function hasImage(): bool {
    return $this->imageFileUri !== '';
  }

  /**
   * Returns TRUE when any paintable layer is configured.
   */
  public function hasAny(): bool {
    return $this->hasColor()
      || $this->hasGradient()
      || $this->hasImage();
  }

  /**
   * Returns the color opacity as a 0..1 alpha value.
   */
  public function colorAlpha(): float {
    return max(0, min(100, $this->colorOpacity)) / 100.0;
  }

  /**
   * Returns the second gradient stop opacity as a 0..1 alpha value.
   */
  public function gradientAlpha2(): float {
    return max(0, min(100, $this->gradientOpacity2)) / 100.0;
  }

  /**
   * Returns TRUE when the given string is a valid 6-digit hex color.
   *
   * Delegates hex-digit validation to core Color::validateHex() (Drupal
   * core first) rather than hand-rolling the character class, while keeping
   * this module's `#RRGGBB` contract — a leading '#' and exactly six digits —
   * that the downstream CSS builder assumes when interpolating the value.
   *
   * @param string $value
   *   The value to check.
   *
   * @return bool
   *   TRUE when the value matches the `#RRGGBB` pattern.
   */
  private static function isValidHex(string $value): bool {
    return strlen($value) === 7
      && str_starts_with($value, '#')
      && Color::validateHex($value);
  }

}
