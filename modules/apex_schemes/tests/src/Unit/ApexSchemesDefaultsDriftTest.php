<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit;

use Drupal\apex_schemes\ApexSchemesDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift for apex_schemes theme settings.
 *
 * The single source of truth for schemes__category, schemes__active, and
 * schemes__mode is a constant on ApexSchemesDefaults. The color-scheme form
 * builder already reads those constants; this test asserts the config schema
 * default_value literals stay in lockstep with them.
 *
 * @group apex_schemes
 */
#[Group('apex_schemes')]
final class ApexSchemesDefaultsDriftTest extends UnitTestCase {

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
    $path = __DIR__ . '/../../../config/schema/apex_schemes.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    $this->schema = $decoded['apex_apex_schemes.theme_settings']['mapping'];
  }

  /**
   * Every schema default_value must equal its owner constant.
   *
   * @param string $settingName
   *   The theme-settings key.
   * @param mixed $ownerConstant
   *   The canonical value from ApexSchemesDefaults.
   */
  #[DataProvider('defaultsProvider')]
  public function testSchemaDefaultMatchesOwnerConstant(string $settingName, mixed $ownerConstant): void {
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
   * @return array<string, array{string, string}>
   *   Test cases.
   */
  public static function defaultsProvider(): array {
    $cases = [];
    foreach (ApexSchemesDefaults::SCHEMA_DEFAULTS as $key => $value) {
      $cases[$key] = [$key, $value];
    }
    return $cases;
  }

}
