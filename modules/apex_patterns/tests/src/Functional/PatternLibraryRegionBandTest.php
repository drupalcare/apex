<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Functional;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_patterns\Service\Library\RegionBandResolverInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Region bands on the library group pages: access, 404, wrapper, cache context.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class PatternLibraryRegionBandTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_patterns'];

  /**
   * The group page under test.
   */
  private const PATH = 'apex/patterns/library/actions';

  /**
   * Anonymous visitors are refused, with or without a region.
   */
  public function testAnonymousIsForbidden(): void {
    $this->drupalGet(self::PATH, ['query' => ['region' => 'footer']]);
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * An unknown or malformed region is a 404.
   */
  public function testUnknownRegionIsNotFound(): void {
    $this->drupalLogin($this->drupalCreateUser(['view apex pattern library', 'view media']));
    $this->drupalGet(self::PATH, ['query' => ['region' => 'nope']]);
    $this->assertSession()->statusCodeEquals(404);
    $this->drupalGet(self::PATH, ['query' => ['region' => '']]);
    $this->assertSession()->statusCodeEquals(404);
    $this->drupalGet(self::PATH, ['query' => ['region' => ['footer']]]);
    $this->assertSession()->statusCodeEquals(404);
  }

  /**
   * Each offered region wears exactly the classes the regions provider gives.
   */
  public function testBandWearsTheProvidersClasses(): void {
    $this->drupalLogin($this->drupalCreateUser(['view apex pattern library', 'view media']));
    $offered = $this->container->get(RegionBandResolverInterface::class)->offered();
    self::assertArrayHasKey('content', $offered);
    $regions = $this->container->get(RegionsProviderInterface::class);
    $assert = $this->assertSession();
    foreach (array_keys($offered) as $id) {
      $classes = $regions->getRegionWrapperClasses($id);
      $this->drupalGet(self::PATH, ['query' => ['region' => $id]]);
      $assert->statusCodeEquals(200);
      $outer = '.' . implode('.', $classes['region']);
      $selector = $outer . ($classes['inner'] === NULL ? '' : ' > .' . $classes['inner']);
      $assert->elementExists('css', $selector . ' .apex-patterns-library__items');
      $assert->elementExists('css', 'nav[aria-label] a[aria-current="page"][href*="region=' . $id . '"]');
    }
  }

  /**
   * Without a region there is no band, and the page varies by the region param.
   */
  public function testPlainPageHasNoBandAndVariesByRegion(): void {
    $this->drupalLogin($this->drupalCreateUser(['view apex pattern library', 'view media']));
    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->elementNotExists('css', '.apex-patterns-library__band-title');
    // The region context, or a parent it is folded into when the page also
    // varies by it (CacheContextsManager::optimizeTokens()): all of them keep
    // ?region pages apart in the cache.
    $contexts = explode(' ', (string) $this->getSession()->getResponseHeader('X-Drupal-Cache-Contexts'));
    self::assertNotEmpty(array_intersect(['url.query_args:region', 'url.query_args', 'url'], $contexts), 'Varies by ?region; contexts: ' . implode(' ', $contexts));
  }

}
