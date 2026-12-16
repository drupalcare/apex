<?php

declare(strict_types=1);

namespace Drupal\apex_toast\EventSubscriber;

use Drupal\apex_toast\ApexToastDefaults;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds toast notification settings to the theme settings form.
 *
 * Creates its own tab under Global Settings for toast configuration.
 *
 * @package Drupal\apex_toast\EventSubscriber
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Constructs the ThemeSettingsSubscriber.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps this module's defaults out of THEME.settings on save.
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   The merged schema's defaults: the dropper's map, with no new copy.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly SchemaDefaultsResolverInterface $schemaDefaults,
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
   * Adds toast settings to the theme settings form.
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

    $location = ApexFormLocation::MESSAGES_TOAST;
    if (!$location->exists($form)) {
      $event->setForm($form);
      return;
    }

    $location->addField($form, 'toast__enabled_on', [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('toast__enabled_on'),
      '#title' => $this->t('Enable toast notifications'),
      '#description' => $this->t('Converts status messages into auto-dismissing toast notifications that slide in from a corner of the screen. Toasts reuse the message styling, so their colors come from the four pickers under Global → Form Elements → Message Colors — change a color there and it applies to both the inline message and the toast. Errors never auto-dismiss; they stay until closed.'),
      '#default_value' => $this->setting('toast__enabled_on', $themeName) ?? ApexToastDefaults::ENABLED_ON,
      '#weight' => 80,
      '#attributes' => ['data-module' => 'apex_toast'],
    ]);

    $checkboxSelector = $location->getCheckboxSelector('toast__enabled_on');

    // Position + animation — same row.
    $toastElement = &$location->getElement($form);
    $toastElement['position_animation_row'] = [
      '#type' => 'container',
      '#weight' => 81,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
      '#states' => [
        'visible' => [
          $checkboxSelector => ['checked' => TRUE],
        ],
      ],
    ];
    $toastElement['position_animation_row']['toast__position_value'] = [
      '#type' => 'select',
      '#title' => $this->t('Toast position'),
      '#options' => [
        'top-start' => $this->t('Top left'),
        'top-end' => $this->t('Top right'),
        'bottom-start' => $this->t('Bottom left'),
        'bottom-end' => $this->t('Bottom right'),
      ],
      '#default_value' => $this->setting('toast__position_value', $themeName) ?? ApexToastDefaults::POSITION,
      '#attributes' => ['data-module' => 'apex_toast'],
    ];
    $toastElement['position_animation_row']['toast__animation_value'] = [
      '#type' => 'select',
      '#title' => $this->t('Animation style'),
      '#options' => [
        'slide' => $this->t('Slide'),
        'fade' => $this->t('Fade'),
      ],
      '#default_value' => $this->setting('toast__animation_value', $themeName) ?? ApexToastDefaults::ANIMATION,
      '#attributes' => ['data-module' => 'apex_toast'],
    ];

    // Delay + max visible — same row.
    $toastElement['delay_max_row'] = [
      '#type' => 'container',
      '#weight' => 82,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
      '#states' => [
        'visible' => [
          $checkboxSelector => ['checked' => TRUE],
        ],
      ],
    ];
    $toastElement['delay_max_row']['toast__delay_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Auto-dismiss delay'),
      '#field_suffix' => 'ms',
      '#description' => $this->t('Time in milliseconds before toast auto-closes. Set to 0 for manual close only.'),
      '#default_value' => $this->setting('toast__delay_value', $themeName) ?? ApexToastDefaults::DELAY,
      '#min' => ApexToastDefaults::DELAY_RANGE['min'],
      '#max' => ApexToastDefaults::DELAY_RANGE['max'],
      '#step' => 500,
      '#attributes' => ['data-module' => 'apex_toast'],
    ];
    $toastElement['delay_max_row']['toast__max_visible_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum visible toasts'),
      '#default_value' => $this->setting('toast__max_visible_value', $themeName) ?? ApexToastDefaults::MAX_VISIBLE,
      '#min' => ApexToastDefaults::MAX_VISIBLE_RANGE['min'],
      '#max' => ApexToastDefaults::MAX_VISIBLE_RANGE['max'],
      '#attributes' => ['data-module' => 'apex_toast'],
    ];

    // Unshifted so it runs before core's theme-settings save writes the form
    // values into THEME.settings.
    array_unshift($form['#submit'], [$this, 'dropDefaultsSubmit']);

    // Restores the defaults behind a switched-off toggle. Deliberately reset
    // -> drop -> core (the apex_width / apex_a11y order): unshifted after the
    // drop so it runs BEFORE it, and the drop then clears the defaults it
    // wrote. Run after the drop, it would store those defaults.
    array_unshift($form['#submit'], [static::class, 'resetGatedSettingsSubmit']);

    $event->setForm($form);
  }

  /**
   * Keeps this module's schema defaults out of THEME.settings.
   *
   * Core saves every rendered value and each field renders `stored ??
   * default`, so without this an untouched save stores the defaults. The map
   * is the merged schema's defaults for this module's prefix, so it adds no
   * copy of any default; this module has no submission-dependent default to
   * add. It drops defaults only; resetGatedSettingsSubmit(), which runs
   * first, turns the gated values of a switched-off toggle into defaults.
   *
   * Not static, because it needs two services: the subscriber enters the
   * form array, as apex_a11y's and apex_table's handlers already do. The
   * theme settings form carries no `#ajax` today.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public function dropDefaultsSubmit(array &$form, FormStateInterface $form_state): void {
    $prefix = SettingsKeyPrefix::forModule('apex_toast');
    // Fail closed: without a prefix there is no map, and an empty prefix
    // would match every key.
    if ($prefix === NULL || $prefix === '') {
      return;
    }

    $this->defaultDropper->drop(
      $form_state,
      $this->schemaDefaults->getDefaultsForPrefix($prefix),
    );
  }

  /**
   * Restores the defaults behind the toast toggle when it is switched off.
   *
   * CLAUDE.md rule 27a. Core writes every posted value into THEME.settings
   * and `#states` only hides a field, so a hidden input still posts; skipping
   * the write would not leave the values alone. Writing the defaults lets
   * dropDefaultsSubmit(), which runs next, clear the stored keys. A toggle
   * absent from the submitted values is skipped, which keeps this safe when
   * the toast tab was not rendered.
   *
   * Static because it needs no service, as apex_search's handler.
   *
   * @param array<string, mixed> $form
   *   The theme settings form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state whose values core is about to save.
   */
  public static function resetGatedSettingsSubmit(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    foreach (ApexToastDefaults::gatedSettings() as $toggle => $gated) {
      if (!$form_state->hasValue($toggle) || $form_state->getValue($toggle)) {
        continue;
      }

      foreach ($gated as $setting => $default) {
        // Scalar gate on a keyed traversal; the keys come from a constant map.
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($setting)) {
          continue;
        }
        $form_state->setValue($setting, $default);
      }
    }
  }

  /**
   * Reads a theme setting for the given theme.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return mixed
   *   The stored setting value, or NULL when unset.
   */
  private function setting(string $key, string $themeName): mixed {
    return $this->themeSettingsProvider->getSetting($key, $themeName);
  }

}
