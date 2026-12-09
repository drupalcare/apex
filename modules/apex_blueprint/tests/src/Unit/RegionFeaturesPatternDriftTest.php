<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_blueprint\Unit;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex_blueprint\Service\Blueprint\RegionFeatures;
use Drupal\apex_region_backgrounds\Hook\ApexRegionBackgroundsConfigSchema;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettingsLoader;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Every feature pattern still matches a setting some APEX module ships.
 *
 * RegionFeatures keeps exact setting-key patterns that the owning modules do
 * not know about (the known debt in its docblock). If a module renames a
 * key, the feature would silently stop showing; this test fails instead and
 * names the pattern.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionFeatures::class)]
#[Group('apex_blueprint')]
final class RegionFeaturesPatternDriftTest extends UnitTestCase {

  /**
   * Every pattern matches at least one key declared in a shipped schema.
   */
  public function testEveryPatternMatchesAShippedSetting(): void {
    $keys = $this->shippedKeys();
    // A scan that read nothing would let every pattern fail for the wrong
    // reason, or (with a bug) pass vacuously; the suite ships hundreds.
    $this->assertGreaterThan(300, count($keys), 'Too few setting keys found.');

    $features = new RegionFeatures($this->createMock(ApexFeatureRegistryInterface::class));
    foreach ($features->patterns() as $pattern) {
      $regex = '/^' . str_replace('\{id\}', '[a-z0-9_]+', preg_quote($pattern, '/')) . '$/';
      $this->assertNotEmpty(
        preg_grep($regex, $keys),
        "No shipped setting matches the feature pattern '$pattern'.",
      );
    }
  }

  /**
   * The test's matcher rejects a pattern no module ships (control).
   */
  public function testTheMatcherRejectsAnUnknownPattern(): void {
    $regex = '/^' . str_replace('\{id\}', '[a-z0-9_]+', preg_quote('nothing__{id}_ever', '/')) . '$/';
    $this->assertEmpty(preg_grep($regex, $this->shippedKeys()));
  }

  /**
   * The theme-setting keys APEX sub-modules ship.
   *
   * Most are declared in a schema file. apex_region_backgrounds builds its
   * keys in code instead (its feature provider's getSettingsKeys()), so they
   * are built here from the same three statics that module owns.
   *
   * @return list<string>
   *   Setting keys such as 'display__header_visibility'.
   */
  private function shippedKeys(): array {
    $keys = [];
    $files = glob(dirname(__DIR__, 4) . '/*/config/schema/*.schema.yml') ?: [];
    foreach ($files as $file) {
      preg_match_all('/^    ([a-z0-9_]+__[a-z0-9_]+):\s*$/m', (string) file_get_contents($file), $matches);
      $keys = [...$keys, ...$matches[1]];
    }
    foreach (RegionBackgroundSettingsLoader::SUPPORTED_REGIONS as $regionId) {
      foreach (array_keys(ApexRegionBackgroundsConfigSchema::FIELDS) as $field) {
        $keys[] = RegionBackgroundSettingsLoader::settingKey($regionId, $field);
      }
    }
    return array_values(array_unique($keys));
  }

}
