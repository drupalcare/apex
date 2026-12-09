<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\EventSubscriber;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeLibraryInvalidatorInterface;
use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rebuilds the scheme libraries when an APEX theme's scheme settings change.
 *
 * Predefined scheme libraries are defined only for the selections in use
 * (ColorSchemeNegotiatorInterface::usedSelections()), which read each APEX
 * theme's `schemes__active`, `schemes__mode` and `schemes__ground_set`. The
 * library definitions are cached, so a changed answer must clear them, or
 * the page would ask for a library that is not defined yet.
 *
 * On the config save itself, not on the settings form: the form, the AI
 * bridge's ThemeSettingsWriter and drush all save the same config object,
 * and only the first used to reach a cache clear.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeSettingsLibrarySubscriber implements EventSubscriberInterface {

  /**
   * The theme settings keys a used selection is read from.
   */
  private const KEYS = [
    'schemes__active',
    'schemes__mode',
    'schemes__ground_set',
  ];

  /**
   * Constructs a SchemeSettingsLibrarySubscriber.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Tells an APEX-based theme's settings from any other config.
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeLibraryInvalidatorInterface $libraryInvalidator
   *   Clears library discovery and this request's negotiation on a change.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly SchemeLibraryInvalidatorInterface $libraryInvalidator,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array<string, array{0: string, 1?: int}>
   *   The subscribed events.
   */
  public static function getSubscribedEvents(): array {
    return [
      ConfigEvents::SAVE => ['onConfigSave'],
    ];
  }

  /**
   * Clears library discovery when a scheme setting of an APEX theme changes.
   *
   * @param \Drupal\Core\Config\ConfigCrudEvent $event
   *   The config save event.
   */
  public function onConfigSave(ConfigCrudEvent $event): void {
    $name = $event->getConfig()->getName();

    // A predefined rule without its own answers takes the DEFAULT theme's
    // (ColorSchemeRuleInterface::resolveTheme()), and core clears library
    // info for an admin-theme change only, so a default-theme switch must
    // be caught here.
    if ($name === 'system.theme') {
      if ($event->isChanged('default')) {
        $this->libraryInvalidator->invalidate();
      }
      return;
    }

    if (!str_ends_with($name, '.settings')) {
      return;
    }

    $themeName = substr($name, 0, -strlen('.settings'));
    if (!$this->themeDetection->isApexBasedTheme($themeName)) {
      return;
    }

    foreach (self::KEYS as $key) {
      if ($event->isChanged($key)) {
        $this->libraryInvalidator->invalidate();
        return;
      }
    }
  }

}
