<?php

declare(strict_types=1);

namespace Drupal\apex_share\Service\Share;

use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_share\ApexShareDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Builds the share buttons render array from a (url, title) pair.
 *
 * Callers pass an already-resolved URL, title and cache tags. Called from
 * `ApexShareHooks::nodeView()` (pseudo-field) and `ApexShareBlock::build()`
 * (block); both produce identical apex_share:bar SDC output.
 *
 * @package Drupal\apex_share\Service\Share
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ShareRenderer implements ShareRendererInterface {

  public function __construct(
    private readonly ShareLinkBuilderInterface $shareLinkBuilder,
    private readonly ShareFeatureLibraryBuilderInterface $featureLibraryBuilder,
    private readonly ThemeManagerInterface $themeManager,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
    private readonly ShareFixedLayoutCssInterface $fixedLayoutCss,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(
    string $pageUrl,
    string $pageTitle,
    array $cacheTags = [],
    array $cacheContexts = ['url.path', 'theme'],
    ?string $positionOverride = NULL,
  ): ?array {
    $links = $this->shareLinkBuilder->buildShareLinks($pageUrl, $pageTitle);

    if ($links === []) {
      return NULL;
    }

    $themeName = $this->themeManager->getActiveTheme()->getName();

    $style = (string) ($this->setting('share__style', $themeName) ?? ApexShareDefaults::STYLE);
    // The override wins; forcing inline also disables the float-only flags.
    $position = $positionOverride ?? (string) ($this->setting('share__position', $themeName) ?? ApexShareDefaults::POSITION);
    $shape = (string) ($this->setting('share__shape', $themeName) ?? ApexShareDefaults::SHAPE);
    $fill = (string) ($this->setting('share__fill', $themeName) ?? ApexShareDefaults::FILL);
    $tooltip = (bool) ($this->setting('share__tooltip_on', $themeName) ?? ApexShareDefaults::TOOLTIP_ON);
    $separator = (bool) ($this->setting('share__separator_on', $themeName) ?? ApexShareDefaults::SEPARATOR_ON);
    $printOn = (bool) ($this->setting('share__print_on', $themeName) ?? ApexShareDefaults::PRINT_ON);
    $qrcodeOn = (bool) ($this->setting('share__qrcode_on', $themeName) ?? ApexShareDefaults::QRCODE_ON);
    $entrance = (string) ($this->setting('share__entrance', $themeName) ?? ApexShareDefaults::ENTRANCE);
    $hover = (string) ($this->setting('share__hover', $themeName) ?? ApexShareDefaults::HOVER);
    $scrollToggle = (bool) ($this->setting('share__scroll_toggle_on', $themeName) ?? ApexShareDefaults::SCROLL_TOGGLE_ON);
    $visibleCount = (int) ($this->setting('share__float_visible_count', $themeName) ?? ApexShareDefaults::FLOAT_VISIBLE_COUNT);

    $isFloat = in_array($position, ['float_left', 'float_right'], TRUE);
    $moreToggle = $isFloat;

    $shareLibraries = $this->featureLibraryBuilder->buildFeatureLibraries(
      $position, $shape, $fill, $tooltip, $separator,
      $printOn, $qrcodeOn, $entrance, $hover, $scrollToggle, $style,
      $moreToggle,
    );

    // Sanitize the custom color before it reaches the SDC inline style
    // custom property; omit it (pass NULL) when the value is unsafe.
    $rawColor = (string) ($this->setting('share__custom_color', $themeName) ?? ApexShareDefaults::CUSTOM_COLOR);
    $customColor = $rawColor !== ''
      ? $this->cssColorSanitizer->sanitize($rawColor)
      : NULL;
    $heading = (string) ($this->setting('share__heading', $themeName) ?? ApexShareDefaults::HEADING);

    $build = [
      '#type' => 'component',
      '#component' => 'apex_share:bar',
      '#props' => [
        'links' => $links,
        'size' => (string) ($this->setting('share__size', $themeName) ?? ApexShareDefaults::SIZE),
        'style' => $style,
        'color_mode' => (string) ($this->setting('share__color_mode', $themeName) ?? ApexShareDefaults::COLOR_MODE),
        'custom_color' => $customColor,
        'heading' => $heading !== '' ? $heading : NULL,
        'copy_link' => (bool) ($this->setting('share__copy_link_on', $themeName) ?? ApexShareDefaults::COPY_LINK_ON),
        'web_share' => (bool) ($this->setting('share__web_share_on', $themeName) ?? ApexShareDefaults::WEB_SHARE_ON),
        'page_url' => $pageUrl !== '' ? $pageUrl : NULL,
        'page_title' => $pageTitle !== '' ? $pageTitle : NULL,
        'position' => $position,
        'shape' => $shape,
        'fill' => $fill,
        'tooltip' => $tooltip,
        'separator' => $separator,
        'print' => $printOn,
        'qrcode' => $qrcodeOn,
        'entrance' => $entrance,
        'hover' => $hover,
        'scroll_toggle' => $scrollToggle,
        'more_toggle' => $moreToggle,
        'visible_count' => $visibleCount,
      ],
      // The builder prepends the base apex_share/share library, so the SDC
      // does not list it (avoids double-loading).
      '#attached' => [
        'library' => $shareLibraries,
      ],
      '#cache' => [
        'contexts' => $cacheContexts,
        'tags' => array_merge(
          $cacheTags,
          ['config:' . $themeName . '.settings'],
        ),
      ],
    ];

    // Page-level CSS for fixed bars attaches with the bar, so it exists only
    // when a bar rendered. `$position` is the position actually used.
    $this->inlineCssInjector->inject(
      $build,
      $this->fixedLayoutCss->buildCss($themeName, $position, $scrollToggle),
      'apex_share',
      'bar',
      'components',
    );

    return $build;
  }

  /**
   * Reads a theme setting for the given theme.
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
