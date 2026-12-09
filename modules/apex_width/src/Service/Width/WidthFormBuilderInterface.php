<?php

declare(strict_types=1);

namespace Drupal\apex_width\Service\Width;

use Drupal\Core\Form\FormStateInterface;

/**
 * Interface for Width Form Builder service.
 *
 * Builds the per-node width override fields on node edit forms.
 *
 * @package Drupal\apex_width\Service\Width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface WidthFormBuilderInterface {

  /**
   * Builds width override fields on a node form.
   *
   * Adds a "Node Width" details group to the advanced sidebar of node forms,
   * allowing editors to override the site/bundle width for an individual node.
   * Only builds fields when the default theme is APEX-based and per-node
   * widths are enabled in theme settings.
   *
   * @param array<string, mixed> &$form
   *   The node form render array. Modified by reference to add width fields.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state, used to retrieve the node entity.
   *
   * @return void
   *   This method returns nothing; it modifies the form array by reference.
   */
  public function buildWidthFields(array &$form, FormStateInterface $form_state): void;

  /**
   * Whether the per-node width feature is available on this site.
   *
   * TRUE only when the default (front-end) theme is APEX-based and
   * `width__per_node_on` is set. The active theme is not consulted because
   * node forms render in the admin theme.
   *
   * This is the authorization gate, not a display convenience: without it
   * any user who can edit a node could POST the `apex_node_width` key while
   * the feature is off and create an entity, which would also lock the
   * site owner's toggle.
   *
   * @return bool
   *   TRUE when per-node width overrides may be read or written.
   */
  public function isPerNodeWidthEnabled(): bool;

}
