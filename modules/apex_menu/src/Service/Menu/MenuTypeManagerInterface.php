<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Service\Menu;

/**
 * Interface for menu type manager service.
 *
 * Provides menu type definitions, configuration options, and library
 * management for different menu display types.
 *
 * @package Drupal\apex_menu\Service\Menu
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MenuTypeManagerInterface {

  /**
   * Gets available menu types.
   *
   * @return array<string, string>
   *   An associative array of menu type IDs to labels.
   */
  public function getMenuTypes(): array;

  /**
   * Gets available interaction modes.
   *
   * @return array<string, string>
   *   An associative array of interaction mode IDs to labels.
   */
  public function getInteractionModes(): array;

  /**
   * Gets available breakpoint options.
   *
   * @return array<int|string, string>
   *   An associative array of breakpoint values to labels.
   */
  public function getBreakpointOptions(): array;

  /**
   * Gets available mega menu layout options.
   *
   * @return array<string, string>
   *   An associative array of layout IDs to labels.
   */
  public function getMegaMenuLayouts(): array;

  /**
   * Gets available alignment options.
   *
   * @return array<string, string>
   *   An associative array of alignment IDs to labels.
   */
  public function getAlignmentOptions(): array;

  /**
   * Gets available expand direction options.
   *
   * @return array<string, string>
   *   An associative array of direction IDs to labels.
   */
  public function getExpandDirections(): array;

  /**
   * Gets the library name for a menu type and interaction mode.
   *
   * @param string $menuType
   *   The menu type ID.
   * @param string $interactionMode
   *   The interaction mode ID.
   *
   * @return string
   *   The library name to attach.
   */
  public function getLibraryName(string $menuType, string $interactionMode): string;

  /**
   * Gets the template name for a menu type.
   *
   * @param string $menuType
   *   The menu type ID.
   *
   * @return string
   *   The template name.
   */
  public function getTemplateName(string $menuType): string;

  /**
   * Capability: the click/hover interaction mode applies.
   */
  public const CAP_INTERACTION = 'interaction';

  /**
   * Capability: the responsive breakpoint and animation speeds apply.
   */
  public const CAP_RESPONSIVE = 'responsive';

  /**
   * Capability: the mega panel layout options apply.
   */
  public const CAP_MEGA_LAYOUT = 'mega_layout';

  /**
   * Capability: level-2 submenu headers apply.
   *
   * Deliberately separate from CAP_MEGA_LAYOUT: the standard menu renders
   * level-2 headers (the `apex-menu__submenu--header` class that
   * ApexMenuHooks::preprocessApexMenu() composes) without having mega panels.
   */
  public const CAP_MEGA_HEADERS = 'mega_headers';

  /**
   * Capability: horizontal alignment of the menu bar applies.
   */
  public const CAP_ALIGNMENT = 'alignment';

  /**
   * Capability: the submenu expand direction applies.
   */
  public const CAP_EXPAND_DIRECTION = 'expand_direction';

  /**
   * Lists the capabilities each menu type supports.
   *
   * The one owner of "does this setting apply to this menu type": the block
   * form marks each conditional element with the capability it needs and
   * hands this map to the admin behavior.
   *
   * @return array<string, list<string>>
   *   Supported capability names, keyed by menu type ID.
   */
  public function getTypeCapabilities(): array;

  /**
   * Checks if a menu type supports mega menu features.
   *
   * @param string $menuType
   *   The menu type ID.
   *
   * @return bool
   *   TRUE if the menu type supports mega menu features.
   */
  public function supportsMegaMenu(string $menuType): bool;

  /**
   * Converts a mega menu layout class to a CSS grid-template-columns value.
   *
   * The returned value is used as the --apex-mega-grid CSS custom property,
   * set as an inline style on the .apex-menu__megamenu element by the Twig
   * macro. CSS custom properties inherit to descendants, so the submenu grid
   * picks up the value via: grid-template-columns: var(--apex-mega-grid, 1fr).
   *
   * Returns empty string for single-column layout (mega-1) since no column
   * override is needed — the CSS fallback 1fr applies.
   *
   * @param string $layoutClass
   *   The mega layout class (e.g., 'mega-2-1', 'mega-1-1-1').
   *
   * @return string
   *   The CSS grid-template-columns value, or empty string for single column.
   *   Examples:
   *   - 'mega-2-1'   → 'minmax(0,2fr) minmax(0,1fr)'
   *   - 'mega-1-1-1' → 'minmax(0,1fr) minmax(0,1fr) minmax(0,1fr)'
   *   - 'mega-1'     → ''
   */
  public function classToMegaGridColumns(string $layoutClass): string;

  /**
   * Clamps a stored menu type to one this module can actually render.
   *
   * Block configuration is a trust boundary (config import, `drush cset`
   * bypass the form). An unknown type derives a suggestion with no template,
   * falls back to the `apex_menu` base hook whose `apex-menu.html.twig` does
   * not exist, and the page fails with a Twig LoaderError.
   *
   * @param string $menuType
   *   The stored menu type.
   *
   * @return string
   *   The type if this module ships a template for it, otherwise the default.
   */
  public function normalizeType(string $menuType): string;

  /**
   * Clamps a stored breakpoint to one that has a style sheet.
   *
   * The same trust boundary as normalizeType(). build() interpolates this into
   * a library name (`apex_menu/type-{type}-bp-{n}`) and Drupal silently skips
   * a library it cannot find, so an unknown value leaves the menu without its
   * responsive style sheets.
   *
   * @param string $breakpoint
   *   The stored breakpoint.
   *
   * @return string
   *   The breakpoint if a style sheet exists for it, otherwise the default.
   */
  public function normalizeBreakpoint(string $breakpoint): string;

}
