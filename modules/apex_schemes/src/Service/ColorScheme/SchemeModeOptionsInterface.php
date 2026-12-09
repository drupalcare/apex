<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Supplies the page-mode control for any form that offers one.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemeModeOptionsInterface {

  /**
   * The mode options, as a form '#options' array.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Mode value => label, most common first.
   */
  public function options(): array;

  /**
   * A complete select element for the page mode.
   *
   * @param string $default
   *   The currently stored mode. Coerced, so an unusable stored value falls
   *   back rather than producing a select with nothing selected.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $title
   *   Optional label override; defaults to "Page mode".
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function element(
    string $default,
    TranslatableMarkup|string|NULL $title = NULL,
  ): array;

}
