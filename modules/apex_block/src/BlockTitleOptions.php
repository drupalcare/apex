<?php

declare(strict_types=1);

namespace Drupal\apex_block;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The block title visibility and tag choices, in one place.
 *
 * The theme-settings defaults and each block's own form offer the same two
 * choices. They were two literal lists with different labels ("H2" in one,
 * "H2 (Recommended)" in the other), so this is their single owner.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BlockTitleOptions {

  /**
   * Returns the title visibility options.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by stored value.
   */
  public static function visibility(): array {
    return [
      'visible' => new TranslatableMarkup('Visible (always render)'),
      'visually_hidden' => new TranslatableMarkup('Visually hidden (screen readers only)'),
      'none' => new TranslatableMarkup('Do not render at all'),
    ];
  }

  /**
   * Returns the title tag options.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by stored value.
   */
  public static function tags(): array {
    return [
      'h1' => new TranslatableMarkup('H1 (Avoid unless this is the main page heading)'),
      'h2' => new TranslatableMarkup('H2 (Recommended)'),
      'h3' => new TranslatableMarkup('H3'),
      'h4' => new TranslatableMarkup('H4'),
      'h5' => new TranslatableMarkup('H5'),
      'h6' => new TranslatableMarkup('H6'),
      'div' => new TranslatableMarkup('Div (non-semantic wrapper)'),
    ];
  }

}
