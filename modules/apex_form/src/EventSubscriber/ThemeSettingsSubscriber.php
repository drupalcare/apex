<?php

declare(strict_types=1);

namespace Drupal\apex_form\EventSubscriber;

use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_form\ApexFormDefaults;
use Drupal\apex_form\Service\Form\FormElementsFormBuilderInterface;
use Drupal\apex_form\Service\Form\RegionFilterBuilderInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_form theme settings form integration.
 *
 * Adds form element styling settings (border, padding) to the Form Elements
 * tab and field display settings to the Interface Behavior tab.
 *
 * Priority 50 ensures form settings are added in the middle of the form.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * The form location for form element styling settings.
   */
  private const FORM_ELEMENTS_LOCATION = ApexFormLocation::GLOBAL_FORM_ELEMENTS;

  /**
   * The form location for field display settings.
   */
  private const INTERFACE_LOCATION = ApexFormLocation::GLOBAL_INTERFACE_BEHAVIOR;

  /**
   * The form location for the message design picker and Dark checkbox.
   */
  private const MESSAGES_DESIGN_LOCATION = ApexFormLocation::MESSAGES_DESIGN;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_form\Service\Form\FormElementsFormBuilderInterface $formElementsBuilder
   *   The form elements form builder service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Used to hide field-type options whose providing module is absent.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps the message design defaults out of THEME.settings on save.
   * @param \Drupal\apex_form\Service\Form\RegionFilterBuilderInterface $regionFilterBuilder
   *   Reads the per-region "Filter links" switches.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly FormElementsFormBuilderInterface $formElementsBuilder,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly RegionFilterBuilderInterface $regionFilterBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 50],
    ];
  }

  /**
   * Adds form settings to theme settings form.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    if (!$event->hasApexSettings()) {
      return;
    }

    $themeName = $event->getThemeName();
    if (!$this->themeDetection->isApexBasedTheme($themeName)) {
      return;
    }

    $form = $event->getForm();

    // Add form element styling to the Form Elements tab.
    $this->addFormElementsSettings($form, $themeName);

    // Add message color pickers to the Form Elements tab.
    $this->addMessageColorsSettings($form, $themeName);

    // Add inline field types to the Interface Behavior tab.
    $this->addFieldDisplaySettings($form, $themeName);

    // Add the "Filter links" switches to the side navigation regions.
    $this->addRegionFilterSettings($form, $themeName);

    // Add the message design picker and Dark checkbox to Messages > Appearance.
    $designRendered = $this->addMessageDesignSettings($form, $themeName);

    // Add submit handler BEFORE default to transform values before save.
    array_unshift($form['#submit'], 'apex_form_theme_settings_submit');
    if ($designRendered) {
      array_unshift($form['#submit'], [$this, 'dropMessageDesignDefaultsSubmit']);
    }
    // The filter switches default to off; an untouched save must not store
    // them. The dropper skips a switch the form did not render.
    array_unshift($form['#submit'], [$this, 'dropRegionFilterDefaultsSubmit']);

    // Admin CSS/JS comes from apex/admin-settings (attached by
    // apex_theme_settings); this adds the color picker library.
    $form['#attached']['library'][] = 'apex/admin-color-picker';

    $event->setForm($form);
  }

  /**
   * Adds form element styling fields to the Form Elements tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addFormElementsSettings(array &$form, string $themeName): void {
    if (!self::FORM_ELEMENTS_LOCATION->exists($form)) {
      return;
    }

    $fieldset = $this->formElementsBuilder->buildFormElementsFieldset($themeName);
    self::FORM_ELEMENTS_LOCATION->addField($form, 'form__elements_fieldset', $fieldset);
  }

  /**
   * Adds message color pickers to the Form Elements tab.
   *
   * Always visible — not controlled by the auto-mode checkbox.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addMessageColorsSettings(array &$form, string $themeName): void {
    if (!self::FORM_ELEMENTS_LOCATION->exists($form)) {
      return;
    }

    $fieldset = $this->formElementsBuilder->buildMessageColorsFieldset($themeName);
    self::FORM_ELEMENTS_LOCATION->addField($form, 'form__msg_colors_fieldset', $fieldset);
  }

  /**
   * Adds the message design picker and Dark checkbox to Appearance.
   *
   * The four designs render as thumbnail cards over native radios, so the
   * keyboard, the checked state and the label stay core's; the thumbnail is
   * a static SVG painted from apex_form's admin CSS (decorative, the name is
   * the label). The options come from ApexFormDefaults::MSG_DESIGN_LIBRARIES,
   * the one list of designs.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE when the fields were added (the tab exists).
   */
  private function addMessageDesignSettings(array &$form, string $themeName): bool {
    if (!self::MESSAGES_DESIGN_LOCATION->exists($form)) {
      return FALSE;
    }

    // Literal t() calls per design, for the POT; keyed by machine name.
    $names = [
      'editorial' => $this->t('Editorial'),
      'product' => $this->t('Product'),
      'structured' => $this->t('Structured'),
      'classic' => $this->t('Classic'),
    ];
    $clues = [
      'editorial' => $this->t('A calm, text-first note with a thin accent line.'),
      'product' => $this->t('A rounded capsule with a bold icon (default).'),
      'structured' => $this->t('A framed panel with a title bar.'),
      'classic' => $this->t('The original APEX message box.'),
    ];

    $options = [];
    foreach (array_keys(ApexFormDefaults::MSG_DESIGN_LIBRARIES) as $design) {
      $options[$design] = $names[$design] ?? $design;
    }

    $stored = $this->themeSettingsProvider->getSetting('form__msg_design_value', $themeName);
    $current = is_string($stored) && isset($options[$stored]) ? $stored : ApexFormDefaults::MSG_DESIGN;

    $radios = [
      '#type' => 'radios',
      '#title' => $this->t('Message design'),
      '#description' => $this->t('Choose how status, warning, error and info messages look. Toast notifications use the same design. The four message colors are set under Global → Form Elements → Message Colors.'),
      '#options' => $options,
      '#default_value' => $current,
      '#required' => TRUE,
      '#attributes' => ['class' => ['apex-msg-design__options']],
      '#weight' => 10,
    ];
    // Radios::processRadios() fills each child with `+=`, so the clue, the
    // card class and the thumbnail hook set here survive.
    foreach (array_keys($options) as $design) {
      $radios[$design] = [
        '#description' => $clues[$design] ?? NULL,
        '#wrapper_attributes' => [
          'class' => [
            'apex-msg-design__option',
            'apex-msg-design__option--' . $design,
          ],
        ],
      ];
    }
    self::MESSAGES_DESIGN_LOCATION->addField($form, 'form__msg_design_value', $radios);

    $dark = $this->themeSettingsProvider->getSetting('form__msg_dark_on', $themeName);
    self::MESSAGES_DESIGN_LOCATION->addField($form, 'form__msg_dark_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Dark'),
      '#description' => $this->t('Always show messages and toasts dark, with any design, even on a light page. When off, messages follow the page: light on a light page, dark on a dark one.'),
      '#default_value' => is_bool($dark) ? $dark : (bool) ($dark ?? ApexFormDefaults::MSG_DARK_ON),
      '#weight' => 20,
      '#attributes' => ['data-module' => 'apex_form'],
    ]);

    $form['#attached']['library'][] = 'apex_form/messages-design-admin';
    return TRUE;
  }

  /**
   * Keeps the message design defaults out of THEME.settings.
   *
   * Only the two keys this module adds to Messages > Appearance are dropped, so
   * no other apex_form key changes how it is stored.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public function dropMessageDesignDefaultsSubmit(array &$form, FormStateInterface $form_state): void {
    $this->defaultDropper->drop($form_state, ApexFormDefaults::MSG_DESIGN_SETTINGS);
  }

  /**
   * Keeps the "Filter links" switches out of THEME.settings while they are off.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public function dropRegionFilterDefaultsSubmit(array &$form, FormStateInterface $form_state): void {
    $this->defaultDropper->drop($form_state, array_fill_keys(array_values(ApexFormDefaults::FILTER_REGIONS), ApexFormDefaults::FILTER_ON));
  }

  /**
   * Adds field display settings to the Interface Behavior tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addFieldDisplaySettings(array &$form, string $themeName): void {
    if (!self::INTERFACE_LOCATION->exists($form)) {
      return;
    }

    $fields = $this->buildFieldDisplaySettings($themeName);
    foreach ($fields as $fieldName => $fieldDefinition) {
      if (!is_string($fieldName)) {
        continue;
      }
      self::INTERFACE_LOCATION->addField($form, $fieldName, $fieldDefinition);
    }
  }

  /**
   * Builds the field display settings form fields.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return array<array-key, array<string, mixed>>
   *   Array of field definitions.
   */
  private function buildFieldDisplaySettings(string $themeName): array {
    $fields = [];

    $savedTypes = $this->themeSettingsProvider
      ->getSetting('form__inline_field_types_list', $themeName);
    // Clean saved values: filter out unchecked (0/falsy) and reindex.
    // On first install, default to all field types enabled.
    // Translate options at the output boundary (literals for static analysis /
    // POT).
    $translatedOptions = [
      'entity_reference' => $this->t('Entity Reference (taxonomy terms, users, nodes)'),
      'list_string' => $this->t('List (text)'),
      'list_integer' => $this->t('List (integer)'),
      'list_float' => $this->t('List (float)'),
      'link' => $this->t('Link'),
      'email' => $this->t('Email'),
      'string' => $this->t('Text (plain)'),
    ];

    // `telephone` comes from a core module that is optional on D11 and
    // removed in D12; apex_form does not depend on it, so the option is gated.
    if ($this->moduleHandler->moduleExists('telephone')) {
      $translatedOptions['telephone'] = $this->t('Telephone');
    }

    $defaultValues = is_array($savedTypes)
      ? array_values(array_filter($savedTypes))
      : array_keys($translatedOptions);

    $fields['form__inline_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Inline Multi-Value Fields'),
      '#description' => $this->t(
        'Select which field types should display their items horizontally (inline) when they have multiple values. Unselected types will stack items vertically. This applies to all fields of the selected types across the entire site.'
      ),
      '#weight' => 15,
      '#attributes' => ['data-module' => 'apex_form'],
      'form__inline_field_types_list' => [
        '#type' => 'checkboxes',
        '#title' => $this->t('Field types to display inline'),
        '#options' => $translatedOptions,
        '#default_value' => $defaultValues,
      ],
    ];

    return $fields;
  }

  /**
   * Adds the "Filter links" switch to each region that can have the box.
   *
   * The off-canvas navigation is a single region with its own Region
   * Configuration tab. The two sidebars are slots of the grouped Main
   * Container, so their switches sit together on its Layout tab. A pane that
   * is not built (a single region holding no block) is skipped.
   *
   * @param array<string, mixed> $form
   *   The theme settings form.
   * @param string $themeName
   *   The theme being configured.
   */
  private function addRegionFilterSettings(array &$form, string $themeName): void {
    $description = $this->t('Adds a box at the top of the region. As a visitor types, the region shows only the links whose text matches, each with its path; clearing the box or pressing Escape brings everything back. It searches the links already in the region, not the site.');

    // Off-canvas navigation: its own Region Configuration tab.
    if (isset($form['apex_settings']['nav_offcanvas']['region_configuration'])) {
      $key = ApexFormDefaults::FILTER_REGIONS['nav_offcanvas'];
      $form['apex_settings']['nav_offcanvas']['region_configuration'][$key] = [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId($key),
        '#title' => $this->t('Filter links box'),
        '#description' => $description,
        '#default_value' => $this->regionFilterBuilder->isOn('nav_offcanvas', $themeName) ? 1 : 0,
        '#weight' => 90,
        '#attributes' => ['data-module' => 'apex_form'],
      ];
    }

    // Sidebars: slots of the Main Container, on its Layout tab.
    if (isset($form['apex_settings']['main_container']['region_configuration'])) {
      $fieldset = [
        '#type' => 'fieldset',
        '#title' => $this->t('Filter links box'),
        '#description' => $description,
        '#weight' => 90,
        '#attributes' => ['data-module' => 'apex_form'],
      ];
      $labels = [
        'sidebar_first' => $this->t('Sidebar First'),
        'sidebar_second' => $this->t('Sidebar Second'),
      ];
      foreach ($labels as $region => $label) {
        if (!is_string($region)) {
          continue;
        }
        $key = ApexFormDefaults::FILTER_REGIONS[$region];
        $fieldset[$key] = [
          '#type' => 'checkbox',
          '#id' => ApexFormLocation::fieldNameToId($key),
          '#title' => $label,
          '#default_value' => $this->regionFilterBuilder->isOn($region, $themeName) ? 1 : 0,
        ];
      }
      $form['apex_settings']['main_container']['region_configuration']['form__filter_sidebars'] = $fieldset;
    }
  }

}
