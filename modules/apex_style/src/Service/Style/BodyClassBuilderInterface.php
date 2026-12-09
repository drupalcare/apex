<?php

declare(strict_types=1);

namespace Drupal\apex_style\Service\Style;

/**
 * Interface for entity body class builder service.
 *
 * Provides methods for generating entity-aware body CSS classes
 * based on the current route and theme settings.
 *
 * @package Drupal\apex_style\Service\Style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface BodyClassBuilderInterface {

  /**
   * Builds entity-aware body CSS classes for the current route.
   *
   * Inspects the current route parameters (node, taxonomy_term, user,
   * view_id) and generates body classes based on which class types
   * are enabled in theme settings.
   *
   * @param string $themeName
   *   The theme machine name for reading settings.
   *
   * @return string[]
   *   Array of body class strings (e.g., 'page-node-42',
   *   'page-node-type-article', 'page-view-frontpage').
   */
  public function buildClasses(string $themeName): array;

}
