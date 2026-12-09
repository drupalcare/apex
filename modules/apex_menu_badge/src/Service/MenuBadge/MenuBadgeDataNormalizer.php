<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge\Service\MenuBadge;

use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_menu_badge\MenuBadgeDefaults;

/**
 * Normalizes badge data before entity persistence.
 *
 * @package Drupal\apex_menu_badge\Service\MenuBadge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class MenuBadgeDataNormalizer implements MenuBadgeDataNormalizerInterface {

  /**
   * Constructs a MenuBadgeDataNormalizer.
   *
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   The CSS color sanitizer service.
   */
  public function __construct(
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function normalize(array $settings, array $originalOptions, array $currentOptions): array {
    // Merge original options with current (widget may have cleared them).
    $options = array_merge($originalOptions, $currentOptions);

    // Check if badge should be removed (user selected "None").
    $removeBadge = $settings['_remove_badge'] ?? FALSE;

    if ($removeBadge) {
      unset($options['apex_badge']);
      return $options;
    }

    $badgeType = $settings['type'] ?? '';

    if (!empty($badgeType)) {
      $bgColor = $this->normalizeHexColor($settings['bg_color'] ?? '');
      $textColor = $this->normalizeHexColor($settings['text_color'] ?? '');

      $options['apex_badge'] = [
        'type' => $badgeType,
        'custom_text' => $settings['custom_text'] ?? '',
        'expires_date' => $settings['expires_date'] ?? '',
        'expires_time' => $settings['expires_time'] ?? '',
        'text_size' => (int) (
          $settings['text_size'] ?? MenuBadgeDefaults::TEXT_SIZE
        ),
        'bg_color' => $bgColor,
        'text_color' => $textColor,
      ];

      // A caller that named no style gets no stored style: the key's absence
      // lets the site-wide `default_style` decide at render time, whereas a
      // literal would freeze the badge at the value held when saved. The form
      // always posts a style, so this only reaches programmatic callers.
      $style = (string) ($settings['style'] ?? '');
      if ($style !== '') {
        $options['apex_badge']['style'] = $style;
      }
    }

    return $options;
  }

  /**
   * Normalizes and validates a hex color value.
   *
   * Ensures the `#` prefix (bare 6-digit hex is accepted) and then routes the
   * value through the canonical CSS color guard, which validates the hex form
   * regardless of the `#` prefix and blocks CSS-injection payloads. Unsafe or
   * unrecognized values are dropped to an empty string.
   *
   * @param string $color
   *   The color value, with or without # prefix.
   *
   * @return string
   *   The sanitized color with # prefix, or empty string if unsafe or absent.
   */
  private function normalizeHexColor(string $color): string {
    if ($color === '') {
      return '';
    }

    // Ensure the # prefix so bare 6-digit hex values validate.
    if (!str_starts_with($color, '#')) {
      $color = '#' . $color;
    }

    return $this->cssColorSanitizer->sanitize($color) ?? '';
  }

}
