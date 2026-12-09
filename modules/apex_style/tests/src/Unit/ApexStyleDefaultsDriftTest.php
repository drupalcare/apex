<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit;

use Drupal\apex_style\ApexStyleDefaults;
use Drupal\apex_style\Service\Style\RegionStyleInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift for apex_style settings.
 *
 * The single source of truth for each defaulted setting is a constant on
 * ApexStyleDefaults. The theme settings form and the preprocess/hook
 * fallbacks already read those constants; this test asserts the config
 * schema default_value literals (and numeric Range constraints) stay in
 * lockstep with them.
 *
 * @group apex_style
 */
#[Group('apex_style')]
final class ApexStyleDefaultsDriftTest extends UnitTestCase {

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
    $path = __DIR__ . '/../../../config/schema/apex_style.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    $this->schema = $decoded['apex_apex_style.theme_settings']['mapping'];
  }

  /**
   * Every schema default_value must equal its owner constant.
   *
   * @param string $settingName
   *   The theme-settings key.
   * @param mixed $ownerConstant
   *   The canonical value from ApexStyleDefaults.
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
   * @return array<string, array{string, string|int|bool|list<string>}>
   *   Test cases.
   */
  public static function defaultsProvider(): array {
    $cases = [];
    foreach (ApexStyleDefaults::SCHEMA_DEFAULTS as $key => $value) {
      $cases[$key] = [$key, $value];
    }
    return $cases;
  }

  /**
   * Every schema Range constraint must equal its owner constant pair.
   *
   * @param string $settingName
   *   The theme-settings key.
   * @param int $min
   *   The canonical minimum.
   * @param int $max
   *   The canonical maximum.
   */
  #[DataProvider('rangesProvider')]
  public function testSchemaRangeMatchesOwnerConstant(string $settingName, int $min, int $max): void {
    self::assertArrayHasKey($settingName, $this->schema);
    $range = $this->schema[$settingName]['constraints']['Range'] ?? NULL;
    self::assertIsArray($range, sprintf('%s is missing a Range constraint.', $settingName));
    self::assertSame($min, $range['min'], sprintf('Schema min for %s drifted.', $settingName));
    self::assertSame($max, $range['max'], sprintf('Schema max for %s drifted.', $settingName));
  }

  /**
   * Data provider mapping each ranged setting to its canonical [min, max].
   *
   * @return array<string, array{string, int, int}>
   *   Test cases.
   */
  public static function rangesProvider(): array {
    $cases = [];
    foreach (ApexStyleDefaults::SCHEMA_RANGES as $key => [$min, $max]) {
      $cases[$key] = [$key, $min, $max];
    }
    return $cases;
  }

  /**
   * Every border-style Choice list must equal the render allowlist.
   *
   * RegionStyleInterface::BORDER_STYLES is enforced at render; the schema
   * Choice list is documentation only (no mapping is FullyValidatable, so
   * Drupal never checks it on save). Two statements of one fact are compared.
   */
  public function testSchemaChoicesMatchTheBorderStyleAllowlist(): void {
    $allowlist = RegionStyleInterface::BORDER_STYLES;
    sort($allowlist);

    foreach (['top', 'main', 'bottom', 'footer'] as $container) {
      $key = "style__{$container}_border_style";
      self::assertArrayHasKey($key, $this->schema);

      $choices = $this->schema[$key]['constraints']['Choice']['choices'];
      sort($choices);
      self::assertSame(
        $allowlist,
        $choices,
        sprintf(
          'Schema Choice list for %s drifted from the render allowlist.',
          $key,
        ),
      );
    }
  }

}
