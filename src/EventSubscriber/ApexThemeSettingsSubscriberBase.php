<?php

declare(strict_types=1);

namespace Drupal\apex\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Traits\ThemeSettingsProviderTrait;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Abstract base class for APEX theme settings form subscribers.
 *
 * Handles all EventSubscriber boilerplate: event registration, the
 * hasApexSettings() guard check, and form get/set. Sub-modules extend
 * this and implement only getPriority() and buildFormFields().
 *
 * Also provides typed setting helpers (getBool, getString, getInt,
 * getFloat) for reading theme settings within the form builder context
 * where the theme name comes from the event rather than detection.
 *
 * Sub-modules that need additional logic (e.g. custom submit handlers)
 * can override onThemeSettingsFormAlter() and call parent first.
 *
 * @api This class is part of the APEX public API.
 *
 * Usage:
 * @code
 * final class ThemeSettingsSubscriber extends ApexThemeSettingsSubscriberBase {
 *
 *   protected static function getPriority(): int {
 *     return 50;
 *   }
 *
 *   protected function buildFormFields(array &$form, string $themeName): void {
 *     // Add fields to $form using ApexFormLocation or direct array access.
 *   }
 * }
 * @endcode
 *
 * @package Drupal\apex\EventSubscriber
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
abstract class ApexThemeSettingsSubscriberBase implements EventSubscriberInterface {

  use StringTranslationTrait;
  use ThemeSettingsProviderTrait;

  /**
   * Returns the event priority for this subscriber.
   *
   * Higher numbers run first. The number orders only when fields are added;
   * a section's position on the form is set by #weight and ApexFormLocation.
   *
   * @return int
   *   The event priority.
   */
  abstract protected static function getPriority(): int;

  /**
   * Builds form fields for this module's theme settings section.
   *
   * Implement this method with only the unique form field definitions.
   * The base class handles event subscription, guard checks, and
   * form get/set.
   *
   * @param array<string, mixed> &$form
   *   The complete theme settings form array, passed by reference.
   * @param string $themeName
   *   The machine name of the theme being configured.
   */
  abstract protected function buildFormFields(
    array &$form,
    string $themeName,
  ): void;

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => [
        'onThemeSettingsFormAlter',
        static::getPriority(),
      ],
    ];
  }

  /**
   * Handles the theme settings form alter event.
   *
   * Override this method when additional logic is needed (e.g. custom
   * submit handlers). Call parent::onThemeSettingsFormAlter($event) first
   * to preserve the guard check and form flow.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    if (!$event->hasApexSettings()) {
      return;
    }

    $form = $event->getForm();
    $this->buildFormFields($form, $event->getThemeName());
    $event->setForm($form);
  }

  /**
   * Reads a boolean theme setting.
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name from the event.
   *
   * @return bool
   *   The setting value cast to boolean.
   */
  protected function getBool(string $key, string $themeName): bool {
    return (bool) $this->themeSettingsProvider()->getSetting($key, $themeName);
  }

  /**
   * Reads a string theme setting with a default fallback.
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name from the event.
   * @param string $default
   *   The default value if the setting is empty or NULL.
   *
   * @return string
   *   The setting value cast to string, or the default.
   */
  protected function getString(
    string $key,
    string $themeName,
    string $default = '',
  ): string {
    $value = $this->themeSettingsProvider()->getSetting($key, $themeName);
    if ($value === NULL || $value === '' || is_array($value)) {
      return $default;
    }
    return (string) $value;
  }

  /**
   * Reads an integer theme setting with a default fallback.
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name from the event.
   * @param int $default
   *   The default value if the setting is empty or NULL.
   *
   * @return int
   *   The setting value cast to integer, or the default.
   */
  protected function getInt(
    string $key,
    string $themeName,
    int $default = 0,
  ): int {
    $value = $this->themeSettingsProvider()->getSetting($key, $themeName);
    if ($value === NULL || $value === '' || is_array($value)) {
      return $default;
    }
    return (int) $value;
  }

  /**
   * Reads a float theme setting with a default fallback.
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name from the event.
   * @param float $default
   *   The default value if the setting is empty or NULL.
   *
   * @return float
   *   The setting value cast to float, or the default.
   */
  protected function getFloat(
    string $key,
    string $themeName,
    float $default = 0.0,
  ): float {
    $value = $this->themeSettingsProvider()->getSetting($key, $themeName);
    if ($value === NULL || $value === '' || is_array($value)) {
      return $default;
    }
    return (float) $value;
  }

}
