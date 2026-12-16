<?php

declare(strict_types=1);

namespace Drupal\apex_layout_builder\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_layout_builder\ApexLayoutBuilderDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds Layout Builder per-layout-type collapse breakpoints to theme settings.
 *
 * Provides three integer fields (2-col, 3-col, 4-col) that set the default
 * Layout Builder collapse width for APEX column layouts — distinct from
 * per-region collapse breakpoints under each region tab.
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
   * Adds Layout Builder collapse breakpoint fields to the form.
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

    $location = ApexFormLocation::GLOBAL_LAYOUT_DIMENSIONS;
    if (!$location->exists($form)) {
      $event->setForm($form);
      return;
    }

    $layouts = [
      ['key' => '2col', 'label' => '2-column'],
      ['key' => '3col', 'label' => '3-column'],
      ['key' => '4col', 'label' => '4-column'],
    ];

    $weight = 15;
    foreach ($layouts as $layout) {
      $key = $layout['key'];
      $colLabel = $layout['label'];
      $settingKey = 'layout_builder__' . $key . '_collapse_breakpoint';
      $breakpoint = $this->themeSettingsProvider
        ->getSetting($settingKey, $themeName) ?? ApexLayoutBuilderDefaults::COLLAPSE_BREAKPOINT;
      $location->addField($form, $settingKey, [
        '#type' => 'number',
        '#title' => $this->t('Layout Builder: @col collapse default', [
          '@col' => $colLabel,
        ]),
        '#description' => $this->t('APEX Layout Builder only: default viewport width (px) below which @col section grids stack to a single column. This does not control per-region collapse breakpoints (configure those under each region tab). Each Layout Builder section can override this in its section settings.', [
          '@col' => $colLabel,
        ]),
        '#field_suffix' => 'px',
        '#default_value' => (int) $breakpoint,
        '#min' => ApexLayoutBuilderDefaults::BREAKPOINT_MIN,
        '#max' => ApexLayoutBuilderDefaults::BREAKPOINT_MAX,
        '#step' => 1,
        '#weight' => $weight,
        '#attributes' => ['data-module' => 'apex_layout_builder'],
      ]);
      $weight += 2;
    }

    $event->setForm($form);
  }

}
