<?php

declare(strict_types=1);

namespace Drupal\apex_tabs;

/**
 * Canonical vocabularies and defaults for every apex_tabs theme setting.
 *
 * The eight style names are also written in the schema's `Choice`
 * constraints, the `#options` the event subscriber builds and one library per
 * style in `.libraries.yml`; drift tests compare the copies.
 *
 * The `.libraries.yml` copy matters most: `ApexTabsHooks::
 * preprocessMenuLocalTasks()` turns the keyword into a CSS class and the theme
 * turns it into an `attach_library('apex_tabs/<style>')` call, so a style
 * missing from the library file renders a class with no style sheet behind it.
 *
 * @package Drupal\apex_tabs
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexTabsDefaults {

  /**
   * The eight tab styles, each of which must have a library of the same name.
   *
   * @var list<string>
   */
  public const STYLES = [
    'default',
    'pills',
    'underline',
    'minimal',
    'boxed',
    'aurora',
    'neon',
    'whisper',
  ];

  /**
   * The three alignments.
   *
   * `center` and `stretch` are deliberately absent: they appear in no schema,
   * form option or CSS rule in this module.
   *
   * @var list<string>
   */
  public const ALIGNMENTS = ['start', 'justify', 'end'];

  /**
   * The style both primary and secondary tabs fall back to.
   */
  public const STYLE = 'default';

  /**
   * The alignment that adds no modifier class at all.
   *
   * `start` is the CSS default, so the render path emits nothing for it;
   * `apex-tabs-align.css` ships modifiers for `justify` and `end` only.
   */
  public const ALIGN = 'start';

  /**
   * Every keyword setting mapped to the vocabulary that governs it.
   *
   * Read by `ApexTabsHooks` at render time and by the settings form, so those
   * two copies cannot drift. The schema's `Choice` lists and the
   * `.libraries.yml` style keys cannot read a PHP constant and are pinned to
   * this map by `ApexTabsVocabularyDriftTest` instead.
   *
   * @var array<string, list<string>>
   */
  public const VOCABULARIES = [
    'tabs__style_value' => self::STYLES,
    'tabs__secondary_style_value' => self::STYLES,
    'tabs__align_value' => self::ALIGNMENTS,
  ];

  /**
   * Every keyword setting mapped to its canonical default.
   *
   * @var array<string, string>
   */
  public const SCHEMA_DEFAULTS = [
    'tabs__style_value' => self::STYLE,
    'tabs__secondary_style_value' => self::STYLE,
    'tabs__align_value' => self::ALIGN,
  ];

  /**
   * Normalizes a stored keyword to a member of its vocabulary.
   *
   * Trust boundary: `<theme>.settings` is reached by config import, drush and
   * recipes, none of which touch the form's `#options`, and the value becomes
   * both a CSS class and a library name, so an unrecognized keyword must
   * become the default first.
   *
   * @param string $key
   *   A config key present in self::VOCABULARIES.
   * @param mixed $value
   *   The raw stored value.
   *
   * @return string
   *   A member of the key's vocabulary.
   */
  public static function keyword(string $key, mixed $value): string {
    $allowed = self::VOCABULARIES[$key];
    return in_array($value, $allowed, TRUE)
      ? $value
      : self::SCHEMA_DEFAULTS[$key];
  }

}
