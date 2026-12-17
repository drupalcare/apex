<?php

declare(strict_types=1);

namespace Drupal\apex_back_to_top\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex_back_to_top\BackToTopDefaults;
use Drupal\apex_back_to_top\Service\BackToTop\BackToTopDecisionServiceInterface;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds Back to Top settings to Global > Back to Top with grouped sections.
 *
 * Groups: Position → Appearance → Visibility & behavior → Colors.
 *
 * @package Drupal\apex_back_to_top\EventSubscriber
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;
  use ThemeSettingsAccessTrait;

  /**
   * The `#states` fragment tying a control to the progress-ring toggle.
   *
   * Shared by the stroke size (Appearance tab) and the ring color (Colors tab).
   *
   * @var array{visible: array{':input[name="back_to_top__progress_on"]': array{checked: true}}}
   */
  private const PROGRESS_RING_ON = [
    'visible' => [
      ':input[name="back_to_top__progress_on"]' => ['checked' => TRUE],
    ],
  ];

  /**
   * Constructs the subscriber.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   Builds the five color inputs: pattern, picker wrapper, server-side hex
   *   check and schema-derived `#maxlength`.
   */
  public function __construct(
    TranslationInterface $stringTranslation,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * The `#min`/`#max` pair for a numeric setting, from the one owner.
   *
   * A fragment to merge into an element, so no bound is typed in this file;
   * `BackToTopDefaults::BOUNDS` is the owner.
   *
   * @param string $key
   *   The config key.
   *
   * @return array{'#min': int, '#max': int}
   *   The bounds, as form element properties.
   */
  private function boundsFor(string $key): array {
    $bounds = BackToTopDefaults::bounds($key);

    return ['#min' => $bounds['min'], '#max' => $bounds['max']];
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 37],
    ];
  }

  /**
   * Adds back-to-top form fields in grouped sections with admin styling.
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
    $location = ApexFormLocation::BACK_TO_TOP;

    if (!$event->locationExists($location)) {
      $event->setForm($form);
      return;
    }

    $form['#attached']['library'][] = 'apex/admin-color-picker';
    $getInt = fn(string $key, int $default): int => $this->getIntSetting($key, $themeName) ?? $default;
    // Bounded fields read through the clamp: an out-of-range stored value
    // (imported config bypasses the form) would fail the element's own `#max`
    // and HTML5 validation would block saving the whole theme-settings form.
    // The clamped number also matches what the page paints; saving repairs
    // the stored value.
    $getBounded = fn(string $key, int $default): int
      => BackToTopDefaults::clamp($key, $getInt($key, $default));
    $getStr = fn(string $key, string $default): string => $this->getStringSetting($key, $themeName) ?? $default;
    // An unstored key is NULL and takes the owner's default, not FALSE.
    $getBool = fn(string $key, bool $default): bool
      => (bool) ($this->themeSettingsProvider->getSetting($key, $themeName) ?? $default);

    $element = &$location->getElement($form);
    if ($element === NULL) {
      $event->setForm($form);
      return;
    }

    // Vertical tabs container.
    $element['back_to_top_tabs'] = [
      '#type' => 'vertical_tabs',
      // Must match the pane's actual '#id' (tabId()); core derives ids from
      // '#parents' alone (FormBuilder.php:1117, :1043) and ignores a
      // '#default_tab' that matches nothing (core/misc/vertical-tabs.js:104).
      '#default_tab' => ApexFormLocation::BACK_TO_TOP_POSITION->tabId(),
    ];

    // Position → Appearance → Visibility & behavior → Colors.
    $element['position'] = [
      '#type' => 'details',
      '#title' => $this->t('Position'),
      '#group' => 'back_to_top_tabs',
      '#id' => ApexFormLocation::BACK_TO_TOP_POSITION->tabId(),
      '#weight' => -10,
    ];
    $element['appearance'] = [
      '#type' => 'details',
      '#title' => $this->t('Appearance'),
      '#group' => 'back_to_top_tabs',
      '#id' => ApexFormLocation::BACK_TO_TOP_APPEARANCE->tabId(),
      '#weight' => -8,
    ];
    $element['behavior'] = [
      '#type' => 'details',
      '#title' => $this->t('Visibility & behavior'),
      '#group' => 'back_to_top_tabs',
      '#id' => ApexFormLocation::BACK_TO_TOP_BEHAVIOR->tabId(),
      '#weight' => -6,
    ];
    $element['colors'] = [
      '#type' => 'details',
      '#title' => $this->t('Colors'),
      '#group' => 'back_to_top_tabs',
      '#id' => ApexFormLocation::BACK_TO_TOP_COLORS->tabId(),
      '#weight' => -4,
    ];

    $locPosition = ApexFormLocation::BACK_TO_TOP_POSITION;
    $locAppearance = ApexFormLocation::BACK_TO_TOP_APPEARANCE;
    $locBehavior = ApexFormLocation::BACK_TO_TOP_BEHAVIOR;
    $locColors = ApexFormLocation::BACK_TO_TOP_COLORS;

    // --- 1. Position: button position, margin from side, margin from bottom
    // ---
    $locPosition->addField($form, 'back_to_top__position', [
      '#type' => 'select',
      // Core would derive the tab's own id, and the label would miss.
      '#id' => 'edit-back-to-top-button-position',
      '#title' => $this->t('Button position'),
      '#options' => [
        'bottom-right' => $this->t('Bottom right'),
        'bottom-left' => $this->t('Bottom left'),
        'center' => $this->t('Center'),
      ],
      '#default_value' => $getStr('back_to_top__position', BackToTopDefaults::POSITION),
      '#weight' => 0,
    ]);

    // Margin fields — side by side.
    $posElement = &$locPosition->getElement($form);
    $posElement['margin_row'] = [
      '#type' => 'container',
      '#weight' => 1,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $posElement['margin_row']['back_to_top__margin_horizontal_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Margin from side'),
      '#field_suffix' => 'px',
      '#default_value' => $getBounded('back_to_top__margin_horizontal_value', BackToTopDefaults::MARGIN_HORIZONTAL),
    ] + $this->boundsFor('back_to_top__margin_horizontal_value');
    $posElement['margin_row']['back_to_top__margin_vertical_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Margin from bottom'),
      '#field_suffix' => 'px',
      '#default_value' => $getBounded('back_to_top__margin_vertical_value', BackToTopDefaults::MARGIN_VERTICAL),
    ] + $this->boundsFor('back_to_top__margin_vertical_value');

    // --- 2. Appearance: shape, style, sizes, icon ---
    $appElement = &$locAppearance->getElement($form);

    // Fieldset "Button" — shape, style, size, border size.
    $appElement['button_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Button'),
      '#weight' => 0,
      '#attributes' => [
        'class' => ['apex-admin-fieldset--bordered'],
      ],
    ];
    $appElement['button_fieldset']['shape_style_row'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $appElement['button_fieldset']['shape_style_row']['back_to_top__shape'] = [
      '#type' => 'select',
      '#title' => $this->t('Button shape'),
      '#options' => [
        'circle' => $this->t('Circle'),
        'square' => $this->t('Square'),
        'rounded-square' => $this->t('Rounded square'),
      ],
      '#default_value' => $getStr('back_to_top__shape', BackToTopDefaults::SHAPE),
    ];
    $appElement['button_fieldset']['shape_style_row']['back_to_top__style'] = [
      '#type' => 'select',
      '#title' => $this->t('Button style'),
      '#options' => [
        'solid' => $this->t('Solid'),
        'outline' => $this->t('Outline'),
      ],
      '#default_value' => $getStr('back_to_top__style', BackToTopDefaults::STYLE),
    ];
    $appElement['button_fieldset']['size_row'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $appElement['button_fieldset']['size_row']['back_to_top__button_size_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Button size'),
      '#field_suffix' => 'px',
      '#default_value' => $getBounded('back_to_top__button_size_value', BackToTopDefaults::BUTTON_SIZE),
    ] + $this->boundsFor('back_to_top__button_size_value');
    $appElement['button_fieldset']['size_row']['back_to_top__border_size_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Border size'),
      '#field_suffix' => 'px',
      '#default_value' => $getBounded('back_to_top__border_size_value', BackToTopDefaults::BORDER_SIZE),
    ] + $this->boundsFor('back_to_top__border_size_value');

    // Fieldset "Icon" — icon type, icon size.
    $appElement['icon_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Icon'),
      '#weight' => 1,
      '#attributes' => [
        'class' => ['apex-admin-fieldset--bordered'],
      ],
    ];
    $appElement['icon_fieldset']['icon_row'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $appElement['icon_fieldset']['icon_row']['back_to_top__icon'] = [
      '#type' => 'select',
      '#title' => $this->t('Icon type'),
      '#options' => [
        'arrow-up' => $this->t('Arrow up'),
        'chevron-up' => $this->t('Chevron up'),
        'arrow-minimal' => $this->t('Arrow minimal'),
      ],
      '#default_value' => $getStr('back_to_top__icon', BackToTopDefaults::ICON),
    ];
    $appElement['icon_fieldset']['icon_row']['back_to_top__icon_size_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Icon size'),
      '#field_suffix' => 'px',
      '#default_value' => $getBounded('back_to_top__icon_size_value', BackToTopDefaults::ICON_SIZE),
    ] + $this->boundsFor('back_to_top__icon_size_value');

    // Fieldset "Progress" — stroke size, tied to the ring's toggle. The toggle
    // gates rendering only (`back_to_top__progress_on` alone answers "is the
    // ring on?"), so stored values survive it and need no reset.
    $appElement['progress_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Progress'),
      '#weight' => 2,
      '#attributes' => [
        'class' => ['apex-admin-fieldset--bordered'],
      ],
      '#states' => self::PROGRESS_RING_ON,
    ];
    $appElement['progress_fieldset']['back_to_top__progress_size_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Progress stroke size'),
      '#field_suffix' => 'px',
      '#default_value' => $getBounded('back_to_top__progress_size_value', BackToTopDefaults::PROGRESS_SIZE),
    ] + $this->boundsFor('back_to_top__progress_size_value');

    // --- 3. Visibility & behavior ---
    $behElement = &$locBehavior->getElement($form);

    // Scroll duration + scroll threshold — same row.
    $behElement['scroll_row'] = [
      '#type' => 'container',
      '#weight' => 0,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $durationBounds = BackToTopDefaults::bounds('back_to_top__scroll_duration_value');
    $thresholdBounds = BackToTopDefaults::bounds('back_to_top__scroll_threshold_value');
    $behElement['scroll_row']['back_to_top__scroll_duration_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Scroll duration'),
      '#field_suffix' => 'ms',
      // The range is interpolated so it cannot drift from BOUNDS.
      '#description' => $this->t('Duration of smooth scroll to top (@min–@max).', [
        '@min' => $durationBounds['min'],
        '@max' => $durationBounds['max'],
      ]),
      '#default_value' => $getBounded('back_to_top__scroll_duration_value', BackToTopDefaults::SCROLL_DURATION),
    ] + $this->boundsFor('back_to_top__scroll_duration_value');
    $behElement['scroll_row']['back_to_top__scroll_threshold_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Scroll threshold'),
      '#field_suffix' => 'px',
      '#description' => $this->t('Distance from top before the button appears (@min–@max).', [
        '@min' => $thresholdBounds['min'],
        '@max' => $thresholdBounds['max'],
      ]),
      '#default_value' => $getBounded('back_to_top__scroll_threshold_value', BackToTopDefaults::SCROLL_THRESHOLD),
    ] + $this->boundsFor('back_to_top__scroll_threshold_value');

    // Hide below viewport — alone (narrow).
    $behElement['back_to_top__hide_below_width_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Hide below viewport width'),
      '#field_suffix' => 'px',
      '#description' => $this->t('0 = show on all sizes. Pixel value (e.g. 768) hides the button when viewport is that width or smaller.'),
      '#default_value' => $getInt('back_to_top__hide_below_width_value', BackToTopDefaults::HIDE_BELOW_WIDTH),
      '#min' => 0,
      '#weight' => 1,
    ];

    // Checkboxes — last.
    $behElement['back_to_top__progress_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable scroll progress indicator'),
      '#description' => $this->t('Show a ring that fills as the user scrolls.'),
      '#default_value' => $getBool('back_to_top__progress_on', BackToTopDefaults::PROGRESS_ON),
      '#weight' => 2,
    ];
    $behElement['back_to_top__disable_authenticated_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Hide for authenticated users'),
      '#default_value' => $getBool('back_to_top__disable_authenticated_on', BackToTopDefaults::DISABLE_AUTHENTICATED),
      '#weight' => 3,
    ];

    // --- 4. Colors (last section) ---
    // A list of (key, default, label) triples, not arrays keyed by the key
    // strings, which would trip the recursive-domain-guard sniff.
    $btt = BackToTopDecisionServiceInterface::class;
    $colors = [
      ['back_to_top__background_color', $btt::DEFAULT_BACKGROUND_COLOR, $this->t('Background')],
      ['back_to_top__border_color', $btt::DEFAULT_BORDER_COLOR, $this->t('Border')],
      ['back_to_top__icon_color', $btt::DEFAULT_ICON_COLOR, $this->t('Icon')],
      ['back_to_top__progress_color', $btt::DEFAULT_PROGRESS_COLOR, $this->t('Progress ring')],
      ['back_to_top__hover_color', $btt::DEFAULT_HOVER_COLOR, $this->t('Hover')],
    ];
    foreach ($colors as [$key, $default, $label]) {
      // The builder's '#element_validate' is the server-side check (a
      // theme-settings save does not run the schema Regex); it also
      // normalizes `#abc` to `#aabbcc`.
      $locColors->addField($form, $key, $this->colorFieldBuilder->build(
        $label,
        $this->getStringSetting($key, $themeName) ?? $default,
        'apex_apex_back_to_top.theme_settings',
        $key,
        properties: ['#weight' => 0] + ($key === 'back_to_top__progress_color'
          ? ['#states' => self::PROGRESS_RING_ON]
          : []),
        attributes: ['data-group' => 'back_to_top'],
        wrapperAttributes: [
          'class' => ['apex-color-field__wrapper--back_to_top'],
          'data-group' => 'back_to_top',
        ],
      ));
    }

    $event->setForm($form);
  }

}
