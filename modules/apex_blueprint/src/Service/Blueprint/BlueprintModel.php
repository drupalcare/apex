<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Blueprint;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface;
use Drupal\Core\Cache\CacheableMetadata;

/**
 * Builds the public blueprint model from the services that own each fact.
 *
 * - Region ids, labels, selectors and container membership: the roster,
 *   `apex.regions.yml`, through `RegionsProviderInterface`.
 * - Purpose and examples: `RegionDescriptionsInterface`, shared with the
 *   admin blueprint.
 * - A container's collapse breakpoint: `apex_layout`'s
 *   `LayoutCssGeneratorInterface::getRegionBreakpoint()`, the value its
 *   generated CSS uses; without `apex_layout`, the site-wide breakpoint from
 *   `SiteBreakpointServiceInterface`.
 *
 * Declared here, because no service owns it: the top-level page order, which
 * is the order `apex_theme`'s `page.html.twig` renders its slots in (header
 * before primary navigation, the template's default branch). The roster lists
 * `nav_offcanvas` after `nav_primary`, the template renders it before
 * `header`; the page is what a visitor sees, so the template wins.
 * `BlueprintPageOrderDriftTest` fails when the two disagree.
 *
 * A wrapper region is linked to its roster group by the `{group}_container`
 * convention, which `apex_style` and `apex_animation` already rely on; the
 * unit test fails if a roster group has no such wrapper.
 *
 * @package Drupal\apex_blueprint\Service\Blueprint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BlueprintModel implements BlueprintModelInterface {

  /**
   * The page's top-level regions and containers, in rendered order.
   *
   * Mirrors the `slot_*` blocks of `apex_theme`'s `page.html.twig`, with
   * `slot_header_nav` expanded to its default order.
   *
   * @var list<string>
   */
  public const PAGE_ORDER = [
    'overlay_search',
    'overlay_login',
    'highlight',
    'nav_offcanvas',
    'header',
    'nav_primary',
    'hero',
    'top_container',
    'messages',
    'title',
    'breadcrumb',
    'content_above',
    'main_container',
    'content_below',
    'bottom_container',
    'footer_container',
    'nav_footer',
    'copyright',
  ];

  /**
   * The roster role of the region that frames the whole page.
   */
  private const PAGE_ROLE = 'cascade_root';

  /**
   * The suffix that links a wrapper region to its roster group.
   */
  private const CONTAINER_SUFFIX = '_container';

  /**
   * Constructs a BlueprintModel.
   *
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The canonical region roster.
   * @param \Drupal\apex_blueprint\Service\Blueprint\RegionDescriptionsInterface $regionDescriptions
   *   The one home of each region's purpose and examples.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Names the active theme.
   * @param \Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface $siteBreakpoint
   *   The site-wide breakpoint, used when apex_layout is not installed.
   * @param \Drupal\apex_blueprint\Service\Blueprint\RegionFeaturesInterface $regionFeatures
   *   What each region and container can do, from owned settings.
   * @param \Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface|null $layoutCssGenerator
   *   The per-container breakpoint owner, when apex_layout is installed.
   */
  public function __construct(
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly RegionDescriptionsInterface $regionDescriptions,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly SiteBreakpointServiceInterface $siteBreakpoint,
    private readonly RegionFeaturesInterface $regionFeatures,
    private readonly ?LayoutCssGeneratorInterface $layoutCssGenerator = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(CacheableMetadata $cacheability): array {
    $theme = $this->themeDetection->getActiveThemeName();

    // The roster is config; the breakpoints are theme settings, which core's
    // ThemeSettingsProvider caches under these three tags
    // (core/lib/Drupal/Core/Extension/ThemeSettingsProvider.php:65-68);
    // SiteBreakpointService also reads system.theme to find the theme.
    $cacheability->addCacheTags([
      'config:apex.regions',
      'config:core.extension',
      'config:system.theme',
      'config:system.theme.global',
      'config:' . $theme . '.settings',
    ]);
    $cacheability->addCacheContexts(['theme']);

    $sections = [];
    foreach (self::PAGE_ORDER as $id) {
      $group = $this->groupOf($id);
      if ($group === NULL) {
        $sections[] = $this->region($id);
        continue;
      }
      $sections[] = $this->container($id, $group, $theme);
    }

    $pageId = $this->pageId();

    return [
      'theme' => $theme,
      'page' => [
        'id' => $pageId,
        'label' => $this->regionsProvider->getRegionLabel($pageId),
        'selectors' => $this->regionsProvider->buildRegionSelectors($pageId),
      ],
      'sections' => $sections,
    ];
  }

  /**
   * Describes one region.
   *
   * @param string $id
   *   The region machine name.
   *
   * @return array{id: string, kind: 'region', label: string, selectors: array<int, string>, purpose: \Drupal\Core\StringTranslation\TranslatableMarkup|string, examples: \Drupal\Core\StringTranslation\TranslatableMarkup|string, features: list<string>}
   *   The region entry.
   */
  private function region(string $id): array {
    $descriptions = $this->regionDescriptions->getDescriptions();

    return [
      'id' => $id,
      'kind' => 'region',
      'label' => $this->regionsProvider->getRegionLabel($id),
      'selectors' => $this->regionsProvider->buildRegionSelectors($id),
      'purpose' => $descriptions[$id]['purpose'] ?? '',
      'examples' => $descriptions[$id]['examples'] ?? '',
      'features' => $this->regionFeatures->forRegion($id),
    ];
  }

  /**
   * Describes one container, its breakpoint and its regions.
   *
   * @param string $id
   *   The wrapper region machine name.
   * @param string $group
   *   The roster group it collects.
   * @param string $theme
   *   The active theme machine name.
   *
   * @return array{id: string, kind: 'container', label: string, selectors: array<int, string>, purpose: \Drupal\Core\StringTranslation\TranslatableMarkup|string, examples: \Drupal\Core\StringTranslation\TranslatableMarkup|string, breakpoint: int, regions: list<array{id: string, kind: 'region', label: string, selectors: array<int, string>, purpose: \Drupal\Core\StringTranslation\TranslatableMarkup|string, examples: \Drupal\Core\StringTranslation\TranslatableMarkup|string, features: list<string>}>}
   *   The container entry.
   */
  private function container(string $id, string $group, string $theme): array {
    $children = array_map(
      $this->region(...),
      $this->regionsProvider->getRegionsByGroup($group),
    );

    $section = $this->region($id);
    return [
      'kind' => 'container',
      'breakpoint' => $this->breakpoint($group, $theme),
      'regions' => $children,
      'features' => array_values(array_unique([
        ...$this->regionFeatures->forContainer($group),
        ...$section['features'],
      ])),
    ] + $section;
  }

  /**
   * The width below which a container's columns stack, in px.
   *
   * @param string $group
   *   The roster group (`top`, `main`, `bottom`, `footer`).
   * @param string $theme
   *   The active theme machine name.
   *
   * @return int
   *   The collapse breakpoint in px.
   */
  private function breakpoint(string $group, string $theme): int {
    if ($this->layoutCssGenerator !== NULL) {
      return $this->layoutCssGenerator->getRegionBreakpoint($group, $theme);
    }

    return $this->siteBreakpoint->getBreakpointPx();
  }

  /**
   * The roster group a wrapper region collects, if it is a container.
   *
   * @param string $id
   *   A region machine name.
   *
   * @return string|null
   *   The group, or NULL for a region that is not a container.
   */
  private function groupOf(string $id): ?string {
    if (!$this->regionsProvider->isGroupRegion($id)) {
      return NULL;
    }

    foreach (array_keys($this->regionsProvider->getContainerRegions()) as $group) {
      if ($group . self::CONTAINER_SUFFIX === $id) {
        return $group;
      }
    }

    return NULL;
  }

  /**
   * The machine name of the region that frames the page.
   *
   * @return string
   *   The cascade-root region, from its roster role.
   */
  private function pageId(): string {
    foreach ($this->regionsProvider->getRegions() as $id => $region) {
      if (is_string($id) && ($region['role'] ?? NULL) === self::PAGE_ROLE) {
        return $id;
      }
    }

    return 'apex_page';
  }

}
