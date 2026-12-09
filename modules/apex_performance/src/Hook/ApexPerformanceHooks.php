<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_performance\Service\Performance\FontMetricOverridesBuilderInterface;
use Drupal\apex_performance\Service\Performance\LcpPreloadBuilderInterface;
use Drupal\apex_performance\Service\Performance\PerformanceSettingsReaderInterface;
use Drupal\apex_performance\Service\Performance\ResourceHintsBuilderInterface;
use Drupal\apex_performance\Service\Performance\SpeculationRulesBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\image\ImageStyleInterface;

/**
 * Hook implementations for apex_performance module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered — no service registration needed.
 *
 * Each performance feature is independently gated by its own boolean toggle.
 * Libraries are dynamically built and conditionally attached.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexPerformanceHooks {

  use StringTranslationTrait;

  /**
   * Whether an LCP preload link has been emitted for this request.
   */
  private static bool $lcpPreloadEmitted = FALSE;

  /**
   * Constructs ApexPerformanceHooks.
   *
   * @param \Drupal\apex_performance\Service\Performance\PerformanceSettingsReaderInterface $settings
   *   The performance settings reader.
   * @param \Drupal\apex_performance\Service\Performance\SpeculationRulesBuilderInterface $speculationBuilder
   *   The speculation rules builder.
   * @param \Drupal\apex_performance\Service\Performance\ResourceHintsBuilderInterface $resourceHintsBuilder
   *   The resource hints builder.
   * @param \Drupal\apex_performance\Service\Performance\FontMetricOverridesBuilderInterface $fontMetricBuilder
   *   The font metric overrides builder.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_performance\Service\Performance\LcpPreloadBuilderInterface $lcpPreloadBuilder
   *   The LCP preload builder.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly PerformanceSettingsReaderInterface $settings,
    private readonly SpeculationRulesBuilderInterface $speculationBuilder,
    private readonly ResourceHintsBuilderInterface $resourceHintsBuilder,
    private readonly FontMetricOverridesBuilderInterface $fontMetricBuilder,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly LcpPreloadBuilderInterface $lcpPreloadBuilder,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * Implements hook_library_info_build().
   *
   * Dynamically generates performance library definitions. Each library
   * maps to a specific performance feature and is only attached when its
   * toggle is enabled.
   *
   * @return array<string, array<string, mixed>>
   *   Array of library definitions keyed by library name.
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild(): array {
    return [
      'content-visibility' => [
        'css' => [
          'layout' => [
            'assets/css/apex-performance-content-visibility.css' => [],
          ],
        ],
      ],
      'embed-facade' => [
        'css' => [
          'component' => [
            'assets/css/apex-performance-embed-facade.css' => [],
          ],
        ],
        'js' => [
          'assets/js/apex-performance-embed-facade.js' => [],
        ],
        'dependencies' => ['core/drupal', 'core/drupalSettings', 'core/once'],
      ],
      'sizes-auto' => [
        'js' => [
          'assets/js/apex-performance-sizes-auto.js' => [],
        ],
        'dependencies' => ['core/drupal', 'core/once'],
      ],
    ];
  }

  /**
   * Implements hook_page_attachments_alter().
   *
   * Conditionally attaches performance libraries and injects HTML head
   * elements based on each feature's toggle. Each feature is independently
   * checked — no dependencies between features.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments_alter')]
  public function pageAttachmentsAlter(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // Content visibility: attach CSS library.
    if ($this->settings->isContentVisibilityEnabled()) {
      $attachments['#attached']['library'][] = 'apex_performance/content-visibility';
    }

    // Sizes auto: attach JS library.
    if ($this->settings->isSizesAutoEnabled()) {
      $attachments['#attached']['library'][] = 'apex_performance/sizes-auto';
    }

    // Speculation rules: inject script element in head.
    $speculationJson = $this->speculationBuilder->build();
    if ($speculationJson !== NULL) {
      $attachments['#attached']['html_head'][] = [
        [
          '#type' => 'html_tag',
          '#tag' => 'script',
          '#value' => Markup::create($speculationJson),
          '#attributes' => ['type' => 'speculationrules'],
        ],
        'apex_performance_speculation_rules',
      ];
    }

    // Resource hints: inject preconnect/dns-prefetch link elements.
    $hints = $this->resourceHintsBuilder->buildHints();
    foreach ($hints as $hint) {
      $attachments['#attached']['html_head'][] = $hint;
    }

    // Font metric overrides: inject @font-face CSS in head.
    $fontCss = $this->fontMetricBuilder->buildOverrideCss();
    if ($fontCss !== '') {
      $this->inlineCssInjector->inject($attachments, $fontCss, 'apex_performance', 'font-metrics', 'utilities');
    }

    // Theme name is needed by embed facades (logo URL) and cache metadata.
    $themeName = $this->themeDetection->getActiveThemeName();

    // Embed facades: attach only when something can be faced. With both
    // providers off and no custom selector the behavior returns immediately
    // (apex-performance-embed-facade.js, "if (selectors.length === 0)"), so
    // the assets would be dead weight.
    $facadeSettings = [
      'youtube' => $this->settings->isEmbedFacadesYoutubeEnabled(),
      'vimeo' => $this->settings->isEmbedFacadesVimeoEnabled(),
      'customSelector' => $this->settings->getEmbedFacadesCustomSelector(),
      'display' => $this->settings->getEmbedFacadesDisplay(),
      'playStyle' => $this->settings->getEmbedFacadesPlayStyle(),
    ];
    $facadeHasTarget = $facadeSettings['youtube']
      || $facadeSettings['vimeo']
      || $facadeSettings['customSelector'] !== '';

    if ($this->settings->isEmbedFacadesEnabled() && $facadeHasTarget) {
      $attachments['#attached']['library'][] = 'apex_performance/embed-facade';

      // When display mode includes the logo, pass the site logo URL
      // so JS can render it on the facade.
      if ($facadeSettings['display'] === 'logo' || $facadeSettings['display'] === 'thumbnail_logo') {
        $logo = $this->themeSettingsProvider->getSetting('logo', $themeName);
        $logoUrl = is_array($logo) ? ($logo['url'] ?? '') : '';
        if ($logoUrl !== '') {
          $facadeSettings['logoUrl'] = (string) $logoUrl;
        }
      }

      $attachments['#attached']['drupalSettings']['apexPerformance']['embedFacades'] = $facadeSettings;
    }

    // Add cache metadata for all theme-setting-dependent attachments.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

  /**
   * Implements hook_form_image_style_edit_form_alter().
   *
   * Adds an LCP preload checkbox to the image style edit form using
   * third_party_settings on the ImageStyle config entity.
   *
   * @param array<string, mixed> $form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  #[Hook('form_image_style_edit_form_alter')]
  public function formImageStyleEditFormAlter(array &$form, FormStateInterface $form_state): void {
    $this->addLcpPreloadCheckbox($form, $form_state);
  }

  /**
   * Implements hook_form_image_style_add_form_alter().
   *
   * Adds an LCP preload checkbox to the image style add form using
   * third_party_settings on the ImageStyle config entity.
   *
   * @param array<string, mixed> $form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  #[Hook('form_image_style_add_form_alter')]
  public function formImageStyleAddFormAlter(array &$form, FormStateInterface $form_state): void {
    $this->addLcpPreloadCheckbox($form, $form_state);
  }

  /**
   * Implements hook_preprocess_image().
   *
   * Emits a <link rel="preload"> for the first image on the page that uses
   * an image style with LCP preload enabled via third_party_settings.
   *
   * Checks all image styles associated with the image: the fallback style
   * in the URI and every breakpoint style in the srcset attribute. Enabling
   * the checkbox on any one of them triggers the preload.
   *
   * For responsive images with srcset/sizes, uses imagesrcset/imagesizes
   * attributes so the browser selects the correct variant. Also sets
   * fetchpriority="high" and loading="eager" on the image element.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables for the image template.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_image')]
  public function preprocessImage(array &$variables): void {
    if (self::$lcpPreloadEmitted) {
      return;
    }

    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $result = $this->lcpPreloadBuilder->buildPreload($variables);
    if ($result === NULL) {
      return;
    }

    self::$lcpPreloadEmitted = TRUE;

    // Signal high fetch priority on the LCP image element itself and
    // override lazy loading — lazy and fetchpriority="high" are contradictory.
    $variables['attributes']['fetchpriority'] = $result['image_attributes']['fetchpriority'];
    unset($variables['attributes']['loading']);
    $variables['attributes']['loading'] = $result['image_attributes']['loading'];

    $variables['#attached']['html_head'][] = $result['link_element'];

    // Bubble cache tags for all checked image styles so the preload link
    // invalidates when any third_party_setting is toggled.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags($result['cache_tags']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help page content, or an empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_performance') {
      return '<p>' . $this->t('Centralized performance optimization for the APEX theme: content visibility, speculation rules, resource hints, font metrics, and embed facades. Configure under Appearance → Settings → Performance.') . '</p>';
    }
    return '';
  }

  /**
   * Adds an LCP preload checkbox to an image style form.
   *
   * Uses third_party_settings on the ImageStyle config entity to store
   * the preload flag. Registers an entity builder to persist the value.
   *
   * @param array<string, mixed> &$form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  private function addLcpPreloadCheckbox(array &$form, FormStateInterface $form_state): void {
    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return;
    }
    /** @var \Drupal\image\ImageStyleInterface $imageStyle */
    $imageStyle = $formObject->getEntity();

    $form['lcp_preload'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable LCP preload'),
      '#description' => $this->t('Inject a %preload in the page head for the first image on the page that uses this style (single image, responsive srcset, or slideshow). The image also receives %priority and %eager. For responsive images, the preload includes %srcset and %sizes so the browser selects the correct variant. Only the first matching image per page is affected.', [
        '%preload' => '<link rel="preload" as="image">',
        '%priority' => 'fetchpriority="high"',
        '%eager' => 'loading="eager"',
        '%srcset' => 'imagesrcset',
        '%sizes' => 'imagesizes',
      ]),
      '#default_value' => $imageStyle->getThirdPartySetting('apex_performance', 'lcp_preload', FALSE),
      '#weight' => -1,
    ];

    $form['#entity_builders'][] = [static::class, 'buildLcpPreloadSetting'];
  }

  /**
   * Entity builder: persists the LCP preload flag on the image style.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param \Drupal\image\ImageStyleInterface $imageStyle
   *   The image style entity.
   * @param array<string, mixed> &$form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function buildLcpPreloadSetting(string $entity_type_id, ImageStyleInterface $imageStyle, array &$form, FormStateInterface $form_state): void {
    if ($form_state->getValue('lcp_preload')) {
      $imageStyle->setThirdPartySetting('apex_performance', 'lcp_preload', TRUE);
    }
    else {
      $imageStyle->unsetThirdPartySetting('apex_performance', 'lcp_preload');
    }
  }

}
