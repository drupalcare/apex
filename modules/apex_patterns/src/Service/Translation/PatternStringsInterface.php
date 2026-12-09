<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Translation;

/**
 * The registry's translatable words, as literal t() calls.
 *
 * The registry is a data file, which translation extraction cannot read; the
 * generated implementation states every source string as a literal so it can.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PatternStringsInterface {

  /**
   * Every translatable string.
   *
   * @return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   One entry per source string.
   */
  public function all(): array;

}
