<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Sample;

use Drupal\apex_patterns\Service\Tree\PatternBuildMode;
use Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface;
use Drupal\apex_patterns\Service\Tree\SampleContentSource;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Builds unsaved, sample-filled paragraph trees from registry patterns.
 *
 * A delegate since plan PLAN-PI1-pattern-insert-2026-10-24 section 3.1: the
 * walk lives in PatternTreeBuilder, shared with an editor's insert; this is
 * that walk with the library's samples in Preview mode (temporary negative
 * ids, enforceIsNew(TRUE), media without an id).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SampleTreeBuilder implements SampleTreeBuilderInterface {

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface $treeBuilder
   *   The one walk.
   * @param \Drupal\apex_patterns\Service\Tree\SampleContentSource $source
   *   The sample words and images.
   */
  public function __construct(
    private readonly PatternTreeBuilderInterface $treeBuilder,
    private readonly SampleContentSource $source,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(array $pattern): ParagraphInterface {
    return $this->treeBuilder->build($pattern, $this->source, PatternBuildMode::Preview);
  }

}
