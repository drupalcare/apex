<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Book;

/**
 * Builds what the book page shows: every family, pattern and shape.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PatternBookBuilderInterface {

  /**
   * The page model.
   *
   * @return array{meta: array<string, string>, counts: array{patterns: int, families: int, available: int, missing: int}, families: array<string, array<string, mixed>>, shapes: list<array<string, mixed>>}
   *   `families` is keyed by family id; each carries its patterns. A pattern
   *   carries its translated words, its wireframe markup, its classes, its
   *   availability and its spec tree.
   *
   * @throws \RuntimeException
   *   When the registry cannot be read.
   */
  public function build(): array;

  /**
   * The cache tags the page model depends on.
   *
   * @return list<string>
   *   The registry tag and the availability tags.
   */
  public function cacheTags(): array;

}
