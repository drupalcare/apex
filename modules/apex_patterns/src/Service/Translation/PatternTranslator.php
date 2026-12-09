<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Translation;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Looks a registry string up among the generated, extractable t() calls.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternTranslator implements PatternTranslatorInterface {

  /**
   * Translatable strings keyed by their English source, or NULL until read.
   *
   * @var array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>|null
   */
  private ?array $bySource = NULL;

  /**
   * Constructs the translator.
   *
   * @param \Drupal\apex_patterns\Service\Translation\PatternStringsInterface $strings
   *   The generated list of translatable strings.
   */
  public function __construct(private readonly PatternStringsInterface $strings) {}

  /**
   * {@inheritdoc}
   */
  public function translate(string $source): TranslatableMarkup|string {
    if ($this->bySource === NULL) {
      $this->bySource = [];
      foreach ($this->strings->all() as $markup) {
        $this->bySource[$markup->getUntranslatedString()] = $markup;
      }
    }
    return $this->bySource[$source] ?? $source;
  }

}
