<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Css;

/**
 * Contract for APEX's runtime-generated CSS and JS assets.
 *
 * The single owner of building the reference and registering it.
 *
 * 1. Register the URI, never a URL. ::getUri() returns the `public://`
 *    stream URI. `LibraryDiscoveryParser` strips the leading slash from a
 *    root-relative source (line 244) and `CssCollectionRenderer` passes the
 *    result to `generateString()`, which prepends `base_path()`; a
 *    registered URL therefore doubles the path on a subdirectory install.
 *    Core resolves a stream URI exactly once.
 *
 * 2. Never put a query string in the path. `AssetResolver::getCssAssets()`
 *    refuses to preprocess any asset whose path contains `?`.
 *
 * 3. Filenames are descriptive (`region-colors.css`,
 *    `custom-<scheme>--<mode>--<ground-set>.css`), never a busting
 *    mechanism. Predefined-scheme names carry a hash of their inputs as a
 *    cache key, because that path skips generation when the file exists.
 *    Busting is done two ways:
 *    - Aggregated (production): `AssetGroupSetHashTrait::generateHash()`
 *      hashes the file bytes for items with `version` -1, which
 *      `LibraryDiscoveryParser` (lines 280-282) sets for libraries with no
 *      `version`. `GeneratedAssetContractTest` fails if a `version:` is
 *      added.
 *    - Un-aggregated (development): ::write() resets core's
 *      `AssetQueryStringInterface`.
 *
 * Content contract (enforced by GeneratedAssetContractTest): core's
 * `CssOptimizer::processFile()` rewrites every `url()` in an aggregated
 * style sheet against the file's directory unless it starts with a protocol,
 * `/`, `#` or `%23`, so generated style sheets emit absolute URLs only and no
 * `@import` (core inlines it) or `@charset` (core strips it).
 *
 * @package Drupal\apex\Service\Css
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ApexCssFileManagerInterface {

  /**
   * Writes generated content to its file.
   *
   * Creates the parent directory if needed and replaces the file at the
   * given URI. Writing identical bytes is a no-op that leaves the cache
   * buster alone, so a save that changes nothing costs no visitor a
   * refetch.
   *
   * @param string $uri
   *   The stream URI to write, e.g.
   *   'public://apex/region-backgrounds.css'.
   * @param string $contents
   *   The asset content to write.
   *
   * @return string|null
   *   The stream URI written, or NULL if the write failed.
   */
  public function write(string $uri, string $contents): ?string;

  /**
   * Returns the asset's stream URI when it exists, ready to register.
   *
   * The return value is what belongs in a library definition — a
   * `public://` URI, never a generated URL, and never with a query
   * string appended.
   *
   * @param string $uri
   *   The stream URI naming the asset.
   *
   * @return string|null
   *   The stream URI, or NULL when the asset has not been generated.
   */
  public function getUri(string $uri): ?string;

  /**
   * Deletes a generated asset.
   *
   * Silently ignores a file that is absent or cannot be removed.
   *
   * @param string $uri
   *   The stream URI naming the asset.
   */
  public function delete(string $uri): void;

  /**
   * Swaps a library's placeholder style sheet for the generated one.
   *
   * Every generator module ships a static, empty placeholder in its
   * `.libraries.yml` (a library needs assets; the generated file does not
   * exist on a fresh install) and replaces it here once the file is written.
   *
   * A NULL `$uri` means not generated yet: the placeholder stays. Callers
   * pass ::getUri()'s return value straight through.
   *
   * `preprocess` is never set here; `AssetResolver` defaults it to TRUE. An
   * asset that must opt out of aggregation does so through ::pin()'s
   * `$marker`.
   *
   * @param array<string, mixed> $libraries
   *   The extension's library definitions, passed by reference.
   * @param string $library
   *   The library name to alter, e.g. 'region-backgrounds'.
   * @param string $placeholder
   *   The placeholder's key as written in the `.libraries.yml`, e.g.
   *   'css/region-backgrounds-placeholder.css'.
   * @param string|null $uri
   *   The generated stylesheet's stream URI, or NULL to leave the
   *   placeholder in place.
   * @param int $weight
   *   The CSS weight. Must match the weight passed to ::pin() for the
   *   same asset.
   */
  public function registerCss(
    array &$libraries,
    string $library,
    string $placeholder,
    ?string $uri,
    int $weight,
  ): void;

  /**
   * Swaps a library's placeholder script for the generated one.
   *
   * The JS counterpart of ::registerCss(); scripts take no weight.
   *
   * A script is registered by its docroot-relative path (core's `locale`
   * module throws on any script path containing a colon), while a
   * style sheet uses the stream URI. The caller passes a stream URI either
   * way; the implementation converts.
   *
   * @param array<string, mixed> $libraries
   *   The extension's library definitions, passed by reference.
   * @param string $library
   *   The library name to alter, e.g. 'js-dynamic'.
   * @param string $placeholder
   *   The placeholder's key as written in the `.libraries.yml`.
   * @param string|null $uri
   *   The generated script's stream URI, or NULL to leave the
   *   placeholder in place.
   */
  public function registerJs(
    array &$libraries,
    string $library,
    string $placeholder,
    ?string $uri,
  ): void;

  /**
   * Pins a generated style sheet to the theme group at a given weight.
   *
   * `hook_library_info_alter` decides which file loads;
   * `hook_css_alter` decides *when*, and a generated style sheet has to
   * land in `CSS_AGGREGATE_THEME` to sit after every static theme and
   * module style sheet. APEX's ladder: `apex_injector` 950, `apex_ai_gateway` /
   * `apex_schemes` 998, `apex_region_backgrounds` 1000, `apex_color`
   * 999 — region colors last, because they override the scheme.
   *
   * Match by identity, never by substring: a weight that silently fails to
   * apply looks exactly like one that applied.
   *
   * `$marker` makes the sheet addressable from the browser at the cost of an
   * extra HTTP request. Under aggregation a generated style sheet is folded
   * into `css_<hash>.css` and nothing identifies it, so a marked asset is
   * rendered as its own `<link>` (`preprocess => FALSE`, which
   * `CssCollectionGrouper::group()` treats as ungroupable) carrying
   * `data-apex-generated="<marker>"` via the `attributes` key
   * `CssCollectionRenderer` merges. The attribute, not the filename, is the
   * contract.
   *
   * Pass it only where a client swaps the sheet without reloading (today
   * `apex_color`'s `region-colors.css`).
   *
   * @param array<string, array<string, mixed>> $css
   *   All CSS items keyed by file path, passed by reference.
   * @param string|null $uri
   *   The generated stylesheet's stream URI, or NULL when the asset has
   *   not been generated.
   * @param int $weight
   *   The weight to apply. Must match the weight passed to
   *   ::registerCss() for the same asset.
   * @param string|null $marker
   *   A stable identifier to expose as `data-apex-generated`, which also
   *   excludes the asset from aggregation. NULL — the default — leaves
   *   the asset aggregated and unlabeled.
   */
  public function pin(
    array &$css,
    ?string $uri,
    int $weight,
    ?string $marker = NULL,
  ): void;

}
