<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Attaches a pattern's own style sheet where the pattern renders.
 *
 * The trigger is the authored class: a paragraph whose class field carries a
 * `pb-sl-<family>` token gets `apex_patterns/pb-sl-base` and the family's
 * library, so a page downloads only the families it uses. Nothing is injected
 * into this class and nothing is written to the page: it only names libraries
 * declared in apex_patterns.libraries.yml.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternStyleHooks {

  /**
   * The field the author writes the pattern's class into.
   */
  private const CLASS_FIELD = 'pb_display_css_classes';

  /**
   * The prefix every pattern class carries.
   */
  private const PATTERN_PREFIX = 'pb-sl';

  /**
   * The shared layer every family library depends on.
   */
  private const BASE_LIBRARY = 'apex_patterns/pb-sl-base';

  /**
   * The families that ship a style sheet (one library each).
   *
   * Not every family has one, so a token is never turned into a library name
   * blind: an undefined library is logged and ignored, leaving the page
   * unstyled. Keep in step with apex_patterns.libraries.yml.
   */
  private const FAMILIES_WITH_CSS = [
    'accordion',
    'alert',
    'backdrop',
    'band',
    'cards',
    'carousel',
    'carousel-3d',
    'flip',
    'form',
    'gallery',
    'grid',
    'hero',
    'icon-grid',
    'image',
    'links',
    'listing',
    'modal',
    'one-col',
    'overlay',
    'parallax',
    'quote',
    'shape',
    'slideshow',
    'split',
    'stat-strip',
    'tabs',
    'text',
    'three-col',
    'two-col',
    'widget',
  ];

  /**
   * The tabs bundle, and the field that holds its tab items.
   */
  private const TABS_BUNDLE = 'tabs_bundle';

  /**
   * The tabs bundle's tab-items field.
   */
  private const TAB_ITEMS_FIELD = 'pb_content_tab_section';

  /**
   * The variant class of the icon-tabs pattern.
   */
  private const ICON_TABS_CLASS = 'pb-sl-tabs--icon';

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Used to attach the icon font only where its module is installed.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Tells whether the active theme is an APEX theme.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * Implements hook_preprocess_paragraph().
   *
   * Acts only under an APEX theme: the pattern style sheets spend APEX's
   * `--r-*` and `--apex-*` tokens, which no other theme defines, so under
   * Olivero or Claro they would load unstyled-looking rules for nothing. The
   * answer varies by active theme, so the paragraph carries the theme context.
   *
   * @param array<string, mixed> $variables
   *   The paragraph template variables, by reference.
   */
  #[Hook('preprocess_paragraph')]
  public function preprocessParagraph(array &$variables): void {
    $variables['#cache']['contexts'][] = 'theme';
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }
    $paragraph = $variables['paragraph'] ?? NULL;
    if (!is_object($paragraph)
      || !method_exists($paragraph, 'hasField')) {
      return;
    }
    if (!$paragraph->hasField(self::CLASS_FIELD)) {
      $this->attachIconFont($variables, $paragraph, '');
      return;
    }
    $field = $paragraph->get(self::CLASS_FIELD);
    $authored = $field->isEmpty() ? '' : $field->value;
    $this->attachIconFont($variables, $paragraph, is_string($authored) ? $authored : '');
    if ($field->isEmpty()) {
      return;
    }
    $value = $field->value;
    if (!is_string($value) || $value === '') {
      return;
    }

    $libraries = [];
    foreach (preg_split('/\s+/', trim($value)) ?: [] as $token) {
      if ($token === self::PATTERN_PREFIX) {
        $libraries[self::BASE_LIBRARY] = TRUE;
        continue;
      }
      if (!str_starts_with($token, self::PATTERN_PREFIX . '-')) {
        continue;
      }
      $libraries[self::BASE_LIBRARY] = TRUE;
      // The family is everything before `--`, never before the first `-`
      // (`pb-sl-carousel-3d` is one family).
      $family = explode('--', substr($token, strlen(self::PATTERN_PREFIX) + 1), 2)[0];
      if ($family !== '' && in_array($family, self::FAMILIES_WITH_CSS, TRUE)) {
        $libraries['apex_patterns/pb-sl-' . $family] = TRUE;
      }
    }

    foreach (array_keys($libraries) as $library) {
      $variables['#attached']['library'][] = $library;
    }

    // Every pattern rule is scoped to the bare `pb-sl` marker, so a paragraph
    // carrying a `pb-sl-<family>` class without it got none of the shared
    // tokens (card border, edge, grounds): measured 2026-10-24 in the library,
    // a Top tasks card computed a 0px border. The author writes the family
    // class; the module adds its own marker.
    if ($libraries !== [] && !in_array(self::PATTERN_PREFIX, preg_split('/\s+/', trim($value)) ?: [], TRUE)) {
      $variables['attributes']['class'][] = self::PATTERN_PREFIX;
    }
  }

  /**
   * Attaches the Material Symbols font a tabs bundle's icon tabs need.
   *
   * The tabs template prints each icon tab's glyph as a Material Symbols
   * ligature but never attaches the font, which lives in paragraph_bundle_icon,
   * so on a page with no icon bundle the label shows as plain text. Only a tabs
   * bundle that carries the icon-tabs class or has an icon tab gets it, and
   * only the style (outlined, rounded or sharp) its tabs name.
   *
   * @param array<string, mixed> $variables
   *   The paragraph template variables, by reference.
   * @param object $paragraph
   *   The paragraph being preprocessed.
   * @param string $classes
   *   The paragraph's authored class string.
   */
  private function attachIconFont(array &$variables, object $paragraph, string $classes): void {
    if (!$paragraph instanceof ParagraphInterface
      || $paragraph->bundle() !== self::TABS_BUNDLE
      || !$paragraph->hasField(self::TAB_ITEMS_FIELD)
      || !$this->moduleHandler->moduleExists('paragraph_bundle_icon')) {
      return;
    }

    $styles = [];
    foreach ($paragraph->get(self::TAB_ITEMS_FIELD)->referencedEntities() as $tab) {
      if (!$tab instanceof ParagraphInterface
        || !$tab->hasField('pb_content_tab_name_icon')
        || !$tab->hasField('pb_content_tab_name')
        || $tab->get('pb_content_tab_name_icon')->isEmpty()
        || !$tab->get('pb_content_tab_name_icon')->value) {
        continue;
      }
      // The tab items decide the font, so their edits must reach this render.
      $variables['#cache']['tags'] = array_merge($variables['#cache']['tags'] ?? [], $tab->getCacheTags());
      $name = $tab->get('pb_content_tab_name')->value;
      if (is_string($name) && preg_match('/^\s*material-symbols-(outlined|rounded|sharp)\s*:/', $name, $match)) {
        $styles[$match[1]] = TRUE;
      }
    }

    // An icon-tabs paragraph whose tabs name no style still gets the default.
    $has_class = in_array(self::ICON_TABS_CLASS, preg_split('/\s+/', trim($classes)) ?: [], TRUE);
    if ($styles === [] && $has_class) {
      $styles['outlined'] = TRUE;
    }
    foreach (array_keys($styles) as $style) {
      $variables['#attached']['library'][] = 'paragraph_bundle_icon/paragraph-bundle-icon-' . $style;
    }
  }

}
