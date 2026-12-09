<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * Hands Selectify's color variables to the scheme, when Selectify is here.
 *
 * Selectify styles its widgets through custom properties with light-theme
 * defaults in `selectify-base.css`, so a `<select>` in a dark footer keeps
 * light chrome. This feeds Selectify's variables from the region variables
 * the scheme already resolved.
 *
 * Not a shared style sheet: signature and predefined YAML schemes are out of
 * scope (a signature scheme carries its own Selectify block), so the block is
 * written into each dynamic scheme's generated style sheet and is swept with
 * it.
 *
 * It must not be layered: Selectify uses no `@layer`, and un-layered CSS
 * beats layered at any specificity, so a layered block would be dead.
 *
 * Selectify's accent style sheets set these variables at (0,2,1); the selector
 * leads with `body` to reach (0,3,1). Since the block is only emitted when no
 * accent style sheet is attached, the only rule to outrank is
 * `selectify-base.css`'s `:root` (0,1,0); the `body` lead is kept in case the
 * gate widens. It yields to `body.selectify-color-disabled`, the site's own
 * off switch.
 *
 * The owner's accent choice wins and is the main gate: the block is emitted
 * only when Selectify itself would paint no accent, mirroring
 * `selectify/src/Hook/SelectifyHooks.php:221`:
 *
 * @code
 *   !empty($accent) && $accent !== 'none' && $accent_color_mode !== 'none'
 * @endcode
 *
 * Both keys matter; checking only the mode leaves a state where nothing
 * paints the widget. Selectify ships `accent_color_mode: light`, so on a site
 * that never touches that radio this block is silent; APEX colors the widgets
 * only once the owner picks "None".
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SelectifyBridgeCssServiceInterface {

  /**
   * Renders the Selectify variable block for a dynamic scheme.
   *
   * Takes no scheme data: every value is a `var()` against the region
   * variables, so it resolves per region at paint time.
   *
   * @return string
   *   The un-layered CSS block, or an empty string when Selectify is not
   *   installed — in which case nothing at all reaches the style sheet.
   */
  public function render(): string;

}
