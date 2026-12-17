<?php

declare(strict_types=1);

namespace Drupal\apex_font\EventSubscriber;

use Drupal\apex_font\Service\Font\FontAttacherInterface;
use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\apex_font\Service\Font\FontOptionsProviderInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\apex_theme_settings\Service\Settings\AccordionIconRegistry;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_font theme settings form integration.
 *
 * Adds Libraries & Fonts Settings accordion with font selection options.
 * Priority 65 ensures font settings are added after layout but before styling.
 *
 * Also adds Site Name font to Header accordion (priority 64) and
 * Title font to Title accordion (priority 63).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  /**
   * Font select => [its off value, the "load locally" checkbox it gates].
   *
   * The off value is what the select's `#states` condition hides the
   * checkbox on: 'none' for the two icon fonts, '' (theme default) for the
   * text fonts.
   *
   * @var array<string, array{string, string}>
   */
  public const LOCAL_TOGGLE_GATES = [
    'font__awesome' => ['none', 'font__awesome_local_on'],
    'font__material_symbols' => ['none', 'font__material_symbols_local_on'],
    'font__global' => ['', 'font__global_local_on'],
    'font__heading' => ['', 'font__heading_local_on'],
    'font__special' => ['', 'font__special_local_on'],
    'font__site_name' => ['', 'font__site_name_local_on'],
    'font__title' => ['', 'font__title_local_on'],
  ];

  /**
   * Form-only checkbox: use a global site font for headings.
   *
   * Not stored. headingSourceSubmit() copies the chosen global font into
   * font__heading, the one setting the heading slot reads, and removes both
   * form-only values before core saves. The names have no font__ prefix
   * because they are never config keys.
   */
  public const HEADING_USE_GLOBAL = 'heading_font_use_global';

  /**
   * Form-only select: the global site font used for headings.
   */
  public const HEADING_GLOBAL_FONT = 'heading_font_global';

  use StringTranslationTrait;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex_font\Service\Font\FontOptionsProviderInterface $optionsProvider
   *   The font options provider service.
   * @param \Drupal\apex_font\Service\Font\FontDataProviderInterface $dataProvider
   *   The font data provider service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory for reading site name.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps default-valued preload boxes out of THEME.settings.
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   Reads the preload keys' defaults from the config schema.
   */
  public function __construct(
    private readonly FontOptionsProviderInterface $optionsProvider,
    private readonly FontDataProviderInterface $dataProvider,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly SchemaDefaultsResolverInterface $schemaDefaults,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 65],
    ];
  }

  /**
   * Adds font settings to theme settings form.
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

    // Create the Libraries & Fonts Settings accordion.
    $this->buildLibrariesFontsSection($form, $themeName);
    $event->registerSection('libraries_fonts', 'apex_font', 0);

    // Add Site Name font to Header accordion.
    $this->addSiteNameFontToHeader($form, $themeName);

    // Add Title font to Title accordion.
    $this->addPageTitleFontToTitle($form, $themeName);

    // Attach admin font preview library and font metadata for JS.
    $form['#attached']['library'][] = 'apex_font/admin-font-preview';
    $form['#attached']['drupalSettings']['apexFontInfo'] = $this->buildFontMetadataForJs();
    $siteName = $this->configFactory->get('system.site')->get('name');
    $form['#attached']['drupalSettings']['apexFontSiteName'] = is_string($siteName) ? $siteName : '';

    // Runs before core's theme-settings save writes the values into
    // THEME.settings (rule 27a).
    // Order: the reset runs first, then the dropper sees its zeros
    // (array_unshift() puts the later call first).
    array_unshift($form['#submit'], [$this, 'dropPreloadDefaultsSubmit']);
    array_unshift($form['#submit'], [static::class, 'resetLocalToggleSubmit']);
    // Runs before both: the reset must see the heading font actually chosen.
    array_unshift($form['#submit'], [static::class, 'headingSourceSubmit']);

    $event->setForm($form);
  }

  /**
   * Switches off every "load locally" checkbox whose font select is off.
   *
   * Rule 27a. Each checkbox is `#states`-hidden while its select is at the
   * off value, but the browser still posts it, so a ticked box would stay
   * stored and apply again as soon as a font is chosen. A select absent from
   * the submitted values (the form did not render it) is skipped. The reset
   * value, 0, is the schema default (`font__*_local_on: false`), pinned by
   * LocalToggleResetTest.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public static function resetLocalToggleSubmit(array &$form, FormStateInterface $form_state): void {
    foreach (self::LOCAL_TOGGLE_GATES as $select => [$off, $toggle]) {
      // Scalar gate on a keyed traversal; the keys come from a constant map.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($select)) {
        continue;
      }
      if ($form_state->hasValue($select) && $form_state->getValue($select) === $off) {
        $form_state->setValue($toggle, 0);
      }
    }
    // A "Preload" box is hidden while its "Load locally" box is off, but is
    // still posted: store it off so it never applies to a CDN font.
    foreach (FontAttacherInterface::PRELOAD_TOGGLES as $local => $preload) {
      // Scalar gate on a keyed traversal; the keys come from a constant map.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($local)) {
        continue;
      }
      if ($form_state->hasValue($local) && !$form_state->getValue($local)) {
        $form_state->setValue($preload, 0);
      }
    }
  }

  /**
   * Keeps unticked "Preload" boxes out of THEME.settings.
   *
   * The seven boxes are new keys with a schema default of false; core's save
   * would store every unticked box, so an untouched save would add seven keys
   * (UntouchedSaveStoresNothingTest). The schema is the one owner of their
   * default; the dropper unsets a value equal to it and clears a stored one.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public function dropPreloadDefaultsSubmit(array &$form, FormStateInterface $form_state): void {
    $defaults = array_intersect_key(
      $this->schemaDefaults->getDefaultsForPrefix('font__'),
      array_flip(FontAttacherInterface::PRELOAD_TOGGLES),
    );
    $this->defaultDropper->drop($form_state, $defaults);
  }

  /**
   * Builds the "Preload" checkbox that sits under a "Load locally" checkbox.
   *
   * Visible only while that local checkbox is ticked and its font select is
   * not off; unticked by default (schema `font__*_preload_on: false`).
   * resetLocalToggleSubmit() stores it as off when its local box is off.
   *
   * @param string $select
   *   The font select key, a LOCAL_TOGGLE_GATES key.
   * @param \Drupal\apex\Form\ApexFormLocation $location
   *   Where the select and its local checkbox render.
   * @param string $themeName
   *   The theme machine name.
   * @param int|null $weight
   *   The local checkbox's weight, so the preload box sorts right after it.
   * @param list<array<string, array<string, mixed>>> $chosen
   *   The `#states` condition sets that mean "a font is chosen", any one of
   *   them enough; by default the font select not being off.
   *
   * @return array<string, mixed>
   *   The checkbox element.
   */
  private function preloadToggle(string $select, ApexFormLocation $location, string $themeName, ?int $weight = NULL, array $chosen = []): array {
    [$off, $local] = self::LOCAL_TOGGLE_GATES[$select];
    $preload = FontAttacherInterface::PRELOAD_TOGGLES[$local];
    $chosen = $chosen ?: [
      [ApexFormLocation::getElementSelector($location->getFormElementName($select), $select) => ['!value' => $off]],
    ];
    $visible = [];
    foreach ($chosen as $condition) {
      if ($visible !== []) {
        $visible[] = 'or';
      }
      $visible[] = [$location->getCheckboxSelector($local) => ['checked' => TRUE]] + $condition;
    }
    $element = [
      '#type' => 'checkbox',
      '#title' => $this->t('Preload this font'),
      '#description' => $this->t('Starts downloading this self-hosted font file as the page begins to load, so it shows sooner. Best for a font used near the top of the page.'),
      '#default_value' => $this->themeSettingsProvider->getSetting($preload, $themeName) ?? 0,
      '#attributes' => ['data-module' => 'apex_font'],
      '#states' => [
        'visible' => count($visible) === 1 ? $visible[0] : $visible,
      ],
    ];
    if ($weight !== NULL) {
      $element['#weight'] = $weight;
    }
    return $element;
  }

  /**
   * Builds the Libraries & Fonts Settings section.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildLibrariesFontsSection(array &$form, string $themeName): void {
    // Reads a theme setting for the active theme (short local alias).
    $get = fn (string $key): mixed =>
      $this->themeSettingsProvider->getSetting($key, $themeName);

    // Create the main accordion.
    $form['apex_settings']['libraries_fonts'] = [
      '#type' => 'details',
      '#title' => AccordionIconRegistry::buildTitle($this->t('Libraries & Fonts'), 'libraries_fonts'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
      '#weight' => -85,
    ];

    // Create vertical tabs container.
    $form['apex_settings']['libraries_fonts']['libraries_fonts_tabs'] = [
      '#type' => 'vertical_tabs',
      // Without '#tree' each pane's '#parents' is its own key, so the id is
      // 'edit-global-fonts' (FormBuilder.php:1117, :1043). An unmatched
      // '#default_tab' is silently ignored (vertical-tabs.js:104, 111-119).
      // Tab order (owner, 2026-12-14): Global, Heading, Special, Material
      // Symbols, Font Awesome, Custom Import.
      '#default_tab' => 'edit-global-fonts',
    ];

    // Font Awesome Tab.
    $form['apex_settings']['libraries_fonts']['font_awesome'] = [
      '#type' => 'details',
      '#title' => $this->t('Font Awesome'),
      '#group' => 'libraries_fonts_tabs',
      '#weight' => 0,
      '#id' => 'edit-font-awesome',
    ];

    $form['apex_settings']['libraries_fonts']['font_awesome']['font__awesome'] = [
      '#type' => 'select',
      // Core would derive the tab's own id, and the label would miss.
      '#id' => 'edit-font-awesome-set',
      '#title' => $this->t('Font Awesome'),
      '#description' => $this->t("Font Awesome's icon set. Use it by adding its classes to your markup, for example @example.", [
        '@example' => '<i class="fa-solid fa-house"></i>',
      ]),
      '#default_value' => $get('font__awesome') ?? 'none',
      '#options' => $this->optionsProvider->getFontAwesomeOptions(),
      '#attributes' => ['data-module' => 'apex_font'],
    ];

    $form['apex_settings']['libraries_fonts']['font_awesome']['font__awesome_local_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Load Font Awesome locally'),
      '#description' => $this->t('When enabled, Font Awesome is served from this module instead of the cdnjs CDN, so the visitor contacts no third-party host. Both options ship the same icons.'),
      '#default_value' => $get('font__awesome_local_on') ?? 0,
      '#attributes' => ['data-module' => 'apex_font'],
      '#states' => [
        'visible' => [
          ApexFormLocation::getElementSelector(
            ApexFormLocation::LIBRARIES_FONTS_FONT_AWESOME->getFormElementName('font__awesome'),
            'font__awesome'
          ) => ['!value' => 'none'],
        ],
      ],
    ];

    // Preload, shown only while "Load locally" above is ticked.
    $form['apex_settings']['libraries_fonts']['font_awesome']['font__awesome_preload_on'] = $this->preloadToggle('font__awesome', ApexFormLocation::LIBRARIES_FONTS_FONT_AWESOME, $themeName);

    // Material Symbols Tab.
    $form['apex_settings']['libraries_fonts']['material_symbols'] = [
      '#type' => 'details',
      '#title' => $this->t('Material Symbols'),
      '#group' => 'libraries_fonts_tabs',
      '#weight' => -1,
      '#id' => 'edit-material-symbols',
    ];

    $form['apex_settings']['libraries_fonts']['material_symbols']['font__material_symbols'] = [
      '#type' => 'select',
      '#title' => $this->t('Material Symbols'),
      '#description' => $this->t("Google's icon set, in one of three styles. Use it by putting the icon name inside an element carrying the style's class, for example @example. Pick one style: each is a separate font file, and only the selected one is downloaded.", [
        '@example' => '<span class="material-symbols-outlined">home</span>',
      ]),
      '#default_value' => $get('font__material_symbols') ?? 'none',
      '#options' => $this->optionsProvider->getMaterialSymbolsOptions(),
      '#attributes' => ['data-module' => 'apex_font'],
    ];

    $form['apex_settings']['libraries_fonts']['material_symbols']['font__material_symbols_local_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Load Material Symbols locally'),
      '#description' => $this->t('When enabled, the icon font is served from this module instead of Google Fonts, which is what a GDPR-conscious site wants. Both options render identically.'),
      '#default_value' => $get('font__material_symbols_local_on') ?? 0,
      '#attributes' => ['data-module' => 'apex_font'],
      '#states' => [
        'visible' => [
          ApexFormLocation::getElementSelector(
            ApexFormLocation::LIBRARIES_FONTS_MATERIAL_SYMBOLS->getFormElementName('font__material_symbols'),
            'font__material_symbols'
          ) => ['!value' => 'none'],
        ],
      ],
    ];

    // Preload, shown only while "Load locally" above is ticked.
    $form['apex_settings']['libraries_fonts']['material_symbols']['font__material_symbols_preload_on'] = $this->preloadToggle('font__material_symbols', ApexFormLocation::LIBRARIES_FONTS_MATERIAL_SYMBOLS, $themeName);

    // Global Site Fonts Tab.
    $form['apex_settings']['libraries_fonts']['global_fonts'] = [
      '#type' => 'details',
      '#title' => $this->t('Global Site Fonts'),
      '#group' => 'libraries_fonts_tabs',
      '#weight' => -6,
      '#id' => 'edit-global-fonts',
    ];

    $form['apex_settings']['libraries_fonts']['global_fonts']['font_guide'] = [
      'legend' => $this->buildReadabilityLegend(),
      '#weight' => -10,
    ];

    $form['apex_settings']['libraries_fonts']['global_fonts']['font__global'] = [
      '#type' => 'select',
      '#title' => Markup::create("<span class='status'>Global Site Font:</span> The font will be applied to the whole website (" . count($this->dataProvider->getGlobalFonts()) . " fonts)"),
      '#description' => $this->t("Select a font for the entire site. Each font has a CSS class you can apply to any HTML tag (e.g., 'open-sans')."),
      '#options' => $this->optionsProvider->getGlobalFontOptions(),
      '#default_value' => $get('font__global') ?? '',
      '#attributes' => [
        'data-module' => 'apex_font',
        'data-apex-font-select' => 'global',
      ],
    ];

    $form['apex_settings']['libraries_fonts']['global_fonts']['font__global_info'] = [
      '#type' => 'markup',
      '#markup' => '<div class="apex-font-info" data-apex-font-info="global"></div><div class="apex-font-preview" data-apex-font-preview="global"></div>',
    ];

    // Load global fonts locally checkbox.
    $form['apex_settings']['libraries_fonts']['global_fonts']['font__global_local_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Load Global font locally'),
      '#description' => Markup::create("<p>When enabled, the selected global font will be served from your server instead of Google's CDN for GDPR compliance.</p>"),
      '#default_value' => $get('font__global_local_on') ?? 0,
      '#attributes' => ['data-module' => 'apex_font'],
      '#states' => [
        'visible' => [
          ApexFormLocation::getElementSelector(
            ApexFormLocation::LIBRARIES_FONTS_GLOBAL->getFormElementName('font__global'),
            'font__global'
          ) => ['!value' => ''],
        ],
      ],
    ];

    // Preload, shown only while "Load locally" above is ticked.
    $form['apex_settings']['libraries_fonts']['global_fonts']['font__global_preload_on'] = $this->preloadToggle('font__global', ApexFormLocation::LIBRARIES_FONTS_GLOBAL, $themeName);

    // Heading Fonts Tab.
    $form['apex_settings']['libraries_fonts']['heading_fonts'] = [
      '#type' => 'details',
      '#title' => $this->t('Heading Fonts'),
      '#group' => 'libraries_fonts_tabs',
      '#weight' => -4,
    ];

    $form['apex_settings']['libraries_fonts']['heading_fonts']['font_guide'] = [
      'legend' => $this->buildReadabilityLegend(),
      '#weight' => -10,
    ];

    // The stored value names either a heading font or a global site font
    // (FontDataProviderInterface::SLOT_LISTS). The heading select lists the
    // heading fonts only; a global font is chosen behind its own checkbox, so
    // the two lists never mix.
    $storedHeading = $get('font__heading');
    $storedHeading = is_string($storedHeading) ? $storedHeading : '';
    $headingUsesGlobal = $storedHeading !== ''
      && isset($this->dataProvider->getGlobalFonts()[substr($storedHeading, strlen('apex-'))]);
    $useGlobalSelector = ApexFormLocation::getElementSelector(
      ApexFormLocation::LIBRARIES_FONTS_HEADING->getFormElementName(self::HEADING_USE_GLOBAL),
      self::HEADING_USE_GLOBAL
    );
    $headingSelector = ApexFormLocation::getElementSelector(
      ApexFormLocation::LIBRARIES_FONTS_HEADING->getFormElementName('font__heading'),
      'font__heading'
    );
    $headingGlobalSelector = ApexFormLocation::getElementSelector(
      ApexFormLocation::LIBRARIES_FONTS_HEADING->getFormElementName(self::HEADING_GLOBAL_FONT),
      self::HEADING_GLOBAL_FONT
    );

    $form['apex_settings']['libraries_fonts']['heading_fonts']['font__heading'] = [
      '#type' => 'select',
      '#title' => Markup::create("<span class='status'>Heading Font:</span> The font will be applied to h1, h2 and h3 only (" . count($this->dataProvider->getHeadingFonts()) . " fonts)"),
      '#description' => $this->t('Select a font for headings. Each font has a CSS class you can apply to any heading tag.'),
      '#options' => $this->optionsProvider->getHeadingFontOptions(),
      '#default_value' => $headingUsesGlobal ? '' : $storedHeading,
      '#attributes' => [
        'data-module' => 'apex_font',
        'data-apex-font-select' => 'heading',
      ],
      '#states' => [
        'visible' => [$useGlobalSelector => ['checked' => FALSE]],
      ],
    ];

    $form['apex_settings']['libraries_fonts']['heading_fonts'][self::HEADING_USE_GLOBAL] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use a global site font for headings instead'),
      '#description' => $this->t('For headings in the same font as your text, or in another global site font. A font file already loaded for the text is not loaded again.'),
      '#default_value' => $headingUsesGlobal,
      '#attributes' => [
        'data-module' => 'apex_font',
        'data-apex-font-switch' => 'heading',
      ],
    ];

    $form['apex_settings']['libraries_fonts']['heading_fonts'][self::HEADING_GLOBAL_FONT] = [
      '#type' => 'select',
      '#title' => $this->t('Global site font for headings'),
      '#description' => $this->headingGlobalFontDescription(),
      '#options' => $this->optionsProvider->getGlobalFontOptions(),
      '#default_value' => $headingUsesGlobal ? $storedHeading : '',
      '#attributes' => [
        'data-module' => 'apex_font',
        'data-apex-font-select' => 'heading',
        'data-apex-font-switched' => TRUE,
      ],
      '#states' => [
        'visible' => [$useGlobalSelector => ['checked' => TRUE]],
      ],
    ];

    $form['apex_settings']['libraries_fonts']['heading_fonts']['font__heading_info'] = [
      '#type' => 'markup',
      '#markup' => '<div class="apex-font-info" data-apex-font-info="heading"></div><div class="apex-font-preview" data-apex-font-preview="heading"></div>',
    ];

    // A heading font is chosen in one select or the other, by the checkbox.
    $headingChosen = [
      [
        $useGlobalSelector => ['checked' => FALSE],
        $headingSelector => ['!value' => ''],
      ],
      [
        $useGlobalSelector => ['checked' => TRUE],
        $headingGlobalSelector => ['!value' => ''],
      ],
    ];

    // Load heading fonts locally checkbox.
    $form['apex_settings']['libraries_fonts']['heading_fonts']['font__heading_local_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Load Heading font locally'),
      '#description' => Markup::create("<p>When enabled, the selected heading font will be served from your server instead of Google's CDN for GDPR compliance.</p>"),
      '#default_value' => $get('font__heading_local_on') ?? 0,
      '#attributes' => ['data-module' => 'apex_font'],
      '#states' => [
        'visible' => [$headingChosen[0], 'or', $headingChosen[1]],
      ],
    ];

    // Preload, shown only while "Load locally" above is ticked.
    $form['apex_settings']['libraries_fonts']['heading_fonts']['font__heading_preload_on'] = $this->preloadToggle('font__heading', ApexFormLocation::LIBRARIES_FONTS_HEADING, $themeName, NULL, $headingChosen);

    // Special Fonts Tab.
    $form['apex_settings']['libraries_fonts']['special_fonts'] = [
      '#type' => 'details',
      '#title' => $this->t('Special Fonts'),
      '#group' => 'libraries_fonts_tabs',
      '#weight' => -2,
    ];

    $form['apex_settings']['libraries_fonts']['special_fonts']['font_guide'] = [
      'legend' => $this->buildReadabilityLegend(),
      '#weight' => -10,
    ];

    $form['apex_settings']['libraries_fonts']['special_fonts']['font__special'] = [
      '#type' => 'select',
      '#title' => Markup::create("<span class='status'>Special Font:</span> Not applied to any HTML tags by default - only imported (" . count($this->dataProvider->getSpecialFonts()) . " fonts)"),
      '#description' => Markup::create("<p>Select a special font to import. Each font has a CSS class you can manually apply to any HTML tag (e.g., 'dancing-script').</p>"),
      '#options' => $this->optionsProvider->getSpecialFontOptions(),
      '#default_value' => $get('font__special') ?? '',
      '#attributes' => [
        'data-module' => 'apex_font',
        'data-apex-font-select' => 'special',
      ],
    ];

    $form['apex_settings']['libraries_fonts']['special_fonts']['font__special_info'] = [
      '#type' => 'markup',
      '#markup' => '<div class="apex-font-info" data-apex-font-info="special"></div><div class="apex-font-preview" data-apex-font-preview="special"></div>',
    ];

    // Load special fonts locally checkbox.
    $form['apex_settings']['libraries_fonts']['special_fonts']['font__special_local_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Load Special font locally'),
      '#description' => Markup::create("<p>When enabled, the selected special font will be served from your server instead of Google's CDN for GDPR compliance.</p>"),
      '#default_value' => $get('font__special_local_on') ?? 0,
      '#attributes' => ['data-module' => 'apex_font'],
      '#states' => [
        'visible' => [
          ApexFormLocation::getElementSelector(
            ApexFormLocation::LIBRARIES_FONTS_SPECIAL->getFormElementName('font__special'),
            'font__special'
          ) => ['!value' => ''],
        ],
      ],
    ];

    // Preload, shown only while "Load locally" above is ticked.
    $form['apex_settings']['libraries_fonts']['special_fonts']['font__special_preload_on'] = $this->preloadToggle('font__special', ApexFormLocation::LIBRARIES_FONTS_SPECIAL, $themeName);

    // Custom Import Tab.
    $form['apex_settings']['libraries_fonts']['custom_import'] = [
      '#type' => 'details',
      '#title' => $this->t('Custom Import'),
      '#group' => 'libraries_fonts_tabs',
      '#weight' => 1,
    ];

    $form['apex_settings']['libraries_fonts']['custom_import']['import_description'] = [
      '#type' => 'markup',
      '#markup' => Markup::create("<p>Enter custom Google Fonts URLs to import fonts not listed above. You can import up to 3 fonts.</p>
        <p><strong>How to get the URL:</strong></p>
        <ol>
          <li>Visit <a href='https://fonts.google.com' target='_blank'>fonts.google.com</a></li>
          <li>Select your font and desired weights</li>
          <li>Click 'Get embed code' and copy the CSS URL (starts with https://fonts.googleapis.com/css2...)</li>
        </ol>
        <p><em>After adding fonts, use Custom CSS to apply them (e.g., <code>.my-element { font-family: 'Font Name', sans-serif; }</code>)</em></p>
        <p><em>Note: a custom import URL always loads from Google's CDN -- it is a URL to Google's stylesheet, so there is no local copy to serve instead.</em></p>"),
    ];

    $form['apex_settings']['libraries_fonts']['custom_import']['font__import_url_1'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Import URL 1'),
      '#default_value' => $get('font__import_url_1') ?? '',
      '#maxlength' => 512,
      '#element_validate' => [[self::class, 'validateFontImportUrl']],
      '#attributes' => [
        'data-module' => 'apex_font',
        'placeholder' => 'https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&display=swap',
      ],
    ];

    $form['apex_settings']['libraries_fonts']['custom_import']['font__import_url_2'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Import URL 2'),
      '#default_value' => $get('font__import_url_2') ?? '',
      '#maxlength' => 512,
      '#element_validate' => [[self::class, 'validateFontImportUrl']],
      '#attributes' => [
        'data-module' => 'apex_font',
        'placeholder' => 'https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;700&display=swap',
      ],
    ];

    $form['apex_settings']['libraries_fonts']['custom_import']['font__import_url_3'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Import URL 3'),
      '#default_value' => $get('font__import_url_3') ?? '',
      '#maxlength' => 512,
      '#element_validate' => [[self::class, 'validateFontImportUrl']],
      '#attributes' => [
        'data-module' => 'apex_font',
        'placeholder' => 'https://fonts.googleapis.com/css2?family=Lato:wght@400;700&display=swap',
      ],
    ];
  }

  /**
   * Rejects a custom font import URL FontAttacher would silently drop.
   *
   * Calls the same rule as FontAttacher::isAllowedFontImportUrl(), so the form
   * rejects exactly the URLs the render path would drop.
   *
   * A static Form API callback cannot be injected into, so the service is
   * resolved statically.
   *
   * @param array<string, mixed> $element
   *   The form element being validated.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function validateFontImportUrl(array &$element, FormStateInterface $form_state): void {
    $value = $element['#value'] ?? '';
    if (!is_string($value) || trim($value) === '') {
      return;
    }
    $value = trim($value);

    // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
    $attacher = \Drupal::service(FontAttacherInterface::class);
    if ($attacher->isAllowedFontImportUrl($value)) {
      return;
    }

    $errorElement = $element;
    $form_state->setError(
      $errorElement,
      new TranslatableMarkup(
        '%name must be an https:// stylesheet URL from fonts.googleapis.com or fonts.gstatic.com. %value was not saved.',
        [
          '%name' => $element['#title'] ?? '',
          '%value' => $value,
        ],
      ),
    );
  }

  /**
   * Stores the heading font from the source the editor chose.
   *
   * With the global-font checkbox ticked, the global select's value becomes
   * font__heading; unticked, the heading select's value stays. Both form-only
   * values are then removed, so core's save writes font__heading alone.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public static function headingSourceSubmit(array &$form, FormStateInterface $form_state): void {
    if (!$form_state->hasValue(self::HEADING_USE_GLOBAL)) {
      return;
    }
    if ($form_state->getValue(self::HEADING_USE_GLOBAL)) {
      $form_state->setValue('font__heading', (string) $form_state->getValue(self::HEADING_GLOBAL_FONT));
    }
    $form_state->unsetValue(self::HEADING_USE_GLOBAL);
    $form_state->unsetValue(self::HEADING_GLOBAL_FONT);
  }

  /**
   * Builds the help text of the global site font select for headings.
   *
   * Names the global fonts that ship no 700 weight, read from each font's
   * `weights` list, because a heading set in one of them is drawn in a bold
   * the browser synthesizes. Abel is the one such font today
   * (data/fonts/global/abel.yml: weights [400]).
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The translated description.
   */
  private function headingGlobalFontDescription(): TranslatableMarkup {
    $noBold = [];
    foreach ($this->dataProvider->getGlobalFonts() as $fontId => $fontData) {
      $weights = $fontData['weights'] ?? [];
      if (!is_array($weights) || in_array(700, array_map('intval', $weights), TRUE)) {
        continue;
      }
      $noBold[] = is_string($fontData['label'] ?? NULL) ? $fontData['label'] : (string) $fontId;
    }

    if ($noBold === []) {
      return $this->t('The global site fonts are designed for text. Applied to h1, h2 and h3 only.');
    }

    return $this->formatPlural(
      count($noBold),
      'The global site fonts are designed for text. Applied to h1, h2 and h3 only. @fonts has no bold face, so headings set in it use a synthetic bold drawn by the browser.',
      'The global site fonts are designed for text. Applied to h1, h2 and h3 only. @fonts have no bold face, so headings set in them use a synthetic bold drawn by the browser.',
      ['@fonts' => implode(', ', $noBold)],
    );
  }

  /**
   * Builds font metadata array for JavaScript consumption.
   *
   * Collects font info from all categories into a flat array keyed
   * by the option value ('apex-{fontId}') for instant lookup when
   * the user changes a font select. The global site font select for headings
   * needs no entry of its own: its keys are the global fonts' keys, already
   * here, and font ids do not repeat across data/fonts/ folders.
   *
   * @return array<string, array<string, mixed>>
   *   Font metadata keyed by option value.
   */
  private function buildFontMetadataForJs(): array {
    $metadata = [];
    $categories = [
      FontDataProviderInterface::CATEGORY_GLOBAL,
      FontDataProviderInterface::CATEGORY_HEADING,
      FontDataProviderInterface::CATEGORY_SITE_NAME,
      FontDataProviderInterface::CATEGORY_SPECIAL,
    ];

    foreach ($categories as $category) {
      $info = $this->optionsProvider->getFontInfoByCategory($category);
      foreach ($info as $key => $data) {
        $metadata[$key] = $data;
        $metadata[$key]['category'] = $category;
      }
    }

    return $metadata;
  }

  /**
   * Builds HTML for the font readability guide legend.
   *
   * Explains the optical classification and readability grading system
   * so users understand the information shown in font select labels.
   *
   * @return array<string, mixed>
   *   An inline_template render array for the readability legend.
   */
  private function buildReadabilityLegend(): array {
    return [
      '#type' => 'inline_template',
      '#template' => '<div class="apex-font-guide">
  <p class="apex-font-guide__title"><strong>{{ title }}</strong></p>
  <p>{{ intro }}</p>
  <ul>
{% for grade in grades %}    <li><strong>{{ grade.letter }}</strong> - {{ grade.text }}</li>
{% endfor %}  </ul>
  <p class="apex-font-guide__classes"><em>{{ classes }}</em></p>
</div>',
      '#context' => [
        'title' => $this->t('Font Classification Guide'),
        'intro' => $this->t('Each font in the dropdown shows its %family, %optical, and %grade:', [
          '%family' => 'generic family',
          '%optical' => 'optical class',
          '%grade' => 'readability grade',
        ]),
        'grades' => [
          [
            'letter' => 'A',
            'text' => $this->t('Excellent for body text (long paragraphs, articles)'),
          ],
          [
            'letter' => 'B',
            'text' => $this->t('Good for body text (shorter paragraphs, UI text)'),
          ],
          [
            'letter' => 'C',
            'text' => $this->t('Best for headings and short text only'),
          ],
          [
            'letter' => 'D',
            'text' => $this->t('Decorative - accent use only (logos, badges)'),
          ],
        ],
        'classes' => $this->t('Optical classes: %text (body-optimized), %display (headline-optimized), %ui (interface), %script (handwritten), %mono (monospace), %decorative (artistic).', [
          '%text' => 'text',
          '%display' => 'display',
          '%ui' => 'ui',
          '%script' => 'script',
          '%mono' => 'mono',
          '%decorative' => 'decorative',
        ]),
      ],
    ];
  }

  /**
   * Adds Site Name font selection to Header accordion.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addSiteNameFontToHeader(array &$form, string $themeName): void {
    // Ensure Header accordion exists with typography settings tab.
    if (!isset($form['apex_settings']['header']['typography_settings'])) {
      return;
    }

    // Font classification guide.
    $form['apex_settings']['header']['typography_settings']['font_guide'] = [
      'legend' => $this->buildReadabilityLegend(),
      '#weight' => -21,
    ];

    // Add Site Name font selection above any animation settings.
    $siteNameFont = $this->themeSettingsProvider
      ->getSetting('font__site_name', $themeName) ?? '';
    $form['apex_settings']['header']['typography_settings']['font__site_name'] = [
      '#type' => 'select',
      '#title' => Markup::create("<span class='status'>Site Name Font:</span> Applied to the site branding/logo text (" . count($this->dataProvider->getSiteNameFonts()) . " fonts)"),
      '#description' => Markup::create("<p>Select a decorative font for the site name.</p>"),
      '#options' => $this->optionsProvider->getSiteNameFontOptions(),
      '#default_value' => $siteNameFont,
      '#attributes' => [
        'data-module' => 'apex_font',
        'data-apex-font-select' => 'site-name',
      ],
      '#weight' => -20,
    ];

    $form['apex_settings']['header']['typography_settings']['font__site_name_info'] = [
      '#type' => 'markup',
      '#markup' => '<div class="apex-font-info" data-apex-font-info="site-name"></div><div class="apex-font-preview" data-apex-font-preview="site-name"></div>',
      '#weight' => -19,
    ];

    // Load site name font locally checkbox.
    $form['apex_settings']['header']['typography_settings']['font__site_name_local_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Load Site Name font locally'),
      '#description' => Markup::create("<p>When enabled, the selected site name font will be served from your server instead of Google's CDN for GDPR compliance.</p>"),
      '#default_value' => $this->themeSettingsProvider
        ->getSetting('font__site_name_local_on', $themeName) ?? 0,
      '#attributes' => ['data-module' => 'apex_font'],
      '#states' => [
        'visible' => [
          ApexFormLocation::getElementSelector(
            ApexFormLocation::HEADER_TYPOGRAPHY->getFormElementName('font__site_name'),
            'font__site_name'
          ) => ['!value' => ''],
        ],
      ],
      '#weight' => -18,
    ];

    // Preload, shown only while "Load locally" above is ticked.
    $form['apex_settings']['header']['typography_settings']['font__site_name_preload_on'] = $this->preloadToggle('font__site_name', ApexFormLocation::HEADER_TYPOGRAPHY, $themeName, -18);
  }

  /**
   * Adds Title font selection to Title accordion.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addPageTitleFontToTitle(array &$form, string $themeName): void {
    // Ensure Title accordion exists with typography settings tab.
    if (!isset($form['apex_settings']['title']['typography_settings'])) {
      return;
    }

    // Font classification guide.
    $form['apex_settings']['title']['typography_settings']['font_guide'] = [
      'legend' => $this->buildReadabilityLegend(),
      '#weight' => -21,
    ];

    // Add Title font selection at top of typography settings.
    $titleFont = $this->themeSettingsProvider
      ->getSetting('font__title', $themeName) ?? '';
    $form['apex_settings']['title']['typography_settings']['font__title'] = [
      '#type' => 'select',
      '#title' => Markup::create("<span class='status'>Title Font:</span> Applied to the main page title (h1) (" . count($this->dataProvider->getSiteNameFonts()) . " fonts)"),
      '#description' => Markup::create("<p>Select a decorative font for page titles.</p>"),
      '#options' => $this->optionsProvider->getPageTitleFontOptions(),
      '#default_value' => $titleFont,
      '#attributes' => [
        'data-module' => 'apex_font',
        'data-apex-font-select' => 'title',
      ],
      '#weight' => -20,
    ];

    $form['apex_settings']['title']['typography_settings']['font__title_info'] = [
      '#type' => 'markup',
      '#markup' => '<div class="apex-font-info" data-apex-font-info="title"></div><div class="apex-font-preview" data-apex-font-preview="title"></div>',
      '#weight' => -19,
    ];

    // Load page title font locally checkbox.
    $form['apex_settings']['title']['typography_settings']['font__title_local_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Load Title font locally'),
      '#description' => Markup::create("<p>When enabled, the selected page title font will be served from your server instead of Google's CDN for GDPR compliance.</p>"),
      '#default_value' => $this->themeSettingsProvider
        ->getSetting('font__title_local_on', $themeName) ?? 0,
      '#attributes' => ['data-module' => 'apex_font'],
      '#states' => [
        'visible' => [
          ApexFormLocation::getElementSelector(
            ApexFormLocation::TITLE_TYPOGRAPHY->getFormElementName('font__title'),
            'font__title'
          ) => ['!value' => ''],
        ],
      ],
      '#weight' => -18,
    ];

    // Preload, shown only while "Load locally" above is ticked.
    $form['apex_settings']['title']['typography_settings']['font__title_preload_on'] = $this->preloadToggle('font__title', ApexFormLocation::TITLE_TYPOGRAPHY, $themeName, -18);
  }

}
