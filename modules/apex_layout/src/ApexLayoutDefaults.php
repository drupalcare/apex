<?php

declare(strict_types=1);

namespace Drupal\apex_layout;

use Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface;

/**
 * Canonical defaults and gate map for apex_layout theme settings.
 *
 * Single source of truth for settings whose default is read by the config
 * schema, the theme settings form and the runtime readers. The schema mirrors
 * these literals and a drift test keeps them in sync.
 *
 * The layout class defaults stay owned by
 * {@see LayoutOptionsProviderInterface}; this class only maps a region and
 * column count onto them.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexLayoutDefaults {

  /**
   * Whether the responsive collapse-order modification is active.
   *
   * Gates nothing, so it is not in self::gatedSettings().
   */
  public const COLLAPSE_ON = FALSE;

  /**
   * Whether the sidebar collapse toggle buttons are shown.
   */
  public const SIDEBAR_COLLAPSE_ON = FALSE;

  /**
   * Whether the sidebar toggle bar hides on scroll down.
   */
  public const SIDEBAR_SCROLL_TOGGLE_ON = FALSE;

  /**
   * Whether a region offers per-content-type layout overrides.
   */
  public const PER_TYPE_ON = FALSE;

  /**
   * Maps each gating toggle to the settings it gates and their defaults.
   *
   * When a toggle is unchecked the values behind it are restored to these
   * defaults; the reset submit handler walks this map.
   *
   * Only settings with a fixed key live here. Per-content-type overrides are
   * gated too, but their keys depend on which content types exist, so the
   * handler matches them by shape via self::perTypeOverrideColumnCount().
   *
   * `layout__collapse_on` is deliberately absent: it gates no values, only a
   * wrapper class and one library.
   *
   * @return array<string, array<string, mixed>>
   *   Toggle setting key => gated setting key => canonical default value.
   */
  public static function gatedSettings(): array {
    return [
      'layout__sidebar_collapse_on' => [
        'layout__sidebar_scroll_toggle_on' => self::SIDEBAR_SCROLL_TOGGLE_ON,
      ],
    ];
  }

  /**
   * The column counts a region has a layout select for.
   *
   * `bottom` is the only container with four child regions, so it is the only
   * one offering a four-column layout. This is the one owner of that rule.
   *
   * @param string $region
   *   The container region.
   *
   * @return list<int>
   *   The column counts that region renders a select for.
   */
  public static function columnCountsFor(string $region): array {
    return $region === 'bottom' ? [2, 3, 4] : [2, 3];
  }

  /**
   * What a per-content-type override resolves to when it is not set.
   *
   * It is the global key, not the constant:
   * `LayoutCalculator::getConfiguredLayout()` consults the per-type key first
   * and falls through to `layout__{region}_{n}col` when it is empty
   * (`LayoutCalculator.php:114-129`). The form and the default-dropper must
   * agree, or one save would store the constant as an override that silently
   * overrides the owner's global.
   *
   * @param string $region
   *   The container region.
   * @param int $columnCount
   *   The column count.
   * @param mixed $storedGlobal
   *   The value of `layout__{region}_{columnCount}col`, stored or submitted.
   *
   * @return string
   *   The layout the site would use for this region and column count.
   */
  public static function inheritedPerTypeLayout(string $region, int $columnCount, mixed $storedGlobal): string {
    // Mirrors getConfiguredLayout()'s `!empty($layout)` test rather than a
    // NULL check: '' is the "unset" marker a config import can leave behind,
    // and the renderer treats it as absent.
    return is_string($storedGlobal) && $storedGlobal !== ''
      ? $storedGlobal
      : self::layoutFor($region, $columnCount);
  }

  /**
   * Returns the per-content-type override toggle key for a region.
   *
   * @param string $region
   *   The container region (top, main, bottom, footer).
   *
   * @return string
   *   The theme-settings key of that region's override toggle.
   */
  public static function perTypeToggleKey(string $region): string {
    return "layout__per_type_{$region}_on";
  }

  /**
   * Reads the column count out of a per-content-type override key.
   *
   * The override keys are `layout__{region}_{columns}col_{content type}`, one
   * per content type on the site, so they cannot be enumerated ahead of time.
   * This recognizes them by shape instead, and deliberately does NOT match the
   * global `layout__{region}_{columns}col` keys, which are not gated.
   *
   * @param string $region
   *   The container region the key must belong to.
   * @param string $key
   *   The submitted theme-settings key.
   *
   * @return int|null
   *   The column count, or NULL when the key is not one of that region's
   *   per-content-type overrides.
   */
  public static function perTypeOverrideColumnCount(string $region, string $key): ?int {
    $prefix = "layout__{$region}_";
    if (!str_starts_with($key, $prefix)) {
      return NULL;
    }

    $suffix = substr($key, strlen($prefix));
    if (preg_match('/^(\d+)col_(.+)$/', $suffix, $matches) !== 1) {
      return NULL;
    }

    return (int) $matches[1];
  }

  /**
   * Every key mapped to the value that carries no information on one save.
   *
   * The form renders `stored ?? <default>` for each of these and core's
   * `ThemeSettingsForm::submitForm()` saves every value it renders
   * (`ThemeSettingsForm.php:482-484`, `:533`), so one save by someone who
   * typed nothing would write the whole set into `apex_theme.settings`.
   *
   * `layout__main_2col` defaults to "automatic" ('',
   * LayoutOptionsProviderInterface::MAIN_TWO_COLUMNS_AUTO), so
   * `LayoutCalculator::calculateLayout()` reaches `getSmartMainDefault()`.
   *
   * @param array<array-key, mixed> $submitted
   *   The submitted form values; a per-type override's no-information value is
   *   the global key on this same submission. See
   *   self::inheritedPerTypeLayout(). Keyed `array-key` because PHP casts
   *   numeric-string keys to int.
   * @param array<array-key, mixed> $stored
   *   The theme settings as they were when the form was rendered. Comparing
   *   against the submitted global instead would pin every per-type override
   *   to the old value when a global changes, because each field still posts
   *   what it was rendered with.
   *
   * @return array<string, string|bool|int>
   *   Setting key mapped to its no-information value.
   */
  public static function submissionDefaults(array $submitted, array $stored = []): array {
    $defaults = [
      'layout__collapse_on' => self::COLLAPSE_ON,
      'layout__sidebar_collapse_on' => self::SIDEBAR_COLLAPSE_ON,
      'layout__sidebar_scroll_toggle_on' => self::SIDEBAR_SCROLL_TOGGLE_ON,
      'layout__mobile_order' => LayoutOptionsProviderInterface::DEFAULT_MOBILE_ORDER,
    ];

    foreach (LayoutCssGeneratorInterface::DEFAULT_BREAKPOINTS as $region => $breakpoint) {
      // Scalar gate on a keyed traversal.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($region)) {
        continue;
      }
      $defaults["layout__{$region}_collapse_breakpoint"] = $breakpoint;
    }

    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      $defaults[self::perTypeToggleKey($region)] = self::PER_TYPE_ON;

      foreach (self::columnCountsFor($region) as $columnCount) {
        $globalKey = "layout__{$region}_{$columnCount}col";

        $defaults[$globalKey] = self::layoutFor($region, $columnCount);

        // Per-type overrides are recognized in the submitted values by shape.
        $inherited = self::inheritedPerTypeLayout(
          $region,
          $columnCount,
          $stored[$globalKey] ?? NULL,
        );

        foreach (array_keys($submitted) as $key) {
          // Submitted keys are not guaranteed to be strings.
          if (!is_string($key)) {
            continue;
          }
          if (self::perTypeOverrideColumnCount($region, $key) === $columnCount) {
            $defaults[$key] = $inherited;
          }
        }
      }
    }

    return $defaults;
  }

  /**
   * Returns the default layout class for a region at a column count.
   *
   * The one implementation behind both LayoutOptionsProvider::
   * getDefaultLayout() (the form's `#default_value`) and the reset submit
   * handler, so a restored override cannot drift from what the form shows.
   *
   * @param string $region
   *   The region name (top, main, bottom, footer).
   * @param int $columnCount
   *   The number of columns (1, 2, 3 or 4).
   *
   * @return string
   *   The default CSS layout class.
   */
  public static function layoutFor(string $region, int $columnCount): string {
    return match ($columnCount) {
      1 => LayoutOptionsProviderInterface::DEFAULT_SINGLE_COLUMN,
      2 => $region === 'main'
        ? LayoutOptionsProviderInterface::MAIN_TWO_COLUMNS_AUTO
        : LayoutOptionsProviderInterface::DEFAULT_TWO_COLUMNS,
      3 => $region === 'main'
        ? LayoutOptionsProviderInterface::DEFAULT_THREE_COLUMNS_MAIN
        : LayoutOptionsProviderInterface::DEFAULT_THREE_COLUMNS,
      4 => LayoutOptionsProviderInterface::DEFAULT_FOUR_COLUMNS,
      default => LayoutOptionsProviderInterface::DEFAULT_SINGLE_COLUMN,
    };
  }

}
