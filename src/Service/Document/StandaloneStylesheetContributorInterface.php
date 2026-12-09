<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Document;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * Adds design style sheets to every APEX standalone page.
 *
 * Tag the service `apex.standalone_stylesheet_contributor`. Its files are
 * linked after apex_theme's tokens and before the shared page style sheet, so
 * they may set palette custom properties the page then uses. Contributors run
 * in tag priority order (higher first). The parent names no contributor: a
 * sub-module that is not installed simply adds nothing.
 *
 * @see \Drupal\apex\Service\Document\StandaloneStylesheetsInterface::urls()
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface StandaloneStylesheetContributorInterface {

  /**
   * The style sheets to link, in order.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Receives what the answer depends on.
   *
   * @return list<string>
   *   File paths relative to the Drupal root, or stream URIs.
   */
  public function paths(CacheableMetadata $cacheability): array;

}
