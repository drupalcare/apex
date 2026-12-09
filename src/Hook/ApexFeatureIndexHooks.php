<?php

declare(strict_types=1);

namespace Drupal\apex\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Theme hook for the APEX features page (/apex/features).
 *
 * Classes in src/Hook/ are discovered automatically (Drupal 11.1+).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexFeatureIndexHooks {

  /**
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   The features page document.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'apex_features_page' => [
        'variables' => [
          'site_name' => '',
          'langcode' => 'en',
          'direction' => 'ltr',
          'apex_url' => '',
          'description' => '',
          'head' => [],
          'stylesheets' => [],
          'totals' => [],
          'groups' => [],
        ],
        'template' => 'apex-features-page',
      ],
    ];
  }

}
