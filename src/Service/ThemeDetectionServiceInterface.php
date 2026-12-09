<?php

declare(strict_types=1);

namespace Drupal\apex\Service;

/**
 * Interface for Theme Detection Service.
 *
 * This service detects if the active theme is APEX or any descendant
 * (sub-theme, sub-sub-theme, etc.) and provides hierarchy information.
 *
 * @package Drupal\apex\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ThemeDetectionServiceInterface {

  /**
   * Check if the active theme is APEX or any APEX descendant.
   *
   * This checks the entire theme hierarchy to see if 'apex_theme' appears
   * anywhere in the chain (as the active theme itself, or as a base theme
   * at any level).
   *
   * @return bool
   *   TRUE if active theme is APEX or has apex_theme as a base theme at any
   *   level.
   *
   * @example
   * @code
   * // If active theme is 'apex_theme' → TRUE
   * // If active theme is 'my_theme' based on 'apex_theme' → TRUE
   * // If active theme is 'my_subtheme' based on 'my_theme' based on 'apex_theme' → TRUE
   * // If active theme is 'bartik' → FALSE
   * @endcode
   */
  public function isApexTheme(): bool;

  /**
   * Check if a specific theme is APEX or a APEX descendant.
   *
   * @param string $themeName
   *   The theme machine name to check.
   *
   * @return bool
   *   TRUE if the specified theme is APEX or has apex_theme as a base theme.
   */
  public function isApexBasedTheme(string $themeName): bool;

  /**
   * Get the depth of APEX in the active theme's hierarchy.
   *
   * Returns how many levels deep APEX is in the theme inheritance chain:
   * - 0 = Active theme IS 'apex_theme'
   * - 1 = Active theme is direct child of 'apex_theme'
   * - 2 = Active theme is grandchild of 'apex_theme'
   * - etc.
   * - NULL = APEX is not in the hierarchy.
   *
   * @return int|null
   *   The depth level, or NULL if not a APEX-based theme.
   *
   * @example
   * @code
   * // Active theme: apex_theme → 0
   * // Active theme: my_theme (base: apex_theme) → 1
   * // Active theme: my_subtheme (base: my_theme, base: apex_theme) → 2
   * @endcode
   */
  public function getApexThemeDepth(): ?int;

  /**
   * Get the complete theme hierarchy for the active theme.
   *
   * Returns an array of theme names from the active theme up to the
   * root base theme, in order.
   *
   * @return list<string>
   *   Array of theme machine names, ordered from active to root.
   *   First element is always the active theme.
   *
   * @example
   * @code
   * // Active theme: my_subtheme (base: my_theme, base: apex_theme)
   * // Returns: ['my_subtheme', 'my_theme', 'apex_theme']
   * @endcode
   */
  public function getThemeHierarchy(): array;

  /**
   * Get the active theme name.
   *
   * @return string
   *   The machine name of the currently active theme.
   */
  public function getActiveThemeName(): string;

  /**
   * Get the APEX base theme name if it exists in hierarchy.
   *
   * If the active theme is APEX-based, this returns 'apex_theme'.
   * Useful for future-proofing if APEX ever has its own base theme.
   *
   * @return string|null
   *   The base APEX theme name, or NULL if not APEX-based.
   */
  public function getApexBaseThemeName(): ?string;

  /**
   * Clear the internal cache.
   *
   * Forces re-detection of theme hierarchy on next call.
   * Should be called if theme is changed programmatically.
   *
   * @return void
   *   This method returns nothing.
   */
  public function clearCache(): void;

}
