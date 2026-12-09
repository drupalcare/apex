<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex\Service\Color\HexColorInterface;
use Drupal\apex_color\Service\Color\ColorUtilityInterface;

/**
 * Validates color scheme accessibility via contrast ratios.
 *
 * The arithmetic (WCAG relative luminance and contrast ratio) has one home,
 * apex_color's ColorUtility, and is delegated to it. The question of which
 * color a stored value is (a whole CSS value, gradient or `rgba()`) belongs to
 * the parent's hex service, a deliberate dependency that avoids duplicating
 * its facts.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorSchemeAccessibilityValidator implements ColorSchemeAccessibilityValidatorInterface {

  /**
   * Constructs a ColorSchemeAccessibilityValidator.
   *
   * @param \Drupal\apex\Service\Color\HexColorInterface $hexColor
   *   The one owner of the APEX stored hex color form, which also knows how to
   *   pull a hex out of a gradient or an rgba() value.
   * @param \Drupal\apex_color\Service\Color\ColorUtilityInterface $colorUtility
   *   The one owner of the WCAG luminance and contrast arithmetic.
   */
  public function __construct(
    private readonly HexColorInterface $hexColor,
    private readonly ColorUtilityInterface $colorUtility,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function calculateContrastRatio(
    string $color1,
    string $color2,
  ): float {
    return $this->colorUtility->calculateContrastRatio(
      $this->resolveHex($color1),
      $this->resolveHex($color2),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function validateSchemeContrast(
    array $scheme,
  ): array {
    $issues = [];

    foreach ($scheme as $regionId => $colors) {
      // Skip integer keys (indexed arrays).
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($regionId)) {
        continue;
      }
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_array($colors)) {
        continue;
      }

      $checks = [
        [
          'background',
          'text',
          'Background + Text',
          4.5,
        ],
        [
          'background',
          'heading',
          'Background + Headings',
          4.5,
        ],
        [
          'background',
          'link',
          'Background + Links',
          4.5,
        ],
        [
          'background',
          'link_hover',
          'Background + Links (hover)',
          4.5,
        ],
        // Button labels are body-sized text: 4.5:1, as the engine's rule
        // check already required (it was 3.0 here until 2026-10-24).
        [
          'button_bg',
          'button_text',
          'Button BG + Button Text',
          4.5,
        ],
        [
          'button_bg_hover',
          'button_text_hover',
          'Button BG + Button Text (hover)',
          4.5,
        ],
        [
          'menu_link_bg',
          'menu_link_text',
          'Menu BG + Menu Text',
          4.5,
        ],
        [
          'menu_link_bg_hover',
          'menu_link_text_hover',
          'Menu BG + Menu Text (hover)',
          4.5,
        ],
      ];

      foreach ($checks as $check) {
        [$color1Key, $color2Key, $label, $required] = $check;
        if (
          !isset($colors[$color1Key])
          || !isset($colors[$color2Key])
        ) {
          continue;
        }

        $ratio = $this->calculateContrastRatio(
          $colors[$color1Key],
          $colors[$color2Key],
        );

        if ($ratio < $required) {
          $issues[] = [
            'region' => $regionId,
            'pair' => $label,
            'ratio' => round($ratio, 2),
            'required' => $required,
            'color1' => $colors[$color1Key],
            'color2' => $colors[$color2Key],
          ];
        }
      }
    }

    return $issues;
  }

  /**
   * Resolves a stored color value to the #RRGGBB the arithmetic runs on.
   *
   * @param string $color
   *   The color (hex format or gradient).
   *
   * @return string
   *   A normalized #RRGGBB hex.
   */
  private function resolveHex(string $color): string {
    // Order matters: normalize first so a 3-digit shorthand (`#abc`) works,
    // since ::extractFirstHex() only matches six digits and would turn it
    // into the white fallback. Only when the value is not itself a color
    // (a gradient or rgba()) is a hex pulled out of it. White is the
    // fallback for luminance because it keeps the arithmetic meaningful; a
    // form field wants a neutral swatch instead, so it is the caller's choice.
    return $this->hexColor->normalize($color)
      ?? $this->hexColor->extractFirstHex($color, '#ffffff');
  }

}
