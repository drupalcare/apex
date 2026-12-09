<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\apex_color\Service\Color\ColorUtilityInterface;

/**
 * Computes the 14 foreground fields per region from its background.
 *
 * Primitives:
 * - brandRole resolves one seed against the background, nudging it via
 *   `ColorUtility::ensureContrast` when it fails the ratio; it never borrows
 *   another role's seed.
 * - deriveInkText takes the opposite-band ink seed's hue and chroma and
 *   solves lightness against the region's ground (`L = 0.45` light, `0.90`
 *   dark), with a contrast fallback.
 * - shiftLightness is an OKLCH lightness shift, darker on light grounds and
 *   lighter on dark ones.
 * - Buttons resolve `button_bg` from the accent, then `button_text` against
 *   the chosen `button_bg`.
 *
 * Field intent map (one seed, one job):
 *
 *   text                  → deriveInkText(opposite-band ink)
 *   heading               → brandRole(primary)
 *   link                  → brandRole(secondary)
 *   link_hover            → deriveHoverState(link)
 *   border                → shiftLightness(±0.08)
 *   form_background       → shiftLightness(±0.04)
 *   menu_link_text        → inherit text
 *   menu_link_text_hover  → brandRole(secondary) vs menu_link_bg_hover
 *   menu_link_bg          → background (literal — no transparent)
 *   menu_link_bg_hover    → shiftLightness(±0.06)
 *   button_bg             → brandRole(accent)
 *   button_text           → highContrastAgainst(button_bg)
 *   button_bg_hover       → shiftLightness(button_bg, ±0.05)
 *   button_text_hover     → highContrastAgainst(button_bg_hover)
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BackgroundFirstFieldDeriver implements BackgroundFirstFieldDeriverInterface {

  /**
   * Minimum WCAG AA contrast for normal text.
   */
  private const MIN_CONTRAST = 4.5;

  /**
   * OKLCH lightness threshold dividing "light" from "dark" backgrounds.
   */
  private const LIGHT_THRESHOLD = 0.5;

  /**
   * Soft body-ink OKLCH lightness on a light background.
   *
   * About `#545454` on a neutral light canvas. The contrast fallback darkens
   * it only where it cannot clear 4.5:1.
   */
  private const TEXT_L_ON_LIGHT = 0.45;

  /**
   * Soft body-ink OKLCH lightness on a dark background.
   */
  private const TEXT_L_ON_DARK = 0.90;

  /**
   * Largest chroma an ink seed may carry into body text.
   *
   * The site builder types the ink seeds by hand; without a cap a vivid one
   * would paint every paragraph in a brand color. 0.03 is the top of the
   * range the shipped palettes use, so none is changed. Raising it is a
   * design decision.
   */
  private const INK_MAX_CHROMA = 0.03;

  /**
   * Constructs a BackgroundFirstFieldDeriver.
   *
   * @param \Drupal\apex_schemes\Service\SchemeEngine\OklchConverterInterface $converter
   *   OKLCH ↔ hex conversion service.
   * @param \Drupal\apex_color\Service\Color\ColorUtilityInterface $colorUtility
   *   WCAG contrast math + nudging.
   */
  public function __construct(
    private readonly OklchConverterInterface $converter,
    private readonly ColorUtilityInterface $colorUtility,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function deriveFields(
    array $backgroundStops,
    array $palette,
    ?string $regionRole,
    bool $regionFades = FALSE,
  ): array {
    // The caller decides `$regionFades` (it needs the ground set); the role
    // list stays owned by SchemeGradientCssService::fadesRole().
    unset($regionRole);
    if ($backgroundStops === []) {
      $backgroundStops = ['#ffffff'];
    }
    $fallback = (string) ($backgroundStops[0] ?? '#ffffff');
    $bgIsLight = $this->isLight($fallback);

    $primary = $palette['primary'] ?? '#0d74ce';
    $secondary = $palette['secondary'] ?? '#0090ff';
    $accent = $palette['accent'] ?? '#ce2c31';

    // One seed, one job. A seed that fails the ratio is nudged, keeping its
    // hue, never swapped for another role's seed.
    // A light-band region takes body text from ink_dark and a dark-band one
    // from ink_light: the ink must be readable on that ground.
    $ink = $bgIsLight
      ? ($palette['ink_dark'] ?? NULL)
      : ($palette['ink_light'] ?? NULL);
    $text = $this->deriveInkText($backgroundStops, is_string($ink) ? $ink : NULL);
    $heading = $this->brandRole($backgroundStops, $primary);
    $link = $this->brandRole($backgroundStops, $secondary);
    // A hover is a state of its base: same hue and chroma, stepped away from
    // the ground.
    $linkHover = $this->deriveHoverState($link, $bgIsLight);
    $border = $this->shiftLightness(
      $fallback,
      $bgIsLight ? -0.08 : 0.08,
    );
    $formBackground = $this->shiftLightness(
      $fallback,
      $bgIsLight ? -0.04 : 0.04,
    );
    $menuLinkText = $text;
    // The hover of a menu link is not a state of its base: a lightness step
    // off neutral ink is unnoticeable, so it takes the link role, checked
    // against the hovered strip.
    // A menu takes the ground it sits on: the region's background when solid,
    // `transparent` on a gradient (a flat chip, even a gradient stop, would
    // not match the fade everywhere). The dropdown stays opaque via
    // `--r-background` in apex_menu/css/base/apex-menu-submenu.css.
    $menuLinkBg = $this->menuGround(
      $backgroundStops,
      $fallback,
      $regionFades,
    );
    $menuLinkBgHover = $this->shiftLightness(
      $fallback,
      $bgIsLight ? -0.06 : 0.06,
    );
    $menuLinkTextHover = $this->brandRole([$menuLinkBgHover], $secondary);

    $buttonBg = $this->brandRole($backgroundStops, $accent);
    $buttonText = $this->highContrastAgainst($buttonBg);
    // Escape the WCAG dead zone (about L 0.4-0.6) so a foreground can still
    // clear 4.5:1 on the hovered button.
    $buttonBgHover = $this->deriveDeadZoneSafeHover($buttonBg);
    $buttonTextHover = $this->highContrastAgainst($buttonBgHover);

    return [
      'text' => $text,
      'heading' => $heading,
      'border' => $border,
      'form_background' => $formBackground,
      'link' => $link,
      'link_hover' => $linkHover,
      'menu_link_text' => $menuLinkText,
      'menu_link_text_hover' => $menuLinkTextHover,
      'menu_link_bg' => $menuLinkBg,
      'menu_link_bg_hover' => $menuLinkBgHover,
      'button_text' => $buttonText,
      'button_text_hover' => $buttonTextHover,
      'button_bg' => $buttonBg,
      'button_bg_hover' => $buttonBgHover,
    ];
  }

  /**
   * Resolves one brand role against a surface, without borrowing a seed.
   *
   * The seed keeps its hue and is nudged only as far as the contrast target
   * requires, so `heading`, `link` and `button_bg` stay as distinguishable as
   * `primary`, `secondary` and `accent` on every ground.
   *
   * @param array<int, string> $stops
   *   One or two hex values describing the surface.
   * @param string $seed
   *   The seed this role owns.
   *
   * @return string
   *   A 6-digit hex clearing MIN_CONTRAST against every stop.
   */
  private function brandRole(array $stops, string $seed): string {
    if ($seed === '') {
      $seed = '#000000';
    }
    if ($this->contrastAgainstAll($seed, $stops, self::MIN_CONTRAST)) {
      return $seed;
    }

    return $this->colorUtility->ensureContrast(
      $seed,
      $this->worstStopFor($seed, $stops),
      self::MIN_CONTRAST,
    );
  }

  /**
   * Derives a hover state from the color it is the hover of.
   *
   * Steps away from the ground so contrast grows: darker on a light ground,
   * lighter on a dark one. The 0.10 step is visible on small text yet still
   * plainly the same color.
   *
   * @param string $base
   *   The resting color.
   * @param bool $bgIsLight
   *   Whether the surface behind it is light.
   *
   * @return string
   *   The hover hex.
   */
  private function deriveHoverState(string $base, bool $bgIsLight): string {
    return $this->shiftLightness($base, $bgIsLight ? -0.10 : 0.10);
  }

  /**
   * Returns TRUE when a foreground clears the ratio against every stop.
   *
   * @param string $foreground
   *   The candidate hex.
   * @param array<int, string> $stops
   *   Background stops.
   * @param float $ratio
   *   Minimum ratio.
   *
   * @return bool
   *   TRUE if every stop passes.
   */
  private function contrastAgainstAll(
    string $foreground,
    array $stops,
    float $ratio,
  ): bool {
    foreach ($stops as $stop) {
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($stop)) {
        continue;
      }
      if (!$this->colorUtility->meetsContrastRequirement(
        $foreground,
        $stop,
        $ratio,
      )) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * The ground a menu paints.
   *
   * A solid region hands back its own ground; a gradient region hands back
   * `transparent` so the fade runs through unbroken.
   *
   * @param array<int, string> $stops
   *   The region's background stops. Fewer than two means a solid
   *   region; two or more is a gradient.
   * @param string $fallback
   *   The region's flat ground.
   * @param bool $regionFades
   *   TRUE when the caller knows the region is painted as a fade; wins over
   *   the stop count, which cannot see a gradient because the engine passes
   *   one stop. See SchemeGradientCssService::fadesRole().
   *
   * @return string
   *   The hex the menu paints, or the keyword `transparent`.
   */
  private function menuGround(
    array $stops,
    string $fallback,
    bool $regionFades = FALSE,
  ): string {
    // The caller's answer wins: SchemeColorGenerator passes one stop, so the
    // stop count below cannot see a gradient there. The count stays for
    // callers that hold two stops.
    if ($regionFades) {
      return 'transparent';
    }

    $candidates = [];
    foreach ($stops as $stop) {
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (is_string($stop) && $stop !== '') {
        $candidates[] = $stop;
      }
    }

    // A solid region: the menu takes the region's own ground.
    if (count($candidates) < 2) {
      return $fallback;
    }

    // A gradient: paint nothing, so the fade runs through unbroken.
    return 'transparent';
  }

  /**
   * Returns the stop that produces the lowest contrast for a foreground.
   *
   * The worst-case surface to nudge a foreground against.
   *
   * @param string $foreground
   *   The candidate hex.
   * @param array<int, string> $stops
   *   Background stops.
   *
   * @return string
   *   The hex of the stop with the lowest contrast ratio.
   */
  private function worstStopFor(string $foreground, array $stops): string {
    $worstRatio = INF;
    $worstStop = (string) ($stops[0] ?? '#ffffff');
    foreach ($stops as $stop) {
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($stop)) {
        continue;
      }
      $ratio = $this->colorUtility->calculateContrastRatio(
        $foreground,
        $stop,
      );
      if ($ratio < $worstRatio) {
        $worstRatio = $ratio;
        $worstStop = $stop;
      }
    }
    return $worstStop;
  }

  /**
   * Builds body text from the opposite-band ink seed.
   *
   * The ink supplies hue and chroma; lightness is solved against the
   * region's ground: `L = 0.45` on light, `L = 0.90` on dark, with a contrast
   * fallback where that cannot clear 4.5:1.
   *
   * Chroma is the ink's own, capped at {@see self::INK_MAX_CHROMA}. With no
   * ink seed it falls back to the background's hue at a trace of chroma.
   *
   * For gradients it targets the worst stop, then checks every stop.
   *
   * @param array<int, string> $stops
   *   One or two hex values describing the surface.
   * @param string|null $inkSeed
   *   The opposite-band ink, or NULL to fall back to the ground's own hue.
   *
   * @return string
   *   A 6-digit hex.
   */
  private function deriveInkText(array $stops, ?string $inkSeed): string {
    $fallback = (string) ($stops[0] ?? '#ffffff');
    $ground = $this->converter->hexToOklch($fallback);
    $isLight = $ground['l'] > self::LIGHT_THRESHOLD;
    $targetL = $isLight ? self::TEXT_L_ON_LIGHT : self::TEXT_L_ON_DARK;

    $source = $inkSeed === NULL
      ? $ground
      : $this->converter->hexToOklch($inkSeed);
    $targetC = min(self::INK_MAX_CHROMA, max(0.0, $source['c']));

    $candidate = $this->converter->oklchToHex(
      $targetL,
      $targetC,
      $source['h'],
    );
    if ($this->contrastAgainstAll($candidate, $stops, self::MIN_CONTRAST)) {
      return $candidate;
    }
    $worstStop = $this->worstStopFor($candidate, $stops);
    return $this->colorUtility->ensureContrast(
      $candidate,
      $worstStop,
      self::MIN_CONTRAST,
    );
  }

  /**
   * Shifts a hex's OKLCH lightness by an absolute delta.
   *
   * @param string $hex
   *   The starting hex.
   * @param float $delta
   *   Lightness delta in [-1.0, 1.0]. Positive lightens, negative
   *   darkens.
   *
   * @return string
   *   The shifted hex.
   */
  private function shiftLightness(string $hex, float $delta): string {
    $oklch = $this->converter->hexToOklch($hex);
    $newL = max(0.0, min(1.0, $oklch['l'] + $delta));
    $hue = $oklch['h'];

    // Clamp chroma to what sRGB holds at the new lightness: oklchToHex()
    // clamps channels independently, so out-of-gamut requests shift the hue.
    return $this->converter->oklchToHex(
      $newL,
      min($oklch['c'], $this->converter->maxChroma($newL, $hue)),
      $hue,
    );
  }

  /**
   * Returns near-black or near-white depending on real contrast.
   *
   * OKLCH lightness disagrees with WCAG luminance for mid-luminance vivid
   * colors, so this measures white and black against the background, picks
   * the winner, and falls through to pure white or black if the near-tone
   * cannot reach 4.5:1.
   *
   * @param string $background
   *   The surface the foreground will sit on.
   *
   * @return string
   *   A 6-digit hex.
   */
  private function highContrastAgainst(string $background): string {
    $whiteRatio = $this->colorUtility->calculateContrastRatio(
      '#ffffff',
      $background,
    );
    $blackRatio = $this->colorUtility->calculateContrastRatio(
      '#000000',
      $background,
    );
    $preferWhite = $whiteRatio >= $blackRatio;
    $nearTone = $preferWhite ? '#fafafa' : '#0a0a0a';
    if ($this->colorUtility->meetsContrastRequirement(
      $nearTone,
      $background,
      self::MIN_CONTRAST,
    )) {
      return $nearTone;
    }
    $extreme = $preferWhite ? '#ffffff' : '#000000';
    if ($this->colorUtility->meetsContrastRequirement(
      $extreme,
      $background,
      self::MIN_CONTRAST,
    )) {
      return $extreme;
    }
    return $this->colorUtility->ensureContrast(
      $extreme,
      $background,
      self::MIN_CONTRAST,
    );
  }

  /**
   * Pushes a hex away from the WCAG dead zone for hover variants.
   *
   * Mid-luminance vivid colors (OKLCH L ≈ 0.4–0.6) are unreachable
   * by either pure white or pure black at 4.5:1. Hover backgrounds
   * derived from a brand color must clear that band to keep
   * `button_text_hover` legible. Light buttons get pushed to at
   * least L 0.65; dark buttons get pushed to at most L 0.35.
   *
   * @param string $hex
   *   The starting hex (typically the resolved button_bg).
   *
   * @return string
   *   A 6-digit hex outside the dead zone.
   */
  private function deriveDeadZoneSafeHover(string $hex): string {
    $oklch = $this->converter->hexToOklch($hex);
    $l = $oklch['l'];
    if ($l >= 0.5) {
      $newL = max(0.65, min(0.92, $l + 0.10));
    }
    else {
      $newL = min(0.35, max(0.08, $l - 0.10));
    }

    // Same gamut clamp as ::shiftLightness().
    $hue = $oklch['h'];

    return $this->converter->oklchToHex(
      $newL,
      min($oklch['c'], $this->converter->maxChroma($newL, $hue)),
      $hue,
    );
  }

  /**
   * Returns TRUE if the OKLCH lightness of a hex is above 0.5.
   *
   * @param string $hex
   *   The color to test.
   *
   * @return bool
   *   TRUE if light.
   */
  private function isLight(string $hex): bool {
    $oklch = $this->converter->hexToOklch($hex);
    return $oklch['l'] > self::LIGHT_THRESHOLD;
  }

}
