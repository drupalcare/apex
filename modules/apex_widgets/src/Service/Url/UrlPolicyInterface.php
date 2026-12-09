<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Url;

/**
 * Decides which URLs a widget may print into an `href`.
 *
 * The one owner of that decision: the figure's source URL is validated with
 * it at save time (wg_figure_source constraint) and the on-this-page call
 * to action when the block is configured, so nothing else has to.
 *
 * @package Drupal\apex_widgets\Service\Url
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface UrlPolicyInterface {

  /**
   * Whether a URL is an absolute http(s) URL safe to link to.
   *
   * @param string $url
   *   The URL as entered.
   *
   * @return bool
   *   TRUE only for a well-formed absolute URL whose scheme is in
   *   ApexWidgetsDefaults::URL_SCHEMES and which core's protocol filter
   *   leaves unchanged.
   */
  public function isAllowedExternal(string $url): bool;

  /**
   * Whether a link destination is allowed: an external URL or a site path.
   *
   * @param string $uri
   *   The destination as entered.
   *
   * @return bool
   *   TRUE for anything isAllowedExternal() accepts, or for an internal
   *   path that starts with a single "/" and is a valid relative URL.
   */
  public function isAllowedLink(string $uri): bool;

  /**
   * Whether a stored entry destination may be linked to.
   *
   * @param string $uri
   *   The stored value: "entity:node/N", a site path or an external URL.
   *
   * @return bool
   *   TRUE for an "entity:node/N" reference, or anything isAllowedLink()
   *   accepts.
   */
  public function isAllowedEntryUri(string $uri): bool;

  /**
   * Whether a stored destination may be a search form's action.
   *
   * Internal only: a form posts the visitor's words, so it never points off
   * the site. No query or fragment either, because a GET form replaces the
   * action's query string with its own fields and the part would be lost.
   *
   * @param string $uri
   *   The stored link value: "internal:/path", "/path" or "entity:node/N".
   *
   * @return bool
   *   TRUE for an "entity:node/N" reference or a site path that
   *   isAllowedLink() accepts and that carries no "?" or "#".
   */
  public function isAllowedFormAction(string $uri): bool;

}
