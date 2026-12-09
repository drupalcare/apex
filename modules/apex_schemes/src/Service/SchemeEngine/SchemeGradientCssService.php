<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\apex\Service\Color\HexColorInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\GroundSet;

/**
 * Paints each region's own ground as a fade, for `GroundSet::Gradient`.
 *
 * Not a second opinion about any region's color: GroundSetProvider decides
 * the grounds (`gradient` gets the same tinted grounds as `tinted`). This
 * writes the resolved ground again as a two-stop fade, the second stop being
 * that color stepped in OKLCH lightness. No new color enters the scheme.
 *
 * The treatments (angle, stop distance, order) are measured from the fifty
 * hand-built Solo schemes in `predefined/`: the page canvas and navigation
 * stay flat, content bands fade at 45deg with a median 0.058 okL step, short
 * bars at 180deg with 0.030. The distance is deliberately subtle; do not
 * round it up.
 *
 * It paints through the same channel as apex_region_backgrounds:
 * `--r-bg-<region>-image` plus `background-image`, in `apex.schemes` (layer
 * 5) while that module writes in `apex.region-backgrounds` (layer 8), so a
 * hand-set background wins by the cascade with no precedence code.
 *
 * It also clears the Duo inner layer, which the theme paints opaquely over
 * the shell (`.apex-page--duo .apex-container > .apex-container__inner`).
 * It uses `background-color`, never `--r-background`, which is inherited and
 * would hand `transparent` to every descendant.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeGradientCssService implements SchemeGradientCssServiceInterface {

  /**
   * How a region's role is painted (angle, stop distance, leading end).
   *
   * Keyed by the `role` the regions provider declares, not by region id. A
   * role absent from this table is painted flat (nothing emitted).
   *
   * `start` is which end the angle begins from: `dark` puts the
   * stepped-darker stop first.
   *
   * @var array<string, array{angle: int, step: float, start: string}>
   */
  private const ROLE_TREATMENTS = [
    // The reading path and its containers.
    'container_wrap' => ['angle' => 45, 'step' => 0.058, 'start' => 'dark'],
    'grid_column' => ['angle' => 45, 'step' => 0.058, 'start' => 'dark'],
    'reading_area' => ['angle' => 45, 'step' => 0.058, 'start' => 'dark'],
    'sidebar' => ['angle' => 45, 'step' => 0.058, 'start' => 'dark'],
    'footer_column' => ['angle' => 45, 'step' => 0.058, 'start' => 'dark'],
    'showcase' => ['angle' => 45, 'step' => 0.058, 'start' => 'dark'],
    'announcement' => ['angle' => 45, 'step' => 0.058, 'start' => 'dark'],
    'overlay' => ['angle' => 45, 'step' => 0.058, 'start' => 'dark'],
    // Short strips: vertical, and tighter. A 45deg sweep across a one-line
    // bar reads as a smear rather than a fade.
    'utility' => ['angle' => 180, 'step' => 0.030, 'start' => 'light'],
    'footer_ground' => ['angle' => 180, 'step' => 0.030, 'start' => 'light'],
    // The header: 0deg, so the masthead lightens toward the top edge. It
    // takes the strip step, being a short wide bar.
    'branding' => ['angle' => 0, 'step' => 0.030, 'start' => 'light'],
  ];

  /**
   * Roles that are never faded.
   *
   * Listed so the omission is visible: `cascade_root` is the page canvas;
   * `navigation_bar` and `footer_nav` read as controls.
   *
   * @var array<int, string>
   */
  private const FLAT_ROLES = [
    'cascade_root',
    'navigation_bar',
    'footer_nav',
  ];

  /**
   * The foregrounds the engine solves against a region's own ground.
   *
   * The `CONTRAST_PAIRS` entries in `SchemeColorGenerator` whose second
   * element is `background`. Button, menu and form colors are solved against
   * grounds this fade never repaints.
   *
   * @var array<int, string>
   */
  private const GROUND_FOREGROUNDS = [
    'text',
    'heading',
    'link',
    'link_hover',
  ];

  /**
   * The contrast a stepped stop must preserve.
   *
   * Mirrors `BackgroundFirstFieldDeriver::MIN_CONTRAST` and the 4.5 in every
   * `SchemeColorGenerator::CONTRAST_PAIRS` row, which own this fact.
   */
  private const MIN_CONTRAST = 4.5;

  /**
   * How much the step shortens on each attempt to keep that contrast.
   *
   * Small enough to find the longest fade that still clears AA. Runs once per
   * region at style sheet generation, never per request.
   */
  private const STEP_RELIEF = 0.002;

  /**
   * The media conditions the fade stands down for.
   *
   * @var array<int, string>
   */
  private const STAND_DOWN_QUERIES = [
    'print',
    '(forced-colors: active)',
    '(prefers-contrast: more)',
  ];

  /**
   * Lightness bounds a stepped stop stays inside.
   *
   * At 0.0 and 1.0 OKLCH discards hue and chroma. Same bounds as
   * GroundSetProvider::borderAt().
   */
  private const L_FLOOR = 0.002;

  /**
   * Upper lightness bound for a stepped stop.
   */
  private const L_CEILING = 0.998;

  /**
   * Constructs a SchemeGradientCssService.
   *
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   Canonical region metadata: the role that decides the treatment, and
   *   the selectors the fade is painted on.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\OklchConverterInterface $oklch
   *   Steps the second stop in lightness, and answers the gamut ceiling.
   * @param \Drupal\apex_color\Service\Color\ColorUtilityInterface $colorUtility
   *   Answers the WCAG ratio the step is clamped against; the engine solves
   *   its foregrounds with this same service.
   * @param \Drupal\apex\Service\Color\HexColorInterface $hexColor
   *   The one owner of the APEX stored hex form.
   */
  public function __construct(
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly OklchConverterInterface $oklch,
    private readonly ColorUtilityInterface $colorUtility,
    private readonly HexColorInterface $hexColor,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function fadesRole(?string $role, GroundSet $groundSet): bool {
    if ($groundSet !== GroundSet::Gradient) {
      return FALSE;
    }
    if (!is_string($role) || in_array($role, self::FLAT_ROLES, TRUE)) {
      return FALSE;
    }

    // Same tests as render()'s region loop, so painting and this query move
    // together.
    return isset(self::ROLE_TREATMENTS[$role]);
  }

  /**
   * {@inheritdoc}
   */
  public function render(array $scheme, GroundSet $groundSet): string {
    // Other ground sets emit nothing: CSS is byte-identical until Gradient.
    if ($groundSet !== GroundSet::Gradient) {
      return '';
    }

    $definitions = $this->regionsProvider->getRegions();
    $blocks = [];
    $painted = [];

    foreach ($scheme as $regionId => $colors) {
      // Domain guard: the scheme array comes from the engine, AI output and
      // stored config, none of which prove key types. PHPStan calls it
      // already narrowed; APEX's sniff requires it.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($regionId)) {
        continue;
      }

      $background = $colors['background'] ?? NULL;
      // No resolved ground: skip, never guess.
      if (!is_string($background) || !$this->isHex($background)) {
        continue;
      }

      $role = $definitions[$regionId]['role'] ?? NULL;
      if (!is_string($role) || in_array($role, self::FLAT_ROLES, TRUE)) {
        continue;
      }

      $treatment = self::ROLE_TREATMENTS[$role] ?? NULL;
      if ($treatment === NULL) {
        continue;
      }

      $block = $this->regionBlock($regionId, $colors, $background, $treatment);
      if ($block !== '') {
        $blocks[] = $block;
        $painted[] = $this->regionsProvider->getRegionSelector($regionId);
      }
    }

    if ($blocks === []) {
      return '';
    }

    // Wrapped here, not at the call sites: both callers append this string
    // after the shared renderer has closed its own `@layer apex.schemes`
    // block, so bare rules would land outside every layer and beat all
    // layered rules, including a hand-set background. Two blocks naming the
    // same layer merge.
    return "@layer apex.schemes {\n"
      . implode("\n\n", $blocks)
      . "\n\n" . $this->standDownBlocks($painted)
      . "\n}\n";
  }

  /**
   * One region's fade: the variable, the paint, and the Duo clear.
   *
   * @param string $regionId
   *   The region machine name.
   * @param array<string, mixed> $colors
   *   The region's resolved fields, carried for the foregrounds the step is
   *   clamped against.
   * @param string $background
   *   The ground the engine resolved for it.
   * @param array{angle: int, step: float, start: string} $treatment
   *   The role's measured treatment.
   *
   * @return string
   *   The CSS block, or an empty string when the region has no selector, or
   *   when no step keeps the contrast the engine solved.
   */
  private function regionBlock(
    string $regionId,
    array $colors,
    string $background,
    array $treatment,
  ): string {
    $selector = $this->regionsProvider->getRegionSelector($regionId);
    if ($selector === '') {
      return '';
    }

    $stops = $this->stops($background, $colors, $treatment);
    // No step keeps the scheme's contrast: stay flat.
    if ($stops === []) {
      return '';
    }

    $variable = $this->variableName($regionId);

    $css = $selector . " {\n"
      . '  ' . $variable . ': linear-gradient('
      . $treatment['angle'] . 'deg, ' . implode(', ', $stops) . ");\n"
      . '  background-image: var(' . $variable . ");\n"
      . '}';

    $inner = $this->innerSelector($regionId, $selector);
    if ($inner !== NULL) {
      $css .= "\n\n" . $inner . " {\n  background-color: transparent;\n}";
    }

    return $css;
  }

  /**
   * The two stops, ordered as the role's measurement says they run.
   *
   * @param string $background
   *   The resolved ground.
   * @param array<string, mixed> $colors
   *   The region's resolved fields, for the foregrounds the step is clamped
   *   against.
   * @param array{angle: int, step: float, start: string} $treatment
   *   The role's measured treatment.
   *
   * @return array<int, string>
   *   Two hex stops, first one first, or an empty array when no step keeps
   *   the scheme's own contrast.
   */
  private function stops(
    string $background,
    array $colors,
    array $treatment,
  ): array {
    $base = $this->oklch->hexToOklch($background);

    // Step away from the canvas by the surface's own lightness (not page
    // mode): a light ground darkens, a dark one lightens.
    $up = $base['l'] < 0.5;

    // Clamped against the contrast the engine already solved: foregrounds
    // sit at exactly 4.5:1 with no headroom, so a full step would spend
    // contrast the scheme does not have. The step shortens; the foreground
    // never moves.
    $stepped = '';
    $step = $treatment['step'];
    while ($step > 0.0) {
      $target = $up ? $base['l'] + $step : $base['l'] - $step;
      $target = max(self::L_FLOOR, min(self::L_CEILING, $target));

      $candidate = $this->oklch->oklchToHex(
        $target,
        min($base['c'], $this->oklch->maxChroma($target, $base['h'])),
        $base['h'],
      );

      // A step that did not move is not a step. As the step shortens the
      // candidate can quantize back to the ground's own hex, which passes
      // contrast trivially and would yield a no-op `linear-gradient(X, X)`.
      // Keep shortening; if no step ever moves the region is flat.
      if ($candidate === $background) {
        $step = round($step - self::STEP_RELIEF, 4);
        continue;
      }

      if ($this->keepsContrast($candidate, $colors)) {
        $stepped = $candidate;
        break;
      }

      $step = round($step - self::STEP_RELIEF, 4);
    }

    // Every step still costs contrast: no fade.
    if ($stepped === '') {
      return [];
    }

    // Which end leads: the stepped stop is darker on a light ground.
    $steppedIsDarker = !$up;
    $darkFirst = $treatment['start'] === 'dark';

    return $steppedIsDarker === $darkFirst
      ? [$stepped, $background]
      : [$background, $stepped];
  }

  /**
   * Whether every foreground still clears AA against a stepped stop.
   *
   * Only the fields solved against `background` are checked, named
   * explicitly (see GROUND_FOREGROUNDS).
   *
   * @param string $stop
   *   The stepped stop.
   * @param array<string, mixed> $colors
   *   The region's resolved fields.
   *
   * @return bool
   *   TRUE when every present foreground clears 4.5:1.
   */
  private function keepsContrast(string $stop, array $colors): bool {
    foreach (self::GROUND_FOREGROUNDS as $field) {
      $value = $colors[$field] ?? NULL;
      if (!is_string($value) || !$this->isHex($value)) {
        continue;
      }

      $ratio = $this->colorUtility->calculateContrastRatio($value, $stop);
      if (round($ratio, 2) < self::MIN_CONTRAST) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * The blocks where the fade stands down, scoped to what it painted.
   *
   * `print` and `forced-colors: active` match what the sibling module
   * suppresses its background image in. `prefers-contrast: more` is included
   * because a fade moves the ground away from the color the foregrounds were
   * solved against. `prefers-reduced-motion` is absent: nothing animates.
   *
   * Scoped to the painted selectors, never `:root`, which would hand `none`
   * to regions this service never touched.
   *
   * @param array<int, string> $painted
   *   The selectors that received a fade.
   *
   * @return string
   *   The media blocks.
   */
  private function standDownBlocks(array $painted): string {
    $selector = implode(",\n", $painted);
    $out = [];
    foreach (self::STAND_DOWN_QUERIES as $query) {
      $out[] = '@media ' . $query . " {\n"
        . $selector . " {\n"
        . "  background-image: none;\n"
        . "}\n"
        . '}';
    }

    return implode("\n\n", $out);
  }

  /**
   * The inner selector to clear, or NULL when the region has none.
   *
   * Derived from the provider, so the cascade root (whose companions are
   * `.apex-skip-link`) gets nothing and a slot gets its own `__inner`.
   *
   * @param string $regionId
   *   The region machine name.
   * @param string $selector
   *   The region's base selector.
   *
   * @return string|null
   *   The inner selector, or NULL.
   */
  private function innerSelector(string $regionId, string $selector): ?string {
    foreach ($this->regionsProvider->buildRegionSelectors($regionId) as $candidate) {
      if (str_starts_with($candidate, $selector . ' > ')
        && str_contains($candidate, '__inner')
      ) {
        return $candidate;
      }
    }

    return NULL;
  }

  /**
   * The per-region variable name.
   *
   * The same name apex_region_backgrounds writes for a hand-set background,
   * so that setting overrides this one by cascade layer.
   *
   * @param string $regionId
   *   The region machine name.
   *
   * @return string
   *   The variable, e.g. `--r-bg-hero-image`.
   */
  private function variableName(string $regionId): string {
    $slug = str_replace('_', '-', $regionId);
    // apex_page → page, matching the sibling module's own shortening.
    if (str_starts_with($slug, 'apex-')) {
      $slug = substr($slug, 5);
    }

    return '--r-bg-' . $slug . '-image';
  }

  /**
   * Whether a value is a six-digit hex this service can step.
   *
   * @param string $value
   *   The candidate.
   *
   * @return bool
   *   TRUE when it is.
   */
  private function isHex(string $value): bool {
    return $this->hexColor->isStoredHex($value);
  }

}
