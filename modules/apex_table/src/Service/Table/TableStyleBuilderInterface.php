<?php

declare(strict_types=1);

namespace Drupal\apex_table\Service\Table;

/**
 * Interface for building table style CSS classes and variables.
 *
 * Supports three table contexts with independent CSS scoping:
 *   - Views tables (.apex-table-views) — always styled via global.
 *   - System tables (.apex-table-system) — optional override.
 *   - Content tables (.apex-table-content) — optional override.
 *
 * Views and system tables also carry .apex-table on the <table> itself.
 * Content tables do not: their class lands on the field wrapper <div>, so
 * rules scope through .apex-table-content. Override contexts load a separate
 * CSS library scoped to that context.
 *
 * @package Drupal\apex_table\Service\Table
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface TableStyleBuilderInterface {

  /**
   * Context constant for system/admin tables.
   */
  public const CONTEXT_SYSTEM = 'system';

  /**
   * Context constant for Views tables.
   */
  public const CONTEXT_VIEWS = 'views';

  /**
   * Context constant for content/CKEditor tables.
   */
  public const CONTEXT_CONTENT = 'content';

  /**
   * The class marking a text field's editor as a content-table scope.
   *
   * On the page, content tables sit in a field wrapper (`.field`). In the
   * front-end editor there is no such wrapper, so the field widget's own
   * wrapper carries .apex-table-content plus this class
   * (ApexTableHooks::fieldWidgetCompleteFormAlter()).
   */
  public const EDITOR_CLASS = 'apex-table-content--editor';

  /**
   * The selector of a content-table scope: a field on the page, or an editor.
   *
   * `:is()` takes its most specific argument, so this is (0,2,0), the same
   * as the `.apex-table-content.field` it replaced. Every content rule in
   * css/components/apex-table-*.css starts with it
   * (ContentTableScopeDriftTest).
   */
  public const CONTENT_SCOPE = '.apex-table-content:is(.field, .' . self::EDITOR_CLASS . ')';

  /**
   * Builds CSS classes for a table based on context.
   *
   * Includes the context-specific class (.apex-table-views,
   * .apex-table-system, or .apex-table-content) plus .apex-table for the
   * two contexts whose class lands on the <table> element. Also adds the
   * style and padding modifier classes resolved for that context.
   *
   * @param string $themeName
   *   The active theme machine name.
   * @param string $context
   *   Table context: 'system', 'views', or 'content'.
   *
   * @return string[]
   *   Array of CSS class names to apply.
   */
  public function buildClasses(string $themeName, string $context = self::CONTEXT_VIEWS): array;

  /**
   * Checks whether the override is enabled for a given context.
   *
   * Views context always returns FALSE (it uses global directly).
   *
   * @param string $themeName
   *   The active theme machine name.
   * @param string $context
   *   Table context: 'system' or 'content'.
   *
   * @return bool
   *   TRUE if the context has an override enabled.
   */
  public function isOverrideEnabled(string $themeName, string $context): bool;

  /**
   * Checks whether responsive wrapper is enabled for a context.
   *
   * @param string $themeName
   *   The active theme machine name.
   * @param string $context
   *   Table context: 'system' or 'views'.
   *
   * @return bool
   *   TRUE if responsive overflow wrapper should be used.
   */
  public function isResponsive(string $themeName, string $context = self::CONTEXT_VIEWS): bool;

  /**
   * Builds the inline CSS variable block for a context.
   *
   * Emits the colors that context resolves to — its own when the override
   * supplies them, the global ones otherwise — scoped to that context's
   * own selector. Empty string means the site set no colors at all, in
   * which case the stylesheet's own defaults apply.
   *
   * @param string $themeName
   *   The active theme machine name.
   * @param string $context
   *   Table context: 'system', 'views' or 'content'.
   *
   * @return string
   *   CSS variable declarations for a <style> tag, or empty string.
   */
  public function buildCssVariables(string $themeName, string $context): string;

  /**
   * Resolves one table setting for a context.
   *
   * The single owner of the "context value, else global" rule; the settings
   * form and the rendered output both use it. An unset override is stored as
   * '' rather than NULL, so a plain `??` chain does not fall through to
   * global.
   *
   * @param string $themeName
   *   The active theme machine name.
   * @param string $context
   *   Table context: 'system', 'views' or 'content'.
   * @param string $suffix
   *   Setting suffix, e.g. 'style_value', 'padding_value', 'bg_odd'.
   * @param string $default
   *   Value to return when neither the context nor global sets one.
   *
   * @return string
   *   The resolved value.
   */
  public function resolveSetting(string $themeName, string $context, string $suffix, string $default = ''): string;

}
