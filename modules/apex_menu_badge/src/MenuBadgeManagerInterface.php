<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\menu_link_content\MenuLinkContentInterface;

/**
 * Interface for the menu badge manager service.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MenuBadgeManagerInterface {

  /**
   * Gets badge data for a menu link content entity.
   *
   * @param \Drupal\menu_link_content\MenuLinkContentInterface $menuLink
   *   The menu link content entity.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   The caller's collector; receives the tags and max-age the answer
   *   depends on (an expiry, a "New" window), including for a NULL answer.
   *
   * @return array{type: string, text: string, style: string, text_size: int, bg_color: string, text_color: string, css_class: string}|null
   *   An array containing badge data with keys:
   *   - type: The badge type (e.g., 'new', 'sale', 'custom').
   *   - text: The display text for the badge.
   *   - style: The visual style variant.
   *   - css_class: Generated CSS class string.
   *   Returns NULL if no badge is configured or if expired.
   */
  public function getBadgeData(MenuLinkContentInterface $menuLink, RefinableCacheableDependencyInterface $cacheability): ?array;

  /**
   * Checks if a badge has expired based on its expiration date.
   *
   * @param \Drupal\menu_link_content\MenuLinkContentInterface $menuLink
   *   The menu link content entity.
   *
   * @return bool
   *   TRUE if the badge has expired, FALSE otherwise.
   */
  public function isBadgeExpired(MenuLinkContentInterface $menuLink): bool;

  /**
   * Gets the default badge text for a given badge type.
   *
   * @param string $type
   *   The badge type key.
   *
   * @return string
   *   The translated default text for the badge type.
   */
  public function getDefaultBadgeText(string $type): string;

  /**
   * Gets all available badge types.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   An associative array of badge types keyed by machine name.
   */
  public function getAvailableBadgeTypes(): array;

  /**
   * Gets all available badge styles.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   An associative array of badge styles keyed by machine name.
   */
  public function getAvailableBadgeStyles(): array;

  /**
   * Gets all available badge text sizes.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   An associative array of text sizes keyed by size value.
   */
  public function getAvailableTextSizes(): array;

}
