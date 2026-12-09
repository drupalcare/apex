<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Ensures a selected custom scheme has its style sheet before the page reloads.
 *
 * Separate from ThemeSettingsSubscriber (priority 90, builds the accordion):
 * priority 20 puts its submit handler last, so the CSS is written before
 * library discovery is cleared. The generated filename carries a content
 * hash, so clearing first would cache a reference to a file about to change.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CustomSchemeThemeSettingsSubscriber implements EventSubscriberInterface {

  /**
   * Constructs a CustomSchemeThemeSettingsSubscriber.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array<string, array{0: string, 1: int}>
   *   The subscribed events.
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 20],
    ];
  }

  /**
   * Adds the submit handler for custom color scheme CSS generation.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    // Verify this is an APEX-based theme.
    $themeName = $event->getThemeName();
    if (!$this->themeDetection->isApexBasedTheme($themeName)) {
      return;
    }

    // Only proceed if apex_settings exists.
    if (!$event->hasApexSettings()) {
      return;
    }

    // Nothing to regenerate if no custom scheme has ever been created.
    if (!$this->hasCustomSchemes()) {
      return;
    }

    $form = $event->getForm();

    $form['#submit'][] = 'apex_schemes_custom_scheme_submit';

    $event->setForm($form);
  }

  /**
   * Checks if any enabled custom color schemes exist.
   *
   * @return bool
   *   TRUE if custom schemes exist, FALSE otherwise.
   */
  private function hasCustomSchemes(): bool {
    try {
      $storage = $this->entityTypeManager->getStorage('color_scheme');
      $entities = $storage->loadByProperties(['status' => TRUE]);
      return !empty($entities);
    }
    catch (\Exception $e) {
      // Entity type might not exist during installation.
      return FALSE;
    }
  }

}
