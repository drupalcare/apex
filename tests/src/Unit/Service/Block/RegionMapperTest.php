<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Block;

use Drupal\apex\Service\Block\RegionMapper;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Tests mapping other themes' regions to APEX regions.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionMapper::class)]
#[Group('apex')]
final class RegionMapperTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * APEX Theme's visible regions: a fixture, so the module tests run alone.
   *
   * The mapper is module logic and needs the theme only for this list, so
   * the list is pinned here and the tests below also run in the drupal.org
   * package, where `apex_theme` is not beside the module.
   * ::testFixtureMatchesApexThemeRegions() keeps it honest in the monorepo:
   * it fails when `apex_theme.info.yml` adds, drops, renames or relabels a
   * region and this list was not updated.
   *
   * @var array<string, string>
   *   Machine name => label, in info-file order.
   */
  private const APEX_REGIONS = [
    'overlay_search' => 'Overlay Search',
    'overlay_login' => 'Overlay Login',
    'highlight' => 'Highlight',
    'header' => 'Header',
    'nav_primary' => 'Primary Navigation',
    'nav_offcanvas' => 'Off-Canvas Navigation',
    'hero' => 'Hero',
    'top_first' => 'Top First',
    'top_second' => 'Top Second',
    'top_third' => 'Top Third',
    'messages' => 'Messages',
    'title' => 'Title',
    'breadcrumb' => 'Breadcrumb',
    'content_above' => 'Content Above',
    'sidebar_first' => 'Sidebar First',
    'content' => 'Content',
    'sidebar_second' => 'Sidebar Second',
    'content_below' => 'Content Below',
    'bottom_first' => 'Bottom First',
    'bottom_second' => 'Bottom Second',
    'bottom_third' => 'Bottom Third',
    'bottom_fourth' => 'Bottom Fourth',
    'footer_first' => 'Footer First',
    'footer_second' => 'Footer Second',
    'footer_third' => 'Footer Third',
    'nav_footer' => 'Footer Navigation',
    'copyright' => 'Copyright',
    'hidden' => 'Hidden',
  ];

  /**
   * Source regions and the APEX region each should land in.
   *
   * @return array<string, array{0: string, 1: string, 2: string|null}>
   *   Source machine name, source label, expected APEX region.
   */
  public static function regionProvider(): array {
    return [
      'exact name' => ['header', 'Header', 'header'],
      'exact content' => ['content', 'Content', 'content'],
      'olivero primary menu' => ['primary_menu', 'Primary menu', 'nav_primary'],
      'olivero secondary menu' => ['secondary_menu', 'Secondary menu', 'header'],
      'bartik highlighted' => ['highlighted', 'Highlighted', 'highlight'],
      'synonym left' => ['left', 'Left', 'sidebar_first'],
      'synonym right' => ['sidebar_right', 'Right sidebar', 'sidebar_second'],
      'footer alone' => ['footer', 'Footer', 'footer_first'],
      'label only' => ['region_7', 'Left Sidebar Area', 'sidebar_first'],
      'label footer menu' => ['zone_x', 'Footer menu links', 'nav_footer'],
      'case insensitive' => ['Primary_Menu', 'Primary menu', 'nav_primary'],
      'no match' => ['mystery_zone', 'Mystery zone', NULL],
      'core page_top' => ['page_top', 'Page top', NULL],
    ];
  }

  /**
   * Each source region maps to the expected APEX region.
   */
  #[DataProvider('regionProvider')]
  public function testMap(string $region, string $label, ?string $expected): void {
    self::assertSame($expected, (new RegionMapper())->map($region, $label, self::APEX_REGIONS));
  }

  /**
   * A synonym never maps to a region the target theme does not have.
   */
  public function testNeverReturnsAMissingRegion(): void {
    self::assertNull((new RegionMapper())->map('left', 'Left', ['content' => 'Content']));
  }

  /**
   * Every synonym target is a real APEX Theme region.
   *
   * Catches a typo in the synonym list, which would otherwise silently send
   * blocks to the disabled fallback.
   */
  public function testEverySynonymTargetExists(): void {
    foreach (array_keys(RegionMapper::SYNONYMS) as $target) {
      self::assertArrayHasKey($target, self::APEX_REGIONS, "Synonym target {$target} is not an APEX region.");
    }
  }

  /**
   * The fixture region list still equals APEX Theme's visible regions.
   *
   * A drift check, monorepo only: the drupal.org package does not ship the
   * theme, so there it skips, and the tests above still run on the fixture.
   */
  public function testFixtureMatchesApexThemeRegions(): void {
    $info = Yaml::parseFile(self::requireMonorepoRoot() . '/themes/apex_theme/apex_theme.info.yml');
    $regions = array_map('strval', $info['regions']);
    $visible = array_diff_key($regions, array_flip($info['regions_hidden'] ?? []));

    self::assertGreaterThan(20, count($visible), 'apex_theme regions were not read.');
    self::assertSame($visible, self::APEX_REGIONS, 'RegionMapperTest::APEX_REGIONS has drifted from apex_theme.info.yml; update the fixture.');
  }

}
