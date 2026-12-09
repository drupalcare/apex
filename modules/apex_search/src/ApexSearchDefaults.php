<?php

declare(strict_types=1);

namespace Drupal\apex_search;

/**
 * Canonical default values for apex_search settings.
 *
 * The settings form, the config schema and the render path read these
 * constants. The schema's `default_value` is the one copy that cannot be
 * removed (YAML cannot read a PHP constant), so SearchDefaultsDriftTest pins
 * it.
 *
 * Color and spacing defaults are not here: the theme declares them in
 * `@layer apex.tokens` and this module emits only what the owner changed, so
 * the form cannot report a value the site never rendered.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexSearchDefaults {

  /**
   * The machine name of the search view this module ships and presents.
   *
   * `config/optional/views.view.apex_search.yml` is the page this module
   * designs. SearchEngineDetector::searchPath() reads its display path and
   * ApexSearchHooks::viewsPreRender() attaches the style sheet for it; one
   * constant keeps the two in step.
   *
   * A site builder's own Search API view under another id gets no results
   * styling, by design: attaching to every Search API view would ship this
   * module's opinion onto views it has never seen.
   */
  public const SEARCH_VIEW_ID = 'apex_search';

  /**
   * Whether facet presentation is styled at all.
   */
  public const FACETS_ON = TRUE;

  /**
   * How facet values are presented.
   */
  public const FACET_STYLE = 'chips';

  /**
   * The facet styles this module knows how to render.
   *
   * @var list<string>
   */
  public const FACET_STYLES = ['chips', 'list', 'dropdown'];

  /**
   * Whether facet result counts are shown.
   */
  public const FACET_COUNTS = TRUE;

  /**
   * Whether matched terms in a result excerpt are highlighted.
   */
  public const HIGHLIGHT_ON = TRUE;

  /**
   * Whether the "1-10 of 243 for X" summary line is shown.
   */
  public const SUMMARY_ON = TRUE;

  /**
   * Whether the zero-results state offers suggestions.
   */
  public const EMPTY_SUGGESTIONS = TRUE;

  /**
   * Which settings each toggle gates, and the default each returns to.
   *
   * `#states` is client-side only: the gated inputs still POST, so switching
   * a toggle off would leave their values stored and bring them back on
   * re-check. The map lives here because defaults have one owner.
   *
   * @return array<string, array<string, scalar>>
   *   Toggle key => [gated setting key => the default to restore].
   */
  public static function gatedSettings(): array {
    return [
      'search__facets_on' => [
        'search__facet_style' => self::FACET_STYLE,
        'search__facet_counts' => self::FACET_COUNTS,
      ],
    ];
  }

  /**
   * This class is a constant bag and is never instantiated.
   */
  private function __construct() {}

}
