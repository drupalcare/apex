<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Sample;

/**
 * The ONE page-wide counter of temporary sample paragraph ids.
 *
 * Paragraphs Bundles builds every DOM id from the paragraph id, in preprocess
 * and straight in Twig (`paragraph.id.value`). Unsaved paragraphs all have no
 * id, so siblings collide. Each sample paragraph therefore gets a distinct
 * negative id from this counter. It lives for one response (a container
 * service), so ids never repeat on a page and the order is the same on every
 * request. A per-pattern counter would repeat -1 on every pattern, and any
 * render cache, lazy builder or placeholder around one sample would replay
 * its ids; the library renders samples without either.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SampleIdSequence {

  /**
   * The last id handed out.
   */
  private int $last = 0;

  /**
   * The next temporary id: -1, -2, -3 ...
   *
   * @return int
   *   A negative id never handed out before in this response.
   */
  public function next(): int {
    return --$this->last;
  }

}
