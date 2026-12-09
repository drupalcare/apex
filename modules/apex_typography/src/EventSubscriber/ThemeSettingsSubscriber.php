<?php

declare(strict_types=1);

namespace Drupal\apex_typography\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\apex_typography\Service\Typography\TypographyFormBuilderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_typography theme settings form integration.
 *
 * Adds typography form fields (font sizes, date format) to theme settings.
 * Uses ApexFormLocation for type-safe form path access.
 * Priority 55 ensures typography settings are added after layout.
 *
 * Note: EventSubscribers should only depend on core Drupal services or services
 * from the same module to avoid container build timing issues.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;
  use ThemeSettingsAccessTrait;

  /**
   * The form location for global typography settings.
   */
  private const LOCATION_TYPOGRAPHY = ApexFormLocation::GLOBAL_TYPOGRAPHY_CONTENT;

  /**
   * The form location for header typography settings.
   */
  private const LOCATION_HEADER = ApexFormLocation::HEADER_TYPOGRAPHY;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex_typography\Service\Typography\TypographyFormBuilderInterface $formBuilder
   *   The typography form builder service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly TypographyFormBuilderInterface $formBuilder,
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
   * Adds typography form fields to theme settings form.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    // Only proceed if apex_settings exists (form structure has been built).
    if (!$event->hasApexSettings()) {
      return;
    }

    $form = $event->getForm();
    $themeName = $event->getThemeName();

    // Add to Global Settings > Typography & Content tab using type-safe
    // location.
    if ($event->locationExists(self::LOCATION_TYPOGRAPHY)) {
      // Fluid Scale auto checkbox — controls the entire fluid type/space
      // system.
      $fluidAutoOn = $this->isAutoOn('typography__fluid_auto_on', $themeName);
      $fluidAutoCheckbox = [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId('typography__fluid_auto_on'),
        '#title' => $this->t('Fluid Scale — Auto'),
        '#description' => $this->t('When enabled, all typography (h1–h6, body, spacing) scales fluidly using CSS clamp(). When disabled, heading sizes are still computed from the base font size, but change in steps at each breakpoint instead of fluidly.'),
        '#default_value' => $fluidAutoOn,
        '#weight' => -16,
        '#attributes' => ['data-module' => 'apex_typography'],
      ];
      self::LOCATION_TYPOGRAPHY->addField($form, 'typography__fluid_auto_on', $fluidAutoCheckbox);

      // Base font size (value + unit).
      $baseFontField = $this->formBuilder->buildBaseFontSizeField(
        $this->getFloatSetting('typography__base_size_value', $themeName),
        $this->getStringSetting('typography__base_size_unit', $themeName)
      );
      $baseFontField['#weight'] = -15;
      $baseFontField['#attributes']['data-module'] = 'apex_typography';
      self::LOCATION_TYPOGRAPHY->addField($form, 'typography__base_size', $baseFontField);

      // Line height is unitless, so it is its own field beside the dimension
      // field, and is only visible when fluid auto is OFF.
      $lineHeightField = $this->formBuilder->buildLineHeightField(
        $this->getFloatSetting('typography__line_height', $themeName)
      );
      $lineHeightField['#weight'] = -14;
      $lineHeightField['#attributes']['data-module'] = 'apex_typography';
      $lineHeightField['#states'] = [
        'visible' => [
          self::LOCATION_TYPOGRAPHY->getCheckboxSelector('typography__fluid_auto_on') => ['checked' => FALSE],
        ],
      ];
      self::LOCATION_TYPOGRAPHY->addField($form, 'typography__line_height', $lineHeightField);

      // Date format select.
      $dateFormat = $this->formBuilder->buildDateFormatSelect(
        $this->getStringSetting('typography__date_format', $themeName)
      );
      $dateFormat['#weight'] = 10;
      $dateFormat['#attributes']['data-module'] = 'apex_typography';
      self::LOCATION_TYPOGRAPHY->addField($form, 'typography__date_format', $dateFormat);
    }

    // Add site name font sizes to Header settings using type-safe location.
    if ($event->locationExists(self::LOCATION_HEADER)) {
      // Site name auto checkbox — controls fluid scaling for site name.
      $siteNameAutoOn = $this->isAutoOn('typography__site_name_auto_on', $themeName);
      $siteNameAutoCheckbox = [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId('typography__site_name_auto_on'),
        '#title' => $this->t('Site Name Size — Auto'),
        '#description' => $this->t('When enabled, site name size is auto-derived from the fluid scale. When disabled, set custom small/large screen sizes below.'),
        '#default_value' => $siteNameAutoOn,
        '#weight' => 4,
        '#attributes' => ['data-module' => 'apex_typography'],
      ];
      self::LOCATION_HEADER->addField($form, 'typography__site_name_auto_on', $siteNameAutoCheckbox);

      $siteNameField = $this->formBuilder->buildSiteNameFontSizeField(
        $this->getFloatSetting('typography__site_name_font_size_sm', $themeName),
        $this->getFloatSetting('typography__site_name_font_size_lg', $themeName),
        $this->getStringSetting('typography__site_name_unit', $themeName)
      );
      $siteNameField['#weight'] = 5;
      $siteNameField['#attributes']['data-module'] = 'apex_typography';

      // Show sm/lg fields only when auto is OFF.
      $siteNameField['#states'] = [
        'visible' => [
          self::LOCATION_HEADER->getCheckboxSelector('typography__site_name_auto_on') => ['checked' => FALSE],
        ],
      ];

      self::LOCATION_HEADER->addField($form, 'site_name_font_sizes', $siteNameField);
    }

    // Add page title font sizes to Title settings if exists.
    // Note: title section uses dynamic region paths.
    if (isset($form['apex_settings']['title']['typography_settings'])) {
      $titleTab = &$form['apex_settings']['title']['typography_settings'];

      // Page title auto checkbox — controls fluid scaling for page title.
      $titleAutoOn = $this->isAutoOn('typography__title_auto_on', $themeName);
      $titleTab['typography__title_auto_on'] = [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId('typography__title_auto_on'),
        '#title' => $this->t('Page Title Size — Auto'),
        '#description' => $this->t('When enabled, page title size is auto-derived from the fluid scale. When disabled, set custom small/large screen sizes below.'),
        '#default_value' => $titleAutoOn,
        '#weight' => 4,
        '#attributes' => ['data-module' => 'apex_typography'],
      ];

      $titleField = $this->formBuilder->buildPageTitleFontSizeField(
        $this->getFloatSetting('typography__title_font_size_sm', $themeName),
        $this->getFloatSetting('typography__title_font_size_lg', $themeName),
        $this->getStringSetting('typography__title_unit', $themeName)
      );
      $titleField['#weight'] = 5;
      $titleField['#attributes']['data-module'] = 'apex_typography';

      // Show sm/lg fields only when auto is OFF.
      $titleField['#states'] = [
        'visible' => [
          ApexFormLocation::TITLE_TYPOGRAPHY->getCheckboxSelector('typography__title_auto_on') => ['checked' => FALSE],
        ],
      ];

      $titleTab['title_font_sizes'] = $titleField;
    }

    // Restore the manual values behind every checked Auto toggle. Unshifted so
    // it runs before core's theme-settings save writes the values. `#submit`
    // may be absent, and array_unshift() fatals on NULL.
    if (!isset($form['#submit']) || !is_array($form['#submit'])) {
      $form['#submit'] = [];
    }
    array_unshift($form['#submit'], [static::class, 'resetAutoGatedSettingsSubmit']);

    // No module admin library: the shared apex/admin-settings behavior reads
    // the ranges emitted as data attributes.
    $event->setForm($form);
  }

  /**
   * Restores the manual values hidden behind every checked Auto toggle.
   *
   * CLAUDE.md rule 27a, inverted gate (as apex_width's
   * resetAutoSpacingSubmit()). `#states` hides the manual fields while Auto is
   * checked, but a hidden field still posts, so without this an old custom
   * value is stored and comes back when Auto is unticked. This module's
   * defaults ship in the theme's install config and it has no dropper, so the
   * default is what core stores.
   *
   * A toggle absent from the submitted values is skipped: the title toggle
   * renders only when the title tab exists, and a form without it is not
   * rewritten.
   *
   * Static because '#submit' callbacks are serialized in the form array.
   *
   * @param array<string, mixed> $form
   *   The theme settings form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state whose values core is about to save.
   */
  public static function resetAutoGatedSettingsSubmit(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    foreach (ApexTypographyDefaults::autoGatedSettings() as $toggle => $gated) {
      if (!$form_state->hasValue($toggle) || !$form_state->getValue($toggle)) {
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
   * Checks if auto mode is enabled for a typography setting.
   *
   * Auto is ON by default when the setting hasn't been saved yet (NULL)
   * or is explicitly TRUE. Auto is OFF when the setting is FALSE.
   *
   * @param string $settingKey
   *   The auto_on setting key (e.g., 'typography__fluid_auto_on').
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if auto mode is on, FALSE if manual override.
   */
  private function isAutoOn(string $settingKey, string $themeName): bool {
    $value = $this->themeSettingsProvider->getSetting($settingKey, $themeName);
    return $value === TRUE || $value === NULL;
  }

}
