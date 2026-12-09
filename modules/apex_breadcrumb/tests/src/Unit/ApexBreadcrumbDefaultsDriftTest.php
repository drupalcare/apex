<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_breadcrumb\Unit;

use Drupal\apex_breadcrumb\ApexBreadcrumbDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift for apex_breadcrumb theme settings.
 *
 * The single source of truth for breadcrumb__current_page_on and
 * breadcrumb__scroll_on is a constant on ApexBreadcrumbDefaults. The theme
 * settings subscriber already reads those constants as its `?? FALSE`
 * fallbacks; this test asserts the config schema default_value literals stay
 * in lockstep with them.
 *
 * @group apex_breadcrumb
 */
#[Group('apex_breadcrumb')]
final class ApexBreadcrumbDefaultsDriftTest extends UnitTestCase {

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
    $path = __DIR__
      . '/../../../config/schema/apex_breadcrumb.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    $this->schema = $decoded['apex_apex_breadcrumb.theme_settings']['mapping'];
  }

  /**
   * Every schema default_value must equal its owner constant.
   *
   * @param string $settingName
   *   The theme-settings key.
   * @param mixed $ownerConstant
   *   The canonical value from ApexBreadcrumbDefaults.
   */
  #[DataProvider('defaultsProvider')]
  public function testSchemaDefaultMatchesOwnerConstant(
    string $settingName,
    mixed $ownerConstant,
  ): void {
    self::assertArrayHasKey($settingName, $this->schema);
    self::assertArrayHasKey(
      'default_value',
      $this->schema[$settingName],
    );
    self::assertSame(
      $ownerConstant,
      $this->schema[$settingName]['default_value'],
      sprintf(
        'Schema default for %s drifted from its owner constant.',
        $settingName,
      ),
    );
  }

  /**
   * Data provider mapping each setting to its owner constant.
   *
   * @return array<string, array{string, bool}>
   *   Test cases.
   */
  public static function defaultsProvider(): array {
    $cases = [];
    foreach (ApexBreadcrumbDefaults::SCHEMA_DEFAULTS as $key => $value) {
      $cases[$key] = [$key, $value];
    }
    return $cases;
  }

}
