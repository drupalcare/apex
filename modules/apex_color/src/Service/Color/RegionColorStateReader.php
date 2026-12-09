<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

/**
 * Default implementation of the region color state reader.
 *
 * Delegates to `RegionColorManagerInterface::getAllRegionColors()`.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionColorStateReader implements RegionColorStateReaderInterface {

  /**
   * Constructs a RegionColorStateReader.
   *
   * @param \Drupal\apex_color\Service\Color\RegionColorManagerInterface $colorManager
   *   The color manager, which owns the per-region attribute walk.
   */
  public function __construct(
    private readonly RegionColorManagerInterface $colorManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function readState(string $themeName): array {
    return $this->colorManager->getAllRegionColors($themeName);
  }

}
