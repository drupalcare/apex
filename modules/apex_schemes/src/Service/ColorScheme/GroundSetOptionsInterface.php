<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Supplies the Region backgrounds control for any form that offers one.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface GroundSetOptionsInterface {

  /**
   * The ground-set options, as a form '#options' array.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Ground-set value => label, in the enum's own order.
   */
  public function options(): array;

  /**
   * A complete select element for the region backgrounds.
   *
   * @param string|null $default
   *   The currently stored ground set. Coerced, so an unusable stored value
   *   falls back to the shipping default rather than producing a select with
   *   nothing selected.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string|null $title
   *   Optional label override; defaults to "Region backgrounds".
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function element(
    ?string $default = NULL,
    TranslatableMarkup|string|NULL $title = NULL,
  ): array;

}
