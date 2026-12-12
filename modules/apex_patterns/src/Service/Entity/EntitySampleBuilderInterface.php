<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Entity;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * Builds the library samples that are an entity or a field rendered here.
 *
 * Bundle samples are an unsaved paragraph; field samples are the sample
 * person picture through an image style.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface EntitySampleBuilderInterface {

  /**
   * A bundle component: an unsaved paragraph through the sample tree builder.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `bundle`.
   * @param list<string> $classes
   *   The classes to apply to the paragraph.
   *
   * @return array<string, mixed>
   *   The rendered paragraph.
   */
  public function bundleSample(array $component, array $classes): array;

  /**
   * A field component: the sample person picture; oembed has no sample.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `field`.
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
  public function fieldSample(array $component, array $classes, ?string $variant, CacheableMetadata $cache): ?array;

}
