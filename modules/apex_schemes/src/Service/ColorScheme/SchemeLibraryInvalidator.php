<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\Core\Asset\LibraryDiscoveryCollector;

/**
 * Clears library discovery and the negotiator's per-request results together.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeLibraryInvalidator implements SchemeLibraryInvalidatorInterface {

  /**
   * Constructs a SchemeLibraryInvalidator.
   *
   * @param \Drupal\Core\Asset\LibraryDiscoveryCollector $libraryDiscovery
   *   The library discovery cache.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface $negotiator
   *   The negotiator, whose per-request results are forgotten.
   */
  public function __construct(
    private readonly LibraryDiscoveryCollector $libraryDiscovery,
    private readonly ColorSchemeNegotiatorInterface $negotiator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function invalidate(): void {
    $this->libraryDiscovery->clear();
    $this->negotiator->reset();
  }

}
