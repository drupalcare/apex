<?php

declare(strict_types=1);

namespace Drupal\apex\Event;

/**
 * Defines events for APEX theme settings.
 *
 * Event subscribers can listen to these events to extend the theme
 * settings form without relying on hook execution order.
 *
 * @package Drupal\apex\Event
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexThemeSettingsEvents {

  /**
   * Dispatched after the base theme settings form structure is built.
   *
   * This event allows sub-modules to add their sections to the theme
   * settings form in a controlled, priority-based order.
   *
   * Subscribers receive a ThemeSettingsFormEvent with:
   * - The form array (with apex_settings structure already created)
   * - The form state
   * - The theme name being configured
   *
   * @Event
   *
   * @var string
   */
  public const FORM_ALTER = 'apex_theme_settings.form_alter';

}
