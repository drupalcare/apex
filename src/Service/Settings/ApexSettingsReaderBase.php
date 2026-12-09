<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Settings;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Traits\ThemeSettingsProviderTrait;

/**
 * Abstract base class for typed theme settings readers.
 *
 * Provides typed getter helpers that resolve the active theme name via
 * ThemeDetectionServiceInterface. Sub-modules extend this class and expose
 * domain-specific public methods that delegate to the protected helpers.
 * Values are cached per key for the request.
 *
 * Each sub-module should define a companion interface for its reader.
 *
 * @api This class is part of the APEX public API.
 *
 * Usage:
 * @code
 * final class LayoutSettingsReader extends ApexSettingsReaderBase
 *   implements LayoutSettingsReaderInterface {
 *
 *   public function getMainTwoCol(): string {
 *     return $this->getString('layout__main_2col', '66-33');
 *   }
 *
 *   public function isCollapseEnabled(): bool {
 *     return $this->getBool('layout__collapse_on');
 *   }
 * }
 * @endcode
 *
 * @package Drupal\apex\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
abstract class ApexSettingsReaderBase {

  use ThemeSettingsProviderTrait;

  /**
   * Per-request cache of raw setting values keyed by setting name.
   *
   * Distinguishes "not yet fetched" from "fetched but NULL".
   *
   * @var array<string, mixed>
   */
  private array $cache = [];

  /**
   * Constructs the settings reader.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service for resolving the active theme name.
   */
  public function __construct(
    protected readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * Reads the raw value for a setting key, with per-request caching.
   *
   * @param string $key
   *   The setting key.
   *
   * @return mixed
   *   The raw setting value, or NULL if not set.
   */
  private function getRaw(string $key): mixed {
    if (!array_key_exists($key, $this->cache)) {
      $this->cache[$key] = $this->themeSettingsProvider()->getSetting(
        $key,
        $this->themeDetection->getActiveThemeName(),
      );
    }
    return $this->cache[$key];
  }

  /**
   * Reads a boolean theme setting.
   *
   * @param string $key
   *   The setting key.
   *
   * @return bool
   *   The setting value cast to boolean.
   */
  protected function getBool(string $key): bool {
    return (bool) $this->getRaw($key);
  }

  /**
   * Reads a string theme setting with a default fallback.
   *
   * @param string $key
   *   The setting key.
   * @param string $default
   *   The default value if the setting is empty or NULL.
   *
   * @return string
   *   The setting value cast to string, or the default.
   */
  protected function getString(string $key, string $default = ''): string {
    $value = $this->getRaw($key);
    if ($value === NULL || $value === '' || is_array($value)) {
      return $default;
    }
    return (string) $value;
  }

  /**
   * Reads an integer theme setting with a default fallback.
   *
   * @param string $key
   *   The setting key.
   * @param int $default
   *   The default value if the setting is empty or NULL.
   *
   * @return int
   *   The setting value cast to integer, or the default.
   */
  protected function getInt(string $key, int $default = 0): int {
    $value = $this->getRaw($key);
    if ($value === NULL || $value === '' || is_array($value)) {
      return $default;
    }
    return (int) $value;
  }

  /**
   * Reads a float theme setting with a default fallback.
   *
   * @param string $key
   *   The setting key.
   * @param float $default
   *   The default value if the setting is empty or NULL.
   *
   * @return float
   *   The setting value cast to float, or the default.
   */
  protected function getFloat(string $key, float $default = 0.0): float {
    $value = $this->getRaw($key);
    if ($value === NULL || $value === '' || is_array($value)) {
      return $default;
    }
    return (float) $value;
  }

}
