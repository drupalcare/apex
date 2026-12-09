<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit;

use Drupal\apex_display\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_theme_settings\Service\Settings\RegionFormStructureBuilder;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * RegionFormStructureBuilder's apex_display region list matches apex_display.
 *
 * DEFECTS.md B6-C, apex_display #1: `RegionFormStructureBuilder::
 * buildSingleRegion()` used to show the "enable apex_display" notice on
 * EVERY single region, though apex_display only serves 'highlight' and
 * 'hero' at that granularity. The fix gates the notice behind a local
 * constant, `DISPLAY_SINGLE_REGIONS`, because the code path that shows the
 * notice runs precisely when apex_display MAY BE DISABLED — and a disabled
 * module's classes are not registered with Drupal's runtime class loader
 * (`DrupalKernel::getModuleFileNames()` only returns enabled modules), so
 * the two lists cannot be merged into one live reference without risking a
 * fatal "Class not found" on the exact page this notice exists for.
 *
 * PHPUnit's bootstrap (`core/tests/bootstrap.php`) registers PSR-4 mappings
 * for every extension in the codebase regardless of install status, so this
 * test — unlike the runtime code it guards — CAN safely read both classes
 * and prove they agree. That is what makes apex_display's own
 * `SINGLE_REGIONS_SERVED` the one canonical source rather than two hand
 * written lists silently drifting apart.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionFormStructureBuilder::class)]
#[Group('apex_theme_settings')]
final class DisplayRegionsDriftTest extends UnitTestCase {

  /**
   * The mirrored list equals apex_display's own canonical list.
   */
  public function testDisplaySingleRegionsMatchesApexDisplay(): void {
    $canonical = ThemeSettingsSubscriber::SINGLE_REGIONS_SERVED;
    $this->assertNotEmpty(
      $canonical,
      'apex_display declares no single regions, so this test could not '
      . 'fail even if the mirror returned nothing.',
    );

    $reflection = new \ReflectionClassConstant(RegionFormStructureBuilder::class, 'DISPLAY_SINGLE_REGIONS');
    $mirrored = $reflection->getValue();

    $this->assertSame(
      $canonical,
      $mirrored,
      'RegionFormStructureBuilder::DISPLAY_SINGLE_REGIONS drifted from '
      . 'apex_display\'s ThemeSettingsSubscriber::SINGLE_REGIONS_SERVED, '
      . 'the canonical list of regions apex_display actually serves.',
    );
  }

}
