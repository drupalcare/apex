<?php

declare(strict_types=1);

namespace Drupal\apex_widgets;

/**
 * Canonical defaults, limits and name prefixes for apex_widgets.
 *
 * One source of truth (rule 34). Config schema YAML cannot reference PHP, so
 * ApexWidgetsDefaultsDriftTest asserts every schema default, every plugin
 * default and every storage column length equals the constant here, and
 * WgPrefixDriftTest reads the prefixes below to grade every name this module
 * creates.
 *
 * @package Drupal\apex_widgets
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexWidgetsDefaults {

  /**
   * Prefix of every name this module creates inside Drupal.
   *
   * Paragraph types, fields, field/widget/formatter/block/constraint plugin
   * ids and view modes (owner rule, 2026-10-07: "so if it is installed we
   * know these belong to whom").
   */
  public const DRUPAL_PREFIX = 'wg_';

  /**
   * Prefix of every front-end name: CSS class, SDC class, once() id, data-*.
   *
   * APEX's canonical naming keeps `apex-` first
   * (docs/reference/apex-naming-canonical.md), and `wg` follows it.
   */
  public const FRONT_END_PREFIX = 'apex-wg-';

  /**
   * Prefix of every Drupal.behaviors key this module declares.
   */
  public const BEHAVIOR_PREFIX = 'apexWg';

  /**
   * Longest figure value, stored as typed (plan D9): "21,400", "3.2".
   */
  public const FIGURE_VALUE_MAX = 32;

  /**
   * Longest text before the value: a currency sign or "~".
   */
  public const FIGURE_PREFIX_MAX = 8;

  /**
   * Longest unit after the value: "%", "x", "ms", "countries".
   */
  public const FIGURE_UNIT_MAX = 16;

  /**
   * Longest figure label, the sentence that says what the number counts.
   */
  public const FIGURE_LABEL_MAX = 255;

  /**
   * Longest source URL; the same limit core's link field stores.
   */
  public const SOURCE_URL_MAX = 2048;

  /**
   * Storage length of an ISO 8601 date (`datetime_iso8601`), as core uses.
   */
  public const SOURCE_DATE_LENGTH = 20;

  /**
   * The only schemes an outbound widget link may use.
   *
   * Fails closed: `javascript:`, `data:` and every other scheme are refused
   * at validation, before a value can reach an `href`.
   */
  public const URL_SCHEMES = ['http', 'https'];

  /**
   * How the figure formatter lays out value and label by default.
   */
  public const FIGURE_ARRANGEMENT = 'stacked';

  /**
   * Every arrangement the figure formatter accepts.
   */
  public const FIGURE_ARRANGEMENTS = ['stacked', 'inline'];

  /**
   * Longest definition term, the left-hand side of a spec row.
   */
  public const DEFINITION_TERM_MAX = 255;

  /**
   * Longest milestone text on a timeline.
   */
  public const MILESTONE_TEXT_MAX = 255;

  /**
   * The states a milestone may carry (none is also allowed).
   *
   * Each is shown as text, never as color alone.
   */
  public const MILESTONE_STATES = ['open', 'closed', 'done'];

  /**
   * Storage length of a milestone state, the longest of MILESTONE_STATES.
   */
  public const MILESTONE_STATE_LENGTH = 16;

  /**
   * Days before the end a date status starts saying "Closing soon".
   */
  public const DATE_STATUS_SOON_DAYS = 7;

  /**
   * Bounds of the "closing soon" window, in days.
   */
  public const DATE_STATUS_SOON_MIN = 1;

  /**
   * Upper bound of the "closing soon" window, in days.
   */
  public const DATE_STATUS_SOON_MAX = 60;

  /**
   * Fewest sections that make an on-this-page list worth showing.
   *
   * One link is not navigation; below this the block renders nothing.
   */
  public const TOC_MIN_LINKS = 2;

  /**
   * Default call-to-action text of the on-this-page block: none.
   */
  public const TOC_CTA_TITLE = '';

  /**
   * Default call-to-action destination of the on-this-page block: none.
   */
  public const TOC_CTA_URI = '';

  /**
   * The on-this-page block hides its own title by default.
   *
   * The nav prints the label as its own heading and is named by it
   * (aria-labelledby); a visible block title would state it twice.
   */
  public const TOC_LABEL_DISPLAY = '0';

  /**
   * Default on-this-page orientation.
   */
  public const TOC_ORIENTATION = 'vertical';

  /**
   * Every on-this-page orientation.
   *
   * A column, or a wrapping row (chapter bar, jump links).
   */
  public const TOC_ORIENTATIONS = ['vertical', 'horizontal'];

  /**
   * Whether the on-this-page block sticks below the header by default.
   */
  public const TOC_STICKY = FALSE;

  /**
   * Default level of the on-this-page heading.
   */
  public const TOC_HEADING_LEVEL = 2;

  /**
   * The menu the pager walks by default.
   */
  public const PAGER_MENU = 'main';

  /**
   * The pager block hides its own title by default.
   *
   * The nav is named by its aria-label; a visible block title above two
   * links is noise.
   */
  public const PAGER_LABEL_DISPLAY = '0';

  /**
   * Default pager scope.
   */
  public const PAGER_SCOPE = 'siblings';

  /**
   * Every pager scope.
   *
   * `siblings`: the links that share the current link's parent.
   * `tree`: the whole menu, depth first, as a reading order.
   */
  public const PAGER_SCOPES = ['siblings', 'tree'];

  /**
   * Every heading level a widget heading may take.
   */
  public const HEADING_LEVELS = [2, 3, 4, 5, 6];

  /**
   * Longest entry label: a link text, a name or a step title.
   */
  public const ENTRY_LABEL_MAX = 255;

  /**
   * The tones an entry may carry; empty means no tone.
   *
   * Each tone is a CSS variable (`--apex-wg-tone-N`) a theme may override;
   * the label always shows, so meaning never rests on color alone.
   */
  public const ENTRY_TONES = ['1', '2', '3', '4', '5', '6'];

  /**
   * Storage length of an entry tone.
   */
  public const ENTRY_TONE_LENGTH = 1;

  /**
   * Default layout of the link list.
   */
  public const LINKS_LAYOUT = 'rows';

  /**
   * Every layout of the link list.
   *
   * Same data (label, optional link, optional note); only the markup and
   * look differ.
   */
  public const LINKS_LAYOUTS = ['rows', 'chips', 'inline', 'legend', 'az'];

  /**
   * Default layout of the steps list.
   */
  public const STEPS_LAYOUT = 'stacked';

  /**
   * Every layout of the steps list.
   */
  public const STEPS_LAYOUTS = ['stacked', 'connected'];

  /**
   * Longest price-tier name.
   */
  public const TIER_NAME_MAX = 255;

  /**
   * Longest price-tier price, as written (for example "$29" or "Free").
   */
  public const TIER_PRICE_MAX = 64;

  /**
   * Longest price-tier unit (for example "per month").
   */
  public const TIER_UNIT_MAX = 64;

  /**
   * Longest single price-tier fact.
   */
  public const TIER_FACT_MAX = 255;

  /**
   * Default layout of the bar chart.
   */
  public const BARS_LAYOUT = 'table';

  /**
   * Every layout of the bar chart.
   *
   * `table`: one bar per row, each against the largest value. `stacked`:
   * one proportion bar split by each row's share of the total.
   */
  public const BARS_LAYOUTS = ['table', 'stacked'];

  /**
   * Longest bar chart caption.
   */
  public const BARS_CAPTION_MAX = 255;

  /**
   * Longest bar chart column heading.
   */
  public const BARS_HEAD_MAX = 64;

  /**
   * The bar length step, in percent.
   *
   * A bar's length is data, so it travels as a class (`--p<N>`), never a
   * style attribute; css/bars.css holds one rule per step, 0 to 100.
   */
  public const BARS_STEP = 5;

  /**
   * The keyword query parameter a search form sends when none is set.
   */
  public const SEARCH_KEYWORD_PARAM = 'keys';

  /**
   * Longest search form query parameter name (storage max_length too).
   */
  public const SEARCH_PARAM_MAX = 32;

  /**
   * The shape of a search form query parameter name.
   *
   * A letter, then letters, numbers, dashes or underscores,
   * SEARCH_PARAM_MAX characters at most.
   */
  public const SEARCH_PARAM_PATTERN = '/^[A-Za-z][A-Za-z0-9_-]{0,31}$/';

  /**
   * Longest search form button text.
   */
  public const SEARCH_BUTTON_MAX = 64;

  /**
   * Most chips a product frame shows (the field's cardinality too).
   */
  public const FRAME_CHIPS_MAX = 6;

  /**
   * Most buttons a product frame shows (the field's cardinality too).
   */
  public const FRAME_ACTIONS_MAX = 3;

  /**
   * Default number of days a date strip shows.
   */
  public const DATE_STRIP_DAYS = 5;

  /**
   * Fewest days a date strip may show.
   */
  public const DATE_STRIP_DAYS_MIN = 3;

  /**
   * Most days a date strip may show.
   */
  public const DATE_STRIP_DAYS_MAX = 7;

  /**
   * The query parameter a date strip sends when none is set.
   */
  public const DATE_STRIP_PARAM = 'date';

  /**
   * The date strip block hides its own title by default.
   *
   * The nav is named by its aria-label.
   */
  public const DATE_STRIP_LABEL_DISPLAY = '0';

  /**
   * The config object that holds the site's weekly opening hours.
   */
  public const OPENING_HOURS_CONFIG = 'apex_widgets.opening_hours';

  /**
   * Minutes before closing the "closing soon" sentence starts by default.
   */
  public const OPENING_HOURS_CLOSES_SOON = 30;

  /**
   * Most minutes before closing "closing soon" may start; 0 turns it off.
   */
  public const OPENING_HOURS_CLOSES_SOON_MAX = 240;

  /**
   * Longest note shown with the opening hours, in characters.
   */
  public const OPENING_HOURS_NOTES_MAX = 500;

  /**
   * The opening hours block shows the "today" sentence by default.
   */
  public const OPENING_HOURS_DISPLAY = 'today';

  /**
   * The two displays the opening hours block offers.
   */
  public const OPENING_HOURS_DISPLAYS = ['today', 'week'];

  /**
   * Longest button label on the opening hours block, in characters.
   */
  public const OPENING_HOURS_ACTION_LABEL_MAX = 64;

}
