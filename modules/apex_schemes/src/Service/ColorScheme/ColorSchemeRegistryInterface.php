<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;

/**
 * Interface for the unified color scheme registry.
 *
 * Provides a single source of truth for all color schemes (predefined + custom)
 * organized in a hierarchical structure by category.
 *
 * Structure:
 * [
 *   'category-name' => [
 *     'scheme-id' => [
 *       'id' => 'scheme-id',
 *       'label' => 'Human Label',
 *       'category' => 'category-name',
 *       'type' => 'predefined', 'custom' or 'signature',
 *       // Signature schemes only: the shipped style sheet.
 *       'css_uri' => 'signature_schemes/<category>/<id>.css',
 *     ],
 *     ...
 *   ],
 *   'custom' => [...],
 * ]
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorSchemeRegistryInterface {

  /**
   * Gets all color schemes organized by category.
   *
   * Returns a hierarchical array with categories as top-level keys,
   * and scheme data arrays as values.
   *
   * @return array<int|string, mixed>
   *   Hierarchical array of all schemes:
   *   [
   *     'category-name' => [
   *       'scheme-id' => [
   *         'id' => 'scheme-id',
   *         'label' => 'Human Label',
   *         'category' => 'category-name',
   *         'type' => 'predefined', 'custom' or 'signature',
   *         // Signature schemes only: the shipped style sheet.
   *         'css_uri' => 'signature_schemes/<category>/<id>.css',
   *       ],
   *       ...
   *     ],
   *     'custom' => [...],
   *   ]
   */
  public function getAllSchemesByCategory(): array;

  /**
   * Gets all category names.
   *
   * @return list<int|string>
   *   Array of category machine names.
   */
  public function getCategories(): array;

  /**
   * Gets category options for form select elements.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Array of category_id => Human Label for form options.
   */
  public function getCategoryOptions(): array;

  /**
   * Gets schemes for a specific category.
   *
   * @param string $category
   *   The category machine name.
   *
   * @return array<int|string, mixed>
   *   Array of scheme_id => scheme_data for the category.
   */
  public function getSchemesByCategory(string $category): array;

  /**
   * Gets a specific scheme by ID.
   *
   * @param string $schemeId
   *   The scheme ID (without category prefix).
   *
   * @return array<string, mixed>|null
   *   The scheme data array, or NULL if not found.
   */
  public function getScheme(string $schemeId): ?array;

  /**
   * Gets the library name for a scheme as a page renders it.
   *
   * A predefined scheme is one style sheet per page mode and ground set, so
   * its library is `apex_schemes/<id>--<mode>--<ground>`; without both there
   * is none. Custom and signature schemes own their answers and keep one
   * library each. Pass a negotiation result's or SchemeSelection's values.
   *
   * @param string $schemeId
   *   The scheme ID (can be prefixed with 'custom:' for custom schemes).
   * @param \Drupal\apex_schemes\SchemeMode|null $mode
   *   The page mode; required for a predefined scheme, ignored otherwise.
   * @param \Drupal\apex_schemes\GroundSet|null $groundSet
   *   The region backgrounds; as for $mode.
   *
   * @return string|null
   *   The library name to attach, or NULL if not found.
   */
  public function getLibraryName(
    string $schemeId,
    ?SchemeMode $mode,
    ?GroundSet $groundSet,
  ): ?string;

  /**
   * Checks if a scheme exists.
   *
   * @param string $schemeId
   *   The scheme ID.
   *
   * @return bool
   *   TRUE if the scheme exists.
   */
  public function schemeExists(string $schemeId): bool;

  /**
   * Clears the cached scheme data.
   *
   * Call this when schemes are added, modified, or deleted.
   */
  public function clearCache(): void;

}
