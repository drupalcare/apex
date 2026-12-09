<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Refuses to save a pattern-library sample paragraph.
 *
 * Samples carry a temporary negative id (SampleIdSequence) and must never
 * become rows: Paragraphs Bundles' list index skips only paragraphs whose id
 * is NULL, so a saved sample would be inserted with id -n and indexed. No real
 * paragraph ever has a negative id, so this cannot block a real save.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SampleSaveGuardHooks {

  /**
   * Implements hook_ENTITY_TYPE_presave() for paragraph.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph about to be saved.
   *
   * @throws \LogicException
   *   When the paragraph is a pattern-library sample.
   */
  #[Hook('paragraph_presave')]
  public function paragraphPresave(ParagraphInterface $paragraph): void {
    $id = $paragraph->id();
    if ($id !== NULL && (int) $id < 0) {
      throw new \LogicException(sprintf('Refused to save a pattern-library sample paragraph (temporary id %d, type %s). Samples are never stored.', (int) $id, $paragraph->bundle()));
    }
  }

}
