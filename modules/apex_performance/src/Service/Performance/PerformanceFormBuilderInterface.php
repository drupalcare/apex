<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

/**
 * Interface for performance settings form builder.
 *
 * Builds all vertical tabs and form fields inside the Performance
 * accordion element on the theme settings page.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PerformanceFormBuilderInterface {

  /**
   * Builds all vertical tabs and fields inside the Performance accordion.
   *
   * Populates the provided form element with vertical tabs for each
   * performance feature group (content-visibility, speculation rules,
   * resource hints, font metrics, embed facades, etc.), including all
   * field definitions, default values, and descriptions.
   *
   * @param array<string, mixed> &$element
   *   The Performance accordion form element to populate. Passed by
   *   reference; tabs and fields are added directly to this element.
   * @param string $themeName
   *   The machine name of the theme being configured, used to read
   *   current setting values via the theme settings provider.
   */
  public function buildTabs(array &$element, string $themeName): void;

  /**
   * Reports prefetch's state inside the Loading & Transitions accordion.
   *
   * A read-only status line, never a second control -- prefetch stays owned by
   * Performance > Navigation. See the implementation's docblock for why.
   *
   * @param array<string, mixed> $pane
   *   The 'What happens on click' pane, by reference.
   * @param string $themeName
   *   The theme machine name.
   */
  public function buildOnClickStatus(array &$pane, string $themeName): void;

}
