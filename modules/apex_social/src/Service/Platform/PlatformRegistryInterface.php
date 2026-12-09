<?php

declare(strict_types=1);

namespace Drupal\apex_social\Service\Platform;

use Drupal\apex_social\ApexSocialDefaults;

/**
 * Interface for the social platform registry service.
 *
 * Provides access to built-in social media platform definitions including
 * their labels, brand colors, and SVG icons.
 *
 * @package Drupal\apex_social\Service\Platform
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PlatformRegistryInterface {

  /**
   * Gets all available social media platforms.
   *
   * @return array<string, array{label: string, color: string, icon: string, icon_glyph?: string}>
   *   An associative array of platforms keyed by platform ID. Each platform
   *   contains:
   *   - label: (string) The human-readable platform name.
   *   - color: (string) The brand color as a hex value.
   *   - icon: (string) The SVG markup for the platform icon.
   *   - icon_glyph: (string, optional) The logo alone, for filled shapes.
   */
  public function getPlatforms(): array;

  /**
   * Gets a single platform by its ID.
   *
   * @param string $id
   *   The platform identifier (e.g., 'facebook', 'twitter').
   *
   * @return array{label: string, color: string, icon: string, icon_glyph?: string}|null
   *   The platform definition array or NULL if not found. Contains:
   *   - label: (string) The human-readable platform name.
   *   - color: (string) The brand color as a hex value.
   *   - icon: (string) The SVG markup for the platform icon.
   *   - icon_glyph: (string, optional) The logo alone, for filled shapes.
   */
  public function getPlatform(string $id): ?array;

  /**
   * Gets the SVG icon markup for a platform.
   *
   * @param string $id
   *   The platform identifier.
   * @param string $fill
   *   The fill style (none, solid, outline). It picks the artwork through
   *   ApexSocialDefaults::FILL_ARTWORK: the disc icon with no fill, the logo
   *   alone in a solid tile or outline ring. A platform without logo-alone
   *   artwork, or an unknown fill, gets its disc icon.
   *
   * @return string
   *   The SVG markup or an empty string if platform not found.
   */
  public function getIcon(string $id, string $fill = ApexSocialDefaults::FILL): string;

  /**
   * Gets platform options for form select elements.
   *
   * @return array<string, string>
   *   An associative array of platform IDs to labels, suitable for
   *   use in form select elements.
   */
  public function getPlatformOptions(): array;

  /**
   * Checks if a platform ID is a built-in platform.
   *
   * @param string $id
   *   The platform identifier.
   *
   * @return bool
   *   TRUE if the platform is built-in, FALSE otherwise.
   */
  public function isBuiltIn(string $id): bool;

}
