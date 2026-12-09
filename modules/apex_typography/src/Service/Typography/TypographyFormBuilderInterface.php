<?php

declare(strict_types=1);

namespace Drupal\apex_typography\Service\Typography;

/**
 * Interface for typography form builder service.
 *
 * Builds form elements for typography settings in theme configuration.
 *
 * @package Drupal\apex_typography\Service\Typography
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface TypographyFormBuilderInterface {

  /**
   * Builds the base font size px/rem dimension field.
   *
   * Rendered by the shared apex.form.dimension_field_builder against the
   * bounds ApexTypographyDefaults owns.
   *
   * @param float|int|null $defaultValue
   *   The default font size value, or NULL for
   *   ApexTypographyDefaults::GLOBAL_FONT_SIZE.
   * @param string|null $defaultUnit
   *   The default unit ('px' or 'rem'), or NULL for
   *   ApexTypographyDefaults::SIZE_UNIT.
   *
   * @return array<string, mixed>
   *   Form element array for the base font size field.
   */
  public function buildBaseFontSizeField(float|int|null $defaultValue = NULL, ?string $defaultUnit = NULL): array;

  /**
   * Builds the unitless line height field.
   *
   * Separate from the base font size field: it is unitless, so px/rem bounds
   * and conversion must not apply.
   *
   * @param float|null $defaultValue
   *   The default line height (unitless), or NULL for
   *   ApexTypographyDefaults::LINE_HEIGHT.
   *
   * @return array<string, mixed>
   *   Form element array for the line height field.
   */
  public function buildLineHeightField(?float $defaultValue = NULL): array;

  /**
   * Builds the site name small/large font sizes sharing one unit.
   *
   * Both sizes are stored against a single unit key, so they are rendered as
   * one dimension field group: changing the unit converts and clamps both.
   *
   * @param float|int|null $defaultSm
   *   Default value for small screen, or NULL for
   *   ApexTypographyDefaults::SITE_NAME_SM.
   * @param float|int|null $defaultLg
   *   Default value for large screen, or NULL for
   *   ApexTypographyDefaults::SITE_NAME_LG.
   * @param string|null $defaultUnit
   *   The default unit ('px' or 'rem'), or NULL for
   *   ApexTypographyDefaults::SIZE_UNIT.
   *
   * @return array<string, mixed>
   *   Form element array containing both sizes and the shared unit selector.
   */
  public function buildSiteNameFontSizeField(float|int|null $defaultSm = NULL, float|int|null $defaultLg = NULL, ?string $defaultUnit = NULL): array;

  /**
   * Builds the page title small/large font sizes sharing one unit.
   *
   * Both sizes are stored against a single unit key, so they are rendered as
   * one dimension field group: changing the unit converts and clamps both.
   *
   * @param float|int|null $defaultSm
   *   Default value for small screen, or NULL for
   *   ApexTypographyDefaults::TITLE_SM.
   * @param float|int|null $defaultLg
   *   Default value for large screen, or NULL for
   *   ApexTypographyDefaults::TITLE_LG.
   * @param string|null $defaultUnit
   *   The default unit ('px' or 'rem'), or NULL for
   *   ApexTypographyDefaults::SIZE_UNIT.
   *
   * @return array<string, mixed>
   *   Form element array containing both sizes and the shared unit selector.
   */
  public function buildPageTitleFontSizeField(float|int|null $defaultSm = NULL, float|int|null $defaultLg = NULL, ?string $defaultUnit = NULL): array;

  /**
   * Builds the node date format select field.
   *
   * @param string|null $defaultValue
   *   The default date format, or NULL for
   *   ApexTypographyDefaults::DATE_FORMAT.
   *
   * @return array<string, mixed>
   *   Form element array for the date format select field.
   */
  public function buildDateFormatSelect(?string $defaultValue = NULL): array;

}
