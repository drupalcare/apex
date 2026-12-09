<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Wireframe;

use Drupal\Component\Render\MarkupInterface;

/**
 * Draws a pattern as a small wireframe, derived from its own tree.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface WireframeBuilderInterface {

  /**
   * Draws one pattern.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern: its `wireframe.kind`, `tree` and `classes`.
   *
   * @return \Drupal\Component\Render\MarkupInterface
   *   Markup made only of fixed element names and class tokens chosen from
   *   this class's own vocabulary; no registry string reaches an attribute.
   */
  public function build(array $pattern): MarkupInterface;

}
