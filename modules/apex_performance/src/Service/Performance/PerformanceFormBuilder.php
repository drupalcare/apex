<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_performance\PerformanceDefaults;
use Drupal\Component\Utility\Html;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Builds all vertical tabs and fields for the Performance accordion.
 *
 * Populates five tabs: Rendering, Navigation, Resource Loading,
 * Font Performance and Media. Each feature has an
 * independent toggle checkbox with conditional sub-settings.
 *
 * The Vimeo descriptions in buildMediaTab() say Vimeo shows a styled
 * placeholder because apex-performance-embed-facade.js passes no Vimeo
 * thumbnail URL (see its docblock); PerformanceFormBuilderTest pins the text.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PerformanceFormBuilder implements PerformanceFormBuilderInterface {

  use StringTranslationTrait;

  /**
   * Constructs the PerformanceFormBuilder.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildTabs(array &$element, string $themeName): void {
    // Vertical tabs container. The default tab is derived from the same enum
    // case the pane itself is keyed from, so the two cannot disagree.
    $element['performance_tabs'] = [
      '#type' => 'vertical_tabs',
      '#default_tab' => self::tabElementId(ApexFormLocation::PERFORMANCE_RENDERING),
    ];

    // Each key is the enum case's last path segment
    // (ApexFormLocation::getTab()), the canonical owner of these names.
    $element[self::tabKey(ApexFormLocation::PERFORMANCE_RENDERING)] = [
      '#type' => 'details',
      '#title' => $this->t('Rendering'),
      '#group' => 'performance_tabs',
      '#weight' => -12,
    ];
    $element[self::tabKey(ApexFormLocation::PERFORMANCE_NAVIGATION)] = [
      '#type' => 'details',
      '#title' => $this->t('Navigation'),
      '#group' => 'performance_tabs',
      '#weight' => -10,
    ];
    $element[self::tabKey(ApexFormLocation::PERFORMANCE_RESOURCES)] = [
      '#type' => 'details',
      '#title' => $this->t('Resource Loading'),
      '#group' => 'performance_tabs',
      '#weight' => -8,
    ];
    $element[self::tabKey(ApexFormLocation::PERFORMANCE_FONTS)] = [
      '#type' => 'details',
      '#title' => $this->t('Font Performance'),
      '#group' => 'performance_tabs',
      '#weight' => -6,
    ];
    $element[self::tabKey(ApexFormLocation::PERFORMANCE_MEDIA)] = [
      '#type' => 'details',
      '#title' => $this->t('Media'),
      '#group' => 'performance_tabs',
      '#weight' => -4,
    ];

    $this->buildRenderingTab($element, $themeName);
    $this->buildNavigationTab($element, $themeName);
    $this->buildResourceLoadingTab($element, $themeName);
    $this->buildFontPerformanceTab($element, $themeName);
    $this->buildMediaTab($element, $themeName);
  }

  /**
   * Returns the form array key for a Performance tab.
   *
   * The enum case owns the name; this reads the last path segment off it.
   *
   * @param \Drupal\apex\Form\ApexFormLocation $location
   *   The tab's location case.
   *
   * @return string
   *   The array key the tab's details element is stored under.
   */
  private static function tabKey(ApexFormLocation $location): string {
    return (string) $location->getTab();
  }

  /**
   * Returns the rendered HTML id of a Performance tab's details element.
   *
   * The accordion is not '#tree'd, so core builds the id from the key alone:
   * '#default_tab' must be 'edit-<tab-key>'. An id matching no element is
   * silently ignored (core/misc/vertical-tabs.js:104-119).
   *
   * @param \Drupal\apex\Form\ApexFormLocation $location
   *   The tab's location case.
   *
   * @return string
   *   The HTML id core assigns to that tab's details element.
   */
  private static function tabElementId(ApexFormLocation $location): string {
    return Html::getId('edit-' . self::tabKey($location));
  }

  /**
   * Reports prefetch's state inside the Loading & Transitions accordion.
   *
   * A status line, not a second control: prefetch is owned in
   * Performance > Navigation, but it removes the wait the preloader overlay
   * exists to cover, so the other accordion reports its state
   * (APEX-FEATURE-REGISTER.md § 3.1). It reads live config and never restates
   * a default.
   *
   * @param array<string, mixed> $pane
   *   The 'What happens on click' pane, by reference.
   * @param string $themeName
   *   The theme machine name.
   */
  public function buildOnClickStatus(array &$pane, string $themeName): void {
    $on = $this->getBool('performance__speculation_rules_on', $themeName);

    $summary = $on
      ? $this->t('Prefetch is ON (@mode, @eagerness). The next page is fetched before the click, so there is usually little or no wait left for an overlay to cover.', [
        '@mode' => $this->getString('performance__speculation_rules_mode', $themeName, PerformanceDefaults::SPECULATION_MODE),
        '@eagerness' => $this->getString('performance__speculation_rules_eagerness', $themeName, PerformanceDefaults::SPECULATION_EAGERNESS),
      ])
      : $this->t('Prefetch is OFF. Each page is fetched only once the link is clicked, so there is a real wait for the options below to cover.');

    $pane['prefetch_status'] = [
      '#type' => 'container',
      '#weight' => -100,
      '#attributes' => ['class' => ['messages', 'messages--status']],
      'summary' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $summary,
      ],
      'pointer' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Change it under Performance > Navigation.'),
      ],
    ];
  }

  /**
   * Builds the Rendering tab fields.
   *
   * Contains: content-visibility toggle, sizes="auto" toggle.
   *
   * @param array<string, mixed> &$element
   *   The Performance accordion element.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildRenderingTab(array &$element, string $themeName): void {
    $tab = self::tabKey(ApexFormLocation::PERFORMANCE_RENDERING);
    // Content Visibility fieldset.
    $element[$tab]['content_visibility_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Content Visibility'),
      '#description' => $this->t('Apply %property to off-screen regions so the browser skips rendering until they enter the viewport. Reduces initial paint time on long pages.', ['%property' => 'content-visibility: auto']),
      '#attributes' => ['class' => ['apex-admin-fieldset--bordered']],
      '#weight' => 0,
    ];
    $element[$tab]['content_visibility_fieldset']['performance__content_visibility_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable content visibility optimization'),
      '#default_value' => $this->getBool('performance__content_visibility_on', $themeName),
    ];

    // Sizes auto fieldset.
    $element[$tab]['sizes_auto_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Image Sizes Auto'),
      '#description' => $this->t('Add %sizes_auto to lazy-loaded images that lack a %sizes attribute, letting the browser compute the correct size. Only applies to images with %lazy.', [
        '%sizes_auto' => 'sizes="auto"',
        '%sizes' => 'sizes',
        '%lazy' => 'loading="lazy"',
      ]),
      '#attributes' => ['class' => ['apex-admin-fieldset--bordered']],
      '#weight' => 2,
    ];
    $element[$tab]['sizes_auto_fieldset']['performance__sizes_auto_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable sizes="auto" for lazy-loaded images'),
      '#default_value' => $this->getBool('performance__sizes_auto_on', $themeName),
    ];
  }

  /**
   * Builds the Navigation tab fields.
   *
   * Contains: speculation rules toggle + settings.
   *
   * @param array<string, mixed> &$element
   *   The Performance accordion element.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildNavigationTab(array &$element, string $themeName): void {
    $tab = self::tabKey(ApexFormLocation::PERFORMANCE_NAVIGATION);
    $loc = ApexFormLocation::PERFORMANCE_NAVIGATION;

    // Speculation rules fieldset.
    $element[$tab]['speculation_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Speculation Rules'),
      '#description' => $this->t('Inject a %element block to prefetch or prerender same-origin navigations. Browsers without support silently ignore it.', ['%element' => '<script type="speculationrules">']),
      '#attributes' => ['class' => ['apex-admin-fieldset--bordered']],
      '#weight' => 0,
    ];
    // The reciprocal half of buildOnClickStatus().
    $element[$tab]['speculation_fieldset']['loading_pointer'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#weight' => -10,
      '#attributes' => ['class' => ['description']],
      '#value' => $this->t('Prefetch removes the wait that the preloader overlay and view transitions exist to cover. Those are under Loading &amp; Transitions.'),
    ];

    $element[$tab]['speculation_fieldset']['performance__speculation_rules_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('performance__speculation_rules_on'),
      '#title' => $this->t('Enable speculation rules'),
      '#description' => $this->t('Lets the browser fetch a linked page before the visitor clicks it, so the next page can appear almost instantly. It costs bandwidth on pages the visitor never opens, and it can make the preloader overlay redundant by removing the wait it exists to cover.'),
      '#default_value' => $this->getBool('performance__speculation_rules_on', $themeName),
    ];
    $element[$tab]['speculation_fieldset']['speculation_settings'] = [
      '#type' => 'container',
      '#states' => [
        'visible' => [
          $loc->getCheckboxSelector('performance__speculation_rules_on') => ['checked' => TRUE],
        ],
      ],
    ];

    // Mode + eagerness — same row.
    $element[$tab]['speculation_fieldset']['speculation_settings']['mode_eagerness_row'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $element[$tab]['speculation_fieldset']['speculation_settings']['mode_eagerness_row']['performance__speculation_rules_mode'] = [
      '#type' => 'select',
      '#title' => $this->t('Mode'),
      '#options' => [
        'prefetch' => $this->t('Prefetch (fetch resources only)'),
        'prerender' => $this->t('Prerender (full page render)'),
      ],
      '#default_value' => $this->getString('performance__speculation_rules_mode', $themeName, PerformanceDefaults::SPECULATION_MODE),
      '#description' => $this->t('Prefetch downloads resources; prerender fully renders the page in background (uses more bandwidth).'),
    ];
    $element[$tab]['speculation_fieldset']['speculation_settings']['mode_eagerness_row']['performance__speculation_rules_eagerness'] = [
      '#type' => 'select',
      '#title' => $this->t('Eagerness'),
      '#options' => [
        'conservative' => $this->t('Conservative (on click/tap only)'),
        'moderate' => $this->t('Moderate (on hover)'),
        'eager' => $this->t('Eager (immediately on link discovery)'),
      ],
      '#default_value' => $this->getString('performance__speculation_rules_eagerness', $themeName, PerformanceDefaults::SPECULATION_EAGERNESS),
      '#description' => $this->t('Controls when the browser starts prefetching/prerendering. Moderate (on hover) is recommended for most sites.'),
    ];

    $element[$tab]['speculation_fieldset']['speculation_settings']['performance__speculation_rules_exclude'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Exclude URL patterns'),
      '#description' => $this->t('One pattern per line. Use * for wildcards. Admin, logout, and AJAX paths are excluded automatically. Example: /cart/*, /checkout/*'),
      '#default_value' => $this->getString('performance__speculation_rules_exclude', $themeName, ''),
      '#rows' => 3,
    ];
  }

  /**
   * Builds the Resource Loading tab fields.
   *
   * Contains: resource hints toggle + origins, LCP preload information.
   *
   * @param array<string, mixed> &$element
   *   The Performance accordion element.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildResourceLoadingTab(array &$element, string $themeName): void {
    $tab = self::tabKey(ApexFormLocation::PERFORMANCE_RESOURCES);
    $loc = ApexFormLocation::PERFORMANCE_RESOURCES;

    // Resource hints fieldset.
    $element[$tab]['hints_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Resource Hints'),
      '#description' => $this->t('Add %preconnect and %dns_prefetch tags for third-party origins. Origins already handled by APEX Font module are automatically excluded.', [
        '%preconnect' => '<link rel="preconnect">',
        '%dns_prefetch' => '<link rel="dns-prefetch">',
      ]),
      '#attributes' => ['class' => ['apex-admin-fieldset--bordered']],
      '#weight' => 0,
    ];
    $element[$tab]['hints_fieldset']['performance__resource_hints_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('performance__resource_hints_on'),
      '#title' => $this->t('Enable custom resource hints'),
      '#default_value' => $this->getBool('performance__resource_hints_on', $themeName),
    ];
    $element[$tab]['hints_fieldset']['hints_settings'] = [
      '#type' => 'container',
      '#states' => [
        'visible' => [
          $loc->getCheckboxSelector('performance__resource_hints_on') => ['checked' => TRUE],
        ],
      ],
    ];
    $element[$tab]['hints_fieldset']['hints_settings']['performance__resource_hints_origins'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Origins'),
      '#description' => $this->t('One origin per line (e.g. https://cdn.example.com). Both preconnect and dns-prefetch are generated for each.'),
      '#default_value' => $this->getString('performance__resource_hints_origins', $themeName, ''),
      '#rows' => 3,
    ];

    // LCP preload informational fieldset.
    $element[$tab]['lcp_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('LCP Image Preload'),
      '#attributes' => ['class' => ['apex-admin-fieldset--bordered']],
      '#weight' => 2,
    ];
    $element[$tab]['lcp_fieldset']['info'] = [
      '#type' => 'inline_template',
      '#template' => '<p>{{ intro }}</p>
<p>{{ behavior }}</p>
<p>{{ responsive }}</p>
<p>{{ scope }}</p>',
      '#context' => [
        'intro' => $this->t('This feature adds an %checkbox checkbox to each image style at %path.', [
          '%checkbox' => 'Enable LCP preload',
          '%path' => 'Administration > Configuration > Media > Image styles > Edit',
        ]),
        'behavior' => $this->t('When checked, the first image on the page that uses that style receives a %preload in the page head, plus %priority and %eager on the image element. This works for single images, responsive images with srcset, and slideshows.', [
          '%preload' => '<link rel="preload" as="image">',
          '%priority' => 'fetchpriority="high"',
          '%eager' => 'loading="eager"',
        ]),
        'responsive' => $this->t('For responsive images, enabling the checkbox on %any of the associated breakpoint styles or the fallback style triggers the preload. The preload includes %srcset and %sizes so the browser selects the correct variant.', [
          '%any' => 'any',
          '%srcset' => 'imagesrcset',
          '%sizes' => 'imagesizes',
        ]),
        'scope' => $this->t('Only the first matching image per page is affected.'),
      ],
    ];
  }

  /**
   * Builds the Font Performance tab fields.
   *
   * Contains: font metric overrides toggle. Metrics are read automatically
   * from per-font YAML definitions (Capsize-extracted values).
   *
   * @param array<string, mixed> &$element
   *   The Performance accordion element.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildFontPerformanceTab(array &$element, string $themeName): void {
    $tab = self::tabKey(ApexFormLocation::PERFORMANCE_FONTS);
    $element[$tab]['metrics_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Font Metric Overrides'),
      '#description' => $this->t('Reduces Cumulative Layout Shift (CLS) by making the system fallback font match the dimensions of the selected web font. For each font category (global, heading, site name, title), a %at_rule declaration is generated with %size_adjust, %ascent, and %descent values computed from Capsize metrics stored in the font definition files.', [
        '%at_rule' => '@font-face',
        '%size_adjust' => 'size-adjust',
        '%ascent' => 'ascent-override',
        '%descent' => 'descent-override',
      ]),
      '#attributes' => ['class' => ['apex-admin-fieldset--bordered']],
      '#weight' => 0,
    ];
    $element[$tab]['metrics_fieldset']['performance__font_metric_overrides_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('performance__font_metric_overrides_on'),
      '#title' => $this->t('Enable font metric overrides'),
      '#description' => $this->t('When enabled, each selected font category (global, heading, site name, title) gets a precise %at_rule fallback declaration injected in the page head. The system fallback font (Arial for sans-serif, Times New Roman for serif) is resized to closely match the web font, minimizing layout shift while the web font loads.', ['%at_rule' => '@font-face']),
      '#default_value' => $this->getBool('performance__font_metric_overrides_on', $themeName),
    ];
  }

  /**
   * Builds the Media tab fields.
   *
   * Contains: embed facades toggle + YouTube/Vimeo/custom toggles.
   *
   * @param array<string, mixed> &$element
   *   The Performance accordion element.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildMediaTab(array &$element, string $themeName): void {
    $tab = self::tabKey(ApexFormLocation::PERFORMANCE_MEDIA);
    $loc = ApexFormLocation::PERFORMANCE_MEDIA;

    $element[$tab]['facades_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Embed Facades'),
      '#description' => $this->t('Each embedded YouTube or Vimeo iframe loads 600KB-1.5MB of scripts, tracking, and player assets on page load, even if the visitor never clicks play. Embed facades replace these heavy iframes with a lightweight placeholder (thumbnail image + SVG play button) that loads the actual player only when clicked. This eliminates third-party JavaScript from initial page load, reducing network requests by 20-40 per embed and significantly improving Largest Contentful Paint (LCP), Time to Interactive (TTI), and Lighthouse Performance scores.'),
      '#attributes' => ['class' => ['apex-admin-fieldset--bordered']],
      '#weight' => 0,
    ];
    $element[$tab]['facades_fieldset']['performance__embed_facades_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('performance__embed_facades_on'),
      '#title' => $this->t('Enable embed facades'),
      '#default_value' => $this->getBool('performance__embed_facades_on', $themeName),
    ];
    $element[$tab]['facades_fieldset']['facades_settings'] = [
      '#type' => 'container',
      '#states' => [
        'visible' => [
          $loc->getCheckboxSelector('performance__embed_facades_on') => ['checked' => TRUE],
        ],
      ],
    ];
    $element[$tab]['facades_fieldset']['facades_settings']['performance__embed_facades_youtube_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('YouTube embeds'),
      '#description' => $this->t('Replace YouTube iframes with a thumbnail + play button facade.'),
      '#default_value' => $this->getBool('performance__embed_facades_youtube_on', $themeName),
    ];
    $element[$tab]['facades_fieldset']['facades_settings']['performance__embed_facades_vimeo_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Vimeo embeds'),
      '#description' => $this->t('Replace Vimeo iframes with a styled placeholder and play button facade. Vimeo has no thumbnail image URL that can be read without an extra request, so a styled placeholder is shown instead of a real preview frame.'),
      '#default_value' => $this->getBool('performance__embed_facades_vimeo_on', $themeName),
    ];
    $element[$tab]['facades_fieldset']['facades_settings']['performance__embed_facades_custom_selector'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Custom embed selector'),
      '#description' => $this->t('CSS selector for additional iframes to facade (e.g. iframe[src*="slideshare.net"]). Leave empty to skip.'),
      '#default_value' => $this->getString('performance__embed_facades_custom_selector', $themeName, ''),
    ];
    // Facade display + play button style — same row.
    $element[$tab]['facades_fieldset']['facades_settings']['display_style_row'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $element[$tab]['facades_fieldset']['facades_settings']['display_style_row']['performance__embed_facades_display'] = [
      '#type' => 'select',
      '#title' => $this->t('Facade display'),
      '#description' => $this->t('Controls what the facade shows before the visitor clicks play. Thumbnail shows the real preview frame for YouTube; Vimeo has no such URL, so it always shows a styled placeholder instead. Site logo uses your site logo from Appearance settings. Play button is always shown in all modes.'),
      '#options' => [
        'thumbnail' => $this->t('Thumbnail + Play Button'),
        'thumbnail_logo' => $this->t('Thumbnail + Site Logo + Play Button'),
        'logo' => $this->t('Site Logo + Play Button'),
        'play' => $this->t('Play Button'),
      ],
      '#default_value' => $this->getString('performance__embed_facades_display', $themeName, PerformanceDefaults::EMBED_FACADES_DISPLAY),
    ];
    $element[$tab]['facades_fieldset']['facades_settings']['display_style_row']['performance__embed_facades_play_style'] = [
      '#type' => 'select',
      '#title' => $this->t('Play button style'),
      '#description' => $this->t('Provider-branded uses the official YouTube (red) and Vimeo (blue) play button icons. Minimal uses a neutral play button for all providers.'),
      '#options' => [
        'provider' => $this->t('Provider-branded (YouTube red, Vimeo blue)'),
        'minimal' => $this->t('Minimal (neutral for all providers)'),
      ],
      '#default_value' => $this->getString('performance__embed_facades_play_style', $themeName, PerformanceDefaults::EMBED_FACADES_PLAY_STYLE),
    ];
  }

  /**
   * Reads a boolean theme setting.
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   The setting value cast to boolean.
   */
  private function getBool(string $key, string $themeName): bool {
    return (bool) $this->themeSettingsProvider->getSetting($key, $themeName);
  }

  /**
   * Reads a string theme setting with fallback.
   *
   * @param string $key
   *   The setting key.
   * @param string $themeName
   *   The theme machine name.
   * @param string $default
   *   Default value.
   *
   * @return string
   *   The setting value or default.
   */
  private function getString(string $key, string $themeName, string $default): string {
    $value = $this->themeSettingsProvider->getSetting($key, $themeName);
    if ($value === NULL || $value === '' || is_array($value)) {
      return $default;
    }
    return (string) $value;
  }

}
