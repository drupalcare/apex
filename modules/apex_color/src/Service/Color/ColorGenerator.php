<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

use Drupal\apex\Service\RegionsProviderInterface;

/**
 * Provides hue-harmony palettes and simple region color sets from one color.
 *
 * Works in HSL. generatePalette() rotates the base hue by the offsets in
 * HARMONY_HUE_OFFSETS and steps lightness across tiers; generateRegionColors()
 * and generateScheme() build per-region color fields from such a palette.
 *
 * This is not the scheme engine. apex_schemes builds the real color schemes in
 * OKLCH: SchemeColorGenerator expands five seed colors into tonal ramps with
 * OklchTonalRampBuilder and corrects contrast. The only link between the two
 * is ColorHarmonyGenerator::harmonySeeds() in apex_schemes, which calls
 * generatePalette() and getHarmonyTypes() here to pick seed hues, then hands
 * the seeds to the OKLCH engine. Nothing in apex_schemes calls
 * generateRegionColors(), generatePageWrapperColors() or generateScheme(), and
 * no module outside the unit tests calls them either (checked 2026-10-17);
 * treat them as the module's public API, not as the scheme path.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ColorGenerator implements ColorGeneratorInterface {

  /**
   * Hue offsets in degrees that define each harmony on the color wheel.
   *
   * The single source for what each option in HARMONY_TYPES means:
   * - complementary: the opposite hue.
   * - analogous: the two neighbors, 30 degrees either side.
   * - triadic: three hues evenly spaced.
   * - split_complementary: the two hues flanking the complement.
   * - tetradic: a rectangle (two complementary pairs at unequal spacing), as
   *   the 'Tetradic (rectangle)' label promises.
   * - monochromatic: one hue, varied only by lightness.
   *
   * @var array<string, list<int>>
   */
  private const HARMONY_HUE_OFFSETS = [
    'complementary' => [0, 180],
    'analogous' => [0, 30, 330],
    'triadic' => [0, 120, 240],
    'split_complementary' => [0, 150, 210],
    'tetradic' => [0, 60, 180, 240],
    'monochromatic' => [0],
  ];

  /**
   * Usable lightness range for generated palette tiers, 0-100.
   *
   * Bounded away from black and white, where distinct hues stop reading as
   * different.
   */
  private const LIGHTNESS_MIN = 10;
  private const LIGHTNESS_MAX = 90;

  /**
   * Constructs a ColorGenerator service.
   *
   * @param \Drupal\apex_color\Service\Color\ColorUtilityInterface $colorUtility
   *   The color utility service.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The regions provider service.
   */
  public function __construct(
    private readonly ColorUtilityInterface $colorUtility,
    private readonly RegionsProviderInterface $regionsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function generateRegionColors(string $baseColor, string $themeType = 'auto'): array {
    $baseColor = $this->colorUtility->normalizeHexColor($baseColor);

    // Determine theme type.
    $isDark = match ($themeType) {
      'light' => FALSE,
      'dark' => TRUE,
      default => $this->colorUtility->detectThemeType($baseColor) === 'dark',
    };

    // Generate a simple palette from the base color.
    $palette = [
      $baseColor,
      $this->colorUtility->lighten($baseColor, 20),
      $this->colorUtility->darken($baseColor, 20),
    ];

    return $this->generateColorsFromPalette($palette, $isDark);
  }

  /**
   * {@inheritdoc}
   */
  public function generatePalette(string $baseColor, string $harmonyType, int $count = 5): array {
    if ($count < 1) {
      return [];
    }

    $baseColor = $this->colorUtility->normalizeHexColor($baseColor);
    $hsl = $this->colorUtility->hexToHsl($baseColor);

    $offsets = self::HARMONY_HUE_OFFSETS[$harmonyType]
      ?? self::HARMONY_HUE_OFFSETS['monochromatic'];

    // Enough lightness tiers that every slot is filled from the harmony
    // itself, so the same base color and harmony give the same scheme.
    $tiers = (int) ceil($count / count($offsets));

    $colors = [];
    foreach ($this->lightnessLadder((int) $hsl['l'], $tiers) as $lightness) {
      foreach ($offsets as $offset) {
        if (count($colors) === $count) {
          break 2;
        }
        $colors[] = $this->colorUtility->hslToHex(
          ($hsl['h'] + $offset) % 360,
          $hsl['s'],
          $lightness,
        );
      }
    }

    // The HSL round trip can land one step off the hex the caller passed;
    // restore the seed verbatim.
    $colors[0] = $baseColor;

    return $colors;
  }

  /**
   * Builds the distinct lightness tiers a palette steps through.
   *
   * Spreads tiers evenly across the usable range; a fixed step clamped at the
   * end would collide on large counts.
   *
   * The base lightness is pinned onto its nearest tier and moved to the front,
   * so palette[0] is exactly the caller's color and no tier duplicates it. The
   * rest are ordered by distance from the base so the gentlest variations come
   * first: generateScheme() hands slots 0-2 to apex_page.
   *
   * @param int $baseLightness
   *   Lightness of the base color, 0-100.
   * @param int $tiers
   *   How many distinct tiers are needed.
   *
   * @return list<int>
   *   Lightness values, base first, then nearest-to-furthest.
   */
  private function lightnessLadder(int $baseLightness, int $tiers): array {
    if ($tiers <= 1) {
      return [$baseLightness];
    }

    $span = self::LIGHTNESS_MAX - self::LIGHTNESS_MIN;
    $ladder = [];
    for ($i = 0; $i < $tiers; $i++) {
      $ladder[] = (int) round(
        self::LIGHTNESS_MIN + ($span * $i / ($tiers - 1)),
      );
    }

    // Replace the closest rung; it shifts at most half the spacing, so every
    // rung stays distinct.
    $nearest = 0;
    foreach ($ladder as $index => $lightness) {
      $closer = abs($lightness - $baseLightness)
        < abs($ladder[$nearest] - $baseLightness);
      if ($closer) {
        $nearest = $index;
      }
    }
    unset($ladder[$nearest]);

    $rest = array_values($ladder);
    usort(
      $rest,
      static fn(int $a, int $b): int => abs($a - $baseLightness)
        <=> abs($b - $baseLightness),
    );

    return [$baseLightness, ...$rest];
  }

  /**
   * {@inheritdoc}
   */
  public function generatePageWrapperColors(string $baseColor, string $themeType = 'auto'): array {
    return $this->generateRegionColors($baseColor, $themeType);
  }

  /**
   * {@inheritdoc}
   */
  public function generateScheme(string $baseColor, string $harmonyType = 'complementary'): array {
    $baseColor = $this->colorUtility->normalizeHexColor($baseColor);

    // Generate the palette based on harmony type.
    $palette = $this->generatePalette($baseColor, $harmonyType, 8);

    // Determine if this should be a dark or light theme.
    $baseHsl = $this->colorUtility->hexToHsl($baseColor);
    $darkMode = $baseHsl['l'] < 50;

    // Get all regions.
    $regions = $this->regionsProvider->getAllRegions();
    $result = [];

    // apex_page comes first with the base palette: the CSS optimizer uses it
    // as the cascade root.
    $basePalette = [$palette[0], $palette[1], $palette[2]];
    $result['apex_page'] = $this->generateColorsFromPalette($basePalette, $darkMode);

    // Generate other regions with rotated palettes for variety.
    // Start from index 1 to skip the base palette (used for apex_page).
    $paletteIndex = 1;
    foreach ($regions as $regionId) {
      // Skip apex_page - already generated above.
      if ($regionId === 'apex_page') {
        continue;
      }

      // Rotate through the palette for variety.
      $regionPalette = [
        $palette[$paletteIndex % count($palette)],
        $palette[($paletteIndex + 1) % count($palette)],
        $palette[($paletteIndex + 2) % count($palette)],
      ];
      $paletteIndex++;

      $result[$regionId] = $this->generateColorsFromPalette($regionPalette, $darkMode);
    }

    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function getHarmonyTypes(): array {
    return self::HARMONY_TYPES;
  }

  /**
   * Generates colors from a palette.
   *
   * Creates every color attribute from a 3-color palette, ensuring WCAG
   * compliance.
   *
   * The returned keys are a hand-written copy of the attribute vocabulary
   * that `apex_color.fields` owns. Each attribute has its own expression, so
   * there is nothing to loop over; the copy is pinned instead:
   * ColorGeneratorVocabularyDriftTest demands the two agree, or a new YAML
   * attribute would be blank on every generated scheme.
   *
   * @param list<string> $palette
   *   An array of at least 3 base colors.
   * @param bool $darkMode
   *   Whether to generate a dark mode variant.
   *
   * @return array<string, string>
   *   An associative array with the 15 color keys and values.
   */
  private function generateColorsFromPalette(array $palette, bool $darkMode = FALSE): array {
    // Ensure we have at least 3 colors.
    while (count($palette) < 3) {
      $palette[] = $palette[0] ?? '#666666';
    }

    $primary = $palette[0];
    $accent = $palette[2];

    // Generate background and ensure proper contrast.
    if ($darkMode) {
      $background = $this->colorUtility->darken($primary, 70);
      $textColor = $this->colorUtility->ensureContrast('#ffffff', $background);
    }
    else {
      $background = $this->colorUtility->lighten($primary, 85);
      $textColor = $this->colorUtility->ensureContrast('#1a1a1a', $background);
    }

    $headingColor = $this->colorUtility->ensureContrast($primary, $background, 4.5);
    $linkColor = $this->colorUtility->ensureContrast($accent, $background, 4.5);
    $linkHover = $this->colorUtility->ensureContrast(
      $this->colorUtility->darken($accent, 15),
      $background,
      4.5
    );
    $borderColor = $darkMode
      ? $this->colorUtility->lighten($background, 15)
      : $this->colorUtility->darken($background, 15);

    // Form background - similar to region background (consistency rule).
    $formBg = $darkMode
      ? $this->colorUtility->lighten($background, 3)
      : $this->colorUtility->darken($background, 2);

    // Menus and buttons can appear in any region, so their backgrounds match
    // the region to avoid "floating boxes".
    $menuLinkBg = $background;
    $menuLinkText = $textColor;
    $menuLinkHoverBg = $darkMode
      ? $this->colorUtility->lighten($background, 10)
      : $this->colorUtility->darken($background, 8);
    $menuLinkHoverText = $this->colorUtility->ensureContrast($textColor, $menuLinkHoverBg);
    $buttonBg = $background;
    $buttonText = $textColor;
    $buttonHoverBg = $menuLinkHoverBg;
    $buttonHoverText = $menuLinkHoverText;

    return [
      'background' => $background,
      'text' => $textColor,
      'heading' => $headingColor,
      'link' => $linkColor,
      'link_hover' => $linkHover,
      'border' => $borderColor,
      'form_background' => $formBg,
      'menu_link_text' => $menuLinkText,
      'menu_link_text_hover' => $menuLinkHoverText,
      'menu_link_bg' => $menuLinkBg,
      'menu_link_bg_hover' => $menuLinkHoverBg,
      'button_text' => $buttonText,
      'button_text_hover' => $buttonHoverText,
      'button_bg' => $buttonBg,
      'button_bg_hover' => $buttonHoverBg,
    ];
  }

}
