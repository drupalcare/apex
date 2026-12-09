<?php

declare(strict_types=1);

namespace Drupal\apex_typography\Service\Typography;

/**
 * Interface for typography CSS variables builder service.
 *
 * Builds CSS custom properties for typography settings.
 * Values are returned WITH their units exactly as entered by the user.
 * No conversion is performed - if user enters px, output is px.
 *
 * @package Drupal\apex_typography\Service\Typography
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface TypographyCssVariablesBuilderInterface {

  /**
   * Builds CSS variables as an array.
   *
   * @param string $themeName
   *   The machine name of the theme being rendered.
   *
   * @return array<string, string>
   *   Array with CSS variable names as keys and values with user's chosen unit.
   *   Example: ['--apex-typography-global-font-size' => '16px']
   */
  public function buildVariablesArray(string $themeName): array;

}
