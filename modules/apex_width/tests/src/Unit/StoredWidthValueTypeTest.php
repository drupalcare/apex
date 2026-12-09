<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit;

use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_width\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_width\Service\Width\WidthCalculatorInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * A stored width of any type reaches the dimension builder as a number.
 *
 * A theme without a settings schema stores "1440" as a string, and
 * DimensionFieldBuilderInterface::build() takes float|int, so the settings
 * page threw a TypeError before the subscriber converted the value.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
final class StoredWidthValueTypeTest extends UnitTestCase {

  /**
   * Stored values and the number the builder should receive.
   *
   * @return array<string, array{mixed, mixed, float|int, string}>
   *   Stored value, stored unit, expected value, expected unit.
   */
  public static function providerStored(): array {
    return [
      'numeric string' => ['1440', 'px', 1440, 'px'],
      'decimal string' => ['87.5', 'rem', 87.5, 'rem'],
      'integer' => [1200, 'px', 1200, 'px'],
      'unset' => [NULL, NULL, 999, 'px'],
      'non-numeric' => ['wide', '', 999, 'px'],
    ];
  }

  /**
   * The builder receives a float|int value and a non-empty unit.
   */
  #[DataProvider('providerStored')]
  public function testStoredValueReachesBuilderAsNumber(mixed $storedValue, mixed $storedUnit, float|int $expectedValue, string $expectedUnit): void {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn (string $key): mixed => str_ends_with($key, '_value') ? $storedValue : $storedUnit,
    );

    $builder = $this->createMock(DimensionFieldBuilderInterface::class);
    $builder->expects($this->once())
      ->method('build')
      ->with(
        'width__global',
        $this->anything(),
        $this->anything(),
        $this->identicalTo($expectedValue),
        $expectedUnit,
      )
      ->willReturn([]);

    $subscriber = new ThemeSettingsSubscriber(
      $this->createMock(EntityTypeManagerInterface::class),
      $provider,
      $builder,
      $this->createMock(WidthCalculatorInterface::class),
      $this->createMock(SettingsDefaultDropperInterface::class),
      $this->createMock(SchemaDefaultsResolverInterface::class),
    );

    $method = new \ReflectionMethod($subscriber, 'buildDimensionField');
    $method->invoke($subscriber, 'width__global', 'Width', 'apex_theme', 999, 'px', 'width', 'Description');
  }

}
