<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

use Drupal\Core\Form\FormStateInterface;

/**
 * Interface for theme settings builder service.
 *
 * Builds the APEX theme settings form with region-based organization,
 * accordion containers, and vertical tabs for features.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ThemeSettingsBuilderInterface {

  /**
   * Builds the complete theme settings form.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state object.
   * @param string $themeName
   *   The theme machine name being edited.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildForm(array &$form, FormStateInterface $form_state, string $themeName): array;

  /**
   * Builds the global settings section.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   * @param string $themeName
   *   The theme machine name being edited. Needed by the Branding tab, which
   *   reads a stored setting. Defaults to empty string.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildGlobalSettings(array &$form, string $themeName = ''): array;

  /**
   * Builds the Comments settings accordion.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildCommentsSettings(array &$form): array;

  /**
   * Builds the Back to Top settings accordion.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildBackToTopSettings(array &$form): array;

  /**
   * Builds the Preloader settings accordion.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildPreloaderSettings(array &$form): array;

  /**
   * Builds the Performance settings accordion.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildPerformanceSettings(array &$form): array;

  /**
   * Builds the blueprint/predefined themes section.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildBlueprintSettings(array &$form): array;

  /**
   * Builds Apex Page settings.
   *
   * The Apex Page encompasses all regions within the site.
   * Settings applied here have global effect.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildPageWrapperSettings(array &$form): array;

  /**
   * Builds Header region settings with specific tabs.
   *
   * The header has unique tabs: Layout & Positioning, Typography,
   * Accessibility, and Color Settings. Branding lives under Global Settings
   * because this accordion is absent when the header has no enabled blocks.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildHeaderSettings(array &$form): array;

  /**
   * Returns top-level apex_settings section keys in build order.
   *
   * Used so the form alter can register coordinator sections with the event
   * for registry-driven weight assignment without hardcoding a section map.
   *
   * @param string $themeName
   *   The theme machine name (determines which regions exist).
   *
   * @return string[]
   *   Section keys in the order they are created by buildForm().
   */
  public function getCoordinatorSectionKeysInOrder(string $themeName): array;

}
