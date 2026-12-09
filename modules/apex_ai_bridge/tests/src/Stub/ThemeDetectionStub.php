<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Stub;

use Drupal\apex\Service\ThemeDetectionServiceInterface;

/**
 * A theme-detection service that answers whatever the test needs.
 *
 * The one stub in this suite, and it replaces the gate only.
 * `ThemeDetectionService::isApexTheme()` walks the active theme's base-theme
 * chain, so answering TRUE means installing `apex_theme`, which pulls in
 * twenty-one modules and fails in a kernel harness on core's block-plugin
 * config schema. The write tools' logic does not depend on how the theme is
 * discovered, and writes still go through the real `RegionColorStateWriter`,
 * `ColorSettingKey`, regions provider and config factory.
 *
 * `$isApex` is public and mutable so a test can flip the gate off.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeDetectionStub implements ThemeDetectionServiceInterface {

  /**
   * What isApexTheme() answers. Flip it to test the refusal path.
   */
  public bool $isApex = TRUE;

  /**
   * The theme name every method reports.
   */
  public string $themeName = 'apex_theme';

  /**
   * {@inheritdoc}
   */
  public function isApexTheme(): bool {
    return $this->isApex;
  }

  /**
   * {@inheritdoc}
   */
  public function isApexBasedTheme(string $themeName): bool {
    return $this->isApex && $themeName === $this->themeName;
  }

  /**
   * {@inheritdoc}
   */
  public function getApexThemeDepth(): ?int {
    return $this->isApex ? 0 : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getThemeHierarchy(): array {
    return $this->isApex ? [$this->themeName] : [];
  }

  /**
   * {@inheritdoc}
   */
  public function getActiveThemeName(): string {
    return $this->themeName;
  }

  /**
   * {@inheritdoc}
   */
  public function getApexBaseThemeName(): ?string {
    return $this->isApex ? $this->themeName : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function clearCache(): void {}

}
