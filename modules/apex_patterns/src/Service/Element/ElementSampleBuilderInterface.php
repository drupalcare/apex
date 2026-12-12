<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Element;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * Builds the library samples of tag and element components.
 *
 * Every sample is a render array of sample words that is never part of a real
 * form and never submits anything. The pager element is not built here: it
 * is a plugin-backed sample that the plugin sample builder makes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ElementSampleBuilderInterface {

  /**
   * A tag component: html_tag markup with words that fit the tag.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `tag`.
   * @param list<string> $classes
   *   The classes to apply.
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   A render array or NULL.
   */
  public function tagSample(array $component, array $classes, ?string $variant, CacheableMetadata $cache): ?array;

  /**
   * An element component: a render array of that #type with sample words.
   *
   * @param array<string, mixed> $component
   *   A registry component with an `element`.
   * @param list<string> $classes
   *   The classes to apply.
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   A render array, or NULL when the element needs a real query or view
   *   (the pager included: the caller builds it).
   */
  public function elementSample(array $component, array $classes, ?string $variant, CacheableMetadata $cache): ?array;

  /**
   * A plain tag holding text, as html_tag.
   *
   * @param string $tag
   *   The tag name.
   * @param array<string, mixed> $attributes
   *   The attributes.
   * @param string $text
   *   Plain text; it is escaped.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function leaf(string $tag, array $attributes, string $text): array;

  /**
   * A tag that holds child render arrays.
   *
   * @param string $tag
   *   The tag name (letters and digits only).
   * @param array<string, mixed> $attributes
   *   The attributes.
   * @param list<array<string, mixed>> $children
   *   The children.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function composite(string $tag, array $attributes, array $children): array;

}
