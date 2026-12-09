<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_blueprint\Unit;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex\Service\RegionsProvider;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_blueprint\Service\Blueprint\BlueprintModel;
use Drupal\apex_blueprint\Service\Blueprint\RegionDescriptions;
use Drupal\apex_blueprint\Service\Blueprint\RegionDescriptionsInterface;
use Drupal\apex_blueprint\Service\Blueprint\RegionFeatures;
use Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The public blueprint model against the real, shipped region roster.
 *
 * The roster is the shipped `apex.regions.yml`, read through the real
 * `RegionsProvider`, so a region added there is checked here without editing
 * this test.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(BlueprintModel::class)]
#[CoversClass(RegionDescriptions::class)]
#[Group('apex_blueprint')]
final class BlueprintModelTest extends UnitTestCase {

  /**
   * The theme name the model is told is active.
   */
  private const THEME = 'apex_theme';

  /**
   * Every key a region entry may carry; nothing about blocks or status.
   *
   * @var list<string>
   */
  private const REGION_KEYS = [
    'examples',
    'features',
    'id',
    'kind',
    'label',
    'purpose',
    'selectors',
  ];

  /**
   * {@inheritdoc}
   *
   * CacheableMetadata validates contexts through the container.
   */
  protected function setUp(): void {
    parent::setUp();
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
  }

  /**
   * The real region provider, fed the shipped roster.
   */
  private function provider(): RegionsProviderInterface {
    $path = dirname(__DIR__, 5) . '/config/install/apex.regions.yml';
    $this->assertFileExists($path, 'The parent module ships the roster.');
    $roster = Yaml::decode((string) file_get_contents($path));

    return new RegionsProvider(
      $this->getConfigFactoryStub(['apex.regions' => $roster]),
    );
  }

  /**
   * The real descriptions service.
   */
  private function descriptions(): RegionDescriptionsInterface {
    $descriptions = new RegionDescriptions();
    $descriptions->setStringTranslation($this->getStringTranslationStub());

    return $descriptions;
  }

  /**
   * A model wired to the given collaborators.
   *
   * @param \Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface|null $layout
   *   The per-container breakpoint owner, or NULL for "not installed".
   * @param \Drupal\apex_blueprint\Service\Blueprint\RegionDescriptionsInterface|null $descriptions
   *   The descriptions; the real service when NULL.
   * @param int $siteBreakpoint
   *   What the site-wide breakpoint service answers.
   * @param list<string> $ownedKeys
   *   The setting keys the site's modules own.
   */
  private function model(
    ?LayoutCssGeneratorInterface $layout = NULL,
    ?RegionDescriptionsInterface $descriptions = NULL,
    int $siteBreakpoint = 992,
    array $ownedKeys = [],
  ): BlueprintModel {
    $theme = $this->createMock(ThemeDetectionServiceInterface::class);
    $theme->method('getActiveThemeName')->willReturn(self::THEME);
    $site = $this->createMock(SiteBreakpointServiceInterface::class);
    $site->method('getBreakpointPx')->willReturn($siteBreakpoint);

    return new BlueprintModel(
      $this->provider(),
      $descriptions ?? $this->descriptions(),
      $theme,
      $site,
      $this->features($ownedKeys),
      $layout,
    );
  }

  /**
   * A features service over a site that owns exactly these setting keys.
   *
   * @param list<string> $ownedKeys
   *   The setting keys installed modules own.
   *
   * @return \Drupal\apex_blueprint\Service\Blueprint\RegionFeatures
   *   The real service, with a stubbed registry.
   */
  private function features(array $ownedKeys): RegionFeatures {
    $registry = $this->createMock(ApexFeatureRegistryInterface::class);
    $registry->method('getSettingsOwnership')
      ->willReturn(array_fill_keys($ownedKeys, 'some_module'));
    $features = new RegionFeatures($registry);
    $features->setStringTranslation($this->getStringTranslationStub());
    return $features;
  }

  /**
   * A feature is listed only for its exact owned key, never a look-alike.
   *
   * The public page sells these lines, so a claim must be true: a key that
   * merely contains a region's name (a table's header) claims nothing.
   */
  public function testFeaturesComeOnlyFromExactOwnedKeys(): void {
    $model = $this->model(ownedKeys: [
      'display__header_visibility',
      'table__header_bg',
      'layout__top_2col',
      'layout__collapse_on',
    ])->build(new CacheableMetadata());

    $byId = [];
    foreach ($model['sections'] as $section) {
      $byId[$section['id']] = $section;
    }

    $this->assertSame(
      ['Show it everywhere, on the home page only, or everywhere but home'],
      $byId['header']['features'],
    );
    $this->assertSame([], $byId['highlight']['features']);
    $this->assertContains('Split into the columns you choose', $byId['top_container']['features']);
    $this->assertContains('Smart 2+1 or 2x2 grid on tablets', $byId['top_container']['features']);
    // Smart collapse never applies to main.
    $this->assertNotContains('Smart 2+1 or 2x2 grid on tablets', $byId['main_container']['features']);
  }

  /**
   * The model's sections.
   *
   * @return list<array<string, mixed>>
   *   The top-level sections.
   */
  private function sections(?LayoutCssGeneratorInterface $layout = NULL): array {
    return $this->model($layout)->build(new CacheableMetadata())['sections'];
  }

  /**
   * Every region id the model emits, top level and container children.
   *
   * @return list<string>
   *   Region machine names, in emitted order.
   */
  private function emittedIds(): array {
    $ids = [];
    foreach ($this->sections() as $section) {
      $ids[] = $section['id'];
      foreach ($section['regions'] ?? [] as $region) {
        $ids[] = $region['id'];
      }
    }

    return $ids;
  }

  /**
   * Every roster region appears exactly once, and the model invents none.
   */
  public function testEveryRosterRegionAppearsOnceAndNoneIsInvented(): void {
    $provider = $this->provider();
    $roster = $provider->getAllRegions();
    $model = $this->model()->build(new CacheableMetadata());
    $emitted = $this->emittedIds();

    $this->assertSame('apex_page', $model['page']['id']);
    $this->assertNotContains('apex_page', $emitted);

    $this->assertSame(
      count($emitted),
      count(array_unique($emitted)),
      'A region appears twice on the blueprint.',
    );
    $this->assertEqualsCanonicalizing(
      array_values(array_diff($roster, ['apex_page'])),
      $emitted,
      'The blueprint and the roster disagree about which regions exist.',
    );
  }

  /**
   * Top level follows PAGE_ORDER; container children follow the roster.
   */
  public function testOrderIsThePageOrderAndChildrenFollowTheRoster(): void {
    $provider = $this->provider();
    $sections = $this->sections();

    $this->assertSame(
      BlueprintModel::PAGE_ORDER,
      array_column($sections, 'id'),
    );

    $containers = array_filter(
      $sections,
      static fn(array $s): bool => $s['kind'] === 'container',
    );
    $this->assertCount(4, $containers);
    foreach ($containers as $container) {
      $group = substr($container['id'], 0, -strlen('_container'));
      $this->assertSame(
        $provider->getRegionsByGroup($group),
        array_column($container['regions'], 'id'),
        sprintf('%s lists its regions out of roster order.', $container['id']),
      );
    }
  }

  /**
   * Every roster group has a `{group}_container` wrapper to hang it on.
   *
   * The model links a wrapper to its group by that convention; a group
   * without one would leave its regions drawn nowhere.
   */
  public function testEveryRosterGroupHasItsContainerWrapper(): void {
    $provider = $this->provider();
    $groups = array_keys($provider->getContainerRegions());
    $this->assertNotEmpty($groups);

    foreach ($groups as $group) {
      $this->assertTrue(
        $provider->isGroupRegion($group . '_container'),
        sprintf('Roster group "%s" has no %s_container wrapper.', $group, $group),
      );
    }
  }

  /**
   * With apex_layout, each container's breakpoint is the one its CSS uses.
   */
  public function testBreakpointComesFromApexLayoutWhenInstalled(): void {
    $perGroup = ['top' => 700, 'main' => 800, 'bottom' => 900, 'footer' => 1000];
    $layout = $this->createMock(LayoutCssGeneratorInterface::class);
    $layout->method('getRegionBreakpoint')->willReturnCallback(
      function (string $group, string $theme) use ($perGroup): int {
        $this->assertSame(self::THEME, $theme);
        return $perGroup[$group];
      },
    );

    $found = [];
    foreach ($this->sections($layout) as $section) {
      if ($section['kind'] === 'container') {
        $found[$section['id']] = $section['breakpoint'];
      }
    }

    $this->assertSame([
      'top_container' => 700,
      'main_container' => 800,
      'bottom_container' => 900,
      'footer_container' => 1000,
    ], $found);
  }

  /**
   * Without apex_layout, every container uses the site-wide breakpoint.
   */
  public function testBreakpointFallsBackToTheSiteBreakpoint(): void {
    $sections = $this->model(siteBreakpoint: 1100)
      ->build(new CacheableMetadata())['sections'];

    $breakpoints = [];
    foreach ($sections as $section) {
      if ($section['kind'] === 'container') {
        $breakpoints[] = $section['breakpoint'];
      }
      else {
        $this->assertArrayNotHasKey('breakpoint', $section);
      }
    }

    $this->assertSame([1100, 1100, 1100, 1100], $breakpoints);
  }

  /**
   * Labels and selectors come from the roster, prose from its one home.
   */
  public function testFactsComeFromTheirOwners(): void {
    $sentinel = new TranslatableMarkup(
      'SENTINEL PURPOSE',
      [],
      [],
      $this->getStringTranslationStub(),
    );
    $descriptions = $this->createMock(RegionDescriptionsInterface::class);
    $descriptions->method('getDescriptions')->willReturn([
      'header' => ['purpose' => $sentinel, 'examples' => $sentinel],
    ]);
    $provider = $this->provider();

    $sections = $this->model(descriptions: $descriptions)
      ->build(new CacheableMetadata())['sections'];

    foreach ($sections as $section) {
      $this->assertSame($provider->getRegionLabel($section['id']), $section['label']);
      $this->assertSame(
        $provider->buildRegionSelectors($section['id']),
        $section['selectors'],
      );
      if ($section['id'] === 'header') {
        $this->assertSame($sentinel, $section['purpose']);
        continue;
      }
      // Not described by the stub: empty, never a stale copy.
      $this->assertSame('', $section['purpose']);
    }
  }

  /**
   * A region entry carries no block placement or status.
   *
   * The public page must not reveal which regions a site leaves empty.
   */
  public function testItCarriesNoBlockState(): void {
    foreach ($this->sections() as $section) {
      $keys = array_keys($section);
      if ($section['kind'] === 'container') {
        $this->assertEqualsCanonicalizing(
          [...self::REGION_KEYS, 'breakpoint', 'regions'],
          $keys,
        );
        foreach ($section['regions'] as $region) {
          $this->assertEqualsCanonicalizing(self::REGION_KEYS, array_keys($region));
        }
        continue;
      }
      $this->assertEqualsCanonicalizing(self::REGION_KEYS, $keys);
    }
  }

  /**
   * The cache metadata names everything the model read.
   */
  public function testCacheMetadataNamesWhatItRead(): void {
    $cacheability = new CacheableMetadata();
    $this->model()->build($cacheability);

    $this->assertEqualsCanonicalizing([
      'config:apex.regions',
      'config:core.extension',
      'config:system.theme',
      'config:system.theme.global',
      'config:apex_theme.settings',
    ], $cacheability->getCacheTags());
    $this->assertSame(['theme'], $cacheability->getCacheContexts());
    $this->assertSame(-1, $cacheability->getCacheMaxAge());
  }

  /**
   * Every described region is a roster region, and every region is described.
   *
   * Prose for a region that no longer exists is dead text; a roster region
   * with no prose renders an empty description on both blueprint pages.
   */
  public function testEveryRegionIsDescribedAndNoProseIsOrphaned(): void {
    $roster = array_diff($this->provider()->getAllRegions(), ['apex_page']);
    $described = array_keys($this->descriptions()->getDescriptions());

    $this->assertEqualsCanonicalizing(array_values($roster), $described);
  }

}
