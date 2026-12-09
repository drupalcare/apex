<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit;

use Drupal\apex_width\ApexWidthDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards the apex_width region rosters against apex.regions.yml drift.
 *
 * Apex_width exposes width/padding controls for two shapes of region, and both
 * are re-declared as constants on ApexWidthDefaults — the module's one owner,
 * read by BOTH the theme-settings subscriber (which builds a control per
 * region) and ApexWidthHooks::preprocessPage() (which passes the stored values
 * to the template). Those two must be the same list, or a control renders with
 * nothing reading it. Both must in turn stay consistent with the canonical
 * apex.regions.yml:
 *
 * - GROUPED_REGIONS maps each container to its child regions. This is a full
 *   mirror of the canonical container→members relationship (`group:` field), so
 *   the members are asserted equal to the regions carrying that group.
 * - SINGLE_REGIONS is an intentional subset: the standalone individual regions
 *   (type: individual, group: null) that get width UI. It deliberately excludes
 *   the overlays, off-canvas nav, and messages — regions that have no width
 *   control. That exclusion set is pinned so a future roster change surfaces
 *   here rather than silently gaining or losing a control.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexWidthDefaults::class)]
#[Group('apex_width')]
final class RegionRosterDriftTest extends UnitTestCase {

  /**
   * The standalone individuals that intentionally have no width control.
   *
   * @var array<int, string>
   */
  private const EXCLUDED_SINGLES = [
    'messages',
    'nav_offcanvas',
    'overlay_login',
    'overlay_search',
  ];

  /**
   * Each container's child list equals the canonical group membership.
   */
  public function testGroupedRegionsMatchCanonicalGroups(): void {
    $regions = $this->canonicalRegions();
    $grouped = ApexWidthDefaults::GROUPED_REGIONS;

    foreach ($grouped as $container => $members) {
      // Container ID drops its `_container` suffix to yield the group name
      // used by the `group:` field (top_container → top).
      $group = str_replace('_container', '', $container);
      $expected = [];
      foreach ($regions as $id => $definition) {
        if (($definition['group'] ?? NULL) === $group) {
          $expected[] = $id;
        }
      }

      sort($expected);
      $actual = $members;
      sort($actual);
      $this->assertSame(
        $expected,
        $actual,
        "GROUPED_REGIONS[{$container}] drifted from group '{$group}' in "
        . 'apex.regions.yml.',
      );
    }
  }

  /**
   * SINGLE_REGIONS are all standalone individuals (type individual, no group).
   */
  public function testSingleRegionsAreStandaloneIndividuals(): void {
    $regions = $this->canonicalRegions();
    $single = ApexWidthDefaults::SINGLE_REGIONS;

    foreach ($single as $id) {
      $this->assertArrayHasKey($id, $regions, "Unknown single region {$id}.");
      $this->assertSame(
        'individual',
        $regions[$id]['type'] ?? NULL,
        "Single region {$id} is not an individual region.",
      );
      $this->assertNull(
        $regions[$id]['group'] ?? NULL,
        "Single region {$id} unexpectedly belongs to a container group.",
      );
    }
  }

  /**
   * The individuals omitted from SINGLE_REGIONS are exactly the intended set.
   */
  public function testExcludedSinglesAreIntentional(): void {
    $regions = $this->canonicalRegions();
    $single = ApexWidthDefaults::SINGLE_REGIONS;

    $standaloneIndividuals = [];
    foreach ($regions as $id => $definition) {
      $isIndividual = ($definition['type'] ?? NULL) === 'individual';
      $isStandalone = ($definition['group'] ?? NULL) === NULL;
      if ($isIndividual && $isStandalone) {
        $standaloneIndividuals[] = $id;
      }
    }

    $excluded = array_values(array_diff($standaloneIndividuals, $single));
    sort($excluded);
    $this->assertSame(
      self::EXCLUDED_SINGLES,
      $excluded,
      'The set of individuals excluded from width controls drifted. Update '
      . 'SINGLE_REGIONS or EXCLUDED_SINGLES intentionally.',
    );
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
