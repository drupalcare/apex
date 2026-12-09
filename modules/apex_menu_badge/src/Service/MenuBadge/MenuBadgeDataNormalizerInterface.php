<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge\Service\MenuBadge;

/**
 * Interface for normalizing badge data before entity persistence.
 *
 * Handles merging, sanitizing, and structuring badge settings from
 * form submission into the format stored in menu link options.
 *
 * @package Drupal\apex_menu_badge\Service\MenuBadge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MenuBadgeDataNormalizerInterface {

  /**
   * Normalizes and merges badge settings into menu link options.
   *
   * Takes pending badge settings from form submission and the current
   * link options, then returns the merged options array ready to be
   * assigned to the menu link entity.
   *
   * Processing includes:
   * - Removing badge data when badge type is "None".
   * - Normalizing hex color values (ensuring # prefix).
   * - Structuring badge data into the 'apex_badge' options key.
   * - Preserving original link options that may have been cleared by
   *   the link widget.
   *
   * @param array<string, mixed> $settings
   *   The badge settings from form submission with keys:
   *   - type: (string) The badge type key.
   *   - custom_text: (string) Custom badge text.
   *   - expires_date: (string) Expiration date.
   *   - expires_time: (string) Expiration time.
   *   - style: (string) Badge visual style.
   *   - text_size: (int) Text size in pixels.
   *   - bg_color: (string) Background hex color.
   *   - text_color: (string) Text hex color.
   *   - _remove_badge: (bool) Flag indicating badge should be removed.
   * @param array<string, mixed> $originalOptions
   *   The original link options before the link widget processed them.
   * @param array<string, mixed> $currentOptions
   *   The current link options after the link widget has processed them.
   *
   * @return array<string, mixed>
   *   The merged and normalized link options array.
   */
  public function normalize(array $settings, array $originalOptions, array $currentOptions): array;

}
