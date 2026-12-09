<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\Core\Cache\CacheableMetadata;

/**
 * Value object for color scheme negotiation results.
 *
 * Carries the selected scheme, the page mode and region backgrounds it is
 * rendered with, and the cache metadata collected from all evaluated
 * conditions and entities. Mode and ground set come from the same rule (or
 * the same theme settings) as the scheme, so they vary on the same cache
 * metadata.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final readonly class ColorSchemeNegotiationResult {

  /**
   * Constructs a ColorSchemeNegotiationResult.
   *
   * @param string|null $schemeId
   *   The matched scheme ID, or NULL if no match.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Cache metadata collected during negotiation.
   * @param \Drupal\apex_schemes\SchemeMode|null $mode
   *   The page mode a predefined scheme is rendered in; NULL when the scheme
   *   owns it (custom, signature) or there is no scheme.
   * @param \Drupal\apex_schemes\GroundSet|null $groundSet
   *   The region backgrounds a predefined scheme is rendered with; NULL as
   *   for $mode.
   * @param \Drupal\apex_schemes\SchemeMode|null $pageMode
   *   The mode the page publishes as `data-apex-scheme-mode`: $mode for a
   *   predefined scheme, otherwise the theme's own setting (owner ruling Q3).
   *   NULL only outside an APEX theme.
   */
  public function __construct(
    public ?string $schemeId,
    public CacheableMetadata $cacheability,
    public ?SchemeMode $mode = NULL,
    public ?GroundSet $groundSet = NULL,
    public ?SchemeMode $pageMode = NULL,
  ) {}

}
