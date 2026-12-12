<?php

declare(strict_types=1);

namespace Drupal\apex_form\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;
use Drupal\apex_form\ApexFormDefaults;

/**
 * Declares apex_form to the APEX Feature Registry.
 *
 * @package Drupal\apex_form\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexFormFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Form Styling';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure form element borders, padding, and message styling.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'form__inline_field_types_list',
      'form__elements_auto_on',
      'form__float_label_on',
      'form__border_width_value',
      'form__border_width_unit',
      'form__border_style',
      'form__border_radius_value',
      'form__border_radius_unit',
      'form__padding_inline_value',
      'form__padding_inline_unit',
      'form__padding_block_value',
      'form__padding_block_unit',
      'form__msg_error',
      'form__msg_warning',
      'form__msg_status',
      'form__msg_info',
      'form__msg_design_value',
      'form__msg_dark_on',
      // The filter-box switches, from the one region list.
      ...array_values(ApexFormDefaults::FILTER_REGIONS),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_form/form-elements',
      'apex_form/field-display',
      'apex_form/views-exposed',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 50;
  }

}
