<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

/**
 * Forgets what scheme libraries and selections were worked out from.
 *
 * One question, one method (CLAUDE.md rule 4a): everything that changes what
 * a page negotiates — a rule, a custom scheme, an APEX theme's `schemes__*`
 * settings, the default theme, regenerated style sheets — calls this, so the
 * two caches that depend on it cannot be cleared one without the other.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemeLibraryInvalidatorInterface {

  /**
   * Clears library discovery and this request's negotiation results.
   *
   * Library discovery holds the predefined libraries built for
   * ColorSchemeNegotiatorInterface::usedSelections(); the negotiator holds
   * this request's results (ColorSchemeNegotiatorInterface::reset()).
   */
  public function invalidate(): void;

}
