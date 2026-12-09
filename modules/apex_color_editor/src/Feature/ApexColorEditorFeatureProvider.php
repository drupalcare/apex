<?php

declare(strict_types=1);

namespace Drupal\apex_color_editor\Feature;

use Drupal\apex_color_editor\ApexColorEditorDefaults;
use Drupal\apex\Service\Feature\ApexFeatureProviderBase;

/**
 * Declares apex_color_editor to the APEX Feature Registry.
 *
 * @package Drupal\apex_color_editor\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexColorEditorFeatureProvider extends ApexFeatureProviderBase {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_color_editor';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Live Color Editor';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Provides a floating color editor on frontend pages for administrators.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      ApexColorEditorDefaults::TOGGLE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_color_editor/live-editor',
    ];
  }

}
