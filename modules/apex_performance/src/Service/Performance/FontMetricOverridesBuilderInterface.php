<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

/**
 * Interface for building font metric override CSS.
 *
 * Generates @font-face fallback declarations with size-adjust,
 * ascent-override, and descent-override properties to minimize
 * Cumulative Layout Shift (CLS) caused by font loading.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FontMetricOverridesBuilderInterface {

  /**
   * Builds CSS string with @font-face fallback metric overrides.
   *
   * Generates CSS containing @font-face declarations for system fallback
   * fonts with `size-adjust`, `ascent-override`, and `descent-override`
   * properties. These properties reduce layout shift by making the
   * fallback font metrics closely match the web font metrics.
   *
   * Example output:
   * @code
   * @font-face {
   *   font-family: "fallback-sans";
   *   src: local("Arial");
   *   size-adjust: 100%;
   *   ascent-override: 80%;
   *   descent-override: 20%;
   * }
   * @endcode
   *
   * @return string
   *   A CSS string containing @font-face declarations with metric
   *   overrides. Returns an empty string if font metric overrides
   *   are disabled.
   */
  public function buildOverrideCss(): string;

}
