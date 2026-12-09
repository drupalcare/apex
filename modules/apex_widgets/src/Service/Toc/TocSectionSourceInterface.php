<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Toc;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\FieldableEntityInterface;

/**
 * Lists the titled sections of a page, for the on-this-page block.
 *
 * @package Drupal\apex_widgets\Service\Toc
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface TocSectionSourceInterface {

  /**
   * The page's titled sections the current user may see, in page order.
   *
   * @param \Drupal\Core\Entity\FieldableEntityInterface $host
   *   The entity whose top-level paragraphs are the sections.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Receives the cacheability of everything the list depends on: the
   *   host, each paragraph, and every access result consulted.
   *
   * @return list<array{url: string, label: string}>
   *   One entry per section: a fragment URL (`#pb-<slug>-<id>`) and the
   *   section title as plain text.
   */
  public function sections(FieldableEntityInterface $host, CacheableMetadata $cacheMetadata): array;

}
