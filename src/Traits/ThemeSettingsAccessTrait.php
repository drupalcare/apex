<?php

declare(strict_types=1);

namespace Drupal\apex\Traits;

/**
 * Provides typed helpers for reading theme settings.
 *
 * Use in EventSubscribers, Hook classes and services that read theme
 * settings with type casting.
 *
 * Only NULL triggers the default; an empty string also does for
 * string/int/float (treated as "not configured").
 *
 * A default comes from, in order: the stored value, the key's
 * `default_value` in the merged apex_theme.settings schema, then the
 * $default the call site passes. The schema step makes a module's declared
 * default reachable without the theme shipping a copy, and keeps a key absent
 * from config from falling through to a call-site default (43 read sites pass
 * none). ApexConfigSchemaInfo merges a module's schema fragment only when
 * that module is installed, so a default arrives with its feature.
 *
 * @package Drupal\apex\Traits
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ThemeSettingsAccessTrait {

  use ThemeSettingsProviderTrait;
  use SchemaDefaultsTrait;

  /**
   * Reads a boolean theme setting.
   *
   * @param string $key
   *   The setting key (e.g. 'animation__page_load_on').
   * @param string $themeName
   *   The theme machine name.
   * @param bool $default
   *   The default value if the setting is NULL.
   *
   * @return bool
   *   The setting value cast to boolean, or the default.
   */
  protected function getBoolSetting(string $key, string $themeName, bool $default = FALSE): bool {
    $value = $this->themeSettingsProvider()->getSetting($key, $themeName);
    if ($value === NULL) {
      [$declared, $schemaValue] = $this->declaredDefault($key);
      return $declared ? (bool) $schemaValue : $default;
    }
    return (bool) $value;
  }

  /**
   * Reads a string theme setting.
   *
   * Returns the default when the stored value is NULL or empty string.
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name.
   * @param string|null $default
   *   The default value. NULL means "return NULL if not set".
   *
   * @return string|null
   *   The setting value cast to string, or the default.
   */
  protected function getStringSetting(string $key, string $themeName, ?string $default = NULL): ?string {
    $value = $this->themeSettingsProvider()->getSetting($key, $themeName);
    if ($value === NULL || $value === '' || is_array($value)) {
      [$declared, $schemaValue] = $this->declaredDefault($key);
      if ($declared && $schemaValue !== NULL && !is_array($schemaValue)) {
        return (string) $schemaValue;
      }
      return $default;
    }
    return (string) $value;
  }

  /**
   * Reads an integer theme setting.
   *
   * Returns the default when the stored value is NULL or empty string.
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name.
   * @param int|null $default
   *   The default value. NULL means "return NULL if not set".
   *
   * @return int|null
   *   The setting value cast to integer, or the default.
   */
  protected function getIntSetting(string $key, string $themeName, ?int $default = NULL): ?int {
    $value = $this->themeSettingsProvider()->getSetting($key, $themeName);
    if ($value === NULL || $value === '' || is_array($value)) {
      [$declared, $schemaValue] = $this->declaredDefault($key);
      if ($declared && $schemaValue !== NULL && !is_array($schemaValue)) {
        return (int) $schemaValue;
      }
      return $default;
    }
    return (int) $value;
  }

  /**
   * Reads a float theme setting.
   *
   * Returns the default when the stored value is NULL or empty string.
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name.
   * @param float|null $default
   *   The default value. NULL means "return NULL if not set".
   *
   * @return float|null
   *   The setting value cast to float, or the default.
   */
  protected function getFloatSetting(string $key, string $themeName, ?float $default = NULL): ?float {
    $value = $this->themeSettingsProvider()->getSetting($key, $themeName);
    if ($value === NULL || $value === '' || is_array($value)) {
      [$declared, $schemaValue] = $this->declaredDefault($key);
      if ($declared && $schemaValue !== NULL && !is_array($schemaValue)) {
        return (float) $schemaValue;
      }
      return $default;
    }
    return (float) $value;
  }

  /**
   * The default the merged schema declares for a key, if it declares one.
   *
   * Returns a pair rather than a bare value because "declares NULL" and
   * "declares nothing" are different answers, and a falsy declared default
   * (FALSE, 0, '') must still beat the call site's own value.
   *
   * @param string $key
   *   The setting key.
   *
   * @return array{0: bool, 1: mixed}
   *   Whether a default is declared, and the declared value.
   */
  private function declaredDefault(string $key): array {
    $resolver = $this->schemaDefaults();

    if ($resolver === NULL || !$resolver->hasDefault($key)) {
      return [FALSE, NULL];
    }

    return [TRUE, $resolver->getDefault($key)];
  }

}
