<?php

declare(strict_types=1);

namespace Drupal\apex_width\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_width to the APEX Feature Registry.
 *
 * @package Drupal\apex_width\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexWidthFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_width';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Width Settings';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure website width, region fullwidth mode, and padding options.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'width__global_value',
      'width__global_unit',
      'width__per_type_on',
      'width__per_node_on',
      'width__region_padding_block_value',
      'width__region_padding_block_unit',
      'width__region_padding_block_auto_on',
      'width__region_padding_inline_value',
      'width__region_padding_inline_unit',
      'width__region_padding_inline_auto_on',
      'width__container_gap_value',
      'width__container_gap_unit',
      'width__container_gap_auto_on',
      'width__header_fullwidth_on',
      'width__header_padding_inline_off_on',
      'width__header_padding_block_off_on',
      'width__hero_fullwidth_on',
      'width__hero_padding_inline_off_on',
      'width__hero_padding_block_off_on',
      'width__highlight_fullwidth_on',
      'width__highlight_padding_inline_off_on',
      'width__highlight_padding_block_off_on',
      'width__nav_primary_fullwidth_on',
      'width__nav_primary_padding_inline_off_on',
      'width__nav_primary_padding_block_off_on',
      'width__nav_footer_fullwidth_on',
      'width__nav_footer_padding_inline_off_on',
      'width__nav_footer_padding_block_off_on',
      'width__breadcrumb_fullwidth_on',
      'width__breadcrumb_padding_inline_off_on',
      'width__breadcrumb_padding_block_off_on',
      'width__title_fullwidth_on',
      'width__title_padding_inline_off_on',
      'width__title_padding_block_off_on',
      'width__content_above_fullwidth_on',
      'width__content_above_padding_inline_off_on',
      'width__content_above_padding_block_off_on',
      'width__content_padding_inline_off_on',
      'width__content_padding_block_off_on',
      'width__content_below_fullwidth_on',
      'width__content_below_padding_inline_off_on',
      'width__content_below_padding_block_off_on',
      'width__sidebar_first_padding_inline_off_on',
      'width__sidebar_first_padding_block_off_on',
      'width__sidebar_second_padding_inline_off_on',
      'width__sidebar_second_padding_block_off_on',
      'width__top_container_fullwidth_on',
      'width__top_container_padding_inline_off_on',
      'width__top_container_padding_block_off_on',
      'width__top_container_gap_off_on',
      'width__top_first_padding_inline_off_on',
      'width__top_first_padding_block_off_on',
      'width__top_second_padding_inline_off_on',
      'width__top_second_padding_block_off_on',
      'width__top_third_padding_inline_off_on',
      'width__top_third_padding_block_off_on',
      'width__main_container_fullwidth_on',
      'width__main_container_padding_inline_off_on',
      'width__main_container_padding_block_off_on',
      'width__main_container_gap_off_on',
      'width__bottom_container_fullwidth_on',
      'width__bottom_container_padding_inline_off_on',
      'width__bottom_container_padding_block_off_on',
      'width__bottom_container_gap_off_on',
      'width__bottom_first_padding_inline_off_on',
      'width__bottom_first_padding_block_off_on',
      'width__bottom_second_padding_inline_off_on',
      'width__bottom_second_padding_block_off_on',
      'width__bottom_third_padding_inline_off_on',
      'width__bottom_third_padding_block_off_on',
      'width__bottom_fourth_padding_inline_off_on',
      'width__bottom_fourth_padding_block_off_on',
      'width__footer_container_fullwidth_on',
      'width__footer_container_padding_inline_off_on',
      'width__footer_container_padding_block_off_on',
      'width__footer_container_gap_off_on',
      'width__footer_first_padding_inline_off_on',
      'width__footer_first_padding_block_off_on',
      'width__footer_second_padding_inline_off_on',
      'width__footer_second_padding_block_off_on',
      'width__footer_third_padding_inline_off_on',
      'width__footer_third_padding_block_off_on',
      'width__copyright_fullwidth_on',
      'width__copyright_padding_inline_off_on',
      'width__copyright_padding_block_off_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    // No runtime library. Admin dimension behavior is the shared
    // apex/admin-settings > apex-admin-dimension.js, driven by the data-*
    // ranges this module's ThemeSettingsSubscriber emits per field.
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return ['apex_layout'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 75;
  }

}
