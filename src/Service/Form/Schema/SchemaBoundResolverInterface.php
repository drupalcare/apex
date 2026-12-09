<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form\Schema;

/**
 * Reads a setting's declared bounds from config schema, for form builders.
 *
 * A form declares `#maxlength` while the schema declares no `Length`. Drupal
 * enforces `#maxlength` server-side (`FormValidator.php:339`), so a longer
 * value that is legal per schema (arriving by `drush cset` or config import)
 * comes back as `#default_value` and every later save of the form fails on a
 * field the administrator never touched.
 *
 * A clamp, not only a constraint: adding `Length` to the schema does not stop
 * the bad value arriving (`Config::save()` at `Config.php:201-219` casts and
 * never validates constraints; `ConfigImporter::validate()` (`:594`) never
 * reaches typed config; the only production typed-config `->validate()`
 * callers are `ConfigFormBase.php:210`, which needs a `#config_target` that
 * `ThemeSettingsForm` does not declare, and recipes' `ConfigActionManager`).
 * The constraint is the declaration (one owner; the test-time schema checker
 * catches bad values); the clamp is the enforcement that stops the lockout.
 * A drift test keeps the two equal.
 *
 * The string/color counterpart of `DimensionFieldRange` for numbers.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemaBoundResolverInterface {

  /**
   * The maximum length the schema declares for a setting.
   *
   * Keyed on the schema TYPE name rather than a config object name, because a
   * form builder runs before any config object need exist — layout plugin
   * settings, for instance, live under the type `apex_layout_builder.section`
   * and are reached by several `layout_plugin.settings.*` definitions.
   *
   * @param string $schemaType
   *   The schema type, e.g. 'apex_layout_builder.section'.
   * @param string $key
   *   The setting key inside that type's mapping.
   *
   * @return int|null
   *   The declared `Length` max, or NULL when the schema declares none
   *   ("no bound known"; never substitute a number).
   */
  public function maxLength(string $schemaType, string $key): ?int;

  /**
   * Applies a schema-declared length bound to a textfield element.
   *
   * Sets `#maxlength` from the schema and truncates `#default_value` to match,
   * so the form always opens on a value it is able to save.
   *
   * @param array<string, mixed> $element
   *   The form element.
   * @param string $schemaType
   *   The schema type name.
   * @param string $key
   *   The setting key.
   *
   * @return array<string, mixed>
   *   The element, unchanged when the schema declares no bound.
   */
  public function applyStringBound(
    array $element,
    string $schemaType,
    string $key,
  ): array;

  /**
   * The numeric bounds the schema declares for a setting.
   *
   * @param string $schemaType
   *   The schema type name.
   * @param string $key
   *   The setting key inside that type's mapping.
   *
   * @return array{min: int|null, max: int|null}
   *   Either bound may be NULL, meaning the schema declares none.
   */
  public function range(string $schemaType, string $key): array;

  /**
   * Applies a schema-declared numeric bound to a number element.
   *
   * Sets `#min` / `#max` from the schema and clamps `#default_value` into
   * range, so the form always opens on a value it is able to save.
   *
   * @param array<string, mixed> $element
   *   The form element.
   * @param string $schemaType
   *   The schema type name.
   * @param string $key
   *   The setting key.
   *
   * @return array<string, mixed>
   *   The element, unchanged where the schema declares no bound.
   */
  public function applyNumericBound(
    array $element,
    string $schemaType,
    string $key,
  ): array;

}
