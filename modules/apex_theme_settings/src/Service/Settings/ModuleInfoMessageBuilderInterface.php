<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

/**
 * Builds the "this feature is available, enable the module" notice.
 *
 * Shown in a tab whose fields belong to a module the site owner has not
 * enabled; an enabled module adds its own fields through the settings event.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ModuleInfoMessageBuilderInterface {

  /**
   * Adds the notice to a form element, but only when the module is disabled.
   *
   * A no-op when the module is enabled: its own subscriber populates the
   * element.
   *
   * @param array<string, mixed> $element
   *   The form element to add the message to, modified in place.
   * @param string $moduleName
   *   The APEX module machine name, e.g. 'apex_style'.
   * @param string $messageKey
   *   The key to store the message under, unique within $element.
   */
  public function addTo(array &$element, string $moduleName, string $messageKey): void;

}
