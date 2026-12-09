<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Settings;

use Drupal\apex\Service\Settings\ApexSettingsReaderBase;

/**
 * Concrete reader exposing ApexSettingsReaderBase's protected getters.
 *
 * The base is @api; sub-module settings readers extend it and rely on the
 * getter contract (type casting, empty/array defaults, per-request caching).
 * This double lets that contract be exercised in a unit test.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ConcreteSettingsReader extends ApexSettingsReaderBase {

  /**
   * Exposes getBool().
   *
   * @param string $key
   *   The setting key.
   *
   * @return bool
   *   The boolean value.
   */
  public function readBool(string $key): bool {
    return $this->getBool($key);
  }

  /**
   * Exposes getString().
   *
   * @param string $key
   *   The setting key.
   * @param string $default
   *   The default value.
   *
   * @return string
   *   The string value, or the default.
   */
  public function readString(string $key, string $default = ''): string {
    return $this->getString($key, $default);
  }

  /**
   * Exposes getInt().
   *
   * @param string $key
   *   The setting key.
   * @param int $default
   *   The default value.
   *
   * @return int
   *   The integer value, or the default.
   */
  public function readInt(string $key, int $default = 0): int {
    return $this->getInt($key, $default);
  }

  /**
   * Exposes getFloat().
   *
   * @param string $key
   *   The setting key.
   * @param float $default
   *   The default value.
   *
   * @return float
   *   The float value, or the default.
   */
  public function readFloat(string $key, float $default = 0.0): float {
    return $this->getFloat($key, $default);
  }

}
