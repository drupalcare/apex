<?php

declare(strict_types=1);

namespace Drupal\apex_a11y;

/**
 * Canonical default values for apex_a11y skip-link settings.
 *
 * Single source of truth for each skip link's enabled-by-default state,
 * mirroring config/schema/apex_a11y.schema.yml. The runtime hook and the
 * theme-settings form both derive their unset-fallback from this map, so a
 * skip link can never render on but show as off in the form (or vice versa).
 * A drift test binds these constants to the schema default_value.
 *
 * "Skip to main content" is on by default; the other skip links are opt-in.
 * It also owns which toggles gate a stored value, so the reset handler has
 * one list to walk.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexA11yDefaults {

  /**
   * Whether each skip link is enabled when the setting is unset.
   *
   * @var array<string, bool>
   */
  public const SKIP_LINK_DEFAULTS = [
    'a11y__skip_header_on' => FALSE,
    'a11y__skip_navigation_on' => FALSE,
    'a11y__skip_main_on' => TRUE,
    'a11y__skip_footer_on' => FALSE,
  ];

  /**
   * The schema default behind every gated text field in this module.
   *
   * Each is an optional override of a translated fallback the theme template
   * supplies, so "unset" is the empty string; an English default here would
   * ship untranslated.
   */
  public const GATED_TEXT_DEFAULT = '';

  /**
   * The maximum length of every gated text field in this module.
   *
   * One owner for the bound the form's `#maxlength` and the schema's
   * `Length: max` must share. Core enforces `#maxlength` server-side
   * (FormValidator::performRequiredValidation()), so a longer label stored
   * through config import would make the next theme-settings save fail. 128
   * is what the form has always enforced. A drift test binds this constant to
   * every `Length: max` in the schema.
   */
  public const TEXT_MAXLENGTH = 128;

  /**
   * Maps each gating toggle to the settings it gates and their defaults.
   *
   * Unchecking a toggle restores the defaults behind it; the reset submit
   * handler walks this map. Each pair is a checkbox that reveals one text
   * field via '#states', which is client-side only, so the hidden field still
   * posts its old value.
   *
   * Deliberately not in this map: the four skip-link toggles
   * (SKIP_LINK_DEFAULTS) and `a11y__aaa_on` store nothing behind them.
   *
   * Gated values are recoverable theme configuration, so this resets rather
   * than locks.
   *
   * @return array<string, array<string, string>>
   *   Toggle setting key => gated setting key => canonical default value.
   */
  public static function gatedSettings(): array {
    $pairs = [
      // ARIA region landmarks (role="region" plus a label).
      'a11y__aria_top_on' => 'a11y__aria_top_label',
      'a11y__aria_bottom_on' => 'a11y__aria_bottom_label',
      'a11y__aria_footer_on' => 'a11y__aria_footer_label',
      'a11y__aria_hero_on' => 'a11y__aria_hero_label',
      'a11y__aria_highlight_on' => 'a11y__aria_highlight_label',
      // Semantic regions: the role is in the template, the label is ours.
      'a11y__aria_header_on' => 'a11y__aria_header_label',
      'a11y__aria_nav_primary_on' => 'a11y__aria_nav_primary_label',
      'a11y__aria_nav_footer_on' => 'a11y__aria_nav_footer_label',
      'a11y__aria_nav_offcanvas_on' => 'a11y__aria_nav_offcanvas_label',
      'a11y__aria_copyright_on' => 'a11y__aria_copyright_label',
      'a11y__aria_main_on' => 'a11y__aria_main_label',
      'a11y__aria_sidebar_first_on' => 'a11y__aria_sidebar_first_label',
      'a11y__aria_sidebar_second_on' => 'a11y__aria_sidebar_second_label',
      // The one gated value that is not an ARIA label.
      'a11y__broken_image_placeholder_on' =>
        'a11y__broken_image_placeholder_message',
    ];

    $gated = [];
    foreach ($pairs as $toggle => $setting) {
      $gated[$toggle] = [$setting => self::GATED_TEXT_DEFAULT];
    }

    return $gated;
  }

}
