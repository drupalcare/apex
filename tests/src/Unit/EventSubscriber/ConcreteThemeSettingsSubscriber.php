<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\EventSubscriber;

use Drupal\apex\EventSubscriber\ApexThemeSettingsSubscriberBase;

/**
 * Concrete subscriber exposing ApexThemeSettingsSubscriberBase getters.
 *
 * The base is @api; sub-module theme-settings subscribers extend it and use
 * its typed getters. This double lets that getter contract be unit-tested.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ConcreteThemeSettingsSubscriber extends ApexThemeSettingsSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected static function getPriority(): int {
    return 50;
  }

  /**
   * {@inheritdoc}
   */
  protected function buildFormFields(array &$form, string $themeName): void {
    // No fields; this double only exercises the typed getters.
  }

  /**
   * Exposes getBool().
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   The boolean value.
   */
  public function readBool(string $key, string $themeName): bool {
    return $this->getBool($key, $themeName);
  }

  /**
   * Exposes getString().
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name.
   * @param string $default
   *   The default value.
   *
   * @return string
   *   The string value, or the default.
   */
  public function readString(
    string $key,
    string $themeName,
    string $default = '',
  ): string {
    return $this->getString($key, $themeName, $default);
  }

  /**
   * Exposes getInt().
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name.
   * @param int $default
   *   The default value.
   *
   * @return int
   *   The integer value, or the default.
   */
  public function readInt(
    string $key,
    string $themeName,
    int $default = 0,
  ): int {
    return $this->getInt($key, $themeName, $default);
  }

  /**
   * Exposes getFloat().
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name.
   * @param float $default
   *   The default value.
   *
   * @return float
   *   The float value, or the default.
   */
  public function readFloat(
    string $key,
    string $themeName,
    float $default = 0.0,
  ): float {
    return $this->getFloat($key, $themeName, $default);
  }

}
