<?php

declare(strict_types=1);

namespace Drupal\apex_off_canvas\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\apex_off_canvas\Service\OffCanvas\OffCanvasFormBuilderInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_off_canvas theme settings form integration.
 *
 * Adds off-canvas configuration settings to the APEX theme settings form
 * for the nav_offcanvas region under Region Configuration tab.
 *
 * Priority 35 ensures off-canvas settings are added after other regions.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;
  use ThemeSettingsAccessTrait;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_off_canvas\Service\OffCanvas\OffCanvasFormBuilderInterface $formBuilder
   *   The off-canvas form builder service.
   * @param \Drupal\apex\Service\Security\SvgSanitizerInterface $svgSanitizer
   *   The shared SVG sanitizer (same instance used on render).
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory, used to persist the sanitized trigger SVG.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly OffCanvasFormBuilderInterface $formBuilder,
    private readonly SvgSanitizerInterface $svgSanitizer,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 35],
    ];
  }

  /**
   * Adds off-canvas settings to theme settings form.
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

    $form = $event->getForm();

    // Check if the nav_offcanvas settings section exists.
    if (!isset($form['apex_settings']['nav_offcanvas'])) {
      return;
    }

    // The shared admin form CSS comes from apex/admin-settings, attached by
    // apex_theme_settings. This module's style sheet carries the one rule
    // specific to it: the spacing on the fields marked
    // data-module="apex_off_canvas" below.
    $form['#attached']['library'][] = 'apex_off_canvas/admin';

    // Add settings to Region Configuration tab.
    $this->addRegionConfigSettings($form, $themeName);

    // Add Panel Dimensions tab.
    $this->addPanelDimensionsTab($form, $themeName);

    // Add Trigger Button tab.
    $this->addTriggerButtonTab($form, $themeName);

    // Sanitize the custom trigger SVG on save (defense in depth) so raw
    // untrusted markup never rests in config; rendering re-sanitizes with the
    // same shared sanitizer. Runs after core's save, matching apex_injector.
    $form['#submit'][] = [$this, 'submitForm'];
    $form['#validate'][] = [static::class, 'validateWidths'];

    $event->setForm($form);
  }

  /**
   * Refuses a minimum width larger than its maximum.
   *
   * The CSS applies both as min-width and max-width on the panel, and when
   * they cross the browser silently lets min-width win, so the "maximum"
   * the owner set would never apply.
   *
   * @param array<string, mixed> $form
   *   The complete form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  public static function validateWidths(array &$form, FormStateInterface $form_state): void {
    foreach (['sm', 'lg'] as $size) {
      $min = $form_state->getValue("off_canvas__width_{$size}_min");
      $max = $form_state->getValue("off_canvas__width_{$size}_max");
      if (is_numeric($min) && is_numeric($max) && (int) $min > (int) $max) {
        $form_state->setErrorByName(
          "off_canvas__width_{$size}_max",
          new TranslatableMarkup('The maximum width must be at least the minimum width (@min px).', [
            '@min' => (int) $min,
          ]),
        );
      }
    }
  }

  /**
   * Persists a sanitized copy of the custom trigger SVG.
   *
   * The core theme-settings submit stores the raw textarea value; this handler
   * runs afterwards and overwrites it with the sanitized SVG, so the value at
   * rest in {theme}.settings is already clean.
   *
   * @param array<string, mixed> $form
   *   The complete form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $themeName = $form_state->getBuildInfo()['args'][0] ?? '';
    if ($themeName === '') {
      return;
    }

    $rawSvg = (string) $form_state->getValue('off_canvas__trigger_svg', '');
    if ($rawSvg === '') {
      return;
    }

    $sanitized = $this->svgSanitizer->sanitize($rawSvg);
    if ($sanitized === $rawSvg) {
      return;
    }

    $this->configFactory->getEditable($themeName . '.settings')
      ->set('off_canvas__trigger_svg', $sanitized)
      ->save();
  }

  /**
   * Adds off-canvas settings to Region Configuration tab.
   *
   * Fields are added after CSS Classes Only (from apex_style) in this order:
   * - Off-Canvas Position
   * - Animation Speed
   * - Z-Index
   * - Skip to navigation link.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addRegionConfigSettings(array &$form, string $themeName): void {
    // Check if region_configuration tab exists.
    if (!isset($form['apex_settings']['nav_offcanvas']['region_configuration'])) {
      return;
    }

    $tab = &$form['apex_settings']['nav_offcanvas']['region_configuration'];

    // Position + animation speed — same row.
    $positionField = $this->formBuilder->buildPositionSelect(
      $this->getStringSetting('off_canvas__position', $themeName)
    );
    $positionField['#attributes']['data-module'] = 'apex_off_canvas';

    $speedField = $this->formBuilder->buildAnimationSpeedField(
      $this->getIntSetting('off_canvas__animation_speed', $themeName)
    );
    $speedField['#attributes']['data-module'] = 'apex_off_canvas';

    $tab['position_speed_row'] = [
      '#type' => 'container',
      '#weight' => 10,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $tab['position_speed_row']['off_canvas__position'] = $positionField;
    $tab['position_speed_row']['off_canvas__animation_speed'] = $speedField;

    // Z-index — alone (narrow).
    $tab['off_canvas__zindex'] = $this->formBuilder->buildZindexField(
      $this->getIntSetting('off_canvas__zindex', $themeName)
    );
    $tab['off_canvas__zindex']['#weight'] = 20;
    $tab['off_canvas__zindex']['#attributes']['data-module'] = 'apex_off_canvas';

    // Skip link (weight 40) is provided by apex_a11y module.
  }

  /**
   * Adds the Panel Dimensions tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addPanelDimensionsTab(array &$form, string $themeName): void {
    $form['apex_settings']['nav_offcanvas']['panel_dimensions'] = [
      '#type' => 'details',
      '#title' => $this->t('Panel Dimensions'),
      '#group' => 'nav_offcanvas_tabs',
      '#weight' => 10,
    ];

    $tab = &$form['apex_settings']['nav_offcanvas']['panel_dimensions'];

    // Width settings - small screen.
    $tab['width_small_fieldset'] = $this->formBuilder->buildWidthSmallFieldset(
      $this->getIntSetting('off_canvas__width_sm_min', $themeName),
      $this->getIntSetting('off_canvas__width_sm_max', $themeName)
    );
    $tab['width_small_fieldset']['#attributes']['data-module'] = 'apex_off_canvas';

    // Width settings - large screen.
    $tab['width_large_fieldset'] = $this->formBuilder->buildWidthLargeFieldset(
      $this->getIntSetting('off_canvas__width_lg_min', $themeName),
      $this->getIntSetting('off_canvas__width_lg_max', $themeName)
    );
    $tab['width_large_fieldset']['#attributes']['data-module'] = 'apex_off_canvas';
  }

  /**
   * Adds the Trigger Button tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addTriggerButtonTab(array &$form, string $themeName): void {
    $form['apex_settings']['nav_offcanvas']['trigger_button'] = [
      '#type' => 'details',
      '#title' => $this->t('Trigger Button'),
      '#group' => 'nav_offcanvas_tabs',
      '#weight' => 20,
      '#description' => $this->t('Customize the button that opens the off-canvas navigation panel.'),
    ];

    $tab = &$form['apex_settings']['nav_offcanvas']['trigger_button'];

    // Custom SVG code.
    $tab['off_canvas__trigger_svg'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Custom SVG Icon'),
      '#description' => $this->t(
        'Enter custom SVG code to replace the default hamburger icon. Leave empty to use the default icon. The SVG should be complete including the %tag tags.',
        ['%tag' => '<svg>']
      ),
      '#default_value' => $this->getStringSetting('off_canvas__trigger_svg', $themeName) ?? '',
      '#rows' => 6,
      '#attributes' => [
        'data-module' => 'apex_off_canvas',
        'placeholder' => '<svg class="apex-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">...</svg>',
      ],
    ];
  }

}
