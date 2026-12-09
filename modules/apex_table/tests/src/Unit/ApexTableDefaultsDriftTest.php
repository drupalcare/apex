<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_table\Unit;

use Drupal\apex_table\ApexTableDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift for apex_table settings.
 *
 * The owner of each default is a constant on ApexTableDefaults; the config
 * schema literal derives from it. This test fails when the two disagree.
 *
 * This compares two declarations and stays green while nothing consumes
 * either; the read path is pinned by TableStyleBuilderDefaultsTest, and the
 * pair is the contract.
 *
 * @see \Drupal\Tests\apex_table\Unit\Service\Table\TableStyleBuilderDefaultsTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_table')]
final class ApexTableDefaultsDriftTest extends UnitTestCase {

  /**
   * Decoded config schema mapping keyed by setting name.
   *
   * @var array<string, array<string, mixed>>
   */
  private array $schema;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $path = __DIR__ . '/../../../config/schema/apex_table.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    $this->schema = $decoded['apex_apex_table.theme_settings']['mapping'];
  }

  /**
   * Every schema default_value must equal its owner constant.
   *
   * @param string $settingName
   *   The theme-settings key.
   * @param string|bool $ownerConstant
   *   The canonical value from ApexTableDefaults.
   */
  #[DataProvider('defaultsProvider')]
  public function testSchemaDefaultMatchesOwnerConstant(string $settingName, string|bool $ownerConstant): void {
    self::assertArrayHasKey($settingName, $this->schema);
    self::assertArrayHasKey('default_value', $this->schema[$settingName]);
    self::assertSame(
      $ownerConstant,
      $this->schema[$settingName]['default_value'],
      sprintf('Schema default for %s drifted from its owner constant.', $settingName),
    );
  }

  /**
   * Data provider mapping each setting to its owner constant.
   *
   * @return array<string, array{string, string|bool}>
   *   Test cases.
   */
  public static function defaultsProvider(): array {
    $cases = [];
    foreach (ApexTableDefaults::SCHEMA_DEFAULTS as $key => $value) {
      $cases[$key] = [$key, $value];
    }
    return $cases;
  }

  /**
   * The map covers every defaulted key the schema declares.
   *
   * The provider above iterates the map, so a key added to the schema and
   * forgotten in the map would otherwise go untested.
   */
  public function testEverySchemaDefaultHasAnOwner(): void {
    $declared = array_keys(array_filter(
      $this->schema,
      static fn (array $spec): bool => array_key_exists('default_value', $spec),
    ));
    sort($declared);
    $owned = array_keys(ApexTableDefaults::SCHEMA_DEFAULTS);
    sort($owned);
    self::assertSame($declared, $owned);
  }

  /**
   * The override-field maps derive from the roster, they do not restate it.
   *
   * The activating checkbox is excluded because it is the toggle, not
   * something the toggle gates.
   */
  public function testOverrideFieldsDeriveFromTheRoster(): void {
    $system = ApexTableDefaults::overrideFields('system');
    self::assertArrayNotHasKey('table__system_override_on', $system);
    self::assertSame(
      ApexTableDefaults::RESPONSIVE,
      $system['table__system_responsive_on'],
    );

    // Control: a context that gates nothing yields nothing.
    self::assertSame([], ApexTableDefaults::overrideFields('nosuchcontext'));

    $content = ApexTableDefaults::overrideFields('content');
    self::assertArrayNotHasKey('table__content_override_on', $content);
    self::assertNotSame($system, $content);
  }

}
