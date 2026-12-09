<?php

declare(strict_types=1);

namespace Drupal\apex_overlay_search\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\apex\Service\Security\CssDimensionSanitizerInterface;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex_overlay_search\ApexOverlaySearchDefaults;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for APEX Overlay Search module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexOverlaySearchHooks {

  use StringTranslationTrait;
  use ThemeSettingsAccessTrait;

  /**
   * Default search SVG icon.
   */
  private const DEFAULT_SEARCH_SVG = '<svg class="apex-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>';

  /**
   * Constructs ApexOverlaySearchHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex\Service\Security\SvgSanitizerInterface $svgSanitizer
   *   The SVG sanitizer service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Security\CssDimensionSanitizerInterface $cssDimensionSanitizer
   *   The CSS dimension sanitizer (allowlists units, clamps ranges).
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly SvgSanitizerInterface $svgSanitizer,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly CssDimensionSanitizerInterface $cssDimensionSanitizer,
  ) {}

  /**
   * Implements hook_preprocess_page().
   *
   * Tells the theme whether to render the header trigger button, provides
   * the custom SVG icon for it, and attaches the overlay search settings.
   *
   * `overlay_search__use_default_trigger` off means "custom trigger selectors
   * only", so apex_theme's `_header.html.twig` must not print the button.
   *
   * Not hook_page_attachments(): core restricts that hook to `#attached` and
   * `#cache` (HtmlRenderer::invokePageAttachmentHooks() throws a
   * LogicException), so it cannot see whether `overlay_search` has content.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    // Only process for APEX-based themes.
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    $variables['overlay_search_default_trigger'] = $this->getBoolSetting(
      'overlay_search__use_default_trigger',
      $themeName,
      ApexOverlaySearchDefaults::USE_DEFAULT_TRIGGER,
    );
    // Every value below is read from the theme's settings.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);

    // Get custom SVG from theme settings.
    $customSvg = $this->themeSettingsProvider
      ->getSetting('overlay_search__trigger_svg', $themeName);

    if (!empty($customSvg)) {
      // Sanitize the custom SVG for security.
      $sanitizedSvg = $this->svgSanitizer->sanitize((string) $customSvg);

      if (!empty($sanitizedSvg)) {
        // Pass sanitized custom SVG to template.
        // This will override the default svg_search in the template.
        $variables['overlay_search_trigger_svg'] = $sanitizedSvg;
      }
    }

    // The library is attached via _overlay-search.html.twig only when the
    // region has content; the settings payload follows the same gate.
    if (empty($variables['page']['overlay_search'])) {
      return;
    }

    $settings = $this->getOverlaySearchSettings($themeName);
    $variables['#attached']['drupalSettings']['apexOverlaySearch'] = $settings;
  }

  /**
   * Gets overlay search settings from theme configuration.
   *
   * @param string $themeName
   *   The theme name.
   *
   * @return array{
   *   useDefaultTrigger: bool,
   *   customTriggers: string|null,
   *   triggerSvg: string,
   *   animationDuration: int|null,
   *   closeOnEscape: bool,
   *   closeOnOutsideClick: bool,
   *   focusTrap: bool,
   *   announceToScreenReaders: bool,
   *   returnFocusOnClose: bool,
   *   autoFocusInput: bool,
   *   contentMaxWidth: string,
   *   contentMaxHeight: string,
   *   contentMarginTop: string,
   *   zIndex: int|null,
   *   backgroundOpacity: int|null,
   *   }
   *   The overlay search settings.
   */
  private function getOverlaySearchSettings(string $themeName): array {
    $maxWidthValue = $this->themeSettingsProvider
      ->getSetting('overlay_search__content_max_width_value', $themeName);
    $maxWidthUnit = $this->themeSettingsProvider
      ->getSetting('overlay_search__content_max_width_unit', $themeName);
    $maxHeightValue = $this->themeSettingsProvider
      ->getSetting('overlay_search__content_max_height_value', $themeName);
    $maxHeightUnit = $this->themeSettingsProvider
      ->getSetting('overlay_search__content_max_height_unit', $themeName);
    $marginTopValue = $this->themeSettingsProvider
      ->getSetting('overlay_search__content_margin_top_value', $themeName);
    $marginTopUnit = $this->themeSettingsProvider
      ->getSetting('overlay_search__content_margin_top_unit', $themeName);

    return [
      // Trigger settings.
      'useDefaultTrigger' => $this->getBoolSetting('overlay_search__use_default_trigger', $themeName, ApexOverlaySearchDefaults::USE_DEFAULT_TRIGGER),
      'customTriggers' => $this->getStringSetting('overlay_search__custom_triggers', $themeName, ApexOverlaySearchDefaults::CUSTOM_TRIGGERS),
      'triggerSvg' => $this->getTriggerSvg($themeName),

      // Behavior settings.
      'animationDuration' => $this->getIntSetting('overlay_search__animation_duration', $themeName, ApexOverlaySearchDefaults::ANIMATION_DURATION),
      'closeOnEscape' => $this->getBoolSetting('overlay_search__close_on_escape', $themeName, ApexOverlaySearchDefaults::CLOSE_ON_ESCAPE),
      'closeOnOutsideClick' => $this->getBoolSetting('overlay_search__close_on_outside_click', $themeName, ApexOverlaySearchDefaults::CLOSE_ON_OUTSIDE_CLICK),

      // Accessibility settings.
      'focusTrap' => $this->getBoolSetting('overlay_search__focus_trap', $themeName, ApexOverlaySearchDefaults::FOCUS_TRAP),
      'announceToScreenReaders' => $this->getBoolSetting('overlay_search__announce_to_screen_readers', $themeName, ApexOverlaySearchDefaults::ANNOUNCE_TO_SCREEN_READERS),
      'returnFocusOnClose' => $this->getBoolSetting('overlay_search__return_focus_on_close', $themeName, ApexOverlaySearchDefaults::RETURN_FOCUS_ON_CLOSE),
      'autoFocusInput' => $this->getBoolSetting('overlay_search__auto_focus_input', $themeName, ApexOverlaySearchDefaults::AUTO_FOCUS_INPUT),

      // Layout settings.
      'contentMaxWidth' => $this->buildCssValue(
        'overlay_search__content_max_width',
        $maxWidthValue,
        $maxWidthUnit,
        ApexOverlaySearchDefaults::CONTENT_MAX_WIDTH_VALUE,
        ApexOverlaySearchDefaults::CONTENT_MAX_WIDTH_UNIT
      ),
      'contentMaxHeight' => $this->buildCssValue(
        'overlay_search__content_max_height',
        $maxHeightValue,
        $maxHeightUnit,
        ApexOverlaySearchDefaults::CONTENT_MAX_HEIGHT_VALUE,
        ApexOverlaySearchDefaults::CONTENT_MAX_HEIGHT_UNIT
      ),
      'contentMarginTop' => $this->buildCssValue(
        'overlay_search__content_margin_top',
        $marginTopValue,
        $marginTopUnit,
        ApexOverlaySearchDefaults::CONTENT_MARGIN_TOP_VALUE,
        ApexOverlaySearchDefaults::CONTENT_MARGIN_TOP_UNIT
      ),

      // Advanced settings.
      'zIndex' => $this->getIntSetting('overlay_search__z_index', $themeName, ApexOverlaySearchDefaults::Z_INDEX),
      'backgroundOpacity' => $this->getIntSetting('overlay_search__background_opacity', $themeName, ApexOverlaySearchDefaults::BACKGROUND_OPACITY),
    ];
  }

  /**
   * Gets the trigger SVG icon (sanitized).
   *
   * @param string $themeName
   *   The theme name.
   *
   * @return string
   *   The SVG markup for the trigger button.
   */
  private function getTriggerSvg(string $themeName): string {
    $customSvg = $this->themeSettingsProvider
      ->getSetting('overlay_search__trigger_svg', $themeName);

    if (!empty($customSvg)) {
      // Sanitize custom SVG for security.
      $sanitizedSvg = $this->svgSanitizer->sanitize((string) $customSvg);
      if (!empty($sanitizedSvg)) {
        return $sanitizedSvg;
      }
    }

    return self::DEFAULT_SEARCH_SVG;
  }

  /**
   * Builds a sanitized CSS length from a stored value and unit.
   *
   * The overlay JS assigns these straight onto element styles and config can
   * be imported outside the form, so the pair is untrusted: only px/rem are
   * allowed and the number is clamped to the admin field's bounds for the
   * stored unit.
   *
   * @param string $name
   *   The dimension setting base name (without the _value / _unit suffix).
   * @param mixed $value
   *   The stored numeric value.
   * @param mixed $unit
   *   The stored CSS unit.
   * @param float|int $defaultValue
   *   Default value used when the stored pair is unusable.
   * @param string $defaultUnit
   *   Default unit used when the stored pair is unusable.
   *
   * @return string
   *   A canonical, allowlisted, clamped CSS length (e.g. "1100px", "4.625rem").
   */
  private function buildCssValue(
    string $name,
    mixed $value,
    mixed $unit,
    float|int $defaultValue,
    string $defaultUnit,
  ): string {
    $cssUnit = is_scalar($unit) && (string) $unit !== ''
      ? (string) $unit
      : $defaultUnit;
    $rawValue = is_scalar($value) ? (string) $value : '';
    $range = ApexOverlaySearchDefaults::dimensionRange($name);

    return $this->cssDimensionSanitizer->sanitizeLength(
      $rawValue . $cssUnit,
      ['px', 'rem'],
      $range->minFor($cssUnit),
      $range->maxFor($cssUnit),
      $defaultValue . $defaultUnit,
    );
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
    if ($route_name === 'help.page.apex_overlay_search') {
      return '<p>' . $this->t('Provides a full-screen search overlay for the APEX theme. Place the search block in the Overlay Search region. Configure under Appearance → Settings.') . '</p>';
    }
    return '';
  }

}
