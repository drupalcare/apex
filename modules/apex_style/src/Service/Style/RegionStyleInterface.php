<?php

declare(strict_types=1);

namespace Drupal\apex_style\Service\Style;

/**
 * Interface for region styling service.
 *
 * Provides methods for generating CSS variables and classes
 * for region border and styling features.
 *
 * @package Drupal\apex_style\Service\Style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionStyleInterface {

  /**
   * Border-style keywords a container border accepts.
   *
   * Five, not the nine CSS allows: the 3D keywords paint a bevel that reads as
   * a rendering fault, and `hidden` is `none` with collapse semantics no
   * container uses. getBorderStyleOptions() and the render path allowlist both
   * read this set, so the offered and accepted sets cannot drift.
   *
   * @var list<string>
   */
  public const BORDER_STYLES = ['none', 'solid', 'dashed', 'dotted', 'double'];

  /**
   * Gets the containers that support border styling.
   *
   * Derived from `apex.regions.yml` via RegionsProviderInterface.
   *
   * @return list<string>
   *   The container names (top, main, bottom, footer), in roster order.
   */
  public function getContainers(): array;

  /**
   * Gets each container mapped to the regions it contains.
   *
   * A pass-through to RegionsProviderInterface::getContainerRegions(), because
   * the EventSubscriber may only depend on core or same-module services.
   *
   * @return array<string, list<string>>
   *   Container name mapped to its region machine names, in roster order.
   */
  public function getRegionsByContainer(): array;

  /**
   * Gets the individual regions that sit in no container.
   *
   * A pass-through to RegionsProviderInterface::getStandaloneRegions().
   *
   * @return list<string>
   *   The standalone region machine names, in roster order.
   */
  public function getStandaloneRegions(): array;

  /**
   * Gets the border style options for form select fields.
   *
   * @return array<string, string|\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Array of border style options keyed by CSS value.
   */
  public function getBorderStyleOptions(): array;

  /**
   * Builds CSS string for all enabled container borders.
   *
   * Generates scoped CSS declarations for each container that has
   * border enabled. Output is intended for injection via a <style>
   * tag in <head>, NOT inline style attributes.
   *
   * @param string $themeName
   *   The theme machine name for reading settings.
   *
   * @return string
   *   Compressed CSS string (e.g.,
   *   "#top-container{--apex-region-border-width:2px;...}")
   *   or empty string if no borders are enabled.
   */
  public function buildBorderCss(string $themeName): string;

  /**
   * Checks whether any container has borders enabled.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if at least one container has border_on checked.
   */
  public function hasBorders(string $themeName): bool;

  /**
   * Gets all site regions that support CSS classes.
   *
   * @return array<int, string>
   *   Array of region machine names.
   */
  public function getSiteRegions(): array;

  /**
   * Gets the CSS classes for a region from theme settings.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return string
   *   The CSS classes string, or empty string if not set.
   */
  public function getRegionCssClasses(string $region): string;

  /**
   * Checks whether any region has non-default (center or right) alignment.
   *
   * @return bool
   *   TRUE if at least one region uses center or right alignment.
   */
  public function hasNonDefaultAlignment(): bool;

  /**
   * Checks whether any region has non-default vertical alignment.
   *
   * Vertical alignment values considered non-default are center and end.
   *
   * @return bool
   *   TRUE if at least one region uses center or end vertical alignment.
   */
  public function hasNonDefaultVerticalAlignment(): bool;

  /**
   * Gets the vertical alignment class for a region.
   *
   * Returns a BEM CSS class for non-default vertical alignment, or empty
   * string when the region uses the default start alignment.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return string
   *   The vertical alignment CSS class (e.g.,
   *   'apex-style-region-valign--center'),
   *   or empty string for default (start) alignment.
   */
  public function getRegionVerticalAlignment(string $region): string;

  /**
   * Gets the block alignment class for a region.
   *
   * Returns a BEM CSS class for non-default alignment, or empty string
   * when the region uses the default left alignment.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return string
   *   The alignment CSS class (e.g., 'apex-style-region-align--center'),
   *   or empty string for default (left) alignment.
   */
  public function getRegionAlignment(string $region): string;

  /**
   * Builds the CSS classes form field definition.
   *
   * @param string $region
   *   The region machine name.
   * @param string $label
   *   The region label.
   * @param string|null $theme
   *   The theme machine name. Required to get correct default value
   *   when editing theme settings.
   *
   * @return array<string, mixed>
   *   Form element render array.
   */
  public function buildCssClassesFormField(string $region, string $label, ?string $theme = NULL): array;

}
