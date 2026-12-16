<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;

/**
 * Sends the admin tabs with the APEX settings page instead of after it.
 *
 * Core's tabs block always asks for a placeholder, which BigPipe fills once
 * the page is already on screen: the tabs then pushed the whole settings
 * form down (97px, measured on dd.test, 2026-12-15).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SettingsPageTabsHooks {

  /**
   * Constructs a SettingsPageTabsHooks object.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   */
  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * Implements hook_block_build_BASE_BLOCK_ID_alter().
   *
   * @param array<string, mixed> $build
   *   The block's outer render array, before its lazy builder runs.
   */
  #[Hook('block_build_local_tasks_block_alter')]
  public function localTasksBuildAlter(array &$build): void {
    if ($this->routeMatch->getRouteName() !== 'system.theme_settings_theme') {
      return;
    }
    $theme = $this->routeMatch->getRawParameter('theme');
    if (is_string($theme) && $this->themeDetection->isApexBasedTheme($theme)) {
      $build['#create_placeholder'] = FALSE;
    }
  }

}
