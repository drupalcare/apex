<?php

declare(strict_types=1);

namespace Drupal\apex_color_editor\EventSubscriber;

use Drupal\apex_color_editor\ApexColorEditorDefaults;
use Drupal\apex\EventSubscriber\ApexThemeSettingsSubscriberBase;
use Drupal\apex\Form\ApexFormLocation;

/**
 * Subscribes to theme settings form events for apex_color_editor.
 *
 * Adds the Live Color Editor toggle to the theme settings form.
 *
 * @package Drupal\apex_color_editor\EventSubscriber
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsSubscriber extends ApexThemeSettingsSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected static function getPriority(): int {
    return 50;
  }

  /**
   * {@inheritdoc}
   */
  protected function buildFormFields(array &$form, string $themeName): void {
    $location = ApexFormLocation::GLOBAL_LIVE_COLORS;
    if (!$location->exists($form)) {
      return;
    }

    $location->addField($form, ApexColorEditorDefaults::TOGGLE, [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Live Region Color Editor'),
      '#description' => $this->t('Shows a floating color palette button on frontend pages for administrators. Click it to open a slide-in panel where you can edit region colors with live preview. Changes are applied instantly and saved to theme settings.'),
      '#default_value' => $this->themeSettingsProvider()->getSetting(
        ApexColorEditorDefaults::TOGGLE,
        $themeName,
      ) ?? ApexColorEditorDefaults::TOGGLE_DEFAULT,
      '#weight' => -100,
      '#attributes' => ['data-module' => 'apex_color_editor'],
    ]);
  }

}
