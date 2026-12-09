<?php

declare(strict_types=1);

namespace Drupal\apex_social\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_social module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexSocialHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexSocialHooks.
   */
  public function __construct() {}

  /**
   * Implements hook_theme().
   *
   * Rendering is done by the apex_social:icons and apex_social:icon SDCs, so
   * no theme hooks are declared.
   *
   * @return array<string, mixed>
   *   An empty array.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [];
  }

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_social') {
      return '<p>' . $this->t('Provides a Social Icons block for the APEX theme. Place the block and configure links, colors, and SVG icons in block settings.') . '</p>';
    }
    return '';
  }

}
