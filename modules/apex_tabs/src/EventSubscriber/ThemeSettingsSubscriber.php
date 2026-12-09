<?php

declare(strict_types=1);

namespace Drupal\apex_tabs\EventSubscriber;

use Drupal\apex_tabs\ApexTabsDefaults;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds tab style settings to the theme settings form.
 *
 * Placed under Global > System Tabs tab.
 *
 * @package Drupal\apex_tabs\EventSubscriber
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 55],
    ];
  }

  /**
   * Adds tab style settings.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    if (!$event->hasApexSettings()) {
      return;
    }

    $form = $event->getForm();
    $themeName = $event->getThemeName();

    $location = ApexFormLocation::GLOBAL_TABS;
    if (!$location->exists($form)) {
      $event->setForm($form);
      return;
    }

    $styleOptions = [
      'default' => $this->t('Default — Base shape with color-coded text'),
      'pills' => $this->t('Pills — Rounded filled buttons'),
      'underline' => $this->t('Underline — Bottom border indicator'),
      'minimal' => $this->t('Minimal — Text only with subtle hover'),
      'boxed' => $this->t('Boxed — Bordered box with connected active tab'),
      'aurora' => $this->t('Aurora — Slide-up background reveal animation'),
      'neon' => $this->t('Neon — Glowing borders with pulse effect'),
      'whisper' => $this->t('Whisper — Soft color transitions with underline'),
    ];

    $styleDefault = $this->themeSettingsProvider
      ->getSetting('tabs__style_value', $themeName) ?? ApexTabsDefaults::STYLE;
    $secondaryDefault = $this->themeSettingsProvider
      ->getSetting('tabs__secondary_style_value', $themeName) ?? ApexTabsDefaults::STYLE;
    $alignDefault = $this->themeSettingsProvider
      ->getSetting('tabs__align_value', $themeName) ?? ApexTabsDefaults::ALIGN;

    $location->addField($form, 'tabs__style_value', [
      '#type' => 'select',
      '#title' => $this->t('Primary tab style'),
      '#description' => $this->t('Visual style for primary tabs (View, Edit, Delete, etc.). All styles include per-tab color coding and icons.'),
      '#options' => $styleOptions,
      '#default_value' => $styleDefault,
      '#weight' => 60,
      '#attributes' => ['data-module' => 'apex_tabs'],
    ]);

    $location->addField($form, 'tabs__secondary_style_value', [
      '#type' => 'select',
      '#title' => $this->t('Secondary tab style'),
      '#description' => $this->t('Visual style for secondary tabs.'),
      '#options' => $styleOptions,
      '#default_value' => $secondaryDefault,
      '#weight' => 61,
      '#attributes' => ['data-module' => 'apex_tabs'],
    ]);

    $location->addField($form, 'tabs__align_value', [
      '#type' => 'select',
      '#title' => $this->t('Tab alignment'),
      '#description' => $this->t('How tabs are aligned within their container.'),
      '#options' => [
        'start' => $this->t('Start — Align to the start'),
        'justify' => $this->t('Justify — Stretch to fill available width'),
        'end' => $this->t('End — Align to the end'),
      ],
      '#default_value' => $alignDefault,
      '#weight' => 62,
      '#attributes' => ['data-module' => 'apex_tabs'],
    ]);

    // Runs BEFORE core's save, so a value that is only this module's own
    // default never reaches THEME.settings. See
    // apex_tabs_theme_settings_submit().
    array_unshift($form['#submit'], 'apex_tabs_theme_settings_submit');

    $event->setForm($form);
  }

}
