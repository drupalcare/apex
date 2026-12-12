<?php

declare(strict_types=1);

namespace Drupal\apex_a11y\EventSubscriber;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_a11y\ApexA11yDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_a11y theme settings form integration.
 *
 * Adds accessibility features including:
 * - ARIA landmarks with customizable labels (role="region")
 * - ARIA label customization for semantic regions (banner, navigation, etc.)
 * - Skip links for keyboard navigation.
 *
 * Priority 40 ensures a11y settings are added after display settings.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps this module's defaults out of THEME.settings on save.
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   The merged schema's defaults: the dropper's map, with no new copy.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly SchemaDefaultsResolverInterface $schemaDefaults,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 40],
    ];
  }

  /**
   * Adds accessibility settings to theme settings form.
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

    $this->addContainerAriaLandmarks($form, $themeName);
    $this->addStandaloneAriaLandmarks($form, $themeName);
    $this->addSemanticAriaLabels($form, $themeName);
    $this->addSkipLinkConfig($form, $themeName);
    $this->addBrokenImagePlaceholderConfig($form, $themeName);
    $this->addTargetSizeConfig($form, $themeName);

    // Both unshifted so they run before core's theme-settings save writes
    // the form values into THEME.settings. The drop is unshifted first so it
    // runs second, and drops the defaults the reset just wrote (the
    // apex_table order).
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
    $prefix = SettingsKeyPrefix::forModule('apex_a11y');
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
   * Restores the default behind every label toggle that is switched off.
   *
   * '#states' visibility is client-side only, so a hidden field still posts
   * and its value would outlive an unchecked toggle and reappear when the box
   * is re-ticked.
   *
   * A toggle is skipped when its key is absent from the submitted values, so
   * a form built without a region's Accessibility tab cannot have its stored
   * label rewritten.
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
    foreach (ApexA11yDefaults::gatedSettings() as $toggle => $gated) {
      if (!$form_state->hasValue($toggle) || $form_state->getValue($toggle)) {
        continue;
      }

      foreach ($gated as $setting => $default) {
        // Scalar gate required on every keyed traversal; the keys come from a
        // constant map, so it never fires.
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($setting)) {
          continue;
        }
        $form_state->setValue($setting, $default);
      }
    }
  }

  /**
   * Adds the WCAG AAA opt-in to Global > Accessibility tab.
   *
   * `a11y__aaa_on` (default FALSE). When enabled,
   * ApexA11yHooks::pageAttachments attaches `apex_a11y/aaa`: WCAG 2.5.5
   * 44x44 target sizes plus a thicker 3px focus ring. When unchecked there
   * is zero CSS cost; touch devices and `prefers-contrast: more` users still
   * get the enhancements via `apex-has-touch` and `apex-contrast--more`.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addTargetSizeConfig(array &$form, string $themeName): void {
    $location = ApexFormLocation::GLOBAL_ACCESSIBILITY;
    if (!$location->exists($form)) {
      return;
    }
    $tab = &$location->getElement($form);
    if ($tab === NULL) {
      return;
    }

    // A container, not '#type' => 'item': core's Item element sets
    // '#input' => TRUE (Element/Item.php:25-27), so this copy would land in
    // form state and be written into THEME.settings as a key with no schema.
    $tab['a11y_aaa_intro'] = [
      '#type' => 'container',
      'content' => [
        '#type' => 'inline_template',
        '#template' => '<p><strong>{{ aa_heading }}</strong> {{ aa_body }}</p>
<p><strong>{{ aaa_heading }}</strong> {{ aaa_body }}</p>
<p>{{ defaults }}</p>
<ul>
  <li>{{ touch }}</li>
  <li>{{ contrast }}</li>
</ul>
<p>{{ force }}</p>',
        '#context' => [
          'aa_heading' => $this->t('WCAG 2.5.8 Target Size (Minimum) — Level AA.'),
          'aa_body' => $this->t('Every interactive element must be at least 24×24 CSS pixels. This is the legal baseline in most accessibility laws (ADA, EAA, EN 301 549).'),
          'aaa_heading' => $this->t('WCAG 2.5.5 Target Size (Enhanced) — Level AAA.'),
          'aaa_body' => $this->t('Same elements at a 44 CSS pixel minimum: height on menu and form elements, height and width on share and social icons. Not legally required but widely recommended — matches iOS / Material Design / web-standard touch-target sizes.'),
          'defaults' => $this->t('APEX defaults to AA on desktop and automatically upgrades specific signals without any admin action:'),
          'touch' => $this->t('Touch-capable devices (%class body class) get 44px-tall targets on menu and form elements, and 44×44 targets on share and social icons.', ['%class' => 'apex-has-touch']),
          'contrast' => $this->t('Users whose OS is set to %preference (%class body class) get a 3px focus ring instead of 2px.', [
            '%preference' => 'prefers-contrast: more',
            '%class' => 'apex-contrast--more',
          ]),
          'force' => $this->t('Turn the option below on to force these enhancements on every visitor regardless of device or OS preference.'),
        ],
      ],
    ];

    $tab['a11y__aaa_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable larger touch targets (WCAG 2.5.5) and a thicker focus ring on every device'),
      '#description' => [
        '#type' => 'inline_template',
        '#template' => '<p>{{ summary }}</p>
<p><strong>{{ contents_heading }}</strong></p>
<ul>
  <li><strong>{{ target_heading }}</strong> {{ target_body }}</li>
  <li><strong>{{ ring_heading }}</strong> {{ ring_body }}</li>
</ul>',
        '#context' => [
          'summary' => $this->t('When enabled, APEX attaches a dedicated stylesheet (%library) that applies the full AAA bundle to every visitor regardless of input type or OS preference. When disabled (default), the stylesheet is not attached — zero CSS cost.', ['%library' => 'apex_a11y/aaa']),
          'contents_heading' => $this->t('Bundle contents:'),
          'target_heading' => $this->t('44px minimum target size'),
          'target_body' => $this->t('in height on menu links (apex_menu) and form inputs / selects / textareas / buttons / file uploads (apex_form); in height and width on share bar platform links and utility buttons (apex_share) and social icon links (apex_social).'),
          'ring_heading' => $this->t('3px focus ring'),
          'ring_body' => $this->t('on every APEX interactive element (via %variable; ~40 %selector consumers pick it up automatically).', [
            '%variable' => '--apex-focus-ring-width',
            '%selector' => ':focus-visible',
          ]),
        ],
      ],
      '#default_value' => (bool) $this->read('a11y__aaa_on', $themeName),
    ];
  }

  /**
   * Adds ARIA landmark settings to container regions.
   *
   * These regions get role="region" when enabled, with customizable labels.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $theme
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addContainerAriaLandmarks(array &$form, string $theme): void {
    // Define container regions and their type-safe locations.
    $containers = [
      'top' => [
        'location' => ApexFormLocation::TOP_CONTAINER_A11Y,
        'setting' => 'a11y__aria_top_on',
        'label_setting' => 'a11y__aria_top_label',
        'label' => $this->t('Top Container'),
        'default_label' => $this->t('Top Section'),
      ],
      'bottom' => [
        'location' => ApexFormLocation::BOTTOM_CONTAINER_A11Y,
        'setting' => 'a11y__aria_bottom_on',
        'label_setting' => 'a11y__aria_bottom_label',
        'label' => $this->t('Bottom Container'),
        'default_label' => $this->t('Bottom Section'),
      ],
      'footer' => [
        'location' => ApexFormLocation::FOOTER_CONTAINER_A11Y,
        'setting' => 'a11y__aria_footer_on',
        'label_setting' => 'a11y__aria_footer_label',
        'label' => $this->t('Footer Container'),
        'default_label' => $this->t('Footer Section'),
      ],
    ];

    foreach ($containers as $config) {
      $location = $config['location'];

      // Check if the location exists using type-safe check.
      if (!$location->exists($form)) {
        continue;
      }

      // Add ARIA landmark checkbox using type-safe location.
      // Explicit #id so #states selector (getCheckboxSelector) finds it when
      // name is tree path.
      $location->addField($form, $config['setting'], [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId($config['setting']),
        '#title' => $this->t('Enable ARIA Landmark for @label', ['@label' => $config['label']]),
        '#default_value' => $this->read($config['setting'], $theme) ?? 0,
        '#description' => $this->t('Adds role="region" and aria-label to the @region for improved accessibility.', ['@region' => $config['label']]),
        '#weight' => 10,
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);

      // Add custom label text field.
      $location->addField($form, $config['label_setting'], [
        '#type' => 'textfield',
        '#title' => $this->t('Custom ARIA Label'),
        '#default_value' => $this->read($config['label_setting'], $theme) ?? '',
        '#description' => $this->t('Leave empty to use default: "@default"', ['@default' => $config['default_label']]),
        '#maxlength' => ApexA11yDefaults::TEXT_MAXLENGTH,
        '#size' => 40,
        '#weight' => 11,
        '#states' => [
          'visible' => [
            $location->getCheckboxSelector($config['setting']) => ['checked' => TRUE],
          ],
        ],
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);
    }
  }

  /**
   * Adds ARIA landmark settings to standalone regions.
   *
   * These regions get role="region" when enabled, with customizable labels.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $theme
   *   The theme machine name.
   */
  private function addStandaloneAriaLandmarks(array &$form, string $theme): void {
    // Define standalone regions and their ARIA settings (in Accessibility tab).
    $regions = [
      'hero' => [
        'tab' => 'accessibility',
        'setting' => 'a11y__aria_hero_on',
        'label_setting' => 'a11y__aria_hero_label',
        'label' => $this->t('Hero Region'),
        'default_label' => $this->t('Hero Section'),
      ],
      'highlight' => [
        'tab' => 'accessibility',
        'setting' => 'a11y__aria_highlight_on',
        'label_setting' => 'a11y__aria_highlight_label',
        'label' => $this->t('Highlight Region'),
        'default_label' => $this->t('Highlight Section'),
      ],
    ];

    foreach ($regions as $region => $config) {
      // Path: apex_settings.{region}.accessibility.
      if (!isset($form['apex_settings'][$region][$config['tab']])) {
        continue;
      }

      $tab = &$form['apex_settings'][$region][$config['tab']];

      // Add ARIA landmark checkbox. Explicit #id so #states finds it for
      // "Custom ARIA Label" visibility.
      $tab[$config['setting']] = [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId($config['setting']),
        '#title' => $this->t('Enable ARIA Landmark for @label', ['@label' => $config['label']]),
        '#default_value' => $this->read($config['setting'], $theme) ?? 0,
        '#description' => $this->t('Adds role="region" and aria-label to the @region for improved accessibility.', ['@region' => $config['label']]),
        '#weight' => 10,
        '#attributes' => ['data-module' => 'apex_a11y'],
      ];

      // Add custom label text field.
      $tab[$config['label_setting']] = [
        '#type' => 'textfield',
        '#title' => $this->t('Custom ARIA Label'),
        '#default_value' => $this->read($config['label_setting'], $theme) ?? '',
        '#description' => $this->t('Leave empty to use default: "@default"', ['@default' => $config['default_label']]),
        '#maxlength' => ApexA11yDefaults::TEXT_MAXLENGTH,
        '#size' => 40,
        '#weight' => 11,
        '#states' => [
          'visible' => [
            ApexFormLocation::getElementSelector(
              'apex_settings[' . $region . '][' . $config['tab'] . '][' . $config['setting'] . ']',
              $config['setting']
            ) => ['checked' => TRUE],
          ],
        ],
        '#attributes' => ['data-module' => 'apex_a11y'],
      ];
    }
  }

  /**
   * Adds ARIA label customization for semantic regions.
   *
   * These regions have proper semantic roles hardcoded (banner, navigation,
   * contentinfo, main, complementary) but allow customizing the aria-label.
   * Uses consistent checkbox + textfield pattern.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $theme
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addSemanticAriaLabels(array &$form, string $theme): void {
    // Header accessibility tab - customize banner aria-label.
    $headerA11y = ApexFormLocation::HEADER_ACCESSIBILITY;
    if ($headerA11y->exists($form)) {
      $headerA11y->addField($form, 'a11y__aria_header_on', [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId('a11y__aria_header_on'),
        '#title' => $this->t('Enable custom ARIA Label for Header'),
        '#default_value' => $this->read('a11y__aria_header_on', $theme) ?? 0,
        '#description' => $this->t('Customize the aria-label for the header (role="banner"). Default: "Site header"'),
        '#weight' => 10,
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);

      $headerA11y->addField($form, 'a11y__aria_header_label', [
        '#type' => 'textfield',
        '#title' => $this->t('Custom ARIA Label'),
        '#default_value' => $this->read('a11y__aria_header_label', $theme) ?? '',
        '#description' => $this->t('Leave empty to use default: "Site header"'),
        '#maxlength' => ApexA11yDefaults::TEXT_MAXLENGTH,
        '#size' => 40,
        '#weight' => 11,
        '#states' => [
          'visible' => [
            $headerA11y->getCheckboxSelector('a11y__aria_header_on') => ['checked' => TRUE],
          ],
        ],
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);
    }

    // Navigation regions - customize navigation aria-labels.
    $navRegions = [
      'nav_primary' => [
        'tab' => 'accessibility',
        'enable_setting' => 'a11y__aria_nav_primary_on',
        'label_setting' => 'a11y__aria_nav_primary_label',
        'label' => 'Primary Navigation',
        'default' => 'Main Navigation',
      ],
      'nav_footer' => [
        'tab' => 'accessibility',
        'enable_setting' => 'a11y__aria_nav_footer_on',
        'label_setting' => 'a11y__aria_nav_footer_label',
        'label' => 'Footer Navigation',
        'default' => 'Footer Navigation',
      ],
      'nav_offcanvas' => [
        'tab' => 'accessibility',
        'enable_setting' => 'a11y__aria_nav_offcanvas_on',
        'label_setting' => 'a11y__aria_nav_offcanvas_label',
        'label' => 'Off-Canvas Navigation',
        'default' => 'Off-Canvas Navigation',
      ],
    ];

    foreach ($navRegions as $region => $config) {
      if (!isset($form['apex_settings'][$region][$config['tab']])) {
        continue;
      }

      $tab = &$form['apex_settings'][$region][$config['tab']];

      $tab[$config['enable_setting']] = [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId($config['enable_setting']),
        '#title' => $this->t('Enable custom ARIA Label for @label', ['@label' => $config['label']]),
        '#default_value' => $this->read($config['enable_setting'], $theme) ?? 0,
        '#description' => $this->t('When enabled, this region gets role="navigation" and the label below. When disabled, the region itself carries no landmark role or label.'),
        '#weight' => 5,
        '#attributes' => ['data-module' => 'apex_a11y'],
      ];

      $tab[$config['label_setting']] = [
        '#type' => 'textfield',
        '#title' => $this->t('Custom ARIA Label'),
        '#default_value' => $this->read($config['label_setting'], $theme) ?? '',
        '#description' => $this->t('The name screen readers announce for this navigation, for example "@example". Left empty, no role or label is added.', ['@example' => $config['default']]),
        '#maxlength' => ApexA11yDefaults::TEXT_MAXLENGTH,
        '#size' => 40,
        '#weight' => 6,
        '#states' => [
          'visible' => [
            ApexFormLocation::getElementSelector(
              'apex_settings[' . $region . '][' . $config['tab'] . '][' . $config['enable_setting'] . ']',
              $config['enable_setting']
            ) => ['checked' => TRUE],
          ],
        ],
        '#attributes' => ['data-module' => 'apex_a11y'],
      ];
    }

    // Copyright region - customize contentinfo aria-label. Lives on the
    // region's own Accessibility tab, like every other region's a11y
    // settings; the tab is built by RegionFormStructureBuilder.
    $copyrightA11y = ApexFormLocation::COPYRIGHT_ACCESSIBILITY;
    if ($copyrightA11y->exists($form)) {
      $copyrightOn = $this->read('a11y__aria_copyright_on', $theme) ?? 0;
      $copyrightLabel = $this->read('a11y__aria_copyright_label', $theme)
        ?? '';

      $copyrightA11y->addField($form, 'a11y__aria_copyright_on', [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId('a11y__aria_copyright_on'),
        '#title' => $this->t('Enable custom ARIA Label for Copyright'),
        '#default_value' => $copyrightOn,
        '#description' => $this->t('Customize the aria-label for the copyright section (role="contentinfo"). Default: "Site information"'),
        '#weight' => 10,
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);

      $copyrightA11y->addField($form, 'a11y__aria_copyright_label', [
        '#type' => 'textfield',
        '#title' => $this->t('Custom ARIA Label'),
        '#default_value' => $copyrightLabel,
        '#description' => $this->t('Leave empty to use default: "Site information"'),
        '#maxlength' => ApexA11yDefaults::TEXT_MAXLENGTH,
        '#size' => 40,
        '#weight' => 11,
        '#states' => [
          'visible' => [
            $copyrightA11y->getCheckboxSelector('a11y__aria_copyright_on') => ['checked' => TRUE],
          ],
        ],
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);
    }

    // Main container - customize main and sidebar aria-labels.
    $mainA11y = ApexFormLocation::MAIN_CONTAINER_A11Y;
    if ($mainA11y->exists($form)) {
      // Main content.
      $mainA11y->addField($form, 'a11y__aria_main_on', [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId('a11y__aria_main_on'),
        '#title' => $this->t('Enable custom ARIA Label for Main Content'),
        '#default_value' => $this->read('a11y__aria_main_on', $theme) ?? 0,
        '#description' => $this->t('Customize the aria-label for the main content area (role="main"). By default, no label is used (role alone is sufficient).'),
        '#weight' => 5,
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);

      $mainA11y->addField($form, 'a11y__aria_main_label', [
        '#type' => 'textfield',
        '#title' => $this->t('Custom ARIA Label'),
        '#default_value' => $this->read('a11y__aria_main_label', $theme) ?? '',
        '#description' => $this->t('Enter a custom label for the main content area.'),
        '#maxlength' => ApexA11yDefaults::TEXT_MAXLENGTH,
        '#size' => 40,
        '#weight' => 6,
        '#states' => [
          'visible' => [
            $mainA11y->getCheckboxSelector('a11y__aria_main_on') => ['checked' => TRUE],
          ],
        ],
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);

      // Sidebar First.
      $mainA11y->addField($form, 'a11y__aria_sidebar_first_on', [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId('a11y__aria_sidebar_first_on'),
        '#title' => $this->t('Enable custom ARIA Label for First Sidebar'),
        '#default_value' => $this->read(
          'a11y__aria_sidebar_first_on',
          $theme,
        ) ?? 0,
        '#description' => $this->t('Customize the aria-label for the first sidebar (role="complementary"). Default: "Sidebar First"'),
        '#weight' => 10,
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);

      $mainA11y->addField($form, 'a11y__aria_sidebar_first_label', [
        '#type' => 'textfield',
        '#title' => $this->t('Custom ARIA Label'),
        '#default_value' => $this->read(
          'a11y__aria_sidebar_first_label',
          $theme,
        ) ?? '',
        '#description' => $this->t('Leave empty to use default: "Sidebar First"'),
        '#maxlength' => ApexA11yDefaults::TEXT_MAXLENGTH,
        '#size' => 40,
        '#weight' => 11,
        '#states' => [
          'visible' => [
            $mainA11y->getCheckboxSelector('a11y__aria_sidebar_first_on') => ['checked' => TRUE],
          ],
        ],
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);

      // Sidebar Second.
      $mainA11y->addField($form, 'a11y__aria_sidebar_second_on', [
        '#type' => 'checkbox',
        '#id' => ApexFormLocation::fieldNameToId('a11y__aria_sidebar_second_on'),
        '#title' => $this->t('Enable custom ARIA Label for Second Sidebar'),
        '#default_value' => $this->read(
          'a11y__aria_sidebar_second_on',
          $theme,
        ) ?? 0,
        '#description' => $this->t('Customize the aria-label for the second sidebar (role="complementary"). Default: "Sidebar Second"'),
        '#weight' => 15,
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);

      $mainA11y->addField($form, 'a11y__aria_sidebar_second_label', [
        '#type' => 'textfield',
        '#title' => $this->t('Custom ARIA Label'),
        '#default_value' => $this->read(
          'a11y__aria_sidebar_second_label',
          $theme,
        ) ?? '',
        '#description' => $this->t('Leave empty to use default: "Sidebar Second"'),
        '#maxlength' => ApexA11yDefaults::TEXT_MAXLENGTH,
        '#size' => 40,
        '#weight' => 16,
        '#states' => [
          'visible' => [
            $mainA11y->getCheckboxSelector('a11y__aria_sidebar_second_on') => ['checked' => TRUE],
          ],
        ],
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);
    }
  }

  /**
   * Adds skip link configuration to various regions.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $theme
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addSkipLinkConfig(array &$form, string $theme): void {
    // Add skip to header content link using type-safe location.
    $headerA11y = ApexFormLocation::HEADER_ACCESSIBILITY;
    if ($headerA11y->exists($form)) {
      $headerA11y->addField($form, 'a11y__skip_header_on', [
        '#type' => 'checkbox',
        '#title' => $this->t('Enable skip to header content link'),
        '#default_value' => $this->read('a11y__skip_header_on', $theme)
          ?? ApexA11yDefaults::SKIP_LINK_DEFAULTS['a11y__skip_header_on'],
        '#description' => $this->t('Adds a "Skip to header" link for keyboard users to quickly navigate to the header section.'),
        '#weight' => 20,
        '#attributes' => ['data-module' => 'apex_a11y'],
      ]);
    }

    // Define remaining skip link settings.
    $skipLinks = [
      'a11y__skip_navigation_on' => [
        'region' => 'nav_primary',
        'tab' => 'accessibility',
        'title' => $this->t('Enable skip to navigation content link'),
        'description' => $this->t('Adds a "Skip to navigation" link for keyboard users to quickly navigate to the main navigation menu.'),
        'weight' => 20,
      ],
      'a11y__skip_main_on' => [
        'region' => 'main_container',
        'tab' => 'accessibility',
        'title' => $this->t('Enable skip to main content link'),
        'description' => $this->t('Adds a "Skip to main content" link at the top of the page for keyboard users. The link becomes visible when focused and allows users to bypass navigation menus.'),
        'weight' => 20,
      ],
      'a11y__skip_footer_on' => [
        'region' => 'nav_footer',
        'tab' => 'accessibility',
        'title' => $this->t('Enable skip to footer content link'),
        'description' => $this->t('Adds a "Skip to footer" link for keyboard users to quickly navigate to the footer section.'),
        'weight' => 20,
      ],
    ];

    foreach ($skipLinks as $setting => $config) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($setting)) {
        continue;
      }
      // Path: apex_settings.{region}.{tab}.
      if (!isset($form['apex_settings'][$config['region']][$config['tab']])) {
        continue;
      }

      $tab = &$form['apex_settings'][$config['region']][$config['tab']];

      // Add skip link checkbox.
      $tab[$setting] = [
        '#type' => 'checkbox',
        '#title' => $config['title'],
        '#default_value' => $this->read($setting, $theme)
          ?? ApexA11yDefaults::SKIP_LINK_DEFAULTS[$setting],
        '#description' => $config['description'],
        '#weight' => $config['weight'],
        '#attributes' => ['data-module' => 'apex_a11y'],
      ];
    }
  }

  /**
   * Adds broken image placeholder configuration.
   *
   * Adds checkbox to the Global Interface Behavior tab to enable
   * accessible placeholders for images that fail to load.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $theme
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addBrokenImagePlaceholderConfig(array &$form, string $theme): void {
    $location = ApexFormLocation::GLOBAL_INTERFACE_BEHAVIOR;
    if (!$location->exists($form)) {
      return;
    }

    $placeholderOn = $this->read(
      'a11y__broken_image_placeholder_on',
      $theme,
    ) ?? 0;
    $placeholderMessage = $this->read(
      'a11y__broken_image_placeholder_message',
      $theme,
    ) ?? '';

    $location->addField($form, 'a11y__broken_image_placeholder_on', [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('a11y__broken_image_placeholder_on'),
      '#title' => $this->t('Enable broken image placeholder'),
      '#description' => $this->t('When an image fails to load, replaces it with an accessible styled placeholder and announces the failure to screen readers. Adapts to region colors, high contrast, and forced colors modes. Hidden in print.'),
      '#default_value' => $placeholderOn,
      '#weight' => 30,
      '#attributes' => ['data-module' => 'apex_a11y'],
    ]);

    $location->addField($form, 'a11y__broken_image_placeholder_message', [
      '#type' => 'textfield',
      '#title' => $this->t('Custom placeholder message'),
      '#default_value' => $placeholderMessage,
      '#description' => $this->t('Leave empty to use default: "Image not available"'),
      '#maxlength' => ApexA11yDefaults::TEXT_MAXLENGTH,
      '#size' => 40,
      '#weight' => 31,
      '#states' => [
        'visible' => [
          $location->getCheckboxSelector('a11y__broken_image_placeholder_on') => ['checked' => TRUE],
        ],
      ],
      '#attributes' => ['data-module' => 'apex_a11y'],
    ]);
  }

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
  private function read(string $key, string $theme): mixed {
    return $this->themeSettingsProvider->getSetting($key, $theme);
  }

}
