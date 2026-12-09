<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Document;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * The style sheets every APEX standalone page links, in order.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface StandaloneStylesheetsInterface {

  /**
   * The style sheet URLs, in the order the page links them.
   *
   * The APEX design tokens first, then the site's active color scheme (so
   * its palette applies), then the shared page style sheet, then any
   * style sheets the calling page adds.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Receives what the answer depends on (the scheme negotiation).
   * @param list<string> $extraPaths
   *   Further style sheets of the calling page, as paths relative to the
   *   Drupal root (for example, a module's own CSS), linked last.
   *
   * @return list<string>
   *   Root-relative URLs, each with core's asset query string.
   */
  public function urls(CacheableMetadata $cacheability, array $extraPaths = []): array;

}
