<?php

declare(strict_types=1);

namespace Drupal\apex_style\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_style to the APEX Feature Registry.
 *
 * @package Drupal\apex_style\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexStyleFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_style';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Styling & Design';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Add custom CSS classes and configure border settings.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'style__apex_page_classes',
      'style__breadcrumb_before_title_on',
      'style__breadcrumb_classes',
      'style__content_above_classes',
      'style__content_align',
      'style__content_below_classes',
      'style__content_valign',
      'style__content_classes',
      'style__copyright_classes',
      'style__duo_mode',
      'style__flip_header_menu_on',
      'style__footer_border_color',
      'style__footer_border_on',
      'style__footer_border_radius',
      'style__footer_border_style',
      'style__footer_border_width',
      'style__footer_container_classes',
      'style__footer_first_align',
      'style__footer_first_classes',
      'style__footer_first_valign',
      'style__footer_second_align',
      'style__footer_second_classes',
      'style__footer_second_valign',
      'style__footer_third_align',
      'style__footer_third_classes',
      'style__footer_third_valign',
      'style__header_classes',
      'style__header_layout',
      'style__header_sticky_on',
      'style__hero_classes',
      'style__highlight_classes',
      'style__login_centered_on',
      'style__main_border_color',
      'style__main_border_on',
      'style__main_border_radius',
      'style__main_border_style',
      'style__main_border_width',
      'style__main_container_classes',
      'style__messages_classes',
      'style__nav_footer_classes',
      'style__nav_offcanvas_classes',
      'style__nav_primary_classes',
      'style__nav_sticky_on',
      'style__overlay_login_classes',
      'style__overlay_search_classes',
      'style__reading_mode_list',
      'style__reading_mode_width',
      'style__sidebar_first_align',
      'style__sidebar_first_classes',
      'style__sidebar_first_valign',
      'style__sidebar_second_align',
      'style__sidebar_second_classes',
      'style__sidebar_second_valign',
      'style__title_align',
      'style__title_classes',
      'style__top_border_color',
      'style__top_border_on',
      'style__top_border_radius',
      'style__top_border_style',
      'style__top_border_width',
      'style__top_container_classes',
      'style__top_first_align',
      'style__top_first_classes',
      'style__top_first_valign',
      'style__top_second_align',
      'style__top_second_classes',
      'style__top_second_valign',
      'style__top_third_align',
      'style__top_third_classes',
      'style__top_third_valign',
      'style__bottom_border_color',
      'style__bottom_border_on',
      'style__bottom_border_radius',
      'style__bottom_border_style',
      'style__bottom_border_width',
      'style__bottom_container_classes',
      'style__bottom_first_align',
      'style__bottom_first_classes',
      'style__bottom_first_valign',
      'style__bottom_fourth_align',
      'style__bottom_fourth_classes',
      'style__bottom_fourth_valign',
      'style__bottom_second_align',
      'style__bottom_second_classes',
      'style__bottom_second_valign',
      'style__bottom_third_align',
      'style__bottom_third_classes',
      'style__bottom_third_valign',
      'style__body_class_node_id_on',
      'style__body_class_node_type_on',
      'style__body_class_view_id_on',
      'style__body_class_taxonomy_on',
      'style__body_class_user_id_on',
      'style__body_class_vocabulary_on',
    ];
  }

  /**
   * {@inheritdoc}
   *
   * Header layout libraries are built dynamically in
   * hook_library_info_build().
   */
  public function getLibraries(): array {
    return [
      'apex_style/base',
      'apex_style/region-style',
      'apex_style/login-centered',
      'apex_style/reading-mode',
      'apex_style/flip-header-menu',
      'apex_style/title-align',
      'apex_style/nav-sticky',
      'apex_style/header-sticky',
      'apex_style/admin-offset',
      'apex_style/region-alignment',
      'apex_style/region-valign',
    ];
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
    return 60;
  }

}
