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
 * The search box finds the results page without being told where it is.
 *
 * The box and the results page are two ends of one channel; ends spelled
 * separately drift silently, since a form posting to a dead path looks like a
 * form. So `searchPath()` reads the path off the shipped view. This pins that
 * it finds the page display by having a path (not by being `page_1`),
 * survives a site owner moving the view, and returns NULL rather than a guess
 * when the view is gone.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
final class SearchPathDerivationTest extends TestCase {

  /**
   * Builds a detector whose view config is the given display array.
   *
   * @param array<string, mixed>|null $displays
   *   The view's `display` value, or NULL for a view that does not exist.
   *
   * @return \Drupal\apex_search\Service\Search\SearchEngineDetector
   *   The detector under test.
   */
  private function detector(?array $displays): SearchEngineDetector {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('isNew')->willReturn($displays === NULL);
    $config->method('get')->willReturnCallback(
      static fn(string $key) => $key === 'display' ? $displays : NULL,
    );

    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('get')->willReturn($config);

    return new SearchEngineDetector(
      $this->createMock(ModuleHandlerInterface::class),
      $factory,
    );
  }

  /**
   * The path comes from the view's page display.
   */
  public function testItReadsThePathFromTheView(): void {
    $detector = $this->detector([
      'default' => ['display_options' => []],
      'page_1' => ['display_options' => ['path' => 'search']],
    ]);

    $this->assertSame('search', $detector->searchPath());
  }

  /**
   * A renamed display still works, because the path is what is looked for.
   *
   * Hard-coding `page_1` would pass the test above and fail here, leaving a
   * search box that posts nowhere.
   */
  public function testItFindsAPageDisplayThatIsNotCalledPageOne(): void {
    $detector = $this->detector([
      'default' => ['display_options' => []],
      'site_search' => ['display_options' => ['path' => 'find']],
    ]);

    $this->assertSame('find', $detector->searchPath());
  }

  /**
   * A site owner who moves the view keeps a working search box.
   */
  public function testItFollowsTheViewWhenTheOwnerMovesIt(): void {
    $detector = $this->detector([
      'page_1' => ['display_options' => ['path' => 'library/search']],
    ]);

    $this->assertSame('library/search', $detector->searchPath());
  }

  /**
   * No view means no path, rather than a guess.
   *
   * A hard-coded '/search' would 404 on every site where Search API is absent,
   * as the view is optional config.
   */
  public function testItReturnsNullWhenTheViewIsAbsent(): void {
    $this->assertNull($this->detector(NULL)->searchPath());
  }

  /**
   * A view with no page display yields no path.
   */
  public function testItReturnsNullWhenNoDisplayHasAPath(): void {
    $detector = $this->detector([
      'default' => ['display_options' => []],
      'block_1' => ['display_options' => ['path' => '']],
    ]);

    $this->assertNull($detector->searchPath());
  }

}
