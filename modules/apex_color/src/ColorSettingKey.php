<?php

declare(strict_types=1);

namespace Drupal\apex_color;

use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;

/**
 * Composes the `{theme}.settings` key for one region x color attribute.
 *
 * The key shape `color__{region}_{attribute}` is shared by the state writer,
 * the manager, the optimizer and the schema generator. If they diverged, a
 * saved color would validate against nothing and paint nothing while every
 * gate stayed green, so the shape lives here once.
 *
 * Only the second half of the key is this module's. The `color__` prefix
 * comes from the suite-wide convention that `apex_{foo}` owns every
 * `{foo}__*` settings key, whose owner is SettingsKeyPrefix in
 * apex_theme_settings, so the prefix is derived from it.
 *
 * Pinned by ColorSettingKeyTest, which asserts the shape and the prefix
 * source, and fails when any file under `src/` reintroduces a quoted
 * `color__` literal.
 *
 * A static helper rather than a service because ApexColorConfigSchema needs
 * it during `config_schema_info_alter()`, before the container is reliable.
 *
 * @package Drupal\apex_color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorSettingKey {

  /**
   * This module's machine name, used to look up its own prefix.
   */
  private const MODULE = 'apex_color';

  /**
   * Separator between the region name and the attribute key.
   */
  private const ATTR_SEPARATOR = '_';

  /**
   * Returns the settings-key prefix this module owns.
   *
   * @return string
   *   The prefix, including its trailing double underscore.
   */
  public static function prefix(): string {
    $prefix = SettingsKeyPrefix::forModule(self::MODULE);
    if ($prefix === NULL) {
      // Unreachable: forModule() returns NULL only for a non-`apex_` name.
      throw new \LogicException('apex_color owns no settings-key prefix.');
    }
    return $prefix;
  }

  /**
   * Builds the full settings key for one region x attribute.
   *
   * @param string $region
   *   Region machine name, e.g. `header`.
   * @param string $attribute
   *   Color attribute key, e.g. `background`.
   *
   * @return string
   *   Key shape: `color__{region}_{attribute}`.
   */
  public static function build(string $region, string $attribute): string {
    return self::prefix() . $region . self::ATTR_SEPARATOR . $attribute;
  }

}
