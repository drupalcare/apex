<?php

declare(strict_types=1);

namespace Drupal\apex_width\Hook;

use Drupal\apex\Service\Security\CssDimensionSanitizerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_width\ApexWidthDefaults;
use Drupal\apex_width\Service\Width\CascadingResolvedWidthProvider;
use Drupal\apex_width\Service\Width\CurrentNodeResolverInterface;
use Drupal\apex_width\Service\Width\WidthCalculatorInterface;
use Drupal\apex_width\Service\Width\WidthFormBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for apex_width module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexWidthHooks {

  /**
   * Constructs ApexWidthHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_width\Service\Width\WidthCalculatorInterface $widthCalculator
   *   The width calculator service.
   * @param \Drupal\apex_width\Service\Width\WidthFormBuilderInterface $widthFormBuilder
   *   The width form builder service.
   * @param \Drupal\apex_width\Service\Width\CurrentNodeResolverInterface $currentNode
   *   The page's node, resolved by the same owner as the resolved width.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Security\CssDimensionSanitizerInterface $cssDimensionSanitizer
   *   The CSS dimension sanitizer (allowlists units, clamps ranges).
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly WidthCalculatorInterface $widthCalculator,
    private readonly WidthFormBuilderInterface $widthFormBuilder,
    private readonly CurrentNodeResolverInterface $currentNode,
    private readonly TranslationInterface $stringTranslation,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly CssDimensionSanitizerInterface $cssDimensionSanitizer,
  ) {}

  /**
   * The dimension-field category for the padding and gap settings.
   */
  private const SPACING_CATEGORY = 'spacing';

  /**
   * The dimension-field category for the resolved site width.
   */
  private const WIDTH_CATEGORY = 'width';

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
  private function themeSetting(string $key, string $theme): mixed {
    return $this->themeSettingsProvider->getSetting($key, $theme);
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return array<string, mixed>|string
   *   The help render array, or an empty string for any other route.
   */
  #[Hook('help')]
  public function help(
    string $route_name,
    RouteMatchInterface $route_match,
  ): array|string {
    if ($route_name !== 'help.page.apex_width') {
      return '';
    }

    $t = $this->stringTranslation;

    // A render array, so each string stays whole for translators and the
    // TranslatableMarkup objects render once at the end.
    return [
      'about_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $t->translate('About'),
      ],
      'about' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $t->translate('APEX Width provides custom width controls for the APEX theme and all its sub-themes.'),
      ],
      'features_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $t->translate('Features'),
      ],
      'features' => [
        '#type' => 'html_tag',
        '#tag' => 'dl',
        'site_term' => [
          '#type' => 'html_tag',
          '#tag' => 'dt',
          '#value' => $t->translate('Site Width'),
        ],
        'site_description' => [
          '#type' => 'html_tag',
          '#tag' => 'dd',
          '#value' => $t->translate('Set a global site width using any value with px or rem units.'),
        ],
        'content_type_term' => [
          '#type' => 'html_tag',
          '#tag' => 'dt',
          '#value' => $t->translate('Content Type Width'),
        ],
        'content_type_description' => [
          '#type' => 'html_tag',
          '#tag' => 'dd',
          '#value' => $t->translate('Override the site width for specific content types.'),
        ],
        'node_term' => [
          '#type' => 'html_tag',
          '#tag' => 'dt',
          '#value' => $t->translate('Per-Node Width'),
        ],
        'node_description' => [
          '#type' => 'html_tag',
          '#tag' => 'dd',
          '#value' => $t->translate('Override the width for individual content items.'),
        ],
      ],
      'priority_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $t->translate('Priority'),
      ],
      'priority' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $t->translate('Node width > Content type width > Site width'),
      ],
    ];
  }

  /**
   * Implements hook_form_FORM_ID_alter() for node_form.
   *
   * Delegates to WidthFormBuilder to add per-node width override fields.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param string $form_id
   *   The form ID.
   *
   * @param-out array<mixed> $form
   */
  #[Hook('form_node_form_alter')]
  public function formNodeFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $this->widthFormBuilder->buildWidthFields($form, $form_state);
  }

  /**
   * Implements hook_node_delete().
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node entity being deleted.
   */
  #[Hook('node_delete')]
  public function nodeDelete(NodeInterface $node): void {
    // Clean up width settings when node is deleted.
    $this->widthCalculator->deleteNodeWidth((int) $node->id());
  }

  /**
   * Implements hook_preprocess_html().
   *
   * Only adds a class to indicate width source for debugging.
   * CSS variables are injected via hook_page_attachments() in a style tag.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $node = $this->currentNode->getCurrentNode();

    $width = $this->widthCalculator->calculateWidth(
      $this->themeDetection->getActiveThemeName(),
      $node,
    );

    // Debugging class naming the width source (node, bundle or site).
    $variables['attributes']['class'][] = 'apex-width-source--' . $width['source'];
  }

  /**
   * Implements hook_page_attachments().
   *
   * Injects CSS variables via a style tag in the head. Site width is always
   * injected. Spacing is injected only when its auto toggle is OFF; otherwise
   * the fluid tokens in apex-tokens.css apply through static rules.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    $node = $this->currentNode->getCurrentNode();

    // Priority: node > bundle > site, all read from the rendered theme so the
    // cap agrees with the parent's resolved width that tokens, layout and
    // image sizes use.
    $width = $this->widthCalculator->calculateWidth(
      $themeName,
      $node,
    );
    $numericWidth = (float) $width['value'];

    // 0 = no max-width. The cap lands on .apex-container__inner, never the
    // outer full-bleed .apex-container (color bands and insets depend on it;
    // LayoutInvariantCssTest).
    if (abs($numericWidth) < 1.0E-9) {
      $css = '.apex-container__inner:not(.apex-full-width){--apex-site-width:none;max-width:none}';
    }
    else {
      $fallbackWidth = (int) ApexWidthDefaults::GLOBAL_VALUE
        . ApexWidthDefaults::GLOBAL_UNIT;
      // Any level can arrive by config import, bypassing the form, so the
      // resolved width is clamped here too.
      $widthValue = $this->sanitizeDimension(
        $width['value'],
        $width['unit'],
        self::WIDTH_CATEGORY,
        $fallbackWidth,
      );
      $css = '.apex-container__inner:not(.apex-full-width){--apex-site-width:' . $widthValue . ';max-width:var(--apex-site-width,' . $fallbackWidth . ')}';
    }

    // Spacing overrides only when auto is OFF.
    $spacingOverrides = '';

    if (!$this->isAutoOn('width__container_gap_auto_on', $themeName)) {
      $gapValue = $this->sanitizeDimension(
        $this->themeSetting('width__container_gap_value', $themeName)
          ?? ApexWidthDefaults::CONTAINER_GAP_VALUE,
        $this->themeSetting('width__container_gap_unit', $themeName)
          ?? ApexWidthDefaults::SPACING_UNIT,
        self::SPACING_CATEGORY,
        ApexWidthDefaults::CONTAINER_GAP_VALUE . ApexWidthDefaults::SPACING_UNIT,
      );
      $spacingOverrides .= '--apex-container-gap:' . $gapValue . ';';
    }

    if (!$this->isAutoOn('width__region_padding_block_auto_on', $themeName)) {
      $blockValue = $this->sanitizeDimension(
        $this->themeSetting('width__region_padding_block_value', $themeName)
          ?? ApexWidthDefaults::REGION_PADDING_BLOCK_VALUE,
        $this->themeSetting('width__region_padding_block_unit', $themeName)
          ?? ApexWidthDefaults::SPACING_UNIT,
        self::SPACING_CATEGORY,
        ApexWidthDefaults::REGION_PADDING_BLOCK_VALUE
          . ApexWidthDefaults::SPACING_UNIT,
      );
      $spacingOverrides .= '--apex-region-padding-block:' . $blockValue . ';';
    }

    if (!$this->isAutoOn('width__region_padding_inline_auto_on', $themeName)) {
      $inlineValue = $this->sanitizeDimension(
        $this->themeSetting('width__region_padding_inline_value', $themeName)
          ?? ApexWidthDefaults::REGION_PADDING_INLINE_VALUE,
        $this->themeSetting('width__region_padding_inline_unit', $themeName)
          ?? ApexWidthDefaults::SPACING_UNIT,
        self::SPACING_CATEGORY,
        ApexWidthDefaults::REGION_PADDING_INLINE_VALUE
          . ApexWidthDefaults::SPACING_UNIT,
      );
      $spacingOverrides .= '--apex-region-padding-inline:' . $inlineValue . ';';
    }

    if ($spacingOverrides !== '') {
      $css .= '.apex-page{' . $spacingOverrides . '}';
    }

    $this->inlineCssInjector->inject($attachments, $css, 'apex_width', 'css', 'layout');

    // Invalidate when theme settings change, and - because the cap follows
    // the node > type > global cascade - when any override changes and per
    // route, exactly as the parent's resolved width does.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheTags(CascadingResolvedWidthProvider::CACHE_TAGS);
    $cacheMetadata->addCacheContexts(['theme']);
    $cacheMetadata->addCacheContexts(CascadingResolvedWidthProvider::CACHE_CONTEXTS);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

  /**
   * Checks if auto mode is enabled for a spacing setting.
   *
   * Auto is ON by default when the setting hasn't been saved yet (NULL)
   * or is explicitly TRUE. Auto is OFF when the setting is FALSE.
   *
   * @param string $settingKey
   *   The auto_on setting key (e.g., 'width__container_gap_auto_on').
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if auto mode is on, FALSE if manual override.
   */
  private function isAutoOn(string $settingKey, string $themeName): bool {
    $value = $this->themeSetting($settingKey, $themeName);
    return $value === TRUE || $value === NULL;
  }

  /**
   * Sanitizes a stored dimension (value + unit) for inline CSS.
   *
   * Stored values can be imported or hand-edited outside the form, so the raw
   * value+unit is untrusted: only px/rem are allowed, the number is clamped,
   * and anything unparseable falls back to a known-safe length.
   *
   * The clamp uses the bounds for the stored unit, so a rem value is never
   * checked against a px ceiling.
   *
   * @param mixed $value
   *   The raw numeric portion.
   * @param mixed $unit
   *   The raw unit portion.
   * @param string $category
   *   The dimension-field category owning the bounds.
   * @param string $fallback
   *   A known-safe "<number><unit>" length used when input is invalid.
   *
   * @return string
   *   A canonical, allowlisted, clamped CSS length.
   */
  private function sanitizeDimension(
    mixed $value,
    mixed $unit,
    string $category,
    string $fallback,
  ): string {
    $raw = is_scalar($value) && is_scalar($unit)
      ? $value . $unit
      : $fallback;

    $range = ApexWidthDefaults::dimensionRange($category);
    $cssUnit = is_string($unit) ? $unit : '';

    return $this->cssDimensionSanitizer->sanitizeLength(
      $raw,
      ['px', 'rem'],
      $range->minFor($cssUnit),
      $range->maxFor($cssUnit),
      $fallback,
    );
  }

  /**
   * Implements hook_preprocess_page().
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    $variables['apex_width_enabled'] = TRUE;

    // The region rosters are owned by ApexWidthDefaults, shared with the form.
    foreach (ApexWidthDefaults::SINGLE_REGIONS as $region) {
      $variables["width__{$region}_fullwidth_on"] = (bool) $this->themeSetting("width__{$region}_fullwidth_on", $themeName);
      $this->setPaddingOffVariables($variables, $region, $themeName);
    }

    foreach (ApexWidthDefaults::GROUPED_REGIONS as $container => $regions) {
      if (!is_string($container)) {
        continue;
      }
      // Container-level (parent wrapper) settings.
      $variables["width__{$container}_fullwidth_on"] = (bool) $this->themeSetting("width__{$container}_fullwidth_on", $themeName);
      $this->setPaddingOffVariables($variables, $container, $themeName);
      $variables["width__{$container}_gap_off_on"] = (bool) $this->themeSetting("width__{$container}_gap_off_on", $themeName);

      // Children get padding-off only; full width is container-level.
      foreach ($regions as $region) {
        $this->setPaddingOffVariables($variables, $region, $themeName);
      }
    }
  }

  /**
   * Passes one region's two padding-off flags to the page template.
   *
   * @param array<string, mixed> $variables
   *   The template variables array.
   * @param string $key
   *   The region or container key.
   * @param string $themeName
   *   The active theme machine name.
   */
  private function setPaddingOffVariables(array &$variables, string $key, string $themeName): void {
    foreach (ApexWidthDefaults::PADDING_AXES as $axis) {
      $name = "width__{$key}_padding_{$axis}_off_on";
      $variables[$name] = (bool) ($this->themeSetting($name, $themeName) ?? ApexWidthDefaults::paddingOffByDefault($key));
    }
  }

}
