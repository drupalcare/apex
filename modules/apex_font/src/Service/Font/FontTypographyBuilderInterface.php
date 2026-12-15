<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

/**
 * Interface for building per-font typography CSS.
 *
 * Reads the selected font's YAML definition and generates CSS custom
 * properties for optimal letter-spacing and line-height. This makes
 * each font display at its best without manual per-font CSS tuning.
 *
 * Generated variables:
 * - --apex-font-<slot> and --apex-font-<slot>-fallback: family and generic
 *   fallback of each selected font (global, heading, site-name, title,
 *   special), from the YAML `family` and `fallback` keys
 * - --apex-font-body-spacing: letter-spacing for body text
 * - --apex-font-heading-spacing: letter-spacing for headings
 * - --apex-font-site-name-spacing: letter-spacing for site name
 * - --apex-font-lh-adjust: line-height multiplier from x-height ratio
 *
 * It also writes the utility class of each selected font (`.<font-id>`).
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FontTypographyBuilderInterface {

  /**
   * Reference x-height ratio used as the baseline for line-height adjustment.
   *
   * This is the median x-height ratio of body-class fonts (readability A).
   * Fonts with higher ratios get tighter line-height; fonts with lower
   * ratios get more generous line-height.
   */
  public const REFERENCE_X_HEIGHT = 0.72;

  /**
   * Minimum line-height adjustment multiplier.
   *
   * Prevents line-height from being reduced too aggressively for fonts
   * with very tall x-heights.
   */
  public const LH_ADJUST_MIN = 0.92;

  /**
   * Maximum line-height adjustment multiplier.
   *
   * Prevents line-height from being increased too aggressively for fonts
   * with very short x-heights.
   */
  public const LH_ADJUST_MAX = 1.08;

  /**
   * Builds CSS string with per-font typography variables.
   *
   * Reads the currently selected fonts from theme settings, looks up
   * their YAML definitions, and generates a CSS string with :root
   * variable declarations for letter-spacing and line-height adjustment.
   *
   * @return string
   *   A CSS string containing :root variable declarations followed by the
   *   selected fonts' utility classes.
   *   Returns an empty string if no fonts are selected.
   */
  public function buildTypographyCss(): string;

}
