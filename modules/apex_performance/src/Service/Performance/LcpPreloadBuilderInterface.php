<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

/**
 * Interface for LCP (Largest Contentful Paint) preload detection and building.
 *
 * Inspects image preprocess variables to determine whether an image uses an
 * image style with LCP preload enabled via third_party_settings. When a match
 * is found, builds a `<link rel="preload" as="image">` render array and sets
 * fetchpriority/loading attributes on the image element.
 *
 * Only the first matching image per page request should trigger a preload.
 * The caller is responsible for tracking the once-per-request guard.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface LcpPreloadBuilderInterface {

  /**
   * Detects whether the image uses an LCP-enabled style and builds preload.
   *
   * Examines the image's URI and srcset attribute to collect associated image
   * style names, then checks each style's third_party_settings for the
   * apex_performance LCP preload flag. If a match is found, returns a result
   * containing the preload link render array and cache metadata.
   *
   * For responsive images with srcset/sizes, the preload link includes
   * imagesrcset and imagesizes attributes so the browser selects the correct
   * variant.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables for the image template. Expected keys:
   *   - 'uri': (string) The image URI, e.g.
   *     public://styles/large/public/img.jpg.
   *   - 'attributes': (array) Image element attributes, may include:
   *     - 'srcset': (string) Responsive image srcset attribute.
   *     - 'sizes': (string) Responsive image sizes attribute.
   *     - 'src': (string) The image src attribute.
   *
   * @return array{link_element: array{array<string, mixed>, string}, image_attributes: array{fetchpriority: string, loading: string}, cache_tags: list<string>}|null
   *   NULL if no LCP-enabled style was found. Otherwise, an array with keys:
   *   - 'link_element': (array) An html_head attachment tuple suitable for
   *     `$variables['#attached']['html_head'][]`, containing the
   *     `<link rel="preload" as="image">` render array and its unique key.
   *   - 'image_attributes': (array) Attributes to set on the image element:
   *     - 'fetchpriority': (string) Always 'high'.
   *     - 'loading': (string) Always 'eager'.
   *   - 'cache_tags': (string[]) Cache tags for all checked image styles
   *     (e.g., ['config:image.style.large']).
   */
  public function buildPreload(array $variables): ?array;

}
