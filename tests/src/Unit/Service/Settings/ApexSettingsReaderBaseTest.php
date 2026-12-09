<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Settings;

use Drupal\apex\Service\Settings\ApexSettingsReaderBase;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the @api getter contract of the settings reader base class.
 *
 * Sub-module readers extend ApexSettingsReaderBase; these tests lock the
 * casting, empty/array-default, and per-request-caching behavior so it
 * cannot change without a failing build.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexSettingsReaderBase::class)]
#[Group('apex')]
final class ApexSettingsReaderBaseTest extends UnitTestCase {

  /**
   * Builds a reader over the given stored settings.
   *
   * @param array<string, mixed> $settings
   *   Stored values keyed by setting key.
   *
   * @return \Drupal\Tests\apex\Unit\Service\Settings\ConcreteSettingsReader
   *   The reader under test.
   */
  private function reader(array $settings): ConcreteSettingsReader {
    $themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn(string $key): mixed => $settings[$key] ?? NULL,
    );

    $reader = new ConcreteSettingsReader($themeDetection);
    $reader->setThemeSettingsProvider($provider);
    return $reader;
  }

  /**
   * GetBool() casts truthy/falsy values and defaults missing keys to FALSE.
   */
  public function testBoolCasting(): void {
    $reader = $this->reader(['on' => 1, 'off' => 0]);

    $this->assertTrue($reader->readBool('on'));
    $this->assertFalse($reader->readBool('off'));
    $this->assertFalse($reader->readBool('absent'));
  }

  /**
   * GetString() returns the default for empty, missing, or array values.
   */
  public function testStringDefaults(): void {
    $reader = $this->reader(['name' => 'apex', 'empty' => '']);

    $this->assertSame('apex', $reader->readString('name'));
    $this->assertSame('fallback', $reader->readString('empty', 'fallback'));
    $this->assertSame('fallback', $reader->readString('absent', 'fallback'));
    $this->assertSame('', $reader->readString('absent'));
  }

  /**
   * GetInt() casts numeric strings and defaults empty/missing values.
   */
  public function testIntDefaults(): void {
    $reader = $this->reader(['n' => '42', 'empty' => '']);

    $this->assertSame(42, $reader->readInt('n'));
    $this->assertSame(7, $reader->readInt('empty', 7));
    $this->assertSame(7, $reader->readInt('absent', 7));
  }

  /**
   * GetFloat() casts numeric strings and defaults missing values.
   */
  public function testFloatDefaults(): void {
    $reader = $this->reader(['f' => '1.5']);

    $this->assertSame(1.5, $reader->readFloat('f'));
    $this->assertSame(0.5, $reader->readFloat('absent', 0.5));
  }

  /**
   * Array values are never scalar settings; getters return the default.
   */
  public function testArrayValueFallsBackToDefault(): void {
    $reader = $this->reader(['arr' => ['x']]);

    $this->assertSame('d', $reader->readString('arr', 'd'));
    $this->assertSame(9, $reader->readInt('arr', 9));
  }

  /**
   * The raw value is cached per key: the provider is queried once per key.
   */
  public function testRawValueCachedPerKey(): void {
    $themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->expects($this->once())
      ->method('getSetting')
      ->with('k')
      ->willReturn('1');

    $reader = new ConcreteSettingsReader($themeDetection);
    $reader->setThemeSettingsProvider($provider);

    // Three getters, same key — provider queried exactly once.
    $reader->readString('k');
    $reader->readBool('k');
    $reader->readInt('k');
  }

}
