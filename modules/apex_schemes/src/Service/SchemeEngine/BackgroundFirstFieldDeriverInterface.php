<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * Derives the 14 foreground fields per region against a real background.
 *
 * Background-first: every region's `background` is the anchor and every
 * other field is computed against it. Brand fields (heading, link,
 * button_bg) resolve their own palette seed; body text takes the
 * opposite-band ink seed's hue and chroma with lightness solved against the
 * ground; the remaining neutrals step off the background's OKLCH. WCAG 4.5:1
 * holds on every text-vs-surface pair by construction.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface BackgroundFirstFieldDeriverInterface {

  /**
   * Derives the 14 non-background fields for a region.
   *
   * The background is passed as a list of stops so gradient
   * backgrounds can be derived against properly: stops-aware
   * primitives ensure foregrounds clear 4.5:1 contrast against EVERY
   * stop (worst-case wins). Flat backgrounds pass a single-element
   * list.
   *
   * @param array<int, string> $backgroundStops
   *   1-2 hex values describing the region surface. For flat
   *   backgrounds pass `[$hex]`; for two-stop linear gradients
   *   pass `[$stopA, $stopB]`. The first element is treated as the
   *   "fallback" surface for non-text derivations (border,
   *   form_background, hover shifts).
   * @param array<string, string> $palette
   *   The 5-color brand palette: primary, secondary, accent,
   *   ink_light, ink_dark.
   * @param string|null $regionRole
   *   Region role from apex.regions.yml (e.g. 'branding',
   *   'navigation_bar'). Informational: the role alone cannot say whether
   *   the region is faded, which also needs the ground set.
   * @param bool $regionFades
   *   TRUE when the region is painted as a fade, which makes the menu ground
   *   `transparent`. Ask SchemeGradientCssService::fadesRole(), the owner of
   *   the role list; the caller passes one stop, so a stop count cannot
   *   detect a gradient.
   *
   * @return array<string, string>
   *   Field id => hex map. Keys: text, heading, border,
   *   form_background, link, link_hover, menu_link_text,
   *   menu_link_text_hover, menu_link_bg, menu_link_bg_hover,
   *   button_text, button_text_hover, button_bg, button_bg_hover.
   */
  public function deriveFields(
    array $backgroundStops,
    array $palette,
    ?string $regionRole,
    bool $regionFades = FALSE,
  ): array;

}
