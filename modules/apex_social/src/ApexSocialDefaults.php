<?php

declare(strict_types=1);

namespace Drupal\apex_social;

/**
 * Canonical default values for the Social Icons block settings.
 *
 * Single source of truth for every scalar block setting whose default is
 * declared in more than one place (the block plugin defaultConfiguration(),
 * its build() fallbacks, and the config schema `default_value`). Consumers
 * reference these constants; the config schema mirrors the same literals.
 * A drift unit test asserts schema and constants stay in sync.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexSocialDefaults {

  /**
   * Icon size (small, medium, large).
   */
  public const SIZE = 'medium';

  /**
   * Color mode (brand, custom).
   */
  public const COLOR_MODE = 'brand';

  /**
   * Custom color hex value; empty until a custom color is chosen.
   */
  public const CUSTOM_COLOR = '';

  /**
   * Icon shape (circle, rounded, square, pill).
   */
  public const SHAPE = 'circle';

  /**
   * Fill style (none, solid, outline).
   */
  public const FILL = 'none';

  /**
   * The icon artwork each fill style draws, keyed by fill.
   *
   * With no fill the logo is cut out of its own disc (`icon` in
   * platforms.yml). A solid tile or an outline ring is already the shape, so
   * it holds the logo alone (`icon_glyph`); a disc there would draw a second
   * shape inside the first. apex_share renders the same icons and reads this.
   *
   * @var array<string, 'disc'|'glyph'>
   */
  public const FILL_ARTWORK = [
    'none' => 'disc',
    'solid' => 'glyph',
    'outline' => 'glyph',
  ];

  /**
   * Display style (icon_only, icon_label, label_only), as apex_share's.
   */
  public const STYLE = 'icon_only';

  /**
   * Hover effect (scale, bounce, lift, glow).
   */
  public const HOVER = 'scale';

  /**
   * Entrance animation (none, fade, slide).
   */
  public const ENTRANCE = 'none';

  /**
   * Show tooltips on hover.
   */
  public const TOOLTIP = FALSE;

}
