<?php

declare(strict_types=1);

namespace Drupal\apex_menu_icon;

use Drupal\apex_menu\Service\Menu\MenuIconProviderInterface;
use Drupal\menu_link_content\MenuLinkContentInterface;

/**
 * Interface for the menu icon manager service.
 *
 * Extends `apex_menu`'s MenuIconProviderInterface, which supplies ::buildIcon()
 * and the cacheability methods; the parent never names this module.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MenuIconManagerInterface extends MenuIconProviderInterface {

  /**
   * Default icon size in pixels.
   *
   * Owner of the per-item size fallback. Config YAML cannot reference PHP, so
   * MenuIconDefaultsDriftTest asserts config/install default_size equals it.
   */
  public const DEFAULT_ICON_SIZE = 16;

  /**
   * Bounds for a per-link icon height and width, in px.
   *
   * The per-link form's #min/#max and the render-time clamp in
   * MenuIconManager::getIconData() read these; link options can arrive with
   * no form involved (import, migration, JSON:API).
   */
  public const MIN_ICON_DIMENSION = 8;
  public const MAX_ICON_DIMENSION = 128;

  /**
   * Default icon position relative to the menu text.
   *
   * Owner of the per-item position fallback; see DEFAULT_ICON_SIZE.
   */
  public const DEFAULT_ICON_POSITION = 'before';

  /**
   * The positions `apex_menu`'s item.twig can actually render.
   *
   * The keys live here and the labels derive from them in
   * ::getAvailablePositions(), so the render path can validate a stored
   * position without the translation container.
   *
   * Exhaustive in the consumer: `apex_menu`'s `components/item/item.twig`
   * branches on them at :119, :130 and :144 with no else, so a fourth value
   * renders no icon.
   *
   * @var list<string>
   */
  public const ICON_POSITIONS = ['before', 'after', 'replace'];

  /**
   * Default gap between the icon and the menu text, in pixels.
   *
   * The rendered default is `--apex-menu-icon-gap: var(--apex-px6)` in
   * `components/icon/icon.css` (`@layer apex.tokens`). This constant only lets
   * PHP recognize an unchanged value and emit nothing; the two are pinned by
   * MenuIconDefaultsDriftTest.
   */
  public const DEFAULT_ICON_GAP = 6;

  /**
   * Bounds for the icon/text gap, in pixels.
   *
   * Enforced by the settings form's #min/#max and by the render-time clamp in
   * ApexMenuIconHooks::pageAttachments(), since config can arrive by import.
   */
  public const MIN_ICON_GAP = 0;
  public const MAX_ICON_GAP = 20;

  /**
   * Whether icon transitions are on by default.
   *
   * As with DEFAULT_ICON_GAP the rendered default lives in the style sheet
   * (`--apex-menu-icon-transition`); TRUE here means "emit nothing".
   */
  public const DEFAULT_ENABLE_TRANSITIONS = TRUE;

  /**
   * Gets icon data for a menu link content entity.
   *
   * A thin entity-shaped wrapper over MenuIconProviderInterface::buildIcon(),
   * which owns the opt-in, the SVG sanitizer and the NULL cases.
   *
   * @param \Drupal\menu_link_content\MenuLinkContentInterface $menuLink
   *   The menu link content entity.
   *
   * @return array{svg: string, position: string, height: int, width: int, color: string}|null
   *   The `apex_menu_icon:icon` prop set:
   *   - svg: sanitized SVG markup.
   *   - position: 'before', 'after' or 'replace'.
   *   - height, width: icon box in pixels.
   *   - color: icon color, or empty to inherit `currentcolor`.
   *   NULL when the menu is not opted in, or the link has no usable icon.
   */
  public function getIconData(MenuLinkContentInterface $menuLink): ?array;

  /**
   * Gets all available icon positions.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup|string>
   *   An associative array of icon positions keyed by machine name.
   */
  public function getAvailablePositions(): array;

  /**
   * Gets all available icon sizes.
   *
   * @return array<int, string>
   *   An associative array of icon sizes keyed by pixel value.
   */
  public function getAvailableSizes(): array;

  /**
   * Sanitizes SVG code for safe output.
   *
   * @param string $svg
   *   The SVG code to sanitize.
   *
   * @return string
   *   The sanitized SVG code.
   */
  public function sanitizeSvg(string $svg): string;

  /**
   * Normalizes and validates an icon color for safe output.
   *
   * Ensures the `#` prefix (bare 6-digit hex is accepted), then routes the
   * value through the suite's CSS color guard; unsafe values become an empty
   * string, which renders as `currentcolor`.
   *
   * Called on both the save boundary and ::buildIcon(). The color lands in an
   * inline `--apex-menu-icon-color` property, where Attribute escaping stops
   * quote break-out but not declaration injection.
   *
   * @param string $color
   *   The raw color value, with or without the `#` prefix.
   *
   * @return string
   *   The sanitized color, or an empty string if absent or unsafe.
   */
  public function sanitizeColor(string $color): string;

}
