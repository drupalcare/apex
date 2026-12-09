<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form\Color;

use Drupal\Component\Render\MarkupInterface;

/**
 * Builds the canonical APEX color form field.
 *
 * The single source of the color-field render array shared by every APEX
 * color control (theme settings, block configuration, region color grid,
 * scheme editor).
 *
 * It owns:
 * - the `textfield` element and its `#size`;
 * - the browser `pattern` attribute;
 * - the `apex-color-input` class the shared color-picker JS binds to;
 * - the `apex-color-field__wrapper` wrapper and its `apex-color-picker`
 *   selector hook;
 * - the `#element_validate` server-side guard;
 * - `#maxlength`, derived from config schema and never typed: a form stricter
 *   than its schema blocks every later save once a longer legal value arrives
 *   by import (see `SchemaBoundResolverInterface`).
 *
 * Callers own the resolved current value (each module reads its own source)
 * and the schema coordinates naming where the bound is declared.
 *
 * @package Drupal\apex\Service\Form\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorFieldBuilderInterface {

  /**
   * Builds a color field render array.
   *
   * @param string|\Drupal\Component\Render\MarkupInterface $label
   *   The field label.
   * @param string|null $value
   *   The resolved current value, or NULL. An empty field means "inherit the
   *   region color"; NULL and '' are the same and neither is replaced with a
   *   default (unset must mean omit, or the theme's default is unreachable).
   * @param string $schemaType
   *   The config schema type declaring this key's bound, e.g.
   *   'apex_table.settings'. Pass '' to skip the derivation where no schema
   *   declares the key.
   * @param string $schemaKey
   *   The setting key inside that schema type.
   * @param array<string, mixed> $properties
   *   Extra render-array properties merged into the element -- '#description',
   *   '#states', '#weight', '#parents', '#title_display'. Caller properties
   *   override the builder's, matching the dimension builder's contract.
   * @param array<string, mixed> $attributes
   *   Extra HTML attributes for the input, e.g. a 'data-module' hook. Classes
   *   are merged with the builder's rather than replacing them.
   * @param array<string, mixed> $wrapperAttributes
   *   Extra attributes for the field wrapper. Classes are merged, so a caller
   *   may add a variant such as 'apex-color-field__wrapper--menu'.
   *
   * @return array<string, mixed>
   *   The color field render array.
   */
  public function build(
    string|MarkupInterface $label,
    ?string $value,
    string $schemaType = '',
    string $schemaKey = '',
    array $properties = [],
    array $attributes = [],
    array $wrapperAttributes = [],
  ): array;

}
