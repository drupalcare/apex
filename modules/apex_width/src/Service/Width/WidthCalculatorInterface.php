<?php

declare(strict_types=1);

namespace Drupal\apex_width\Service\Width;

use Drupal\apex_width\ApexWidthDefaults;
use Drupal\node\NodeInterface;

/**
 * Interface for Width Calculator service.
 *
 * This service calculates the final width to be applied based on the
 * priority hierarchy: node > bundle > site.
 *
 * The default constants resolve to the canonical owner
 * \Drupal\apex_width\ApexWidthDefaults, keeping the service fallbacks, form
 * defaults, and config schema in sync.
 *
 * @package Drupal\apex_width\Service\Width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface WidthCalculatorInterface {

  /**
   * Default width value.
   */
  public const DEFAULT_WIDTH_VALUE = ApexWidthDefaults::GLOBAL_VALUE;

  /**
   * Default width unit.
   */
  public const DEFAULT_WIDTH_UNIT = ApexWidthDefaults::GLOBAL_UNIT;

  /**
   * Valid width units.
   */
  public const VALID_UNITS = ['px', 'rem'];

  /**
   * Calculates the current width based on priority hierarchy.
   *
   * Priority order: node width > bundle width > site width.
   *
   * @param string $themeName
   *   The theme whose settings decide it: the theme being rendered, or the
   *   default theme for a reader in the admin theme that shows the front-end
   *   width (the node form).
   * @param \Drupal\node\NodeInterface|null $node
   *   The current node, if viewing a node page.
   *
   * @return array{value: float, unit: string, source: string}
   *   An array with keys:
   *   - value: (float) The width value (supports decimals like 1.5rem).
   *   - unit: (string) The width unit ('px' or 'rem').
   *   - source: (string) Where the width came from ('node', 'bundle', 'site').
   */
  public function calculateWidth(string $themeName, ?NodeInterface $node = NULL): array;

  /**
   * Gets the site-wide width setting.
   *
   * @param string $themeName
   *   The theme whose settings decide it: the theme being rendered, or the
   *   default theme for a reader in the admin theme that shows the front-end
   *   width (the node form).
   *
   * @return array{value: float, unit: string}
   *   An array with 'value' and 'unit' keys.
   */
  public function getSiteWidth(string $themeName): array;

  /**
   * Gets the bundle-specific width setting.
   *
   * @param string $bundle
   *   The content type machine name.
   * @param string $themeName
   *   The theme whose settings decide it: the theme being rendered, or the
   *   default theme for a reader in the admin theme that shows the front-end
   *   width (the node form).
   *
   * @return array{value: float, unit: string}|null
   *   An array with 'value' and 'unit' keys, or NULL if not set.
   */
  public function getBundleWidth(string $bundle, string $themeName): ?array;

  /**
   * Saves a bundle-specific width setting.
   *
   * Upserts the apex_type_width config entity for the bundle. Callers pass a
   * value greater than zero; a zero/blank value means "inherit global" and
   * should be routed to deleteBundleWidth() instead.
   *
   * @param string $bundle
   *   The content type machine name (the config entity ID).
   * @param float $value
   *   The width value (supports decimals like 1.5rem).
   * @param string $unit
   *   The width unit ('px' or 'rem').
   *
   * @return void
   *   This method returns nothing.
   */
  public function saveBundleWidth(string $bundle, float $value, string $unit): void;

  /**
   * Deletes a bundle-specific width setting.
   *
   * Removes the apex_type_width config entity for the bundle, so the bundle
   * inherits the global width again.
   *
   * @param string $bundle
   *   The content type machine name (the config entity ID).
   *
   * @return void
   *   This method returns nothing.
   */
  public function deleteBundleWidth(string $bundle): void;

  /**
   * Deletes every bundle-specific width setting.
   *
   * Removes all apex_type_width config entities, so every content type
   * inherits the global width again. Called when the per-content-type
   * feature is turned off.
   *
   * @return int
   *   The number of bundle widths that were deleted.
   */
  public function deleteAllBundleWidths(): int;

  /**
   * Gets the node-specific width setting.
   *
   * @param int $nodeId
   *   The node ID.
   * @param string $themeName
   *   The theme whose settings decide it: the theme being rendered, or the
   *   default theme for a reader in the admin theme that shows the front-end
   *   width (the node form).
   *
   * @return array{value: float, unit: string}|null
   *   An array with 'value' and 'unit' keys, or NULL if not set.
   */
  public function getNodeWidth(int $nodeId, string $themeName): ?array;

  /**
   * Saves a node-specific width setting.
   *
   * @param int $nodeId
   *   The node ID.
   * @param float $value
   *   The width value (supports decimals like 1.5rem).
   * @param string $unit
   *   The width unit ('px' or 'rem').
   *
   * @return void
   *   This method returns nothing.
   */
  public function saveNodeWidth(int $nodeId, float $value, string $unit): void;

  /**
   * Deletes a node-specific width setting.
   *
   * @param int $nodeId
   *   The node ID.
   *
   * @return void
   *   This method returns nothing.
   */
  public function deleteNodeWidth(int $nodeId): void;

  /**
   * Counts the stored per-node width overrides.
   *
   * A row exists only for an enabled override with a value above zero. The
   * theme-settings form uses the count to lock the per-node toggle, since
   * turning the feature off would orphan editor-entered data that, unlike
   * per-type widths, is not in a config export.
   *
   * @return int
   *   The number of nodes with a stored width override.
   */
  public function countNodeWidths(): int;

  /**
   * Deletes every per-node width override.
   *
   * The escape hatch behind the locked per-node toggle, reached only from a
   * confirm form.
   *
   * @return int
   *   The number of node widths that were deleted.
   */
  public function deleteAllNodeWidths(): int;

}
