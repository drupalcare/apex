<?php

declare(strict_types=1);

namespace Drupal\apex_search\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_search to the APEX Feature Registry.
 *
 * The settings keys share no name with v1's: v1 configured core Search's
 * advanced form (filters, teaser mode, content-type restrictions), and Search
 * API has none; the equivalent is which exposed filters a View shows, which is
 * Views configuration.
 *
 * @package Drupal\apex_search\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexSearchFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_search';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Search Presentation';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Style a Search API search page: facets, result highlighting, the empty state and a result summary line.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'search__facets_on',
      'search__facet_style',
      'search__facet_counts',
      'search__highlight_on',
      'search__summary_on',
      'search__empty_suggestions',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return ['apex_search/search-presentation'];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 25;
  }

}
