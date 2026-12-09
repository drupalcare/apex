<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

/**
 * Interface for building resource hint link elements.
 *
 * Generates preconnect and dns-prefetch link elements for third-party
 * origins to reduce connection latency.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ResourceHintsBuilderInterface {

  /**
   * Builds resource hint attachment arrays for html_head.
   *
   * Returns an array of html_head attachments suitable for use with
   * `$page['#attached']['html_head'][]`. Each entry contains a render
   * array for a `<link>` element and its unique string key.
   *
   * Example return structure:
   * @code
   * [
   *   [
   *     [
   *       '#tag' => 'link',
   *       '#attributes' => [
   *         'rel' => 'preconnect',
   *         'href' => 'https://fonts.googleapis.com',
   *         'crossorigin' => 'anonymous',
   *       ],
   *     ],
   *     'apex_performance_preconnect_fonts_googleapis_com',
   *   ],
   * ]
   * @endcode
   *
   * @return array<int, array{0: array<string, mixed>, 1: string}>
   *   An indexed array where each element is a tuple of:
   *   - 0: (array) A render array with '#tag' and '#attributes' keys
   *     for a `<link>` element.
   *   - 1: (string) A unique machine name for the html_head attachment.
   *   Returns an empty array if resource hints are disabled or no
   *   origins are configured.
   */
  public function buildHints(): array;

}
