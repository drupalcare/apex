<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form\Dimension;

use Drupal\Component\Render\MarkupInterface;

/**
 * Builds the canonical APEX px/rem dimension form field.
 *
 * One source of truth for the ".apex-admin-dim" field markup shared by every
 * APEX module that offers a px/rem value + unit control (width, form, overlay
 * search, typography, menu, ...). The builder owns the render-array shape and
 * emits the "data-apex-dim-*" range attributes that the shared
 * "apex/js/admin/apex-admin-dimension.js" behavior reads to toggle the unit
 * color class, live-update min/max/step, and convert the value px<->rem.
 *
 * Callers own two things the builder deliberately does not: (1) the resolved
 * current value + unit (each module reads its own source — theme settings, a
 * config entity, or block configuration), and (2) the numeric bounds, supplied
 * as a DimensionFieldRange built from the module's own constants.
 *
 * Callers do NOT have to pre-clamp: the builder clamps every emitted value into
 * the active unit's bounds, because a number element outside its own #min/#max
 * is invalid to the browser and blocks submission of the entire theme-settings
 * form — unfocusably so when the field sits behind #states. Stored config goes
 * out of range for ordinary reasons (tightened bounds, config import, an
 * earlier bug), so this is a contract, not a nicety.
 *
 * Scope: build() is the canonical single-value field with "{name}_value" +
 * "{name}_unit" keys; buildGroup() is the general shape it delegates to —
 * several value inputs sharing one unit select, which is what the typography
 * fieldsets need (small/large screen sizes stored against a single unit key).
 * The menu block's bare "{name}" key remains a module-specific composition.
 *
 * @package Drupal\apex\Service\Form\Dimension
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface DimensionFieldBuilderInterface {

  /**
   * Builds a px/rem dimension field render array.
   *
   * @param string $name
   *   The field base name; the value and unit inputs are keyed "{name}_value"
   *   and "{name}_unit".
   * @param string|\Drupal\Component\Render\MarkupInterface $label
   *   The field label.
   * @param string|\Drupal\Component\Render\MarkupInterface $description
   *   The field description (help text).
   * @param float|int $value
   *   The resolved current numeric value (the caller reads its own source).
   * @param string $unit
   *   The resolved current unit ('px' or 'rem').
   * @param \Drupal\apex\Service\Form\Dimension\DimensionFieldRange $range
   *   The module-owned per-unit bounds and conversion root.
   * @param array<string, mixed> $valueProperties
   *   Extra render-array properties merged into the value number element, for
   *   module-specific needs such as '#element_validate' callbacks, a custom
   *   '#step', or private '#'-prefixed hints. Overrides the builder defaults.
   * @param array<string, string|int|float> $wrapperAttributes
   *   Extra HTML attributes merged onto the field container, e.g. a
   *   module-scoping "data-apex-{module}-field" hook.
   *
   * @return array<string, mixed>
   *   The dimension field render array.
   */
  public function build(
    string $name,
    string|MarkupInterface $label,
    string|MarkupInterface $description,
    float|int $value,
    string $unit,
    DimensionFieldRange $range,
    array $valueProperties = [],
    array $wrapperAttributes = [],
  ): array;

  /**
   * Builds a dimension field whose values share one unit select.
   *
   * The general shape build() is a single-value case of. A group exists when
   * one stored unit governs several numbers — the typography site-name and
   * page-title settings keep a small-screen and a large-screen size against a
   * single "*_unit" key, so the two inputs must convert and clamp together
   * when the unit changes. Every value carries the same range, because they
   * measure the same thing.
   *
   * A value that is NOT a length (a unitless line height, say) does not belong
   * in the group: it would inherit this field's px/rem bounds and be clamped
   * to them. Render it as its own element beside the group.
   *
   * @param string|\Drupal\Component\Render\MarkupInterface $label
   *   The field label.
   * @param string|\Drupal\Component\Render\MarkupInterface $description
   *   The field description (help text).
   * @param array<string, array{label: string|\Drupal\Component\Render\MarkupInterface, value: float|int, properties?: array<string, mixed>}> $values
   *   The value inputs keyed by form element key, in render order. Each entry
   *   supplies the input label, its resolved current value, and optional
   *   render-array properties that override the builder defaults.
   * @param string $unitName
   *   The form element key for the shared unit select.
   * @param string $unit
   *   The resolved current unit ('px' or 'rem').
   * @param \Drupal\apex\Service\Form\Dimension\DimensionFieldRange $range
   *   The module-owned per-unit bounds and conversion root, applied to every
   *   value in the group.
   * @param array<string, string|int|float> $wrapperAttributes
   *   Extra HTML attributes merged onto the field container.
   *
   * @return array<string, mixed>
   *   The dimension field render array.
   */
  public function buildGroup(
    string|MarkupInterface $label,
    string|MarkupInterface $description,
    array $values,
    string $unitName,
    string $unit,
    DimensionFieldRange $range,
    array $wrapperAttributes = [],
  ): array;

}
