<?php

declare(strict_types=1);

namespace Drupal\apex_toast\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_toast\Service\Toast\ToastSettingsBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_toast module.
 *
 * @package Drupal\apex_toast\Hook
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexToastHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexToastHooks.
   *
   * @param \Drupal\apex_toast\Service\Toast\ToastSettingsBuilderInterface $settingsBuilder
   *   The toast settings builder service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   */
  public function __construct(
    private readonly ToastSettingsBuilderInterface $settingsBuilder,
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * Implements hook_preprocess_status_messages().
   *
   * Passes toast configuration to the template and attaches the toast library
   * when the feature is enabled. The JS intercepts existing message markup
   * client-side — no template changes needed.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_status_messages')]
  public function preprocessStatusMessages(array &$variables): void {
    // A module hook runs for every theme. Without this guard the hook would
    // stand down only because a non-APEX theme lacks `toast__enabled_on`,
    // which stops holding if that key arrives by config import.
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    if (!$this->settingsBuilder->isEnabled($themeName)) {
      return;
    }

    $jsSettings = $this->settingsBuilder->buildJsSettings($themeName);

    $variables['#attached']['library'][] = 'apex_toast/toast';
    $variables['#attached']['drupalSettings']['apex_toast'] = $jsSettings;
    $variables['apex_toast_enabled'] = TRUE;
    $variables['apex_toast_position'] = $jsSettings['position'];

    // Attachment and configuration derive from this theme's settings.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name of the help page.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help page content, or an empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_toast') {
      return '<p>' . $this->t('Shows Drupal status, warning and error messages as toast notifications. Status and warning messages close after one configurable delay; error messages stay until closed. Each toast has a copy button and a move button that switches all toasts between the top and bottom of the screen. Position and animation are configurable under Appearance &rarr; Settings.') . '</p>';
    }
    return '';
  }

}
