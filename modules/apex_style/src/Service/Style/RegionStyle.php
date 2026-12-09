<?php

declare(strict_types=1);

namespace Drupal\apex_style\Service\Style;

use Drupal\apex\Service\Form\FieldValueReporter;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex\Service\Security\CssKeywordSanitizerInterface;
use Drupal\apex_style\ApexStyleDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Provides region styling service.
 *
 * Handles CSS classes and border styling for APEX theme container regions.
 * Border CSS is generated as scoped declarations for injection via a
 * <style> tag in <head> -- never as inline style attributes.
 *
 * @package Drupal\apex_style\Service\Style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class RegionStyle implements RegionStyleInterface {

  use StringTranslationTrait;

  /**
   * Constructs a RegionStyle service.
   *
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager service.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The canonical regions provider.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   The canonical CSS color value sanitizer.
   * @param \Drupal\apex\Service\Security\CssKeywordSanitizerInterface $cssKeywordSanitizer
   *   The canonical CSS keyword allowlist check.
   */
  public function __construct(
    private readonly ThemeManagerInterface $themeManager,
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
    private readonly CssKeywordSanitizerInterface $cssKeywordSanitizer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getContainers(): array {
    return array_keys($this->regionsProvider->getContainerRegions());
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionsByContainer(): array {
    return $this->regionsProvider->getContainerRegions();
  }

  /**
   * {@inheritdoc}
   */
  public function getStandaloneRegions(): array {
    return $this->regionsProvider->getStandaloneRegions();
  }

  /**
   * {@inheritdoc}
   */
  public function getBorderStyleOptions(): array {
    $options = [];

    // Derived from the const the render path allowlists against.
    foreach (self::BORDER_STYLES as $style) {
      $options[$style] = match ($style) {
        'none' => $this->t('None'),
        'solid' => $this->t('Solid'),
        'dashed' => $this->t('Dashed'),
        'dotted' => $this->t('Dotted'),
        default => $this->t('Double'),
      };
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildBorderCss(string $themeName): string {
    $css = '';

    foreach ($this->getContainers() as $container) {
      if (!$this->isContainerBorderEnabled($container, $themeName)) {
        continue;
      }

      $declarations = $this->buildContainerBorderDeclarations($container, $themeName);
      if ($declarations !== '') {
        $css .= '#' . $container . '-container{' . $declarations . '}';
      }
    }

    return $css;
  }

  /**
   * {@inheritdoc}
   */
  public function hasBorders(string $themeName): bool {
    foreach ($this->getContainers() as $container) {
      if ($this->isContainerBorderEnabled($container, $themeName)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Checks if border is enabled for a container.
   *
   * @param string $container
   *   The container key (top, main, bottom, footer).
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if the border checkbox is checked.
   */
  private function isContainerBorderEnabled(string $container, string $themeName): bool {
    $key = "style__{$container}_border_on";
    return (bool) $this->styleSetting($key, $themeName);
  }

  /**
   * Builds CSS variable declarations for a single container's border.
   *
   * Generates individual variables (width, style, color, radius) plus a
   * composite --apex-region-border shorthand. The color variable uses a
   * CSS-native fallback: var(--apex-region-border-color, var(--r-border)).
   * When the user leaves color empty, --apex-region-border-color is omitted
   * and the fallback to var(--r-border) kicks in automatically.
   *
   * @param string $container
   *   The container key.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   Compressed CSS declarations (no selector, no braces).
   */
  private function buildContainerBorderDeclarations(string $container, string $themeName): string {
    $base = "style__{$container}_border_";
    $width = $this->styleSetting($base . 'width', $themeName);
    $style = $this->styleSetting($base . 'style', $themeName);
    $color = $this->styleSetting($base . 'color', $themeName);
    $radius = $this->styleSetting($base . 'radius', $themeName);

    // An unset width is the owner default: the default dropper clears a
    // stored width equal to it, so this fallback is what renders.
    $widthPx = ($width !== NULL && $width !== '')
      ? (int) $width
      : ApexStyleDefaults::BORDER_WIDTH;

    // The style is untrusted config concatenated into a custom property, so
    // it is allowlisted against the set the form offers; the schema's Choice
    // constraint is not enforced on config import or drush.
    //
    // `none` is emitted as-is: the shorthand resolves to `1px none <color>`,
    // valid CSS that draws nothing while keeping radius and reserved space.
    // The `border_on` checkbox switches the feature off entirely.
    $styleVal = $this->cssKeywordSanitizer->sanitize(
      $style,
      self::BORDER_STYLES,
      ApexStyleDefaults::BORDER_STYLE,
    );

    $declarations = '--apex-region-border-width:' . $widthPx . 'px';
    $declarations .= ';--apex-region-border-style:' . $styleVal;

    // Untrusted config: the canonical CSS color sanitizer yields NULL for an
    // unsafe value, the declaration is omitted and var(--r-border) applies.
    $safeColor = ($color !== NULL && $color !== '')
      ? $this->cssColorSanitizer->sanitize((string) $color)
      : NULL;
    if ($safeColor !== NULL) {
      $declarations .= ';--apex-region-border-color:' . $safeColor;
    }

    if ($radius !== NULL && $radius !== '' && (int) $radius > 0) {
      $declarations .= ';--apex-region-border-radius:' . (int) $radius . 'px';
    }

    // Composite shorthand -- CSS-native fallback for color.
    $declarations .= ';--apex-region-border:var(--apex-region-border-width) var(--apex-region-border-style) var(--apex-region-border-color,var(--r-border))';

    return $declarations;
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteRegions(): array {
    return $this->regionsProvider->getAllRegions();
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionCssClasses(string $region): string {
    $themeName = $this->themeManager->getActiveTheme()->getName();
    $classes = $this->styleSetting("style__{$region}_classes", $themeName);
    return is_string($classes) ? $classes : '';
  }

  /**
   * {@inheritdoc}
   */
  public function hasNonDefaultAlignment(): bool {
    foreach ($this->regionsProvider->getContainerRegions() as $regions) {
      foreach ($regions as $region) {
        if ($this->getRegionAlignment($region) !== '') {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function hasNonDefaultVerticalAlignment(): bool {
    foreach ($this->regionsProvider->getContainerRegions() as $regions) {
      foreach ($regions as $region) {
        if ($this->getRegionVerticalAlignment($region) !== '') {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

  /**
   * Maps stored vertical alignment values to BEM CSS classes.
   *
   * Only non-default values produce a class. The default 'start'
   * maps to empty string so no class or library is needed.
   */
  private const VALIGN_CLASS_MAP = [
    'center' => 'apex-style-region-valign--center',
    'end' => 'apex-style-region-valign--end',
  ];

  /**
   * {@inheritdoc}
   */
  public function getRegionVerticalAlignment(string $region): string {
    $themeName = $this->themeManager->getActiveTheme()->getName();
    $value = $this->styleSetting("style__{$region}_valign", $themeName);
    if (!is_string($value)) {
      return '';
    }
    return self::VALIGN_CLASS_MAP[$value] ?? '';
  }

  /**
   * Maps stored alignment values to BEM CSS classes.
   *
   * Only non-default alignments produce a class. The default 'region-left'
   * maps to empty string so no class or library is needed.
   */
  private const ALIGNMENT_CLASS_MAP = [
    'region-center' => 'apex-style-region-align--center',
    'region-right' => 'apex-style-region-align--right',
  ];

  /**
   * {@inheritdoc}
   */
  public function getRegionAlignment(string $region): string {
    $themeName = $this->themeManager->getActiveTheme()->getName();
    $value = $this->styleSetting("style__{$region}_align", $themeName);
    if (!is_string($value)) {
      return '';
    }
    return self::ALIGNMENT_CLASS_MAP[$value] ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function buildCssClassesFormField(string $region, string $label, ?string $theme = NULL): array {
    $classes = $this->styleSetting("style__{$region}_classes", $theme);
    return [
      '#type' => 'textfield',
      '#title' => $this->t('CSS Classes Only'),
      '#description' => $this->t('Space-separated CSS class names to add to this region, for styling you have written yourself. Letters, digits, hyphens and underscores only; a name cannot start with a digit, two hyphens, or a hyphen and a digit; at most 50 names of 128 characters. Anything else is refused when you save, and the message names it -- nothing is dropped quietly.'),
      '#default_value' => $classes,
      '#weight' => -100,
      // Own row on the theme settings grid (apex-admin-settings.css).
      '#wrapper_attributes' => ['class' => ['apex-admin-field--full-row']],
      '#element_validate' => [
        [FieldValueReporter::class, 'validateCssClasses'],
      ],
    ];
  }

  /**
   * Reads a style theme setting for the given theme.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string|null $theme
   *   The theme machine name.
   *
   * @return mixed
   *   The stored setting value, or NULL when unset.
   */
  private function styleSetting(string $key, ?string $theme = NULL): mixed {
    return $this->themeSettingsProvider->getSetting($key, $theme);
  }

}
