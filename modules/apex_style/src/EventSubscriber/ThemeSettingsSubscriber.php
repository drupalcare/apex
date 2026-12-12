<?php

declare(strict_types=1);

namespace Drupal\apex_style\EventSubscriber;

use Drupal\apex_style\ApexStyleDefaults;
use Drupal\apex_style\Service\Style\RegionStyleInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_style theme settings form integration.
 *
 * Adds styling features including borders, CSS classes, and visual options.
 * Priority 60 ensures style settings are added after layout settings.
 *
 * Note: EventSubscribers should only depend on core Drupal services or services
 * from the same module to avoid container build timing issues.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex_style\Service\Style\RegionStyleInterface $regionStyle
   *   The region style service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   Builds each container's border color input: pattern, picker wrapper,
   *   server-side hex check and the schema-derived `#maxlength`.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps this module's defaults out of THEME.settings on save.
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   The merged schema's defaults: the dropper's map, with no new copy.
   */
  public function __construct(
    private readonly RegionStyleInterface $regionStyle,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerChannelInterface $logger,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly SchemaDefaultsResolverInterface $schemaDefaults,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 60],
    ];
  }

  /**
   * Adds style settings to theme settings form.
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

    // Admin CSS provided by apex/admin-settings
    // (attached by apex_theme_settings).
    // Attach color picker library for border color fields.
    $form['#attached']['library'][] = 'apex/admin-color-picker';

    // Add Apex Page styling (CSS Classes & Animation tabs).
    $this->addPageWrapperStyling($form, $themeName);

    // Add border styling and CSS classes to container regions.
    $this->addContainerStyling($form, $themeName);

    // Add CSS classes to individual regions within containers.
    $this->addContainerRegionCssClasses($form, $themeName);

    // Add CSS classes to standalone regions.
    $this->addStandaloneRegionCssClasses($form, $themeName);

    // Add style features to Global Settings > Interface Behavior tab.
    $this->addInterfaceBehaviorFeatures($form, $themeName);

    // Add style features to Global Settings > Typography & Content tab.
    $this->addTypographyContentFeatures($form, $themeName);

    // Add style features to Nav Primary > Region Configuration tab.
    $this->addNavPrimaryFeatures($form, $themeName);

    // Add style features to Header > Region Configuration tab.
    $this->addHeaderRegionFeatures($form, $themeName);

    // Add style features to Header Settings > Header Layout & Positioning tab.
    $this->addHeaderLayoutFeatures($form, $themeName);

    // Add style features to Title Settings > Region Configuration.
    $this->addPageTitleFeatures($form, $themeName);

    // Both unshifted so they run before core's theme-settings save writes
    // the form values into THEME.settings. The drop is unshifted first so it
    // runs second: the procedural handler normalizes the reading-mode list
    // and resets unchecked borders, then the drop removes every default
    // those leave (the apex_table order).
    array_unshift($form['#submit'], [$this, 'dropDefaultsSubmit']);
    array_unshift($form['#submit'], 'apex_style_theme_settings_submit');

    $event->setForm($form);
  }

  /**
   * Keeps this module's schema defaults out of THEME.settings.
   *
   * Core saves every rendered value and each field renders `stored ??
   * default`, so without this an untouched save stores the defaults. Runs
   * after apex_style_theme_settings_submit() and before core's save. The map
   * is the merged schema's defaults for this module's prefix, so it adds no
   * copy of any default; ApexStyleDefaultsDriftTest pins schema == constant.
   *
   * Clearing a stored `*_border_color: null` (seeded by the theme, and
   * written by the border reset) happens here too: NULL is that key's
   * default.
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
    $prefix = SettingsKeyPrefix::forModule('apex_style');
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
   * Adds Apex Page styling settings (CSS Classes tab).
   *
   * Animation settings are handled by apex_animation module.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addPageWrapperStyling(array &$form, string $themeName): void {
    // CSS Classes & Styling tab.
    $cssLocation = ApexFormLocation::PAGE_WRAPPER_CSS;
    if ($cssLocation->exists($form)) {
      $element = &$cssLocation->getElement($form);
      unset($element['css_info']);

      $cssField = $this->regionStyle->buildCssClassesFormField('apex_page', 'Apex Page', $themeName);
      $cssField['#attributes']['data-module'] = 'apex_style';
      $cssLocation->addField($form, 'style__apex_page_classes', $cssField);
    }
  }

  /**
   * Adds border styling and CSS classes to container regions.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addContainerStyling(array &$form, string $themeName): void {
    $containers = $this->regionStyle->getContainers();

    foreach ($containers as $container) {
      $settingsKey = "{$container}_container";

      // Check if the container settings exist in the form.
      if (!isset($form['apex_settings'][$settingsKey])) {
        continue;
      }

      // Remove placeholder info if present from region_configuration tab.
      unset($form['apex_settings'][$settingsKey]['region_configuration']['style_info']);

      // Add CSS classes field to Region Configuration tab (first tab).
      if (isset($form['apex_settings'][$settingsKey]['region_configuration'])) {
        $cssClassesField = $this->regionStyle->buildCssClassesFormField("{$container}_container", ucfirst($container) . ' Container', $themeName);
        $cssClassesField['#attributes']['data-module'] = 'apex_style';
        $form['apex_settings'][$settingsKey]['region_configuration']["style__{$container}_container_classes"] = $cssClassesField;
      }

      // Add styling tab if it doesn't exist.
      if (!isset($form['apex_settings'][$settingsKey]['styling_design'])) {
        $form['apex_settings'][$settingsKey]['styling_design'] = [
          '#type' => 'details',
          '#title' => $this->t('Styling & Design'),
          '#group' => "{$container}_container_tabs",
          '#id' => ApexFormLocation::paneId($settingsKey, 'styling_design'),
        ];
      }

      // Precompute border defaults for this container.
      $borderBase = "style__{$container}_border_";
      $borderOn = $this->setting($borderBase . 'on', $themeName)
        ?? ApexStyleDefaults::BORDER_ON;
      $borderWidth = $this->setting($borderBase . 'width', $themeName)
        ?? ApexStyleDefaults::BORDER_WIDTH;
      $borderStyle = $this->setting($borderBase . 'style', $themeName)
        ?? ApexStyleDefaults::BORDER_STYLE;
      $borderColor = $this->setting($borderBase . 'color', $themeName);
      $borderRadius = $this->setting($borderBase . 'radius', $themeName)
        ?? ApexStyleDefaults::BORDER_RADIUS;

      // Enable border checkbox.
      $form['apex_settings'][$settingsKey]['styling_design']["style__{$container}_border_on"] = [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId("style__{$container}_border_on"),
        '#title' => $this->t('Enable border around this region'),
        '#default_value' => $borderOn,
        '#attributes' => ['data-module' => 'apex_style'],
      ];

      // Border settings fieldset -- visible only when checkbox is checked.
      $borderLocation = match ($container) {
        'top' => ApexFormLocation::TOP_CONTAINER_STYLING,
        'main' => ApexFormLocation::MAIN_CONTAINER_STYLING,
        'bottom' => ApexFormLocation::BOTTOM_CONTAINER_STYLING,
        default => ApexFormLocation::FOOTER_CONTAINER_STYLING,
      };
      // Attached here so apex_style/admin loads only when the fieldset it
      // sizes is built; `--inline` is emitted by this fieldset alone.
      $form['#attached']['library'][] = 'apex_style/admin';

      $form['apex_settings'][$settingsKey]['styling_design']['border_settings'] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Border & Radius Settings'),
        '#attributes' => [
          'class' => ['apex-admin-fieldset apex-admin-fieldset--inline'],
          'data-module' => 'apex_style',
        ],
        '#states' => [
          'visible' => [
            $borderLocation->getCheckboxSelector("style__{$container}_border_on") => ['checked' => TRUE],
          ],
        ],
      ];

      $form['apex_settings'][$settingsKey]['styling_design']['border_settings']["style__{$container}_border_width"] = [
        '#type' => 'number',
        '#title' => $this->t('Width'),
        '#default_value' => $borderWidth,
        '#min' => 0,
        '#max' => ApexStyleDefaults::BORDER_WIDTH_MAX,
        '#field_suffix' => 'px',
        '#attributes' => [
          'class' => ['apex-style__field'],
        ],
      ];

      $form['apex_settings'][$settingsKey]['styling_design']['border_settings']["style__{$container}_border_style"] = [
        '#type' => 'select',
        '#title' => $this->t('Style'),
        '#options' => $this->regionStyle->getBorderStyleOptions(),
        '#default_value' => $borderStyle,
        '#attributes' => [
          'class' => ['apex-style__field'],
        ],
      ];

      // When empty, the border color falls back to var(--r-border) via CSS.
      // The builder carries the server-side hex check.
      $borderColorKey = "style__{$container}_border_color";
      $form['apex_settings'][$settingsKey]['styling_design']['border_settings'][$borderColorKey] =
        $this->colorFieldBuilder->build(
          $this->t('Color'),
          is_string($borderColor) ? $borderColor : NULL,
          'apex_apex_style.theme_settings',
          $borderColorKey,
          attributes: [
            'class' => ['apex-style__field'],
            'placeholder' => $this->t('Use region color'),
          ],
          wrapperAttributes: [
            'class' => ['apex-style__border-color-wrapper'],
          ],
        );

      $form['apex_settings'][$settingsKey]['styling_design']['border_settings']["style__{$container}_border_radius"] = [
        '#type' => 'number',
        '#title' => $this->t('Radius'),
        '#default_value' => $borderRadius,
        '#min' => 0,
        '#max' => ApexStyleDefaults::BORDER_RADIUS_MAX,
        '#field_suffix' => 'px',
        '#attributes' => [
          'class' => ['apex-style__field'],
        ],
      ];
    }
  }

  /**
   * Adds CSS classes fields to individual regions within containers.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addContainerRegionCssClasses(array &$form, string $themeName): void {
    // apex.regions.yml owns which regions sit in which container (`group`).
    $containerRegions = $this->regionStyle->getRegionsByContainer();

    // Alignment options for regions.
    $alignmentOptions = [
      'region-left' => $this->t('Align Left'),
      'region-center' => $this->t('Align Center'),
      'region-right' => $this->t('Align Right'),
    ];

    // Vertical alignment options for regions.
    $valignOptions = [
      'start' => $this->t('Top (Default)'),
      'center' => $this->t('Center'),
      'end' => $this->t('Bottom'),
    ];

    foreach ($containerRegions as $container => $regions) {
      $settingsKey = "{$container}_container";

      // Check if the container settings exist.
      if (!isset($form['apex_settings'][$settingsKey])) {
        continue;
      }

      foreach ($regions as $region) {
        $regionTab = "region_{$region}";

        // Check if the region tab exists.
        if (!isset($form['apex_settings'][$settingsKey][$regionTab])) {
          continue;
        }

        // Add CSS classes field to the region tab.
        $label = ucwords(str_replace('_', ' ', $region));
        $cssField = $this->regionStyle->buildCssClassesFormField($region, $label, $themeName);
        $cssField['#attributes']['data-module'] = 'apex_style';
        $form['apex_settings'][$settingsKey][$regionTab]["style__{$region}_classes"] = $cssField;

        // Precompute alignment defaults for this region.
        $alignDefault = $this->setting("style__{$region}_align", $themeName)
          ?? ApexStyleDefaults::REGION_ALIGN;
        $valignDefault = $this->setting("style__{$region}_valign", $themeName)
          ?? ApexStyleDefaults::REGION_VALIGN;

        // Add region block alignment dropdown.
        $form['apex_settings'][$settingsKey][$regionTab]["style__{$region}_align"] = [
          '#type' => 'select',
          '#title' => $this->t('Region Block Alignment Option'),
          '#options' => $alignmentOptions,
          '#default_value' => $alignDefault,
          '#description' => $this->t('By default, block content is left-aligned. This feature allows theme users to align blocks to the center or right within specific regions through region-level configuration.'),
          '#attributes' => ['data-module' => 'apex_style'],
        ];

        // Add region vertical alignment dropdown.
        $form['apex_settings'][$settingsKey][$regionTab]["style__{$region}_valign"] = [
          '#type' => 'select',
          '#title' => $this->t('Region Vertical Alignment Option'),
          '#options' => $valignOptions,
          '#default_value' => $valignDefault,
          '#description' => $this->t('Controls how this region aligns vertically within its container row when adjacent regions have different heights.'),
          '#attributes' => ['data-module' => 'apex_style'],
        ];
      }
    }
  }

  /**
   * Adds CSS classes fields to standalone regions.
   *
   * A standalone region is one that sits in no container. The set is derived
   * from apex.regions.yml, so it never has to be listed here.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addStandaloneRegionCssClasses(array &$form, string $themeName): void {
    // Form structure:
    // $form['apex_settings'][$region_id]['region_configuration'].
    // apex.regions.yml owns which regions are standalone (no `group`).
    $standaloneRegions = $this->regionStyle->getStandaloneRegions();

    foreach ($standaloneRegions as $region) {
      // Every standalone region carries its CSS-class field on this one tab.
      $tab = 'region_configuration';
      // Form structure uses region_id directly, not "settings_{region}".
      $settingsKey = $region;

      // Check if the region settings exist.
      if (!isset($form['apex_settings'][$settingsKey])) {
        continue;
      }

      // Try to find the tab within the region settings.
      if (isset($form['apex_settings'][$settingsKey][$tab])) {
        // Remove placeholder info message if present.
        unset($form['apex_settings'][$settingsKey][$tab]['style_info']);

        $label = ucwords(str_replace('_', ' ', $region));
        $cssField = $this->regionStyle->buildCssClassesFormField($region, $label, $themeName);
        $cssField['#attributes']['data-module'] = 'apex_style';
        $form['apex_settings'][$settingsKey][$tab]["style__{$region}_classes"] = $cssField;
      }
    }
  }

  /**
   * Adds style features to the Interface Behavior tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $theme
   *   The theme machine name.
   */
  private function addInterfaceBehaviorFeatures(array &$form, string $theme): void {
    // Check if the interface_behavior tab exists using type-safe location.
    $location = ApexFormLocation::GLOBAL_INTERFACE_BEHAVIOR;
    if (!$location->exists($form)) {
      return;
    }

    // Centered login page feature.
    $loginCentered = $this->setting('style__login_centered_on', $theme)
      ?? ApexStyleDefaults::LOGIN_CENTERED;
    $location->addField($form, 'style__login_centered_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Center the login, register, and password reset pages'),
      '#description' => $this->t('When enabled, the login form will be centered with sidebars hidden for a cleaner layout.'),
      '#default_value' => $loginCentered,
      '#weight' => 12,
      '#attributes' => ['data-module' => 'apex_style'],
    ]);

    // Flip header/menu order feature.
    $flipHeader = $this->setting('style__flip_header_menu_on', $theme)
      ?? ApexStyleDefaults::FLIP_HEADER_MENU;
    $location->addField($form, 'style__flip_header_menu_on', [
      '#type' => 'checkbox',
      // Explicit id from the shared helper, so it matches the id any #states
      // selector built from this field's name would read.
      '#id' => ApexFormLocation::fieldNameToId('style__flip_header_menu_on'),
      '#title' => $this->t('Display Primary Navigation region before the Header region'),
      '#description' => $this->t('Swaps the order of the two regions at the top of every page: the Primary Navigation is rendered first and the Header (logo, search, menu trigger) below it. Useful when the menu is the main way visitors move around the site and you want it to be the first thing they reach. A separator line is drawn under the navigation so the two regions still read as distinct. Sticky Primary Navigation, on the Primary Navigation region tab, works with this option on or off.'),
      '#default_value' => $flipHeader,
      '#weight' => 13,
      '#attributes' => ['data-module' => 'apex_style'],
    ]);

    // Breadcrumb/title order feature.
    $breadcrumbFirst = $this->setting('style__breadcrumb_before_title_on', $theme)
      ?? ApexStyleDefaults::BREADCRUMB_BEFORE_TITLE;
    $location->addField($form, 'style__breadcrumb_before_title_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Display Breadcrumb region before the Title region'),
      '#description' => $this->t('Swaps the order of the two regions above the page content: the Breadcrumb is rendered first and the page Title below it. Useful when visitors should see where they are in the site before they read what the page is called. The swap happens in the page markup, so keyboard and screen reader users meet the two regions in the same order they are shown.'),
      '#default_value' => $breadcrumbFirst,
      '#weight' => 13,
      '#attributes' => ['data-module' => 'apex_style'],
    ]);

    // Entity body classes feature.
    $this->addBodyClassSettings($form, $theme);

    // Duo style -- two background layers per region.
    $liveColors = ApexFormLocation::GLOBAL_LIVE_COLORS;
    if (!$liveColors->exists($form)) {
      return;
    }
    $liveColors->addField($form, 'style__duo_mode', [
      '#type' => 'checkbox',
      '#title' => $this->t('Duo style -- two background layers'),
      '#description' => [
        '#type' => 'inline_template',
        '#template' => '<p><strong>{{ mono_label }}</strong> {{ mono_body }}</p>
<p><strong>{{ duo_label }}</strong> {{ duo_body }}</p>',
        '#context' => [
          'mono_label' => $this->t('Mono'),
          'mono_body' => $this->t('(default): each region has a single background color painted on the full-width outer container.'),
          'duo_label' => $this->t('Duo'),
          'duo_body' => $this->t('(checked): the region background paints the inner content area, and the outer container receives a same-family sibling tone derived from the region background, producing a subtle inset frame around every region.'),
        ],
      ],
      '#default_value' => $this->setting('style__duo_mode', $theme)
        ?? ApexStyleDefaults::DUO_MODE,
      '#weight' => 14,
      '#attributes' => ['data-module' => 'apex_style'],
    ]);
  }

  /**
   * Adds entity body class checkboxes to the Interface Behavior tab.
   *
   * Each class type gets its own checkbox for granular control.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $theme
   *   The theme machine name.
   */
  private function addBodyClassSettings(array &$form, string $theme): void {
    $location = ApexFormLocation::GLOBAL_INTERFACE_BEHAVIOR;
    if (!$location->exists($form)) {
      return;
    }

    // Precompute entity body-class defaults.
    $bc = 'style__body_class_';
    $nodeIdOn = $this->setting($bc . 'node_id_on', $theme)
      ?? ApexStyleDefaults::BODY_CLASS_NODE_ID;
    $nodeTypeOn = $this->setting($bc . 'node_type_on', $theme)
      ?? ApexStyleDefaults::BODY_CLASS_NODE_TYPE;
    $viewIdOn = $this->setting($bc . 'view_id_on', $theme)
      ?? ApexStyleDefaults::BODY_CLASS_VIEW_ID;
    $taxonomyOn = $this->setting($bc . 'taxonomy_on', $theme)
      ?? ApexStyleDefaults::BODY_CLASS_TAXONOMY;
    $vocabOn = $this->setting($bc . 'vocabulary_on', $theme)
      ?? ApexStyleDefaults::BODY_CLASS_VOCABULARY;
    $userIdOn = $this->setting($bc . 'user_id_on', $theme)
      ?? ApexStyleDefaults::BODY_CLASS_USER_ID;

    $location->addField($form, 'style__body_class_fieldset', [
      '#type' => 'fieldset',
      '#title' => $this->t('Entity Body Classes'),
      '#description' => $this->t('Add entity-aware CSS classes to the &lt;body&gt; tag for targeted per-page styling.'),
      '#weight' => 20,
      '#attributes' => ['data-module' => 'apex_style'],
      'style__body_class_node_id_on' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Node ID class'),
        '#description' => $this->t('Adds %class to the body.', ['%class' => 'page-node-{NID}']),
        '#default_value' => $nodeIdOn,
      ],
      'style__body_class_node_type_on' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Node type class'),
        '#description' => $this->t('Adds %class to the body.', ['%class' => 'page-node-type-{TYPE}']),
        '#default_value' => $nodeTypeOn,
      ],
      'style__body_class_view_id_on' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Views ID class'),
        '#description' => $this->t('Adds %class to the body.', ['%class' => 'page-view-{VIEW_ID}']),
        '#default_value' => $viewIdOn,
      ],
      'style__body_class_taxonomy_on' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Taxonomy term class'),
        '#description' => $this->t('Adds %class to the body.', ['%class' => 'page-taxonomy-term-{TID}']),
        '#default_value' => $taxonomyOn,
      ],
      'style__body_class_vocabulary_on' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Vocabulary class'),
        '#description' => $this->t('Adds %class when viewing a taxonomy term.', ['%class' => 'page-vocabulary-{VID}']),
        '#default_value' => $vocabOn,
      ],
      'style__body_class_user_id_on' => [
        '#type' => 'checkbox',
        '#title' => $this->t('User ID class'),
        '#description' => $this->t('Adds %class to the body. Disabled by default for privacy.', ['%class' => 'page-user-{UID}']),
        '#default_value' => $userIdOn,
      ],
    ]);
  }

  /**
   * Adds style features to the Typography & Content tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $theme
   *   The theme machine name.
   */
  private function addTypographyContentFeatures(array &$form, string $theme): void {
    // Check if the typography_content tab exists using type-safe location.
    $location = ApexFormLocation::GLOBAL_TYPOGRAPHY_CONTENT;
    if (!$location->exists($form)) {
      return;
    }

    // Get content types for the select options.
    $contentTypes = $this->getContentTypeOptions();

    // Reading mode feature.
    $readingList = $this->setting('style__reading_mode_list', $theme) ?? [];
    $location->addField($form, 'style__reading_mode_list', [
      '#type' => 'checkboxes',
      '#title' => $this->t('Reading Mode'),
      '#default_value' => $readingList,
      '#options' => $contentTypes,
      '#description' => $this->t('Select content types for which "Reading Mode" should be enabled. This limits line length for comfortable reading (optimal: 45-75 characters). Applies to long text fields in full view mode only.'),
      '#weight' => 50,
      '#attributes' => ['data-module' => 'apex_style'],
    ]);

    // Reading mode width in characters.
    $readingWidth = $this->setting('style__reading_mode_width', $theme)
      ?? ApexStyleDefaults::READING_MODE_WIDTH;
    $location->addField($form, 'style__reading_mode_width', [
      '#type' => 'number',
      '#title' => $this->t('Reading Width'),
      '#default_value' => $readingWidth,
      '#min' => ApexStyleDefaults::READING_MODE_WIDTH_MIN,
      '#max' => ApexStyleDefaults::READING_MODE_WIDTH_MAX,
      '#step' => 1,
      '#field_suffix' => $this->t('characters'),
      '#description' => $this->t('Maximum line width in characters (ch units). Optimal reading: 45-75 characters. Default: 65ch.'),
      '#weight' => 51,
      '#attributes' => ['data-module' => 'apex_style'],
    ]);
  }

  /**
   * Gets content type options.
   *
   * @return array<string|int, string|\Stringable>
   *   An array of content type options.
   */
  private function getContentTypeOptions(): array {
    $contentTypes = [];

    try {
      $bundleInfo = $this->entityTypeManager->getStorage('node_type')->loadMultiple();
      foreach ($bundleInfo as $type) {
        $contentTypes[$type->id()] = $type->label();
      }
    }
    catch (\Exception $e) {
      $this->logger->warning(
        'Could not load node types for style settings: @error',
        ['@error' => $e->getMessage()],
      );
    }

    return $contentTypes;
  }

  /**
   * Adds style features to the Nav Primary region.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addNavPrimaryFeatures(array &$form, string $themeName): void {
    // Path: apex_settings.nav_primary.region_configuration.
    if (!isset($form['apex_settings']['nav_primary']['region_configuration'])) {
      return;
    }

    $tab = &$form['apex_settings']['nav_primary']['region_configuration'];

    // Sticky navigation feature.
    $navSticky = $this->setting('style__nav_sticky_on', $themeName)
      ?? ApexStyleDefaults::NAV_STICKY;
    // Independent of the flipped header/menu order: the flip feature's
    // stylesheet leaves the navigation sticky-capable (see nav-sticky.css).
    $tab['style__nav_sticky_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Sticky Primary Navigation'),
      '#description' => $this->t('Pins the Primary Navigation to the top of the window once the visitor scrolls past it, so the menu stays reachable on long pages. A soft shadow appears under it while it is pinned, and it returns to its normal place when the visitor scrolls back up. It works the same when Display Primary Navigation region before the Header is enabled, on the Interface Behavior tab.'),
      '#default_value' => $navSticky,
      '#weight' => 20,
      '#attributes' => ['data-module' => 'apex_style'],
    ];
  }

  /**
   * Adds style features to the Header region.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addHeaderRegionFeatures(array &$form, string $themeName): void {
    // Path: apex_settings.header.region_configuration.
    if (!isset($form['apex_settings']['header']['region_configuration'])) {
      return;
    }

    $tab = &$form['apex_settings']['header']['region_configuration'];

    // Sticky header feature. apex_theme's _header.html.twig prints the sticky
    // class only while the Primary Navigation region is empty, so the header
    // and the sticky navigation never stack on small screens.
    $headerSticky = $this->setting('style__header_sticky_on', $themeName)
      ?? ApexStyleDefaults::HEADER_STICKY;
    $tab['style__header_sticky_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Sticky Header'),
      '#description' => $this->t('Pins the Header to the top of the window while the visitor scrolls, with a soft shadow under it while it is pinned. It works only when the Primary Navigation region is empty, so two pinned bars never stack on small screens. When a block is placed in the Primary Navigation region, the Header scrolls normally and Enable Sticky Primary Navigation applies instead.'),
      '#default_value' => $headerSticky,
      '#weight' => 20,
      '#attributes' => ['data-module' => 'apex_style'],
    ];
  }

  /**
   * Adds style features to the Header Layout & Positioning tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $theme
   *   The theme machine name.
   */
  private function addHeaderLayoutFeatures(array &$form, string $theme): void {
    // Check if the header_layout_positioning tab exists
    // using type-safe location.
    $location = ApexFormLocation::HEADER_LAYOUT;
    if (!$location->exists($form)) {
      return;
    }

    // Header layout: one class per layout.
    // Order of blocks (branding vs menu) does not
    // change the result; CSS targets by element type
    // (branding section, nav, utilities).
    $headerLayoutOptions = [
      [
        'label' => $this->t('Default'),
        'text' => $this->t('Branding at start (logo left, site name and slogan inline), utilities at end.'),
      ],
      [
        'label' => $this->t('Nav center'),
        'text' => $this->t('Branding left, nav links centered in the middle, utility icons (search, menu) on the right.'),
      ],
      [
        'label' => $this->t('Flipped'),
        'text' => $this->t('Utilities at start, branding at end. Same structure as Default, reversed.'),
      ],
      [
        'label' => $this->t('Center'),
        'text' => $this->t('Two rows: nav and utilities at end on top row; branding centered on its own row.'),
      ],
      [
        'label' => $this->t('Stacked'),
        'text' => $this->t('Two rows: nav and utilities at end on top row; branding on its own row with logo, site name, and slogan stacked vertically.'),
      ],
      [
        'label' => $this->t('Default + Center'),
        'text' => $this->t('Default above the header collapse breakpoint, Center below.'),
      ],
      [
        'label' => $this->t('Default + Stacked'),
        'text' => $this->t('Default above the header collapse breakpoint, Stacked below.'),
      ],
    ];
    $headerLayoutDescription = [
      '#type' => 'inline_template',
      '#template' => '<p><strong>{{ intro }}</strong></p>
<ul class="list-compact">
{% for option in options %}  <li><strong>{{ option.label }}:</strong> {{ option.text }}</li>
{% endfor %}</ul>',
      '#context' => [
        'intro' => $this->t('Choose how the logo, site name, slogan, and utility icons are arranged. Layout is independent of block order in the region.'),
        'options' => $headerLayoutOptions,
      ],
    ];

    $headerLayout = $this->setting('style__header_layout', $theme);
    $location->addField($form, 'style__header_layout', [
      '#type' => 'select',
      '#title' => $this->t('Header layout'),
      '#description' => $headerLayoutDescription,
      '#options' => [
        'default' => $this->t('Default'),
        'nav-center' => $this->t('Nav center'),
        'flipped' => $this->t('Flipped'),
        'center' => $this->t('Center'),
        'stacked' => $this->t('Stacked'),
        'default-center' => $this->t('Default + Center'),
        'default-stacked' => $this->t('Default + Stacked'),
      ],
      '#default_value' => ApexStyleDefaults::normalizeHeaderLayout($headerLayout),
      '#weight' => 20,
      '#attributes' => ['data-module' => 'apex_style'],
    ]);
  }

  /**
   * Adds style features to the Title region.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addPageTitleFeatures(array &$form, string $themeName): void {
    // Path: apex_settings.title.region_configuration.
    if (!isset($form['apex_settings']['title']['region_configuration'])) {
      return;
    }

    $tab = &$form['apex_settings']['title']['region_configuration'];

    // Page title alignment feature.
    $titleAlign = $this->setting('style__title_align', $themeName)
      ?? ApexStyleDefaults::TITLE_ALIGN;
    $tab['style__title_align'] = [
      '#type' => 'select',
      '#title' => $this->t('Title Alignment'),
      '#description' => $this->t('Choose the horizontal alignment for the page title.'),
      '#options' => [
        'left' => $this->t('Left (Default)'),
        'center' => $this->t('Center'),
        'right' => $this->t('Right'),
      ],
      '#default_value' => $titleAlign,
      '#weight' => 20,
      '#attributes' => ['data-module' => 'apex_style'],
    ];
  }

  /**
   * Reads a style theme setting for the given theme.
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
