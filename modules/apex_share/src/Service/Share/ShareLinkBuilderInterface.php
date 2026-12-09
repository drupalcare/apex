<?php

declare(strict_types=1);

namespace Drupal\apex_share\Service\Share;

/**
 * Interface for the share link builder service.
 *
 * Builds social media share URLs for a given page URL and title,
 * using platform definitions from apex_social's PlatformRegistry.
 *
 * @package Drupal\apex_share\Service\Share
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ShareLinkBuilderInterface {

  /**
   * Builds share links for the given page.
   *
   * Returns only platforms that are both enabled in theme settings
   * and have a share URL pattern defined.
   *
   * @param string $pageUrl
   *   The absolute URL of the page to share.
   * @param string $pageTitle
   *   The page title.
   *
   * @return array<int, array{platform: string, url: string, label: string, svg: string, color: string|null, is_email: bool, new_tab: bool}>
   *   An indexed array of share link data. Each item contains:
   *   - platform: (string) The platform identifier.
   *   - url: (string) The fully built share URL.
   *   - label: (string) The human-readable platform name.
   *   - svg: (string) The SVG icon markup.
   *   - color: (string) The brand color hex value.
   *   - is_email: (bool) Whether this is a mailto: link.
   *   - new_tab: (bool) Whether the link opens in a new tab.
   */
  public function buildShareLinks(string $pageUrl, string $pageTitle): array;

  /**
   * Gets platforms that have share URL patterns.
   *
   * @return array<string, string>
   *   An associative array of platform IDs to labels for platforms
   *   that support sharing via URL pattern.
   */
  public function getShareablePlatforms(): array;

  /**
   * Checks whether a platform has a share URL pattern.
   *
   * @param string $platformId
   *   The platform identifier.
   *
   * @return bool
   *   TRUE if the platform has a share URL pattern.
   */
  public function hasShareUrl(string $platformId): bool;

  /**
   * Gets the enabled platforms from theme settings.
   *
   * @return array<int, string>
   *   An indexed array of enabled platform IDs.
   */
  public function getEnabledPlatforms(): array;

  /**
   * Gets the enabled content types from theme settings.
   *
   * @return array<int, string>
   *   An indexed array of enabled content type machine names.
   */
  public function getEnabledContentTypes(): array;

}
