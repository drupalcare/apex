<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Blueprint;

use Drupal\apex\Service\RegionBlockStatusServiceInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Builds the page-structure blueprint from the canonical region roster.
 *
 * Region ids, labels and selectors are derived from `apex.regions.yml` through
 * `RegionsProviderInterface`, never restated, since this screen is where a
 * site builder learns what to write CSS against.
 *
 * Declared here because nothing else owns them: the grouping into
 * containers, and their order. Each region's live state (Enabled, Disabled,
 * Empty) comes from RegionBlockStatusServiceInterface, as on the Region
 * Overview, for the theme being edited.
 *
 * The per-region teaching prose is read from `RegionDescriptionsInterface`,
 * which the public blueprint page reads too.
 *
 * It teaches no DOM id: the theme emits hyphenated ids on an element that is
 * not the region-class element, and the content id depends on the placed
 * sidebars, so no canonical owner exists. It states the selector set from
 * `buildRegionSelectors()`, which the scheme engine also writes.
 *
 * @package Drupal\apex_blueprint\Service\Blueprint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BlueprintRenderer implements BlueprintRendererInterface {

  use StringTranslationTrait;

  /**
   * The container regions, in page order, with the group key they collect.
   *
   * A container's children are asked of the provider rather than listed. A
   * list rather than a map, so no foreach key reaches a method call (the
   * recursive-domain-guard sniff).
   *
   * @var list<array{id: string, group: string}>
   */
  private const CONTAINERS = [
    ['id' => 'top_container', 'group' => 'top'],
    ['id' => 'main_container', 'group' => 'main'],
    ['id' => 'bottom_container', 'group' => 'bottom'],
    ['id' => 'footer_container', 'group' => 'footer'],
  ];

  /**
   * The standalone regions of each group, in the order the page renders them.
   *
   * @var array<string, list<string>>
   */
  private const SINGLES = [
    'overlays' => ['overlay_login', 'overlay_search'],
    'singles' => ['highlight', 'nav_offcanvas', 'header', 'nav_primary', 'hero'],
    'pre_content' => ['messages', 'title', 'breadcrumb'],
    'content_above' => ['content_above'],
    'content_below' => ['content_below'],
    'post_footer' => ['nav_footer', 'copyright'],
  ];

  /**
   * Constructs a BlueprintRenderer.
   *
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The canonical source for region ids, labels and selectors.
   * @param \Drupal\apex_blueprint\Service\Blueprint\RegionDescriptionsInterface $regionDescriptions
   *   The one home of each region's purpose and examples.
   * @param \Drupal\apex\Service\RegionBlockStatusServiceInterface $regionBlockStatus
   *   Each region's state: enabled, disabled or empty.
   */
  public function __construct(
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly RegionDescriptionsInterface $regionDescriptions,
    private readonly RegionBlockStatusServiceInterface $regionBlockStatus,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(string $themeName): array {
    $states = [];
    foreach ($this->regionsProvider->getAllRegions() as $id) {
      $states[$id] = $this->regionBlockStatus->getRegionStatus($id, $themeName);
    }

    return [
      '#theme' => 'apex_blueprint',
      '#regions' => $this->getRegions(),
      '#states' => $states,
      '#theme_name' => $themeName,
      '#attached' => [
        'library' => ['apex_blueprint/blueprint'],
      ],
      // The states follow block placement; the form is rebuilt per request.
      '#cache' => ['tags' => ['config:block_list']],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getRegions(): array {
    $groups = [];

    foreach (self::SINGLES as $group => $ids) {
      $groups[$group] = array_map($this->describe(...), $ids);
    }

    foreach (self::CONTAINERS as $container) {
      $containerId = $container['id'];
      $children = $this->regionsProvider
        ->getRegionsByGroup($container['group']);
      $groups[$containerId] = [
        'id' => $containerId,
        'label' => $this->regionsProvider->getRegionLabel($containerId),
        'selectors' => $this->regionsProvider
          ->buildRegionSelectors($containerId),
        'regions' => array_map($this->describe(...), $children),
      ];
    }

    // Rebuilt in page (scroll) order, with containers between the singles.
    return [
      'overlays' => $groups['overlays'],
      'singles' => $groups['singles'],
      'top_container' => $groups['top_container'],
      'pre_content' => $groups['pre_content'],
      'content_above' => $groups['content_above'],
      'main_container' => $groups['main_container'],
      'content_below' => $groups['content_below'],
      'bottom_container' => $groups['bottom_container'],
      'footer_container' => $groups['footer_container'],
      'post_footer' => $groups['post_footer'],
    ];
  }

  /**
   * Describes one region: canonical facts, plus this screen's own additions.
   *
   * @param string $id
   *   The region machine name.
   *
   * @return array<string, mixed>
   *   A region entry with `id`, `label`, `selectors`, `purpose` and
   *   `examples`.
   */
  private function describe(string $id): array {
    $prose = $this->regionDescriptions->getDescriptions();

    return [
      'id' => $id,
      'label' => $this->regionsProvider->getRegionLabel($id),
      'selectors' => $this->regionsProvider->buildRegionSelectors($id),
      'purpose' => $prose[$id]['purpose'] ?? '',
      'examples' => $prose[$id]['examples'] ?? '',
    ];
  }

}
