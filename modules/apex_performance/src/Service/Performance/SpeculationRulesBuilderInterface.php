<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

/**
 * Interface for building speculation rules JSON.
 *
 * Generates the JSON payload for the Speculation Rules API, which enables
 * browsers to prefetch or prerender navigations for faster page loads.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SpeculationRulesBuilderInterface {

  /**
   * Builds the speculation rules JSON string.
   *
   * Generates a JSON string suitable for injection into a
   * `<script type="speculationrules">` element. The JSON follows the
   * Speculation Rules API format:
   *
   * @code
   * {
   *   "prefetch": [{
   *     "source": "document",
   *     "where": {"and": [{"href_matches": "/*"}, {"not": {"href_matches": [...]}}]},
   *     "eagerness": "moderate"
   *   }]
   * }
   * @endcode
   *
   * The mode (prefetch/prerender), eagerness, and exclude patterns are read
   * from theme settings via PerformanceSettingsReaderInterface.
   *
   * @return string|null
   *   A JSON-encoded string for the speculation rules script element,
   *   or NULL if speculation rules are disabled or no valid rules can
   *   be generated.
   */
  public function build(): ?string;

}
