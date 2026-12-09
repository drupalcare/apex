<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

/**
 * Interface for the color scheme negotiator service.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorSchemeNegotiatorInterface {

  /**
   * Returns every enabled rule, in the order they are evaluated.
   *
   * A rule outranks the `schemes__active` theme setting (::negotiate() only
   * falls back to it when none matches), which is why the picker asks for
   * this list and warns.
   *
   * @return list<\Drupal\apex_schemes\ColorSchemeRuleInterface>
   *   Enabled rules sorted by weight, or an empty list.
   */
  public function getOverridingRules(): array;

  /**
   * Negotiates the active color scheme with cache metadata.
   *
   * Evaluates all enabled rules, collects cache metadata from
   * each condition plugin and rule entity, and returns a result
   * carrying both the matched scheme ID and cacheability data.
   *
   * @param string|null $themeName
   *   The theme name for fallback settings lookup,
   *   or NULL to use the active theme.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiationResult
   *   The negotiation result with scheme ID and cache
   *   metadata.
   */
  public function negotiate(
    ?string $themeName = NULL,
  ): ColorSchemeNegotiationResult;

  /**
   * Every scheme selection the site can render: the one "used" list.
   *
   * The selections of every enabled rule plus every installed APEX-based
   * theme's own settings, resolved exactly as ::negotiate() resolves them, so
   * whatever a page negotiates is in this list (pinned by a drift test).
   * Libraries are defined, and style sheets generated, for these only.
   *
   * @return list<\Drupal\apex_schemes\Service\ColorScheme\SchemeSelection>
   *   Distinct selections, in no particular order.
   */
  public function usedSelections(): array;

  /**
   * Forgets this request's negotiation results.
   *
   * ::negotiate() is memoized per request. Whoever changes what it reads —
   * a rule, or an APEX theme's `schemes__*` settings — calls this, so a
   * later ask in the same request (an AI tool that creates a rule and then
   * explains the active scheme) sees the change.
   */
  public function reset(): void;

}
