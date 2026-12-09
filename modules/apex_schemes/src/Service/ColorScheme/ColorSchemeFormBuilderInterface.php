<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

/**
 * Interface for building color scheme selection form elements.
 *
 * Provides form elements for selecting predefined color schemes
 * in the theme settings form.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorSchemeFormBuilderInterface {

  /**
   * Builds the complete color schemes form section.
   *
   * Creates a details/accordion element containing category select
   * and scheme options for theme settings.
   *
   * @param string|null $currentScheme
   *   The currently selected scheme ID, or NULL if none selected.
   * @param string|null $currentSchemeMode
   *   Active scheme mode: light, dark, or mixed.
   * @param string|null $currentGroundSet
   *   Region background treatment: '' to leave each scheme's own grounds
   *   alone, or a GroundSet value to re-resolve all 32 from the published
   *   model.
   *
   * @return array<int|string, mixed>
   *   A Drupal Form API details element with:
   *   - Scheme picker (replaces legacy category + select UI)
   *   - Scheme mode select
   *   - Region background treatment select
   *   - Preview information
   */
  public function buildColorSchemesSection(?string $currentScheme, ?string $currentSchemeMode = 'light', ?string $currentGroundSet = ''): array;

  /**
   * The picker's rows, grouped by category, for any form that offers one.
   *
   * The same rows theme settings shows, so a second form never builds its
   * own copy of the scheme list.
   *
   * @return list<array<string, mixed>>
   *   Groups with keys: label, schemes, is_signature (the
   *   apex_schemes:picker SDC's `grouped_schemes` prop).
   */
  public function schemePickerGroups(): array;

}
