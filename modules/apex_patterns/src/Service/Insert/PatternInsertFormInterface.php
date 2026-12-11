<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Insert;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Form\FormStateInterface;

/**
 * The "Insert pattern" button's validate, submit and Ajax callbacks.
 *
 * The button names the service callbacks as
 * "apex_patterns.insert_form:<method>" (core resolves them through
 * CallableResolver), so the form cache stores a string, never the object.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PatternInsertFormInterface {

  /**
   * Where the submit leaves the inserted delta and pattern id.
   *
   * Read by the Ajax callback (the delta, for focus) and by
   * PatternInsertHooks (the pattern id, for the "Added ..." line).
   */
  public const INSERTED_KEY = ['apex_patterns', 'inserted'];

  /**
   * Validates the chosen pattern, the field and the editor's access.
   *
   * @param array<string, mixed> $form
   *   The complete form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validate(array &$form, FormStateInterface $form_state): void;

  /**
   * Builds the pattern into the widget state and rebuilds the form.
   *
   * @param array<string, mixed> $form
   *   The complete form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submit(array &$form, FormStateInterface $form_state): void;

  /**
   * Replaces the widget, then moves focus into the inserted section.
   *
   * Mirrors AjaxRenderer::renderResponse() (the widget, then the status
   * messages), and adds core's FocusFirstCommand: focus goes to the first
   * field of the new paragraph and Drupal's Ajax skips its own refocus of
   * the button. No module JavaScript is needed.
   *
   * @param array<string, mixed> $form
   *   The complete, rebuilt form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The commands.
   */
  public function ajax(array &$form, FormStateInterface $form_state): AjaxResponse;

}
