<?php

declare(strict_types=1);

namespace Drupal\apex_a11y\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_a11y to the APEX Feature Registry.
 *
 * @package Drupal\apex_a11y\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexA11yFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_a11y';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Accessibility';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure ARIA landmarks and skip links for screen readers.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'a11y__aria_top_on',
      'a11y__aria_top_label',
      'a11y__aria_bottom_on',
      'a11y__aria_bottom_label',
      'a11y__aria_footer_on',
      'a11y__aria_footer_label',
      'a11y__aria_hero_on',
      'a11y__aria_hero_label',
      'a11y__aria_highlight_on',
      'a11y__aria_highlight_label',
      'a11y__aria_header_on',
      'a11y__aria_header_label',
      'a11y__aria_nav_primary_on',
      'a11y__aria_nav_primary_label',
      'a11y__aria_nav_footer_on',
      'a11y__aria_nav_footer_label',
      'a11y__aria_nav_offcanvas_on',
      'a11y__aria_nav_offcanvas_label',
      'a11y__aria_copyright_on',
      'a11y__aria_copyright_label',
      'a11y__aria_main_on',
      'a11y__aria_main_label',
      'a11y__aria_sidebar_first_on',
      'a11y__aria_sidebar_first_label',
      'a11y__aria_sidebar_second_on',
      'a11y__aria_sidebar_second_label',
      'a11y__skip_header_on',
      'a11y__skip_navigation_on',
      'a11y__skip_main_on',
      'a11y__skip_footer_on',
      'a11y__broken_image_placeholder_on',
      'a11y__broken_image_placeholder_message',
      'a11y__aaa_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_a11y/skip-links',
      'apex_a11y/broken-images',
      'apex_a11y/aaa',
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
    return 40;
  }

}
