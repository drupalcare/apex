<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

/**
 * Resolves the colors the active scheme paints into each region.
 *
 * For callers that report on the scheme server-side, such as a pattern
 * library printing each text-on-ground pair
 * (SchemeColorGeneratorInterface::contrastPairs()) with its ratio.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ActiveSchemeColorsResolverInterface {

  /**
   * The negotiated scheme's region colors for a theme.
   *
   * @param string|null $themeName
   *   The theme, or NULL for the active theme.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\ActiveSchemeColors
   *   The scheme id, its colors (NULL when they do not exist server-side)
   *   and the cacheability of both.
   */
  public function resolve(?string $themeName = NULL): ActiveSchemeColors;

}
