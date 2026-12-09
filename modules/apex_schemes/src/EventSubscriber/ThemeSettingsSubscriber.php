<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\EventSubscriber;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeFormBuilderInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\apex_theme_settings\Service\Settings\AccordionIconRegistry;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_schemes theme settings form integration.
 *
 * Adds color scheme selection form and submit handler for cache clearing.
 * Priority 90 ensures this runs early, as color schemes are fundamental.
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
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeFormBuilderInterface $formBuilder
   *   The color scheme form builder service.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ColorSchemeFormBuilderInterface $formBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 90],
    ];
  }

  /**
   * Adds color scheme form fields and submit handler.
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

    // Get current values from theme settings. `schemes__category` is
    // deliberately not read (see ApexSchemesDefaults::CATEGORY).
    $currentScheme = $this->getStringSetting('schemes__active', $themeName);
    // Read with no default: NULL means "unset" and the enums resolve it
    // (SchemeMode::coerce() to Light, GroundSet::coerce() to Neutral, as
    // apex_schemes.schema.yml declares), so the form shows what the site
    // renders. The empty string is not a third state for either.
    $currentSchemeMode = $this->getStringSetting('schemes__mode', $themeName);
    $currentGroundSet = $this->getStringSetting(
      'schemes__ground_set',
      $themeName,
    );

    // Build the color schemes section with colored title. Using 'indigo' class
    // for utility/styling module accordions. Weight -75 is absolute.
    $form['apex_settings']['predefined_color_schemes'] = [
      '#type' => 'details',
      '#title' => AccordionIconRegistry::buildTitle($this->t('Predefined Color Schemes'), 'predefined_color_schemes'),
      '#description' => $this->t('Select and manage predefined color schemes to apply to your site.'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
      '#weight' => -75,
    ];
    $event->registerSection('predefined_color_schemes', 'apex_schemes', 0);

    // Create vertical tabs container.
    $form['apex_settings']['predefined_color_schemes']['schemes_tabs'] = [
      '#type' => 'vertical_tabs',
      // Each pane's '#parents' is its own key alone (no '#tree'), so the
      // rendered id is 'edit-scheme-selection' (FormBuilder.php:1117, :1043).
      // An unmatched '#default_tab' is ignored and core opens the first pane
      // (core/misc/vertical-tabs.js:104, 111-119).
      // TabPaneIdCollisionDriftTest guards it.
      '#default_tab' => 'edit-scheme-selection',
    ];

    // Scheme Selection Tab.
    $form['apex_settings']['predefined_color_schemes']['scheme_selection'] = [
      '#type' => 'details',
      '#title' => $this->t('Scheme Selection'),
      '#group' => 'schemes_tabs',
      '#weight' => -10,
    ];

    // Build and add the color schemes form elements to the selection tab.
    $colorSchemesContent = $this->formBuilder->buildColorSchemesSection(
      $currentScheme,
      $currentSchemeMode,
      $currentGroundSet,
    );

    // Add content to the selection tab (skip wrapper properties).
    foreach ($colorSchemesContent as $key => $value) {
      // Scalar gate: skip integer keys (indexed arrays from sequences).
      if (!is_string($key)) {
        continue;
      }
      // Structural gate: skip Form API properties (#type, #attributes, etc.).
      if (!str_starts_with($key, '#')) {
        $form['apex_settings']['predefined_color_schemes']['scheme_selection'][$key] = $value;
      }
    }

    // Scheme Rules Tab.
    $form['apex_settings']['predefined_color_schemes']['scheme_rules'] = [
      '#type' => 'details',
      '#title' => $this->t('Conditional Rules'),
      '#group' => 'schemes_tabs',
      '#weight' => -8,
    ];

    $form['apex_settings']['predefined_color_schemes']['scheme_rules']['rules_info'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-message', 'apex-message--info'],
      ],
      'content' => [
        '#type' => 'inline_template',
        '#template' => '<h4>{{ heading }}</h4>
<p>{{ intro }}</p>
<ul>
{% for condition in conditions %}  <li>{{ condition }}</li>
{% endfor %}</ul>',
        '#context' => [
          'heading' => $this->t('Conditional Color Scheme Rules'),
          'intro' => $this->t('Apply different color schemes to specific pages based on conditions like:'),
          'conditions' => [
            $this->t('Content type (e.g., different scheme for blog posts)'),
            $this->t('Taxonomy term pages, by vocabulary (e.g., every Tags term)'),
            $this->t('User roles (e.g., admin vs. visitors)'),
            $this->t('URL paths (e.g., specific sections of your site)'),
          ],
        ],
      ],
      // A real link element, not an <a> string: Twig autoescapes context
      // values, so a string would print as visible text. `#type => link`
      // takes the URL object, leaving no hand-escaping.
      'rules_link' => [
        '#type' => 'link',
        '#title' => $this->t('Manage Color Scheme Rules'),
        '#url' => Url::fromRoute('entity.color_scheme_rule.collection'),
        '#attributes' => [
          'class' => ['button', 'button--primary'],
          'target' => '_blank',
          // Required with target=_blank: without it the opened page gets a
          // window.opener handle back to this admin form.
          'rel' => 'noopener noreferrer',
        ],
      ],
    ];

    // Add submit handler to clear caches when scheme changes.
    $form['#submit'][] = 'apex_schemes_theme_settings_submit';

    // Attach admin library for form enhancements.
    $form['#attached']['library'][] = 'apex_schemes/admin';

    $event->setForm($form);
  }

}
