<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge\Service\MenuBadge;

use Drupal\Core\Form\FormStateInterface;

/**
 * Interface for building badge fields on menu link content forms.
 *
 * Encapsulates the form element construction for badge settings
 * (type, expiration, style, colors) added to menu link edit forms.
 *
 * @package Drupal\apex_menu_badge\Service\MenuBadge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MenuBadgeFormBuilderInterface {

  /**
   * Builds badge settings fields on a menu link content form.
   *
   * Adds a "Badge Settings" details element containing badge type selection,
   * expiration controls, style options, and color pickers. Also inserts the
   * badge submit handler before the entity save handler.
   *
   * @param array<string, mixed> &$form
   *   The form array to modify.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state. The form object must return a
   *   MenuLinkContent entity from getEntity().
   * @param string $form_id
   *   The form ID, used for #states selector targeting.
   */
  public function buildBadgeFields(array &$form, FormStateInterface $form_state, string $form_id): void;

}
