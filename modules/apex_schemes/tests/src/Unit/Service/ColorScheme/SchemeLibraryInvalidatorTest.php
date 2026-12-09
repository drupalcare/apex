<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\ColorScheme;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\Hook\CustomSchemeHooks;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\apex_schemes\Service\ColorScheme\CustomSchemeCssGeneratorInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeLibraryInvalidator;
use Drupal\apex_schemes\Service\ColorScheme\SchemeLibraryInvalidatorInterface;
use Drupal\Core\Asset\LibraryDiscoveryCollector;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigInstallerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the scheme library invalidation and who calls it.
 *
 * SchemeLibraryInvalidator is the one place library discovery and the
 * negotiator's per-request results are cleared together. The rule hooks, the
 * settings subscriber, the regenerate commands and the custom-scheme hooks
 * all call it; the last is asserted here, since a custom scheme saved in a
 * request that already negotiated would otherwise keep the stale result.
 *
 * The drush commands (SchemeRegenerateCommands) are not exercised: the
 * project has no drush test harness. They call this same method.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class SchemeLibraryInvalidatorTest extends UnitTestCase {

  /**
   * Invalidating clears library discovery and resets the negotiator.
   */
  public function testInvalidateClearsBoth(): void {
    $libraryDiscovery = $this->createMock(LibraryDiscoveryCollector::class);
    $libraryDiscovery->expects($this->once())->method('clear');
    $negotiator = $this->createMock(ColorSchemeNegotiatorInterface::class);
    $negotiator->expects($this->once())->method('reset');

    (new SchemeLibraryInvalidator($libraryDiscovery, $negotiator))->invalidate();
  }

  /**
   * Saving or deleting a custom scheme invalidates through it.
   */
  public function testCustomSchemeChangesInvalidate(): void {
    $invalidator = $this->createMock(SchemeLibraryInvalidatorInterface::class);
    $invalidator->expects($this->exactly(2))->method('invalidate');

    $hooks = new CustomSchemeHooks(
      $this->createMock(CustomSchemeCssGeneratorInterface::class),
      $this->createMock(ThemeDetectionServiceInterface::class),
      $this->createMock(LoggerChannelInterface::class),
      $this->createMock(CacheTagsInvalidatorInterface::class),
      $this->createMock(ColorSchemeRegistryInterface::class),
      $invalidator,
      $this->createMock(ConfigInstallerInterface::class),
      $this->createMock(ApexCssFileManagerInterface::class),
    );

    $scheme = $this->createMock(ColorSchemeInterface::class);
    $hooks->colorSchemeInsert($scheme);
    $hooks->colorSchemeDelete($scheme);
  }

}
