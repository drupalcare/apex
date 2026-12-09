<?php

declare(strict_types=1);

namespace Drupal\apex_form;

/**
 * The one owner of apex_form's dimension defaults and bounds.
 *
 * Defaults live as constants on `FormElementsFormBuilderInterface`; the px
 * bounds (border width 0-10, radius 0-50, padding 0-60) live here and the
 * schema `Range` follows via the drift test. Only the px pair is declared:
 * the rem pair and step derive via `DimensionFieldRange::fromPx()` so unit
 * flips do not lose value.
 *
 * @see \Drupal\apex_form\Service\Form\FormElementsFormBuilder
 * @see \Drupal\apex\Service\Form\Dimension\DimensionFieldRange
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexFormDefaults {

  /**
   * Whether float labels are on by default.
   *
   * FALSE: the behavior restyles every labeled field, so it is opt-in.
   */
  public const FLOAT_LABEL_ON = FALSE;

  /**
   * Default border width (px).
   */
  public const BORDER_WIDTH = 1;

  /**
   * Default corner radius (px).
   */
  public const BORDER_RADIUS = 4;

  /**
   * Default inline (horizontal) padding inside a form element (px).
   */
  public const PADDING_INLINE = 12;

  /**
   * Default block (vertical) padding inside a form element (px).
   */
  public const PADDING_BLOCK = 8;

  /**
   * The unit every default above is expressed in.
   */
  public const UNIT = 'px';

  /**
   * Default border style.
   */
  public const BORDER_STYLE = 'solid';

  /**
   * Default message design: B "Product" (capsule), owner 2026-10-26.
   *
   * Existing sites get it too: no post_update pins the old look.
   */
  public const MSG_DESIGN = 'product';

  /**
   * Whether messages (and toasts) are always dark by default.
   *
   * FALSE: the box follows the page's color scheme.
   */
  public const MSG_DARK_ON = FALSE;

  /**
   * The one list of message designs: machine name => library.
   *
   * Each library holds one design's look on the shared base
   * `apex_theme/messages`. The schema Choice for `form__msg_design_value`
   * and `apex_form.libraries.yml` follow this map through a drift test.
   *
   * @var array<string, string>
   */
  public const MSG_DESIGN_LIBRARIES = [
    'editorial' => 'apex_form/messages-editorial',
    'product' => 'apex_form/messages-product',
    'structured' => 'apex_form/messages-structured',
    'classic' => 'apex_form/messages-classic',
  ];

  /**
   * The add-on library that makes every design dark.
   */
  public const MSG_DARK_LIBRARY = 'apex_form/messages-dark';

  /**
   * The regions that can show a "Filter links" box: region => setting key.
   *
   * The one list. Only vertical navigation columns that can grow long are
   * here; a box in the top bar would read as site search, and footer menus
   * are short. The schema, the features list and the settings form follow
   * this map.
   *
   * @var array<string, string>
   */
  public const FILTER_REGIONS = [
    'nav_offcanvas' => 'form__filter_nav_offcanvas_on',
    'sidebar_first' => 'form__filter_sidebar_first_on',
    'sidebar_second' => 'form__filter_sidebar_second_on',
  ];

  /**
   * Whether a region's filter box is on by default.
   *
   * FALSE: the box adds a control to the region, so a site opts in.
   */
  public const FILTER_ON = FALSE;

  /**
   * The library that styles and drives the filter box.
   */
  public const FILTER_LIBRARY = 'apex_form/region-filter';

  /**
   * The two message-design settings and their defaults.
   *
   * The map the default dropper uses, so a stored default is never kept.
   *
   * @var array<string, string|bool>
   */
  public const MSG_DESIGN_SETTINGS = [
    'form__msg_design_value' => self::MSG_DESIGN,
    'form__msg_dark_on' => self::MSG_DARK_ON,
  ];

  /**
   * Returns the library for a stored design, falling back to the default.
   *
   * @param mixed $design
   *   The stored `form__msg_design_value` (NULL when absent).
   *
   * @return string
   *   A library name from MSG_DESIGN_LIBRARIES.
   */
  public static function messageDesignLibrary(mixed $design): string {
    return is_string($design) && isset(self::MSG_DESIGN_LIBRARIES[$design])
      ? self::MSG_DESIGN_LIBRARIES[$design]
      : self::MSG_DESIGN_LIBRARIES[self::MSG_DESIGN];
  }

  /**
   * Domain bounds in px, keyed by the setting stem.
   *
   * The stem is the key before `_value` / `_unit`, as composed by
   * `buildDimensionField()`.
   *
   * @var array<string, array{min: int, max: int}>
   */
  public const PX_RANGES = [
    'form__border_width' => ['min' => 0, 'max' => 10],
    'form__border_radius' => ['min' => 0, 'max' => 50],
    'form__padding_inline' => ['min' => 0, 'max' => 60],
    'form__padding_block' => ['min' => 0, 'max' => 60],
  ];

  /**
   * Returns the px bounds for a setting stem.
   *
   * @param string $stem
   *   The setting stem, e.g. `form__border_width`.
   *
   * @return array{min: int, max: int}
   *   The inclusive px bounds.
   */
  public static function rangeFor(string $stem): array {
    return self::PX_RANGES[$stem]
      ?? throw new \InvalidArgumentException(
        sprintf('No px range is declared for "%s".', $stem)
      );
  }

}
