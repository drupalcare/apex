<?php

declare(strict_types=1);

namespace Drupal\apex_animation\EventSubscriber;

use Drupal\apex_animation\ApexAnimationDefaults;
use Drupal\apex_animation\Service\Animation\AnimationFormBuilderInterface;
use Drupal\apex_animation\Service\Animation\AnimationOptionsProviderInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Form\FieldValueReporter;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_animation theme settings form integration.
 *
 * Adds animation form fields including:
 * - Text animations (site name, page title gradients)
 * - Page-level animations (page load, scroll opacity, view transitions),
 *   which live in the shared Loading & Transitions accordion
 * - Region border animations for grouped regions.
 *
 * Uses ApexFormLocation for type-safe form path access.
 * Priority 50 ensures animation settings are added after typography.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * The form location for header typography settings.
   */
  private const LOCATION_HEADER = ApexFormLocation::HEADER_TYPOGRAPHY;

  /**
   * Where the explanation goes: the shared "what happens on click" pane.
   *
   * These effects answer the same question as apex_preloader's overlay and
   * apex_performance's prefetch, so they are shown together.
   */
  private const LOCATION_ON_CLICK = ApexFormLocation::LOADING_ON_CLICK;

  /**
   * Where the durations go: the detail pane, last in the accordion.
   */
  private const LOCATION_TRANSITIONS = ApexFormLocation::LOADING_TRANSITIONS;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex_animation\Service\Animation\AnimationFormBuilderInterface $formBuilder
   *   The animation form builder service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   The suite's one color field.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps this module's defaults out of THEME.settings on save.
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   The merged schema's defaults: the dropper's map, with no new copy.
   */
  public function __construct(
    private readonly AnimationFormBuilderInterface $formBuilder,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly SchemaDefaultsResolverInterface $schemaDefaults,
  ) {}

  /**
   * Reads a theme setting for the given theme.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string $theme
   *   The theme machine name.
   *
   * @return mixed
   *   The stored setting value, or NULL when unset.
   */
  private function setting(string $key, string $theme): mixed {
    return $this->themeSettingsProvider->getSetting($key, $theme);
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 50],
    ];
  }

  /**
   * Adds animation form fields to theme settings form.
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

    // Admin CSS provided by apex/admin-settings (attached by
    // apex_theme_settings).
    // Add site name animation to Header > Typography settings.
    if ($event->locationExists(self::LOCATION_HEADER)) {
      $headerElement = &self::LOCATION_HEADER->getElement($form);

      // Animation select + speed select — same row.
      $siteNameAnimation = $this->formBuilder->buildSiteNameAnimationSelect(
        $this->setting('animation__site_name', $themeName)
      );
      $siteNameAnimation['#attributes']['data-module'] = 'apex_animation';

      $siteNameSpeed = $this->formBuilder->buildAnimationSpeedSelect(
        $this->setting('animation__site_name_speed', $themeName)
      );
      $siteNameSpeed['#attributes']['data-module'] = 'apex_animation';

      $headerElement['site_name_animation_row'] = [
        '#type' => 'container',
        '#weight' => 10,
        '#attributes' => [
          'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
        ],
      ];
      $headerElement['site_name_animation_row']['animation__site_name'] = $siteNameAnimation;
      $headerElement['site_name_animation_row']['animation__site_name_speed'] = $siteNameSpeed;
    }

    // Add page title animation to Title section if exists.
    if (isset($form['apex_settings']['title']['typography_settings'])) {
      $titleTab = &$form['apex_settings']['title']['typography_settings'];

      $pageTitleAnimation = $this->formBuilder->buildPageTitleAnimationSelect(
        $this->setting('animation__title', $themeName)
      );
      $pageTitleAnimation['#attributes']['data-module'] = 'apex_animation';

      $pageTitleSpeed = $this->formBuilder->buildAnimationSpeedSelect(
        $this->setting('animation__title_speed', $themeName)
      );
      $pageTitleSpeed['#attributes']['data-module'] = 'apex_animation';

      // Animation select + speed select — same row.
      $titleTab['title_animation_row'] = [
        '#type' => 'container',
        '#weight' => 10,
        '#attributes' => [
          'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
        ],
      ];
      $titleTab['title_animation_row']['animation__title'] = $pageTitleAnimation;
      $titleTab['title_animation_row']['animation__title_speed'] = $pageTitleSpeed;
    }

    // Add the three page-level animations to Loading & Transitions.
    $this->addLoadingAndTransitions($form, $themeName);

    // Add border animation checkboxes to grouped regions (top, bottom, footer).
    $this->addRegionBorderAnimations($form, $themeName);

    // Both unshifted so they run before core's save writes the values. The
    // drop is unshifted first so it runs second, and drops the defaults the
    // reset just wrote (the apex_table order).
    array_unshift($form['#submit'], [$this, 'dropDefaultsSubmit']);
    array_unshift($form['#submit'], [static::class, 'resetGatedSettingsSubmit']);

    $event->setForm($form);
  }

  /**
   * Keeps this module's schema defaults out of THEME.settings.
   *
   * Core saves every rendered value and each field renders `stored ??
   * default`, so without this an untouched save stores the defaults. Runs
   * after resetGatedSettingsSubmit() and before core's save. The map is the
   * merged schema's defaults for this module's prefix, so it adds no copy of
   * any default; this module has no submission-dependent default to add.
   *
   * Not static like the reset, because it needs two services: the subscriber
   * enters the form array, as apex_table's and apex_preloader's handlers
   * already do. The theme settings form carries no `#ajax` today.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public function dropDefaultsSubmit(array &$form, FormStateInterface $form_state): void {
    $prefix = SettingsKeyPrefix::forModule('apex_animation');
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
   * Restores the defaults behind every animation toggle that is switched off.
   *
   * Core writes every posted value and '#states' is client-side only, so a
   * hidden fieldset still posts; without this the values would reappear when
   * the toggle is re-checked. A toggle absent from the submitted values is
   * skipped, since its fieldset is only added where its location exists.
   *
   * Static because it needs no service; dropDefaultsSubmit() is the handler
   * that does.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function resetGatedSettingsSubmit(array &$form, FormStateInterface $form_state): void {
    foreach (ApexAnimationDefaults::gatedSettings() as $toggle => $gated) {
      if (!$form_state->hasValue($toggle) || $form_state->getValue($toggle)) {
        continue;
      }

      foreach ($gated as $setting => $default) {
        // Keys come from a constant map; the guard is required on every
        // keyed traversal.
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($setting)) {
          continue;
        }
        $form_state->setValue($setting, $default);
      }
    }
  }

  /**
   * Rejects an animated-border color that is not a six-digit hex.
   *
   * The HTML `pattern` attribute is only enforced by browsers, so drush or a
   * script could store any value. Empty is valid and means "use the region's
   * own color".
   *
   * Static because '#element_validate' callbacks are stored in the serialized
   * form array.
   *
   * @param array<string, mixed> $element
   *   The form element being validated.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function validateBorderColor(array &$element, FormStateInterface $form_state): void {
    // Named entry point referenced by cached form arrays; the rule is owned
    // by the parent, shared with apex_style's identical border fieldset.
    FieldValueReporter::validateHexColor($element, $form_state);
  }

  /**
   * Adds the three page-level animations to Loading & Transitions.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addLoadingAndTransitions(array &$form, string $themeName): void {
    if (!self::LOCATION_ON_CLICK->exists($form)
      || !self::LOCATION_TRANSITIONS->exists($form)) {
      return;
    }

    // Pane 1 is explanation only. Each module writes its own paragraph so the
    // parent never names sub-modules and the text vanishes with the module.
    // Clear the parent's "enable apex_animation" placeholder first.
    $detailPane = &self::LOCATION_TRANSITIONS->getElement($form);
    if (is_array($detailPane)) {
      unset($detailPane['animation_info']);
    }
    unset($detailPane);

    $onClick = &self::LOCATION_ON_CLICK->getElement($form);
    // No markup inside t(): core's item_list supplies the list markup.
    $onClick['animation_explainer'] = [
      '#type' => 'container',
      '#weight' => -60,
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'strong',
        '#value' => $this->t('Motion'),
      ],
      'lead' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Three separate effects, each switched on beside its own settings under "Transitions & fades".'),
      ],
      'items' => [
        '#theme' => 'item_list',
        '#items' => [
          $this->t('View transitions morph the shared header, navigation and footer between pages instead of hard-cutting. They photograph whatever is on screen at each end, so a preloader overlay covering the change makes them do nothing visible.'),
          $this->t('Page-load fade fades the whole page in on every load.'),
          $this->t('Scroll fade fades each block in as it is scrolled to. It keeps running after the page has arrived, so it is the one effect here that does not compete with the others.'),
        ],
      ],
    ];

    // Each switch sits directly above the settings it gates.
    $detail = &self::LOCATION_TRANSITIONS->getElement($form);

    $detail['view_transitions_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('View Transitions'),
      '#weight' => 0,
      '#attributes' => [
        'class' => ['apex-admin-fieldset--bordered'],
        'data-module' => 'apex_animation',
      ],
    ];
    $detail['view_transitions_fieldset']['animation__view_transitions_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Morph regions with view transitions'),
      '#description' => $this->t('Shared region containers (header, navigation, footer) morph smoothly between page navigations instead of flashing. Browsers without View Transitions API support navigate normally.'),
      '#default_value' => $this->setting('animation__view_transitions_on', $themeName) ?? ApexAnimationDefaults::VIEW_TRANSITIONS_ON,
      '#attributes' => ['data-module' => 'apex_animation'],
    ];
    $detail['view_transitions_fieldset']['view_transitions_settings'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--single'],
      ],
      '#states' => [
        'visible' => [
          ':input[name="animation__view_transitions_on"]' => ['checked' => TRUE],
        ],
      ],
    ];
    $detail['view_transitions_fieldset']['view_transitions_settings']['animation__view_transitions_duration_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Duration'),
      '#description' => $this->t('How long the morph animation takes between page navigations.'),
      '#default_value' => $this->setting('animation__view_transitions_duration_value', $themeName) ?? ApexAnimationDefaults::VIEW_TRANSITIONS_DURATION,
      '#min' => 50,
      '#max' => 1000,
      '#step' => 50,
      '#field_suffix' => 'ms',
    ];

    $detail['page_load_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Page Load Animation'),
      '#weight' => 10,
      '#attributes' => [
        'class' => ['apex-admin-fieldset--bordered'],
        'data-module' => 'apex_animation',
      ],
    ];
    $detail['page_load_fieldset']['animation__page_load_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Fade the whole page in on load'),
      '#description' => $this->t('The entire page fades in smoothly when first loaded, preventing the abrupt flash of unstyled content.'),
      '#default_value' => $this->setting('animation__page_load_on', $themeName) ?? ApexAnimationDefaults::PAGE_LOAD_ON,
      '#attributes' => ['data-module' => 'apex_animation'],
    ];
    $detail['page_load_fieldset']['page_load_settings'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--single'],
      ],
      '#states' => [
        'visible' => [
          ':input[name="animation__page_load_on"]' => ['checked' => TRUE],
        ],
      ],
    ];
    $detail['page_load_fieldset']['page_load_settings']['animation__page_load_duration_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Duration'),
      '#description' => $this->t('How long the fade-in takes from transparent to fully visible.'),
      '#default_value' => $this->setting('animation__page_load_duration_value', $themeName) ?? ApexAnimationDefaults::PAGE_LOAD_DURATION,
      '#min' => 100,
      '#max' => 2000,
      '#step' => 50,
      '#field_suffix' => 'ms',
    ];

    $detail['scroll_opacity_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Scroll Fade-In Animation'),
      '#weight' => 20,
      '#attributes' => [
        'class' => ['apex-admin-fieldset--bordered'],
        'data-module' => 'apex_animation',
      ],
    ];
    $detail['scroll_opacity_fieldset']['animation__scroll_opacity_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Fade content in as it is scrolled to'),
      '#description' => $this->t('Content blocks start invisible and smoothly fade in as they enter the viewport while scrolling down the page.'),
      '#default_value' => $this->setting('animation__scroll_opacity_on', $themeName) ?? ApexAnimationDefaults::SCROLL_OPACITY_ON,
      '#attributes' => ['data-module' => 'apex_animation'],
    ];
    $detail['scroll_opacity_fieldset']['scroll_opacity_settings'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
      '#states' => [
        'visible' => [
          ':input[name="animation__scroll_opacity_on"]' => ['checked' => TRUE],
        ],
      ],
    ];
    $detail['scroll_opacity_fieldset']['scroll_opacity_settings']['animation__scroll_opacity_fade_in_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Fade-in duration'),
      '#description' => $this->t('How long a block takes to reach full opacity as it scrolls into view.'),
      '#default_value' => $this->setting('animation__scroll_opacity_fade_in_value', $themeName) ?? ApexAnimationDefaults::SCROLL_OPACITY_FADE_IN,
      '#min' => 100,
      '#max' => 3000,
      '#step' => 50,
      '#field_suffix' => 'ms',
    ];
    $detail['scroll_opacity_fieldset']['scroll_opacity_settings']['animation__scroll_opacity_fade_out_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Fade-out duration'),
      '#description' => $this->t('How long a block takes to fade out as it drops below the bottom of the viewport when you scroll back up.'),
      '#default_value' => $this->setting('animation__scroll_opacity_fade_out_value', $themeName) ?? ApexAnimationDefaults::SCROLL_OPACITY_FADE_OUT,
      '#min' => 100,
      '#max' => 3000,
      '#step' => 50,
      '#field_suffix' => 'ms',
    ];
    $detail['scroll_opacity_fieldset']['scroll_opacity_settings']['animation__scroll_opacity_zone_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Animation zone'),
      '#description' => $this->t('Percentage of viewport height where the fade occurs. Smaller is quicker; larger is gradual.'),
      '#default_value' => $this->setting('animation__scroll_opacity_zone_value', $themeName) ?? ApexAnimationDefaults::SCROLL_OPACITY_ZONE,
      '#min' => 5,
      '#max' => 50,
      '#step' => 1,
      '#field_suffix' => '%',
    ];
  }

  /**
   * Adds animation settings to grouped regions.
   *
   * Adds animated border fields and hover animation checkbox to the
   * Styling & Design tab of top, bottom, and footer container regions.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addRegionBorderAnimations(array &$form, string $themeName): void {
    // Derived from the const the render hook allowlists against.
    $borderStyleOptions = [];
    foreach (AnimationOptionsProviderInterface::REGION_BORDER_STYLES as $style) {
      $borderStyleOptions[$style] = match ($style) {
        'solid' => $this->t('Solid'),
        'dashed' => $this->t('Dashed'),
        'dotted' => $this->t('Dotted'),
        default => $this->t('Double'),
      };
    }

    foreach (AnimationOptionsProviderInterface::ANIMATED_REGIONS as $region) {
      $settingsKey = "{$region}_container";

      if (!isset($form['apex_settings'][$settingsKey]['styling_design'])) {
        continue;
      }

      // Animated border checkbox.
      $form['apex_settings'][$settingsKey]['styling_design']["animation__region_{$region}_border_on"] = [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId("animation__region_{$region}_border_on"),
        '#title' => $this->t('Enable animated border effect'),
        '#description' => $this->t('When enabled, a border traces around the region on hover.'),
        '#default_value' => $this->setting("animation__region_{$region}_border_on", $themeName) ?? ApexAnimationDefaults::REGION_BORDER_ON,
        '#weight' => 100,
        '#attributes' => ['data-module' => 'apex_animation'],
      ];

      // Animated border fields — visible only when checkbox is checked.
      $borderLocation = match ($region) {
        'top' => ApexFormLocation::TOP_CONTAINER_STYLING,
        'bottom' => ApexFormLocation::BOTTOM_CONTAINER_STYLING,
        default => ApexFormLocation::FOOTER_CONTAINER_STYLING,
      };
      // The color field is a picker, so attach its library here rather than
      // unconditionally: without 'styling_design' no picker is built.
      $form['#attached']['library'][] = 'apex/admin-color-picker';

      $form['apex_settings'][$settingsKey]['styling_design']['animated_border_settings'] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Animated Border Settings'),
        '#attributes' => [
          'class' => ['apex-style__border-fieldset'],
          'data-module' => 'apex_animation',
        ],
        '#weight' => 101,
        '#states' => [
          'visible' => [
            $borderLocation->getCheckboxSelector("animation__region_{$region}_border_on") => ['checked' => TRUE],
          ],
        ],
      ];

      $form['apex_settings'][$settingsKey]['styling_design']['animated_border_settings']["animation__region_{$region}_border_width"] = [
        '#type' => 'number',
        '#title' => $this->t('Width'),
        '#default_value' => $this->setting("animation__region_{$region}_border_width", $themeName) ?? ApexAnimationDefaults::REGION_BORDER_WIDTH,
        '#min' => 1,
        '#max' => 20,
        '#field_suffix' => 'px',
        '#attributes' => [
          'class' => ['apex-style__field'],
        ],
      ];

      $form['apex_settings'][$settingsKey]['styling_design']['animated_border_settings']["animation__region_{$region}_border_style"] = [
        '#type' => 'select',
        '#title' => $this->t('Style'),
        '#options' => $borderStyleOptions,
        '#default_value' => $this->setting("animation__region_{$region}_border_style", $themeName) ?? ApexAnimationDefaults::REGION_BORDER_STYLE,
        '#attributes' => [
          'class' => ['apex-style__field'],
        ],
      ];

      // Narrow at the boundary: a non-string reads as unset (NULL), and unset
      // means omit so the CSS falls back to var(--r-border).
      $storedColor = $this->setting(
        "animation__region_{$region}_border_color",
        $themeName,
      );
      $colorValue = is_string($storedColor)
        ? $storedColor
        : ApexAnimationDefaults::REGION_BORDER_COLOR;

      // The builder derives `#maxlength` from the schema and owns the
      // pattern, picker classes and hex guard; the extras below are merged.
      $colorField = $this->colorFieldBuilder->build(
        $this->t('Color'),
        $colorValue,
        'apex_apex_animation.theme_settings',
        "animation__region_{$region}_border_color",
        [],
        [
          'class' => ['apex-style__field'],
          'placeholder' => $this->t('Use region color'),
        ],
        ['class' => ['apex-style__border-color-wrapper']],
      );

      $form['apex_settings'][$settingsKey]['styling_design']['animated_border_settings']["animation__region_{$region}_border_color"] = $colorField;

      $form['apex_settings'][$settingsKey]['styling_design']['animated_border_settings']["animation__region_{$region}_border_radius"] = [
        '#type' => 'number',
        '#title' => $this->t('Radius'),
        '#default_value' => $this->setting("animation__region_{$region}_border_radius", $themeName) ?? ApexAnimationDefaults::REGION_BORDER_RADIUS,
        '#min' => 0,
        '#max' => 100,
        '#field_suffix' => 'px',
        '#attributes' => [
          'class' => ['apex-style__field'],
        ],
      ];

      // Hover scale animation checkbox.
      $form['apex_settings'][$settingsKey]['styling_design']["animation__region_{$region}_hover_on"] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Enable hover scale effect'),
        '#description' => $this->t('When enabled, the region will subtly scale up with a shadow effect when hovered.'),
        '#default_value' => $this->setting("animation__region_{$region}_hover_on", $themeName) ?? ApexAnimationDefaults::REGION_HOVER_ON,
        '#weight' => 110,
        '#attributes' => ['data-module' => 'apex_animation'],
      ];
    }
  }

}
