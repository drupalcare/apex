<?php

declare(strict_types=1);

namespace Drupal\apex_search\Service\Search;

/**
 * Answers whether a usable Search API setup is present on this site.
 *
 * The module stands down when Search API is absent, which has three meanings
 * a caller must not distinguish: not installed, installed with its entity
 * types not yet registered (mid-install), or installed with no enabled index.
 * Each returns FALSE rather than throwing.
 *
 * No Search API class is type-hinted anywhere in this module: that is a fatal
 * when the container autowires it with the module absent, so the
 * implementation asks by string id.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SearchEngineDetectorInterface {

  /**
   * Whether the Search API module is installed.
   *
   * @return bool
   *   TRUE when search_api is installed.
   */
  public function isEngineInstalled(): bool;

  /**
   * Whether at least one enabled Search API index exists.
   *
   * @return bool
   *   TRUE when the site has an index this module can present.
   */
  public function hasUsableIndex(): bool;

  /**
   * Whether the Facets module is installed.
   *
   * @return bool
   *   TRUE when facets is installed.
   */
  public function isFacetsInstalled(): bool;

  /**
   * Whether this module should render anything at all.
   *
   * @return bool
   *   TRUE when there is a usable engine to present.
   */
  public function isActive(): bool;

  /**
   * The path of the search results page, or NULL when there is none.
   *
   * Derived from the shipped view, so the search box and results page cannot
   * disagree and a changed view path keeps a working box.
   *
   * @return string|null
   *   The path without a leading slash, e.g. `search`.
   */
  public function searchPath(): ?string;

  /**
   * The path the search box sends a search to, or NULL when there is none.
   *
   * Search API first, else core Search, else nothing: the results view's path
   * when an index is usable; otherwise core Search's default page
   * (`search/<page path>`, built in SearchPageRoutes) when installed with an
   * active page; otherwise NULL, and the box and header button do not render.
   *
   * @return string|null
   *   The path without a leading slash, e.g. `search` or `search/node`.
   */
  public function resultsPath(): ?string;

  /**
   * Whether the results path is core Search's rather than Search API's.
   *
   * Core Search checks the "search content" permission on its own pages, so
   * the box must check it too or it would lead to an access-denied page.
   *
   * @return bool
   *   TRUE when resultsPath() points at a core Search page.
   */
  public function usesCoreSearch(): bool;

}
