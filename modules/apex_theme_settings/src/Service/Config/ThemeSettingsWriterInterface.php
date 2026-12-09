<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Config;

/**
 * Writes APEX theme settings from outside a form.
 *
 * Other writers of `<theme>.settings` are `RegionColorStateWriter` (dynamic
 * `color__*` keys) and `ThemeSettingsResetService` (a reset, not a set). This
 * gives Drush commands, migrations, recipes and AI tools a validated way to
 * set any other APEX setting.
 *
 * Callers may hold untrusted input (a JSON body, a model suggestion), so each
 * key is checked twice, using existing owners:
 *
 * 1. Does an installed module own it? `ApexFeatureRegistry::
 *    getSettingsOwnership()`; an unclaimed key is what
 *    `SettingsOwnershipValidator` would later delete as an orphan.
 * 2. Is the value the right shape? The config schema, read through the typed
 *    config definition `SchemaDefaultsResolver` uses.
 *
 * Not access control: this checks that a setting exists and a value fits, not
 * who is calling. Every caller must gate it (route permission, Drush shell
 * access, a restricted tool surface). The reachable keys are only those an
 * installed feature provider claims on `<theme>.settings`; apex_injector
 * claims four toggles, and the CSS/JS bodies behind `administer apex code
 * injection` are not in theme settings. So this cannot introduce injected
 * code, but it can switch on delivery of code a site already stores.
 *
 * It reports what happened to each key instead of skipping silently (as
 * `RegionColorStateWriter::writeState()` does), so callers need not read the
 * values back to learn what landed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ThemeSettingsWriterInterface {

  /**
   * Writes settings, and says exactly what happened to each one.
   *
   * @param array<string, mixed> $values
   *   Setting key => value. Keys are the flat `prefix__name` form used
   *   throughout APEX; nothing nested.
   * @param string $themeName
   *   The theme whose settings to write, e.g. 'apex_theme'.
   *
   * @return array{applied: array<string, mixed>, rejected: array<string, string>}
   *   `applied` holds the keys written and the values they now hold.
   *   `rejected` holds every other requested key mapped to a sentence saying
   *   why, safe to show a site owner. A key appears in exactly one of them.
   */
  public function write(array $values, string $themeName): array;

  /**
   * Describes a setting: who owns it, its type, default and allowed values.
   *
   * @param string $key
   *   The setting key.
   *
   * @return array{key: string, module: string, type: string, default: mixed, choices: list<string>}|null
   *   The description, or NULL when no installed module owns the key.
   */
  public function describe(string $key): ?array;

}
