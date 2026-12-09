<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Unit;

use Drupal\apex_search\Service\Search\SearchEngineDetector;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ModuleHandlerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The module stands down cleanly when Search API is absent.
 *
 * Every assertion is that something is false or absent, which a broken test
 * asserts beautifully, so each negative is paired with the positive it must
 * not return.
 *
 * There is deliberately no `search_api` dependency in the info.yml, so Drupal
 * never stops the module installing on a site with no search engine; the
 * runtime detection is what keeps such a site working, and a regression would
 * be a fatal, not a missing stylesheet.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
final class SearchStandDownTest extends TestCase {

  /**
   * Builds a detector with the given module presence and index config.
   *
   * @param bool $searchApi
   *   Whether search_api should report as installed.
   * @param array<string, bool> $indexes
   *   Index config name => its `status` value.
   *
   * @return \Drupal\apex_search\Service\Search\SearchEngineDetector
   *   The detector under test.
   */
  private function detector(bool $searchApi, array $indexes = []): SearchEngineDetector {
    $moduleHandler = $this->createMock(ModuleHandlerInterface::class);
    $moduleHandler->method('moduleExists')
      ->willReturnCallback(
        static fn(string $m): bool => $m === 'search_api' ? $searchApi : FALSE,
      );

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('listAll')->willReturn(array_keys($indexes));
    $configFactory->method('get')->willReturnCallback(
      function (string $name) use ($indexes): ImmutableConfig {
        $config = $this->createMock(ImmutableConfig::class);
        $config->method('get')->willReturn($indexes[$name] ?? NULL);
        return $config;
      },
    );

    return new SearchEngineDetector($moduleHandler, $configFactory);
  }

  /**
   * With Search API absent, nothing reports active — and the control differs.
   */
  public function testItStandsDownWhenSearchApiIsAbsent(): void {
    $absent = $this->detector(FALSE, ['search_api.index.x' => TRUE]);

    $this->assertFalse($absent->isEngineInstalled());
    $this->assertFalse($absent->hasUsableIndex());
    $this->assertFalse(
      $absent->isActive(),
      'With Search API absent the module must render nothing.',
    );

    // Control: same index config, engine present, is active; otherwise the
    // assertions above would pass against a detector returning FALSE always.
    $present = $this->detector(TRUE, ['search_api.index.x' => TRUE]);
    $this->assertTrue(
      $present->isActive(),
      'Control: with the engine present and an enabled index, the module is '
      . 'active. If this fails the detector says no to everything and the '
      . 'negatives above prove nothing.',
    );
  }

  /**
   * An installed engine with no ENABLED index is still not active.
   *
   * Search API present with a disabled or no index must read as inactive yet
   * stay distinguishable from "engine missing": the remedies differ and the
   * status report tells them apart.
   */
  public function testAnUnusableIndexIsNotActive(): void {
    $noIndexes = $this->detector(TRUE, []);
    $this->assertTrue($noIndexes->isEngineInstalled());
    $this->assertFalse($noIndexes->hasUsableIndex());

    $disabled = $this->detector(TRUE, ['search_api.index.x' => FALSE]);
    $this->assertTrue($disabled->isEngineInstalled());
    $this->assertFalse(
      $disabled->hasUsableIndex(),
      'A disabled index is not a usable one.',
    );

    // Control: flipping only `status` flips the verdict, so the method is
    // genuinely reading that key rather than counting config names.
    $enabled = $this->detector(TRUE, ['search_api.index.x' => TRUE]);
    $this->assertTrue(
      $enabled->hasUsableIndex(),
      'Control: the same index enabled must be usable. If this fails the '
      . 'method ignores `status` and the disabled case above is accidental.',
    );
  }

  /**
   * Facets is detected independently of Search API.
   *
   * The two are separate optional companions; conflating them would ship facet
   * CSS to a site with Search API but no Facets.
   */
  public function testFacetsIsASeparateQuestion(): void {
    $this->assertFalse(
      $this->detector(TRUE, ['search_api.index.x' => TRUE])
        ->isFacetsInstalled(),
      'Search API being present must not imply Facets is.',
    );
  }

}
