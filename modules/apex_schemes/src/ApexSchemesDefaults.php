<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

/**
 * Canonical default values for the apex_schemes theme settings.
 *
 * Single source of truth: the config schema default_value and the theme
 * settings form #default_value both resolve to the constants declared here.
 * The schema YAML cannot reference PHP, so ApexSchemesDefaultsDriftTest
 * asserts each schema default_value equals the matching constant.
 *
 * @package Drupal\apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexSchemesDefaults {

  /**
   * Retired: a boundary marker, not a setting.
   *
   * `schemes__category` belonged to the retired scheme picker's category
   * filter; nothing reads or writes it. This constant and the matching
   * `config/schema` entry survive only because themes still ship the key in
   * `config/install`, and a shipped key with no schema fails config-schema
   * validation (see `docs/planning/APEX-HANDOFF-TO-THEME-LANE.md`).
   *
   * `SchemesCategoryRetirementDriftTest` goes red if any code uses the key
   * again, and red once no theme ships it, which is the signal to delete this
   * constant and the schema entry together.
   */
  public const CATEGORY = 'none';

  /**
   * Active color scheme id (empty = no scheme selected).
   */
  public const ACTIVE = '';

  /**
   * Page mode: which regions sit in the light band and which in the dark.
   *
   * A real mode rather than "no preference". SchemeMode::ENGINE_DEFAULT
   * (`mixed`) is a different question: what the engine renders when a caller
   * names no mode.
   */
  public const MODE = 'light';

  /**
   * Region background treatment: one of the three, never "none".
   *
   * No "leave the template's grounds alone" answer: a template would be a
   * second owner of what the dropdown owns. Defers to GroundSet::DEFAULT so
   * the site-wide and per-scheme defaults cannot drift.
   */
  public const GROUND_SET = GroundSet::DEFAULT->value;

  /**
   * Maps each config schema key to its canonical default value.
   *
   * @var array<string, string>
   */
  public const SCHEMA_DEFAULTS = [
    'schemes__category' => self::CATEGORY,
    'schemes__active' => self::ACTIVE,
    'schemes__mode' => self::MODE,
    'schemes__ground_set' => self::GROUND_SET,
  ];

}
