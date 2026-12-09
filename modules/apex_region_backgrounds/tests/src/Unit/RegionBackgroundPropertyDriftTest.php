<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Unit;

use Drupal\apex_region_backgrounds\Hook\ApexRegionBackgroundsConfigSchema;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettingsLoader;
use Drupal\Core\Extension\ThemeSettingsProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The loader reads exactly the properties the schema declares.
 *
 * ApexRegionBackgroundsConfigSchema::FIELDS owns the property list (the
 * config schema and the feature provider's keys derive from it). The loader
 * cannot derive from it, since each property has its own typed read in load(),
 * so the two are tied here. A property the loader reads but the schema does
 * not declare is stored unvalidated; one declared but never read is ignored.
 *
 * It asks the loader itself, through a settings provider that records every
 * key requested, rather than parsing its source.
 */
#[Group('apex_region_backgrounds')]
final class RegionBackgroundPropertyDriftTest extends TestCase {

  /**
   * The loader requests one key per declared property, and no other.
   */
  public function testTheLoaderReadsExactlyTheDeclaredProperties(): void {
    $requested = [];
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static function (string $key) use (&$requested): mixed {
        $requested[] = $key;
        return NULL;
      },
    );

    $loader = new RegionBackgroundSettingsLoader($settings);
    $loader->load('header', 'apex_theme');

    $prefix = RegionBackgroundSettingsLoader::settingKey('header', '');
    $read = array_map(
      static fn(string $key): string => substr($key, strlen($prefix)),
      array_unique($requested),
    );
    sort($read);
    $declared = array_keys(ApexRegionBackgroundsConfigSchema::FIELDS);
    sort($declared);

    self::assertNotSame([], $read, 'The loader requested no keys at all.');
    self::assertSame(
      $declared,
      $read,
      'RegionBackgroundSettingsLoader::load() and '
      . 'ApexRegionBackgroundsConfigSchema::FIELDS disagree about which '
      . 'properties exist. Declare the property in FIELDS (so it is '
      . 'validated and registered) or stop reading it.',
    );
  }

  /**
   * Every key uses the module's own prefix.
   */
  public function testKeysCarryTheModulePrefix(): void {
    self::assertSame(
      'region_backgrounds__header__color_hex',
      RegionBackgroundSettingsLoader::settingKey('header', 'color_hex'),
    );
  }

}
