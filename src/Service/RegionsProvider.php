<?php

declare(strict_types=1);

namespace Drupal\apex\Service;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Provides region configuration data for APEX theme.
 *
 * The canonical source for region metadata; sub-modules inject this instead
 * of hardcoding region lists, selectors, labels or color mappings.
 *
 * @package Drupal\apex\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionsProvider implements RegionsProviderInterface {

  /**
   * Cached regions data.
   *
   * @var array<array-key, array<string, mixed>>|null
   */
  private ?array $regions = NULL;

  /**
   * Cached color attributes.
   *
   * @var array<string, string>|null
   */
  private ?array $colorAttributes = NULL;

  /**
   * Cached UI groups.
   *
   * @var array<array-key, mixed>|null
   */
  private ?array $uiGroups = NULL;

  /**
   * Constructs a RegionsProvider service.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getRegions(): array {
    $this->loadRegions();
    return $this->regions;
  }

  /**
   * {@inheritdoc}
   */
  public function getAllRegions(): array {
    $this->loadRegions();
    return array_keys($this->regions);
  }

  /**
   * {@inheritdoc}
   */
  public function getGroupRegions(): array {
    $this->loadRegions();
    // Container ("group") regions carry `type: wrapper` in apex.regions.yml.
    return array_keys(array_filter($this->regions, static fn($r) => $r['type'] === 'wrapper'));
  }

  /**
   * {@inheritdoc}
   */
  public function getIndividualRegions(): array {
    $this->loadRegions();
    return array_keys(array_filter($this->regions, static fn($r) => $r['type'] === 'individual'));
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionsByGroup(string $group): array {
    $this->loadRegions();
    return array_keys(array_filter($this->regions, static fn($r) => $r['group'] === $group));
  }

  /**
   * {@inheritdoc}
   */
  public function getContainerRegions(): array {
    $this->loadRegions();
    $containers = [];

    foreach ($this->regions as $regionId => $region) {
      if (!is_string($regionId)) {
        continue;
      }
      $group = $region['group'] ?? NULL;
      if (!is_string($group) || $group === '') {
        continue;
      }
      $containers[$group][] = $regionId;
    }

    return $containers;
  }

  /**
   * {@inheritdoc}
   */
  public function getStandaloneRegions(): array {
    $this->loadRegions();
    $standalone = [];

    foreach ($this->regions as $regionId => $region) {
      if (!is_string($regionId) || ($region['type'] ?? NULL) !== 'individual') {
        continue;
      }
      $group = $region['group'] ?? NULL;
      if (is_string($group) && $group !== '') {
        continue;
      }
      $standalone[] = $regionId;
    }

    return $standalone;
  }

  /**
   * {@inheritdoc}
   */
  public function getColorAttributeKeys(): array {
    $this->loadColorAttributes();
    return array_keys($this->colorAttributes);
  }

  /**
   * {@inheritdoc}
   */
  public function getColorAttributes(): array {
    $this->loadColorAttributes();
    return $this->colorAttributes;
  }

  /**
   * {@inheritdoc}
   */
  public function getColorAttributeCssVar(string $attributeKey): string {
    $this->loadColorAttributes();
    return $this->colorAttributes[$attributeKey] ?? '--' . str_replace('_', '-', $attributeKey);
  }

  /**
   * {@inheritdoc}
   */
  public function isGroupRegion(string $region): bool {
    $this->loadRegions();
    return isset($this->regions[$region]) && $this->regions[$region]['type'] === 'wrapper';
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionGroup(string $region): ?string {
    $this->loadRegions();
    return $this->regions[$region]['group'] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionLabel(string $region): string {
    $this->loadRegions();
    return $this->regions[$region]['label'] ?? $region;
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionLabels(): array {
    $this->loadRegions();
    $labels = [];
    foreach ($this->regions as $id => $config) {
      $labels[$id] = $config['label'] ?? $id;
    }
    return $labels;
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionSelector(string $region): string {
    $this->loadRegions();
    return $this->regions[$region]['css_selector'] ?? '.' . str_replace('_', '-', $region);
  }

  /**
   * Elements that need the page palette but render OUTSIDE the page wrapper.
   *
   * The `--r-*` palette is written by generated scheme CSS scoped to
   * `.apex-page`, but the theme emits its skip links as direct children of
   * `<body>`, outside that subtree, so they would get the browser's default
   * colors. The selector is added here (not only in the theme's base
   * declaration) because the live values come from generated scheme files;
   * `RegionVariableCssRenderer::render()` is the only consumer and both scheme
   * paths go through it.
   *
   * The markup is not moved inside `.apex-page` because it would then follow
   * `div#toolbar-administration` in the tab order (WCAG 2.4.1).
   *
   * Add an entry only for page chrome that renders outside `.apex-page` and
   * needs the site's palette; anything inside already inherits.
   *
   * @var list<string>
   */
  private const CASCADE_ROOT_COMPANIONS = ['.apex-skip-link'];

  /**
   * Inner-element class of wrappers and single-region containers.
   */
  private const INNER_CLASS_CONTAINER = 'apex-container__inner';

  /**
   * Inner-element class of slots inside multi-region containers.
   */
  private const INNER_CLASS_SLOT = 'apex-region-slot__inner';

  /**
   * Returns the inner-element class a region paints, or NULL if it has none.
   *
   * The single owner of the role/group -> inner-class rule; both
   * buildRegionSelectors() and getRegionWrapperClasses() read it, and
   * RegionsProviderTest pins that they agree for every configured region.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return string|null
   *   The inner class name (no leading dot), or NULL for the cascade root.
   */
  private function getInnerClass(string $region): ?string {
    $this->loadRegions();
    $role = $this->regions[$region]['role'] ?? NULL;
    $group = $this->regions[$region]['group'] ?? NULL;

    // Cascade root (apex_page) has no __inner descendant.
    if ($role === 'cascade_root') {
      return NULL;
    }

    // Slots inside multi-region containers paint their __inner child.
    if ($group !== NULL && $group !== '') {
      return self::INNER_CLASS_SLOT;
    }

    // Wrappers and single-region containers both paint their
    // __inner child.
    return self::INNER_CLASS_CONTAINER;
  }

  /**
   * {@inheritdoc}
   */
  public function buildRegionSelectors(string $region): array {
    $selector = $this->getRegionSelector($region);
    $inner = $this->getInnerClass($region);

    // Cascade root carries companions (::CASCADE_ROOT_COMPANIONS) instead.
    if ($inner === NULL) {
      return array_merge([$selector], self::CASCADE_ROOT_COMPANIONS);
    }

    return [$selector, $selector . ' > .' . $inner];
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionWrapperClasses(string $region): array {
    $selector = $this->getRegionSelector($region);
    if (preg_match('/^(?:\.[A-Za-z_][A-Za-z0-9_-]*)+$/', $selector) !== 1) {
      throw new \InvalidArgumentException(sprintf('Region "%s" has a selector ("%s") that is not a plain class chain; its wrapper classes cannot be derived.', $region, $selector));
    }

    return [
      'region' => explode('.', substr($selector, 1)),
      'inner' => $this->getInnerClass($region),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionSelectors(): array {
    $this->loadRegions();
    $selectors = [];
    foreach ($this->regions as $id => $config) {
      $selectors[$id] = $config['css_selector'] ?? '.' . str_replace('_', '-', $id);
    }
    return $selectors;
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionsByUiGroup(string $uiGroup): array {
    $this->loadRegions();
    return array_keys(array_filter($this->regions, static fn($r) => ($r['ui_group'] ?? '') === $uiGroup));
  }

  /**
   * {@inheritdoc}
   */
  public function getUiGroups(): array {
    $this->loadUiGroups();
    return $this->uiGroups;
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionsByUiGroupLabeled(): array {
    $this->loadRegions();
    $this->loadUiGroups();

    $grouped = [];
    foreach ($this->uiGroups as $groupId => $groupLabel) {
      if (!is_string($groupId)) {
        continue;
      }
      $regions = $this->getRegionsByUiGroup($groupId);
      if (!empty($regions)) {
        $grouped[$groupLabel] = $regions;
      }
    }
    return $grouped;
  }

  /**
   * Loads regions from configuration.
   *
   * Falls back to reading the YAML source file when the active config
   * is stale (missing css_selector fields added in apex_update_10001).
   */
  private function loadRegions(): void {
    if ($this->regions !== NULL) {
      return;
    }
    $config = $this->configFactory->get('apex.regions');
    $regions = $config->get('regions') ?? [];

    // Check if active config has required fields (added in update_10001).
    $needsRefresh = empty($regions);
    if (!$needsRefresh) {
      $first = reset($regions);
      $needsRefresh = !isset($first['css_selector']);
    }

    if ($needsRefresh) {
      $regions = $this->loadFromYaml('regions') ?? $regions;
    }

    $this->regions = $regions;
  }

  /**
   * Loads color attributes from configuration.
   *
   * Falls back to YAML source when active config uses old flat list format.
   */
  private function loadColorAttributes(): void {
    if ($this->colorAttributes !== NULL) {
      return;
    }
    $config = $this->configFactory->get('apex.regions');
    $data = $config->get('color_attributes') ?? [];

    // Old format: flat list ['background', 'text', ...].
    // New format: associative ['background' => '--r-background', ...].
    if (empty($data) || array_is_list($data)) {
      $data = $this->loadFromYaml('color_attributes') ?? $data;
    }

    $this->colorAttributes = $data;
  }

  /**
   * Loads UI groups from configuration.
   *
   * Falls back to YAML source when active config is missing ui_groups.
   */
  private function loadUiGroups(): void {
    if ($this->uiGroups !== NULL) {
      return;
    }
    $config = $this->configFactory->get('apex.regions');
    $data = $config->get('ui_groups') ?? [];

    if (empty($data)) {
      $data = $this->loadFromYaml('ui_groups') ?? $data;
    }

    $this->uiGroups = $data;
  }

  /**
   * Loads a specific key from the module's config/install YAML file.
   *
   * Used as a fallback when the active Drupal config is stale (pre-update).
   *
   * @param string $key
   *   The top-level key to extract (e.g., 'regions', 'color_attributes').
   *
   * @return mixed
   *   The value from the YAML file, or NULL if not found.
   */
  private function loadFromYaml(string $key): mixed {
    $yamlFile = dirname(__DIR__, 2) . '/config/install/apex.regions.yml';
    if (!is_file($yamlFile)) {
      return NULL;
    }
    try {
      $content = file_get_contents($yamlFile);
      if ($content === FALSE) {
        return NULL;
      }
    }
    catch (\Exception) {
      return NULL;
    }
    $yaml = Yaml::decode($content);
    return $yaml[$key] ?? NULL;
  }

}
