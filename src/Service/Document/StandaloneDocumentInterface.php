<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Document;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;

/**
 * The shared plumbing of an APEX standalone page.
 *
 * A standalone page is a complete HTML document of its own, rendered in
 * isolation: none of the site's theme, regions, blocks, menus, toolbar or
 * scripts are in it. /apex/blueprint, /apex/patterns and /apex/features are
 * such pages. This is the one place that knows how to guard, describe and
 * render such a page, so no page keeps a copy.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface StandaloneDocumentInterface {

  /**
   * Refuses the request unless an APEX theme is the active theme.
   *
   * Only an APEX theme has the regions and tokens these pages describe
   * (CLAUDE.md rule 12b); under any other theme they do not exist.
   *
   * @throws \Drupal\Core\Http\Exception\CacheableNotFoundHttpException
   *   When the active theme is not an APEX theme; the exception varies by the
   *   theme and changes with the default theme.
   */
  public function assertApexTheme(): void;

  /**
   * The facts every standalone template needs.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Receives the site configuration and the interface language context.
   *
   * @return array{site_name: string, langcode: string, direction: string, apex_url: string}
   *   The site name, the document's language and direction, and the APEX
   *   project URL credited in the footer.
   */
  public function context(CacheableMetadata $cacheability): array;

  /**
   * The document head: description, canonical, social cards, structured data.
   *
   * The JSON-LD is encoded with every HTML-significant character escaped
   * (JSON_HEX_*), so no value can close the script element.
   *
   * @param string $routeName
   *   The route of the page, used for the canonical URL.
   * @param string $name
   *   The page's name in the structured data.
   * @param string $description
   *   The meta description.
   * @param string $type
   *   The schema.org type of the page.
   * @param array<string, mixed> $extra
   *   Further structured-data properties, added after the standard ones.
   * @param \Drupal\Core\Cache\CacheableMetadata|null $cacheability
   *   Receives the url.site context (absolute URLs) and the global and
   *   active-theme settings tags (logo, favicon).
   *
   * @return array<string, mixed>
   *   Keys: description, canonical, logo, favicon, json_ld.
   */
  public function head(string $routeName, string $name, string $description, string $type = 'WebPage', array $extra = [], ?CacheableMetadata $cacheability = NULL): array;

  /**
   * Renders a theme hook in isolation and wraps it in a cacheable response.
   *
   * @param string $themeHook
   *   The theme hook whose template is a complete HTML document.
   * @param array<string, mixed> $variables
   *   The template variables, by plain name (the '#' is added here).
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   What the document depends on.
   *
   * @return \Drupal\Core\Cache\CacheableResponse
   *   The document, with the cacheability of everything it shows.
   */
  public function respond(string $themeHook, array $variables, CacheableMetadata $cacheability): CacheableResponse;

}
