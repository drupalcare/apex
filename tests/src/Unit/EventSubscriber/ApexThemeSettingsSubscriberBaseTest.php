<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\EventSubscriber;

use Drupal\apex\EventSubscriber\ApexThemeSettingsSubscriberBase;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the @api typed-getter contract of the theme-settings subscriber base.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexThemeSettingsSubscriberBase::class)]
#[Group('apex')]
final class ApexThemeSettingsSubscriberBaseTest extends UnitTestCase {

  /**
   * Builds a subscriber over the given stored settings.
   *
   * @param array<string, mixed> $settings
   *   Stored values keyed by setting key.
   *
   * @return \Drupal\Tests\apex\Unit\EventSubscriber\ConcreteThemeSettingsSubscriber
   *   The subscriber under test.
   */
  private function subscriber(
    array $settings,
  ): ConcreteThemeSettingsSubscriber {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn(string $key): mixed => $settings[$key] ?? NULL,
    );

    $subscriber = new ConcreteThemeSettingsSubscriber();
    $subscriber->setThemeSettingsProvider($provider);
    return $subscriber;
  }

  /**
   * The typed getters read and cast the stored value for the given theme.
   */
  public function testTypedGetters(): void {
    $sub = $this->subscriber([
      'flag' => 1,
      'name' => 'apex',
      'count' => '5',
      'ratio' => '0.25',
    ]);

    $this->assertTrue($sub->readBool('flag', 'apex_theme'));
    $this->assertSame('apex', $sub->readString('name', 'apex_theme'));
    $this->assertSame(5, $sub->readInt('count', 'apex_theme'));
    $this->assertSame(0.25, $sub->readFloat('ratio', 'apex_theme'));
  }

  /**
   * Missing, empty, and array values return the caller's default.
   */
  public function testGetterDefaults(): void {
    $sub = $this->subscriber(['empty' => '']);

    $this->assertFalse($sub->readBool('absent', 'apex_theme'));
    $this->assertSame('d', $sub->readString('empty', 'apex_theme', 'd'));
    $this->assertSame(9, $sub->readInt('absent', 'apex_theme', 9));
    $this->assertSame(1.5, $sub->readFloat('absent', 'apex_theme', 1.5));
  }

}
