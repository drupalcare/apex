<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Access;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Access\AccessCheckInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\Routing\Route;

/**
 * Provides an access check for the Color Scheme Rules admin routes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ColorSchemeRuleAccessCheck implements AccessCheckInterface {

  /**
   * Constructs a ColorSchemeRuleAccessCheck object.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Checks access based on whether APEX or its sub-themes are enabled.
   *
   * @param \Symfony\Component\Routing\Route $route
   *   The route object.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user account.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   The access result.
   */
  public function access(Route $route, AccountInterface $account): AccessResultInterface {
    // Check if the APEX theme or its sub-themes are enabled.
    if (!$this->isApexOrSubThemeEnabled()) {
      return AccessResult::forbidden()->addCacheableDependency($this->configFactory->get('system.theme'));
    }

    // Check for user permissions.
    if ($account->hasPermission('administer color scheme rules') ||
        $account->hasPermission('view color scheme rules') ||
        $account->hasPermission('edit color scheme rules') ||
        $account->hasPermission('delete color scheme rules')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    return AccessResult::forbidden()->cachePerPermissions();
  }

  /**
   * Determines if the access check applies to a given route.
   *
   * @param \Symfony\Component\Routing\Route $route
   *   The route object.
   *
   * @return bool
   *   TRUE if the access check should be applied, FALSE otherwise.
   */
  public function applies(Route $route): bool {
    $path = $route->getPath();
    // Apply this check to color-scheme-rules paths.
    return str_starts_with($path, '/admin/config/apex/color-scheme-rules');
  }

  /**
   * Helper function to check if APEX or its sub-themes are enabled.
   *
   * @return bool
   *   TRUE if APEX or its sub-themes are enabled, FALSE otherwise.
   */
  private function isApexOrSubThemeEnabled(): bool {
    $defaultTheme = $this->configFactory->get('system.theme')->get('default');
    if (!$defaultTheme) {
      return FALSE;
    }

    return $this->themeDetection->isApexBasedTheme($defaultTheme);
  }

}
