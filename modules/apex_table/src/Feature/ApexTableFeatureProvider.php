<?php

declare(strict_types=1);

namespace Drupal\apex_table\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_table to the APEX Feature Registry.
 *
 * @package Drupal\apex_table\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexTableFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_table';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Table Styles';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configurable table appearance with global settings and optional overrides for system and content tables.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      // Global settings.
      'table__style_value',
      'table__padding_value',
      'table__bg_odd',
      'table__bg_even',
      'table__bg_hover',
      'table__header_bg',
      'table__responsive_on',
      // System override.
      'table__system_override_on',
      'table__system_style_value',
      'table__system_padding_value',
      'table__system_bg_odd',
      'table__system_bg_even',
      'table__system_bg_hover',
      'table__system_header_bg',
      'table__system_responsive_on',
      // Content override.
      'table__content_override_on',
      'table__content_style_value',
      'table__content_padding_value',
      'table__content_bg_odd',
      'table__content_bg_even',
      'table__content_bg_hover',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_table/global',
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
    return 55;
  }

}
