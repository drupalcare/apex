<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Translation;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Turns a registry string into the visitor's language.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PatternTranslatorInterface {

  /**
   * Translates one registry source string.
   *
   * @param string $source
   *   The English string as written in the registry.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|string
   *   The translatable string, or the source unchanged when the registry holds
   *   a string the generated PatternStrings does not know (a drift the module
   *   tests report; the page stays readable in English meanwhile).
   */
  public function translate(string $source): TranslatableMarkup|string;

}
