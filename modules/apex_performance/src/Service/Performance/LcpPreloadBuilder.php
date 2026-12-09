<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\image\ImageStyleInterface;

/**
 * Detects LCP-eligible images and builds preload link elements.
 *
 * Inspects image preprocess variables to find associated image styles,
 * checks each for the apex_performance LCP preload third_party_setting,
 * and builds the corresponding `<link rel="preload" as="image">` render
 * array when a match is found.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class LcpPreloadBuilder implements LcpPreloadBuilderInterface {

  /**
   * Constructs the LcpPreloadBuilder.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager for loading image style config entities.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildPreload(array $variables): ?array {
    $styleNames = $this->collectImageStyleNames($variables);
    if ($styleNames === []) {
      return NULL;
    }

    $matchedStyleName = $this->findLcpEnabledStyle($styleNames);
    if ($matchedStyleName === NULL) {
      return NULL;
    }

    $attributes = $variables['attributes'] ?? [];
    $linkAttributes = [
      'rel' => 'preload',
      'as' => 'image',
      'fetchpriority' => 'high',
    ];

    // Responsive image: use imagesrcset/imagesizes for browser variant
    // selection.
    $srcset = $attributes['srcset'] ?? NULL;
    if ($srcset !== NULL && $srcset !== '') {
      $linkAttributes['imagesrcset'] = (string) $srcset;
      $sizes = $attributes['sizes'] ?? NULL;
      if ($sizes !== NULL && $sizes !== '') {
        $linkAttributes['imagesizes'] = (string) $sizes;
      }
    }

    // Fallback href: use the src attribute or the URI directly.
    $uri = $variables['uri'] ?? '';
    $href = $attributes['src'] ?? $uri;
    $linkAttributes['href'] = (string) $href;

    $linkElement = [
      [
        '#type' => 'html_tag',
        '#tag' => 'link',
        '#attributes' => $linkAttributes,
      ],
      'apex_performance_lcp_preload',
    ];

    // Build cache tags for all checked image styles so the preload link
    // invalidates when any third_party_setting is toggled.
    $cacheTags = [];
    foreach ($styleNames as $name) {
      $cacheTags[] = 'config:image.style.' . $name;
    }

    return [
      'link_element' => $linkElement,
      'image_attributes' => [
        'fetchpriority' => 'high',
        'loading' => 'eager',
      ],
      'cache_tags' => $cacheTags,
    ];
  }

  /**
   * Collects all unique image style names from the image's URI and srcset.
   *
   * For responsive images, the URI holds the fallback style while the srcset
   * attribute contains URLs for each breakpoint style. Checking all of them
   * lets the user enable LCP preload on any one of the associated styles.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables for the image template.
   *
   * @return string[]
   *   Unique image style machine names found, or empty if none.
   */
  private function collectImageStyleNames(array $variables): array {
    $names = [];

    // Extract from the main URI (fallback src).
    $uri = $variables['uri'] ?? '';
    if ($uri !== '') {
      $name = $this->extractImageStyleName($uri);
      if ($name !== NULL) {
        $names[$name] = TRUE;
      }
    }

    // Extract from srcset attribute (responsive breakpoint styles).
    $srcset = $variables['attributes']['srcset'] ?? NULL;
    if ($srcset !== NULL && (string) $srcset !== '') {
      if (preg_match_all('#/styles/([^/]+)/#', (string) $srcset, $matches) > 0) {
        foreach ($matches[1] as $name) {
          $names[$name] = TRUE;
        }
      }
    }

    return array_keys($names);
  }

  /**
   * Finds the first image style with LCP preload enabled.
   *
   * @param string[] $styleNames
   *   Image style machine names to check.
   *
   * @return string|null
   *   The name of the first style with LCP preload enabled, or NULL.
   */
  private function findLcpEnabledStyle(array $styleNames): ?string {
    $storage = $this->entityTypeManager->getStorage('image_style');
    foreach ($styleNames as $name) {
      $imageStyle = $storage->load($name);
      if ($imageStyle instanceof ImageStyleInterface
        && $imageStyle->getThirdPartySetting('apex_performance', 'lcp_preload', FALSE)) {
        return $name;
      }
    }
    return NULL;
  }

  /**
   * Extracts the image style machine name from an image derivative URI.
   *
   * Drupal core's ImageStyle::buildUrl() produces URIs containing
   * /styles/{style_name}/ as a stable convention.
   *
   * @param string $uri
   *   The image URI (e.g., public://styles/large/public/image.jpg).
   *
   * @return string|null
   *   The image style machine name, or NULL if not an image style derivative.
   */
  private function extractImageStyleName(string $uri): ?string {
    if (preg_match('#/styles/([^/]+)/#', $uri, $matches) === 1) {
      return $matches[1];
    }
    return NULL;
  }

}
