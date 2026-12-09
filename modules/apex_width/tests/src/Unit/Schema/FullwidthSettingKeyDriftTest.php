<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit\Schema;

use Drupal\apex_width\ApexWidthDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the owner of the full-width setting-key spelling to the config schema.
 *
 * ApexWidthDefaults::fullwidthSettingKeys() is what two other modules read to
 * learn how these keys are spelled, so it has to agree with the schema that
 * actually declares them. The failure it guards against is quiet in a way a
 * missing-key error is not: ThemeSettingsProvider returns NULL for a key the
 * schema does not carry, every consumer casts that to FALSE, and a builder who
 * ticked "full width" sees a page that ignored them, with nothing logged.
 *
 * Asserted in BOTH directions on purpose. Owner-to-schema catches a key that
 * exists only in code; schema-to-owner catches one the accessor stops
 * producing, which is also the shape a short-name collision would take —
 * SINGLE_REGIONS and the de-suffixed GROUPED_REGIONS share one keyspace, and a
 * collision silently overwrites rather than throwing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexWidthDefaults::class)]
#[Group('apex_width')]
final class FullwidthSettingKeyDriftTest extends UnitTestCase {

  /**
   * Every key the owner produces is declared in the config schema.
   */
  public function testEveryProducedKeyIsDeclaredInSchema(): void {
    $declared = $this->schemaMapping();

    foreach (ApexWidthDefaults::fullwidthSettingKeys() as $short => $key) {
      $this->assertArrayHasKey(
        $key,
        $declared,
        "fullwidthSettingKeys()['{$short}'] produces '{$key}', which "
        . 'apex_width.schema.yml does not declare. Consumers reading it get '
        . 'NULL and render as though the control were off.',
      );
      $this->assertSame(
        'boolean',
        $declared[$key]['type'] ?? NULL,
        "Setting '{$key}' is not a boolean; consumers cast it with (bool).",
      );
    }
  }

  /**
   * Every full-width key in the schema is produced by the owner.
   */
  public function testEveryDeclaredKeyIsProducedByTheOwner(): void {
    $produced = array_values(ApexWidthDefaults::fullwidthSettingKeys());
    sort($produced);

    $declared = array_values(array_filter(
      array_keys($this->schemaMapping()),
      static fn(string $key): bool => str_ends_with($key, '_fullwidth_on'),
    ));
    sort($declared);

    $this->assertSame(
      $declared,
      $produced,
      'The full-width keys apex_width declares and the ones its accessor '
      . 'produces have diverged. A key present here and absent there is '
      . 'unreachable to apex_responsive_image and apex_layout.',
    );
  }

  /**
   * The short names both consumers key on stay unique across the two rosters.
   */
  public function testShortNamesDoNotCollideAcrossTheRosters(): void {
    $singles = ApexWidthDefaults::SINGLE_REGIONS;
    $containers = array_map(
      static fn(string $id): string => str_replace('_container', '', $id),
      array_keys(ApexWidthDefaults::GROUPED_REGIONS),
    );

    $this->assertSame(
      [],
      array_values(array_intersect($singles, $containers)),
      'A single region and a de-suffixed container now share a short name, '
      . 'so one of them silently overwrites the other in the key map.',
    );
  }

  /**
   * Decodes the theme-settings mapping from this module's config schema.
   *
   * @return array<string, array<string, mixed>>
   *   Setting key => schema definition.
   */
  private function schemaMapping(): array {
    $path = dirname(__DIR__, 4)
      . '/config/schema/apex_width.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));

    return $decoded['apex_apex_width.theme_settings']['mapping'] ?? [];
  }

}
