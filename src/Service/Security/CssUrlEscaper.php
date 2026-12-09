<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

/**
 * Escapes a URL for safe inclusion inside a CSS `url()` string token.
 *
 * @see \Drupal\apex\Service\Security\CssUrlEscaperInterface
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CssUrlEscaper implements CssUrlEscaperInterface {

  /**
   * Characters that must not survive into a CSS string token.
   *
   * Order matters and is enforced by str_replace()'s sequential passes: the
   * backslash is doubled first, so the backslashes introduced by the quote
   * rules below are not doubled a second time.
   */
  private const SEARCH = ['\\', "'", '"', "\n", "\r", "\f"];

  /**
   * Replacement for each entry in self::SEARCH, positionally.
   *
   * The three CSS newlines are dropped rather than escaped: nothing legitimate
   * puts one in a URL, and removal cannot be undone by a later unescape.
   */
  private const REPLACE = ['\\\\', "\\'", '\\"', '', '', ''];

  /**
   * {@inheritdoc}
   */
  public function escape(string $url): string {
    return str_replace(self::SEARCH, self::REPLACE, $url);
  }

}
