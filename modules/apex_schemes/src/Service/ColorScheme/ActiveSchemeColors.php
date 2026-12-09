<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * The active scheme's resolved region colors, with their cacheability.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final readonly class ActiveSchemeColors {

  /**
   * Constructs an ActiveSchemeColors.
   *
   * @param string|null $schemeId
   *   The negotiated scheme id, or NULL when no scheme is active.
   * @param array<string, array<string, string>>|null $colors
   *   Region id => [field id => hex or 'transparent'], or NULL when the
   *   values do not exist server-side: no scheme, a signature scheme (its
   *   colors live only in its hand-authored style sheet), or a failure.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   What the answer varies on; apply it to anything rendered from it.
   */
  public function __construct(
    public ?string $schemeId,
    public ?array $colors,
    public CacheableMetadata $cacheability,
  ) {}

}
