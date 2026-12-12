<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Sample;

/**
 * Hands out the temporary ids of unsaved sample paragraphs.
 *
 * One instance serves a whole response, so an id is never handed out twice on
 * a page. See SampleIdSequence for why the ids exist.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SampleIdSequenceInterface {

  /**
   * The next temporary id: -1, -2, -3 ...
   *
   * @return int
   *   A negative id never handed out before in this response.
   */
  public function next(): int;

}
