<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

/**
 * Interface for reading performance-related theme settings.
 *
 * Provides typed access to all performance feature toggles and their
 * configuration values from theme settings.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PerformanceSettingsReaderInterface {

  /**
   * Checks whether the content-visibility CSS optimization is enabled.
   *
   * When enabled, off-screen regions use `content-visibility: auto` to defer
   * rendering until they enter the viewport.
   *
   * @return bool
   *   TRUE if content-visibility optimization is enabled, FALSE otherwise.
   */
  public function isContentVisibilityEnabled(): bool;

  /**
   * Checks whether automatic sizes attribute generation is enabled.
   *
   * When enabled, responsive images receive a computed `sizes` attribute
   * based on their layout context.
   *
   * @return bool
   *   TRUE if automatic sizes generation is enabled, FALSE otherwise.
   */
  public function isSizesAutoEnabled(): bool;

  /**
   * Checks whether speculation rules for prefetching/prerendering are enabled.
   *
   * @return bool
   *   TRUE if speculation rules are enabled, FALSE otherwise.
   */
  public function isSpeculationRulesEnabled(): bool;

  /**
   * Gets the speculation mode (prefetch or prerender).
   *
   * @return string
   *   The speculation mode, either 'prefetch' or 'prerender'.
   */
  public function getSpeculationMode(): string;

  /**
   * Gets the speculation eagerness level.
   *
   * @return string
   *   The eagerness level: 'conservative', 'moderate', or 'eager'.
   */
  public function getSpeculationEagerness(): string;

  /**
   * Gets URL patterns to exclude from speculation rules.
   *
   * @return string
   *   A newline-separated string of URL patterns to exclude from speculation.
   */
  public function getSpeculationExcludePatterns(): string;

  /**
   * Checks whether resource hints (preconnect/dns-prefetch) are enabled.
   *
   * @return bool
   *   TRUE if resource hints are enabled, FALSE otherwise.
   */
  public function isResourceHintsEnabled(): bool;

  /**
   * Gets the origins for resource hint link elements.
   *
   * @return string
   *   A newline-separated string of origin URLs for preconnect/dns-prefetch.
   */
  public function getResourceHintOrigins(): string;

  /**
   * Checks whether font metric overrides are enabled.
   *
   * When enabled, fallback @font-face declarations include size-adjust,
   * ascent-override, and descent-override to minimize layout shift.
   *
   * @return bool
   *   TRUE if font metric overrides are enabled, FALSE otherwise.
   */
  public function isFontMetricOverridesEnabled(): bool;

  /**
   * Checks whether embed facade (lite embeds) optimization is enabled.
   *
   * When enabled, third-party embeds are replaced with lightweight
   * facade elements that load on interaction.
   *
   * @return bool
   *   TRUE if embed facades are enabled, FALSE otherwise.
   */
  public function isEmbedFacadesEnabled(): bool;

  /**
   * Checks whether YouTube embed facades are enabled.
   *
   * @return bool
   *   TRUE if YouTube facade replacement is enabled, FALSE otherwise.
   */
  public function isEmbedFacadesYoutubeEnabled(): bool;

  /**
   * Checks whether Vimeo embed facades are enabled.
   *
   * @return bool
   *   TRUE if Vimeo facade replacement is enabled, FALSE otherwise.
   */
  public function isEmbedFacadesVimeoEnabled(): bool;

  /**
   * Gets custom CSS selectors for additional embed facade targets.
   *
   * @return string
   *   A comma-separated string of CSS selectors for custom embed elements.
   */
  public function getEmbedFacadesCustomSelector(): string;

  /**
   * Gets the facade display mode for embed facades.
   *
   * @return string
   *   The display mode: 'thumbnail', 'thumbnail_logo', 'logo', or 'play'.
   */
  public function getEmbedFacadesDisplay(): string;

  /**
   * Gets the play button style for embed facades.
   *
   * @return string
   *   The play button style: 'provider' for branded icons or 'minimal'
   *   for a neutral play button on all providers.
   */
  public function getEmbedFacadesPlayStyle(): string;

}
