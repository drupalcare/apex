<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Attaches a pattern's own style sheet where the pattern renders.
 *
 * The trigger is the authored class: a paragraph whose class field carries a
 * `pb-sl-<family>` token gets `apex_patterns/pb-sl-base`, the family's shared
 * library and its later tiers; a `pb-sl-<family>--<variant>` token also gets
 * the variant's own library and its later tiers. A page downloads only the
 * families and variants it shows. The libraries are declared in
 * apex_patterns.libraries.yml and by PatternLibraryHooks; whether one exists
 * is asked of core's library discovery, so there is no hand list to keep in
 * step. Nothing is written to the page beyond the `pb-sl` marker class.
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
   * @param \Drupal\Core\Asset\LibraryDiscoveryInterface $libraryDiscovery
   *   Tells whether a family or variant library exists. Service
   *   `library.discovery`, never `library.discovery.collector`, which Drupal
   *   12 removes.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly LibraryDiscoveryInterface $libraryDiscovery,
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
    if (!$paragraph instanceof FieldableEntityInterface) {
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
      // (`pb-sl-carousel-3d` is one family). The token is editor input: it is
      // only compared with library names, never put into a path or printed.
      $family = explode('--', substr($token, strlen(self::PATTERN_PREFIX) + 1), 2)[0];
      if ($family === '') {
        continue;
      }
      $global = self::PATTERN_PREFIX . '-' . $family;
      foreach ($this->tierLibraries($global, 1) as $library) {
        $libraries[$library] = TRUE;
      }
      if ($global !== $token) {
        foreach ($this->tierLibraries($token, 2) as $library) {
          $libraries[$library] = TRUE;
        }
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
   * The existing libraries of one family or variant, lowest tier first.
   *
   * Tier 1 is the family's shared library and tier 2 the variant's own; the
   * later tiers of the same kind (3, 5, ... or 4, 6, ...) follow. A missing
   * tier is a gap, not an end: every tier up to the maximum is asked.
   *
   * @param string $class
   *   The family's global class or the variant class.
   * @param int $first
   *   The tier: 1 for a family, 2 for a variant.
   *
   * @return list<string>
   *   Library names with the extension prefix.
   */
  private function tierLibraries(string $class, int $first): array {
    $found = [];
    for ($tier = $first; $tier <= PatternLibraryHooks::MAX_TIER; $tier += 2) {
      $name = $first === 1
        ? PatternLibraryHooks::familyLibrary($class, $tier)
        : PatternLibraryHooks::variantLibrary($class, $tier);
      if ($this->libraryDiscovery->getLibraryByName(PatternLibraryHooks::EXTENSION, $name) === FALSE) {
        continue;
      }
      $found[] = PatternLibraryHooks::EXTENSION . '/' . $name;
    }
    return $found;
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
