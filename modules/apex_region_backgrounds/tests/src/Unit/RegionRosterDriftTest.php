<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Unit;

use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettingsLoader;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards the supported-region roster against apex.regions.yml drift.
 *
 * RegionBackgroundSettingsLoader::SUPPORTED_REGIONS is not an arbitrary list:
 * it is exactly the set of top-level regions — those with `group: null` in the
 * canonical apex.regions.yml (the five container wrappers plus the standalone
 * individuals). Container *children* (top_first, sidebar_first, …) are
 * deliberately excluded because they receive background via their parent band.
 *
 * This test binds SUPPORTED_REGIONS to that canonical criterion so adding a
 * top-level region to apex.regions.yml without listing it here — or vice
 * versa — fails CI instead of silently dropping a background target.
 *
 * One documented subtraction applies: RegionBackgroundSettingsLoader::
 * EXCLUDED_REGIONS names top-level regions that deliberately get no
 * background settings because something else already owns their appearance.
 * The criterion is therefore "top-level MINUS excluded", and the exclusion
 * list itself is validated rather than trusted.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionBackgroundSettingsLoader::class)]
#[Group('apex_region_backgrounds')]
final class RegionRosterDriftTest extends UnitTestCase {

  /**
   * Where the roster used to be copied, and must not be copied again.
   *
   * @var array<string, string>
   */
  private const FORMER_ROSTER_COPIES = [
    'Drupal\apex_region_backgrounds\EventSubscriber\ThemeSettingsSubscriber'
      => 'REGION_IDS',
    'Drupal\apex_region_backgrounds\Feature\ApexRegionBackgroundsFeatureProvider'
      => 'REGION_IDS',
    'Drupal\apex_region_backgrounds\Hook\ApexRegionBackgroundsConfigSchema'
      => 'REGION_IDS',
  ];

  /**
   * SUPPORTED_REGIONS equals top-level regions minus the excluded ones.
   */
  public function testSupportedRegionsMatchTopLevelRoster(): void {
    $regions = $this->canonicalRegions();
    $excluded = RegionBackgroundSettingsLoader::EXCLUDED_REGIONS;

    $expected = [];
    foreach ($regions as $id => $definition) {
      if (($definition['group'] ?? NULL) !== NULL) {
        continue;
      }
      if (in_array($id, $excluded, TRUE)) {
        continue;
      }
      $expected[] = $id;
    }

    $supported = (new \ReflectionClass(RegionBackgroundSettingsLoader::class))
      ->getConstant('SUPPORTED_REGIONS');

    sort($expected);
    sort($supported);
    $this->assertSame(
      $expected,
      $supported,
      'SUPPORTED_REGIONS drifted from the top-level (group: null) roster in '
      . 'apex.regions.yml, minus EXCLUDED_REGIONS.',
    );
  }

  /**
   * Every excluded region must be a real top-level region.
   *
   * A typo in EXCLUDED_REGIONS would otherwise subtract nothing and silently
   * hand the region its Backgrounds tab back.
   */
  public function testExcludedRegionsAreRealTopLevelRegions(): void {
    $regions = $this->canonicalRegions();

    foreach (RegionBackgroundSettingsLoader::EXCLUDED_REGIONS as $id) {
      $this->assertArrayHasKey(
        $id,
        $regions,
        "Excluded region {$id} does not exist in apex.regions.yml.",
      );
      $this->assertNull(
        $regions[$id]['group'] ?? NULL,
        "Excluded region {$id} is a container child, which never had a tab.",
      );
    }
  }

  /**
   * No class other than the loader declares its own region roster.
   *
   * Everything reads RegionBackgroundSettingsLoader::SUPPORTED_REGIONS, so a
   * second copy is the bug, however equal it is.
   */
  public function testNoSecondRosterCopyExists(): void {
    foreach (self::FORMER_ROSTER_COPIES as $class => $constant) {
      $this->assertFalse(
        (new \ReflectionClass($class))->hasConstant($constant),
        "{$class}::{$constant} is a second copy of the region roster; read "
        . 'RegionBackgroundSettingsLoader::SUPPORTED_REGIONS instead.',
      );
    }
  }

  /**
   * The form builder's roster is the loader's.
   *
   * Its supportedRegionIds() returns SUPPORTED_REGIONS itself; this pins that
   * it does not grow a private list.
   */
  public function testFormBuilderRosterAgrees(): void {
    $class = new \ReflectionClass(
      'Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundFormBuilder'
    );
    $method = $class->getMethod('supportedRegionIds');
    $roster = $method->invoke($class->newInstanceWithoutConstructor());

    $expected = (new \ReflectionClass(RegionBackgroundSettingsLoader::class))
      ->getConstant('SUPPORTED_REGIONS');

    sort($roster);
    sort($expected);
    $this->assertSame(
      $expected,
      $roster,
      'RegionBackgroundFormBuilder::supportedRegionIds() drifted from '
      . 'SUPPORTED_REGIONS.',
    );
  }

  /**
   * No container child (a region with a non-null group) may appear.
   */
  public function testNoContainerChildrenAreSupported(): void {
    $regions = $this->canonicalRegions();
    $supported = (new \ReflectionClass(RegionBackgroundSettingsLoader::class))
      ->getConstant('SUPPORTED_REGIONS');

    foreach ($supported as $id) {
      $this->assertNull(
        $regions[$id]['group'] ?? NULL,
        "Region {$id} has a parent group and must not be a background target.",
      );
    }
  }

  /**
   * Decodes the canonical region roster from the parent apex module.
   *
   * @return array<string, array<string, mixed>>
   *   Region ID => region definition.
   */
  private function canonicalRegions(): array {
    $path = dirname(__DIR__, 5) . '/config/install/apex.regions.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));

    return $decoded['regions'] ?? [];
  }

}
