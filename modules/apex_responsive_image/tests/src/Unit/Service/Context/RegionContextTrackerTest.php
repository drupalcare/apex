<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Unit\Service\Context;

use Drupal\apex_responsive_image\Service\Context\RegionContextTracker;
use Drupal\apex_responsive_image\Service\Context\RegionContextTrackerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The "current region" half of the tracker was deleted; populated stays.
 *
 * `getCurrentRegion()`/`setCurrentRegion()` and `$currentRegion` were
 * write-only state (the only writer,
 * `ApexResponsiveImageHooks::preprocessRegion()`, already attaches
 * `#apex_region` from its own local) and are gone from class and interface.
 *
 * `setPopulatedRegions()`/`getPopulatedRegions()` are a different feature (the
 * `sizes` fallback in `ResponsiveSizesBuilder`) and are verified still working.
 *
 * @group apex_responsive_image
 */
#[Group('apex_responsive_image')]
final class RegionContextTrackerTest extends UnitTestCase {

  /**
   * The control: the lookup must find a method that is still declared.
   *
   * Else a broken lookup and a deleted method both read as "not found".
   */
  public function testControlMethodStillExists(): void {
    self::assertTrue(
      method_exists(RegionContextTracker::class, 'getPopulatedRegions'),
      'The control method is missing, so the reflection check below cannot '
      . 'be trusted to distinguish "deleted" from "lookup is broken".',
    );
  }

  /**
   * The getCurrentRegion()/setCurrentRegion() pair no longer exists.
   */
  public function testCurrentRegionMethodsDoNotExist(): void {
    foreach ([RegionContextTracker::class, RegionContextTrackerInterface::class] as $class) {
      self::assertFalse(
        method_exists($class, 'getCurrentRegion'),
        $class . '::getCurrentRegion() was deleted under B9-A (write-only '
        . 'state, no reader anywhere in the codebase). If it has reappeared '
        . 'it needs a real reader, or it is a leftover to delete again.',
      );
      self::assertFalse(
        method_exists($class, 'setCurrentRegion'),
        $class . '::setCurrentRegion() was deleted alongside the getter '
        . 'under B9-A.',
      );
    }
  }

  /**
   * The populated-regions tracking this module keeps still works.
   */
  public function testPopulatedRegionsStillWorks(): void {
    $tracker = new RegionContextTracker();

    self::assertSame([], $tracker->getPopulatedRegions());

    $tracker->setPopulatedRegions(['content', 'sidebar_first']);

    self::assertSame(
      ['content', 'sidebar_first'],
      $tracker->getPopulatedRegions(),
    );
  }

}
