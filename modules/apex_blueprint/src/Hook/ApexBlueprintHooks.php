<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_blueprint module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexBlueprintHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   An associative array of theme hook definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'apex_blueprint' => [
        'variables' => [
          'regions' => [],
          'states' => [],
          'theme_name' => '',
        ],
        'template' => 'apex-blueprint',
      ],
      'apex_blueprint_page' => [
        'variables' => [
          'site_name' => '',
          'langcode' => 'en',
          'direction' => 'ltr',
          'stylesheets' => [],
          'shared_features' => [],
          'region_count' => 0,
          'head' => [],
          'apex_url' => '',
          'page' => [],
          'sections' => [],
        ],
        'template' => 'apex-blueprint-page',
      ],
    ];
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help text, or empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_blueprint') {
      return '<p>' . $this->t('Shows a region overview of the APEX theme at the top of its theme settings page. Use it as a layout reference.') . '</p>';
    }
    return '';
  }

}
