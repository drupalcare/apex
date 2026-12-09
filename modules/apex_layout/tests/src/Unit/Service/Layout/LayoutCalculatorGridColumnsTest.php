<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Unit\Service\Layout;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_layout\Service\Layout\LayoutCalculator;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the trust boundary on the way to the inline grid style.
 *
 * ClassToGridColumns() turns a layout class into `--apex-grid-dynamic`, which
 * the container partials print inside a `style` attribute. The class comes
 * from theme settings, and a config import bypasses the schema `Choice` list.
 * Twig does not escape `;`, so without a shape check imported config could
 * append CSS declarations. Anything but a generated
 * `apex-grid-<n>[-<n>...]` class yields '', read as "no override".
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(LayoutCalculator::class)]
#[Group('apex_layout')]
final class LayoutCalculatorGridColumnsTest extends UnitTestCase {

  /**
   * Builds a calculator with every dependency stubbed.
   *
   * @return \Drupal\apex_layout\Service\Layout\LayoutCalculator
   *   The calculator under test.
   */
  private function calculator(): LayoutCalculator {
    return new LayoutCalculator(
      $this->createMock(LayoutOptionsProviderInterface::class),
      $this->createMock(ThemeDetectionServiceInterface::class),
      $this->createMock(CacheTagsInvalidatorInterface::class),
      $this->createMock(ThemeSettingsProvider::class),
    );
  }

  /**
   * Every generated layout class maps to the grid template it names.
   *
   * @return array<string, array{0: string, 1: string}>
   *   Test cases: [layout class, expected grid-template-columns].
   */
  public static function generatedClassProvider(): array {
    return [
      'single column needs no override' => ['apex-grid-1', ''],
      'equal columns repeat' => [
        'apex-grid-3',
        'repeat(3,minmax(0,1fr))',
      ],
      'two column ratio' => [
        'apex-grid-2-1',
        'minmax(0,2fr) minmax(0,1fr)',
      ],
      'three column ratio' => [
        'apex-grid-1-2-1',
        'minmax(0,1fr) minmax(0,2fr) minmax(0,1fr)',
      ],
      'four column ratio' => [
        'apex-grid-1-2-2-1',
        'minmax(0,1fr) minmax(0,2fr) minmax(0,2fr) minmax(0,1fr)',
      ],
    ];
  }

  /**
   * A generated class still produces its grid template.
   *
   * @param string $layoutClass
   *   The layout class to convert.
   * @param string $expected
   *   The expected grid-template-columns value.
   */
  #[DataProvider('generatedClassProvider')]
  public function testGeneratedClassesStillConvert(string $layoutClass, string $expected): void {
    $this->assertSame(
      $expected,
      $this->calculator()->classToGridColumns($layoutClass),
    );
  }

  /**
   * Anything that is not a generated class yields nothing.
   *
   * The CSS-injection case is the reason this exists: `apex-grid-1;color:red`
   * used to reach the style attribute verbatim, where the `;` starts a second
   * declaration.
   *
   * @return array<string, array{0: string}>
   *   Test cases: [the untrusted value].
   */
  public static function untrustedValueProvider(): array {
    return [
      'empty string' => [''],
      'wrong prefix' => ['apex-cols-2-1'],
      'prefix only' => ['apex-grid-'],
      'css injection' => ['apex-grid-1;color:red'],
      'css injection after a valid ratio' => ['apex-grid-2-1;position:fixed'],
      'function call' => ['apex-grid-url(https://evil.test/x.png)'],
      'non numeric fraction' => ['apex-grid-a-b'],
      'whitespace' => ['apex-grid-2 -1'],
    ];
  }

  /**
   * An untrusted value never reaches the style attribute.
   *
   * @param string $layoutClass
   *   The value a config import could store.
   */
  #[DataProvider('untrustedValueProvider')]
  public function testUntrustedValuesYieldNoGridTemplate(string $layoutClass): void {
    $this->assertSame(
      '',
      $this->calculator()->classToGridColumns($layoutClass),
    );
  }

}
