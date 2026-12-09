<?php

declare(strict_types=1);

namespace Drupal\apex\Traits;

use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Provides access to the core theme settings provider service.
 *
 * Mirrors core's StringTranslationTrait: the service can be injected via
 * setThemeSettingsProvider() (preferred — e.g. a services.yml `calls` entry),
 * and falls back to the container only when no instance was set. This lets
 * shared base classes and traits read theme settings without changing their
 * `@api` constructors or forcing every consumer to inject the service, while
 * replacing the deprecated theme_get_setting() function.
 *
 * @package Drupal\apex\Traits
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ThemeSettingsProviderTrait {

  /**
   * The theme settings provider.
   *
   * Prefixed to never clash with a consumer that injects its own
   * $themeSettingsProvider constructor property.
   */
  protected ?ThemeSettingsProvider $apexThemeSettingsProvider = NULL;

  /**
   * Sets the theme settings provider.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   *
   * @return $this
   */
  public function setThemeSettingsProvider(
    ThemeSettingsProvider $themeSettingsProvider,
  ): static {
    $this->apexThemeSettingsProvider = $themeSettingsProvider;
    return $this;
  }

  /**
   * Gets the theme settings provider, resolving it from the container once.
   *
   * @return \Drupal\Core\Extension\ThemeSettingsProvider
   *   The theme settings provider.
   */
  protected function themeSettingsProvider(): ThemeSettingsProvider {
    if ($this->apexThemeSettingsProvider === NULL) {
      /** @var \Drupal\Core\Extension\ThemeSettingsProvider $service */
      // Fallback for a consumer whose services.yml declares no setter
      // call; setThemeSettingsProvider() is the injected path.
      // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
      $service = \Drupal::service(
        'Drupal\Core\Extension\ThemeSettingsProvider',
      );
      $this->apexThemeSettingsProvider = $service;
    }
    return $this->apexThemeSettingsProvider;
  }

}
