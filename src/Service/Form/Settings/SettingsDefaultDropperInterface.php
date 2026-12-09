<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form\Settings;

use Drupal\Core\Form\FormStateInterface;

/**
 * Keeps a module's own constants out of THEME.settings on an unchanged save.
 *
 * An APEX settings field renders `'#default_value' => stored ?? CONSTANT` so
 * the form shows what the site renders, and core's
 * `ThemeSettingsForm::submitForm()` saves every value it rendered, so one
 * save of an untouched tab would persist that module's constants.
 *
 * The form must show the default but not persist it: persisting gives the
 * fact a second owner in the render path and, where the setting feeds a CSS
 * custom property the theme declares in `@layer apex.tokens`, makes the
 * theme's declaration unreachable.
 *
 * An empty field is the only way an owner can say "use the theme default", so
 * it is dropped rather than stored as `''`.
 *
 * Clearing matters as much as not writing: unsetting the submitted value
 * alone leaves behind whatever an earlier save stored.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SettingsDefaultDropperInterface {

  /**
   * Drops every submitted value that is merely the module's own default.
   *
   * Call this from a submit handler registered with `array_unshift()` on
   * `$form['#submit']`, so it runs BEFORE core's save. Appending it would
   * silently change nothing.
   *
   * A key the form did not render is left alone — the caller's map may be
   * wider than the fields on screen (conditional tabs, a disabled feature),
   * and clearing a key the administrator was never shown would delete their
   * stored choice.
   *
   * A `list<string|int>` default (a checkboxes field) matches a submitted
   * list holding the same items in any order, compared as strings; an empty
   * submission matches `[]`.
   * Normalize a checkboxes value with core's
   * `Checkboxes::getCheckedCheckboxes()` before calling this: the dropper
   * compares lists and has no checkbox semantics of its own.
   *
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state, read before core's submit handler runs.
   * @param array<string, string|int|float|bool|list<string|int>|null> $defaults
   *   Config key => the module's canonical default for it. Pass the module's
   *   own defaults constant so this adds no further copy of the values.
   */
  public function drop(FormStateInterface $formState, array $defaults): void;

}
