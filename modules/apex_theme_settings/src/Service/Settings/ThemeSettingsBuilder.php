<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Provides theme settings builder service.
 *
 * Dynamically builds theme settings forms based on:
 * - Regions defined in the theme's info.yml
 * - Which APEX sub-modules are enabled.
 *
 * All user-facing strings use $this->t() for translation. Markup::create()
 * is used only for structural HTML that wraps already-translated content.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsBuilder implements ThemeSettingsBuilderInterface {

  use StringTranslationTrait;

  /**
   * Section kind: a coordinator section this class builds itself.
   */
  private const KIND_COORDINATOR = 'coordinator';

  /**
   * Section kind: one region's accordion, built from region data.
   */
  private const KIND_SINGLE = 'single';

  /**
   * Section kind: a region container's accordion, built from region data.
   */
  private const KIND_CONTAINER = 'container';

  /**
   * Section kind: the header - a coordinator section gated on its region.
   */
  private const KIND_HEADER = 'header';

  /**
   * Section kind: a feature accordion, always last and never region-gated.
   */
  private const KIND_FEATURE = 'feature';

  /**
   * Organized region data per theme name, memoized for this request.
   *
   * @var array<string, array<mixed, mixed>>
   */
  private array $regionDataCache = [];

  /**
   * Constructs a ThemeSettingsBuilder service.
   *
   * @param \Drupal\apex_theme_settings\Service\Settings\ThemeSettingsHelperInterface $helper
   *   The theme settings helper.
   * @param \Drupal\apex_theme_settings\Service\Settings\ModuleInfoMessageBuilderInterface $moduleInfoMessage
   *   Builds the "enable this module" notice for a disabled module's tab.
   * @param \Drupal\apex_theme_settings\Service\Settings\AccordionTitleBuilderInterface $accordionTitle
   *   Builds the styled accordion titles.
   * @param \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $registry
   *   The APEX feature registry (authoritative source for module availability).
   * @param \Drupal\apex_theme_settings\Service\Settings\RegionFormStructureBuilderInterface $regionBuilder
   *   The region form structure builder.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeSettingsHelperInterface $helper,
    private readonly ModuleInfoMessageBuilderInterface $moduleInfoMessage,
    private readonly AccordionTitleBuilderInterface $accordionTitle,
    private readonly ApexFeatureRegistryInterface $registry,
    private readonly RegionFormStructureBuilderInterface $regionBuilder,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildForm(array &$form, FormStateInterface $form_state, string $themeName): array {
    // Attach the shared admin CSS/JS framework.
    $form['#attached']['library'][] = 'apex/admin-settings';

    // Adjust core form element weights and add icons to match APEX accordions.
    //
    // `logo` and `favicon` are guarded: ThemeSettingsForm.php:232 and :270
    // build each only with file.module and the theme's `features:` entry, and
    // an unguarded write would create a typeless element.
    if (isset($form['logo'])) {
      $form['logo']['#weight'] = 97;
      $form['logo']['#title'] = $this->accordionTitle->build(
        $this->t('Logo Image'),
        'logo',
      );
    }

    if (isset($form['favicon'])) {
      $form['favicon']['#open'] = FALSE;
      $form['favicon']['#weight'] = 98;
      $form['favicon']['#title'] = $this->accordionTitle->build(
        $this->t('Favicon'),
        'favicon',
      );
    }

    // `theme_settings` needs no guard: core creates it unconditionally
    // (ThemeSettingsForm.php:204) and only toggles the child checkboxes.
    $form['theme_settings']['#open'] = FALSE;
    $form['theme_settings']['#weight'] = 99;
    $form['theme_settings']['#title'] = $this->accordionTitle->build(
      $this->t('Page Element Display'),
      'theme_settings',
    );

    // Region status dashboard card (inline, replaces messenger status).
    $form['apex_status_dashboard'] = $this->helper->buildStatusDashboard($themeName);

    // Get organized region data dynamically from theme.
    $regionData = $this->regionData($themeName);
    $regionsWithBlocks = $regionData['with_blocks'];
    $singles = $regionData['singles'];
    $containers = $regionData['containers'];

    // Dispatch on the entry's kind, never its key, so a sub-theme region named
    // like a coordinator section cannot build the wrong one. The default arm
    // throws so a planned key without a builder fails loudly.
    foreach ($this->orderedSections($regionData) as $section) {
      $key = $section['key'];

      if ($section['kind'] === self::KIND_SINGLE) {
        $this->regionBuilder->buildSingleRegion($form, $key, $singles[$key]);
        continue;
      }

      if ($section['kind'] === self::KIND_CONTAINER) {
        $this->regionBuilder->buildGroupedContainer(
          $form,
          $key,
          $containers[$key],
          $regionsWithBlocks
        );
        continue;
      }

      match ($key) {
        'blueprint' => $this->buildBlueprintSettings($form),
        'global' => $this->buildGlobalSettings($form, $themeName),
        'apex_page' => $this->buildPageWrapperSettings($form),
        'header' => $this->buildHeaderSettings($form),
        'comments' => $this->buildCommentsSettings($form),
        'back_to_top' => $this->buildBackToTopSettings($form),
        'preloader' => $this->buildPreloaderSettings($form),
        'performance' => $this->buildPerformanceSettings($form),
        default => throw new \LogicException(sprintf(
          'orderedSections() planned coordinator section "%s" with no builder.',
          $key
        )),
      };
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getCoordinatorSectionKeysInOrder(string $themeName): array {
    $sections = $this->orderedSections($this->regionData($themeName));

    return array_column($sections, 'key');
  }

  /**
   * Declares the top-level section build order.
   *
   * The single source of truth for the order of the `apex_settings`
   * accordions: `buildForm()` creates sections from it and
   * `getCoordinatorSectionKeysInOrder()` maps it to keys for
   * `ApexThemeSettingsFormAlterHooks::applyRegistryFormOrder()`.
   *
   * @param array<mixed, mixed> $regionData
   *   Organized region data, as returned by
   *   ThemeSettingsHelperInterface::getOrganizedRegions().
   *
   * @return list<array{key: string, kind: string}>
   *   Entries in build order. A `single`, `header` or `container` entry appears
   *   only when the theme has that region with at least one enabled block.
   */
  private function orderedSections(array $regionData): array {
    $singles = is_array($regionData['singles'] ?? NULL)
      ? $regionData['singles']
      : [];
    $containers = is_array($regionData['containers'] ?? NULL)
      ? $regionData['containers']
      : [];

    // The page order, top to bottom. Code Injection is not part of 'global':
    // apex_injector registers its own `code_fusion` section through the
    // settings event.
    $plan = [
      ['blueprint', self::KIND_COORDINATOR],
      ['global', self::KIND_COORDINATOR],
      ['apex_page', self::KIND_COORDINATOR],
      ['overlay_search', self::KIND_SINGLE],
      ['overlay_login', self::KIND_SINGLE],
      ['highlight', self::KIND_SINGLE],
      ['header', self::KIND_HEADER],
      ['nav_primary', self::KIND_SINGLE],
      ['nav_offcanvas', self::KIND_SINGLE],
      ['hero', self::KIND_SINGLE],
      ['top_container', self::KIND_CONTAINER],
      ['messages', self::KIND_SINGLE],
      ['title', self::KIND_SINGLE],
      ['breadcrumb', self::KIND_SINGLE],
      ['content_above', self::KIND_SINGLE],
      ['main_container', self::KIND_CONTAINER],
      ['content_below', self::KIND_SINGLE],
      ['bottom_container', self::KIND_CONTAINER],
      ['footer_container', self::KIND_CONTAINER],
      ['nav_footer', self::KIND_SINGLE],
      ['copyright', self::KIND_SINGLE],
      ['comments', self::KIND_FEATURE],
      ['back_to_top', self::KIND_FEATURE],
      ['preloader', self::KIND_FEATURE],
      ['performance', self::KIND_FEATURE],
    ];

    $sections = [];
    $features = [];
    $namedSingles = [];
    foreach ($plan as [$key, $kind]) {
      if ($kind === self::KIND_SINGLE || $kind === self::KIND_HEADER) {
        // Remember every single the plan names, present or not, so the
        // catch-all below can tell a custom region from a known one.
        $namedSingles[] = $key;
        if (!isset($singles[$key])) {
          continue;
        }
      }
      if ($kind === self::KIND_CONTAINER && !isset($containers[$key])) {
        continue;
      }
      if ($kind === self::KIND_FEATURE) {
        $features[] = ['key' => $key, 'kind' => $kind];
        continue;
      }
      $sections[] = ['key' => $key, 'kind' => $kind];
    }

    // Custom sub-theme regions the plan does not name sit after the known
    // regions and before the feature accordions.
    foreach ($singles as $regionId => $regionInfo) {
      if (!is_string($regionId) || in_array($regionId, $namedSingles, TRUE)) {
        continue;
      }
      $sections[] = ['key' => $regionId, 'kind' => self::KIND_SINGLE];
    }

    return array_merge($sections, $features);
  }

  /**
   * Returns organized region data for a theme, memoized per request.
   *
   * `getOrganizedRegions()` runs a block-status query per region, and both
   * callers run inside one form alter.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return array<mixed, mixed>
   *   Organized region data from
   *   ThemeSettingsHelperInterface::getOrganizedRegions().
   */
  private function regionData(string $themeName): array {
    if (!isset($this->regionDataCache[$themeName])) {
      $this->regionDataCache[$themeName] =
        $this->helper->getOrganizedRegions($themeName);
    }

    return $this->regionDataCache[$themeName];
  }

  /**
   * {@inheritdoc}
   */
  public function buildBlueprintSettings(array &$form): array {
    $form['apex_settings']['blueprint'] = [
      '#type' => 'details',
      '#title' => $this->accordionTitle->build($this->t('Theme Blueprint & Flexibility Showcase'), 'blueprint'),
      '#description' => $this->t('Visual representation of the theme regions and page structure.'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
      '#weight' => -100,
    ];

    // Check if apex_blueprint module is enabled via the feature registry.
    if (!$this->registry->has('apex_blueprint')) {
      $heading = $this->t('Visual Page Blueprint Available');
      $intro = $this->t('Want to see an interactive visual map of all theme regions?');
      $enableCmd = $this->t('To enable: %command', ['%command' => 'drush en apex_blueprint -y']);

      $form['apex_settings']['blueprint']['blueprint_info'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['apex-message', 'apex-message--info'],
        ],
        'heading' => [
          '#type' => 'html_tag',
          '#tag' => 'h3',
          '#value' => $heading,
        ],
        'intro' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          'strong' => [
            '#type' => 'html_tag',
            '#tag' => 'strong',
            '#value' => $intro,
          ],
        ],
        'description' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $this->t('Enable the %module module to unlock:', ['%module' => 'apex_blueprint']),
        ],
        'features' => [
          '#theme' => 'item_list',
          '#items' => [
            $this->t('Visual blueprint showing all 25+ theme regions'),
            $this->t('Color-coded sections (header, content, sidebars, footer)'),
            $this->t("Descriptions explaining each region's purpose"),
            $this->t('Real-world examples and use cases'),
          ],
        ],
        'enable' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          'strong' => [
            '#type' => 'html_tag',
            '#tag' => 'strong',
            '#value' => $enableCmd,
          ],
        ],
      ];
    }

    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['blueprint'],
      'apex_schemes',
      'schemes_info'
    );

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildGlobalSettings(array &$form, string $themeName = ''): array {
    $form['apex_settings']['global'] = [
      '#type' => 'details',
      '#title' => $this->accordionTitle->build($this->t('Global Site'), 'global'),
      '#description' => $this->t('Site-wide theme settings.'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
    ];

    // Create vertical tabs container.
    $form['apex_settings']['global']['global_tabs'] = [
      '#type' => 'vertical_tabs',
      '#default_tab' => ApexFormLocation::paneId('global', 'layout_dimensions'),
    ];

    // Layout & Dimensions Tab.
    $form['apex_settings']['global']['layout_dimensions'] = [
      '#type' => 'details',
      '#title' => $this->t('Layout & Dimensions'),
      '#group' => 'global_tabs',
      '#id' => ApexFormLocation::paneId('global', 'layout_dimensions'),
      '#weight' => -10,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['global']['layout_dimensions'],
      'apex_width',
      'width_info'
    );

    // Branding Tab. Site-wide strings here, not under a region accordion,
    // which exists only when the region has enabled blocks.
    $form['apex_settings']['global']['branding'] = [
      '#type' => 'details',
      '#title' => $this->t('Branding'),
      '#group' => 'global_tabs',
      '#id' => ApexFormLocation::paneId('global', 'branding'),
      '#weight' => -9,
    ];

    $logoAlt = $this->themeSettingsProvider
      ->getSetting('theme_settings__header_logo_alt', $themeName ?: NULL);
    $form['apex_settings']['global']['branding']['theme_settings__header_logo_alt'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Site Logo Alt Text'),
      '#description' => $this->t('Enter the text to be used for the Site Name Link Title and Site Logo Image Alt.'),
      '#default_value' => $logoAlt,
    ];

    // Unset (sub-themes, sites older than the key) means on, matching
    // ApexThemeHooks::brandingHeading().
    $frontH1 = $this->themeSettingsProvider
      ->getSetting('theme_settings__front_site_name_h1_on', $themeName ?: NULL);
    $form['apex_settings']['global']['branding']['theme_settings__front_site_name_h1_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use the site name as the front page heading'),
      '#description' => $this->t('On the front page, the site name in the header becomes the main heading (h1). Turn this off when the front page content provides its own main heading.'),
      '#default_value' => $frontH1 === NULL ? TRUE : (bool) $frontH1,
    ];

    // Typography & Content Tab.
    $form['apex_settings']['global']['typography_content'] = [
      '#type' => 'details',
      '#title' => $this->t('Typography & Content'),
      '#group' => 'global_tabs',
      '#id' => ApexFormLocation::paneId('global', 'typography_content'),
      '#weight' => -8,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['global']['typography_content'],
      'apex_typography',
      'typography_info'
    );

    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['global']['typography_content'],
      'apex_font',
      'font_info'
    );

    // Edit Colors live tab: the live color editor and the Duo background style.
    $form['apex_settings']['global']['live_colors'] = [
      '#type' => 'details',
      '#title' => $this->t('Edit Colors live'),
      '#group' => 'global_tabs',
      '#id' => ApexFormLocation::paneId('global', 'live_colors'),
      '#weight' => -11,
    ];

    // Block & Visibility Tab.
    $form['apex_settings']['global']['block_visibility'] = [
      '#type' => 'details',
      '#title' => $this->t('Block & Visibility'),
      '#group' => 'global_tabs',
      '#id' => ApexFormLocation::paneId('global', 'block_visibility'),
      '#weight' => -6,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['global']['block_visibility'],
      'apex_block',
      'block_info'
    );

    // Form Elements Tab.
    $form['apex_settings']['global']['form_elements'] = [
      '#type' => 'details',
      '#title' => $this->t('Form Elements'),
      '#group' => 'global_tabs',
      '#id' => ApexFormLocation::paneId('global', 'form_elements'),
      '#weight' => -4,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['global']['form_elements'],
      'apex_form',
      'form_info'
    );

    // Interface Behavior Tab.
    $form['apex_settings']['global']['interface_behavior'] = [
      '#type' => 'details',
      '#title' => $this->t('Interface Behavior'),
      '#group' => 'global_tabs',
      '#id' => ApexFormLocation::paneId('global', 'interface_behavior'),
      '#weight' => -2,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['global']['interface_behavior'],
      'apex_menu',
      'menu_info'
    );

    // Accessibility Tab, populated by the apex module's
    // ThemeSettingsSubscriber.
    $form['apex_settings']['global']['accessibility'] = [
      '#type' => 'details',
      '#title' => $this->t('Accessibility'),
      '#group' => 'global_tabs',
      '#id' => ApexFormLocation::paneId('global', 'accessibility'),
      '#weight' => 0,
    ];

    // System Tabs tab. Keyed 'system_tabs', not 'tabs': paneId('global',
    // 'tabs') equals the id core derives for the 'global_tabs' container
    // (FormBuilder.php:1043, HTML::getId()), and an explicit '#id' bypasses
    // HTML::getUniqueId().
    $form['apex_settings']['global']['system_tabs'] = [
      '#type' => 'details',
      '#title' => $this->t('System Tabs'),
      '#group' => 'global_tabs',
      '#id' => ApexFormLocation::paneId('global', 'system_tabs'),
      '#weight' => 3,
    ];
    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['global']['system_tabs'],
      'apex_tabs',
      'tabs_info'
    );

    return $form;
  }

  /**
   * Builds the Comments settings accordion.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildCommentsSettings(array &$form): array {
    $form['apex_settings']['comments'] = [
      '#type' => 'details',
      '#title' => $this->accordionTitle->build($this->t('Comments'), 'comments'),
      '#description' => $this->t('Comment display and behavior settings.'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
    ];
    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['comments'],
      'apex_comment',
      'comment_info'
    );

    return $form;
  }

  /**
   * Builds the Back to Top settings accordion.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildBackToTopSettings(array &$form): array {
    $form['apex_settings']['back_to_top'] = [
      '#type' => 'details',
      '#title' => $this->accordionTitle->build($this->t('Back to Top'), 'back_to_top'),
      '#description' => $this->t('Back to top button position, appearance, behavior, and colors.'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
    ];
    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['back_to_top'],
      'apex_back_to_top',
      'back_to_top_info'
    );

    return $form;
  }

  /**
   * Builds the Preloader settings accordion.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   *
   * @return array<string, mixed>
   *   The modified form array.
   */
  public function buildPreloaderSettings(array &$form): array {
    $form['apex_settings']['preloader'] = [
      '#type' => 'details',
      '#title' => $this->accordionTitle->build($this->t('Loading & Transitions'), 'preloader'),
      '#description' => $this->t('Everything that happens between a click and the next page being readable: whether an overlay covers the wait, whether regions morph, and how content fades in.'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
    ];
    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['preloader'],
      'apex_preloader',
      'preloader_info'
    );

    // The tabs container and the two cross-module panes are built here because
    // three subscribers write into this accordion (apex_animation at 50,
    // apex_performance at 39, apex_preloader at 38) and a '#group' naming an
    // absent container renders the pane loose. The parent runs first.
    // apex_preloader still owns its own five panes.
    $form['apex_settings']['preloader']['preloader_tabs'] = [
      '#type' => 'vertical_tabs',
      '#default_tab' => ApexFormLocation::LOADING_ON_CLICK->tabId(),
    ];

    // Pane 1: the five features (three modules) that compete for the moment
    // between click and next page, shown together so the collision is visible
    // where the choice is made (APEX-FEATURE-REGISTER.md § 3.1).
    $form['apex_settings']['preloader']['what_happens_on_click'] = [
      '#type' => 'details',
      '#title' => $this->t('What happens on click'),
      '#description' => $this->t('Read this first. Several separate features act on the same moment, and turning more of them on does not layer them -- they compete, and one usually cancels another out. Nothing is switched on from this tab: each feature is switched on beside its own settings.'),
      '#group' => 'preloader_tabs',
      '#id' => ApexFormLocation::LOADING_ON_CLICK->tabId(),
      '#weight' => -20,
    ];

    // Durations for whatever pane 1 switched on; last on purpose.
    $form['apex_settings']['preloader']['transitions_fades'] = [
      '#type' => 'details',
      '#title' => $this->t('Transitions & fades'),
      '#description' => $this->t('Motion that is not the preloader overlay. Each effect is switched on here, immediately above the settings it controls.'),
      '#group' => 'preloader_tabs',
      '#id' => ApexFormLocation::LOADING_TRANSITIONS->tabId(),
      '#weight' => 0,
    ];

    // Without this the tab renders empty whenever apex_animation is off.
    // addTo() is a no-op when the module is enabled, and apex_animation unsets
    // the placeholder before writing its own fields.
    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['preloader']['transitions_fades'],
      'apex_animation',
      'animation_info'
    );

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildPerformanceSettings(array &$form): array {
    $form['apex_settings']['performance'] = [
      '#type' => 'details',
      '#title' => $this->accordionTitle->build($this->t('Performance'), 'performance'),
      '#description' => $this->t('Performance optimization features: content visibility, speculation rules, resource hints, font metrics, and more.'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
    ];
    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['performance'],
      'apex_performance',
      'performance_info'
    );

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildPageWrapperSettings(array &$form): array {
    $form['apex_settings']['apex_page'] = [
      '#type' => 'details',
      '#title' => $this->accordionTitle->build($this->t('Apex Page'), 'apex_page'),
      '#description' => $this->t('The Apex Page serves as the encompassing div for all regions within the site. Any settings applied to it will have a global effect.'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
    ];

    // Create vertical tabs container.
    $form['apex_settings']['apex_page']['apex_page_tabs'] = [
      '#type' => 'vertical_tabs',
      '#default_tab' => ApexFormLocation::paneId('apex_page', 'css_classes_styling'),
    ];

    // CSS Classes & Styling Tab.
    $form['apex_settings']['apex_page']['css_classes_styling'] = [
      '#type' => 'details',
      '#title' => $this->t('CSS Classes & Styling'),
      '#group' => 'apex_page_tabs',
      '#id' => ApexFormLocation::paneId('apex_page', 'css_classes_styling'),
      '#weight' => -10,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['apex_page']['css_classes_styling'],
      'apex_style',
      'style_info'
    );

    // Backgrounds Tab (weight 100 — always last). Replaced by the
    // apex_region_backgrounds EventSubscriber when that module is
    // enabled; otherwise shows the "enable module" info message.
    $form['apex_settings']['apex_page']['backgrounds'] = [
      '#type' => 'details',
      '#title' => $this->t('Backgrounds'),
      '#group' => 'apex_page_tabs',
      '#id' => ApexFormLocation::paneId('apex_page', 'backgrounds'),
      '#weight' => 100,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings']['apex_page']['backgrounds'],
      'apex_region_backgrounds',
      'region_backgrounds_info'
    );

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeaderSettings(array &$form): array {
    $regionId = 'header';

    $form['apex_settings'][$regionId] = [
      '#type' => 'details',
      '#title' => $this->accordionTitle->build($this->t('Header'), 'header'),
      '#description' => $this->t('Configure the header layout, branding, typography, and styling options.'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
    ];

    // Create vertical tabs container.
    $form['apex_settings'][$regionId]['header_tabs'] = [
      '#type' => 'vertical_tabs',
      '#default_tab' => ApexFormLocation::paneId($regionId, 'region_configuration'),
    ];

    // Region Configuration Tab (first tab for consistency).
    $form['apex_settings'][$regionId]['region_configuration'] = [
      '#type' => 'details',
      '#title' => $this->t('Region Configuration'),
      '#group' => 'header_tabs',
      '#id' => ApexFormLocation::paneId($regionId, 'region_configuration'),
      '#weight' => -20,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$regionId]['region_configuration'],
      'apex_display',
      'visibility_info'
    );

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$regionId]['region_configuration'],
      'apex_style',
      'style_info'
    );

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$regionId]['region_configuration'],
      'apex_a11y',
      'a11y_info'
    );

    // Header Layout & Positioning Tab.
    $form['apex_settings'][$regionId]['header_layout_positioning'] = [
      '#type' => 'details',
      '#title' => $this->t('Header Layout & Positioning'),
      '#group' => 'header_tabs',
      '#id' => ApexFormLocation::paneId($regionId, 'header_layout_positioning'),
      '#weight' => -10,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$regionId]['header_layout_positioning'],
      'apex_style',
      'layout_info'
    );

    // Typography Settings Tab.
    $form['apex_settings'][$regionId]['typography_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Typography Settings'),
      '#group' => 'header_tabs',
      '#id' => ApexFormLocation::paneId($regionId, 'typography_settings'),
      '#weight' => -6,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$regionId]['typography_settings'],
      'apex_typography',
      'typography_info'
    );

    // Accessibility Tab (weight 50 ensures it is always the last tab).
    $form['apex_settings'][$regionId]['accessibility'] = [
      '#type' => 'details',
      '#title' => $this->t('Accessibility'),
      '#group' => 'header_tabs',
      '#id' => ApexFormLocation::paneId($regionId, 'accessibility'),
      '#weight' => 50,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$regionId]['accessibility'],
      'apex_a11y',
      'a11y_info'
    );

    // Backgrounds Tab (weight 100 — always last). Replaced by the
    // apex_region_backgrounds EventSubscriber when that module is
    // enabled; otherwise shows the "enable module" info message.
    $form['apex_settings'][$regionId]['backgrounds'] = [
      '#type' => 'details',
      '#title' => $this->t('Backgrounds'),
      '#group' => 'header_tabs',
      '#id' => ApexFormLocation::paneId($regionId, 'backgrounds'),
      '#weight' => 100,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$regionId]['backgrounds'],
      'apex_region_backgrounds',
      'region_backgrounds_info'
    );

    return $form;
  }

}
