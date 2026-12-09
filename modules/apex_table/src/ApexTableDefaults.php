<?php

declare(strict_types=1);

namespace Drupal\apex_table;

/**
 * Canonical default values for every apex_table theme setting.
 *
 * The one owner of the 21 defaults. The schema literals are pinned against it
 * by ApexTableDefaultsDriftTest, and the read path names the constant rather
 * than restating the value.
 *
 * @see \Drupal\Tests\apex_table\Unit\ApexTableDefaultsDriftTest
 * @see \Drupal\Tests\apex_table\Unit\Service\Table\TableStyleBuilderDefaultsTest
 *
 * @package Drupal\apex_table
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexTableDefaults {

  /**
   * The table style preset: no extra class is emitted for this value.
   */
  public const STYLE = 'default';

  /**
   * The cell padding preset: no extra class is emitted for this value.
   */
  public const PADDING = 'default';

  /**
   * Unset color. Empty means "emit nothing and let the theme decide".
   *
   * Deliberately empty: emitting a color for an unset key would make
   * apex_theme's declaration unreachable and give the fact two owners.
   */
  public const COLOR = '';

  /**
   * Responsive table wrapping, on by default.
   *
   * Apex_theme's install preset seeds neither this key nor its system
   * counterpart, so the read path is the only thing that supplies it.
   */
  public const RESPONSIVE = TRUE;

  /**
   * Per-context override, off by default.
   *
   * Off means the context inherits the global values, which is why an unset
   * override must resolve to FALSE rather than to "no answer".
   */
  public const OVERRIDE = FALSE;

  /**
   * An unset per-context value: empty means "inherit the global setting".
   *
   * Distinct from COLOR despite sharing a value: they answer different
   * questions.
   */
  public const CONTEXT_INHERIT = '';

  /**
   * Every schema key mapped to its owner constant.
   *
   * Keyed exactly as the config schema keys them, so the drift test can
   * compare the two without a translation table in between.
   *
   * @var array<string, string|bool>
   */
  public const SCHEMA_DEFAULTS = [
    // Global.
    'table__style_value' => self::STYLE,
    'table__padding_value' => self::PADDING,
    'table__bg_odd' => self::COLOR,
    'table__bg_even' => self::COLOR,
    'table__bg_hover' => self::COLOR,
    'table__header_bg' => self::COLOR,
    'table__responsive_on' => self::RESPONSIVE,
    // System/admin tables.
    'table__system_override_on' => self::OVERRIDE,
    'table__system_style_value' => self::CONTEXT_INHERIT,
    'table__system_padding_value' => self::CONTEXT_INHERIT,
    'table__system_bg_odd' => self::CONTEXT_INHERIT,
    'table__system_bg_even' => self::CONTEXT_INHERIT,
    'table__system_bg_hover' => self::CONTEXT_INHERIT,
    'table__system_header_bg' => self::CONTEXT_INHERIT,
    'table__system_responsive_on' => self::RESPONSIVE,
    // Content/CKEditor tables.
    'table__content_override_on' => self::OVERRIDE,
    'table__content_style_value' => self::CONTEXT_INHERIT,
    'table__content_padding_value' => self::CONTEXT_INHERIT,
    'table__content_bg_odd' => self::CONTEXT_INHERIT,
    'table__content_bg_even' => self::CONTEXT_INHERIT,
    'table__content_bg_hover' => self::CONTEXT_INHERIT,
  ];

  /**
   * Every key mapped to the value that carries no information on one save.
   *
   * SCHEMA_DEFAULTS is right for all keys but `table__system_responsive_on`,
   * which falls back to the global `table__responsive_on`
   * (TableStyleBuilder::isResponsive()). Its no-information value is whatever
   * global says on this save; comparing against the constant would delete a
   * real choice when system responsive is ticked while global is off.
   *
   * @param bool $globalResponsive
   *   The value `table__responsive_on` carries on this submission.
   *
   * @return array<string, string|bool>
   *   Setting key mapped to its no-information value.
   */
  public static function submissionDefaults(bool $globalResponsive): array {
    return array_replace(self::SCHEMA_DEFAULTS, [
      'table__system_responsive_on' => $globalResponsive,
    ]);
  }

  /**
   * The gated fields of one override context, mapped to their defaults.
   *
   * Derived from SCHEMA_DEFAULTS, so a key added to the schema is reset
   * automatically. The activating checkbox (`table__{context}_override_on`)
   * is excluded: it is the toggle, and writing its default back would fight
   * the submit handler that just cleared it.
   *
   * @param string $context
   *   The override context -- 'system' or 'content'.
   * @param array<string, string|bool>|null $defaults
   *   The map to filter, defaulting to SCHEMA_DEFAULTS. The submit handler
   *   passes submissionDefaults() so `table__system_responsive_on` carries the
   *   value it actually inherits.
   *
   * @return array<string, string|bool>
   *   Setting key mapped to its owner constant.
   */
  public static function overrideFields(string $context, ?array $defaults = NULL): array {
    $prefix = 'table__' . $context . '_';
    $toggle = $prefix . 'override_on';
    $defaults ??= self::SCHEMA_DEFAULTS;

    // array_filter rather than a keyed foreach: the RecursiveDomainGuard
    // sniff would demand an is_string() gate that PHPStan flags as always
    // true, since the keys come from a class constant.
    return array_filter(
      $defaults,
      static fn (string $key): bool =>
        $key !== $toggle && str_starts_with($key, $prefix),
      ARRAY_FILTER_USE_KEY,
    );
  }

}
