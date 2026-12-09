<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\EventSubscriber;

use Drupal\apex_blueprint\Service\Blueprint\BlueprintRendererInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Subscribes to theme settings form events to add blueprint visualization.
 *
 * Priority 100 ensures blueprint section is added early (at top of form).
 *
 * @package Drupal\apex_blueprint\EventSubscriber
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex_blueprint\Service\Blueprint\BlueprintRendererInterface $blueprintRenderer
   *   The blueprint renderer service.
   */
  public function __construct(
    private readonly BlueprintRendererInterface $blueprintRenderer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      // Priority 100: Blueprint shows at top of form.
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 100],
    ];
  }

  /**
   * Adds blueprint visualization to the theme settings form.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    // Only proceed if apex_settings exists.
    if (!$event->hasApexSettings()) {
      return;
    }

    $form = $event->getForm();

    // The accordion belongs to the coordinator:
    // ThemeSettingsBuilder::buildBlueprintSettings() creates
    // apex_settings.blueprint (ThemeSettingsBuilder.php:334, called at :83)
    // before this event is dispatched. This subscriber only fills it.
    ApexFormLocation::BLUEPRINT->addField(
      $form,
      'visualization',
      $this->blueprintRenderer->build($event->getThemeName()),
    );

    // Update the form in the event.
    $event->setForm($form);
  }

}
