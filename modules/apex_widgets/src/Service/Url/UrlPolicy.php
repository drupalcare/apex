<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Url;

use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\Component\Utility\UrlHelper;

/**
 * Allowlists outbound widget URLs, built on core's UrlHelper (rule 26).
 *
 * Core has no single "absolute http(s) only" check: UrlHelper::isValid()
 * with $absolute also admits ftp and feed, and stripDangerousProtocols()
 * keeps any scheme in the site's allowed-protocols list. Both are applied,
 * then the scheme is matched against the module's own allowlist.
 *
 * @package Drupal\apex_widgets\Service\Url
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class UrlPolicy implements UrlPolicyInterface {

  /**
   * {@inheritdoc}
   */
  public function isAllowedExternal(string $url): bool {
    if ($url === '' || trim($url) !== $url) {
      return FALSE;
    }
    if (!UrlHelper::isValid($url, TRUE)) {
      return FALSE;
    }
    if (UrlHelper::stripDangerousProtocols($url) !== $url) {
      return FALSE;
    }
    $scheme = parse_url($url, PHP_URL_SCHEME);
    return is_string($scheme)
      && in_array(strtolower($scheme), ApexWidgetsDefaults::URL_SCHEMES, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function isAllowedLink(string $uri): bool {
    if ($this->isAllowedExternal($uri)) {
      return TRUE;
    }
    // A site path: one leading slash ("//host" is protocol-relative, i.e.
    // external), no scheme, and valid as a relative URL.
    return str_starts_with($uri, '/')
      && !str_starts_with($uri, '//')
      && trim($uri) === $uri
      && parse_url($uri, PHP_URL_SCHEME) === NULL
      && UrlHelper::isValid($uri);
  }

  /**
   * {@inheritdoc}
   */
  public function isAllowedEntryUri(string $uri): bool {
    return preg_match('/^entity:node\/[1-9][0-9]*$/', $uri) === 1
      || $this->isAllowedLink($uri);
  }

  /**
   * {@inheritdoc}
   */
  public function isAllowedFormAction(string $uri): bool {
    if (preg_match('/^entity:node\/[1-9][0-9]*$/', $uri) === 1) {
      return TRUE;
    }
    // A link field stores a site path as "internal:/path".
    if (str_starts_with($uri, 'internal:/')) {
      $uri = substr($uri, strlen('internal:'));
    }
    // A site path only: isAllowedExternal() is never consulted, and the
    // checks below reject "//host" and any scheme.
    return str_starts_with($uri, '/')
      && !str_contains($uri, '?')
      && !str_contains($uri, '#')
      && !str_contains($uri, '\\')
      && $this->isAllowedLink($uri)
      && !$this->isAllowedExternal($uri);
  }

}
