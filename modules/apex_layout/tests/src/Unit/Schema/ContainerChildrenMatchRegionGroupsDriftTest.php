<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Unit\Schema;

use Drupal\apex_layout\Service\Layout\LayoutCalculatorInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

/**
 * The `CONTAINER_CHILDREN` list restates a fact `apex.regions.yml` owns.
 *
 * The regions file assigns each child region to a container through its
 * `group:` field, and `RegionsProviderInterface::getRegionsByGroup()` exposes
 * that grouping; `CONTAINER_CHILDREN` states it a second time, with the same
 * members in the same order.
 *
 * Whether to derive the constant instead is a maintainer decision this test
 * does not pre-empt: its docblock scopes the list to what the container Twig
 * partials render, which may differ from the regions file. The test pins the
 * state, so either outcome stays open. `apex_responsive_image`'s
 * `LayoutContextResolver` also consumes the constant, so a divergence would
 * reach slot indexes as well as layout classes.
 *
 * @group apex_layout
 */
#[CoversClass(LayoutCalculatorInterface::class)]
#[Group('apex_layout')]
final class ContainerChildrenMatchRegionGroupsDriftTest extends UnitTestCase {

  /**
   * Every container's children are exactly what the regions file groups.
   */
  public function testEachContainerMatchesTheRegionsFileGrouping(): void {
    $owned = $this->groupedRegions();

    // Control: an empty map and a renamed `group:` field look the same, and
    // every assertion below would pass against nothing.
    $this->assertGreaterThanOrEqual(
      4,
      count($owned),
      'apex.regions.yml still groups regions. If this is empty the reader is '
      . 'wrong, not the file — check the `group:` key has not been renamed.',
    );

    foreach (LayoutCalculatorInterface::CONTAINER_CHILDREN as $container => $children) {
      // Scalar gate on the key.
      if (!is_string($container)) {
        continue;
      }
      $this->assertArrayHasKey(
        $container,
        $owned,
        "CONTAINER_CHILDREN declares the container '" . $container . "', but "
        . 'apex.regions.yml groups no region under that name.',
      );
      $this->assertSame(
        $owned[$container],
        array_values($children),
        "The children of '" . $container . "' no longer match the regions "
        . 'file, which owns this fact via its `group:` field. Layout classes '
        . "and apex_responsive_image's slot indexes both derive from this "
        . 'constant, so a divergence reaches the page silently.',
      );
    }
  }

  /**
   * Every declared container group has a child list and a real grouping.
   */
  public function testTheGroupRosterAndTheChildMapAgree(): void {
    $owned = $this->groupedRegions();
    $groups = LayoutCalculatorInterface::CONTAINER_GROUPS;

    $this->assertNotEmpty($groups, 'The module declares container groups.');
    $this->assertSame(
      array_values($groups),
      array_keys(LayoutCalculatorInterface::CONTAINER_CHILDREN),
      'CONTAINER_GROUPS and CONTAINER_CHILDREN disagree about which '
      . 'containers exist. calculateLayout() is called per group name, so a '
      . 'group with no child list resolves against an empty array and returns '
      . 'the single-column class for a populated container.',
    );

    foreach ($groups as $group) {
      $this->assertArrayHasKey(
        (string) $group,
        $owned,
        "'" . $group . "' is declared a container group here but is not a "
        . 'group in apex.regions.yml.',
      );
    }
  }

  /**
   * The constant's stated exemption is still dormant.
   *
   * The docblock excludes `content_above` / `content_below` "even if
   * apex.regions.yml groups them". The regions file gives both `group: null`,
   * so the two sources agree by accident. This fails the moment either region
   * gets a group, which is when the derive-or-keep decision becomes real.
   */
  public function testTheStandaloneRegionsAreStillUngrouped(): void {
    $owned = $this->groupedRegions();

    // Control: both assertions below are negatives, so an empty $flat would
    // satisfy them.
    $this->assertGreaterThanOrEqual(
      4,
      count($owned),
      'apex.regions.yml still groups regions. Without this the two '
      . 'assertNotContains() below pass against an empty list, which is what '
      . 'a renamed `group:` key produces.',
    );

    $flat = array_merge(...array_values($owned));
    $this->assertNotEmpty($flat, 'The grouping has members to check against.');

    foreach (['content_above', 'content_below'] as $region) {
      $this->assertNotContains(
        $region,
        $flat,
        "apex.regions.yml now puts '" . $region . "' in a container group, "
        . 'while CONTAINER_CHILDREN excludes it on purpose. The two sources '
        . 'genuinely disagree for the first time, so the open question has to '
        . 'be answered before either is changed: is the constant a stale copy '
        . 'to derive away, or a deliberately narrower list of what the '
        . 'container Twig partials actually render?',
      );
    }
  }

  /**
   * Reads the owner's grouping: group name to member regions, in file order.
   *
   * @return array<string, list<string>>
   *   Regions keyed by the group they declare.
   */
  private function groupedRegions(): array {
    $path = dirname(__DIR__, 6) . '/config/install/apex.regions.yml';
    // Fail on a moved file rather than return an empty map.
    $this->assertFileExists($path, 'apex.regions.yml is at ' . $path);

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);
    $regions = $decoded['regions'] ?? NULL;
    $this->assertIsArray($regions, 'apex.regions.yml declares regions.');

    $grouped = [];
    foreach ($regions as $name => $definition) {
      // Scalar gate on the key.
      if (!is_string($name) || !is_array($definition)) {
        continue;
      }
      $group = $definition['group'] ?? NULL;
      if (is_string($group) && $group !== '') {
        $grouped[$group][] = $name;
      }
    }

    return $grouped;
  }

}
