<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\Css\RegionVariableCssRendererInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_color\Service\Color\ColorOptimizerInterface;
use Drupal\apex_color\Service\Color\RegionColorCssService;
use Drupal\Core\Asset\LibraryDiscoveryCollector;
use Drupal\Core\State\StateInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * Empty color settings render once, not on every request.
 *
 * Also pins that delete() clears the stamp even when no file exists.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_color')]
final class RegionColorEmptyMemoTest extends UnitTestCase {

  /**
   * Builds the service over an array-backed state.
   *
   * @param array<string, mixed> $store
   *   The backing state values.
   * @param int $renderCalls
   *   Counts renderer render() calls.
   * @param array<string, array<string, string>> $colors
   *   What the optimizer returns.
   */
  private function service(array &$store, int &$renderCalls, array $colors): RegionColorCssService {
    $state = $this->createMock(StateInterface::class);
    $state->method('get')->willReturnCallback(static function (string $k) use (&$store) {
      return $store[$k] ?? NULL;
    });
    $state->method('set')->willReturnCallback(static function (string $k, $v) use (&$store): void {
      $store[$k] = $v;
    });
    $state->method('delete')->willReturnCallback(static function (string $k) use (&$store): void {
      unset($store[$k]);
    });
    $renderer = $this->createMock(RegionVariableCssRendererInterface::class);
    $renderer->method('outputFingerprint')->willReturn('fp1');
    $renderer->method('render')->willReturnCallback(static function () use (&$renderCalls): string {
      $renderCalls++;
      return '';
    });
    $detection = $this->createMock(ThemeDetectionServiceInterface::class);
    $detection->method('isApexBasedTheme')->willReturn(TRUE);
    $optimizer = $this->createMock(ColorOptimizerInterface::class);
    $optimizer->method('collectColors')->willReturn($colors);
    // No file on disk.
    $files = $this->createMock(ApexCssFileManagerInterface::class);
    $files->method('getUri')->willReturn(NULL);
    return new RegionColorCssService(
      $detection,
      $this->createMock(LoggerInterface::class),
      $optimizer,
      $renderer,
      $this->createMock(LibraryDiscoveryCollector::class),
      $files,
      $this->createMock(RegionsProviderInterface::class),
      $state,
    );
  }

  /**
   * The second regenerate with identical empty inputs skips the render.
   */
  public function testEmptyResultIsRenderedOnce(): void {
    $store = [];
    $calls = 0;
    $service = $this->service($store, $calls, []);
    self::assertFalse($service->regenerate(TRUE, 'apex_theme'));
    self::assertFalse($service->regenerate(TRUE, 'apex_theme'));
    self::assertSame(1, $calls);
  }

  /**
   * Changed inputs are not shadowed by the memo.
   */
  public function testChangedInputsRenderAgain(): void {
    $store = [];
    $calls = 0;
    $this->service($store, $calls, [])->regenerate(TRUE, 'apex_theme');
    $this->service($store, $calls, ['header' => ['text' => '#123456']])->regenerate(TRUE, 'apex_theme');
    self::assertSame(2, $calls);
  }

  /**
   * Deleting removes the stamp and the memo although no file exists.
   */
  public function testDeleteClearsStateWithoutAFile(): void {
    $store = [
      RegionColorCssService::STAMP_KEY => 'fp1',
      'apex_color.region_colors_empty' => 'x',
    ];
    $calls = 0;
    $this->service($store, $calls, [])->delete();
    self::assertSame([], $store);
  }

}
