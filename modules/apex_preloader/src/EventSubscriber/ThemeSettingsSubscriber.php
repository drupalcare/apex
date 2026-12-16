<?php

declare(strict_types=1);

namespace Drupal\apex_preloader\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex_preloader\PreloaderDefaults;
use Drupal\apex_preloader\Service\Preloader\PreloaderDecisionServiceInterface;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\filter\FilterFormatInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds Preloader settings to Global > Preloader with grouped sections.
 *
 * Groups: Visibility & where to show → Appearance → Background & colors
 * → Timing → Progress & message. Admin CSS condenses layout.
 *
 * @package Drupal\apex_preloader\EventSubscriber
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;
  use ThemeSettingsAccessTrait;

  /**
   * Every theme-settings key this module owns starts with this.
   *
   * The module's config namespace; lets
   * purgeDeactivatedPreloaderConfigSubmit() sweep by prefix instead of a
   * roster that goes stale.
   */
  private const CONFIG_PREFIX = 'preloader__';

  /**
   * Constructs the subscriber.
   *
   * Settings are read through the provider. The config factory is used only
   * by purgeDeactivatedPreloaderConfigSubmit(), which deletes this module's
   * keys when it is deactivated; core's ThemeSettingsForm does every other
   * write.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   Builds the four color fields: pattern, picker wrapper, server-side hex
   *   check and the schema-derived `#maxlength`.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads the welcome message's text format, so `#format` is set only when
   *   that format exists. Entity storage rather than core's
   *   FilterFormatRepositoryInterface, which arrived in Drupal 11.4 while
   *   this module supports ^11.3.
   */
  public function __construct(
    TranslationInterface $stringTranslation,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 38],
    ];
  }

  /**
   * Returns the explicit HTML id this module gives one of its tab panes.
   *
   * Core's '#default_tab' takes the HTML id of the details element
   * (VerticalTabs.php:16); an id matching no element is silently ignored
   * (core/misc/vertical-tabs.js:104-119).
   *
   * The id cannot be derived from the tab key alone: core would build
   * 'edit-behavior' (FormBuilder.php:1043), but several sub-modules render a
   * pane keyed 'behavior', so the unique-id suffix depends on which modules
   * are enabled. An explicit '#id' is used verbatim (FormBuilder.php:1042);
   * the module prefix makes it collision-free, and the pane and the tab
   * pointer read the same expression.
   *
   * @param \Drupal\apex\Form\ApexFormLocation $location
   *   The tab's location case.
   *
   * @return string
   *   The HTML id this module assigns to that tab's details element.
   */
  private static function tabElementId(ApexFormLocation $location): string {
    // The shared helper owns the rule; see ApexFormLocation::tabId(). Only
    // the 'behavior' pane sets an '#id'; the others derive theirs from their
    // keys.
    return $location->tabId();
  }

  /**
   * Adds preloader form fields in grouped sections with admin styling.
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
    $location = ApexFormLocation::PRELOADER;

    if (!$event->locationExists($location)) {
      $event->setForm($form);
      return;
    }

    $form['#attached']['library'][] = 'apex/admin-color-picker';
    // Admin CSS provided by apex/admin-settings
    // (attached by apex_theme_settings).
    $getInt = fn(string $key, int $default): int => $this->getIntSetting($key, $themeName) ?? $default;
    $getStr = fn(string $key, string $default): string => $this->getStringSetting($key, $themeName) ?? $default;
    $getBool = fn(string $key): bool
      => (bool) $this->themeSettingsProvider->getSetting($key, $themeName);

    $element = &$location->getElement($form);
    if ($element === NULL) {
      $event->setForm($form);
      return;
    }

    // Pane 1 is explanation only. The activate switch sits at the top of
    // "Preloader - Visibility", next to the settings it reveals. Each module
    // writes its own paragraph so uninstalling it removes the prose and the
    // parent hardcodes no sub-module names.
    $onClick = &ApexFormLocation::LOADING_ON_CLICK->getElement($form);
    if ($onClick === NULL) {
      $event->setForm($form);
      return;
    }

    // Heading and prose are separate elements so no markup sits inside t().
    $onClick['preloader_explainer'] = [
      '#type' => 'container',
      '#weight' => -90,
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'strong',
        '#value' => $this->t('Preloader overlay'),
      ],
      'body' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Covers the wait with an opaque full-screen panel and holds it until the incoming page is ready, so the visitor never sees a half-painted page. This is the most exclusive option here: while the overlay is up nothing behind it can be seen, so a page fade or a region morph underneath has nothing to show. Switch it on under "Preloader - Visibility"; the five Preloader tabs configure it.'),
      ],
    ];

    // Five tabs in logical order.
    $element['behavior'] = [
      '#type' => 'details',
      '#title' => $this->t('Preloader - Visibility'),
      '#group' => 'preloader_tabs',
      '#weight' => -10,
      // Explicit, collision-free id — see tabElementId(). Without it core
      // derives 'edit-behavior', which two other sub-modules also claim.
      '#id' => self::tabElementId(ApexFormLocation::PRELOADER_BEHAVIOR),
    ];
    $element['appearance'] = [
      '#type' => 'details',
      '#title' => $this->t('Preloader - Appearance'),
      '#group' => 'preloader_tabs',
      '#weight' => -8,
    ];
    $element['background'] = [
      '#type' => 'details',
      '#title' => $this->t('Preloader - Colors'),
      '#group' => 'preloader_tabs',
      '#weight' => -6,
    ];
    $element['timing'] = [
      '#type' => 'details',
      '#title' => $this->t('Preloader - Timing'),
      '#group' => 'preloader_tabs',
      '#weight' => -4,
    ];
    $element['progress_message'] = [
      '#type' => 'details',
      '#title' => $this->t('Preloader - Message'),
      '#group' => 'preloader_tabs',
      '#weight' => -2,
    ];

    $locBehavior = ApexFormLocation::PRELOADER_BEHAVIOR;
    $locAppearance = ApexFormLocation::PRELOADER_APPEARANCE;
    $locBackground = ApexFormLocation::PRELOADER_BACKGROUND;
    $locTiming = ApexFormLocation::PRELOADER_TIMING;
    $locProgressMessage = ApexFormLocation::PRELOADER_PROGRESS_MESSAGE;

    // --- 1. Visibility & where to show ---
    $behElement = &$locBehavior->getElement($form);

    // The activate switch; gatePreloaderTabs() gates all five tabs on it.
    // The read falls back to the constant so it stays right if the default
    // changes.
    $behElement['preloader__on'] = [
      '#type' => 'checkbox',
      // Core would derive the same id; stated because offNote() links to it.
      '#id' => ApexFormLocation::fieldNameToId('preloader__on'),
      '#title' => $this->t('Activate Preloader'),
      '#description' => $this->t('Shows a full-screen overlay while the next page loads. Turning this off and saving discards every preloader setting below and restores the defaults.'),
      '#default_value' => (bool) (
        $this->themeSettingsProvider->getSetting('preloader__on', $themeName)
        ?? PreloaderDefaults::ON
      ),
      '#weight' => -100,
    ];

    // Fieldset "Viewport" — hide below width, where to show.
    $behElement['viewport_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Viewport'),
      '#weight' => 0,
      '#attributes' => [
        'class' => ['apex-admin-fieldset--bordered'],
      ],
    ];
    $behElement['viewport_fieldset']['preloader__hide_below_width_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Hide below viewport width'),
      '#field_suffix' => 'px',
      '#description' => $this->t('0 = show on all sizes. Pixel value (e.g. 768) hides preloader when viewport is that width or smaller.'),
      '#default_value' => $getInt('preloader__hide_below_width_value', PreloaderDefaults::HIDE_BELOW_WIDTH),
      '#min' => 0,
    ];
    $behElement['viewport_fieldset']['preloader__visibility'] = [
      '#type' => 'select',
      '#title' => $this->t('Where to show preloader'),
      '#options' => [
        'entire_site' => $this->t('Entire site'),
        'front_only' => $this->t('Front page only'),
        'except_front' => $this->t('All pages except front'),
      ],
      '#default_value' => $getStr('preloader__visibility', PreloaderDefaults::VISIBILITY),
    ];

    // Fieldset "User Targeting" — hide for auth, path rules.
    $behElement['targeting_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('User Targeting'),
      '#weight' => 1,
      '#attributes' => [
        'class' => ['apex-admin-fieldset--bordered'],
      ],
    ];
    $behElement['targeting_fieldset']['preloader__disable_authenticated_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Hide for authenticated users'),
      '#default_value' => $getBool('preloader__disable_authenticated_on'),
    ];
    $behElement['targeting_fieldset']['preloader__path_rules'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Path rules (optional)'),
      '#description' => $this->t('One path per line. Prefix with -/ to exclude (e.g. -/admin). Use * for wildcards (e.g. card/* matches /card/123). Leave empty to use only "Where to show" above.'),
      '#default_value' => $this->getStringSetting('preloader__path_rules', $themeName) ?? PreloaderDefaults::PATH_RULES,
      '#rows' => 3,
    ];

    // --- 2. Appearance (style, animation, transition, text/logo) ---
    $appElement = &$locAppearance->getElement($form);

    // Loader style + animation — same row.
    $appElement['style_animation_row'] = [
      '#type' => 'container',
      '#weight' => 0,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $appElement['style_animation_row']['preloader__style'] = [
      '#type' => 'select',
      '#id' => ApexFormLocation::fieldNameToId('preloader__style'),
      '#title' => $this->t('Loader style'),
      '#options' => [
        'spinner' => $this->t('Spinner'),
        'text' => $this->t('Text'),
        'logo' => $this->t('Logo'),
        'logo_text' => $this->t('Logo + text'),
      ],
      '#default_value' => $getStr('preloader__style', PreloaderDefaults::STYLE),
    ];
    $appElement['style_animation_row']['preloader__animation'] = [
      '#type' => 'select',
      '#title' => $this->t('Animation'),
      '#options' => [
        'spinner' => $this->t('Spinner'),
        'pulse' => $this->t('Pulse'),
        'bar' => $this->t('Bar'),
        'fade_scale' => $this->t('Fade & scale'),
      ],
      '#default_value' => $getStr('preloader__animation', PreloaderDefaults::ANIMATION),
    ];

    // Exit transition — alone below.
    $appElement['preloader__transition'] = [
      '#type' => 'select',
      '#title' => $this->t('Exit transition'),
      '#options' => [
        'fade' => $this->t('Fade'),
        'slide_up' => $this->t('Slide up'),
        'slide_down' => $this->t('Slide down'),
        'slide_left' => $this->t('Slide left'),
        'slide_right' => $this->t('Slide right'),
        'zoom_out' => $this->t('Zoom out'),
        'blur' => $this->t('Blur'),
      ],
      '#default_value' => $getStr('preloader__transition', PreloaderDefaults::TRANSITION),
      '#weight' => 1,
    ];
    $textRowStates = [
      'visible' => [
        [
          [ApexFormLocation::getElementSelector($locAppearance->getFormElementName('preloader__style'), 'preloader__style') => ['value' => 'text']],
          'or',
          [ApexFormLocation::getElementSelector($locAppearance->getFormElementName('preloader__style'), 'preloader__style') => ['value' => 'logo_text']],
        ],
      ],
    ];
    $appElement['apex_preloader_text_row'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal']],
      '#states' => $textRowStates,
      '#weight' => 2,
    ];
    $appElement['apex_preloader_text_row']['preloader__text_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Preloader text'),
      '#description' => $this->t('Shown when Loader style is Text or Logo + text. Use the font size field next to it to set the text size (1–124 px).'),
      '#default_value' => $this->getStringSetting('preloader__text_text', $themeName) ?? PreloaderDefaults::TEXT_TEXT,
    ];
    $appElement['apex_preloader_text_row']['preloader__text_font_size_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Font size'),
      '#field_suffix' => 'px',
      '#default_value' => $getInt('preloader__text_font_size_value', PreloaderDefaults::TEXT_FONT_SIZE),
      '#min' => 1,
      '#max' => 124,
    ];
    $locAppearance->addField($form, 'preloader__logo_use_default_on', [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('preloader__logo_use_default_on'),
      '#title' => $this->t('Use the logo supplied by the theme'),
      '#description' => $this->t('When checked, the preloader uses the same logo as the site (Appearance > Theme settings > Logo image). Uncheck to set a custom path below.'),
      '#default_value' => $this->getLogoUseDefaultDefault($themeName),
      '#states' => [
        'visible' => [
          [
            [ApexFormLocation::getElementSelector($locAppearance->getFormElementName('preloader__style'), 'preloader__style') => ['value' => 'logo']],
            'or',
            [ApexFormLocation::getElementSelector($locAppearance->getFormElementName('preloader__style'), 'preloader__style') => ['value' => 'logo_text']],
          ],
        ],
      ],
      '#weight' => 5,
    ]);
    $locAppearance->addField($form, 'preloader__logo_url', [
      '#type' => 'textfield',
      '#title' => $this->t('Path to custom logo'),
      '#description' => $this->t('Examples: logo.svg (for a file in the public filesystem), public://logo.svg, or themes/custom/apex_theme/logo.svg. Only used when "Use the logo supplied by the theme" is unchecked.'),
      '#default_value' => $this->getStringSetting('preloader__logo_url', $themeName) ?? PreloaderDefaults::LOGO_URL,
      '#states' => [
        'visible' => [
          [
            [ApexFormLocation::getElementSelector($locAppearance->getFormElementName('preloader__style'), 'preloader__style') => ['value' => 'logo']],
            'or',
            [ApexFormLocation::getElementSelector($locAppearance->getFormElementName('preloader__style'), 'preloader__style') => ['value' => 'logo_text']],
          ],
          $locAppearance->getCheckboxSelector('preloader__logo_use_default_on') => ['checked' => FALSE],
        ],
      ],
      '#weight' => 6,
    ]);
    $logoDimensionsStates = [
      'visible' => [
        [
          [ApexFormLocation::getElementSelector($locAppearance->getFormElementName('preloader__style'), 'preloader__style') => ['value' => 'logo']],
          'or',
          [ApexFormLocation::getElementSelector($locAppearance->getFormElementName('preloader__style'), 'preloader__style') => ['value' => 'logo_text']],
        ],
      ],
    ];
    $appElement['apex_preloader_logo_dimensions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal']],
      '#states' => $logoDimensionsStates,
      '#weight' => 7,
    ];
    $appElement['apex_preloader_logo_dimensions']['preloader__logo_width_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Logo width'),
      '#field_suffix' => 'px',
      '#default_value' => $getInt('preloader__logo_width_value', PreloaderDefaults::LOGO_WIDTH),
      '#min' => 1,
      '#max' => 512,
    ];
    $appElement['apex_preloader_logo_dimensions']['preloader__logo_height_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Logo height'),
      '#field_suffix' => 'px',
      '#default_value' => $getInt('preloader__logo_height_value', PreloaderDefaults::LOGO_HEIGHT),
      '#min' => 1,
      '#max' => 512,
    ];
    $appElement['apex_preloader_logo_dimensions']['preloader__logo_opacity_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Logo opacity'),
      '#field_suffix' => '%',
      '#default_value' => $getInt('preloader__logo_opacity_value', PreloaderDefaults::LOGO_OPACITY),
      '#min' => 0,
      '#max' => 100,
    ];

    // --- 3. Background & colors ---
    $bgElement = &$locBackground->getElement($form);
    $bgTypeSelector = ApexFormLocation::getElementSelector($locBackground->getFormElementName('preloader__background_type'), 'preloader__background_type');

    // Background type + accent color — same row.
    $bgElement['type_accent_row'] = [
      '#type' => 'container',
      '#weight' => 0,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $bgElement['type_accent_row']['preloader__background_type'] = [
      '#type' => 'select',
      '#id' => ApexFormLocation::fieldNameToId('preloader__background_type'),
      '#title' => $this->t('Background type'),
      '#options' => [
        'solid' => $this->t('Solid color'),
        'gradient' => $this->t('Gradient'),
        'transparent' => $this->t('Transparent'),
        'image' => $this->t('Image'),
      ],
      '#default_value' => $getStr('preloader__background_type', PreloaderDefaults::BACKGROUND_TYPE),
    ];
    $bgElement['type_accent_row']['preloader__spinner_color']
      = $this->colorFieldBuilder->build(
      $this->t('Loader accent color'),
      $this->getStringSetting('preloader__spinner_color', $themeName)
        ?? PreloaderDecisionServiceInterface::DEFAULT_SPINNER_COLOR,
      'apex_apex_preloader.theme_settings',
      'preloader__spinner_color',
      properties: [
        '#description' => $this->t('Spinner, text, progress bar, and percentage color.'),
        // Strict in schema: an overlay without a color is not a preloader,
        // so empty is refused rather than stored against its own Regex.
        '#required' => TRUE,
      ],
      attributes: ['data-group' => 'preloader'],
      wrapperAttributes: [
        'class' => ['apex-color-field__wrapper--preloader'],
        'data-group' => 'preloader',
      ],
    );

    // Background image path — conditional.
    $bgElement['preloader__background_image_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Background image path or URL'),
      '#description' => $this->t('Used when Background type is "Image". Examples: background.jpg, public://background.jpg, or themes/custom/apex_theme/images/background.jpg'),
      '#default_value' => $this->getStringSetting('preloader__background_image_url', $themeName) ?? PreloaderDefaults::BACKGROUND_IMAGE_URL,
      '#states' => [
        'visible' => [
          $bgTypeSelector => ['value' => 'image'],
        ],
      ],
      '#weight' => 1,
    ];

    // Color fields — conditional based on background type.
    $bgElement['preloader__background_color'] = $this->colorFieldBuilder->build(
      $this->t('Background color'),
      $this->getStringSetting('preloader__background_color', $themeName)
        ?? PreloaderDecisionServiceInterface::DEFAULT_BACKGROUND_COLOR,
      'apex_apex_preloader.theme_settings',
      'preloader__background_color',
      properties: [
        '#description' => $this->t('Used for Solid; also used as fallback for Image.'),
        // Strict in schema: an overlay without a color is not a preloader,
        // so empty is refused rather than stored against its own Regex.
        '#required' => TRUE,
        '#states' => [
          'visible' => [
            [
              [$bgTypeSelector => ['value' => 'solid']],
              'or',
              [$bgTypeSelector => ['value' => 'image']],
            ],
          ],
        ],
        '#weight' => 2,
      ],
      attributes: ['data-group' => 'preloader'],
      wrapperAttributes: [
        'class' => ['apex-color-field__wrapper--preloader'],
        'data-group' => 'preloader',
      ],
    );

    // Gradient colors — same row, conditional.
    $bgElement['gradient_row'] = [
      '#type' => 'container',
      '#weight' => 3,
      '#attributes' => [
        'class' => ['apex-admin-color-grid'],
      ],
      '#states' => [
        'visible' => [
          $bgTypeSelector => ['value' => 'gradient'],
        ],
      ],
    ];
    $bgElement['gradient_row']['preloader__background_gradient_from']
      = $this->colorFieldBuilder->build(
      $this->t('Gradient start color'),
      $this->getStringSetting('preloader__background_gradient_from', $themeName)
        ?? PreloaderDecisionServiceInterface::DEFAULT_GRADIENT_FROM,
      'apex_apex_preloader.theme_settings',
      'preloader__background_gradient_from',
      properties: [
        // Strict in schema: an overlay without a color is not a preloader,
        // so empty is refused rather than stored against its own Regex.
        '#required' => TRUE,
      ],
      attributes: ['data-group' => 'preloader'],
      wrapperAttributes: [
        'class' => ['apex-color-field__wrapper--preloader'],
        'data-group' => 'preloader',
      ],
    );
    $bgElement['gradient_row']['preloader__background_gradient_to']
      = $this->colorFieldBuilder->build(
      $this->t('Gradient end color'),
      $this->getStringSetting('preloader__background_gradient_to', $themeName)
        ?? PreloaderDecisionServiceInterface::DEFAULT_GRADIENT_TO,
      'apex_apex_preloader.theme_settings',
      'preloader__background_gradient_to',
      properties: [
        // Strict in schema: an overlay without a color is not a preloader,
        // so empty is refused rather than stored against its own Regex.
        '#required' => TRUE,
      ],
      attributes: ['data-group' => 'preloader'],
      wrapperAttributes: [
        'class' => ['apex-color-field__wrapper--preloader'],
        'data-group' => 'preloader',
      ],
    );

    // Background opacity — alone (narrow).
    $bgElement['preloader__background_opacity_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Background opacity'),
      '#field_suffix' => '%',
      '#default_value' => $getInt('preloader__background_opacity_value', PreloaderDefaults::BACKGROUND_OPACITY),
      '#min' => 0,
      '#max' => 100,
      '#states' => [
        'visible' => [
          [
            [$bgTypeSelector => ['value' => 'solid']],
            'or',
            [$bgTypeSelector => ['value' => 'gradient']],
          ],
        ],
      ],
      '#weight' => 4,
    ];

    // --- 4. Timing ---
    $locTiming->addField($form, 'preloader__hide_on', [
      '#type' => 'select',
      '#title' => $this->t('Hide preloader when'),
      '#description' => $this->t('DOM ready hides sooner (HTML parsed). Window loaded waits for all assets (images, fonts, scripts).'),
      '#options' => [
        'load' => $this->t('Window loaded (all assets)'),
        'dom_ready' => $this->t('DOM ready (HTML parsed)'),
      ],
      '#default_value' => $getStr('preloader__hide_on', PreloaderDefaults::HIDE_ON),
      '#weight' => 0,
    ]);

    // Min + max display time — same row.
    $timElement = &$locTiming->getElement($form);
    $timElement['display_time_row'] = [
      '#type' => 'container',
      '#weight' => 1,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $timElement['display_time_row']['preloader__min_display_time_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Minimum display time'),
      '#field_suffix' => 'ms',
      '#description' => $this->t('Preloader stays visible at least this long after page load (0–10000).'),
      '#default_value' => $getInt('preloader__min_display_time_value', PreloaderDefaults::MIN_DISPLAY_TIME),
      '#min' => 0,
      '#max' => 10000,
    ];
    $timElement['display_time_row']['preloader__max_display_time_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum display time'),
      '#field_suffix' => 'ms',
      '#description' => $this->t('Preloader is force-hidden after this time if load has not fired (500–60000).'),
      '#default_value' => $getInt('preloader__max_display_time_value', PreloaderDefaults::MAX_DISPLAY_TIME),
      '#min' => 500,
      '#max' => 60000,
    ];

    // Checkbox — last.
    $timElement['preloader__force_show_30s_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Force show for 30 seconds (testing)'),
      '#description' => $this->t('Use for tuning; the preloader stays visible for 30 seconds regardless of page load. Shown only to visitors with the Administer themes permission; every other visitor sees the normal timing.'),
      '#default_value' => $getBool('preloader__force_show_30s_on'),
      '#weight' => 2,
    ];

    // --- 5. Progress & message ---
    $locProgressMessage->addField($form, 'preloader__progress', [
      '#type' => 'select',
      '#id' => ApexFormLocation::fieldNameToId('preloader__progress'),
      '#title' => $this->t('Progress display'),
      '#description' => $this->t('An estimate based on elapsed time: browsers do not report how much of the next page has loaded.'),
      '#options' => [
        'none' => $this->t('None'),
        'bar' => $this->t('Bar'),
        'percentage' => $this->t('Percentage'),
        'both' => $this->t('Both'),
      ],
      '#default_value' => $getStr('preloader__progress', PreloaderDefaults::PROGRESS),
      '#weight' => 0,
    ]);
    $locProgressMessage->addField($form, 'preloader__progress_position', [
      '#type' => 'radios',
      '#title' => $this->t('Progress position'),
      '#options' => [
        'above' => $this->t('Above loader'),
        'below' => $this->t('Below loader'),
      ],
      '#default_value' => $getStr('preloader__progress_position', PreloaderDefaults::PROGRESS_POSITION),
      '#states' => [
        'visible' => [
          ApexFormLocation::getElementSelector($locProgressMessage->getFormElementName('preloader__progress'), 'preloader__progress') => ['!value' => 'none'],
        ],
      ],
      '#weight' => 1,
    ]);
    $messageText = $this->getStringSetting('preloader__message', $themeName) ?? PreloaderDefaults::MESSAGE;
    // Read raw: getStringSetting() substitutes the schema default for an
    // unset key, which would make "nothing stored" look like a choice.
    $rawFormat = $this->themeSettingsProvider->getSetting('preloader__message_format', $themeName);
    $storedFormat = is_string($rawFormat) && $rawFormat !== '' ? $rawFormat : NULL;
    $messageFormat = $storedFormat ?? PreloaderDefaults::MESSAGE_FORMAT;
    $messageField = [
      '#type' => 'text_format',
      '#title' => $this->t('Welcome message'),
      '#description' => $this->t('Optional message shown above or below the loader. Leave empty to hide.'),
      '#default_value' => $messageText,
      '#weight' => 2,
      '#rows' => 5,
    ];
    // A STORED format is always passed, as core's text fields pass it: when
    // it is missing or disabled, core's text_format element locks the field
    // for a user without access and asks an `administer filters` user to
    // choose (filter/src/Element/TextFormat.php, the `!$format_exists`
    // branches), so the unfiltered source is never shown editable. A stored
    // MESSAGE with no stored format counts too: the dropper omits a format
    // equal to the default, so that message was written for the default.
    // Only with no message and no format is the default checked first: there
    // is nothing to protect, so on a site that lacks it core picks the user's
    // own default format instead of failing an untouched save.
    if ($storedFormat !== NULL || $messageText !== '' || $this->textFormatExists($messageFormat)) {
      $messageField['#format'] = $messageFormat;
    }
    $locProgressMessage->addField($form, 'preloader__message', $messageField);

    // Both handlers are unshifted so they run before core's
    // ThemeSettingsForm::submitForm() stores the values
    // (theme_settings_convert_to_config(), core/includes/theme.inc:249-251).
    // This module writes no config of its own.
    array_unshift($form['#submit'], [$this, 'flattenPreloaderMessageSubmit']);
    array_unshift($form['#submit'], [$this, 'revertUnusedPreloaderValuesSubmit']);

    // Appended: existing keys can only be removed after core has saved them
    // (ThemeSettingsForm::submitForm() :484, :533).
    $form['#submit'][] = [$this, 'purgeDeactivatedPreloaderConfigSubmit'];

    // Covers every tab this subscriber populates. Lower-priority subscribers
    // that add fields to the gated panes would arrive ungated; none do.
    self::gatePreloaderTabs($form);
    // After the gate, which would hide these with the fields.
    foreach ([$locAppearance, $locBackground, $locTiming, $locProgressMessage] as $tab) {
      $tab->addField($form, 'apex_preloader_' . $tab->getTab() . '_off_note', $this->offNote());
    }
    $event->setForm($form);
  }

  /**
   * Submit handler: restores the defaults of every setting now out of use.
   *
   * A gating control must reset what it gates, or hidden values reappear.
   * `preloader__style` gates the text row, custom logo path and logo
   * dimensions; `preloader__background_type` gates the gradient stops, image
   * path, opacity and color; `preloader__progress` set to 'none' gates the
   * progress position. Gated fields are `#states`-hidden, so the
   * browser posts all of them on every save.
   *
   * Reads the flat keys: the APEX containers are not `#tree`, so a child's
   * `#parents` is its own key (`FormBuilder.php:1117`).
   *
   * Each key is restored to its `PreloaderDefaults` constant, never `''`,
   * because the schema Regex `/^#[0-9a-fA-F]{6}$/` rejects an empty string.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function revertUnusedPreloaderValuesSubmit(array &$form, FormStateInterface $form_state): void {
    // The position radios are shown only while a progress display is on;
    // 'none' is the off position. A form without the select is skipped.
    if ($form_state->getValue('preloader__progress') === 'none') {
      $form_state->setValue('preloader__progress_position', PreloaderDefaults::PROGRESS_POSITION);
    }

    $style = $form_state->getValue('preloader__style');
    $backgroundType = $form_state->getValue('preloader__background_type');
    if (!is_string($style) || !is_string($backgroundType)) {
      return;
    }
    $logoUseDefault = (bool) $form_state->getValue('preloader__logo_use_default_on');

    // Text is used by the "text" and "logo + text" styles only.
    if ($style !== 'text' && $style !== 'logo_text') {
      $form_state->setValue('preloader__text_text', PreloaderDefaults::TEXT_TEXT);
      $form_state->setValue('preloader__text_font_size_value', PreloaderDefaults::TEXT_FONT_SIZE);
    }

    // The logo group is used by the "logo" and "logo + text" styles only.
    if ($style !== 'logo' && $style !== 'logo_text') {
      $form_state->setValue('preloader__logo_use_default_on', PreloaderDefaults::LOGO_USE_DEFAULT);
      $form_state->setValue('preloader__logo_width_value', PreloaderDefaults::LOGO_WIDTH);
      $form_state->setValue('preloader__logo_height_value', PreloaderDefaults::LOGO_HEIGHT);
      $form_state->setValue('preloader__logo_opacity_value', PreloaderDefaults::LOGO_OPACITY);
    }

    // The custom path is used only when a logo style is active AND the
    // theme's own logo has not been chosen instead.
    if (($style !== 'logo' && $style !== 'logo_text') || $logoUseDefault) {
      $form_state->setValue('preloader__logo_url', PreloaderDefaults::LOGO_URL);
    }

    if ($backgroundType !== 'gradient') {
      $form_state->setValue('preloader__background_gradient_from', PreloaderDefaults::GRADIENT_FROM);
      $form_state->setValue('preloader__background_gradient_to', PreloaderDefaults::GRADIENT_TO);
    }
    if ($backgroundType !== 'image') {
      $form_state->setValue('preloader__background_image_url', PreloaderDefaults::BACKGROUND_IMAGE_URL);
    }
    // Opacity is offered for "solid" and "gradient" only.
    if ($backgroundType === 'transparent' || $backgroundType === 'image') {
      $form_state->setValue('preloader__background_opacity_value', PreloaderDefaults::BACKGROUND_OPACITY);
    }
    // The color is offered for "solid", and reused as the image fallback.
    if ($backgroundType !== 'solid' && $backgroundType !== 'image') {
      $form_state->setValue('preloader__background_color', PreloaderDefaults::BACKGROUND_COLOR);
    }
  }

  /**
   * Submit handler: flattens text_format fields.
   *
   * Writes preloader__message and preloader__message_format.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function flattenPreloaderMessageSubmit(array &$form, FormStateInterface $form_state): void {
    // The value lands at the flat key as a {value, format} array; the schema
    // types it as a string, so flatten it or castValue() fails on save.
    $msg = $form_state->getValue('preloader__message');
    if (!is_array($msg) || !array_key_exists('value', $msg)) {
      return;
    }
    $form_state->setValue('preloader__message', (string) $msg['value']);
    $form_state->setValue(
      'preloader__message_format',
      isset($msg['format']) && is_string($msg['format'])
        ? $msg['format']
        : PreloaderDefaults::MESSAGE_FORMAT,
    );
  }

  /**
   * Whether a text format exists and is enabled on this site.
   *
   * The same test core's TextFormat element applies: its getAllFormats()
   * returns enabled formats only.
   *
   * @param string $formatId
   *   The text format machine name.
   *
   * @return bool
   *   TRUE when the format can be preselected.
   */
  private function textFormatExists(string $formatId): bool {
    $format = $this->entityTypeManager->getStorage('filter_format')
      ->load($formatId);

    return $format instanceof FilterFormatInterface && $format->status();
  }

  /**
   * Default for "Use the logo supplied by the theme": TRUE when not set.
   *
   * @param string $themeName
   *   The theme name.
   *
   * @return bool
   *   TRUE to use theme logo by default.
   */
  private function getLogoUseDefaultDefault(string $themeName): bool {
    $v = $this->themeSettingsProvider
      ->getSetting('preloader__logo_use_default_on', $themeName);
    if ($v === NULL || $v === '') {
      return PreloaderDefaults::LOGO_USE_DEFAULT;
    }
    return (bool) $v;
  }

  /**
   * Builds the message a tab shows while the preloader is off.
   *
   * Every field of these tabs is hidden then, so without it the tab is empty
   * and gives no reason. The link's target sits in another tab: core opens
   * the tab that holds a linked element (core/misc/vertical-tabs.js).
   *
   * @return array<string, mixed>
   *   The message element.
   */
  private function offNote(): array {
    return [
      '#type' => 'container',
      '#weight' => -1000,
      '#attributes' => ['class' => ['apex-admin-tab-note']],
      '#states' => [
        'visible' => [
          ':input[name="preloader__on"]' => ['checked' => FALSE],
        ],
      ],
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'strong',
        '#value' => $this->t('The preloader is off.'),
      ],
      'body' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Turn on Activate Preloader in the Preloader - Visibility tab to use these settings.'),
      ],
      'link' => [
        '#type' => 'link',
        '#title' => $this->t('Open Preloader - Visibility'),
        '#url' => Url::fromRoute('<none>', [], ['fragment' => ApexFormLocation::fieldNameToId('preloader__on')]),
      ],
    ];
  }

  /**
   * Hides every Preloader tab's contents while the Activate switch is off.
   *
   * Applied to the panes' children, not the panes: a '#states' on a
   * vertical-tab pane leaves a clickable tab button that opens nothing.
   *
   * Existing '#states' are merged, never overwritten. Core ANDs string-keyed
   * members of one 'visible' array and recurses into an indexed member as an
   * OR group (core/misc/states.js:316-357), so array_merge() yields "its own
   * rule AND the preloader is on".
   *
   * Presentation only: '#states' is client-side, so every field still POSTs
   * and `revertUnusedPreloaderValuesSubmit()` keeps stored values honest.
   *
   * @param array<string, mixed> $form
   *   The full settings form, by reference.
   */
  private static function gatePreloaderTabs(array &$form): void {
    $condition = [
      ':input[name="preloader__on"]' => ['checked' => TRUE],
    ];

    $panes = [
      ApexFormLocation::PRELOADER_BEHAVIOR,
      ApexFormLocation::PRELOADER_APPEARANCE,
      ApexFormLocation::PRELOADER_BACKGROUND,
      ApexFormLocation::PRELOADER_TIMING,
      ApexFormLocation::PRELOADER_PROGRESS_MESSAGE,
    ];

    foreach ($panes as $pane) {
      if (!$pane->exists($form)) {
        continue;
      }
      $element = &$pane->getElement($form);
      if ($element === NULL) {
        continue;
      }
      /** @var array<array-key, mixed> $element */
      foreach ($element as $key => &$child) {
        // Recursive domain guard: a non-string key must never reach a string
        // function, or an integer child would be gated as an element.
        if (!is_string($key)) {
          continue;
        }
        if (str_starts_with($key, '#') || $key === 'preloader__on') {
          continue;
        }
        if (!is_array($child)) {
          continue;
        }
        $child['#states']['visible'] = array_merge(
          $child['#states']['visible'] ?? [],
          $condition,
        );
      }
      unset($child);
    }
  }

  /**
   * Deletes every preloader key from the theme's config when switched off.
   *
   * Deleting beats writing defaults back: a stored copy of a default is a
   * second home that can drift from `PreloaderDefaults`. With the keys absent,
   * `getSetting()` returns NULL and every reader falls through to the
   * constants.
   *
   * Sweeps by the `preloader__` prefix, not a roster: keys deliberately
   * outside `PreloaderDefaults::SCHEMA_DEFAULTS` (for example
   * `preloader__background_image_url`) would otherwise be missed.
   *
   * It deletes `preloader__on` too: the shipped default is FALSE, so an
   * absent key already means off.
   *
   * @param array<string, mixed> $form
   *   The submitted form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function purgeDeactivatedPreloaderConfigSubmit(array &$form, FormStateInterface $form_state): void {
    if ((bool) $form_state->getValue('preloader__on')) {
      return;
    }

    $args = $form_state->getBuildInfo()['args'] ?? [];
    $themeName = is_string($args[0] ?? NULL) ? $args[0] : '';
    if ($themeName === '') {
      return;
    }

    $config = $this->configFactory->getEditable($themeName . '.settings');

    $removed = 0;
    foreach (array_keys($config->getRawData()) as $key) {
      if (!is_string($key) || !str_starts_with($key, self::CONFIG_PREFIX)) {
        continue;
      }
      $config->clear($key);
      $removed++;
    }

    if ($removed > 0) {
      $config->save();
    }
  }

}
