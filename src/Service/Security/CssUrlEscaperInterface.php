<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

/**
 * Escapes a URL for safe inclusion inside a CSS `url()` string token.
 *
 * Any module concatenating a config- or user-supplied URL into `url('…')` or
 * `url("…")` escapes it through this service.
 *
 * Core has no equivalent: `UrlHelper` validates and percent-encodes URLs,
 * `Html::escape()` is for HTML and `Xss` filters markup; none escape for a
 * CSS string token.
 *
 * Newline handling is the security-relevant part: per CSS Syntax Level 3
 * § 4.3.4 a newline inside a string token yields a `<bad-string-token>`, the
 * declaration is dropped, and parsing resumes on the next line still inside
 * the rule, so a `}` there lets attacker-chosen CSS follow. All three CSS
 * newlines (U+000A, U+000D, U+000C) are removed.
 *
 * Quotes are escaped with a backslash, not a hex escape: `\22` is terminated
 * by whitespace or up to six hex digits, so `a\22bc` resolves to the wrong
 * URL, while `\"` is unambiguous.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface CssUrlEscaperInterface {

  /**
   * Escapes a URL for use inside a CSS `url()` string token.
   *
   * Safe for both quoting styles — `'` and `"` are both escaped — so the
   * caller may wrap the result in either.
   *
   * @param string $url
   *   The URL to escape. Assumed already validated as a URL; this method
   *   guards the CSS context only.
   *
   * @return string
   *   The escaped URL, containing no unescaped quote and no CSS newline.
   */
  public function escape(string $url): string;

}
