<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Color;
use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Icons, rail groups and title markup for the theme settings sections.
 *
 * Every icon is a Google Material Symbols Outlined SVG kept as its own file in
 * this module's icons/ folder, with its viewBox trimmed to the drawing. The
 * files are the single source of the drawings: buildSprite() turns them into
 * one hidden <symbol> sprite on the form, and every icon on the page is an
 * <svg class="apex-icon"><use href="#apex-ic-NAME"></svg> that paints in the
 * text color (currentColor).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class AccordionIconRegistry {

  /**
   * The sprite id prefix; a symbol id is this plus the icon file name.
   */
  public const SYMBOL_PREFIX = 'apex-ic-';

  /**
   * The icon file name (without .svg) for each section key.
   *
   * @var array<string, string>
   */
  private const ICONS = [
    'apex_status_dashboard' => 'dashboard',
    'blueprint' => 'map',
    'global' => 'public',
    'predefined_color_schemes' => 'palette',
    'libraries_fonts' => 'font_download',
    'apex_page' => 'article',
    'overlay_search' => 'search',
    'overlay_login' => 'login',
    'highlight' => 'star',
    'header' => 'web_asset',
    'nav_primary' => 'menu',
    'nav_offcanvas' => 'side_navigation',
    'hero' => 'wallpaper',
    'top_container' => 'vertical_align_top',
    'messages' => 'notifications',
    'title' => 'title',
    'breadcrumb' => 'route',
    'content_above' => 'expand_less',
    'main_container' => 'dashboard',
    'content_below' => 'expand_more',
    'bottom_container' => 'vertical_align_bottom',
    'footer_container' => 'call_to_action',
    'nav_footer' => 'explore',
    'copyright' => 'copyright',
    'comments' => 'comment',
    'back_to_top' => 'arrow_upward',
    'preloader' => 'hourglass_empty',
    'performance' => 'speed',
    'share' => 'share',
    'table_styling' => 'table_chart',
    'search_results' => 'manage_search',
    'code_fusion' => 'code',
    'logo' => 'image',
    'favicon' => 'tab',
    'theme_settings' => 'visibility',
  ];

  /**
   * The rail group of each section key, in rail order within the group.
   *
   * A section not listed here (a custom sub-theme region, or a section a
   * module adds later) is shown in the 'other' group.
   *
   * @var array<string, string>
   */
  public const SECTION_GROUPS = [
    'apex_status_dashboard' => 'start',
    'blueprint' => 'start',
    'global' => 'site',
    'predefined_color_schemes' => 'site',
    'libraries_fonts' => 'site',
    'apex_page' => 'site',
    'overlay_search' => 'top',
    'overlay_login' => 'top',
    'highlight' => 'top',
    'header' => 'top',
    'nav_primary' => 'top',
    'nav_offcanvas' => 'top',
    'hero' => 'top',
    'top_container' => 'content',
    'messages' => 'content',
    'title' => 'content',
    'breadcrumb' => 'content',
    'content_above' => 'content',
    'main_container' => 'content',
    'content_below' => 'content',
    'bottom_container' => 'content',
    'footer_container' => 'footer',
    'nav_footer' => 'footer',
    'copyright' => 'footer',
    'comments' => 'features',
    'back_to_top' => 'features',
    'preloader' => 'features',
    'performance' => 'features',
    'share' => 'features',
    'table_styling' => 'features',
    'search_results' => 'features',
    'code_fusion' => 'features',
    'logo' => 'core',
    'favicon' => 'core',
    'theme_settings' => 'core',
  ];

  /**
   * The icon of each rail group, in rail order.
   *
   * @var array<string, string>
   */
  public const GROUP_ICONS = [
    'start' => 'rocket_launch',
    'site' => 'public',
    'top' => 'vertical_align_top',
    'content' => 'dashboard',
    'footer' => 'call_to_action',
    'features' => 'bolt',
    'core' => 'tune',
    'other' => 'layers',
  ];

  /**
   * The folder that holds one SVG file per icon.
   */
  public static function iconDirectory(): string {
    return dirname(__DIR__, 3) . '/icons';
  }

  /**
   * Gets the icon file name mapped to a section, or '' when none is.
   *
   * @param string $sectionId
   *   The section key (e.g. 'global', 'header').
   *
   * @return string
   *   The icon file name without .svg.
   */
  public static function iconName(string $sectionId): string {
    return self::ICONS[$sectionId] ?? '';
  }

  /**
   * Gets the rail group of a section.
   *
   * @param string $sectionId
   *   The section key.
   *
   * @return string
   *   A key of GROUP_ICONS; 'other' for an unlisted section.
   */
  public static function groupOf(string $sectionId): string {
    return self::SECTION_GROUPS[$sectionId] ?? 'other';
  }

  /**
   * Gets the markup that draws one icon from the sprite.
   *
   * @param string $iconName
   *   The icon file name without .svg.
   *
   * @return string
   *   A decorative inline SVG that uses the sprite symbol, or '' for a bad
   *   name.
   */
  public static function useIcon(string $iconName): string {
    if (preg_match('/^[a-z0-9_]+$/', $iconName) !== 1) {
      return '';
    }
    return '<svg class="apex-icon" aria-hidden="true" focusable="false">'
      . '<use href="#' . self::SYMBOL_PREFIX . $iconName . '"/></svg>';
  }

  /**
   * Gets the icon markup for a section.
   *
   * @param string $sectionId
   *   The section key (e.g. 'global', 'header', 'blueprint').
   *
   * @return string
   *   The icon markup, or '' when no icon is mapped.
   */
  public static function getIcon(string $sectionId): string {
    $name = self::iconName($sectionId);
    return $name === '' ? '' : self::useIcon($name);
  }

  /**
   * Builds the section title: an icon tile, then the label.
   *
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The section label (e.g. 'Primary Navigation').
   * @param string $iconId
   *   The section key whose icon is shown (e.g. 'header', 'global').
   *
   * @return \Drupal\Component\Render\MarkupInterface|string
   *   The safe markup for the section title.
   */
  public static function buildTitle(
    string|TranslatableMarkup $label,
    string $iconId = '',
  ): MarkupInterface|string {
    $icon = $iconId !== '' ? self::getIcon($iconId) : '';
    $tile = $icon !== ''
      ? '<span class="apex-section__tile" aria-hidden="true">' . $icon . '</span>'
      : '';
    // Translated text is already safe markup, as everywhere in Drupal; a
    // plain string (a region label from config) is escaped.
    $text = $label instanceof MarkupInterface ? (string) $label : Html::escape($label);
    return Markup::create(
      $tile . '<span class="apex-section__label">' . $text . '</span>'
    );
  }

  /**
   * Builds the hidden sprite holding one <symbol> per icon file.
   *
   * Each symbol is rebuilt from the file's viewBox and path data only, so
   * nothing else in a file can reach the page.
   *
   * @return string
   *   The sprite markup, or '' when the folder holds no readable icon.
   */
  public static function buildSprite(): string {
    $symbols = '';
    foreach (glob(self::iconDirectory() . '/*.svg') ?: [] as $file) {
      $name = basename($file, '.svg');
      $source = file_get_contents($file);
      if (preg_match('/^[a-z0-9_]+$/', $name) !== 1 || !is_string($source)) {
        continue;
      }
      if (preg_match('/viewBox="([-0-9. ]+)"/', $source, $box) !== 1) {
        continue;
      }
      // A path keeps its own fill only when core's Color accepts it as a hex
      // color (the APEX logo's blue and teal); anything else paints in
      // currentColor.
      preg_match_all('/<path(?: fill="([^"]*)")? d="([-0-9.,a-zA-Z ]+)"/', $source, $paths, PREG_SET_ORDER);
      if ($paths === []) {
        continue;
      }
      $symbols .= '<symbol id="' . self::SYMBOL_PREFIX . $name . '" viewBox="' . $box[1] . '">';
      foreach ($paths as $path) {
        $fill = str_starts_with($path[1], '#') && Color::validateHex($path[1]) ? $path[1] : 'currentColor';
        $symbols .= '<path fill="' . $fill . '" d="' . $path[2] . '"/>';
      }
      $symbols .= '</symbol>';
    }
    return $symbols === ''
      ? ''
      : '<svg class="apex-icon-sprite" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" hidden>' . $symbols . '</svg>';
  }

}
