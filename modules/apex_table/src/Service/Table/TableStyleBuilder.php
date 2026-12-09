<?php

declare(strict_types=1);

namespace Drupal\apex_table\Service\Table;

use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_table\ApexTableDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Builds table style CSS classes and variables from theme settings.
 *
 * Resolves global settings and per-context overrides for system and
 * content tables. Views tables always use global settings directly.
 *
 * @package Drupal\apex_table\Service\Table
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class TableStyleBuilder implements TableStyleBuilderInterface {

  /**
   * CSS variable mapping for color settings.
   *
   * @var array<string, string>
   *   Maps setting suffix to CSS variable name.
   */
  private const COLOR_VARIABLE_MAP = [
    'bg_odd' => '--apex-table-bg-odd',
    'bg_even' => '--apex-table-bg-even',
    'bg_hover' => '--apex-table-bg-hover',
    'header_bg' => '--apex-table-header-bg',
  ];

  /**
   * Constructs a TableStyleBuilder service.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   Validates color values before they reach the style sheet.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
  ) {}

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
  private function setting(string $key, string $theme): mixed {
    return $this->themeSettingsProvider->getSetting($key, $theme);
  }

  /**
   * {@inheritdoc}
   */
  public function buildClasses(string $themeName, string $context = self::CONTEXT_VIEWS): array {
    // Content context puts classes on a wrapper <div>, not a <table>.
    // Only .apex-table-content is needed — CSS scopes to nested tables
    // via .apex-table-content table / th / td selectors.
    $classes = $context === self::CONTEXT_CONTENT ? [] : ['apex-table'];

    $contextClass = match ($context) {
      self::CONTEXT_SYSTEM => 'apex-table-system',
      self::CONTEXT_CONTENT => 'apex-table-content',
      default => 'apex-table-views',
    };
    $classes[] = $contextClass;

    $style = $this->resolveSetting(
      $themeName, $context, 'style_value', ApexTableDefaults::STYLE
    );
    if ($style !== ApexTableDefaults::STYLE) {
      $classes[] = "apex-table--{$style}";
    }

    $padding = $this->resolveSetting(
      $themeName, $context, 'padding_value', ApexTableDefaults::PADDING
    );
    if ($padding !== ApexTableDefaults::PADDING) {
      $classes[] = "apex-table--{$padding}";
    }

    return $classes;
  }

  /**
   * {@inheritdoc}
   */
  public function isOverrideEnabled(string $themeName, string $context): bool {
    if ($context === self::CONTEXT_VIEWS) {
      return FALSE;
    }

    return (bool) ($this->setting("table__{$context}_override_on", $themeName)
      ?? ApexTableDefaults::OVERRIDE);
  }

  /**
   * {@inheritdoc}
   */
  public function isResponsive(string $themeName, string $context = self::CONTEXT_VIEWS): bool {
    if ($context === self::CONTEXT_SYSTEM && $this->isOverrideEnabled($themeName, self::CONTEXT_SYSTEM)) {
      // Falls through to the global key, not the constant, like every other
      // override field (resolveSetting()), so the form and the rendered table
      // agree.
      return (bool) ($this->setting('table__system_responsive_on', $themeName)
        ?? $this->setting('table__responsive_on', $themeName)
        ?? ApexTableDefaults::RESPONSIVE);
    }

    return (bool) ($this->setting('table__responsive_on', $themeName)
      ?? ApexTableDefaults::RESPONSIVE);
  }

  /**
   * {@inheritdoc}
   */
  public function buildCssVariables(string $themeName, string $context): string {
    $variables = [];

    // COLOR_VARIABLE_MAP is a private const with literal string keys, so
    // the recursive-domain-guard scalar gate is a false positive here — no
    // untrusted array is being traversed.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach (self::COLOR_VARIABLE_MAP as $suffix => $cssVar) {
      // `header_bg` applies to content tables too: a CKEditor table can have
      // a header row, and the property is consumed only by a `th` selector
      // (apex-table-global.css:277-281), so a table with no `<th>` ignores it.
      // The content override grid has no header color, so resolveSetting()
      // falls through to the global one via CONTEXT_INHERIT.
      $value = $this->resolveSetting($themeName, $context, $suffix);
      if ($value === '') {
        continue;
      }
      // Drop any declaration whose color fails validation — never emit an
      // unsanitized config value into the inline style sheet.
      $safe = $this->cssColorSanitizer->sanitize($value);
      if ($safe !== NULL) {
        $variables[] = "{$cssVar}: {$safe}";
      }
    }

    if ($variables === []) {
      return '';
    }

    $contextClass = match ($context) {
      self::CONTEXT_SYSTEM => '.apex-page .apex-table-system',
      self::CONTEXT_CONTENT => '.apex-page ' . self::CONTENT_SCOPE . ' table',
      default => '.apex-page .apex-table',
    };

    return $contextClass . '{' . implode('; ', $variables) . '}';
  }

  /**
   * {@inheritdoc}
   */
  public function resolveSetting(string $themeName, string $context, string $suffix, string $default = ''): string {
    if ($context !== self::CONTEXT_VIEWS && $this->isOverrideEnabled($themeName, $context)) {
      $value = (string) ($this->setting("table__{$context}_{$suffix}", $themeName)
        ?? ApexTableDefaults::CONTEXT_INHERIT);
      if ($value !== '') {
        return $value;
      }
    }

    return (string) ($this->setting("table__{$suffix}", $themeName) ?? $default);
  }

}
