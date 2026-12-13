<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Unit\Feature;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_region_backgrounds\Hook\ApexRegionBackgroundsConfigSchema;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettingsLoader;
use Drupal\apex_region_backgrounds\Feature\ApexRegionBackgroundsFeatureProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests the region backgrounds feature provider contract.
 *
 * @group apex_region_backgrounds
 */
#[CoversClass(ApexRegionBackgroundsFeatureProvider::class)]
#[Group('apex_region_backgrounds')]
final class ApexRegionBackgroundsFeatureProviderTest extends TestCase {

  /**
   * Confirms all persisted region-background keys are registered.
   *
   * This protects the theme-settings ownership validator from
   * clearing valid `region_backgrounds__*` settings right after submit.
   */
  public function testSettingsKeysEnumerateRealPersistedKeys(): void {
    require_once dirname(__DIR__, 6) . '/src/Service/Feature/ApexFeatureProviderInterface.php';
    require_once dirname(__DIR__, 4) . '/src/Feature/ApexRegionBackgroundsFeatureProvider.php';

    $provider = new ApexRegionBackgroundsFeatureProvider();
    $keys = $provider->getSettingsKeys();

    // Derived, not hand-counted, from the two owners the provider itself
    // reads: the loader's region roster (one shorter than the top-level set,
    // overlay_login is excluded) and the schema hook's property table.
    $regions = RegionBackgroundSettingsLoader::SUPPORTED_REGIONS;
    $fields = ApexRegionBackgroundsConfigSchema::FIELDS;

    self::assertCount(count($regions) * count($fields), $keys);
    self::assertContains('region_backgrounds__header__image_file_uri', $keys);
    self::assertContains('region_backgrounds__apex_page__color_hex', $keys);
    self::assertContains('region_backgrounds__footer_container__blend_mode', $keys);
    self::assertNotContains(RegionBackgroundSettingsLoader::KEY_PREFIX, $keys);

    // The Login Overlay region owns no background: the block it hosts already
    // owns the overlay's appearance, so no region_backgrounds__overlay_login__*
    // key may be registered or the ownership validator would preserve dead
    // settings.
    foreach ($keys as $key) {
      self::assertStringStartsNotWith('region_backgrounds__overlay_login__', (string) $key);
    }

    // The search overlay is general purpose and keeps its background.
    self::assertContains('region_backgrounds__overlay_search__color_hex', $keys);
  }

}
