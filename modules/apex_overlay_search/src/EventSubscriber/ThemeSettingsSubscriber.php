<?php

declare(strict_types=1);

namespace Drupal\apex_overlay_search\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\apex\Service\Form\Dimension\DimensionValueValidator;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\apex_overlay_search\ApexOverlaySearchDefaults;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_overlay_search theme settings form integration.
 *
 * Adds search overlay configuration settings to the APEX theme settings form.
 * Settings control the slide-down search overlay container behavior and
 * appearance.
 *
 * Priority 36 ensures search overlay settings are added after region structure.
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
   * @param \Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface $dimensionFieldBuilder
   *   The shared px/rem dimension field builder.
   * @param \Drupal\apex\Service\Security\SvgSanitizerInterface $svgSanitizer
   *   The shared SVG sanitizer (same instance used on render).
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory, used to persist the sanitized trigger SVG.
   * @param \Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface $schemaBounds
   *   Derives every bound this form shows from the config schema, so the
   *   form can never be stricter than what storage accepts.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly DimensionFieldBuilderInterface $dimensionFieldBuilder,
    private readonly SvgSanitizerInterface $svgSanitizer,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly SchemaBoundResolverInterface $schemaBounds,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 36],
    ];
  }

  /**
   * Adds search overlay settings to theme settings form.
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

    // Check if the overlay_search section exists.
    if (!isset($form['apex_settings']['overlay_search'])) {
      return;
    }

    // Admin CSS/JS is provided by apex/admin-settings (attached by
    // ThemeSettingsBuilder); its generic dimension behavior reads the
    // data-apex-dim-* ranges this module's fields emit.
    //
    // Add settings to each tab.
    $this->addTriggerSettings($form, $themeName);
    $this->addBehaviorSettings($form, $themeName);
    $this->addAccessibilitySettings($form, $themeName);
    $this->addLayoutSettings($form, $themeName);
    $this->addAdvancedSettings($form, $themeName);

    // Sanitize the custom trigger SVG on save (defense in depth) so raw
    // untrusted markup never rests in config; rendering re-sanitizes with the
    // same shared sanitizer. Runs after core's save, matching apex_off_canvas.
    $form['#submit'][] = [$this, 'submitForm'];

    // Restore the defaults behind a switched-off toggle. Unshifted so it runs
    // before core's save writes the values; the sanitizer above then sees the
    // default (empty) SVG and has nothing to do.
    array_unshift($form['#submit'], [static::class, 'resetGatedSettingsSubmit']);

    $event->setForm($form);
  }

  /**
   * Restores the defaults behind the default-trigger toggle when it is off.
   *
   * CLAUDE.md rule 27a. Core writes every posted value into THEME.settings
   * and `#states` only hides a field, so the hidden SVG textarea still posts;
   * skipping the write would not leave the value alone. This module's
   * defaults ship in the theme's install config and it has no dropper, so the
   * default is what core stores. A toggle absent from the submitted values is
   * skipped, which keeps this safe when the trigger tab was not rendered.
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
    foreach (ApexOverlaySearchDefaults::gatedSettings() as $toggle => $gated) {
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
   * Persists a sanitized copy of the custom trigger SVG.
   *
   * Core stores the raw textarea value; this runs afterwards and overwrites it
   * so the value at rest in {theme}.settings is clean, not a stored-XSS payload
   * exported to YAML.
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

    $rawSvg = (string) $form_state->getValue('overlay_search__trigger_svg', '');
    if ($rawSvg === '') {
      return;
    }

    $sanitized = $this->svgSanitizer->sanitize($rawSvg);
    if ($sanitized === $rawSvg) {
      return;
    }

    $this->configFactory->getEditable($themeName . '.settings')
      ->set('overlay_search__trigger_svg', $sanitized)
      ->save();
  }

  /**
   * Adds trigger settings to the Trigger Settings tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addTriggerSettings(array &$form, string $themeName): void {
    if (!isset($form['apex_settings']['overlay_search']['trigger_settings'])) {
      return;
    }

    $tab = &$form['apex_settings']['overlay_search']['trigger_settings'];

    $tab['overlay_search__use_default_trigger'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('overlay_search__use_default_trigger'),
      '#title' => $this->t('Use default search trigger button'),
      '#description' => $this->t('When enabled, a search icon button will be displayed in the header. Disable to use only custom trigger selectors.'),
      '#default_value' => $this->getBoolSetting('overlay_search__use_default_trigger', $themeName, ApexOverlaySearchDefaults::USE_DEFAULT_TRIGGER),
    ];

    $tab['overlay_search__custom_triggers'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Custom Trigger Selectors'),
      '#description' => $this->t('Comma-separated CSS selectors for additional elements that should open the search overlay (e.g., ".my-search-btn, #custom-search-trigger").'),
      '#default_value' => $this->getStringSetting('overlay_search__custom_triggers', $themeName) ?? ApexOverlaySearchDefaults::CUSTOM_TRIGGERS,
    ];
    // Bound DERIVED from the config schema, never typed here: a form
    // stricter than storage locks on a value a legal write produced.
    $tab['overlay_search__custom_triggers'] = $this->schemaBounds->applyStringBound(
      $tab['overlay_search__custom_triggers'],
      'apex_apex_overlay_search.theme_settings',
      'overlay_search__custom_triggers',
    );

    $tab['overlay_search__trigger_svg'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Custom SVG Icon'),
      '#description' => $this->t('Enter custom SVG code to replace the default search icon. Leave empty to use the default icon.'),
      '#default_value' => $this->getStringSetting('overlay_search__trigger_svg', $themeName) ?? ApexOverlaySearchDefaults::TRIGGER_SVG,
      '#rows' => 4,
      '#states' => [
        'visible' => [
          ApexFormLocation::getElementSelector(
            'apex_settings[overlay_search][trigger_settings][overlay_search__use_default_trigger]',
            'overlay_search__use_default_trigger'
          ) => ['checked' => TRUE],
        ],
      ],
    ];
  }

  /**
   * Adds behavior settings to the Behavior Settings tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addBehaviorSettings(array &$form, string $themeName): void {
    if (!isset($form['apex_settings']['overlay_search']['behavior_settings'])) {
      return;
    }

    $tab = &$form['apex_settings']['overlay_search']['behavior_settings'];

    $tab['overlay_search__animation_duration'] = [
      '#type' => 'number',
      '#title' => $this->t('Animation Duration'),
      '#description' => $this->t('Duration of slide animation in milliseconds.'),
      '#default_value' => $this->getIntSetting('overlay_search__animation_duration', $themeName) ?? ApexOverlaySearchDefaults::ANIMATION_DURATION,
      '#step' => 50,
      '#field_suffix' => 'ms',
    ];
    // Bound DERIVED from the config schema, never typed here: a form
    // stricter than storage locks on a value a legal write produced.
    $tab['overlay_search__animation_duration'] = $this->schemaBounds->applyNumericBound(
      $tab['overlay_search__animation_duration'],
      'apex_apex_overlay_search.theme_settings',
      'overlay_search__animation_duration',
    );

    $tab['overlay_search__close_on_escape'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Close on Escape key'),
      '#description' => $this->t('Close the search overlay when the Escape key is pressed.'),
      '#default_value' => $this->getBoolSetting('overlay_search__close_on_escape', $themeName, ApexOverlaySearchDefaults::CLOSE_ON_ESCAPE),
    ];

    $tab['overlay_search__close_on_outside_click'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Close on outside click'),
      '#description' => $this->t('Close the search overlay when clicking outside of it.'),
      '#default_value' => $this->getBoolSetting('overlay_search__close_on_outside_click', $themeName, ApexOverlaySearchDefaults::CLOSE_ON_OUTSIDE_CLICK),
    ];
  }

  /**
   * Adds accessibility settings to the Accessibility tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addAccessibilitySettings(array &$form, string $themeName): void {
    if (!isset($form['apex_settings']['overlay_search']['accessibility'])) {
      return;
    }

    $tab = &$form['apex_settings']['overlay_search']['accessibility'];

    $tab['overlay_search__focus_trap'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable focus trap'),
      '#description' => $this->t('Keep keyboard focus within the search overlay while open. Recommended for accessibility.'),
      '#default_value' => $this->getBoolSetting('overlay_search__focus_trap', $themeName, ApexOverlaySearchDefaults::FOCUS_TRAP),
    ];

    $tab['overlay_search__announce_to_screen_readers'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Announce to screen readers'),
      '#description' => $this->t('Announce overlay open/close state to screen readers using ARIA live regions.'),
      '#default_value' => $this->getBoolSetting('overlay_search__announce_to_screen_readers', $themeName, ApexOverlaySearchDefaults::ANNOUNCE_TO_SCREEN_READERS),
    ];

    $tab['overlay_search__return_focus_on_close'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Return focus on close'),
      '#description' => $this->t('Return focus to the trigger element when the overlay is closed.'),
      '#default_value' => $this->getBoolSetting('overlay_search__return_focus_on_close', $themeName, ApexOverlaySearchDefaults::RETURN_FOCUS_ON_CLOSE),
    ];

    $tab['overlay_search__auto_focus_input'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Auto-focus search input'),
      '#description' => $this->t('Automatically focus the search input field when the overlay opens.'),
      '#default_value' => $this->getBoolSetting('overlay_search__auto_focus_input', $themeName, ApexOverlaySearchDefaults::AUTO_FOCUS_INPUT),
    ];
  }

  /**
   * Adds layout settings to the Layout Settings tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addLayoutSettings(array &$form, string $themeName): void {
    if (!isset($form['apex_settings']['overlay_search']['layout_settings'])) {
      return;
    }

    $tab = &$form['apex_settings']['overlay_search']['layout_settings'];

    // Add explanatory markup about overlay structure.
    $tab['layout_info'] = [
      '#type' => 'markup',
      '#markup' => '<p class="description">' . $this->t('The search overlay opens as a full-page layer covering 100% of the viewport. Width and Top Spacing control the inner search panel. Max Height limits the overall overlay.')->render() . '</p>',
      '#weight' => -10,
    ];

    // Panel Max Width - applies to inner search panel.
    $tab['overlay_search__content_max_width'] = $this->buildDimensionField(
      'overlay_search__content_max_width',
      $this->t('Panel Width'),
      $themeName,
      ApexOverlaySearchDefaults::CONTENT_MAX_WIDTH_VALUE,
      ApexOverlaySearchDefaults::CONTENT_MAX_WIDTH_UNIT,
      $this->t('Maximum width of the search panel. The panel is horizontally centered within the overlay. Default: 1100px')
    );

    // Panel Top Spacing - applies to inner search panel.
    $tab['overlay_search__content_margin_top'] = $this->buildDimensionField(
      'overlay_search__content_margin_top',
      $this->t('Panel Top Spacing'),
      $themeName,
      ApexOverlaySearchDefaults::CONTENT_MARGIN_TOP_VALUE,
      ApexOverlaySearchDefaults::CONTENT_MARGIN_TOP_UNIT,
      $this->t('Padding above the content inside the panel. For longer content, increase this value so the content starts visible when the overlay opens. Default: 74px')
    );

    // Overlay Max Height - applies to outer container.
    $tab['overlay_search__content_max_height'] = $this->buildDimensionField(
      'overlay_search__content_max_height',
      $this->t('Overlay Max Height'),
      $themeName,
      ApexOverlaySearchDefaults::CONTENT_MAX_HEIGHT_VALUE,
      ApexOverlaySearchDefaults::CONTENT_MAX_HEIGHT_UNIT,
      $this->t('Maximum height the overlay can expand to. Limits how far down it slides from the top of the viewport. Content scrolls if it exceeds this height. Default: 500px')
    );
  }

  /**
   * Adds advanced settings to the Advanced Settings tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addAdvancedSettings(array &$form, string $themeName): void {
    if (!isset($form['apex_settings']['overlay_search']['advanced_settings'])) {
      return;
    }

    $tab = &$form['apex_settings']['overlay_search']['advanced_settings'];

    // Z-index + background opacity — same row.
    $tab['zindex_opacity_row'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $tab['zindex_opacity_row']['overlay_search__z_index'] = [
      '#type' => 'number',
      '#title' => $this->t('Z-Index'),
      '#description' => $this->t('The z-index value for the search overlay.'),
      '#default_value' => $this->getIntSetting('overlay_search__z_index', $themeName) ?? ApexOverlaySearchDefaults::Z_INDEX,
    ];
    // Bound DERIVED from the config schema, never typed here: a form
    // stricter than storage locks on a value a legal write produced.
    $tab['zindex_opacity_row']['overlay_search__z_index'] = $this->schemaBounds->applyNumericBound(
      $tab['zindex_opacity_row']['overlay_search__z_index'],
      'apex_apex_overlay_search.theme_settings',
      'overlay_search__z_index',
    );
    $tab['zindex_opacity_row']['overlay_search__background_opacity'] = [
      '#type' => 'number',
      '#title' => $this->t('Background Opacity'),
      '#description' => $this->t('Opacity of the background (0-100%). Uses the background color from Color Settings.'),
      '#default_value' => $this->getIntSetting('overlay_search__background_opacity', $themeName) ?? ApexOverlaySearchDefaults::BACKGROUND_OPACITY,
      '#field_suffix' => '%',
    ];
    // Bound DERIVED from the config schema, never typed here: a form
    // stricter than storage locks on a value a legal write produced.
    $tab['zindex_opacity_row']['overlay_search__background_opacity'] = $this->schemaBounds->applyNumericBound(
      $tab['zindex_opacity_row']['overlay_search__background_opacity'],
      'apex_apex_overlay_search.theme_settings',
      'overlay_search__background_opacity',
    );
  }

  /**
   * Builds a dimension field with value input and unit dropdown.
   *
   * Resolves the stored value + unit and this field's px bounds, then delegates
   * the markup to the shared builder, which emits the .apex-admin-dim container
   * plus the data-apex-dim-* range attributes the generic admin JS reads.
   *
   * @param string $name
   *   The base name for the field (e.g., 'overlay_search__content_max_width').
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The field label.
   * @param string $themeName
   *   The theme machine name.
   * @param float|int $defaultValue
   *   The default numeric value.
   * @param string $defaultUnit
   *   The default unit ('px' or 'rem').
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   Help text for the field.
   *
   * @return array<string, mixed>
   *   The form element render array.
   */
  private function buildDimensionField(
    string $name,
    string|TranslatableMarkup $label,
    string $themeName,
    float|int $defaultValue,
    string $defaultUnit,
    string|TranslatableMarkup $description,
  ): array {
    // Read as float: rem values are fractional.
    $currentValue = $this->getFloatSetting($name . '_value', $themeName) ?? $defaultValue;
    $currentUnit = $this->getStringSetting($name . '_unit', $themeName) ?? $defaultUnit;

    // The bounds owner derives the rem pair and step from the px pair, so
    // unit flips keep value and the render clamp matches this field.
    $range = ApexOverlaySearchDefaults::dimensionRange($name);

    return $this->dimensionFieldBuilder->build(
      $name,
      $label,
      $description,
      $currentValue,
      $currentUnit,
      $range,
      // The range check runs first, on the raw submitted string, because the
      // float cast turns a non-numeric POST into an ordinary-looking 0.0.
      // Declaring '#element_validate' suppresses core's Number validation
      // (FormBuilder::doBuildForm() merges defaults with "+="), so both
      // callbacks supply the whole gate; see DimensionValueValidator. Zero is
      // not allowed: a 0px panel is below the floor.
      [
        '#element_validate' => [
          [DimensionValueValidator::class, 'validateDimensionValue'],
          [DimensionValueValidator::class, 'preserveFloatValue'],
        ],
      ],
      ['data-apex-overlay-search-field' => $name],
    );
  }

}
