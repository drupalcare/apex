<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

use Drupal\apex_form\ApexFormDefaults;

/**
 * Interface for form elements settings form builder.
 *
 * Builds the admin form fields for configuring form element styling
 * (border width, border style, border radius, padding).
 *
 * The resolved values map to the theme's existing CSS custom properties:
 *   --apex-form-border-width, --apex-form-border-style,
 *   --apex-form-radius, --apex-form-padding-x, --apex-form-padding-y.
 *
 * @package Drupal\apex_form\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FormElementsFormBuilderInterface {

  /**
   * Default border width in pixels.
   */
  public const DEFAULT_BORDER_WIDTH = ApexFormDefaults::BORDER_WIDTH;

  /**
   * Default border width unit.
   */
  public const DEFAULT_BORDER_WIDTH_UNIT = ApexFormDefaults::UNIT;

  /**
   * Default border style.
   */
  public const DEFAULT_BORDER_STYLE = ApexFormDefaults::BORDER_STYLE;

  /**
   * Default border radius in pixels.
   */
  public const DEFAULT_BORDER_RADIUS = ApexFormDefaults::BORDER_RADIUS;

  /**
   * Default border radius unit.
   */
  public const DEFAULT_BORDER_RADIUS_UNIT = ApexFormDefaults::UNIT;

  /**
   * Default padding-x (inline) in pixels.
   */
  public const DEFAULT_PADDING_X = ApexFormDefaults::PADDING_INLINE;

  /**
   * Default padding-x unit.
   */
  public const DEFAULT_PADDING_X_UNIT = ApexFormDefaults::UNIT;

  /**
   * Default padding-y (block) in pixels.
   */
  public const DEFAULT_PADDING_Y = ApexFormDefaults::PADDING_BLOCK;

  /**
   * Default padding-y unit.
   */
  public const DEFAULT_PADDING_Y_UNIT = ApexFormDefaults::UNIT;

  /**
   * Builds the form elements styling fieldset.
   *
   * Creates the auto toggle and all dimension/style fields for
   * configuring form element borders and padding.
   *
   * @param string $themeName
   *   The theme machine name for retrieving saved settings.
   *
   * @return array<string, mixed>
   *   A render array containing the complete form elements fieldset.
   */
  public function buildFormElementsFieldset(string $themeName): array;

  /**
   * Resolves the effective CSS values for form element styling.
   *
   * Only called when auto mode is off.
   *
   * @param string $themeName
   *   The theme machine name for retrieving saved settings.
   *
   * @return array{border_width: string, border_style: string, border_radius: string, padding_x: string, padding_y: string}
   *   Array with keys matching the theme's CSS custom properties:
   *   - border_width: (string) e.g., '1px' → --apex-form-border-width
   *   - border_style: (string) e.g., 'solid' → --apex-form-border-style
   *   - border_radius: (string) e.g., '4px' → --apex-form-radius
   *   - padding_x: (string) e.g., '12px' → --apex-form-padding-x
   *   - padding_y: (string) e.g., '8px' → --apex-form-padding-y
   */
  public function resolveValues(string $themeName): array;

  /**
   * Whether float labels are switched on for a theme.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE when the float-label behavior should be attached.
   */
  public function isFloatLabelOn(string $themeName): bool;

  /**
   * Checks if auto mode is enabled for form element styling.
   *
   * When on, the theme's fluid tokens apply and no overrides are injected.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if auto mode is on, FALSE if manual override.
   */
  public function isAutoOn(string $themeName): bool;

  /**
   * Builds the message colors fieldset with 4 color picker fields.
   *
   * Color fields for error, warning, status and info messages, always
   * visible (not gated by auto mode).
   *
   * @param string $themeName
   *   The theme machine name for retrieving saved settings.
   *
   * @return array<string, mixed>
   *   A render array containing the message colors fieldset.
   */
  public function buildMessageColorsFieldset(string $themeName): array;

}
